<?php

namespace App\Models;

use CodeIgniter\Model;

class CouponUseModel extends Model
{
    protected $table          = 'coupon_uses';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = false;
    protected $allowedFields  = [
        'coupon_id',
        'user_id',
        'course_id',
        'payment_id',
        'discount_kobo',
        'flagged_over_limit',
        'created_at',
    ];
}
