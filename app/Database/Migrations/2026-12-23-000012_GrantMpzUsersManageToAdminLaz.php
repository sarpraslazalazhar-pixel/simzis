<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class GrantMpzUsersManageToAdminLaz extends Migration
{
    public function up()
    {
        $role = $this->db->table('roles')->where('code', 'admin_laz')->get()->getRowArray();
        if ($role === null) {
            return;
        }

        $perms = json_decode((string) ($role['permissions_json'] ?? '[]'), true);
        if (! is_array($perms)) {
            $perms = [];
        }

        if (! in_array('mpz_users.manage', $perms, true)) {
            $perms[] = 'mpz_users.manage';
            $this->db->table('roles')
                ->where('id', $role['id'])
                ->update([
                    'permissions_json' => json_encode(array_values($perms), JSON_UNESCAPED_UNICODE),
                    'updated_at'       => gmdate('Y-m-d H:i:s'),
                ]);
        }
    }

    public function down()
    {
        $role = $this->db->table('roles')->where('code', 'admin_laz')->get()->getRowArray();
        if ($role === null) {
            return;
        }

        $perms = json_decode((string) ($role['permissions_json'] ?? '[]'), true);
        if (! is_array($perms)) {
            return;
        }

        $filtered = array_values(array_filter($perms, static fn ($p): bool => $p !== 'mpz_users.manage'));
        $this->db->table('roles')
            ->where('id', $role['id'])
            ->update([
                'permissions_json' => json_encode($filtered, JSON_UNESCAPED_UNICODE),
                'updated_at'       => gmdate('Y-m-d H:i:s'),
            ]);
    }
}
