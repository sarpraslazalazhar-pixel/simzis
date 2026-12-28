<?php

namespace App\Models;

use CodeIgniter\Model;

class MpzFoundationModel extends Model
{
    protected $table         = 'mpz_foundations';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $allowedFields = ['name'];
}
