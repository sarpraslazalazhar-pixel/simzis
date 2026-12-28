<?php

namespace App\Models;

use CodeIgniter\Model;

class InvitationModel extends Model
{
    protected $table          = 'invitations';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'email',
        'full_name',
        'phone',
        'role_id',
        'scope_type',
        'scope_unit_id',
        'scope_region_id',
        'token_hash',
        'status',
        'expires_at',
        'accepted_at',
        'accepted_user_id',
        'reason',
        'invited_by',
    ];
}
