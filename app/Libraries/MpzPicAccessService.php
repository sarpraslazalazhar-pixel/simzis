<?php

namespace App\Libraries;

use App\Models\InvitationModel;
use App\Models\MpzUnitModel;
use App\Models\RoleModel;
use App\Models\UserModel;
use App\Models\UserRoleAssignmentModel;
use Config\Database;
use InvalidArgumentException;
use RuntimeException;

class MpzPicAccessService
{
    private AuditService $audit;
    private InvitationService $invitations;

    public function __construct(?AuditService $audit = null, ?InvitationService $invitations = null)
    {
        helper('mpz');
        $this->audit       = $audit ?? new AuditService();
        $this->invitations = $invitations ?? new InvitationService($this->audit);
    }

    public function validatePasswordPolicy(string $password): ?string
    {
        $len = strlen($password);
        if ($len < 8 || $len > 128) {
            return 'Kata sandi PIC harus minimal 8 karakter (maksimal 128 karakter).';
        }

        return null;
    }

    public function generateTemporaryPassword(int $length = 12): string
    {
        $length  = max(10, min(32, $length));
        $upper   = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $lower   = 'abcdefghijkmnopqrstuvwxyz';
        $digits  = '23456789';
        $symbols = '@#%*-_+';
        $all     = $upper . $lower . $digits . $symbols;

        $pick = static function (string $alphabet): string {
            return $alphabet[random_int(0, strlen($alphabet) - 1)];
        };

        $chars = [$pick($upper), $pick($lower), $pick($digits), $pick($symbols)];
        while (count($chars) < $length) {
            $chars[] = $pick($all);
        }

        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j         = random_int(0, $i);
            $tmp       = $chars[$i];
            $chars[$i] = $chars[$j];
            $chars[$j] = $tmp;
        }

        return implode('', $chars);
    }

    /**
     * Syncs a PIC user's contact fields back to mpz_units ONLY when the user manages
     * strictly one active MPZ unit AND is the primary (earliest active) MPZ PIC for that unit.
     *
     * @param array{full_name?: string, email?: string, phone?: string|null} $profile
     * @param array<string, mixed>|null                                      $actor
     */
    public function syncPrimaryPicToUnit(int $userId, array $profile, ?array $actor = null): bool
    {
        $mpzRole = (new RoleModel())->where('code', 'mpz')->first();
        if ($mpzRole === null) {
            return false;
        }

        $db          = Database::connect();
        $activeUnits = $db->table('user_role_assignments ura')
            ->select('ura.id AS assignment_id, ura.scope_unit_id')
            ->join('mpz_units mu', 'mu.id = ura.scope_unit_id')
            ->where('ura.user_id', $userId)
            ->where('ura.role_id', (int) $mpzRole['id'])
            ->where('ura.scope_type', 'UNIT')
            ->where('ura.revoked_at', null)
            ->where('mu.deleted_at', null)
            ->get()
            ->getResultArray();

        if (count($activeUnits) !== 1) {
            return false;
        }

        $unitId = (int) ($activeUnits[0]['scope_unit_id'] ?? 0);
        if ($unitId <= 0) {
            return false;
        }

        $primary = $db->table('user_role_assignments ura')
            ->select('ura.user_id')
            ->join('users u', 'u.id = ura.user_id')
            ->where('ura.scope_type', 'UNIT')
            ->where('ura.scope_unit_id', $unitId)
            ->where('ura.role_id', (int) $mpzRole['id'])
            ->where('ura.revoked_at', null)
            ->where('u.deleted_at', null)
            ->orderBy('ura.id', 'ASC')
            ->limit(1)
            ->get()
            ->getRowArray();

        if ($primary === null || (int) $primary['user_id'] !== $userId) {
            return false;
        }

        $unitModel = new MpzUnitModel();
        $unit      = $unitModel->find($unitId);
        if ($unit === null) {
            return false;
        }

        $updates = [];
        if (array_key_exists('full_name', $profile)) {
            $name = trim((string) $profile['full_name']);
            if ($name !== '' && $name !== (string) ($unit['pic_name'] ?? '')) {
                $updates['pic_name'] = $name;
            }
        }
        if (array_key_exists('email', $profile)) {
            $email = strtolower(trim((string) $profile['email']));
            if ($email !== '' && ! str_ends_with($email, '@mpz.local') && $email !== strtolower((string) ($unit['email'] ?? ''))) {
                $updates['email'] = $email;
            }
        }
        if (array_key_exists('phone', $profile)) {
            $phone = trim((string) ($profile['phone'] ?? ''));
            $next  = $phone !== '' ? $phone : null;
            if ($next !== ($unit['phone'] ?? null)) {
                $updates['phone'] = $next;
            }
        }

        if ($updates === []) {
            return false;
        }

        $updates['updated_by'] = $actor['id'] ?? null;
        $unitModel->update($unitId, $updates);

        return true;
    }

    public function normalizeUsername(string $raw): string
    {
        return strtolower(trim($raw));
    }

    public function validateUsernameFormat(string $username): ?string
    {
        if (! preg_match('/^[a-z0-9][a-z0-9._-]{2,63}$/', $username)) {
            return 'Username PIC harus 3–64 karakter, diawali huruf atau angka, dan hanya memuat huruf kecil, angka, titik, garis bawah, atau tanda hubung.';
        }

        return null;
    }

    public function generateUniqueUsername(string $seed): string
    {
        $base = strtolower(trim($seed));
        if (str_contains($base, '@')) {
            $base = strstr($base, '@', true) ?: $base;
        }
        $base = (string) preg_replace('/[^a-z0-9._-]+/', '.', $base);
        $base = trim((string) preg_replace('/[._-]{2,}/', '.', $base), '._-');

        if ($base === '' || strlen($base) < 3) {
            $base = 'pic.' . ($base !== '' ? $base : bin2hex(random_bytes(3)));
        } elseif (! preg_match('/^[a-z0-9]/', $base)) {
            $base = 'pic.' . $base;
        }

        if (! str_starts_with($base, 'pic.') && strlen($base) < 6) {
            $base = 'pic.' . $base;
        }

        $base      = substr($base, 0, 48);
        $userModel = new UserModel();
        $candidate = $base;
        $suffix    = 2;

        while ($userModel->withDeleted()->where('username', $candidate)->first() !== null) {
            if ($suffix > 99) {
                $candidate = 'pic-' . bin2hex(random_bytes(4));
                continue;
            }
            $candidate = substr($base, 0, 44) . '-' . $suffix;
            $suffix++;
        }

        return $candidate;
    }

    /**
     * Creates an active PIC login account scoped strictly to the given MPZ unit (role: mpz).
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $actor
     *
     * @return array{user_id: int, email: string, username: string, full_name: string}
     */
    public function createDirectPicAccount(int $unitId, array $payload, array $actor, bool $manageTransaction = true): array
    {
        $unit    = $this->requireActiveUnit($unitId);
        $mpzRole = $this->requireMpzRole();

        $rawFullName = trim((string) ($payload['full_name'] ?? ''));
        $rawEmail    = trim((string) ($payload['email'] ?? ''));
        $phone       = trim((string) ($payload['phone'] ?? ''));
        $password    = (string) ($payload['password'] ?? '');
        $reason      = trim((string) ($payload['reason'] ?? '')) ?: 'Pembuatan akun PIC unit MPZ';
        $rawUser     = $this->normalizeUsername((string) ($payload['username'] ?? ''));
        $allowFallbackIdentity = ! empty($payload['allow_fallback_identity']);

        $fullName = $rawFullName !== ''
            ? $rawFullName
            : ($allowFallbackIdentity ? mb_substr('PIC ' . (string) $unit['name'], 0, 150) : '');

        if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 150) {
            throw new InvalidArgumentException('Nama lengkap PIC wajib diisi (2–150 karakter).');
        }
        if (strlen($phone) > 40) {
            throw new InvalidArgumentException('Nomor telepon PIC maksimal 40 karakter.');
        }
        if (! mpz_phone_is_valid($phone)) {
            throw new InvalidArgumentException('Nomor telepon PIC hanya boleh berisi angka, spasi, +, -, titik, dan tanda kurung.');
        }

        $pwError = $this->validatePasswordPolicy($password);
        if ($pwError !== null) {
            throw new InvalidArgumentException($pwError);
        }

        if (array_key_exists('password_confirmation', $payload) && (string) $payload['password_confirmation'] !== $password) {
            throw new InvalidArgumentException('Konfirmasi kata sandi PIC tidak cocok.');
        }

        $userModel = new UserModel();
        if ($rawUser !== '') {
            $userError = $this->validateUsernameFormat($rawUser);
            if ($userError !== null) {
                throw new InvalidArgumentException($userError);
            }
            if ($userModel->withDeleted()->where('username', $rawUser)->first() !== null) {
                throw new InvalidArgumentException('Username ' . $rawUser . ' sudah digunakan. Pilih username lain.');
            }
            $username = $rawUser;
        } else {
            $emailSeed = $this->extractPrimaryEmail($rawEmail);
            $username  = $this->generateUniqueUsername($emailSeed !== '' ? $emailSeed : $fullName);
        }

        $email = $this->extractPrimaryEmail($rawEmail);
        if ($email === '' && $allowFallbackIdentity) {
            $email = $this->generateInternalEmail($username);
        }

        if ($email === '' || strlen($email) > 191 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Email login PIC tidak valid.');
        }

        if ($userModel->withDeleted()->where('email', $email)->first() !== null) {
            throw new InvalidArgumentException('Email ' . $email . ' sudah terdaftar sebagai akun. Gunakan mode Tugaskan Akun Terdaftar untuk menautkan akun ini ke unit MPZ.');
        }

        $db = Database::connect();
        if ($manageTransaction) {
            $db->transBegin();
        }

        try {
            $nowUtc = gmdate('Y-m-d H:i:s');
            $mustChange = array_key_exists('must_change_password', $payload) ? (bool) $payload['must_change_password'] : true;
            $userId = $userModel->insert([
                'email'                 => $email,
                'username'              => $username,
                'full_name'             => $fullName,
                'phone'                 => $phone !== '' ? $phone : null,
                'password_hash'         => password_hash($password, PASSWORD_DEFAULT),
                'must_change_password'  => $mustChange ? 1 : 0,
                'status'                => 'ACTIVE',
                'email_verified_at'     => $nowUtc,
                'failed_login_attempts' => 0,
            ], true);

            if ($userId === false || (int) $userId <= 0) {
                throw new RuntimeException('Gagal menyimpan akun PIC baru.');
            }
            $userId = (int) $userId;

            $assignmentId = (new UserRoleAssignmentModel())->insert([
                'user_id'         => $userId,
                'role_id'         => (int) $mpzRole['id'],
                'scope_type'      => 'UNIT',
                'scope_unit_id'   => $unitId,
                'scope_region_id' => null,
                'valid_from'      => date('Y-m-d'),
                'assigned_reason' => $reason,
                'assigned_by'     => $actor['id'] ?? null,
            ], true);

            if ($assignmentId === false) {
                throw new RuntimeException('Gagal menyimpan penugasan peran PIC.');
            }

            if ($manageTransaction) {
                if ($db->transStatus() === false) {
                    throw new RuntimeException('Gagal menyelesaikan transaksi pembuatan akun PIC.');
                }
                $db->transCommit();
            }

            $this->audit->log(
                'MPZ_PIC_ACCOUNT_CREATE',
                'MPZ_UNIT',
                (string) $unitId,
                'SUCCESS',
                $reason,
                [
                    'user_id'   => $userId,
                    'email'     => $email,
                    'username'  => $username,
                    'role_code' => 'mpz',
                ],
                $actor
            );

            return [
                'user_id'   => $userId,
                'email'     => $email,
                'username'  => $username,
                'full_name' => $fullName,
            ];
        } catch (\Throwable $e) {
            if ($manageTransaction) {
                $db->transRollback();
            }
            throw $e;
        }
    }

    /**
     * Creates a single-use 72-hour activation link for a PIC scoped strictly to the given MPZ unit.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $actor
     *
     * @return array{invitation: array<string, mixed>, token: string, activation_url: string}
     */
    public function invitePic(int $unitId, array $payload, array $actor): array
    {
        $this->requireActiveUnit($unitId);
        $mpzRole = $this->requireMpzRole();

        $fullName = trim((string) ($payload['full_name'] ?? ''));
        $email    = strtolower(trim((string) ($payload['email'] ?? '')));
        $phone    = trim((string) ($payload['phone'] ?? ''));
        $reason   = trim((string) ($payload['reason'] ?? '')) ?: 'Undangan aktivasi akun PIC unit MPZ';

        if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 150) {
            throw new InvalidArgumentException('Nama lengkap PIC wajib diisi (2–150 karakter).');
        }
        if ($email === '' || strlen($email) > 191 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Email penerima undangan PIC tidak valid.');
        }
        if (strlen($phone) > 40) {
            throw new InvalidArgumentException('Nomor telepon PIC maksimal 40 karakter.');
        }
        if (! mpz_phone_is_valid($phone)) {
            throw new InvalidArgumentException('Nomor telepon PIC hanya boleh berisi angka, spasi, +, -, titik, dan tanda kurung.');
        }

        if ((new UserModel())->withDeleted()->where('email', $email)->first() !== null) {
            throw new InvalidArgumentException('Email ' . $email . ' sudah memiliki akun. Gunakan mode Tugaskan Akun Terdaftar untuk memberi akses ke unit MPZ ini.');
        }

        $existingInvite = (new InvitationModel())
            ->where('email', $email)
            ->where('scope_type', 'UNIT')
            ->where('scope_unit_id', $unitId)
            ->where('status', 'SENT')
            ->where('expires_at >', gmdate('Y-m-d H:i:s'))
            ->first();

        if ($existingInvite !== null) {
            throw new InvalidArgumentException('Undangan aktivasi untuk ' . $email . ' pada unit ini masih aktif. Cabut undangan sebelumnya jika ingin membuat tautan baru.');
        }

        $created = $this->invitations->create([
            'email'           => $email,
            'full_name'       => $fullName,
            'phone'           => $phone !== '' ? $phone : null,
            'role_id'         => (int) $mpzRole['id'],
            'scope_type'      => 'UNIT',
            'scope_unit_id'   => $unitId,
            'scope_region_id' => null,
            'reason'          => $reason,
        ], $actor);

        return [
            'invitation'     => $created['invitation'],
            'token'          => $created['token'],
        ];
    }

    /**
     * Links an already-registered active user as a PIC (role: mpz, scope: UNIT) for the given MPZ unit.
     *
     * @param array<string, mixed> $actor
     *
     * @return array{user_id: int, email: string, username: string, full_name: string}
     */
    public function assignExistingUserByIdentifier(int $unitId, string $identifier, string $reason, array $actor): array
    {
        $this->requireActiveUnit($unitId);
        $mpzRole = $this->requireMpzRole();

        $normalized = strtolower(trim($identifier));
        if ($normalized === '') {
            throw new InvalidArgumentException('Masukkan email atau username akun yang sudah terdaftar.');
        }

        $field = str_contains($normalized, '@') ? 'email' : 'username';
        $user  = (new UserModel())->where($field, $normalized)->first();
        if ($user === null) {
            throw new InvalidArgumentException('Akun dengan email atau username tersebut tidak ditemukan.');
        }

        if (($user['status'] ?? '') !== 'ACTIVE') {
            throw new InvalidArgumentException('Akun tersebut sedang tidak aktif dan tidak dapat ditugaskan sebagai PIC.');
        }

        $assignmentModel = new UserRoleAssignmentModel();
        $duplicate       = $assignmentModel
            ->where('user_id', (int) $user['id'])
            ->where('role_id', (int) $mpzRole['id'])
            ->where('scope_type', 'UNIT')
            ->where('scope_unit_id', $unitId)
            ->where('revoked_at', null)
            ->first();

        if ($duplicate !== null) {
            throw new InvalidArgumentException('Akun tersebut sudah terdaftar sebagai PIC aktif pada unit MPZ ini.');
        }

        $note = trim($reason) !== '' ? trim($reason) : 'Penugasan akun terdaftar sebagai PIC unit MPZ';
        $assignmentModel->insert([
            'user_id'         => (int) $user['id'],
            'role_id'         => (int) $mpzRole['id'],
            'scope_type'      => 'UNIT',
            'scope_unit_id'   => $unitId,
            'scope_region_id' => null,
            'valid_from'      => date('Y-m-d'),
            'assigned_reason' => $note,
            'assigned_by'     => $actor['id'] ?? null,
        ]);

        $this->audit->log(
            'MPZ_PIC_ASSIGN',
            'MPZ_UNIT',
            (string) $unitId,
            'SUCCESS',
            $note,
            [
                'user_id'   => (int) $user['id'],
                'email'     => $user['email'],
                'username'  => $user['username'] ?? '',
                'role_code' => 'mpz',
            ],
            $actor
        );

        return [
            'user_id'   => (int) $user['id'],
            'email'     => (string) $user['email'],
            'username'  => (string) ($user['username'] ?? ''),
            'full_name' => (string) $user['full_name'],
        ];
    }

    /**
     * Revokes an active unit-scoped mpz role assignment for a specific unit.
     *
     * @param array<string, mixed> $actor
     *
     * @return array<string, mixed>
     */
    public function revokePicAssignment(int $unitId, int $assignmentId, string $reason, array $actor): array
    {
        $mpzRole = $this->requireMpzRole();
        $model   = new UserRoleAssignmentModel();

        $assignment = $model
            ->where('id', $assignmentId)
            ->where('scope_type', 'UNIT')
            ->where('scope_unit_id', $unitId)
            ->where('role_id', (int) $mpzRole['id'])
            ->where('revoked_at', null)
            ->first();

        if ($assignment === null) {
            throw new RuntimeException('Penugasan PIC aktif pada unit ini tidak ditemukan atau sudah dicabut.');
        }

        $note = trim($reason) !== '' ? trim($reason) : 'Pencabutan akses PIC unit MPZ';
        $model->update($assignmentId, [
            'revoked_at' => gmdate('Y-m-d H:i:s'),
            'revoked_by' => $actor['id'] ?? null,
        ]);

        $this->audit->log(
            'MPZ_PIC_REVOKE',
            'MPZ_UNIT',
            (string) $unitId,
            'SUCCESS',
            $note,
            [
                'assignment_id' => $assignmentId,
                'user_id'       => (int) $assignment['user_id'],
                'role_code'     => 'mpz',
            ],
            $actor
        );

        return $assignment;
    }

    /**
     * Revokes a pending unit-scoped mpz invitation belonging strictly to the given unit.
     *
     * @param array<string, mixed> $actor
     */
    public function revokeUnitInvitation(int $unitId, int $invitationId, string $reason, array $actor): void
    {
        $mpzRole    = $this->requireMpzRole();
        $invitation = (new InvitationModel())
            ->where('id', $invitationId)
            ->where('scope_type', 'UNIT')
            ->where('scope_unit_id', $unitId)
            ->where('role_id', (int) $mpzRole['id'])
            ->where('status', 'SENT')
            ->first();

        if ($invitation === null) {
            throw new RuntimeException('Undangan aktif pada unit ini tidak ditemukan atau sudah tidak berlaku.');
        }

        $note = trim($reason) !== '' ? trim($reason) : 'Undangan PIC dicabut dari halaman Data MPZ';
        $this->invitations->revoke($invitationId, $actor, $note);
    }

    /**
     * Revokes all active unit-scoped role assignments and pending invitations when an MPZ unit is soft-deleted.
     *
     * @param array<string, mixed> $actor
     *
     * @return array{revoked_assignments: int, revoked_invitations: int}
     */
    public function revokeAllForDeletedUnit(int $unitId, string $reason, array $actor): array
    {
        $nowUtc          = gmdate('Y-m-d H:i:s');
        $assignmentModel = new UserRoleAssignmentModel();
        $active          = $assignmentModel
            ->where('scope_type', 'UNIT')
            ->where('scope_unit_id', $unitId)
            ->where('revoked_at', null)
            ->findAll();

        if (! empty($active)) {
            $assignmentModel
                ->where('scope_type', 'UNIT')
                ->where('scope_unit_id', $unitId)
                ->where('revoked_at', null)
                ->set([
                    'revoked_at' => $nowUtc,
                    'revoked_by' => $actor['id'] ?? null,
                ])
                ->update();
        }

        $invitationModel = new InvitationModel();
        $pending         = $invitationModel
            ->where('scope_type', 'UNIT')
            ->where('scope_unit_id', $unitId)
            ->where('status', 'SENT')
            ->findAll();

        if (! empty($pending)) {
            $invitationModel
                ->where('scope_type', 'UNIT')
                ->where('scope_unit_id', $unitId)
                ->where('status', 'SENT')
                ->set([
                    'status' => 'REVOKED',
                    'reason' => 'Unit MPZ dihapus: ' . $reason,
                ])
                ->update();
        }

        return [
            'revoked_assignments' => count($active),
            'revoked_invitations' => count($pending),
        ];
    }

    /**
     * Updates the primary active PIC's username and/or password from the quick Edit MPZ modal,
     * or creates a new direct PIC account if the unit has none yet and credentials are provided.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $actor
     *
     * @return array{action: string, user_id: int, username: string}|null
     */
    public function syncPrimaryPicCredentials(int $unitId, array $payload, array $actor): ?array
    {
        $rawUsername = $this->normalizeUsername((string) ($payload['username'] ?? ''));
        $rawPassword = (string) ($payload['password'] ?? '');

        if ($rawUsername === '' && $rawPassword === '') {
            return null;
        }

        $this->requireActiveUnit($unitId);
        $mpzRole = $this->requireMpzRole();
        $db      = Database::connect();

        $primary = $db->table('user_role_assignments ura')
            ->select('ura.id AS assignment_id, u.id AS user_id, u.username, u.email, u.full_name')
            ->join('users u', 'u.id = ura.user_id')
            ->where('ura.scope_type', 'UNIT')
            ->where('ura.scope_unit_id', $unitId)
            ->where('ura.role_id', (int) $mpzRole['id'])
            ->where('ura.revoked_at', null)
            ->where('u.status', 'ACTIVE')
            ->where('u.deleted_at', null)
            ->orderBy('ura.id', 'ASC')
            ->get()
            ->getRowArray();

        if ($primary === null) {
            if ($rawPassword === '') {
                throw new InvalidArgumentException('Isi Password (minimal 8 karakter) untuk membuat akun login PIC baru pada unit ini.');
            }

            $created = $this->createDirectPicAccount($unitId, [
                'full_name'               => (string) ($payload['full_name'] ?? ''),
                'email'                   => (string) ($payload['email'] ?? ''),
                'phone'                   => (string) ($payload['phone'] ?? ''),
                'username'                => $rawUsername,
                'password'                => $rawPassword,
                'reason'                  => 'Pembuatan akun PIC melalui pembaruan Data MPZ',
                'allow_fallback_identity' => true,
            ], $actor, false);

            return [
                'action'   => 'created',
                'user_id'  => $created['user_id'],
                'username' => $created['username'],
            ];
        }

        $userId    = (int) $primary['user_id'];
        $userModel = new UserModel();
        $updates   = [];
        $changed   = [];

        if ($rawUsername !== '' && $rawUsername !== strtolower((string) ($primary['username'] ?? ''))) {
            $userError = $this->validateUsernameFormat($rawUsername);
            if ($userError !== null) {
                throw new InvalidArgumentException($userError);
            }
            $collision = $userModel->withDeleted()
                ->where('username', $rawUsername)
                ->where('id !=', $userId)
                ->first();
            if ($collision !== null) {
                throw new InvalidArgumentException('Username ' . $rawUsername . ' sudah digunakan. Pilih username lain.');
            }
            $updates['username'] = $rawUsername;
            $changed[]           = 'username';
        }

        if ($rawPassword !== '') {
            $pwError = $this->validatePasswordPolicy($rawPassword);
            if ($pwError !== null) {
                throw new InvalidArgumentException($pwError);
            }
            $updates['password_hash']         = password_hash($rawPassword, PASSWORD_DEFAULT);
            $updates['failed_login_attempts'] = 0;
            $updates['locked_until']          = null;
            $changed[]                        = 'password';
        }

        if ($updates === []) {
            return null;
        }

        $userModel->update($userId, $updates);

        $this->audit->log(
            in_array('password', $changed, true) ? 'MPZ_PIC_CREDENTIALS_RESET' : 'MPZ_PIC_USERNAME_UPDATE',
            'MPZ_UNIT',
            (string) $unitId,
            'SUCCESS',
            'Pembaruan kredensial akun PIC melalui Edit MPZ',
            [
                'user_id'  => $userId,
                'username' => $updates['username'] ?? (string) ($primary['username'] ?? ''),
                'changed'  => $changed,
            ],
            $actor
        );

        return [
            'action'   => 'updated',
            'user_id'  => $userId,
            'username' => (string) ($updates['username'] ?? ($primary['username'] ?? '')),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function requireActiveUnit(int $unitId): array
    {
        $unit = (new MpzUnitModel())->find($unitId);
        if ($unit === null) {
            throw new RuntimeException('Unit MPZ tidak ditemukan atau sudah dihapus.');
        }

        return $unit;
    }

    /**
     * @return array<string, mixed>
     */
    private function requireMpzRole(): array
    {
        $role = (new RoleModel())->where('code', 'mpz')->first();
        if ($role === null) {
            throw new RuntimeException('Role Mitra MPZ belum tersedia di sistem.');
        }

        return $role;
    }

    private function extractPrimaryEmail(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }

        $parts = preg_split('/[,;\s]+/', $raw) ?: [];
        foreach ($parts as $part) {
            $candidate = strtolower(trim($part));
            if ($candidate !== '' && strlen($candidate) <= 191 && filter_var($candidate, FILTER_VALIDATE_EMAIL) !== false) {
                return $candidate;
            }
        }

        return strtolower($raw);
    }

    private function generateInternalEmail(string $username): string
    {
        $userModel = new UserModel();
        $base      = preg_replace('/[^a-z0-9._-]+/', '', strtolower($username)) ?: 'pic';
        $candidate = $base . '@mpz.local';
        $suffix    = 2;

        while ($userModel->withDeleted()->where('email', $candidate)->first() !== null) {
            $candidate = $base . '-' . $suffix . '@mpz.local';
            $suffix++;
        }

        return $candidate;
    }
}
