<?php

namespace App\Models;

use CodeIgniter\Model;

class MpzBankAccountModel extends Model
{
    protected $table          = 'mpz_bank_accounts';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'unit_id',
        'bank_name',
        'account_number_enc',
        'account_number_last4',
        'account_holder',
        'is_primary',
        'verification_status',
        'verification_note',
        'verified_by',
        'verified_at',
        'is_active',
        'created_by',
    ];
}
