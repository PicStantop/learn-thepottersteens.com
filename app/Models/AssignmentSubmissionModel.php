<?php

namespace App\Models;

use CodeIgniter\Model;

class AssignmentSubmissionModel extends Model
{
    protected $table          = 'assignment_submissions';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = false;
    protected $allowedFields  = [
        'assignment_id',
        'user_id',
        'content',
        'file_path',
        'file_original_name',
        'file_url',
        'score',
        'feedback',
        'status',
        'was_graded_before_resubmit',
        'submitted_at',
        'graded_at',
        'legacy_submission_id',
    ];
}
