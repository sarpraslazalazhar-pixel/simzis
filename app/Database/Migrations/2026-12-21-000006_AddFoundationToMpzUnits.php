<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddFoundationToMpzUnits extends Migration
{
    public function up()
    {
        $this->forge->addColumn('mpz_units', [
            'foundation_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 160,
                'null'       => true,
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('mpz_units', 'foundation_name');
    }
}
