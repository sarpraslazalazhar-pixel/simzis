<?php

namespace App\Models;

use CodeIgniter\Model;

class MpzCategoryModel extends Model
{
    protected $table          = 'mpz_categories';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'code',
        'name',
        'entity_group',
        'default_leader_title',
        'description',
        'sort_order',
        'is_active',
    ];
}
