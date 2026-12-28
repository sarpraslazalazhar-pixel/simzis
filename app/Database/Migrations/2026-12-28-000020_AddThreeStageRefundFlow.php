<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddThreeStageRefundFlow extends Migration
{
    public function up()
    {
        $int  = ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true];
        $time = ['type' => 'DATETIME', 'null' => true];

        $this->forge->addField([
            'id'            => $int + ['auto_increment' => true],
            'unit_id'       => $int,
            'account_id'    => $int + ['null' => true],
            'transfer_date' => ['type' => 'DATE', 'null' => true],
            'proof_file'    => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'amount_rp'     => $int + ['default' => 0],
            'laz_rp'        => $int + ['default' => 0],
            'return_rp'     => $int + ['default' => 0],
            'notes'         => ['type' => 'TEXT', 'null' => true],
            'status'        => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'REFUNDED'],
            'created_by'    => $int,
            'created_at'    => $time,
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['unit_id', 'created_at']);
        $this->forge->addKey('status');
        if ($this->db->DBDriver === 'MySQLi') {
            $this->forge->addForeignKey('unit_id', 'mpz_units', 'id');
            $this->forge->addForeignKey('account_id', 'mpz_bank_accounts', 'id');
        }
        $this->forge->createTable('refund_batches', true);

        if (! $this->db->fieldExists('refund_status', 'deposits')) {
            $this->forge->addColumn('deposits', [
                'refund_status' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 30,
                    'default'    => 'NOT_READY',
                ],
                'refund_batch_id' => $int + ['null' => true],
            ]);
            if ($this->db->DBDriver === 'MySQLi') {
                $depTable   = $this->db->prefixTable('deposits');
                $batchTable = $this->db->prefixTable('refund_batches');
                $this->db->query("CREATE INDEX `idx_deposits_refund_status` ON `{$depTable}` (`refund_status`, `unit_id`)");
                $this->db->query("ALTER TABLE `{$depTable}` ADD CONSTRAINT `fk_deposits_refund_batch` FOREIGN KEY (`refund_batch_id`) REFERENCES `{$batchTable}`(`id`) ON DELETE SET NULL ON UPDATE CASCADE");
            }
        }

        if (! $this->db->fieldExists('description', 'deposit_lines')) {
            $this->forge->addColumn('deposit_lines', [
                'description' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                ],
                'default_bps' => [
                    'type' => 'INT',
                    'null' => true,
                ],
            ]);
        }

        // Backfill existing deposit refund_status safely.
        $this->db->table('deposits')
            ->where('status', 'APPROVED')
            ->where('channel', 'LAZ')
            ->where('refund_status', 'NOT_READY')
            ->update(['refund_status' => 'NO_REFUND']);

        $this->db->table('deposits')
            ->where('status', 'APPROVED')
            ->where('channel !=', 'LAZ')
            ->where('refund_status', 'NOT_READY')
            ->update(['refund_status' => 'PENDING_REFUND']);
    }

    public function down()
    {
        if ($this->db->DBDriver === 'MySQLi') {
            $depTable = $this->db->prefixTable('deposits');
            try {
                $this->db->query("ALTER TABLE `{$depTable}` DROP FOREIGN KEY `fk_deposits_refund_batch`");
            } catch (\Throwable $e) {
            }
            try {
                $this->db->query("DROP INDEX `idx_deposits_refund_status` ON `{$depTable}`");
            } catch (\Throwable $e) {
            }
        }

        if ($this->db->fieldExists('refund_status', 'deposits')) {
            $this->forge->dropColumn('deposits', ['refund_status', 'refund_batch_id']);
        }
        if ($this->db->fieldExists('description', 'deposit_lines')) {
            $this->forge->dropColumn('deposit_lines', ['description', 'default_bps']);
        }
        $this->forge->dropTable('refund_batches', true);
    }
}
