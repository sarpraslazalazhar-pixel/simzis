<?php

namespace App\Models;

use CodeIgniter\Model;

class MpzGroupModel extends Model
{
    protected $table          = 'mpz_groups';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'code',
        'name',
        'group_type',
        'region_id',
        'status',
        'description',
    ];
}
