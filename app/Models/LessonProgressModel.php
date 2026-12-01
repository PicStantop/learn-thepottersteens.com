<?php

namespace App\Models;

use CodeIgniter\Model;

class LessonProgressModel extends Model
{
    protected $table          = 'lesson_progress';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = false;
    protected $allowedFields  = [
        'user_id',
        'lesson_id',
        'watched_pct',
        'completed',
        'last_watched',
    ];
}
