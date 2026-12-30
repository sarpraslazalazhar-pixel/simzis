<?php

namespace App\Models;

use CodeIgniter\Model;

class HijriOverrideModel extends Model
{
    protected $table          = 'hijri_overrides';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = false;
    protected $allowedFields  = [
        'hijri_year',
        'hijri_month',
        'start_date',
        'source_note',
        'updated_by',
        'created_at',
        'updated_at',
    ];
}
