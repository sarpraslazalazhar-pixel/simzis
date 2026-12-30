<?php

namespace App\Controllers;

use App\Libraries\AccountNotificationService;
use App\Libraries\MpzPicAccessService;
use App\Libraries\PermissionCatalog;
use App\Models\MpzUnitModel;
use App\Models\RoleModel;
use App\Models\UserModel;
use App\Models\UserRoleAssignmentModel;
use Config\Database;

class UserAccessController extends BaseController
{
    public function users()
    {
        $canManageAdmins = $this->auth->hasPermission('users.manage');
        $requestedTab    = strtolower(trim((string) ($this->request->getGet('tab') ?? '')));

        if (! $canManageAdmins && $requestedTab === 'admin') {
            return $this->forbiddenResponse(
                'Admin LAZ hanya memiliki izin mengelola akun Pengguna MPZ.',
                'USER_MANAGEMENT',
                'admin'
            );
        }

        $activeTab = in_array($requestedTab, ['mpz', 'admin'], true)
            ? $requestedTab
            : 'mpz';

        $q            = trim((string) ($this->request->getGet('q') ?? ''));
        $status       = strtoupper(trim((string) ($this->request->getGet('status') ?? '')));
        $unitId       = (int) ($this->request->getGet('unit_id') ?? 0);
        $createUnitId = (int) ($this->request->getGet('create_unit') ?? 0);
        $roleCode     = strtolower(trim((string) ($this->request->getGet('role_code') ?? '')));

        if (! in_array($status, ['ACTIVE', 'SUSPENDED', 'REVOKED', 'LOCKED'], true)) {
            $status = '';
        }

        $db = Database::connect();
        $allUsers = $db->table('users')
            ->select('id, username, email, full_name, phone, status, must_change_password, custom_permissions_json, email_verified_at, last_login_at, failed_login_attempts, locked_until, created_at')
            ->where('deleted_at', null)
            ->orderBy('full_name', 'ASC')
            ->get()
            ->getResultArray();

        $allAssignments = $db->table('user_role_assignments ura')
            ->select('ura.*, r.name AS role_name, r.code AS role_code, r.permissions_json, u.name AS unit_name, rg.name AS region_name, g.name AS group_name')
            ->join('roles r', 'r.id = ura.role_id')
            ->join('mpz_units u', 'u.id = ura.scope_unit_id', 'left')
            ->join('regions rg', 'rg.id = ura.scope_region_id', 'left')
            ->join('mpz_groups g', 'g.id = ura.scope_group_id', 'left')
            ->where('ura.revoked_at', null)
            ->where('r.is_active', 1)
            ->orderBy('ura.created_at', 'DESC')
            ->get()
            ->getResultArray();

        $assignmentsByUser = [];
        foreach ($allAssignments as $a) {
            $assignmentsByUser[(int) $a['user_id']][] = $a;
        }

        $nowUtc     = gmdate('Y-m-d H:i:s');
        $mpzUsers   = [];
        $adminUsers = [];

        foreach ($allUsers as $u) {
            $uid            = (int) $u['id'];
            $userAssigns    = $assignmentsByUser[$uid] ?? [];
            $u['is_locked'] = ! empty($u['locked_until']) && $u['locked_until'] > $nowUtc;

            if ($this->isMpzOnlyAssignments($userAssigns)) {
                $mpzUsers[] = $u;
            } else {
                $adminUsers[] = $u;
            }
        }

        $pool          = $activeTab === 'mpz' ? $mpzUsers : $adminUsers;
        $filteredUsers = array_values(array_filter($pool, function (array $u) use ($q, $status, $unitId, $roleCode, $activeTab, $assignmentsByUser): bool {
            $assigns = $assignmentsByUser[(int) $u['id']] ?? [];

            if ($status === 'LOCKED' && empty($u['is_locked'])) {
                return false;
            }
            if ($status !== '' && $status !== 'LOCKED' && strtoupper((string) ($u['status'] ?? '')) !== $status) {
                return false;
            }

            if ($activeTab === 'mpz' && $unitId > 0) {
                $hasUnit = false;
                foreach ($assigns as $a) {
                    if ((int) ($a['scope_unit_id'] ?? 0) === $unitId) {
                        $hasUnit = true;
                        break;
                    }
                }
                if (! $hasUnit) {
                    return false;
                }
            }

            if ($activeTab === 'admin' && $roleCode !== '') {
                $hasRole = false;
                foreach ($assigns as $a) {
                    if (strtolower((string) ($a['role_code'] ?? '')) === $roleCode) {
                        $hasRole = true;
                        break;
                    }
                }
                if (! $hasRole) {
                    return false;
                }
            }

            if ($q !== '') {
                $haystackParts = [
                    (string) ($u['full_name'] ?? ''),
                    (string) ($u['username'] ?? ''),
                    (string) ($u['email'] ?? ''),
                    (string) ($u['phone'] ?? ''),
                ];
                foreach ($assigns as $a) {
                    $haystackParts[] = (string) ($a['unit_name'] ?? '');
                    $haystackParts[] = (string) ($a['role_name'] ?? '');
                }
                $haystack = mb_strtolower(implode(' ', $haystackParts));
                if (! str_contains($haystack, mb_strtolower($q))) {
                    return false;
                }
            }

            return true;
        }));

        $allRoles   = (new RoleModel())->where('is_active', 1)->orderBy('name', 'ASC')->findAll();
        $adminRoles = array_values(array_filter($allRoles, static fn (array $r): bool => ($r['code'] ?? '') !== 'mpz'));

        // Order core admin roles consistently, followed by custom roles.
        $roleOrder = array_flip(PermissionCatalog::ACTIVE_ROLE_CODES);
        usort($adminRoles, static function (array $a, array $b) use ($roleOrder): int {
            $oa = $roleOrder[$a['code']] ?? 99;
            $ob = $roleOrder[$b['code']] ?? 99;
            return $oa !== $ob ? ($oa <=> $ob) : strcmp((string) $a['name'], (string) $b['name']);
        });

        $regions = $db->table('regions rg')
            ->select('rg.id, rg.code, rg.name, rg.province, rg.relationship_type, COUNT(DISTINCT u.id) AS unit_count')
            ->join('mpz_units u', 'u.region_id = rg.id AND u.deleted_at IS NULL AND u.partnership_status != \'INACTIVE\'', 'left')
            ->where('rg.status', 'ACTIVE')
            ->groupBy('rg.id')
            ->orderBy('rg.name', 'ASC')
            ->get()
            ->getResultArray();
        $regionNameMap = [];
        foreach ($regions as $rg) {
            $regionNameMap[(int) $rg['id']] = (string) $rg['name'];
        }

        $units = $db->table('mpz_units u')
            ->select('u.id, u.code, u.name, u.pic_name, u.email, u.phone, u.province, u.city, u.district, u.subdistrict, u.region_id, rg.name AS region_name, c.name AS category_name, c.code AS category_code, c.entity_group')
            ->join('mpz_categories c', 'c.id = u.category_id', 'left')
            ->join('regions rg', 'rg.id = u.region_id', 'left')
            ->where('u.deleted_at', null)
            ->where('u.partnership_status !=', 'INACTIVE')
            ->orderBy('u.name', 'ASC')
            ->get()
            ->getResultArray();

        $activeMpzUserIds = [];
        foreach ($allUsers as $u) {
            if (($u['status'] ?? '') === 'ACTIVE') {
                $activeMpzUserIds[(int) $u['id']] = true;
            }
        }

        $unitHasActivePic  = [];
        $unitAccountCount  = [];
        $unitIdsByUser     = [];
        $regionIdsByUser   = [];
        $directUnitByKoord = [];
        $regionIdsByUnit   = [];
        foreach ($units as $un) {
            $prov = trim((string) ($un['province'] ?? ''));
            if ($prov !== '') {
                $regionIdsByUnit[$prov][] = (int) $un['id'];
            }
        }
        ksort($regionIdsByUnit);

        foreach ($allAssignments as $a) {
            $uid   = (int) $a['user_id'];
            $rc    = (string) ($a['role_code'] ?? '');
            $st    = strtoupper((string) ($a['scope_type'] ?? ''));
            $unId  = (int) ($a['scope_unit_id'] ?? 0);
            $regId = (int) ($a['scope_region_id'] ?? 0);

            if ($rc === 'mpz' && $st === 'UNIT' && $unId > 0) {
                $unitIdsByUser[$uid][] = $unId;
                if (isset($activeMpzUserIds[$uid])) {
                    $unitHasActivePic[$unId] = true;
                    $unitAccountCount[$unId] = ($unitAccountCount[$unId] ?? 0) + 1;
                }
            } elseif ($st === 'REGION' && $regId > 0) {
                $regionIdsByUser[$uid][] = $regId;
                $regUnits = (new MpzUnitModel())
                    ->select('id')
                    ->where('region_id', $regId)
                    ->findAll();
                foreach ($regUnits as $ru) {
                    $unitIdsByUser[$uid][] = (int) $ru['id'];
                }
            } elseif ($st === 'UNIT' && $unId > 0) {
                $directUnitByKoord[$uid][] = $unId;
                $unitIdsByUser[$uid][]     = $unId;
            } elseif ($st === 'GROUP' && ! empty($a['scope_group_id'])) {
                $today    = date('Y-m-d');
                $grpUnits = $db->table('mpz_group_members gm')
                    ->select('gm.unit_id')
                    ->join('mpz_units mu', 'mu.id = gm.unit_id')
                    ->where('gm.group_id', (int) $a['scope_group_id'])
                    ->where('mu.deleted_at', null)
                    ->where('gm.valid_from <=', $today)
                    ->groupStart()
                        ->where('gm.valid_to', null)
                        ->orWhere('gm.valid_to >=', $today)
                    ->groupEnd()
                    ->get()
                    ->getResultArray();
                foreach ($grpUnits as $gu) {
                    $unitIdsByUser[$uid][] = (int) $gu['unit_id'];
                }
            }
        }
        foreach ($unitIdsByUser as $uid => $ids) {
            $unitIdsByUser[$uid] = array_values(array_unique($ids));
        }
        foreach ($regionIdsByUser as $uid => $ids) {
            $regionIdsByUser[$uid] = array_values(array_unique($ids));
        }
        foreach ($directUnitByKoord as $uid => $ids) {
            $directUnitByKoord[$uid] = array_values(array_unique($ids));
        }

        // Precompute primary role code, scope mode, menu modes, and summary badges for Admin tab.
        $primaryRoleByUser   = [];
        $menuModesByUser     = [];
        $accessSummaryByUser = [];
        $roleScopeModes      = [];
        $roleDefaultModes    = [];
        foreach ($adminRoles as $ar) {
            $rc                  = (string) $ar['code'];
            $scMode              = PermissionCatalog::scopeModeForRole($rc, $ar['scope_mode'] ?? null);
            $roleScopeModes[$rc] = $scMode;
            if ($rc === PermissionCatalog::ROLE_SUPER_ADMIN) {
                $roleDefaultModes[$rc] = PermissionCatalog::defaultMenuModesForRole(PermissionCatalog::ROLE_SUPER_ADMIN);
            } else {
                $decoded = json_decode((string) ($ar['permissions_json'] ?? '[]'), true);
                $perms   = PermissionCatalog::sanitizeRuntimePermissions($rc, is_array($decoded) ? $decoded : [], $scMode);
                $roleDefaultModes[$rc] = PermissionCatalog::permissionsToMenuModes($perms);
            }
        }

        foreach ($adminUsers as $u) {
            $uid     = (int) $u['id'];
            $assigns = $assignmentsByUser[$uid] ?? [];
            $primary = $assigns[0] ?? null;
            $rCode   = (string) ($primary['role_code'] ?? '');
            $rScope  = $roleScopeModes[$rCode] ?? 'GLOBAL';
            $primaryRoleByUser[$uid] = $rCode;

            if ($rCode === PermissionCatalog::ROLE_SUPER_ADMIN) {
                $effPerms = PermissionCatalog::allPermissionKeys();
            } elseif (! empty($u['custom_permissions_json']) && is_string($u['custom_permissions_json'])) {
                $decoded  = json_decode($u['custom_permissions_json'], true);
                $effPerms = PermissionCatalog::sanitizeRuntimePermissions($rCode, is_array($decoded) ? $decoded : [], $rScope);
            } else {
                $decoded  = json_decode((string) ($primary['permissions_json'] ?? '[]'), true);
                $effPerms = PermissionCatalog::sanitizeRuntimePermissions($rCode, is_array($decoded) ? $decoded : [], $rScope);
            }

            $menuModesByUser[$uid]     = $rCode === PermissionCatalog::ROLE_SUPER_ADMIN
                ? PermissionCatalog::defaultMenuModesForRole(PermissionCatalog::ROLE_SUPER_ADMIN)
                : PermissionCatalog::permissionsToMenuModes($effPerms);
            $accessSummaryByUser[$uid] = PermissionCatalog::summarizeMenuAccess($rCode, $effPerms);
        }

        $unitsWithoutAccount = array_values(array_filter(
            $units,
            static fn (array $un): bool => ! isset($unitHasActivePic[(int) $un['id']])
        ));

        $prefillUnitId = 0;
        if ($activeTab === 'mpz' && $createUnitId > 0) {
            foreach ($units as $un) {
                if ((int) $un['id'] === $createUnitId) {
                    $prefillUnitId = $createUnitId;
                    break;
                }
            }
        }

        return $this->renderView('access/users', [
            'pageTitle'           => 'Manajemen Pengguna',
            'activeMenu'          => 'pengguna',
            'activeTab'           => $activeTab,
            'canManageAdmins'     => $canManageAdmins,
            'users'               => $filteredUsers,
            'assignmentsByUser'   => $assignmentsByUser,
            'unitIdsByUser'       => $unitIdsByUser,
            'directUnitByKoord'   => $directUnitByKoord,
            'regionIdsByUser'     => $regionIdsByUser,
            'regionNameMap'       => $regionNameMap,
            'regions'             => $regions,
            'unitAccountCount'    => $unitAccountCount,
            'unitsWithoutAccount' => $unitsWithoutAccount,
            'provinceUnitMap'     => $regionIdsByUnit,
            'prefillUnitId'       => $prefillUnitId,
            'counts'              => [
                'mpz'     => count($mpzUsers),
                'no_acct' => count($unitsWithoutAccount),
                'admin'   => count($adminUsers),
            ],
            'filters'             => [
                'q'         => $q,
                'status'    => $status,
                'unit_id'   => $unitId,
                'role_code' => $roleCode,
            ],
            'adminRoles'          => $adminRoles,
            'roleScopeModes'      => $roleScopeModes,
            'menuModules'         => PermissionCatalog::menuModules(),
            'roleDefaultModes'    => $roleDefaultModes,
            'primaryRoleByUser'   => $primaryRoleByUser,
            'menuModesByUser'     => $menuModesByUser,
            'accessSummaryByUser' => $accessSummaryByUser,
            'units'               => $units,
            'reopenDialog'        => (string) (session()->getFlashdata('reopen_dialog') ?? ''),
        ]);
    }

    public function storeUser()
    {
        $canManageAdmins = $this->auth->hasPermission('users.manage');
        $targetGroup     = strtolower(trim((string) ($this->request->getPost('user_group') ?? 'mpz')));
        if (! in_array($targetGroup, ['mpz', 'admin'], true)) {
            $targetGroup = 'mpz';
        }

        if ($targetGroup === 'admin' && ! $canManageAdmins) {
            return $this->forbiddenResponse(
                'Admin LAZ hanya diizinkan membuat akun Pengguna MPZ.',
                'USER',
                null
            );
        }

        $sendEmail = $this->parseCheckboxBool($this->request->getPost('send_email'));
        $unitIds   = $this->extractSubmittedUnitIds();

        $safeOld = [
            'user_group' => $targetGroup,
            'full_name'  => trim((string) ($this->request->getPost('full_name') ?? '')),
            'username'   => trim((string) ($this->request->getPost('username') ?? '')),
            'email'      => trim((string) ($this->request->getPost('email') ?? '')),
            'phone'      => trim((string) ($this->request->getPost('phone') ?? '')),
            'unit_ids'   => $unitIds,
            'unit_id'    => $unitIds[0] ?? 0,
            'role_id'    => (int) ($this->request->getPost('role_id') ?? 0),
            'menu_modes' => is_array($this->request->getPost('menu_modes')) ? $this->request->getPost('menu_modes') : [],
            'reason'     => trim((string) ($this->request->getPost('reason') ?? '')),
            'send_email' => $sendEmail,
        ];

        $actor      = $this->auth->currentUser();
        $picService = new MpzPicAccessService($this->audit);
        $notifier   = new AccountNotificationService($this->audit);
        $password   = (string) ($this->request->getPost('password') ?? '');
        $confirm    = (string) ($this->request->getPost('password_confirmation') ?? '');

        if ($targetGroup === 'mpz') {
            if ($unitIds === []) {
                return redirect()->to('/akses/pengguna?tab=mpz')
                    ->with('error', 'Pilih minimal 1 unit MPZ untuk akun Pengguna MPZ.')
                    ->with('user_form_old', $safeOld)
                    ->with('reopen_dialog', 'add-user-dialog');
            }

            $selectedUnits = $this->resolveActiveUnits($unitIds);
            if (count($selectedUnits) !== count($unitIds)) {
                return redirect()->to('/akses/pengguna?tab=mpz')
                    ->with('error', 'Salah satu unit MPZ yang dipilih tidak ditemukan atau sudah dihapus.')
                    ->with('user_form_old', $safeOld)
                    ->with('reopen_dialog', 'add-user-dialog');
            }

            $mpzRole = (new RoleModel())->where('code', 'mpz')->where('is_active', 1)->first();
            if ($mpzRole === null) {
                return redirect()->to('/akses/pengguna?tab=mpz')
                    ->with('error', 'Role Mitra MPZ belum tersedia di sistem.')
                    ->with('user_form_old', $safeOld)
                    ->with('reopen_dialog', 'add-user-dialog');
            }

            $db = Database::connect();
            $db->transBegin();

            try {
                $primaryUnitId = $unitIds[0];
                $reason        = $safeOld['reason'] !== '' ? $safeOld['reason'] : 'Pembuatan akun MPZ dari Manajemen Pengguna';
                $picPayload    = [
                    'full_name'            => $safeOld['full_name'],
                    'email'                => $safeOld['email'],
                    'username'             => $safeOld['username'],
                    'phone'                => $safeOld['phone'],
                    'password'             => $password,
                    'must_change_password' => false,
                    'reason'               => $reason,
                ];
                if ($this->request->getPost('password_confirmation') !== null) {
                    $picPayload['password_confirmation'] = $confirm;
                }
                $created = $picService->createDirectPicAccount($primaryUnitId, $picPayload, $actor, false);

                $extraUnitIds    = array_slice($unitIds, 1);
                $assignmentModel = new UserRoleAssignmentModel();
                foreach ($extraUnitIds as $extraUnitId) {
                    $assignmentModel->insert([
                        'user_id'         => $created['user_id'],
                        'role_id'         => (int) $mpzRole['id'],
                        'scope_type'      => 'UNIT',
                        'scope_unit_id'   => $extraUnitId,
                        'scope_region_id' => null,
                        'scope_group_id'  => null,
                        'valid_from'      => date('Y-m-d'),
                        'assigned_reason' => $reason,
                        'assigned_by'     => $actor['id'],
                    ]);
                }

                if ($db->transStatus() === false) {
                    throw new \RuntimeException('Gagal menyimpan penugasan unit MPZ.');
                }
                $db->transCommit();

                foreach ($extraUnitIds as $extraUnitId) {
                    $this->audit->log(
                        'MPZ_PIC_ASSIGN',
                        'MPZ_UNIT',
                        (string) $extraUnitId,
                        'SUCCESS',
                        $reason,
                        [
                            'user_id'   => $created['user_id'],
                            'email'     => $created['email'],
                            'username'  => $created['username'],
                            'role_code' => 'mpz',
                        ],
                        $actor
                    );
                }

                $unitNames  = array_map(static fn (array $u): string => (string) $u['name'], $selectedUnits);
                $successMsg = 'Akun MPZ ' . $created['full_name'] . ' berhasil dibuat (username: ' . $created['username'] . ')';
                if (count($unitIds) > 1) {
                    $successMsg .= ' untuk ' . count($unitIds) . ' unit';
                }
                $successMsg .= '.';

                $redirect = redirect()->to('/akses/pengguna?tab=mpz');
                if ($sendEmail) {
                    $recipient = [
                        'user_id'    => $created['user_id'],
                        'full_name'  => $created['full_name'],
                        'email'      => $created['email'],
                        'username'   => $created['username'],
                        'password'   => $password,
                        'role_label' => 'Mitra MPZ',
                        'unit_name'  => implode(', ', $unitNames),
                    ];
                    $emailResult = $notifier->sendLoginInfo($recipient, [
                        'mode'                 => 'create',
                        'send_email'           => true,
                        'must_change_password' => false,
                    ], $actor);
                    $notice = $notifier->buildCredentialsNotice($recipient, $emailResult, false);
                    $redirect->with('account_credentials_notice', $notice);

                    if ($emailResult['sent']) {
                        $successMsg .= ' Info akun telah dikirim via email.';
                    }
                }

                return $redirect->with('success', $successMsg);
            } catch (\Throwable $e) {
                $db->transRollback();

                return redirect()->to('/akses/pengguna?tab=mpz')
                    ->with('error', $e->getMessage())
                    ->with('user_form_old', $safeOld)
                    ->with('reopen_dialog', 'add-user-dialog');
            }
        }

        // Internal / Koordinator Regional account creation (Superadmin only).
        $role = $safeOld['role_id'] > 0
            ? (new RoleModel())->where('is_active', 1)->find($safeOld['role_id'])
            : null;
        if ($role === null || ($role['code'] ?? '') === 'mpz') {
            return redirect()->to('/akses/pengguna?tab=admin')
                ->with('error', 'Pilih role aktif yang valid.')
                ->with('user_form_old', $safeOld)
                ->with('reopen_dialog', 'add-user-dialog');
        }

        $roleCode      = (string) $role['code'];
        $roleScopeMode = PermissionCatalog::scopeModeForRole($roleCode, $role['scope_mode'] ?? null);
        $isKoordRole   = $roleScopeMode === 'REGIONAL';

        $koordRegionIds = $isKoordRole ? $this->extractSubmittedRegionIds() : [];
        $koordUnitIds   = $isKoordRole ? $unitIds : [];
        if ($isKoordRole) {
            if ($koordRegionIds === [] && $koordUnitIds === []) {
                return redirect()->to('/akses/pengguna?tab=admin')
                    ->with('error', 'Pilih minimal 1 Regional binaan (atau unit MPZ binaan) untuk akun ' . $role['name'] . '.')
                    ->with('user_form_old', $safeOld)
                    ->with('reopen_dialog', 'add-user-dialog');
            }
            if ($koordRegionIds !== []) {
                $validRegions = $this->resolveActiveRegions($koordRegionIds);
                if (count($validRegions) !== count($koordRegionIds)) {
                    return redirect()->to('/akses/pengguna?tab=admin')
                        ->with('error', 'Salah satu Regional binaan tidak ditemukan atau sudah nonaktif.')
                        ->with('user_form_old', $safeOld)
                        ->with('reopen_dialog', 'add-user-dialog');
                }
            }
            if ($koordUnitIds !== []) {
                $validUnits = $this->resolveActiveUnits($koordUnitIds);
                if (count($validUnits) !== count($koordUnitIds)) {
                    return redirect()->to('/akses/pengguna?tab=admin')
                        ->with('error', 'Salah satu unit MPZ binaan tidak ditemukan atau sudah dihapus.')
                        ->with('user_form_old', $safeOld)
                        ->with('reopen_dialog', 'add-user-dialog');
                }
            }
        }

        if (mb_strlen($safeOld['full_name']) < 2 || mb_strlen($safeOld['full_name']) > 150) {
            return redirect()->to('/akses/pengguna?tab=admin')
                ->with('error', 'Nama lengkap wajib diisi (2–150 karakter).')
                ->with('user_form_old', $safeOld)
                ->with('reopen_dialog', 'add-user-dialog');
        }

        $email = strtolower($safeOld['email']);
        if ($email === '' || strlen($email) > 191 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return redirect()->to('/akses/pengguna?tab=admin')
                ->with('error', 'Email login tidak valid.')
                ->with('user_form_old', $safeOld)
                ->with('reopen_dialog', 'add-user-dialog');
        }

        if (! mpz_phone_is_valid($safeOld['phone']) || strlen($safeOld['phone']) > 40) {
            return redirect()->to('/akses/pengguna?tab=admin')
                ->with('error', 'Nomor telepon tidak valid.')
                ->with('user_form_old', $safeOld)
                ->with('reopen_dialog', 'add-user-dialog');
        }

        $pwError = $picService->validatePasswordPolicy($password);
        if ($pwError !== null) {
            return redirect()->to('/akses/pengguna?tab=admin')
                ->with('error', str_replace('PIC ', '', $pwError))
                ->with('user_form_old', $safeOld)
                ->with('reopen_dialog', 'add-user-dialog');
        }

        if ($this->request->getPost('password_confirmation') !== null && $confirm !== $password) {
            return redirect()->to('/akses/pengguna?tab=admin')
                ->with('error', 'Konfirmasi password tidak cocok.')
                ->with('user_form_old', $safeOld)
                ->with('reopen_dialog', 'add-user-dialog');
        }

        $userModel = new UserModel();
        if ($userModel->withDeleted()->where('email', $email)->first() !== null) {
            return redirect()->to('/akses/pengguna?tab=admin')
                ->with('error', 'Email ' . $email . ' sudah terdaftar.')
                ->with('user_form_old', $safeOld)
                ->with('reopen_dialog', 'add-user-dialog');
        }

        $rawUsername = $picService->normalizeUsername($safeOld['username']);
        if ($rawUsername !== '') {
            $uErr = $picService->validateUsernameFormat($rawUsername);
            if ($uErr !== null) {
                return redirect()->to('/akses/pengguna?tab=admin')
                    ->with('error', str_replace('PIC ', '', $uErr))
                    ->with('user_form_old', $safeOld)
                    ->with('reopen_dialog', 'add-user-dialog');
            }
            if ($userModel->withDeleted()->where('username', $rawUsername)->first() !== null) {
                return redirect()->to('/akses/pengguna?tab=admin')
                    ->with('error', 'Username ' . $rawUsername . ' sudah digunakan.')
                    ->with('user_form_old', $safeOld)
                    ->with('reopen_dialog', 'add-user-dialog');
            }
            $username = $rawUsername;
        } else {
            $username = $picService->generateUniqueUsername($email);
        }

        $customPermsJson = null;
        $resolvedPerms   = null;
        if ($roleCode !== PermissionCatalog::ROLE_SUPER_ADMIN) {
            $modesSubmitted  = $this->request->getPost('menu_modes');
            $modesInput      = is_array($modesSubmitted)
                ? $modesSubmitted
                : PermissionCatalog::permissionsToMenuModes(json_decode((string) ($role['permissions_json'] ?? '[]'), true) ?: []);
            $resolvedPerms   = PermissionCatalog::menuModesToPermissions($roleCode, $modesInput, $roleScopeMode);
            $customPermsJson = json_encode($resolvedPerms, JSON_UNESCAPED_UNICODE);
        }

        $reason = $safeOld['reason'] !== '' ? $safeOld['reason'] : 'Pembuatan akun admin dari Manajemen Pengguna';
        $db     = Database::connect();
        $db->transBegin();

        try {
            $nowUtc = gmdate('Y-m-d H:i:s');
            $userId = $userModel->insert([
                'email'                   => $email,
                'username'                => $username,
                'full_name'               => $safeOld['full_name'],
                'phone'                   => $safeOld['phone'] !== '' ? $safeOld['phone'] : null,
                'password_hash'           => password_hash($password, PASSWORD_DEFAULT),
                'must_change_password'    => 0,
                'custom_permissions_json' => $customPermsJson,
                'status'                  => 'ACTIVE',
                'email_verified_at'       => $nowUtc,
                'failed_login_attempts'   => 0,
            ], true);

            if ($userId === false || (int) $userId <= 0) {
                throw new \RuntimeException('Gagal menyimpan akun admin.');
            }
            $userId = (int) $userId;

            $assignmentModel = new UserRoleAssignmentModel();
            if ($isKoordRole) {
                foreach ($koordRegionIds as $regId) {
                    $assignmentModel->insert([
                        'user_id'         => $userId,
                        'role_id'         => (int) $role['id'],
                        'scope_type'      => 'REGION',
                        'scope_unit_id'   => null,
                        'scope_region_id' => $regId,
                        'scope_group_id'  => null,
                        'valid_from'      => date('Y-m-d'),
                        'assigned_reason' => $reason,
                        'assigned_by'     => $actor['id'],
                    ]);
                }
                foreach ($koordUnitIds as $uid) {
                    $assignmentModel->insert([
                        'user_id'         => $userId,
                        'role_id'         => (int) $role['id'],
                        'scope_type'      => 'UNIT',
                        'scope_unit_id'   => $uid,
                        'scope_region_id' => null,
                        'scope_group_id'  => null,
                        'valid_from'      => date('Y-m-d'),
                        'assigned_reason' => $reason,
                        'assigned_by'     => $actor['id'],
                    ]);
                }
                $auditScope = ['region_ids' => $koordRegionIds, 'unit_ids' => $koordUnitIds];
            } else {
                $assignmentModel->insert([
                    'user_id'         => $userId,
                    'role_id'         => (int) $role['id'],
                    'scope_type'      => 'GLOBAL',
                    'scope_unit_id'   => null,
                    'scope_region_id' => null,
                    'scope_group_id'  => null,
                    'valid_from'      => date('Y-m-d'),
                    'assigned_reason' => $reason,
                    'assigned_by'     => $actor['id'],
                ]);
                $auditScope = 'GLOBAL';
            }

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Gagal menyelesaikan transaksi pembuatan akun admin.');
            }
            $db->transCommit();

            $this->audit->log(
                'USER_CREATE',
                'USER',
                (string) $userId,
                'SUCCESS',
                $reason,
                [
                    'email'       => $email,
                    'username'    => $username,
                    'role_code'   => $roleCode,
                    'scope'       => $auditScope,
                    'permissions' => $resolvedPerms ?? 'ALL',
                ],
                $actor
            );

            $successMsg = 'Akun ' . $role['name'] . ' untuk ' . $safeOld['full_name'] . ' berhasil dibuat (username: ' . $username . ').';
            $redirect   = redirect()->to('/akses/pengguna?tab=admin');
            if ($sendEmail) {
                $recipient = [
                    'user_id'    => $userId,
                    'full_name'  => $safeOld['full_name'],
                    'email'      => $email,
                    'username'   => $username,
                    'password'   => $password,
                    'role_label' => (string) $role['name'],
                    'unit_name'  => '',
                ];
                $emailResult = $notifier->sendLoginInfo($recipient, [
                    'mode'                 => 'create',
                    'send_email'           => true,
                    'must_change_password' => false,
                ], $actor);
                $notice = $notifier->buildCredentialsNotice($recipient, $emailResult, false);
                $redirect->with('account_credentials_notice', $notice);

                if ($emailResult['sent']) {
                    $successMsg .= ' Info akun telah dikirim via email.';
                }
            }

            return $redirect->with('success', $successMsg);
        } catch (\Throwable $e) {
            $db->transRollback();

            return redirect()->to('/akses/pengguna?tab=admin')
                ->with('error', $e->getMessage())
                ->with('user_form_old', $safeOld)
                ->with('reopen_dialog', 'add-user-dialog');
        }
    }

    public function updateUser(int $userId)
    {
        $userModel = new UserModel();
        $user      = $userModel->find($userId);
        if ($user === null) {
            return redirect()->to('/akses/pengguna')->with('error', 'Pengguna tidak ditemukan.');
        }

        $assignments     = $this->loadActiveAssignmentsForUser($userId);
        $isMpzOnly       = $this->isMpzOnlyAssignments($assignments);
        $canManageAdmins = $this->auth->hasPermission('users.manage');
        $tab             = $isMpzOnly ? 'mpz' : 'admin';

        if (! $canManageAdmins && ! $isMpzOnly) {
            return $this->forbiddenResponse(
                'Admin LAZ hanya memiliki izin mengubah akun Pengguna MPZ.',
                'USER',
                (string) $userId
            );
        }

        $fullName      = trim((string) ($this->request->getPost('full_name') ?? ''));
        $email         = strtolower(trim((string) ($this->request->getPost('email') ?? '')));
        $phoneProvided = $this->request->getPost('phone') !== null;
        $phone         = $phoneProvided ? trim((string) $this->request->getPost('phone')) : (string) ($user['phone'] ?? '');
        $password      = (string) ($this->request->getPost('password') ?? '');
        $sendEmail     = $this->parseCheckboxBool($this->request->getPost('send_email'));

        $picService = new MpzPicAccessService($this->audit);
        $username   = $picService->normalizeUsername((string) ($this->request->getPost('username') ?? ''));

        if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 150) {
            return redirect()->to('/akses/pengguna?tab=' . $tab)->with('error', 'Nama lengkap wajib diisi (2–150 karakter).');
        }
        if ($email === '' || strlen($email) > 191 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return redirect()->to('/akses/pengguna?tab=' . $tab)->with('error', 'Email login tidak valid.');
        }
        if ($phoneProvided && (! mpz_phone_is_valid($phone) || strlen($phone) > 40)) {
            return redirect()->to('/akses/pengguna?tab=' . $tab)->with('error', 'Nomor telepon tidak valid.');
        }

        if ($userModel->withDeleted()->where('email', $email)->where('id !=', $userId)->first() !== null) {
            return redirect()->to('/akses/pengguna?tab=' . $tab)->with('error', 'Email ' . $email . ' sudah digunakan akun lain.');
        }

        if ($username !== '') {
            $uErr = $picService->validateUsernameFormat($username);
            if ($uErr !== null) {
                return redirect()->to('/akses/pengguna?tab=' . $tab)->with('error', str_replace('PIC ', '', $uErr));
            }
            if ($userModel->withDeleted()->where('username', $username)->where('id !=', $userId)->first() !== null) {
                return redirect()->to('/akses/pengguna?tab=' . $tab)->with('error', 'Username ' . $username . ' sudah digunakan akun lain.');
            }
        }

        $actor = $this->auth->currentUser();

        // Admin / Koordinator Regional unified role + per-account menu access + MPZ binaan sync.
        $adminRoleUpdate = null;
        $koordRegionIds  = [];
        $koordUnitIds    = [];
        $customPermsJson = null;
        $syncAdminAccess = ! $isMpzOnly && $canManageAdmins && $this->request->getPost('admin_access_submitted') === '1';

        if ($syncAdminAccess) {
            $targetRoleId = (int) ($this->request->getPost('role_id') ?? 0);
            $targetRole   = $targetRoleId > 0 ? (new RoleModel())->where('is_active', 1)->find($targetRoleId) : null;
            if ($targetRole === null || ($targetRole['code'] ?? '') === 'mpz') {
                return redirect()->to('/akses/pengguna?tab=admin')->with('error', 'Pilih role admin aktif yang valid.');
            }

            $newRoleCode      = (string) $targetRole['code'];
            $newRoleScopeMode = PermissionCatalog::scopeModeForRole($newRoleCode, $targetRole['scope_mode'] ?? null);
            $wasSuper         = $this->hasActiveSuperAdminRole($assignments);

            if ($wasSuper && $newRoleCode !== PermissionCatalog::ROLE_SUPER_ADMIN) {
                if ($userId === (int) $actor['id']) {
                    return redirect()->to('/akses/pengguna?tab=admin')->with('error', 'Anda tidak dapat menurunkan peran Superadmin Anda sendiri.');
                }
                if ($this->countOtherActiveSuperAdmins($userId) === 0) {
                    return redirect()->to('/akses/pengguna?tab=admin')->with('error', 'Minimal harus tersisa satu akun Superadmin aktif.');
                }
            }

            if ($newRoleScopeMode === 'REGIONAL') {
                $koordRegionIds = $this->extractSubmittedRegionIds();
                $koordUnitIds   = $this->extractSubmittedUnitIds();
                if ($koordRegionIds === [] && $koordUnitIds === []) {
                    return redirect()->to('/akses/pengguna?tab=admin')->with('error', 'Pilih minimal 1 Regional binaan (atau unit MPZ binaan) untuk akun ' . $targetRole['name'] . '.');
                }
                if ($koordRegionIds !== []) {
                    $validRegions = $this->resolveActiveRegions($koordRegionIds);
                    if (count($validRegions) !== count($koordRegionIds)) {
                        return redirect()->to('/akses/pengguna?tab=admin')->with('error', 'Salah satu Regional binaan tidak ditemukan atau sudah nonaktif.');
                    }
                }
                if ($koordUnitIds !== []) {
                    $validUnits = $this->resolveActiveUnits($koordUnitIds);
                    if (count($validUnits) !== count($koordUnitIds)) {
                        return redirect()->to('/akses/pengguna?tab=admin')->with('error', 'Salah satu unit MPZ binaan tidak ditemukan atau sudah dihapus.');
                    }
                }
            }

            if ($newRoleCode === PermissionCatalog::ROLE_SUPER_ADMIN) {
                $customPermsJson = null;
            } else {
                $modesSubmitted  = $this->request->getPost('menu_modes');
                $modesInput      = is_array($modesSubmitted) ? $modesSubmitted : [];
                $resolvedPerms   = PermissionCatalog::menuModesToPermissions($newRoleCode, $modesInput, $newRoleScopeMode);
                $customPermsJson = json_encode($resolvedPerms, JSON_UNESCAPED_UNICODE);
            }

            $adminRoleUpdate = $targetRole;
        }

        $syncUnitsRequested = $isMpzOnly && (
            $this->request->getPost('unit_ids_submitted') === '1'
            || is_array($this->request->getPost('scope_unit_ids'))
        );
        $desiredUnitIds = [];
        $desiredUnits   = [];
        if ($syncUnitsRequested) {
            $desiredUnitIds = $this->extractSubmittedUnitIds();
            if ($desiredUnitIds === []) {
                return redirect()->to('/akses/pengguna?tab=mpz')->with('error', 'Pilih minimal 1 unit MPZ untuk akun Pengguna MPZ.');
            }
            $desiredUnits = $this->resolveActiveUnits($desiredUnitIds);
            if (count($desiredUnits) !== count($desiredUnitIds)) {
                return redirect()->to('/akses/pengguna?tab=mpz')->with('error', 'Salah satu unit MPZ yang dipilih tidak ditemukan atau sudah dihapus.');
            }
        }

        $updates = [
            'full_name' => $fullName,
            'email'     => $email,
        ];
        if ($phoneProvided) {
            $updates['phone'] = $phone !== '' ? $phone : null;
        }
        if ($username !== '') {
            $updates['username'] = $username;
        }
        if ($syncAdminAccess) {
            $updates['custom_permissions_json'] = $customPermsJson;
        }

        $changed       = ['profile'];
        $passwordReset = false;
        if ($password !== '') {
            $pwError = $picService->validatePasswordPolicy($password);
            if ($pwError !== null) {
                return redirect()->to('/akses/pengguna?tab=' . $tab)->with('error', str_replace('PIC ', '', $pwError));
            }
            $updates['password_hash']         = password_hash($password, PASSWORD_DEFAULT);
            $updates['must_change_password']  = 0;
            $updates['failed_login_attempts'] = 0;
            $updates['locked_until']          = null;
            $changed[]                        = 'password';
            $passwordReset                    = true;
        }

        $addedUnitIds   = [];
        $revokedUnitIds = [];
        $db             = Database::connect();
        $db->transBegin();

        try {
            $userModel->update($userId, $updates);
            $assignmentModel = new UserRoleAssignmentModel();
            $nowUtc          = gmdate('Y-m-d H:i:s');
            $today           = date('Y-m-d');

            if ($syncAdminAccess && $adminRoleUpdate !== null) {
                $newRoleId        = (int) $adminRoleUpdate['id'];
                $newRoleCode      = (string) $adminRoleUpdate['code'];
                $newRoleScopeMode = PermissionCatalog::scopeModeForRole($newRoleCode, $adminRoleUpdate['scope_mode'] ?? null);

                // Revoke all previous assignments so each Admin/Koordinator keeps 1 clean role.
                foreach ($assignments as $oldA) {
                    $assignmentModel->update((int) $oldA['id'], [
                        'revoked_at' => $nowUtc,
                        'revoked_by' => $actor['id'],
                    ]);
                }

                if ($newRoleScopeMode === 'REGIONAL') {
                    foreach ($koordRegionIds as $regId) {
                        $assignmentModel->insert([
                            'user_id'         => $userId,
                            'role_id'         => $newRoleId,
                            'scope_type'      => 'REGION',
                            'scope_unit_id'   => null,
                            'scope_region_id' => $regId,
                            'scope_group_id'  => null,
                            'valid_from'      => $today,
                            'assigned_reason' => 'Pembaruan peran & Regional binaan dari Manajemen Pengguna',
                            'assigned_by'     => $actor['id'],
                        ]);
                    }
                    foreach ($koordUnitIds as $uid) {
                        $assignmentModel->insert([
                            'user_id'         => $userId,
                            'role_id'         => $newRoleId,
                            'scope_type'      => 'UNIT',
                            'scope_unit_id'   => $uid,
                            'scope_region_id' => null,
                            'scope_group_id'  => null,
                            'valid_from'      => $today,
                            'assigned_reason' => 'Pembaruan peran & MPZ binaan dari Manajemen Pengguna',
                            'assigned_by'     => $actor['id'],
                        ]);
                    }
                } else {
                    $assignmentModel->insert([
                        'user_id'         => $userId,
                        'role_id'         => $newRoleId,
                        'scope_type'      => 'GLOBAL',
                        'scope_unit_id'   => null,
                        'scope_region_id' => null,
                        'scope_group_id'  => null,
                        'valid_from'      => $today,
                        'assigned_reason' => 'Pembaruan peran & hak akses dari Manajemen Pengguna',
                        'assigned_by'     => $actor['id'],
                    ]);
                }
                $changed[] = 'role_and_access';
            }

            if ($syncUnitsRequested) {
                $mpzRole = (new RoleModel())->where('code', 'mpz')->where('is_active', 1)->first();
                if ($mpzRole === null) {
                    throw new \RuntimeException('Role Mitra MPZ belum tersedia di sistem.');
                }

                $currentByUnit = [];
                foreach ($assignments as $a) {
                    if (($a['role_code'] ?? '') === 'mpz' && ($a['scope_type'] ?? '') === 'UNIT' && ! empty($a['scope_unit_id'])) {
                        $currentByUnit[(int) $a['scope_unit_id']] = (int) $a['id'];
                    }
                }

                foreach ($currentByUnit as $existingUnitId => $assignmentId) {
                    if (! in_array($existingUnitId, $desiredUnitIds, true)) {
                        $assignmentModel->update($assignmentId, [
                            'revoked_at' => $nowUtc,
                            'revoked_by' => $actor['id'],
                        ]);
                        $revokedUnitIds[] = $existingUnitId;
                    }
                }

                foreach ($desiredUnitIds as $wantedUnitId) {
                    if (! isset($currentByUnit[$wantedUnitId])) {
                        $assignmentModel->insert([
                            'user_id'         => $userId,
                            'role_id'         => (int) $mpzRole['id'],
                            'scope_type'      => 'UNIT',
                            'scope_unit_id'   => $wantedUnitId,
                            'scope_region_id' => null,
                            'scope_group_id'  => null,
                            'valid_from'      => $today,
                            'assigned_reason' => 'Pembaruan unit MPZ dari Manajemen Pengguna',
                            'assigned_by'     => $actor['id'],
                        ]);
                        $addedUnitIds[] = $wantedUnitId;
                    }
                }

                if ($addedUnitIds !== [] || $revokedUnitIds !== []) {
                    $changed[] = 'units';
                }
            }

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Gagal menyimpan pembaruan pengguna.');
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();

            return redirect()->to('/akses/pengguna?tab=' . $tab)->with('error', $e->getMessage());
        }

        if ($addedUnitIds !== [] || $revokedUnitIds !== []) {
            $this->audit->log(
                'USER_UNITS_SYNC',
                'USER',
                (string) $userId,
                'SUCCESS',
                'Pembaruan penugasan unit MPZ dari form Edit Pengguna',
                ['added_unit_ids' => $addedUnitIds, 'revoked_unit_ids' => $revokedUnitIds],
                $actor
            );
        }

        $syncedToUnit = false;
        if ($isMpzOnly) {
            $syncProfile = [
                'full_name' => $fullName,
                'email'     => $email,
            ];
            if ($phoneProvided) {
                $syncProfile['phone'] = $phone;
            }
            $syncedToUnit = $picService->syncPrimaryPicToUnit($userId, $syncProfile, $actor);
        }

        $resolvedUsername = $username !== '' ? $username : (string) ($user['username'] ?? '');
        $this->audit->log(
            $passwordReset ? 'USER_PASSWORD_RESET' : 'USER_UPDATE',
            'USER',
            (string) $userId,
            'SUCCESS',
            'Pembaruan profil dan hak akses pengguna melalui Manajemen Pengguna',
            [
                'email'          => $email,
                'username'       => $resolvedUsername,
                'changed'        => $changed,
                'synced_to_unit' => $syncedToUnit,
                'role_code'      => $adminRoleUpdate['code'] ?? null,
            ],
            $actor
        );

        $redirect = redirect()->to('/akses/pengguna?tab=' . $tab);
        $message  = $passwordReset
            ? 'Profil, akses, dan password ' . $fullName . ' berhasil diperbarui.'
            : 'Profil dan hak akses ' . $fullName . ' berhasil diperbarui.';
        if ($syncedToUnit) {
            $message .= ' Data kontak unit MPZ ikut disinkronkan.';
        }

        if ($passwordReset && $sendEmail) {
            $notifier  = new AccountNotificationService($this->audit);
            $roleLabel = (string) ($adminRoleUpdate['name'] ?? ($assignments[0]['role_name'] ?? ($isMpzOnly ? 'Mitra MPZ' : 'Admin LAZ')));
            $unitName  = $syncUnitsRequested
                ? implode(', ', array_map(static fn (array $u): string => (string) $u['name'], $desiredUnits))
                : $this->resolvePrimaryUnitName($assignments);
            $recipient = [
                'user_id'    => $userId,
                'full_name'  => $fullName,
                'email'      => $email,
                'username'   => $resolvedUsername,
                'password'   => $password,
                'role_label' => $roleLabel,
                'unit_name'  => $unitName,
            ];
            $emailResult = $notifier->sendLoginInfo($recipient, [
                'mode'                 => 'reset',
                'send_email'           => true,
                'must_change_password' => false,
            ], $actor);
            $notice = $notifier->buildCredentialsNotice($recipient, $emailResult, false);
            $redirect->with('account_credentials_notice', $notice);

            if ($emailResult['sent']) {
                $message .= ' Info akun telah dikirim via email.';
            }
        }

        return $redirect->with('success', $message);
    }

    public function resetAndResendEmail(int $userId)
    {
        $userModel = new UserModel();
        $user      = $userModel->find($userId);
        if ($user === null) {
            return redirect()->to('/akses/pengguna')->with('error', 'Pengguna tidak ditemukan.');
        }

        $assignments     = $this->loadActiveAssignmentsForUser($userId);
        $isMpzOnly       = $this->isMpzOnlyAssignments($assignments);
        $canManageAdmins = $this->auth->hasPermission('users.manage');
        $returnTab       = $isMpzOnly ? 'mpz' : 'admin';

        if (! $canManageAdmins && ! $isMpzOnly) {
            return $this->forbiddenResponse(
                'Admin LAZ hanya memiliki izin mengatur ulang kata sandi akun Pengguna MPZ.',
                'USER',
                (string) $userId
            );
        }

        $actor = $this->auth->currentUser();
        if ((int) $user['id'] === (int) $actor['id']) {
            return redirect()->to('/akses/pengguna?tab=' . $returnTab)
                ->with('error', 'Gunakan menu Ganti Password di sidebar untuk mengganti kata sandi Anda sendiri.');
        }

        $picService   = new MpzPicAccessService($this->audit);
        $tempPassword = $picService->generateTemporaryPassword(12);

        $userModel->update($userId, [
            'password_hash'         => password_hash($tempPassword, PASSWORD_DEFAULT),
            'must_change_password'  => 1,
            'failed_login_attempts' => 0,
            'locked_until'          => null,
        ]);

        $this->audit->log(
            'USER_PASSWORD_RESET',
            'USER',
            (string) $userId,
            'SUCCESS',
            'Reset kata sandi sementara dan kirim ulang info login',
            ['email' => (string) $user['email'], 'username' => (string) ($user['username'] ?? '')],
            $actor
        );

        $notifier  = new AccountNotificationService($this->audit);
        $roleLabel = (string) ($assignments[0]['role_name'] ?? ($isMpzOnly ? 'Mitra MPZ' : 'Admin LAZ'));
        $unitName  = $this->resolvePrimaryUnitName($assignments);
        $recipient = [
            'user_id'    => $userId,
            'full_name'  => (string) $user['full_name'],
            'email'      => (string) $user['email'],
            'username'   => (string) ($user['username'] ?? ''),
            'password'   => $tempPassword,
            'role_label' => $roleLabel,
            'unit_name'  => $unitName,
        ];
        $emailResult = $notifier->sendLoginInfo($recipient, [
            'mode'                 => 'reset',
            'send_email'           => true,
            'must_change_password' => true,
        ], $actor);
        $notice = $notifier->buildCredentialsNotice($recipient, $emailResult, true);

        $msg = 'Kata sandi sementara baru untuk ' . $user['full_name'] . ' telah dibuat.';
        if ($emailResult['sent']) {
            $msg .= ' Info login telah dikirim ke ' . $user['email'] . '.';
        }

        return redirect()->to('/akses/pengguna?tab=' . $returnTab)
            ->with('success', $msg)
            ->with('account_credentials_notice', $notice);
    }

    public function updateUserStatus(int $userId)
    {
        $model = new UserModel();
        $user  = $model->find($userId);
        if ($user === null) {
            return redirect()->to('/akses/pengguna')->with('error', 'Pengguna tidak ditemukan.');
        }

        $canManageAdmins = $this->auth->hasPermission('users.manage');
        $userAssigns     = $this->loadActiveAssignmentsForUser($userId);
        $isMpzOnly       = $this->isMpzOnlyAssignments($userAssigns);
        $returnTab       = $isMpzOnly ? 'mpz' : 'admin';

        if (! $canManageAdmins && ! $isMpzOnly) {
            return $this->forbiddenResponse(
                'Admin LAZ hanya memiliki izin mengubah status akun Pengguna MPZ.',
                'USER',
                (string) $userId
            );
        }

        $actor  = $this->auth->currentUser();
        $status = strtoupper(trim((string) $this->request->getPost('status')));
        if (! in_array($status, ['ACTIVE', 'SUSPENDED', 'REVOKED'], true)) {
            return redirect()->to('/akses/pengguna?tab=' . $returnTab)->with('error', 'Status akun tidak valid.');
        }
        if ((int) $user['id'] === (int) $actor['id'] && $status !== 'ACTIVE') {
            return redirect()->to('/akses/pengguna?tab=' . $returnTab)->with('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
        }
        if ($status !== 'ACTIVE' && $this->hasActiveSuperAdminRole($userAssigns) && $this->countOtherActiveSuperAdmins($userId) === 0) {
            return redirect()->to('/akses/pengguna?tab=admin')->with('error', 'Minimal harus tersisa satu akun Superadmin aktif.');
        }

        $model->update($userId, ['status' => $status]);
        $this->audit->log('USER_STATUS', 'USER', (string) $userId, 'SUCCESS', 'Perubahan status akun', ['from' => $user['status'], 'to' => $status], $actor);

        return redirect()->to('/akses/pengguna?tab=' . $returnTab)->with('success', 'Status akun ' . $user['full_name'] . ' diperbarui.');
    }

    public function unlockUser(int $userId)
    {
        $model = new UserModel();
        $user  = $model->find($userId);
        if ($user === null) {
            return redirect()->to('/akses/pengguna')->with('error', 'Pengguna tidak ditemukan.');
        }

        $canManageAdmins = $this->auth->hasPermission('users.manage');
        $userAssigns     = $this->loadActiveAssignmentsForUser($userId);
        $isMpzOnly       = $this->isMpzOnlyAssignments($userAssigns);
        $returnTab       = $isMpzOnly ? 'mpz' : 'admin';

        if (! $canManageAdmins && ! $isMpzOnly) {
            return $this->forbiddenResponse(
                'Admin LAZ hanya memiliki izin membuka kunci akun Pengguna MPZ.',
                'USER',
                (string) $userId
            );
        }

        $model->update($userId, [
            'locked_until'          => null,
            'failed_login_attempts' => 0,
        ]);

        $this->audit->log('USER_UNLOCK', 'USER', (string) $userId, 'SUCCESS', 'Kunci sementara login dibuka oleh pengelola akses', [], $this->auth->currentUser());

        return redirect()->to('/akses/pengguna?tab=' . $returnTab)->with('success', 'Kunci akun ' . $user['full_name'] . ' berhasil dibuka.');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadActiveAssignmentsForUser(int $userId): array
    {
        $db = Database::connect();

        return $db->table('user_role_assignments ura')
            ->select('ura.*, r.code AS role_code, r.name AS role_name, u.name AS unit_name, rg.name AS region_name, g.name AS group_name')
            ->join('roles r', 'r.id = ura.role_id')
            ->join('mpz_units u', 'u.id = ura.scope_unit_id', 'left')
            ->join('regions rg', 'rg.id = ura.scope_region_id', 'left')
            ->join('mpz_groups g', 'g.id = ura.scope_group_id', 'left')
            ->where('ura.user_id', $userId)
            ->where('ura.revoked_at', null)
            ->where('r.is_active', 1)
            ->get()
            ->getResultArray();
    }

    private function countOtherActiveSuperAdmins(int $excludeUserId): int
    {
        return Database::connect()->table('user_role_assignments ura')
            ->join('roles r', 'r.id = ura.role_id')
            ->join('users u', 'u.id = ura.user_id')
            ->where('r.code', PermissionCatalog::ROLE_SUPER_ADMIN)
            ->where('ura.revoked_at', null)
            ->where('ura.user_id !=', $excludeUserId)
            ->where('u.status', 'ACTIVE')
            ->where('u.deleted_at', null)
            ->countAllResults();
    }

    /**
     * @param list<array<string, mixed>> $assignments
     */
    private function resolvePrimaryUnitName(array $assignments): string
    {
        foreach ($assignments as $a) {
            if (($a['scope_type'] ?? '') === 'UNIT' && ! empty($a['unit_name'])) {
                return (string) $a['unit_name'];
            }
        }

        return '';
    }

    private function parseCheckboxBool($raw): bool
    {
        if (is_array($raw)) {
            return in_array('1', array_map('strval', $raw), true)
                || in_array('on', array_map('strval', $raw), true)
                || in_array('true', array_map('strval', $raw), true);
        }

        return in_array((string) ($raw ?? '0'), ['1', 'on', 'true'], true);
    }

    /**
     * @return list<int>
     */
    private function extractSubmittedRegionIds(): array
    {
        $rawList   = $this->request->getPost('scope_region_ids');
        $regionIds = [];

        if (is_array($rawList)) {
            foreach ($rawList as $rawId) {
                $id = (int) $rawId;
                if ($id > 0 && ! in_array($id, $regionIds, true)) {
                    $regionIds[] = $id;
                }
            }
        }

        if ($regionIds === []) {
            $singleId = (int) ($this->request->getPost('scope_region_id') ?? 0);
            if ($singleId > 0) {
                $regionIds[] = $singleId;
            }
        }

        return $regionIds;
    }

    /**
     * @param list<int> $regionIds
     *
     * @return list<array<string, mixed>>
     */
    private function resolveActiveRegions(array $regionIds): array
    {
        if ($regionIds === []) {
            return [];
        }

        return Database::connect()->table('regions')
            ->whereIn('id', $regionIds)
            ->where('status', 'ACTIVE')
            ->get()
            ->getResultArray();
    }

    /**
     * @return list<int>
     */
    private function extractSubmittedUnitIds(): array
    {
        $rawList = $this->request->getPost('scope_unit_ids');
        $unitIds = [];

        if (is_array($rawList)) {
            foreach ($rawList as $rawId) {
                $id = (int) $rawId;
                if ($id > 0 && ! in_array($id, $unitIds, true)) {
                    $unitIds[] = $id;
                }
            }
        }

        if ($unitIds === []) {
            $singleId = (int) ($this->request->getPost('scope_unit_id') ?? 0);
            if ($singleId > 0) {
                $unitIds[] = $singleId;
            }
        }

        return $unitIds;
    }

    /**
     * @param list<int> $unitIds
     *
     * @return list<array<string, mixed>>
     */
    private function resolveActiveUnits(array $unitIds): array
    {
        if ($unitIds === []) {
            return [];
        }

        $rows = (new MpzUnitModel())
            ->whereIn('id', $unitIds)
            ->findAll();

        $byId = [];
        foreach ($rows as $row) {
            $byId[(int) $row['id']] = $row;
        }

        $ordered = [];
        foreach ($unitIds as $id) {
            if (isset($byId[$id])) {
                $ordered[] = $byId[$id];
            }
        }

        return $ordered;
    }

    /**
     * @param list<array<string, mixed>> $assignments
     */
    private function hasActiveSuperAdminRole(array $assignments): bool
    {
        foreach ($assignments as $a) {
            if (($a['role_code'] ?? '') === PermissionCatalog::ROLE_SUPER_ADMIN) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<array<string, mixed>> $assignments
     */
    private function isMpzOnlyAssignments(array $assignments): bool
    {
        if ($assignments === []) {
            return false;
        }
        foreach ($assignments as $a) {
            if (($a['role_code'] ?? '') !== 'mpz') {
                return false;
            }
        }

        return true;
    }
}
