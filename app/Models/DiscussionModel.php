<?php

namespace App\Models;

use CodeIgniter\Model;

class DiscussionModel extends Model
{
    protected $table          = 'discussions';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'course_id',
        'lesson_id',
        'user_id',
        'author_role',
        'parent_id',
        'content',
        'is_pinned',
        'is_hidden',
        'legacy_discussion_id',
    ];
}
