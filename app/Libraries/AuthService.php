<?php

namespace App\Libraries;

use App\Models\MpzUnitModel;
use App\Models\UserModel;
use Config\Database;

class AuthService
{
    private const MAX_FAILED_ATTEMPTS = 5;
    private const LOCK_MINUTES        = 15;
    private const IDLE_SECONDS_STAFF  = 1800;
    private const SESSION_USER_KEY    = 'user_id';
    private const SESSION_LAST_KEY    = 'last_activity_ts';
    private const TIMING_DUMMY_HASH   = '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';

    private ?array $cachedUser = null;
    private bool $cacheLoaded  = false;
    private AuditService $audit;

    public function __construct(?AuditService $audit = null)
    {
        $this->audit = $audit ?? new AuditService();
    }

    /**
     * @return array{ok: bool, error: ?string, user: ?array<string, mixed>}
     */
    public function attemptLogin(string $identifier, string $password): array
    {
        $identifier = strtolower(trim($identifier));
        $field      = str_contains($identifier, '@') ? 'email' : 'username';
        $userModel  = new UserModel();
        $user       = $userModel->where($field, $identifier)->first();

        if ($user === null) {
            // Equalize CPU timing to avoid leaking account existence.
            password_verify($password, self::TIMING_DUMMY_HASH);
            $this->audit->log('AUTH_LOGIN', 'USER', null, 'FAILURE', 'Pengenal login tidak ditemukan', []);
            return ['ok' => false, 'error' => 'Username/email atau kata sandi tidak valid.', 'user' => null];
        }

        $nowUtc = gmdate('Y-m-d H:i:s');
        if (! empty($user['locked_until']) && $user['locked_until'] > $nowUtc) {
            $this->audit->log('AUTH_LOGIN', 'USER', (string) $user['id'], 'DENIED', 'Akun terkunci sementara', [], $this->minimalActor($user));
            return ['ok' => false, 'error' => 'Akun terkunci sementara karena terlalu banyak percobaan gagal. Coba kembali beberapa menit lagi.', 'user' => null];
        }

        if (($user['status'] ?? '') !== 'ACTIVE') {
            $this->audit->log('AUTH_LOGIN', 'USER', (string) $user['id'], 'DENIED', 'Akun tidak aktif', [], $this->minimalActor($user));
            return ['ok' => false, 'error' => 'Akun tidak aktif atau akses telah dicabut. Hubungi pengelola akses LAZWAF.', 'user' => null];
        }

        if (! password_verify($password, (string) $user['password_hash'])) {
            $attempts = (int) ($user['failed_login_attempts'] ?? 0) + 1;
            $update = ['failed_login_attempts' => $attempts];
            if ($attempts >= self::MAX_FAILED_ATTEMPTS) {
                $update['locked_until'] = gmdate('Y-m-d H:i:s', time() + (self::LOCK_MINUTES * 60));
                $update['failed_login_attempts'] = 0;
            }
            $userModel->update($user['id'], $update);

            $this->audit->log(
                'AUTH_LOGIN',
                'USER',
                (string) $user['id'],
                'FAILURE',
                $attempts >= self::MAX_FAILED_ATTEMPTS ? 'Batas percobaan tercapai, akun dikunci' : 'Kata sandi salah',
                [],
                $this->minimalActor($user)
            );
            return ['ok' => false, 'error' => 'Username/email atau kata sandi tidak valid.', 'user' => null];
        }

        $assignments = $this->loadActiveAssignments((int) $user['id']);
        if (empty($assignments)) {
            $this->audit->log('AUTH_LOGIN', 'USER', (string) $user['id'], 'DENIED', 'Tidak ada penugasan role aktif', [], $this->minimalActor($user));
            return ['ok' => false, 'error' => 'Akun belum memiliki penugasan peran aktif. Hubungi pengelola akses.', 'user' => null];
        }

        $loginUpdates = [
            'failed_login_attempts' => 0,
            'locked_until'          => null,
            'last_login_at'         => $nowUtc,
            'last_activity_at'      => $nowUtc,
        ];
        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            $loginUpdates['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        }
        $userModel->update($user['id'], $loginUpdates);

        $session = session();
        $session->regenerate(true);
        $session->set(self::SESSION_USER_KEY, (int) $user['id']);
        $session->set(self::SESSION_LAST_KEY, time());

        $this->cacheLoaded = false;
        $loaded = $this->currentUser();

        $this->audit->log('AUTH_LOGIN', 'USER', (string) $user['id'], 'SUCCESS', 'Login berhasil', [], $loaded);

        return ['ok' => true, 'error' => null, 'user' => $loaded];
    }

    public function logout(): void
    {
        $user = $this->currentUser();
        if ($user !== null) {
            $this->audit->log('AUTH_LOGOUT', 'USER', (string) $user['id'], 'SUCCESS', 'Logout pengguna', [], $user);
        }

        $session = session();
        $session->remove([self::SESSION_USER_KEY, self::SESSION_LAST_KEY]);
        $session->regenerate(true);
        $this->cachedUser  = null;
        $this->cacheLoaded = true;
    }

    /**
     * Re-read user status and active assignments on every request so revocations apply immediately.
     *
     * @return array<string, mixed>|null
     */
    public function currentUser(): ?array
    {
        if ($this->cacheLoaded) {
            return $this->cachedUser;
        }
        $this->cacheLoaded = true;

        $session = session();
        $userId  = (int) ($session->get(self::SESSION_USER_KEY) ?? 0);
        if ($userId <= 0) {
            $this->cachedUser = null;
            return null;
        }

        $lastTs = (int) ($session->get(self::SESSION_LAST_KEY) ?? 0);
        if ($lastTs > 0 && (time() - $lastTs) > self::IDLE_SECONDS_STAFF) {
            $session->remove([self::SESSION_USER_KEY, self::SESSION_LAST_KEY]);
            $this->cachedUser = null;
            return null;
        }

        $userModel = new UserModel();
        $user      = $userModel->find($userId);
        if ($user === null || ($user['status'] ?? '') !== 'ACTIVE') {
            $session->remove([self::SESSION_USER_KEY, self::SESSION_LAST_KEY]);
            $this->cachedUser = null;
            return null;
        }

        $assignments = $this->loadActiveAssignments($userId);
        if (empty($assignments)) {
            $session->remove([self::SESSION_USER_KEY, self::SESSION_LAST_KEY]);
            $this->cachedUser = null;
            return null;
        }

        $session->set(self::SESSION_LAST_KEY, time());

        $permissions = [];
        $roleCodes   = [];
        $roleNames   = [];
        $hasGlobal   = false;
        $unitIds     = [];
        $regionIds   = [];
        $groupIds    = [];

        $customDecoded = null;
        if (! empty($user['custom_permissions_json']) && is_string($user['custom_permissions_json'])) {
            $parsed = json_decode($user['custom_permissions_json'], true);
            if (is_array($parsed)) {
                $customDecoded = $parsed;
            }
        }

        foreach ($assignments as $a) {
            $roleCode  = (string) ($a['role_code'] ?? '');
            $scopeMode = (string) ($a['role_scope_mode'] ?? '');
            $scopeType = strtoupper((string) ($a['scope_type'] ?? ''));

            // Fail closed if a DB assignment carries a disallowed scope for this role.
            if (! PermissionCatalog::isScopeAllowedForRole($roleCode, $scopeType, $scopeMode)) {
                continue;
            }

            $roleCodes[] = $roleCode;
            $roleNames[] = $a['role_name'];

            if ($customDecoded !== null && $roleCode !== PermissionCatalog::ROLE_SUPER_ADMIN && $roleCode !== PermissionCatalog::ROLE_MPZ) {
                $rawPerms = $customDecoded;
            } else {
                $decoded  = json_decode((string) $a['permissions_json'], true);
                $rawPerms = is_array($decoded) ? $decoded : [];
            }
            foreach (PermissionCatalog::sanitizeRuntimePermissions($roleCode, $rawPerms, $scopeMode) as $perm) {
                $permissions[$perm] = true;
            }

            if ($scopeType === 'GLOBAL') {
                $hasGlobal = true;
            } elseif ($scopeType === 'UNIT' && ! empty($a['scope_unit_id'])) {
                $unitIds[] = (int) $a['scope_unit_id'];
            } elseif ($scopeType === 'REGION' && ! empty($a['scope_region_id'])) {
                $regionIds[] = (int) $a['scope_region_id'];
            } elseif ($scopeType === 'GROUP' && ! empty($a['scope_group_id'])) {
                $groupIds[] = (int) $a['scope_group_id'];
            }
        }

        if (empty($roleCodes)) {
            $session->remove([self::SESSION_USER_KEY, self::SESSION_LAST_KEY]);
            $this->cachedUser = null;
            return null;
        }

        unset($user['password_hash']);

        $this->cachedUser = [
            'id'                      => (int) $user['id'],
            'email'                   => $user['email'],
            'username'                => $user['username'],
            'full_name'               => $user['full_name'],
            'phone'                   => $user['phone'],
            'status'                  => $user['status'],
            'must_change_password'    => (int) ($user['must_change_password'] ?? 0) === 1,
            'custom_permissions_json' => $user['custom_permissions_json'] ?? null,
            'assignments'             => $assignments,
            'role_codes'              => array_values(array_unique($roleCodes)),
            'role_names'              => array_values(array_unique($roleNames)),
            'permissions'             => array_keys($permissions),
            'has_global'              => $hasGlobal,
            'unit_ids'                => array_values(array_unique($unitIds)),
            'region_ids'              => array_values(array_unique($regionIds)),
            'group_ids'               => array_values(array_unique($groupIds)),
        ];

        return $this->cachedUser;
    }

    /**
     * Lightweight actor snapshot without triggering recursion inside AuditService.
     *
     * @return array<string, mixed>|null
     */
    public function snapshotActor(): ?array
    {
        if ($this->cacheLoaded && $this->cachedUser !== null) {
            return $this->cachedUser;
        }
        $userId = (int) (session()->get(self::SESSION_USER_KEY) ?? 0);
        if ($userId <= 0) {
            return null;
        }
        $user = (new UserModel())->find($userId);
        if ($user === null) {
            return null;
        }
        $assignments = $this->loadActiveAssignments($userId);
        $roleCodes   = array_values(array_unique(array_column($assignments, 'role_code')));
        return [
            'id'         => (int) $user['id'],
            'email'      => $user['email'],
            'role_codes' => $roleCodes,
        ];
    }

    public function hasPermission(string $permission): bool
    {
        $user = $this->currentUser();
        if ($user === null) {
            return false;
        }

        return in_array($permission, $user['permissions'], true);
    }

    /**
     * @param list<string> $permissions
     */
    public function hasAnyPermission(array $permissions): bool
    {
        foreach ($permissions as $perm) {
            if ($this->hasPermission(trim($perm))) {
                return true;
            }
        }

        return false;
    }

    /**
     * GLOBAL grants return null. Only assignments granting the requested permission
     * with a role-valid scope count (prevents cross-role scope broadening).
     *
     * @return list<int>|null
     */
    public function accessibleUnitIds(string $permission = 'mpz.read'): ?array
    {
        $user = $this->currentUser();
        if ($user === null) {
            return [];
        }

        $customDecoded = null;
        if (! empty($user['custom_permissions_json']) && is_string($user['custom_permissions_json'])) {
            $parsed = json_decode($user['custom_permissions_json'], true);
            if (is_array($parsed)) {
                $customDecoded = $parsed;
            }
        }

        $unitIds   = [];
        $regionIds = [];
        $groupIds  = [];

        foreach ($user['assignments'] as $assignment) {
            $roleCode  = (string) ($assignment['role_code'] ?? '');
            $scopeMode = (string) ($assignment['role_scope_mode'] ?? '');
            $scopeType = strtoupper((string) ($assignment['scope_type'] ?? ''));

            if (! PermissionCatalog::isScopeAllowedForRole($roleCode, $scopeType, $scopeMode)) {
                continue;
            }

            if ($customDecoded !== null && $roleCode !== PermissionCatalog::ROLE_SUPER_ADMIN && $roleCode !== PermissionCatalog::ROLE_MPZ) {
                $rawPerms = $customDecoded;
            } else {
                $decoded  = json_decode((string) $assignment['permissions_json'], true);
                $rawPerms = is_array($decoded) ? $decoded : [];
            }
            $perms = PermissionCatalog::sanitizeRuntimePermissions($roleCode, $rawPerms, $scopeMode);
            if (! in_array($permission, $perms, true)) {
                continue;
            }

            if ($scopeType === 'GLOBAL') {
                return null;
            }
            if ($scopeType === 'UNIT' && ! empty($assignment['scope_unit_id'])) {
                $unitIds[] = (int) $assignment['scope_unit_id'];
            } elseif ($scopeType === 'REGION' && ! empty($assignment['scope_region_id'])) {
                $regionIds[] = (int) $assignment['scope_region_id'];
            } elseif ($scopeType === 'GROUP' && ! empty($assignment['scope_group_id'])) {
                $groupIds[] = (int) $assignment['scope_group_id'];
            }
        }

        $today = date('Y-m-d');
        $db    = Database::connect();

        if (! empty($regionIds)) {
            $rows = (new MpzUnitModel())
                ->select('id')
                ->whereIn('region_id', $regionIds)
                ->findAll();
            foreach ($rows as $row) {
                $unitIds[] = (int) $row['id'];
            }

            $memberRows = $db->table('region_memberships rm')
                ->select('rm.unit_id')
                ->join('regions rg', 'rg.id = rm.region_id')
                ->join('mpz_units u', 'u.id = rm.unit_id')
                ->whereIn('rm.region_id', $regionIds)
                ->where('rg.status', 'ACTIVE')
                ->where('u.deleted_at', null)
                ->where('rm.valid_from <=', $today)
                ->groupStart()
                    ->where('rm.valid_to', null)
                    ->orWhere('rm.valid_to >=', $today)
                ->groupEnd()
                ->get()
                ->getResultArray();
            foreach ($memberRows as $row) {
                $unitIds[] = (int) $row['unit_id'];
            }
        }

        if (! empty($groupIds)) {
            $groupRows = $db->table('mpz_group_members gm')
                ->select('gm.unit_id')
                ->join('mpz_groups g', 'g.id = gm.group_id')
                ->join('mpz_units u', 'u.id = gm.unit_id')
                ->whereIn('gm.group_id', $groupIds)
                ->where('g.status', 'ACTIVE')
                ->where('u.deleted_at', null)
                ->where('gm.valid_from <=', $today)
                ->groupStart()
                    ->where('gm.valid_to', null)
                    ->orWhere('gm.valid_to >=', $today)
                ->groupEnd()
                ->get()
                ->getResultArray();
            foreach ($groupRows as $row) {
                $unitIds[] = (int) $row['unit_id'];
            }
        }

        return array_values(array_unique($unitIds));
    }

    /**
     * Returns null for GLOBAL scope on $permission, or list of accessible mpz_groups IDs.
     *
     * @return list<int>|null
     */
    public function accessibleGroupIds(string $permission = 'groups.read'): ?array
    {
        $user = $this->currentUser();
        if ($user === null) {
            return [];
        }

        $groupIds  = [];
        $regionIds = [];

        foreach ($user['assignments'] as $assignment) {
            $roleCode  = (string) ($assignment['role_code'] ?? '');
            $scopeType = strtoupper((string) ($assignment['scope_type'] ?? ''));

            if (! PermissionCatalog::isScopeAllowedForRole($roleCode, $scopeType)) {
                continue;
            }

            $decoded = json_decode((string) $assignment['permissions_json'], true);
            $perms   = PermissionCatalog::sanitizeRuntimePermissions($roleCode, is_array($decoded) ? $decoded : []);
            if (! in_array($permission, $perms, true)) {
                continue;
            }

            if ($scopeType === 'GLOBAL') {
                return null;
            }
            if ($scopeType === 'GROUP' && ! empty($assignment['scope_group_id'])) {
                $groupIds[] = (int) $assignment['scope_group_id'];
            } elseif ($scopeType === 'REGION' && ! empty($assignment['scope_region_id'])) {
                $regionIds[] = (int) $assignment['scope_region_id'];
            }
        }

        if (! empty($regionIds)) {
            $rows = Database::connect()->table('mpz_groups')
                ->select('id')
                ->whereIn('region_id', $regionIds)
                ->where('status', 'ACTIVE')
                ->get()
                ->getResultArray();
            foreach ($rows as $row) {
                $groupIds[] = (int) $row['id'];
            }
        }

        return array_values(array_unique($groupIds));
    }

    /**
     * Returns null for GLOBAL scope on $permission, or list of accessible regions IDs.
     *
     * @return list<int>|null
     */
    public function accessibleRegionIds(string $permission = 'mpz.read'): ?array
    {
        $user = $this->currentUser();
        if ($user === null) {
            return [];
        }

        $customDecoded = null;
        if (! empty($user['custom_permissions_json']) && is_string($user['custom_permissions_json'])) {
            $parsed = json_decode($user['custom_permissions_json'], true);
            if (is_array($parsed)) {
                $customDecoded = $parsed;
            }
        }

        $regionIds = [];
        foreach ($user['assignments'] as $assignment) {
            $roleCode  = (string) ($assignment['role_code'] ?? '');
            $scopeMode = (string) ($assignment['role_scope_mode'] ?? '');
            $scopeType = strtoupper((string) ($assignment['scope_type'] ?? ''));

            if (! PermissionCatalog::isScopeAllowedForRole($roleCode, $scopeType, $scopeMode)) {
                continue;
            }

            if ($customDecoded !== null && $roleCode !== PermissionCatalog::ROLE_SUPER_ADMIN && $roleCode !== PermissionCatalog::ROLE_MPZ) {
                $rawPerms = $customDecoded;
            } else {
                $decoded  = json_decode((string) $assignment['permissions_json'], true);
                $rawPerms = is_array($decoded) ? $decoded : [];
            }
            $perms = PermissionCatalog::sanitizeRuntimePermissions($roleCode, $rawPerms, $scopeMode);
            if (! in_array($permission, $perms, true)) {
                continue;
            }

            if ($scopeType === 'GLOBAL') {
                return null;
            }
            if ($scopeType === 'REGION' && ! empty($assignment['scope_region_id'])) {
                $regionIds[] = (int) $assignment['scope_region_id'];
            }
        }

        return array_values(array_unique($regionIds));
    }

    public function canAccessUnit(int $unitId, string $permission = 'mpz.read'): bool
    {
        $allowed = $this->accessibleUnitIds($permission);
        if ($allowed === null) {
            return true;
        }

        return in_array($unitId, $allowed, true);
    }

    public function resetCache(): void
    {
        $this->cachedUser  = null;
        $this->cacheLoaded = false;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadActiveAssignments(int $userId): array
    {
        $today = date('Y-m-d');
        $db        = Database::connect();
        $scopeCol  = $db->fieldExists('scope_mode', 'roles') ? 'r.scope_mode AS role_scope_mode,' : "'GLOBAL' AS role_scope_mode,";

        return $db->table('user_role_assignments ura')
            ->select("ura.*, r.code AS role_code, r.name AS role_name, {$scopeCol} r.permissions_json, g.name AS group_name, rg.name AS region_name", false)
            ->join('roles r', 'r.id = ura.role_id')
            ->join('mpz_groups g', 'g.id = ura.scope_group_id', 'left')
            ->join('regions rg', 'rg.id = ura.scope_region_id', 'left')
            ->where('ura.user_id', $userId)
            ->where('ura.revoked_at', null)
            ->where('r.is_active', 1)
            ->where('ura.valid_from <=', $today)
            ->groupStart()
                ->where('ura.valid_to', null)
                ->orWhere('ura.valid_to >=', $today)
            ->groupEnd()
            ->get()
            ->getResultArray();
    }

    /**
     * @param array<string, mixed> $user
     * @return array<string, mixed>
     */
    private function minimalActor(array $user): array
    {
        return [
            'id'         => (int) $user['id'],
            'email'      => $user['email'],
            'role_codes' => [],
        ];
    }
}
