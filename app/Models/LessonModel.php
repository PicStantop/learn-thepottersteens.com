<?php

namespace App\Models;

use CodeIgniter\Model;

class LessonModel extends Model
{
    protected $table          = 'lessons';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'public_token',
        'course_id',
        'title',
        'description',
        'bunny_video_id',
        'bunny_status',
        'duration_secs',
        'order_index',
        'is_preview',
        'is_published',
        'needs_review',
        'created_by',
        'legacy_lesson_id',
    ];
}
