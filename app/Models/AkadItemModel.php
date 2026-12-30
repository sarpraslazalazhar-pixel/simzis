<?php

namespace App\Models;

use CodeIgniter\Model;

class AkadItemModel extends Model
{
    protected $table         = 'akad_items';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'code',
        'name',
        'group_code',
        'service_code',
        'default_laz_bps',
        'description',
        'sort_order',
        'is_active',
    ];
}
