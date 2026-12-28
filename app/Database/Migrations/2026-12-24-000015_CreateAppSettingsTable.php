<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateAppSettingsTable extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'setting_key' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
            ],
            'setting_value' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'updated_by' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
            ],
            'updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);
        $this->forge->addKey('setting_key', true);
        $this->forge->addForeignKey('updated_by', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('app_settings', true);

        $exists = $this->db->table('app_settings')
            ->where('setting_key', 'onboarding_public_enabled')
            ->get()
            ->getRowArray();

        if ($exists === null) {
            $this->db->table('app_settings')->insert([
                'setting_key'   => 'onboarding_public_enabled',
                'setting_value' => '1',
                'updated_by'    => null,
                'updated_at'    => gmdate('Y-m-d H:i:s'),
            ]);
        }
    }

    public function down()
    {
        $this->forge->dropTable('app_settings', true);
    }
}
