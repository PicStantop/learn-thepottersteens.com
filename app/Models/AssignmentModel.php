<?php

namespace App\Models;

use CodeIgniter\Model;

class AssignmentModel extends Model
{
    protected $table          = 'assignments';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'course_id',
        'lesson_id',
        'title',
        'description',
        'due_date',
        'max_score',
        'is_active',
        'accept_late',
        'legacy_assignment_id',
    ];
}
