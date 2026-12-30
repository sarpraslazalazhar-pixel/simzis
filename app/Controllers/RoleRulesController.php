<?php

namespace App\Controllers;

use App\Libraries\PermissionCatalog;
use App\Models\RoleModel;
use Config\Database;

class RoleRulesController extends BaseController
{
    public function index(): string
    {
        $db    = Database::connect();
        $roles = $db->table('roles')
            ->orderBy('is_system', 'DESC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        // Hide archived legacy roles unless they still have active assignments.
        $userCounts = [];
        $countRows  = $db->table('user_role_assignments ura')
            ->select('ura.role_id, COUNT(DISTINCT ura.user_id) AS cnt')
            ->join('users u', 'u.id = ura.user_id')
            ->where('ura.revoked_at', null)
            ->where('u.deleted_at', null)
            ->groupBy('ura.role_id')
            ->get()
            ->getResultArray();
        foreach ($countRows as $cr) {
            $userCounts[(int) $cr['role_id']] = (int) $cr['cnt'];
        }

        $activeRoles = [];
        foreach ($roles as $r) {
            $code = (string) ($r['code'] ?? '');
            $cnt  = $userCounts[(int) $r['id']] ?? 0;
            if (in_array($code, PermissionCatalog::LEGACY_ROLE_CODES, true) && (int) ($r['is_active'] ?? 0) === 0 && $cnt === 0) {
                continue;
            }
            $scopeMode = PermissionCatalog::scopeModeForRole($code, $r['scope_mode'] ?? null);
            $decoded   = json_decode((string) ($r['permissions_json'] ?? '[]'), true);
            $effPerms  = $code === PermissionCatalog::ROLE_SUPER_ADMIN
                ? PermissionCatalog::allPermissionKeys()
                : PermissionCatalog::sanitizeRuntimePermissions($code, is_array($decoded) ? $decoded : [], $scopeMode);

            $r['scope_mode']     = $scopeMode;
            $r['user_count']     = $cnt;
            $r['menu_modes']     = PermissionCatalog::permissionsToMenuModes($effPerms);
            $r['access_summary'] = PermissionCatalog::summarizeMenuAccess($code, $effPerms);
            $activeRoles[]       = $r;
        }

        $roleOrder = array_flip(PermissionCatalog::ACTIVE_ROLE_CODES);
        usort($activeRoles, static function (array $a, array $b) use ($roleOrder): int {
            $oa = $roleOrder[$a['code']] ?? 50;
            $ob = $roleOrder[$b['code']] ?? 50;
            if ($oa !== $ob) {
                return $oa <=> $ob;
            }

            return strcmp((string) $a['name'], (string) $b['name']);
        });

        return $this->renderView('access/rules', [
            'pageTitle'   => 'Data Rules & Role',
            'activeMenu'  => 'rules',
            'roles'       => $activeRoles,
            'menuModules' => PermissionCatalog::menuModules(),
            'scopeLabels' => [
                'GLOBAL'   => 'Global (Seluruh MPZ)',
                'REGIONAL' => 'Per Regional (Read-only)',
                'UNIT'     => 'Unit MPZ Sendiri',
            ],
            'stats' => [
                'total'  => count($activeRoles),
                'core'   => count(array_filter($activeRoles, static fn (array $r): bool => (int) ($r['is_system'] ?? 0) === 1)),
                'custom' => count(array_filter($activeRoles, static fn (array $r): bool => (int) ($r['is_system'] ?? 0) === 0)),
                'active' => count(array_filter($activeRoles, static fn (array $r): bool => (int) ($r['is_active'] ?? 0) === 1)),
            ],
        ]);
    }

    public function store()
    {
        $rawCode     = strtolower(trim((string) ($this->request->getPost('code') ?? '')));
        $name        = trim((string) ($this->request->getPost('name') ?? ''));
        $scopeMode   = strtoupper(trim((string) ($this->request->getPost('scope_mode') ?? 'GLOBAL')));
        $description = trim((string) ($this->request->getPost('description') ?? ''));

        if (! preg_match('/^[a-z0-9_]{3,50}$/', $rawCode)) {
            return redirect()->to('/akses/rules')->with('error', 'Kode rule harus 3–50 karakter huruf kecil, angka, atau garis bawah (_).');
        }
        if (in_array($rawCode, PermissionCatalog::LEGACY_ROLE_CODES, true) || in_array($rawCode, PermissionCatalog::ACTIVE_ROLE_CODES, true)) {
            return redirect()->to('/akses/rules')->with('error', 'Kode rule tersebut sudah dipakai oleh peran sistem.');
        }
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            return redirect()->to('/akses/rules')->with('error', 'Nama rule wajib diisi (2–120 karakter).');
        }
        if (! in_array($scopeMode, ['GLOBAL', 'REGIONAL', 'UNIT'], true)) {
            return redirect()->to('/akses/rules')->with('error', 'Pilih cakupan data yang valid (Global, Regional, atau Unit MPZ).');
        }

        $roleModel = new RoleModel();
        if ($roleModel->where('code', $rawCode)->first() !== null) {
            return redirect()->to('/akses/rules')->with('error', 'Kode rule ' . $rawCode . ' sudah terdaftar.');
        }

        $modes = $this->request->getPost('menu_modes');
        $perms = PermissionCatalog::menuModesToPermissions($rawCode, is_array($modes) ? $modes : [], $scopeMode);

        $id = $roleModel->insert([
            'code'             => $rawCode,
            'name'             => $name,
            'description'      => $description !== '' ? $description : null,
            'scope_mode'       => $scopeMode,
            'permissions_json' => json_encode($perms, JSON_UNESCAPED_UNICODE),
            'is_system'        => 0,
            'is_active'        => 1,
        ], true);

        $this->audit->log('ROLE_RULE_CREATE', 'ROLE', (string) $id, 'SUCCESS', 'Custom rule baru dibuat', [
            'code'        => $rawCode,
            'name'        => $name,
            'scope_mode'  => $scopeMode,
            'permissions' => $perms,
        ], $this->auth->currentUser());

        return redirect()->to('/akses/rules')->with('success', 'Rule kustom "' . $name . '" berhasil ditambahkan.');
    }

    public function update(int $id)
    {
        $roleModel = new RoleModel();
        $role      = $roleModel->find($id);
        if ($role === null) {
            return redirect()->to('/akses/rules')->with('error', 'Data rule tidak ditemukan.');
        }

        $code = (string) ($role['code'] ?? '');
        if ($code === PermissionCatalog::ROLE_SUPER_ADMIN) {
            return redirect()->to('/akses/rules')->with('error', 'Aturan akses Superadmin terkunci penuh untuk mencegah penguncian sistem.');
        }

        $name        = trim((string) ($this->request->getPost('name') ?? ''));
        $description = trim((string) ($this->request->getPost('description') ?? ''));
        $resetUsers  = (string) ($this->request->getPost('reset_user_overrides') ?? '0') === '1';
        $scopeMode   = PermissionCatalog::scopeModeForRole($code, $role['scope_mode'] ?? null);

        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            return redirect()->to('/akses/rules')->with('error', 'Nama rule wajib diisi (2–120 karakter).');
        }

        $modes = $this->request->getPost('menu_modes');
        $perms = PermissionCatalog::menuModesToPermissions($code, is_array($modes) ? $modes : [], $scopeMode);

        $roleModel->update($id, [
            'name'             => $name,
            'description'      => $description !== '' ? $description : null,
            'permissions_json' => json_encode($perms, JSON_UNESCAPED_UNICODE),
        ]);

        $resetCount = 0;
        if ($resetUsers && $code !== PermissionCatalog::ROLE_MPZ) {
            $db      = Database::connect();
            $userIds = array_column(
                $db->table('user_role_assignments')
                    ->select('user_id')
                    ->where('role_id', $id)
                    ->where('revoked_at', null)
                    ->get()
                    ->getResultArray(),
                'user_id'
            );
            $userIds = array_values(array_unique(array_map('intval', $userIds)));
            if ($userIds !== []) {
                $db->table('users')
                    ->whereIn('id', $userIds)
                    ->update(['custom_permissions_json' => null]);
                $resetCount = count($userIds);
            }
        }

        $this->audit->log('ROLE_RULE_UPDATE', 'ROLE', (string) $id, 'SUCCESS', 'Matriks izin rule diperbarui', [
            'code'                 => $code,
            'name'                 => $name,
            'scope_mode'           => $scopeMode,
            'permissions'          => $perms,
            'reset_user_overrides' => $resetCount,
        ], $this->auth->currentUser());

        $msg = 'Rule "' . $name . '" berhasil diperbarui.';
        if ($resetCount > 0) {
            $msg .= ' Izin default diterapkan ulang ke ' . $resetCount . ' pengguna.';
        }

        return redirect()->to('/akses/rules')->with('success', $msg);
    }

    public function toggle(int $id)
    {
        $roleModel = new RoleModel();
        $role      = $roleModel->find($id);
        if ($role === null) {
            return redirect()->to('/akses/rules')->with('error', 'Data rule tidak ditemukan.');
        }
        if ((int) ($role['is_system'] ?? 0) === 1) {
            return redirect()->to('/akses/rules')->with('error', 'Role inti sistem tidak dapat dinonaktifkan.');
        }

        $next = (int) ($role['is_active'] ?? 0) === 1 ? 0 : 1;
        if ($next === 0) {
            $assigned = Database::connect()->table('user_role_assignments ura')
                ->join('users u', 'u.id = ura.user_id')
                ->where('ura.role_id', $id)
                ->where('ura.revoked_at', null)
                ->where('u.deleted_at', null)
                ->where('u.status', 'ACTIVE')
                ->countAllResults();
            if ($assigned > 0) {
                return redirect()->to('/akses/rules')->with('error', 'Rule masih dipakai oleh ' . $assigned . ' pengguna aktif. Pindahkan peran mereka terlebih dahulu.');
            }
        }

        $roleModel->update($id, ['is_active' => $next]);
        $this->audit->log('ROLE_RULE_TOGGLE', 'ROLE', (string) $id, 'SUCCESS', 'Ubah status rule kustom', [
            'code'      => $role['code'],
            'is_active' => $next,
        ], $this->auth->currentUser());

        return redirect()->to('/akses/rules')->with('success', 'Status rule "' . $role['name'] . '" berhasil diubah.');
    }

    public function delete(int $id)
    {
        $roleModel = new RoleModel();
        $role      = $roleModel->find($id);
        if ($role === null) {
            return redirect()->to('/akses/rules')->with('error', 'Data rule tidak ditemukan.');
        }
        if ((int) ($role['is_system'] ?? 0) === 1) {
            return redirect()->to('/akses/rules')->with('error', 'Role inti sistem tidak dapat dihapus.');
        }

        $db          = Database::connect();
        $usedAssign  = $db->table('user_role_assignments')->where('role_id', $id)->countAllResults();
        $usedInvites = $db->table('invitations')->where('role_id', $id)->countAllResults();
        if ($usedAssign > 0 || $usedInvites > 0) {
            return redirect()->to('/akses/rules')->with('error', 'Rule sudah memiliki riwayat penugasan sehingga tidak dapat dihapus. Gunakan tombol Nonaktifkan.');
        }

        $roleModel->delete($id);
        $this->audit->log('ROLE_RULE_DELETE', 'ROLE', (string) $id, 'SUCCESS', 'Rule kustom dihapus', [
            'code' => $role['code'],
            'name' => $role['name'],
        ], $this->auth->currentUser());

        return redirect()->to('/akses/rules')->with('success', 'Rule kustom "' . $role['name'] . '" berhasil dihapus.');
    }
}
