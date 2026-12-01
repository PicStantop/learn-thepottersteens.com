<?php

namespace App\Models;

use CodeIgniter\Model;

class TutorEarningModel extends Model
{
    protected $table          = 'tutor_earnings';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'tutor_id',
        'course_id',
        'payment_id',
        'gross_kobo',
        'commission_bps',
        'commission_kobo',
        'net_kobo',
        'status',
        'available_at',
        'paid_at',
        'payout_reference',
        'payout_notes',
        'paid_by',
    ];
}
