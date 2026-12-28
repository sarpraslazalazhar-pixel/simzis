<?php

namespace App\Models;

use CodeIgniter\Model;

class AuditEventModel extends Model
{
    protected $table          = 'audit_events';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = false;
    protected $allowedFields  = [
        'occurred_at',
        'actor_user_id',
        'actor_email',
        'effective_roles',
        'action',
        'entity_type',
        'entity_id',
        'result',
        'reason',
        'ip_address',
        'user_agent',
        'metadata_json',
    ];
}
