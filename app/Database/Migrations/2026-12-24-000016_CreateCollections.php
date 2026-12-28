<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateCollections extends Migration
{
    public const GRANTS = [
        'admin_laz' => ['collections.read', 'collections.submit', 'collections.manage', 'collections.verify'],
        'verifikator' => ['collections.read', 'collections.verify'],
        'mpz' => ['collections.read', 'collections.submit'],
    ];

    public function up()
    {
        $int = ['type' => 'BIGINT', 'unsigned' => true];
        $flag = ['type' => 'TINYINT', 'default' => 0];
        $date = ['type' => 'DATE'];
        $time = ['type' => 'DATETIME'];
        $code = ['type' => 'VARCHAR', 'constraint' => 40];
        $text = ['type' => 'VARCHAR', 'constraint' => 150];
        $base = ['id' => $int + ['auto_increment' => true]];
        $actor = ['created_by' => $int, 'created_at' => $time];

        $this->forge->addField($base + [
            'unit_id' => $int, 'service_code' => $code, 'effective_from' => $date,
            'allow_local' => $flag,
        ] + $actor);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['unit_id', 'service_code', 'effective_from']);
        $this->forge->addForeignKey('unit_id', 'mpz_units', 'id');
        $this->forge->createTable('mpz_agreements', true);

        $this->forge->addField($base + [
            'agreement_id' => $int, 'item_code' => $code, 'bps' => $int,
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['agreement_id', 'item_code']);
        $this->forge->addForeignKey('agreement_id', 'mpz_agreements', 'id');
        $this->forge->createTable('agreement_rates', true);

        $this->forge->addField($base + [
            'animal' => $code, 'zone' => $text, 'variant' => $text, 'unit_label' => $code,
            'price_rp' => $int, 'is_active' => $flag, 'updated_at' => $time,
        ] + $actor);
        $this->forge->addKey('id', true);
        $this->forge->createTable('qurban_catalog', true);

        $this->forge->addField($base + [
            'unit_id' => $int, 'service_code' => $code, 'deposit_date' => $date,
            'channel' => $code, 'account_id' => $int + ['null' => true],
            'agreement_id' => $int + ['null' => true],
            'notes' => ['type' => 'TEXT'], 'proof_file' => $text,
            'amount_rp' => $int, 'laz_rp' => $int + ['null' => true], 'return_rp' => $int + ['null' => true],
            'status' => $code, 'submission_key' => $code, 'revision' => $int, 'updated_at' => $time,
        ] + $actor);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['created_by', 'submission_key']);
        $this->forge->addKey(['unit_id', 'deposit_date']);
        $this->forge->addKey(['status', 'deposit_date']);
        $this->forge->addForeignKey('unit_id', 'mpz_units', 'id');
        $this->forge->addForeignKey('account_id', 'mpz_bank_accounts', 'id');
        $this->forge->addForeignKey('agreement_id', 'mpz_agreements', 'id');
        $this->forge->createTable('deposits', true);

        $this->forge->addField($base + [
            'deposit_id' => $int, 'item_code' => $code, 'item_name' => ['type' => 'TEXT'],
            'catalog_id' => $int + ['null' => true], 'price_rp' => $int, 'quantity' => $int,
            'amount_rp' => $int, 'bps' => $int + ['null' => true],
            'laz_rp' => $int + ['null' => true], 'return_rp' => $int + ['null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('deposit_id', 'deposits', 'id');
        $this->forge->addForeignKey('catalog_id', 'qurban_catalog', 'id');
        $this->forge->createTable('deposit_lines', true);

        $this->forge->addField($base + [
            'deposit_id' => $int, 'status' => $code, 'note' => ['type' => 'TEXT'], 'proof_file' => $text,
        ] + $actor);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('deposit_id', 'deposits', 'id');
        $this->forge->createTable('deposit_events', true);
        $this->grants(true);
    }

    private function grants(bool $grant): void
    {
        foreach (self::GRANTS as $code => $permissions) {
            $role = $this->db->table('roles')->where('code', $code)->get()->getRowArray();
            if (! $role) {
                continue;
            }
            $old = json_decode($role['permissions_json'], true, 512, JSON_THROW_ON_ERROR);
            $new = $grant ? array_unique(array_merge($old, $permissions)) : array_diff($old, $permissions);
            $this->db->table('roles')->where('id', $role['id'])->update([
                'permissions_json' => json_encode(array_values($new)), 'updated_at' => gmdate('Y-m-d H:i:s'),
            ]);
        }
    }

    public function down()
    {
        $this->grants(false);
        foreach (['deposit_events', 'deposit_lines', 'deposits', 'qurban_catalog', 'agreement_rates', 'mpz_agreements'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
