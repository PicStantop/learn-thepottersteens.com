<?php

namespace App\Models;

use CodeIgniter\Model;

class ReportModel extends Model
{
    protected $table          = 'reports';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = false;
    protected $allowedFields  = [
        'reporter_id',
        'target_type',
        'target_id',
        'reason',
        'details',
        'status',
        'resolved_by',
        'resolution_notes',
        'created_at',
        'resolved_at',
    ];
}
