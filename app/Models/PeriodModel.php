<?php

namespace App\Models;

use CodeIgniter\Model;

class PeriodModel extends Model
{
    protected $table          = 'periods';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'code',
        'service_id',
        'name',
        'hijri_label',
        'gregorian_year',
        'starts_at',
        'ends_at',
        'closing_at',
        'timezone',
        'status',
        'created_by',
    ];
}
