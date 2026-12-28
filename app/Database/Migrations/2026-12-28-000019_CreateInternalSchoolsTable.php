<?php

namespace App\Database\Migrations;

use App\Libraries\PermissionCatalog;
use CodeIgniter\Database\Migration;

class CreateInternalSchoolsTable extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => [
                'type'           => 'INT',
                'constraint'     => 10,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'name' => [
                'type'       => 'VARCHAR',
                'constraint' => 200,
            ],
            'level' => [
                'type'       => 'VARCHAR',
                'constraint' => 10,
            ],
            'npsn' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'null'       => true,
            ],
            'source_group' => [
                'type'       => 'VARCHAR',
                'constraint' => 40,
                'default'    => 'Indikasi mitra',
            ],
            'province' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
            ],
            'city' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
            ],
            'address' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'phone_primary' => [
                'type'       => 'VARCHAR',
                'constraint' => 40,
                'null'       => true,
            ],
            'phone_secondary' => [
                'type'       => 'VARCHAR',
                'constraint' => 40,
                'null'       => true,
            ],
            'email' => [
                'type'       => 'VARCHAR',
                'constraint' => 191,
                'null'       => true,
            ],
            'email_type' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
                'null'       => true,
            ],
            'referral_email' => [
                'type'       => 'VARCHAR',
                'constraint' => 191,
                'null'       => true,
            ],
            'referral_owner' => [
                'type'       => 'VARCHAR',
                'constraint' => 150,
                'null'       => true,
            ],
            'maps_url' => [
                'type'       => 'VARCHAR',
                'constraint' => 500,
                'null'       => true,
            ],
            'phone_source' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
            ],
            'email_source' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
            ],
            'profile_url' => [
                'type'       => 'VARCHAR',
                'constraint' => 500,
                'null'       => true,
            ],
            'notes' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'mpz_unit_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
            ],
            'partnered_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'partnered_by' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addKey('level');
        $this->forge->addKey('source_group');
        $this->forge->addKey('province');
        $this->forge->addKey('npsn');
        $this->forge->addKey('mpz_unit_id');
        $this->forge->createTable('internal_schools', true);

        if ($this->db->DBDriver === 'MySQLi') {
            $table = $this->db->prefixTable('internal_schools');
            $units = $this->db->prefixTable('mpz_units');
            $this->db->query("ALTER TABLE `{$table}` MODIFY `mpz_unit_id` BIGINT(20) UNSIGNED NULL, MODIFY `partnered_by` BIGINT(20) UNSIGNED NULL");
            $fkExists = $this->db->query(
                "SELECT CONSTRAINT_NAME FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$table}' AND CONSTRAINT_NAME = 'fk_internal_schools_mpz_unit'"
            )->getRowArray();
            if ($fkExists === null) {
                $this->db->query("ALTER TABLE `{$table}` ADD CONSTRAINT `fk_internal_schools_mpz_unit` FOREIGN KEY (`mpz_unit_id`) REFERENCES `{$units}`(`id`) ON DELETE SET NULL ON UPDATE CASCADE");
            }
        }

        // Seed 235 Al Azhar directory schools cleanly (all start as Belum Mitra).
        $jsonPath = APPPATH . 'Data/al_azhar_schools.json';
        if (is_file($jsonPath) && $this->db->table('internal_schools')->countAllResults() === 0) {
            $decoded = json_decode((string) file_get_contents($jsonPath), true);
            if (is_array($decoded) && $decoded !== []) {
                $now   = gmdate('Y-m-d H:i:s');
                $batch = [];
                foreach ($decoded as $row) {
                    $batch[] = [
                        'name'            => (string) ($row['name'] ?? ''),
                        'level'           => strtoupper((string) ($row['level'] ?? '')),
                        'npsn'            => $row['npsn'] ?? null,
                        'source_group'    => (string) ($row['source_group'] ?? 'Indikasi mitra'),
                        'province'        => (string) ($row['province'] ?? ''),
                        'city'            => (string) ($row['city'] ?? ''),
                        'address'         => $row['address'] ?? null,
                        'phone_primary'   => $row['phone_primary'] ?? null,
                        'phone_secondary' => $row['phone_secondary'] ?? null,
                        'email'           => $row['email'] ?? null,
                        'email_type'      => $row['email_type'] ?? null,
                        'referral_email'  => $row['referral_email'] ?? null,
                        'referral_owner'  => $row['referral_owner'] ?? null,
                        'maps_url'        => $row['maps_url'] ?? null,
                        'phone_source'    => $row['phone_source'] ?? null,
                        'email_source'    => $row['email_source'] ?? null,
                        'profile_url'     => $row['profile_url'] ?? null,
                        'notes'           => $row['notes'] ?? null,
                        'mpz_unit_id'     => null,
                        'partnered_at'    => null,
                        'partnered_by'    => null,
                        'created_at'      => $now,
                        'updated_at'      => $now,
                    ];
                }
                $this->db->table('internal_schools')->insertBatch($batch);
            }
        }

        // Refresh active role permission presets so Superadmin & Admin LAZ receive schools.read/schools.manage.
        $now = gmdate('Y-m-d H:i:s');
        foreach (PermissionCatalog::ACTIVE_ROLE_CODES as $roleCode) {
            $this->db->table('roles')
                ->where('code', $roleCode)
                ->update([
                    'permissions_json' => json_encode(PermissionCatalog::defaultPermissionsForRole($roleCode), JSON_UNESCAPED_UNICODE),
                    'updated_at'       => $now,
                ]);
        }
    }

    public function down()
    {
        if ($this->db->DBDriver === 'MySQLi') {
            $table = $this->db->prefixTable('internal_schools');
            try {
                $this->db->query("ALTER TABLE `{$table}` DROP FOREIGN KEY `fk_internal_schools_mpz_unit`");
            } catch (\Throwable $e) {
                // Ignore if already absent.
            }
        }

        $this->forge->dropTable('internal_schools', true);

        $now = gmdate('Y-m-d H:i:s');
        foreach (PermissionCatalog::ACTIVE_ROLE_CODES as $roleCode) {
            $perms = array_values(array_filter(
                PermissionCatalog::defaultPermissionsForRole($roleCode),
                static fn (string $p): bool => ! in_array($p, ['schools.read', 'schools.manage'], true)
            ));
            $this->db->table('roles')
                ->where('code', $roleCode)
                ->update([
                    'permissions_json' => json_encode($perms, JSON_UNESCAPED_UNICODE),
                    'updated_at'       => $now,
                ]);
        }
    }
}
