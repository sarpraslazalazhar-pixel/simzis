<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddCoordinatesToMpzUnits extends Migration
{
    public function up()
    {
        $fieldsToAdd = [];

        if (! $this->db->fieldExists('latitude', 'mpz_units')) {
            $fieldsToAdd['latitude'] = [
                'type'       => 'DECIMAL',
                'constraint' => '10,7',
                'null'       => true,
            ];
        }

        if (! $this->db->fieldExists('longitude', 'mpz_units')) {
            $fieldsToAdd['longitude'] = [
                'type'       => 'DECIMAL',
                'constraint' => '10,7',
                'null'       => true,
            ];
        }

        if ($fieldsToAdd !== []) {
            $this->forge->addColumn('mpz_units', $fieldsToAdd);
        }
    }

    public function down()
    {
        $dropCols = [];
        foreach (['longitude', 'latitude'] as $col) {
            if ($this->db->fieldExists($col, 'mpz_units')) {
                $dropCols[] = $col;
            }
        }

        if ($dropCols !== []) {
            $this->forge->dropColumn('mpz_units', $dropCols);
        }
    }
}
