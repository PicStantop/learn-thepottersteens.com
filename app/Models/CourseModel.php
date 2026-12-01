<?php

namespace App\Models;

use CodeIgniter\Model;

class CourseModel extends Model
{
    protected $table          = 'courses';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'public_token',
        'tutor_id',
        'delivery_type',
        'track',
        'category',
        'level',
        'title',
        'description',
        'outcomes',
        'thumbnail_path',
        'price_kobo',
        'is_platform_owned',
        'status',
        'rejection_reason',
        'reviewed_by',
        'reviewed_at',
        'legacy_course_id',
    ];
}
