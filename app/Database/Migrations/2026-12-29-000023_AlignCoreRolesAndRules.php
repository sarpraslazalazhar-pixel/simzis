<?php

namespace App\Database\Migrations;

use App\Libraries\PermissionCatalog;
use CodeIgniter\Database\Migration;

class AlignCoreRolesAndRules extends Migration
{
    public function up()
    {
        if (! $this->db->fieldExists('scope_mode', 'roles')) {
            $this->forge->addColumn('roles', [
                'scope_mode' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 20,
                    'default'    => 'GLOBAL',
                ],
            ]);
        }

        $now = gmdate('Y-m-d H:i:s');
        foreach (PermissionCatalog::ACTIVE_ROLE_CODES as $code) {
            $meta = PermissionCatalog::roleMeta($code);
            if ($meta === null) {
                continue;
            }
            $this->db->table('roles')
                ->where('code', $code)
                ->update([
                    'name'             => $meta['name'],
                    'description'      => $meta['description'],
                    'scope_mode'       => $meta['scope_mode'],
                    'permissions_json' => json_encode(PermissionCatalog::defaultPermissionsForRole($code), JSON_UNESCAPED_UNICODE),
                    'updated_at'       => $now,
                ]);
        }
    }

    public function down()
    {
        if ($this->db->fieldExists('scope_mode', 'roles')) {
            $this->forge->dropColumn('roles', 'scope_mode');
        }
    }
}
