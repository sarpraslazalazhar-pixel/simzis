<?php

namespace App\Database\Migrations;

use App\Libraries\PermissionCatalog;
use CodeIgniter\Database\Migration;

class AddCustomPermissionsToUsers extends Migration
{
    public function up()
    {
        if (! $this->db->fieldExists('custom_permissions_json', 'users')) {
            $this->forge->addColumn('users', [
                'custom_permissions_json' => [
                    'type' => 'TEXT',
                    'null' => true,
                ],
            ]);
        }

        $now = gmdate('Y-m-d H:i:s');
        foreach (PermissionCatalog::ACTIVE_ROLE_CODES as $code) {
            $this->db->table('roles')
                ->where('code', $code)
                ->update([
                    'permissions_json' => json_encode(PermissionCatalog::defaultPermissionsForRole($code), JSON_UNESCAPED_UNICODE),
                    'updated_at'       => $now,
                ]);
        }
    }

    public function down()
    {
        if ($this->db->fieldExists('custom_permissions_json', 'users')) {
            $this->forge->dropColumn('users', 'custom_permissions_json');
        }
    }
}
