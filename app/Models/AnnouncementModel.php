<?php

namespace App\Models;

use CodeIgniter\Model;

class AnnouncementModel extends Model
{
    protected $table          = 'announcements';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'course_id',
        'tutor_id',
        'subject',
        'body_html',
        'is_published',
        'emails_queued',
    ];
}
