<?php

namespace App\Libraries;

use App\Models\CouponModel;
use App\Models\CouponUseModel;
use Config\Marketplace;

/**
 * Validates and calculates coupon discounts in integer kobo.
 */
class CouponService
{
    private CouponModel $coupons;
    private CouponUseModel $uses;
    private Marketplace $config;

    public function __construct(?CouponModel $coupons = null, ?CouponUseModel $uses = null, ?Marketplace $config = null)
    {
        $this->coupons = $coupons ?? new CouponModel();
        $this->uses    = $uses ?? new CouponUseModel();
        $this->config  = $config ?? config('Marketplace');
    }

    /**
     * @return array{ok: bool, error?: string, coupon?: array, discount_kobo?: int, final_kobo?: int}
     */
    public function validate(string $rawCode, int $courseId, int $userId, int $coursePriceKobo): array
    {
        $code = strtoupper(trim($rawCode));
        if ($code === '') {
            return ['ok' => false, 'error' => 'Coupon code is required.'];
        }

        $coupon = $this->coupons->where('code', $code)->first();
        if (! $coupon || (int) $coupon['is_active'] !== 1) {
            return ['ok' => false, 'error' => 'Invalid or inactive coupon code.'];
        }

        if (! empty($coupon['expires_at']) && strtotime((string) $coupon['expires_at']) < time()) {
            return ['ok' => false, 'error' => 'This coupon has expired.'];
        }

        if ($coupon['course_id'] !== null && (int) $coupon['course_id'] !== $courseId) {
            return ['ok' => false, 'error' => 'This coupon does not apply to this course.'];
        }

        if ($coupon['max_uses'] !== null && (int) $coupon['uses_count'] >= (int) $coupon['max_uses']) {
            return ['ok' => false, 'error' => 'This coupon has reached its usage limit.'];
        }

        $alreadyUsed = $this->uses->where([
            'coupon_id' => (int) $coupon['id'],
            'user_id'   => $userId,
            'course_id' => $courseId,
        ])->first();

        if ($alreadyUsed) {
            return ['ok' => false, 'error' => 'You have already used this coupon for this course.'];
        }

        $discountKobo = $this->computeDiscountKobo($coupon, $coursePriceKobo);
        $finalKobo    = max(0, $coursePriceKobo - $discountKobo);

        return [
            'ok'            => true,
            'coupon'        => $coupon,
            'discount_kobo' => $discountKobo,
            'final_kobo'    => $finalKobo,
        ];
    }

    public function computeDiscountKobo(array $coupon, int $coursePriceKobo): int
    {
        if ($coursePriceKobo <= 0) {
            return 0;
        }

        $val = (int) $coupon['discount_value'];
        if (($coupon['discount_type'] ?? 'flat') === 'percent') {
            $pct      = min(100, max(0, $val));
            $discount = (int) intdiv($coursePriceKobo * $pct, 100);
        } else {
            $discount = $val;
        }

        // Enforce cap for tutor-created (course-scoped) coupons
        if ($coupon['course_id'] !== null && $coupon['created_by'] !== null) {
            $maxAllowed = (int) intdiv($coursePriceKobo * $this->config->tutorCouponMaxDiscountPct, 100);
            $discount   = min($discount, $maxAllowed);
        }

        return min($coursePriceKobo, max(0, $discount));
    }
}
