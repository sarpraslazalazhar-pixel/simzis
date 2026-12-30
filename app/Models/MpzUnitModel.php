<?php

namespace App\Models;

use CodeIgniter\Model;

class MpzUnitModel extends Model
{
    protected $table          = 'mpz_units';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useSoftDeletes = true;
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'code',
        'legacy_ref',
        'name',
        'foundation_name',
        'category_id',
        'channel_id',
        'affiliation_type',
        'internal_type',
        'region_id',
        'leader_title',
        'leader_name',
        'pic_name',
        'pic_title',
        'phone',
        'email',
        'address',
        'province',
        'city',
        'regency',
        'district',
        'subdistrict',
        'postal_code',
        'is_kpw',
        'sk_number',
        'sk_valid_until',
        'partnership_status',
        'active_from',
        'active_to',
        'metadata_json',
        'notes',
        'created_by',
        'updated_by',
    ];
}
