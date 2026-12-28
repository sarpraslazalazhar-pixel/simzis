<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddFoundationToRegions extends Migration
{
    public function up()
    {
        $this->forge->addColumn('regions', [
            'foundation_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 160,
                'null'       => true,
                'after'      => 'code',
            ],
            'accent_color' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'null'       => true,
                'after'      => 'province',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('regions', ['foundation_name', 'accent_color']);
    }
}
