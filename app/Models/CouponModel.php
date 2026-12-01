<?php

namespace App\Models;

use CodeIgniter\Model;

class CouponModel extends Model
{
    protected $table          = 'coupons';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'code',
        'course_id',
        'created_by',
        'discount_type',
        'discount_value',
        'max_uses',
        'uses_count',
        'expires_at',
        'is_active',
        'note',
        'legacy_coupon_id',
    ];
}
