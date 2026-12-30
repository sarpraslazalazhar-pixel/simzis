<?php

namespace App\Models;

use CodeIgniter\Model;

class CampaignModel extends Model
{
    protected $table         = 'campaigns';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'code',
        'name',
        'source',
        'external_id',
        'external_slug',
        'external_url',
        'external_category',
        'akad_group',
        'akad_item_id',
        'service_code',
        'target_amount_rp',
        'starts_at',
        'ends_at',
        'description',
        'status',
        'last_synced_at',
        'created_by',
    ];
}
