<?php

namespace App\Models;

use CodeIgniter\Model;

class AkadRuleModel extends Model
{
    protected $table          = 'akad_rules';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'period_id',
        'akad_code',
        'akad_name',
        'default_laz_bps',
        'allow_admin_override',
        'requires_return_account',
        'version',
        'effective_from',
        'effective_to',
        'status',
        'policy_ref',
        'created_by',
        'approved_by',
    ];
}
