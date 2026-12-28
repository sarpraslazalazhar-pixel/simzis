<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddMitraAffiliationAndLocationToMpzUnits extends Migration
{
    public function up()
    {
        $fieldsToAdd = [];

        if (! $this->db->fieldExists('affiliation_type', 'mpz_units')) {
            $fieldsToAdd['affiliation_type'] = [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'default'    => 'INTERNAL',
            ];
        }

        if (! $this->db->fieldExists('internal_type', 'mpz_units')) {
            $fieldsToAdd['internal_type'] = [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'null'       => true,
            ];
        }

        if (! $this->db->fieldExists('province', 'mpz_units')) {
            $fieldsToAdd['province'] = [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
            ];
        }

        if (! $this->db->fieldExists('regency', 'mpz_units')) {
            $fieldsToAdd['regency'] = [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
            ];
        }

        if (! $this->db->fieldExists('postal_code', 'mpz_units')) {
            $fieldsToAdd['postal_code'] = [
                'type'       => 'VARCHAR',
                'constraint' => 10,
                'null'       => true,
            ];
        }

        if ($fieldsToAdd !== []) {
            $this->forge->addColumn('mpz_units', $fieldsToAdd);
            $this->forge->addKey('affiliation_type');
            $this->forge->addKey('province');
            $this->forge->processIndexes('mpz_units');
        }

        // Backfill internal_type from linked region relationship_type where still empty.
        $prefix = $this->db->DBPrefix;
        $this->db->query(
            "UPDATE {$prefix}mpz_units
             SET affiliation_type = 'INTERNAL'
             WHERE affiliation_type IS NULL OR affiliation_type = ''"
        );

        $existsSekolah = $this->db->table('mpz_categories')->where('code', 'SEKOLAH')->get()->getRowArray();
        if ($existsSekolah === null) {
            $now = gmdate('Y-m-d H:i:s');
            $this->db->table('mpz_categories')->insert([
                'code'                 => 'SEKOLAH',
                'name'                 => 'Sekolah',
                'entity_group'         => 'PENDIDIKAN_AL_AZHAR',
                'default_leader_title' => 'Kepala Sekolah',
                'description'          => 'Unit sekolah umum atau jenjang pendidikan mitra.',
                'sort_order'           => 5,
                'is_active'            => 1,
                'created_at'           => $now,
                'updated_at'           => $now,
            ]);
        }
    }

    public function down()
    {
        $dropCols = [];
        foreach (['postal_code', 'regency', 'province', 'internal_type', 'affiliation_type'] as $col) {
            if ($this->db->fieldExists($col, 'mpz_units')) {
                $dropCols[] = $col;
            }
        }

        if ($dropCols !== []) {
            if ($this->db->DBDriver !== 'SQLite3') {
                $prefix = $this->db->DBPrefix;
                foreach (['affiliation_type', 'province'] as $idx) {
                    try {
                        $this->forge->dropKey('mpz_units', $prefix . 'mpz_units_' . $idx, false);
                    } catch (\Throwable) {
                        // Index may already be absent on some environments.
                    }
                }
            }
            $this->forge->dropColumn('mpz_units', $dropCols);
        }
    }
}
