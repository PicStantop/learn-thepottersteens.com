<?php

namespace App\Libraries;

use App\Models\CourseModel;
use App\Models\EnrollmentModel;
use App\Models\PaymentModel;
use Config\Database;
use Config\Marketplace;

/**
 * Paystack payment initialization and idempotent fulfilment.
 *
 * Minimum charge note: Paystack NGN transactions require at least 100 NGN (10,000 kobo).
 * Zero-total checkouts after a 100% coupon skip Paystack and enrol directly.
 */
class PaystackService
{
    private Marketplace $config;
    private EmailQueueService $mailer;
    private CouponService $coupons;

    /** @var callable|null */
    private $httpTransport;

    public function __construct(
        ?Marketplace $config = null,
        ?EmailQueueService $mailer = null,
        ?CouponService $coupons = null,
        ?callable $httpTransport = null
    ) {
        $this->config        = $config ?? config('Marketplace');
        $this->mailer        = $mailer ?? new EmailQueueService(null, $this->config);
        $this->coupons       = $coupons ?? new CouponService(null, null, $this->config);
        $this->httpTransport = $httpTransport;

        if (ENVIRONMENT !== 'production' && str_starts_with($this->config->paystackSecretKey, 'sk_live_')) {
            throw new \RuntimeException('Live Paystack secret key (sk_live_) is forbidden outside production.');
        }
    }

    /**
     * @return array{ok: bool, error?: string, free_enrol?: bool, authorization_url?: string, reference?: string}
     */
    public function initialize(array $user, array $course, ?string $couponCode = null): array
    {
        if (($user['email_verified_at'] ?? null) === null) {
            return ['ok' => false, 'error' => 'Please verify your email address before purchasing.'];
        }

        if (! (new GuardianPolicy($this->config))->canEnrollPayOrPost($user)) {
            return ['ok' => false, 'error' => 'Parent/guardian consent is required before purchasing.'];
        }

        if (($course['status'] ?? '') !== 'published') {
            return ['ok' => false, 'error' => 'This course is not available for purchase.'];
        }

        $userId   = (int) $user['id'];
        $courseId = (int) $course['id'];

        $existingEnr = (new EnrollmentModel())->where(['user_id' => $userId, 'course_id' => $courseId])->first();
        if ($existingEnr && $existingEnr['status'] === 'active') {
            return ['ok' => false, 'error' => 'You are already enrolled in this course.'];
        }
        if ($existingEnr && $existingEnr['status'] === 'revoked') {
            return ['ok' => false, 'error' => 'Your enrolment in this course was revoked.'];
        }

        $baseKobo     = (int) $course['price_kobo'];
        $discountKobo = 0;
        $couponId     = null;

        if ($couponCode !== null && trim($couponCode) !== '') {
            $cRes = $this->coupons->validate($couponCode, $courseId, $userId, $baseKobo);
            if (! $cRes['ok']) {
                return ['ok' => false, 'error' => $cRes['error']];
            }
            $couponId     = (int) $cRes['coupon']['id'];
            $discountKobo = (int) $cRes['discount_kobo'];
        }

        $finalKobo = max(0, $baseKobo - $discountKobo);

        // Zero-total after coupon skips Paystack and enrols directly
        if ($finalKobo === 0) {
            return $this->completeZeroTotalCheckout($user, $course, $baseKobo, $discountKobo, $couponId);
        }

        if ($finalKobo < $this->config->paystackMinAmountKobo) {
            $minNaira = number_format($this->config->paystackMinAmountKobo / 100, 0);
            return ['ok' => false, 'error' => 'Payable amount after discount is below Paystack minimum (NGN ' . $minNaira . ').'];
        }

        $reference = 'TPT_' . strtoupper(bin2hex(random_bytes(10)));
        $payments  = new PaymentModel();
        $paymentId = (int) $payments->insert([
            'user_id'          => $userId,
            'course_id'        => $courseId,
            'reference'        => $reference,
            'provider'         => 'paystack',
            'base_amount_kobo' => $baseKobo,
            'discount_kobo'    => $discountKobo,
            'amount_paid_kobo' => $finalKobo,
            'currency'         => 'NGN',
            'status'           => 'pending',
            'coupon_id'        => $couponId,
        ]);

        $payload = [
            'email'        => (string) $user['email'],
            'amount'       => $finalKobo,
            'currency'     => 'NGN',
            'reference'    => $reference,
            'callback_url' => site_url('payments/callback'),
            'metadata'     => [
                'user_id'    => $userId,
                'course_id'  => $courseId,
                'payment_id' => $paymentId,
            ],
        ];

        $res = $this->requestPaystack('POST', '/transaction/initialize', $payload);
        if (! $res['ok'] || empty($res['data']['data']['authorization_url'])) {
            $payments->update($paymentId, ['status' => 'failed', 'review_notes' => $res['error'] ?? 'Init failed']);
            return ['ok' => false, 'error' => 'Could not initialize payment. Please try again.'];
        }

        return [
            'ok'                => true,
            'free_enrol'        => false,
            'reference'         => $reference,
            'authorization_url' => (string) $res['data']['data']['authorization_url'],
        ];
    }

    /**
     * Idempotent fulfilment used by both browser callback and signed webhook.
     *
     * @return array{ok: bool, status: string, message: string, payment?: array}
     */
    public function fulfil(string $reference): array
    {
        $reference = trim($reference);
        if ($reference === '') {
            return ['ok' => false, 'status' => 'invalid', 'message' => 'Missing payment reference.'];
        }

        $verify = $this->requestPaystack('GET', '/transaction/verify/' . rawurlencode($reference));
        if (! $verify['ok'] || ! isset($verify['data']['data']['status'])) {
            return ['ok' => false, 'status' => 'verify_error', 'message' => 'Could not verify transaction with Paystack.'];
        }

        $psData = $verify['data']['data'];
        $db     = Database::connect();

        $db->transException(true)->transStart();

        $payment = $db->query('SELECT * FROM payments WHERE reference = ? FOR UPDATE', [$reference])->getRowArray();
        if (! $payment) {
            $db->transComplete();
            return ['ok' => false, 'status' => 'not_found', 'message' => 'Payment record not found.'];
        }

        if ($payment['status'] === 'paid') {
            $db->transComplete();
            return ['ok' => true, 'status' => 'already_paid', 'message' => 'Payment already processed.', 'payment' => $payment];
        }

        if ($payment['status'] === 'refunded') {
            $db->transComplete();
            return ['ok' => false, 'status' => 'refunded', 'message' => 'Payment was refunded.', 'payment' => $payment];
        }

        // Strict verification checks
        $psStatus   = (string) ($psData['status'] ?? '');
        $psAmount   = (int) ($psData['amount'] ?? -1);
        $psCurrency = strtoupper((string) ($psData['currency'] ?? ''));
        $meta       = is_array($psData['metadata'] ?? null) ? $psData['metadata'] : [];

        $mismatchReasons = [];
        if ($psStatus !== 'success') {
            $mismatchReasons[] = 'paystack_status=' . $psStatus;
        }
        if ($psAmount !== (int) $payment['amount_paid_kobo']) {
            $mismatchReasons[] = "amount_mismatch(ps={$psAmount},expected={$payment['amount_paid_kobo']})";
        }
        if ($psCurrency !== strtoupper((string) $payment['currency'])) {
            $mismatchReasons[] = "currency_mismatch(ps={$psCurrency},expected={$payment['currency']})";
        }
        if (isset($meta['user_id']) && (int) $meta['user_id'] !== (int) $payment['user_id']) {
            $mismatchReasons[] = 'metadata_user_mismatch';
        }
        if (isset($meta['course_id']) && (int) $meta['course_id'] !== (int) $payment['course_id']) {
            $mismatchReasons[] = 'metadata_course_mismatch';
        }

        if (! empty($mismatchReasons)) {
            $notes = implode('; ', $mismatchReasons);
            $db->table('payments')->where('id', (int) $payment['id'])->update([
                'status'       => 'manual_review',
                'review_notes' => $notes,
                'metadata'     => json_encode($psData),
            ]);
            $db->transComplete();

            $this->mailer->notifyAdmins(
                'Payment flagged for manual review: ' . $reference,
                '<p>Reference <strong>' . esc($reference) . '</strong> failed strict verification: ' . esc($notes) . '</p>'
            );

            return ['ok' => false, 'status' => 'manual_review', 'message' => 'Payment flagged for manual review.', 'payment' => $payment];
        }

        $now = date('Y-m-d H:i:s');
        $db->table('payments')->where('id', (int) $payment['id'])->update([
            'status'   => 'paid',
            'paid_at'  => $now,
            'metadata' => json_encode($psData),
        ]);

        // Atomic coupon consumption if a coupon was applied
        $overLimitFlag = false;
        if ($payment['coupon_id'] !== null) {
            $cid = (int) $payment['coupon_id'];
            $db->query(
                'UPDATE coupons SET uses_count = uses_count + 1 WHERE id = ? AND (max_uses IS NULL OR uses_count < max_uses)',
                [$cid]
            );
            $overLimit = $db->affectedRows() === 0 ? 1 : 0;
            if ($overLimit === 1) {
                $overLimitFlag = true;
            }
            $db->query(
                'INSERT IGNORE INTO coupon_uses (coupon_id, user_id, course_id, payment_id, discount_kobo, flagged_over_limit)
                 VALUES (?, ?, ?, ?, ?, ?)',
                [$cid, (int) $payment['user_id'], (int) $payment['course_id'], (int) $payment['id'], (int) $payment['discount_kobo'], $overLimit]
            );
        }

        $course = (new CourseModel())->find((int) $payment['course_id']);
        $source = ($course && ($course['delivery_type'] ?? '') === 'cohort') ? 'techverse' : 'self';

        $db->query(
            'INSERT INTO enrollments (user_id, course_id, source, status, payment_id, enrolled_at)
             VALUES (?, ?, ?, "active", ?, ?)
             ON DUPLICATE KEY UPDATE status = IF(status = "revoked", status, "active"), payment_id = VALUES(payment_id)',
            [(int) $payment['user_id'], (int) $payment['course_id'], $source, (int) $payment['id'], $now]
        );

        // Earnings ledger for tutor-owned courses
        if ($course && (int) $course['is_platform_owned'] === 0 && ! empty($course['tutor_id'])) {
            $grossKobo      = (int) $payment['amount_paid_kobo'];
            $commissionBps  = $this->config->commissionBps;
            $commissionKobo = (int) intdiv($grossKobo * $commissionBps + 5000, 10000);
            $netKobo        = $grossKobo - $commissionKobo;
            $availableAt    = date('Y-m-d H:i:s', strtotime($now . ' +' . $this->config->refundWindowDays . ' days'));

            $db->query(
                'INSERT IGNORE INTO tutor_earnings
                    (tutor_id, course_id, payment_id, gross_kobo, commission_bps, commission_kobo, net_kobo, status, available_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, "held", ?)',
                [(int) $course['tutor_id'], (int) $course['id'], (int) $payment['id'], $grossKobo, $commissionBps, $commissionKobo, $netKobo, $availableAt]
            );
        }

        $db->transComplete();

        // Post-commit notifications
        $user = $db->table('users')->where('id', (int) $payment['user_id'])->get()->getRowArray();
        if ($user && $course) {
            $amountStr = 'NGN ' . number_format(((int) $payment['amount_paid_kobo']) / 100, 2);
            $this->mailer->queue(
                (string) $user['email'],
                (string) $user['full_name'],
                'Payment Receipt: ' . $course['title'],
                '<p>Hi ' . esc((string) $user['full_name']) . ',</p><p>Your enrolment in <strong>' . esc((string) $course['title']) . '</strong> is confirmed. Amount paid: ' . esc($amountStr) . ' (Ref: ' . esc($reference) . ').</p>'
            );
        }

        if ($overLimitFlag) {
            $this->mailer->notifyAdmins(
                'Coupon limit race honoured: ' . $reference,
                '<p>Coupon ID ' . (int) $payment['coupon_id'] . ' exhausted max_uses during payment ' . esc($reference) . '. Sale was honoured and flagged.</p>'
            );
        }

        $updatedPayment = $db->table('payments')->where('id', (int) $payment['id'])->get()->getRowArray();

        return [
            'ok'      => true,
            'status'  => 'paid',
            'message' => 'Payment verified and enrolment confirmed.',
            'payment' => $updatedPayment,
        ];
    }

    public function verifyWebhookSignature(string $rawBody, string $signature): bool
    {
        if ($signature === '' || $this->config->paystackSecretKey === '') {
            return false;
        }
        $expected = hash_hmac('sha512', $rawBody, $this->config->paystackSecretKey);
        return hash_equals($expected, $signature);
    }

    private function completeZeroTotalCheckout(array $user, array $course, int $baseKobo, int $discountKobo, ?int $couponId): array
    {
        $db        = Database::connect();
        $reference = 'FREE_' . strtoupper(bin2hex(random_bytes(10)));
        $now       = date('Y-m-d H:i:s');

        $db->transException(true)->transStart();

        if ($couponId !== null) {
            $db->query(
                'UPDATE coupons SET uses_count = uses_count + 1 WHERE id = ? AND (max_uses IS NULL OR uses_count < max_uses)',
                [$couponId]
            );
            if ($db->affectedRows() === 0) {
                $db->transRollback();
                return ['ok' => false, 'error' => 'This coupon has just reached its usage limit.'];
            }
        }

        $db->table('payments')->insert([
            'user_id'          => (int) $user['id'],
            'course_id'        => (int) $course['id'],
            'reference'        => $reference,
            'provider'         => 'coupon',
            'base_amount_kobo' => $baseKobo,
            'discount_kobo'    => $discountKobo,
            'amount_paid_kobo' => 0,
            'currency'         => 'NGN',
            'status'           => 'paid',
            'coupon_id'        => $couponId,
            'paid_at'          => $now,
        ]);
        $paymentId = (int) $db->insertID();

        if ($couponId !== null) {
            $db->table('coupon_uses')->insert([
                'coupon_id'     => $couponId,
                'user_id'       => (int) $user['id'],
                'course_id'     => (int) $course['id'],
                'payment_id'    => $paymentId,
                'discount_kobo' => $discountKobo,
            ]);
        }

        $db->table('enrollments')->insert([
            'user_id'     => (int) $user['id'],
            'course_id'   => (int) $course['id'],
            'source'      => 'coupon',
            'status'      => 'active',
            'payment_id'  => $paymentId,
            'enrolled_at' => $now,
        ]);

        $db->transComplete();

        $this->mailer->queue(
            (string) $user['email'],
            (string) $user['full_name'],
            'Enrolment Confirmed: ' . $course['title'],
            '<p>Hi ' . esc((string) $user['full_name']) . ',</p><p>Your 100% coupon enrolment in <strong>' . esc((string) $course['title']) . '</strong> is confirmed (Ref: ' . esc($reference) . ').</p>'
        );

        return ['ok' => true, 'free_enrol' => true, 'reference' => $reference];
    }

    /**
     * @return array{ok: bool, data?: array, error?: string}
     */
    public function requestPaystack(string $method, string $path, array $body = []): array
    {
        if ($this->httpTransport !== null) {
            return ($this->httpTransport)($method, $path, $body);
        }

        $url = 'https://api.paystack.co' . $path;
        $ch  = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $this->config->paystackSecretKey,
                'Content-Type: application/json',
            ],
            CURLOPT_TIMEOUT => 30,
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        $resp = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($err || ! $resp) {
            return ['ok' => false, 'error' => 'cURL error: ' . $err];
        }
        $decoded = json_decode((string) $resp, true);
        if ($code < 200 || $code >= 300 || ! is_array($decoded)) {
            return ['ok' => false, 'error' => 'HTTP ' . $code . ': ' . ($decoded['message'] ?? 'Paystack error')];
        }
        return ['ok' => true, 'data' => $decoded];
    }
}
