<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateDynamicServicesAndCampaignSync extends Migration
{
    public function up()
    {
        $now = gmdate('Y-m-d H:i:s');

        // 1. Extend services table for dynamic Master Data Layanan
        if ($this->db->tableExists('services')) {
            if (! $this->db->fieldExists('segment_type', 'services')) {
                $this->forge->addColumn('services', [
                    'segment_type' => [
                        'type'       => 'VARCHAR',
                        'constraint' => 20,
                        'default'    => 'REGULAR',
                    ],
                ]);
            }
            if (! $this->db->fieldExists('is_system', 'services')) {
                $this->forge->addColumn('services', [
                    'is_system' => [
                        'type'       => 'TINYINT',
                        'constraint' => 1,
                        'default'    => 0,
                    ],
                ]);
            }

            // Standardize the 3 core system services
            $coreDefaults = [
                'ZISWAF'  => ['name' => 'ZISWAF', 'segment_type' => 'REGULAR', 'is_system' => 1, 'sort_order' => 10],
                'RAMADAN' => ['name' => 'Amaliyah Ramadan', 'segment_type' => 'MOMENTUM', 'is_system' => 1, 'sort_order' => 20],
                'QURBAN'  => ['name' => 'Amaliyah Qurban', 'segment_type' => 'MOMENTUM', 'is_system' => 1, 'sort_order' => 30],
            ];
            foreach ($coreDefaults as $code => $meta) {
                $row = $this->db->table('services')->where('code', $code)->get(1)->getRowArray();
                if ($row !== null) {
                    $update = [
                        'segment_type' => $meta['segment_type'],
                        'is_system'    => $meta['is_system'],
                        'updated_at'   => $now,
                    ];
                    if ($code === 'ZISWAF' && trim((string) ($row['name'] ?? '')) === 'ZISWAF Reguler') {
                        $update['name'] = 'ZISWAF';
                    }
                    $this->db->table('services')->where('id', (int) $row['id'])->update($update);
                }
            }
        }

        // 2. Many-to-many pivot table: service_akad_items
        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'constraint'     => 20,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'service_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
            ],
            'akad_item_id' => [
                'type'       => 'BIGINT',
                'constraint' => 20,
                'unsigned'   => true,
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['service_id', 'akad_item_id']);
        $this->forge->addKey('akad_item_id');
        $this->forge->addForeignKey('service_id', 'services', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('akad_item_id', 'akad_items', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('service_akad_items', true);

        // Backfill service_akad_items from akad_items.service_code
        if ($this->db->tableExists('services') && $this->db->tableExists('akad_items')) {
            $svcByCode = [];
            foreach ($this->db->table('services')->select('id, code')->get()->getResultArray() as $s) {
                $svcByCode[strtoupper((string) $s['code'])] = (int) $s['id'];
            }
            $akads = $this->db->table('akad_items')->select('id, code, service_code')->get()->getResultArray();
            foreach ($akads as $akad) {
                $akadId = (int) $akad['id'];
                $sc     = strtoupper(trim((string) ($akad['service_code'] ?? 'ALL')));
                $codes  = match ($sc) {
                    'ALL'   => ['ZISWAF', 'RAMADAN'],
                    default => [$sc],
                };
                foreach ($codes as $targetCode) {
                    if (! isset($svcByCode[$targetCode])) {
                        continue;
                    }
                    $svcId  = $svcByCode[$targetCode];
                    $exists = $this->db->table('service_akad_items')
                        ->where(['service_id' => $svcId, 'akad_item_id' => $akadId])
                        ->countAllResults();
                    if ($exists === 0) {
                        $this->db->table('service_akad_items')->insert([
                            'service_id'   => $svcId,
                            'akad_item_id' => $akadId,
                            'created_at'   => $now,
                        ]);
                    }
                }
            }
        }

        // 3. Extend campaigns table for Al Azhar Peduli portal sync metadata
        if ($this->db->tableExists('campaigns')) {
            $campCols = [];
            if (! $this->db->fieldExists('source', 'campaigns')) {
                $campCols['source'] = [
                    'type'       => 'VARCHAR',
                    'constraint' => 30,
                    'default'    => 'LOCAL',
                ];
            }
            if (! $this->db->fieldExists('external_id', 'campaigns')) {
                $campCols['external_id'] = [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                ];
            }
            if (! $this->db->fieldExists('external_slug', 'campaigns')) {
                $campCols['external_slug'] = [
                    'type'       => 'VARCHAR',
                    'constraint' => 120,
                    'null'       => true,
                ];
            }
            if (! $this->db->fieldExists('external_url', 'campaigns')) {
                $campCols['external_url'] = [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                ];
            }
            if (! $this->db->fieldExists('external_category', 'campaigns')) {
                $campCols['external_category'] = [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'null'       => true,
                ];
            }
            if (! $this->db->fieldExists('last_synced_at', 'campaigns')) {
                $campCols['last_synced_at'] = [
                    'type' => 'DATETIME',
                    'null' => true,
                ];
            }
            if ($campCols !== []) {
                $this->forge->addColumn('campaigns', $campCols);
            }

            if ($this->db->DBDriver === 'MySQLi') {
                $cTable = $this->db->prefixTable('campaigns');
                $this->addIndexIfMissing($cTable, 'uq_campaigns_external_id', 'external_id', true);
                $this->addIndexIfMissing($cTable, 'idx_campaigns_source', 'source', false);
                $this->addIndexIfMissing($cTable, 'idx_campaigns_service_code', 'service_code', false);
            }
        }

        // 4. Add campaign_id per akad line in deposit_lines
        if ($this->db->tableExists('deposit_lines') && ! $this->db->fieldExists('campaign_id', 'deposit_lines')) {
            $this->forge->addColumn('deposit_lines', [
                'campaign_id' => [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                ],
            ]);

            if ($this->db->DBDriver === 'MySQLi') {
                $dlTable = $this->db->prefixTable('deposit_lines');
                $cpTable = $this->db->prefixTable('campaigns');
                $this->addIndexIfMissing($dlTable, 'idx_deposit_lines_campaign_id', 'campaign_id', false);
                $this->addForeignKeyIfMissing($dlTable, 'fk_deposit_lines_campaign', 'campaign_id', $cpTable, 'id', 'SET NULL');
            }
        }

        // Backfill deposit_lines.campaign_id from any existing deposits.campaign_id
        if (
            $this->db->tableExists('deposits')
            && $this->db->fieldExists('campaign_id', 'deposits')
            && $this->db->tableExists('deposit_lines')
            && $this->db->fieldExists('campaign_id', 'deposit_lines')
        ) {
            $depsWithCmp = $this->db->table('deposits')
                ->select('id, campaign_id')
                ->where('campaign_id IS NOT NULL', null, false)
                ->get()
                ->getResultArray();
            foreach ($depsWithCmp as $dep) {
                $this->db->table('deposit_lines')
                    ->where('deposit_id', (int) $dep['id'])
                    ->where('campaign_id', null)
                    ->update(['campaign_id' => (int) $dep['campaign_id']]);
            }
        }

        // 5. Remove the 3 unused legacy dummy campaigns seeded earlier
        if ($this->db->tableExists('campaigns')) {
            $dummyCodes = ['CMP-ZISWAF-2026', 'CMP-RAMADAN-1447', 'CMP-KEMANUSIAAN'];
            $dummies    = $this->db->table('campaigns')
                ->select('id, code')
                ->whereIn('code', $dummyCodes)
                ->get()
                ->getResultArray();
            foreach ($dummies as $dm) {
                $cid     = (int) $dm['id'];
                $usedDep = ($this->db->tableExists('deposits') && $this->db->fieldExists('campaign_id', 'deposits'))
                    ? $this->db->table('deposits')->where('campaign_id', $cid)->countAllResults()
                    : 0;
                $usedLn  = ($this->db->tableExists('deposit_lines') && $this->db->fieldExists('campaign_id', 'deposit_lines'))
                    ? $this->db->table('deposit_lines')->where('campaign_id', $cid)->countAllResults()
                    : 0;
                if ($usedDep === 0 && $usedLn === 0) {
                    $this->db->table('campaigns')->where('id', $cid)->delete();
                }
            }
        }

        // 6. Grant services.read & services.manage to super_admin & admin_laz
        if ($this->db->tableExists('roles')) {
            foreach (['super_admin', 'admin_laz'] as $roleCode) {
                $role = $this->db->table('roles')->where('code', $roleCode)->get(1)->getRowArray();
                if ($role === null) {
                    continue;
                }
                $perms = json_decode((string) ($role['permissions_json'] ?? '[]'), true);
                if (! is_array($perms)) {
                    $perms = [];
                }
                $merged = array_values(array_unique(array_merge($perms, ['services.read', 'services.manage'])));
                $this->db->table('roles')->where('id', (int) $role['id'])->update([
                    'permissions_json' => json_encode($merged, JSON_UNESCAPED_UNICODE),
                    'updated_at'       => $now,
                ]);
            }
        }
    }

    public function down()
    {
        if ($this->db->DBDriver === 'MySQLi') {
            $this->dropFkAndIndex($this->db->prefixTable('deposit_lines'), 'fk_deposit_lines_campaign', 'idx_deposit_lines_campaign_id');
            $cTable = $this->db->prefixTable('campaigns');
            $this->dropIndexIfExists($cTable, 'uq_campaigns_external_id');
            $this->dropIndexIfExists($cTable, 'idx_campaigns_source');
            $this->dropIndexIfExists($cTable, 'idx_campaigns_service_code');
        }

        if ($this->db->tableExists('deposit_lines') && $this->db->fieldExists('campaign_id', 'deposit_lines')) {
            $this->forge->dropColumn('deposit_lines', 'campaign_id');
        }

        if ($this->db->tableExists('campaigns')) {
            foreach (['last_synced_at', 'external_category', 'external_url', 'external_slug', 'external_id', 'source'] as $col) {
                if ($this->db->fieldExists($col, 'campaigns')) {
                    $this->forge->dropColumn('campaigns', $col);
                }
            }
        }

        $this->forge->dropTable('service_akad_items', true);

        if ($this->db->tableExists('services')) {
            foreach (['is_system', 'segment_type'] as $col) {
                if ($this->db->fieldExists($col, 'services')) {
                    $this->forge->dropColumn('services', $col);
                }
            }
        }
    }

    private function addIndexIfMissing(string $table, string $idxName, string $col, bool $unique): void
    {
        $exists = $this->db->query(
            "SELECT INDEX_NAME FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$table}' AND INDEX_NAME = '{$idxName}'"
        )->getRowArray();
        if ($exists === null) {
            $kind = $unique ? 'UNIQUE INDEX' : 'INDEX';
            $this->db->query("CREATE {$kind} `{$idxName}` ON `{$table}` (`{$col}`)");
        }
    }

    private function dropIndexIfExists(string $table, string $idxName): void
    {
        try {
            $this->db->query("DROP INDEX `{$idxName}` ON `{$table}`");
        } catch (\Throwable) {
        }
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
        $this->dropIndexIfExists($table, $idxName);
    }
}
