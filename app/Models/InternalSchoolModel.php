<?php

namespace App\Models;

use CodeIgniter\Model;

class InternalSchoolModel extends Model
{
    protected $table         = 'internal_schools';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'name',
        'level',
        'npsn',
        'source_group',
        'province',
        'city',
        'region_id',
        'address',
        'phone_primary',
        'phone_secondary',
        'email',
        'email_type',
        'referral_email',
        'referral_owner',
        'maps_url',
        'phone_source',
        'email_source',
        'profile_url',
        'notes',
        'mpz_unit_id',
        'partnered_at',
        'partnered_by',
    ];
}
