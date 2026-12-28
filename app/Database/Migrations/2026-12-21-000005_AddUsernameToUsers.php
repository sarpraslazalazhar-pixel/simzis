<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddUsernameToUsers extends Migration
{
    public function up()
    {
        $this->forge->addColumn('users', [
            'username' => [
                'type'       => 'VARCHAR',
                'constraint' => 64,
                'null'       => true,
            ],
        ]);

        $users = $this->db->table('users')->select('id, email')->get()->getResultArray();
        foreach ($users as $user) {
            $username = match ($user['email']) {
                'superadmin@lazwaf-alazhar.local' => 'superadmin',
                'admin.laz@lazwaf-alazhar.local'  => 'admin.laz',
                'keuangan@lazwaf-alazhar.local'   => 'keuangan',
                default                          => 'user-' . $user['id'],
            };
            $this->db->table('users')->where('id', $user['id'])->update(['username' => $username]);
        }

        $this->forge->addUniqueKey('username');
        $this->forge->processIndexes('users');
    }

    public function down()
    {
        $this->forge->dropKey('users', $this->db->DBPrefix . 'users_username', false);
        $this->forge->dropColumn('users', 'username');
    }
}
