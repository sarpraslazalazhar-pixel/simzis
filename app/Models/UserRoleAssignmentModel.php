<?php

namespace App\Models;

use CodeIgniter\Model;

class UserRoleAssignmentModel extends Model
{
    protected $table          = 'user_role_assignments';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'user_id',
        'role_id',
        'scope_type',
        'scope_unit_id',
        'scope_region_id',
        'scope_group_id',
        'valid_from',
        'valid_to',
        'assigned_reason',
        'assigned_by',
        'revoked_at',
        'revoked_by',
    ];
}
