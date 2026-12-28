<?php

namespace App\Models;

use CodeIgniter\Model;

class UserModel extends Model
{
    protected $table          = 'users';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useSoftDeletes = true;
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'email',
        'username',
        'full_name',
        'phone',
        'password_hash',
        'must_change_password',
        'status',
        'email_verified_at',
        'last_login_at',
        'last_activity_at',
        'failed_login_attempts',
        'locked_until',
        'custom_permissions_json',
    ];
}
