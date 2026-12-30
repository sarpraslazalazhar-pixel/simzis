<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateCoreMasterTables extends Migration
{
    public function up()
    {
        $now = gmdate('Y-m-d H:i:s');

        // 1. Master Data Kanal (berinduk Internal / External)
        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'constraint'     => 20,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'code' => [
                'type'       => 'VARCHAR',
                'constraint' => 40,
            ],
            'name' => [
                'type'       => 'VARCHAR',
                'constraint' => 120,
            ],
            'parent_type' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'default'    => 'INTERNAL',
            ],
            'sub_type' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
                'null'       => true,
            ],
            'description' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'sort_order' => [
                'type'       => 'INT',
                'constraint' => 11,
                'default'    => 0,
            ],
            'is_active' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 1,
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
        $this->forge->addUniqueKey('code');
        $this->forge->addKey('parent_type');
        $this->forge->createTable('channels', true);

        $defaultChannels = [
            ['INTERNAL_MITRA', 'Internal — Mitra', 'INTERNAL', 'MITRA', 'Unit MPZ internal dengan skema kemitraan.', 10],
            ['INTERNAL_CABANG', 'Internal — Cabang', 'INTERNAL', 'CABANG', 'Unit MPZ internal berstatus cabang atau kantor layanan.', 20],
            ['EXTERNAL', 'Eksternal', 'EXTERNAL', null, 'Unit MPZ mitra eksternal di luar jaringan internal.', 30],
        ];
        foreach ($defaultChannels as [$code, $name, $parentType, $subType, $desc, $sortOrder]) {
            $exists = $this->db->table('channels')->where('code', $code)->get()->getRowArray();
            if ($exists === null) {
                $this->db->table('channels')->insert([
                    'code'        => $code,
                    'name'        => $name,
                    'parent_type' => $parentType,
                    'sub_type'    => $subType,
                    'description' => $desc,
                    'sort_order'  => $sortOrder,
                    'is_active'   => 1,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]);
            }
        }

        // 2. Relasi mpz_units.channel_id
        if (! $this->db->fieldExists('channel_id', 'mpz_units')) {
            $this->forge->addColumn('mpz_units', [
                'channel_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                ],
            ]);
            if ($this->db->DBDriver === 'MySQLi') {
                $uTable = $this->db->prefixTable('mpz_units');
                $cTable = $this->db->prefixTable('channels');
                $this->db->query("CREATE INDEX `idx_mpz_units_channel_id` ON `{$uTable}` (`channel_id`)");
                $this->addForeignKeyIfMissing($uTable, 'fk_mpz_units_channel', 'channel_id', $cTable, 'id', 'SET NULL');
            }
        }

        // Backfill channel_id from affiliation_type / internal_type
        $channelRows = $this->db->table('channels')->get()->getResultArray();
        $channelByCode = [];
        foreach ($channelRows as $ch) {
            $channelByCode[strtoupper((string) $ch['code'])] = (int) $ch['id'];
        }
        $unitsToSync = $this->db->table('mpz_units')
            ->select('id, affiliation_type, internal_type')
            ->where('channel_id', null)
            ->get()
            ->getResultArray();
        foreach ($unitsToSync as $unit) {
            $aff = strtoupper((string) ($unit['affiliation_type'] ?? 'INTERNAL'));
            $int = strtoupper((string) ($unit['internal_type'] ?? ''));
            $targetCode = match (true) {
                $aff === 'EXTERNAL' => 'EXTERNAL',
                $int === 'CABANG'   => 'INTERNAL_CABANG',
                default             => 'INTERNAL_MITRA',
            };
            if (isset($channelByCode[$targetCode])) {
                $this->db->table('mpz_units')
                    ->where('id', (int) $unit['id'])
                    ->update(['channel_id' => $channelByCode[$targetCode]]);
            }
        }

        // 3. Relasi internal_schools.region_id
        if ($this->db->tableExists('internal_schools') && ! $this->db->fieldExists('region_id', 'internal_schools')) {
            $this->forge->addColumn('internal_schools', [
                'region_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                ],
            ]);
            if ($this->db->DBDriver === 'MySQLi') {
                $sTable = $this->db->prefixTable('internal_schools');
                $rTable = $this->db->prefixTable('regions');
                $this->db->query("CREATE INDEX `idx_internal_schools_region_id` ON `{$sTable}` (`region_id`)");
                $this->addForeignKeyIfMissing($sTable, 'fk_internal_schools_region', 'region_id', $rTable, 'id', 'SET NULL');
            }

            // Backfill unique province -> active region
            $activeRegions = $this->db->table('regions')
                ->select('id, province')
                ->where('status', 'ACTIVE')
                ->where('province !=', '')
                ->get()
                ->getResultArray();
            $regionsByProv = [];
            foreach ($activeRegions as $rg) {
                $provKey = mb_strtolower(trim((string) ($rg['province'] ?? '')));
                if ($provKey !== '') {
                    $regionsByProv[$provKey][] = (int) $rg['id'];
                }
            }
            foreach ($regionsByProv as $provKey => $ids) {
                if (count($ids) !== 1) {
                    continue;
                }
                $schools = $this->db->table('internal_schools')
                    ->select('id, province')
                    ->where('region_id', null)
                    ->get()
                    ->getResultArray();
                foreach ($schools as $sc) {
                    if (mb_strtolower(trim((string) ($sc['province'] ?? ''))) === $provKey) {
                        $this->db->table('internal_schools')
                            ->where('id', (int) $sc['id'])
                            ->update(['region_id' => $ids[0]]);
                    }
                }
            }
        }

        // 4. Master Data Akad / Layanan (Zakat, Infak, Wakaf, Kemanusiaan, Qurban)
        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'constraint'     => 20,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'code' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
            ],
            'name' => [
                'type'       => 'VARCHAR',
                'constraint' => 140,
            ],
            'group_code' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
                'default'    => 'INFAK',
            ],
            'service_code' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
                'default'    => 'ALL',
            ],
            'default_laz_bps' => [
                'type'       => 'INT',
                'constraint' => 11,
                'default'    => 0,
            ],
            'description' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'sort_order' => [
                'type'       => 'INT',
                'constraint' => 11,
                'default'    => 0,
            ],
            'is_active' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 1,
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
        $this->forge->addUniqueKey('code');
        $this->forge->addKey('group_code');
        $this->forge->addKey('service_code');
        $this->forge->createTable('akad_items', true);

        $defaultAkads = [
            ['ZAKAT_FITRAH', 'Zakat Fitrah', 'ZAKAT', 'RAMADAN', 0, 'Penghimpunan zakat fitrah pada periode Ramadan.', 10],
            ['ZAKAT_MAAL', 'Zakat Maal', 'ZAKAT', 'ALL', 1250, 'Zakat harta/penghasilan dengan default porsi LAZ 12,5%.', 20],
            ['INFAQ', 'Infaq', 'INFAK', 'ALL', 2000, 'Infaq/sedekah umum dengan default porsi LAZ 20%.', 30],
            ['INFAQ_KHUSUS', 'Infaq Khusus', 'INFAK', 'ALL', 0, 'Infaq terikat/khusus sesuai peruntukan.', 40],
            ['FIDYAH', 'Fidyah', 'INFAK', 'RAMADAN', 10000, 'Pembayaran fidyah yang dikelola penuh oleh LAZ.', 50],
            ['WAKAF_UMUM', 'Wakaf Umum', 'WAKAF', 'ALL', 10000, 'Wakaf tunai/umum yang dikelola LAZ.', 60],
            ['WAKAF_KHUSUS', 'Wakaf Khusus', 'WAKAF', 'ALL', 10000, 'Wakaf dengan peruntukan khusus yang dikelola LAZ.', 70],
            ['KEBENCANAAN_NAS', 'Kemanusiaan / Kebencanaan (Nasional)', 'KEMANUSIAAN', 'ALL', 10000, 'Bantuan kemanusiaan dan tanggap bencana dalam negeri.', 80],
            ['KEBENCANAAN_INT', 'Kemanusiaan / Kebencanaan (Internasional)', 'KEMANUSIAAN', 'ALL', 10000, 'Bantuan kemanusiaan dan solidaritas internasional.', 90],
            ['KAMBING', 'Kambing/Domba', 'QURBAN', 'QURBAN', 1000, 'Hewan qurban kambing atau domba.', 100],
            ['SAPI', 'Sapi', 'QURBAN', 'QURBAN', 1000, 'Hewan qurban sapi.', 110],
        ];
        foreach ($defaultAkads as [$code, $name, $groupCode, $serviceCode, $bps, $desc, $sortOrder]) {
            $exists = $this->db->table('akad_items')->where('code', $code)->get()->getRowArray();
            if ($exists === null) {
                $this->db->table('akad_items')->insert([
                    'code'            => $code,
                    'name'            => $name,
                    'group_code'      => $groupCode,
                    'service_code'    => $serviceCode,
                    'default_laz_bps' => $bps,
                    'description'     => $desc,
                    'sort_order'      => $sortOrder,
                    'is_active'       => 1,
                    'created_at'      => $now,
                    'updated_at'      => $now,
                ]);
            }
        }

        // 5. Master Data Campaign
        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'constraint'     => 20,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'code' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
            ],
            'name' => [
                'type'       => 'VARCHAR',
                'constraint' => 160,
            ],
            'akad_group' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
                'null'       => true,
            ],
            'akad_item_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
            ],
            'service_code' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
                'null'       => true,
            ],
            'target_amount_rp' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
                'null'       => true,
            ],
            'starts_at' => [
                'type' => 'DATE',
                'null' => true,
            ],
            'ends_at' => [
                'type' => 'DATE',
                'null' => true,
            ],
            'description' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'status' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'default'    => 'ACTIVE',
            ],
            'created_by' => [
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
        $this->forge->addUniqueKey('code');
        $this->forge->addKey('status');
        $this->forge->addKey('akad_group');
        if ($this->db->DBDriver === 'MySQLi') {
            $this->forge->addForeignKey('akad_item_id', 'akad_items', 'id', 'CASCADE', 'SET NULL');
            $this->forge->addForeignKey('created_by', 'users', 'id', 'CASCADE', 'SET NULL');
        }
        $this->forge->createTable('campaigns', true);

        // 6. Relasi transaksi: deposits.campaign_id & deposit_lines.akad_item_id
        if ($this->db->tableExists('deposits') && ! $this->db->fieldExists('campaign_id', 'deposits')) {
            $this->forge->addColumn('deposits', [
                'campaign_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                ],
            ]);
            if ($this->db->DBDriver === 'MySQLi') {
                $dTable  = $this->db->prefixTable('deposits');
                $cpTable = $this->db->prefixTable('campaigns');
                $this->db->query("CREATE INDEX `idx_deposits_campaign_id` ON `{$dTable}` (`campaign_id`)");
                $this->addForeignKeyIfMissing($dTable, 'fk_deposits_campaign', 'campaign_id', $cpTable, 'id', 'SET NULL');
            }
        }

        if ($this->db->tableExists('deposit_lines') && ! $this->db->fieldExists('akad_item_id', 'deposit_lines')) {
            $this->forge->addColumn('deposit_lines', [
                'akad_item_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                ],
            ]);
            if ($this->db->DBDriver === 'MySQLi') {
                $dlTable = $this->db->prefixTable('deposit_lines');
                $aiTable = $this->db->prefixTable('akad_items');
                $this->db->query("CREATE INDEX `idx_deposit_lines_akad_item_id` ON `{$dlTable}` (`akad_item_id`)");
                $this->addForeignKeyIfMissing($dlTable, 'fk_deposit_lines_akad_item', 'akad_item_id', $aiTable, 'id', 'SET NULL');
            }

            // Backfill akad_item_id by item_code
            $akadRows = $this->db->table('akad_items')->select('id, code')->get()->getResultArray();
            foreach ($akadRows as $ar) {
                $this->db->table('deposit_lines')
                    ->where('akad_item_id', null)
                    ->where('item_code', (string) $ar['code'])
                    ->update(['akad_item_id' => (int) $ar['id']]);
            }
        }
    }

    public function down()
    {
        if ($this->db->DBDriver === 'MySQLi') {
            $this->dropFkAndIndex($this->db->prefixTable('deposit_lines'), 'fk_deposit_lines_akad_item', 'idx_deposit_lines_akad_item_id');
            $this->dropFkAndIndex($this->db->prefixTable('deposits'), 'fk_deposits_campaign', 'idx_deposits_campaign_id');
            $this->dropFkAndIndex($this->db->prefixTable('internal_schools'), 'fk_internal_schools_region', 'idx_internal_schools_region_id');
            $this->dropFkAndIndex($this->db->prefixTable('mpz_units'), 'fk_mpz_units_channel', 'idx_mpz_units_channel_id');
        }

        if ($this->db->tableExists('deposit_lines') && $this->db->fieldExists('akad_item_id', 'deposit_lines')) {
            $this->forge->dropColumn('deposit_lines', 'akad_item_id');
        }
        if ($this->db->tableExists('deposits') && $this->db->fieldExists('campaign_id', 'deposits')) {
            $this->forge->dropColumn('deposits', 'campaign_id');
        }
        $this->forge->dropTable('campaigns', true);
        $this->forge->dropTable('akad_items', true);

        if ($this->db->tableExists('internal_schools') && $this->db->fieldExists('region_id', 'internal_schools')) {
            $this->forge->dropColumn('internal_schools', 'region_id');
        }
        if ($this->db->tableExists('mpz_units') && $this->db->fieldExists('channel_id', 'mpz_units')) {
            $this->forge->dropColumn('mpz_units', 'channel_id');
        }
        $this->forge->dropTable('channels', true);
    }

    private function addForeignKeyIfMissing(string $table, string $name, string $col, string $refTable, string $refCol, string $onDelete): void
    {
        $exists = $this->db->query(
            "SELECT CONSTRAINT_NAME FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$table}' AND CONSTRAINT_NAME = '{$name}'"
        )->getRowArray();
        if ($exists === null) {
            $this->db->query("ALTER TABLE `{$table}` ADD CONSTRAINT `{$name}` FOREIGN KEY (`{$col}`) REFERENCES `{$refTable}`(`{$refCol}`) ON DELETE {$onDelete} ON UPDATE CASCADE");
        }
    }

    private function dropFkAndIndex(string $table, string $fkName, string $idxName): void
    {
        try {
            $this->db->query("ALTER TABLE `{$table}` DROP FOREIGN KEY `{$fkName}`");
        } catch (\Throwable) {
        }
        try {
            $this->db->query("DROP INDEX `{$idxName}` ON `{$table}`");
        } catch (\Throwable) {
        }
    }
}
