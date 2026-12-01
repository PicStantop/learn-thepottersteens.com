<?php

namespace App\Models;

use CodeIgniter\Model;

class PaymentModel extends Model
{
    protected $table          = 'payments';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'user_id',
        'course_id',
        'reference',
        'provider',
        'base_amount_kobo',
        'discount_kobo',
        'amount_paid_kobo',
        'currency',
        'status',
        'coupon_id',
        'paid_at',
        'refunded_at',
        'refund_reason',
        'review_notes',
        'reviewed_by',
        'reviewed_at',
        'metadata',
    ];
}
