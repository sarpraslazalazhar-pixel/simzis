<?php

namespace App\Models;

use CodeIgniter\Model;

class RegionModel extends Model
{
    protected $table          = 'regions';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'code',
        'foundation_name',
        'name',
        'relationship_type',
        'province',
        'accent_color',
        'description',
        'status',
    ];
}
