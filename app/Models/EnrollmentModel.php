<?php

namespace App\Models;

use CodeIgniter\Model;

class EnrollmentModel extends Model
{
    protected $table          = 'enrollments';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'user_id',
        'course_id',
        'source',
        'status',
        'payment_id',
        'enrolled_at',
        'revoked_at',
    ];
}
