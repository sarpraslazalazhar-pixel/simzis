<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddDistrictAndSubdistrictToMpzUnits extends Migration
{
    public function up()
    {
        $fieldsToAdd = [];

        if (! $this->db->fieldExists('district', 'mpz_units')) {
            $fieldsToAdd['district'] = [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
            ];
        }

        if (! $this->db->fieldExists('subdistrict', 'mpz_units')) {
            $fieldsToAdd['subdistrict'] = [
                'type'       => 'VARCHAR',
                'constraint' => 100,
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
        foreach (['subdistrict', 'district'] as $col) {
            if ($this->db->fieldExists($col, 'mpz_units')) {
                $dropCols[] = $col;
            }
        }

        if ($dropCols !== []) {
            $this->forge->dropColumn('mpz_units', $dropCols);
        }
    }
}
