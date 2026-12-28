<?php

namespace App\Models;

use CodeIgniter\Model;

class RegionMembershipModel extends Model
{
    protected $table          = 'region_memberships';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'region_id',
        'unit_id',
        'valid_from',
        'valid_to',
        'change_reason',
        'created_by',
    ];
}
