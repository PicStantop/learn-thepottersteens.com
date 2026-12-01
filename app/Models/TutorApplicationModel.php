<?php

namespace App\Models;

use CodeIgniter\Model;

class TutorApplicationModel extends Model
{
    protected $table          = 'tutor_applications';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'user_id',
        'bio',
        'expertise',
        'sample_url',
        'status',
        'reviewed_by',
        'review_notes',
        'reviewed_at',
    ];
}
