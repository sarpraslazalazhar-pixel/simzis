<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Mark existing pending MPZ bank accounts as active/verified so bank account
 * input no longer blocks refunds behind manual verification status.
 */
class ActivatePendingBankAccounts extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('mpz_bank_accounts')) {
            return;
        }

        $this->db->table('mpz_bank_accounts')
            ->where('verification_status', 'PENDING')
            ->update([
                'verification_status' => 'VERIFIED',
                'verified_at'         => gmdate('Y-m-d H:i:s'),
            ]);
    }

    public function down()
    {
        // Intentional no-op: prior manual verification history cannot be reconstructed safely.
    }
}
