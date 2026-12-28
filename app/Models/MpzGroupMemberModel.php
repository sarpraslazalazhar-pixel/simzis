<?php

namespace App\Models;

use CodeIgniter\Model;

class MpzGroupMemberModel extends Model
{
    protected $table          = 'mpz_group_members';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'group_id',
        'unit_id',
        'valid_from',
        'valid_to',
        'change_reason',
        'created_by',
    ];
}
