<?php

namespace App\Models;

use CodeIgniter\Model;

class RoleModel extends Model
{
    protected $table          = 'roles';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'code',
        'name',
        'description',
        'scope_mode',
        'permissions_json',
        'is_system',
        'is_active',
    ];
}
