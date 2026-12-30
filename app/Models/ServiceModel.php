<?php

namespace App\Models;

use CodeIgniter\Model;

class ServiceModel extends Model
{
    protected $table          = 'services';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'code',
        'name',
        'description',
        'segment_type',
        'is_system',
        'is_active',
        'sort_order',
    ];
}
