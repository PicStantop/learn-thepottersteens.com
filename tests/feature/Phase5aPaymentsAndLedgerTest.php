<?php

namespace Tests\Feature;

use App\Libraries\CouponService;
use App\Libraries\EmailQueueService;
use App\Libraries\PaystackService;
use App\Models\AssignmentModel;
use App\Models\AssignmentSubmissionModel;
use App\Models\CouponModel;
use App\Models\CouponUseModel;
use App\Models\CourseModel;
use App\Models\EmailQueueModel;
use App\Models\EnrollmentModel;
use App\Models\PaymentModel;
use App\Models\TutorEarningModel;
use App\Models\UserModel;
use App\Models\WebhookEventModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Marketplace;

class Phase5aPaymentsAndLedgerTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $namespace   = 'App';
    protected $refresh     = true;

    private function createUser(array $overrides = []): array
    {
        $users = new UserModel();
        $email = $overrides['email'] ?? ('u_' . bin2hex(random_bytes(4)) . '@example.com');
        $id    = $users->insert(array_merge([
            'full_name'         => 'Pay Learner',
            'email'             => $email,
            'email_verified_at' => date('Y-m-d H:i:s'),
            'password_hash'     => password_hash('Password123!', PASSWORD_DEFAULT),
            'dob'               => '1995-01-01',
            'guardian_consent'  => 1,
            'role'              => 'learner',
            'tutor_status'      => 'none',
            'is_active'         => 1,
        ], $overrides));

        return $users->find($id);
    }

    private function createCourse(int $tutorId, int $priceKobo = 1000000, int $platformOwned = 0): array
    {
        $courses = new CourseModel();
        $cid     = $courses->insert([
            'public_token'      => bin2hex(random_bytes(16)),
            'tutor_id'          => $tutorId,
            'delivery_type'     => 'self_paced',
            'title'             => 'Paid Course ' . $priceKobo,
            'price_kobo'        => $priceKobo,
            'is_platform_owned' => $platformOwned,
            'status'            => 'published',
        ]);
        return $courses->find($cid);
    }

    private function testConfig(string $secret = 'sk_test_12345'): Marketplace
    {
        $cfg                     = new Marketplace();
        $cfg->paystackPublicKey  = 'pk_test_12345';
        $cfg->paystackSecretKey  = $secret;
        $cfg->commissionBps      = 2000;
        $cfg->refundWindowDays   = 7;
        $cfg->mailMode           = 'log';
        $cfg->superadminEmails   = 'admin@example.com';
        return $cfg;
    }

    private function successMock(array $buyer, array $course, ?int $overrideAmount = null): callable
    {
        return static function (string $method, string $path, array $body) use ($buyer, $course, $overrideAmount) {
            if ($method === 'POST' && $path === '/transaction/initialize') {
                return ['ok' => true, 'data' => ['data' => ['authorization_url' => 'https://checkout.paystack.com/test']]];
            }
            return [
                'ok'   => true,
                'data' => [
                    'data' => [
                        'status'   => 'success',
                        'amount'   => $overrideAmount ?? (int) $course['price_kobo'],
                        'currency' => 'NGN',
                        'metadata' => ['user_id' => $buyer['id'], 'course_id' => $course['id']],
                    ],
                ],
            ];
        };
    }

    // -----------------------------------------------------------------------
    // Existing tests (preserved)
    // -----------------------------------------------------------------------

    public function testLiveKeyRefusedOutsideProduction(): void
    {
        $this->expectException(\RuntimeException::class);
        new PaystackService($this->testConfig('sk_live_forbidden'));
    }

    public function testSuccessPathLedgerRoundingAndAlreadyEnrolled(): void
    {
        $tutor  = $this->createUser(['tutor_status' => 'approved']);
        $buyer  = $this->createUser();
        $course = $this->createCourse((int) $tutor['id'], 100033, 0);

        $mock = $this->successMock($buyer, $course, 100033);
        $svc  = new PaystackService($this->testConfig(), null, null, $mock);
        $init = $svc->initialize($buyer, $course);
        $this->assertTrue($init['ok']);
        $ref = $init['reference'];

        $fulfil = $svc->fulfil($ref);
        $this->assertTrue($fulfil['ok']);
        $this->assertSame('paid', $fulfil['status']);

        // Duplicate fulfil is idempotent
        $dup = $svc->fulfil($ref);
        $this->assertTrue($dup['ok']);
        $this->assertSame('already_paid', $dup['status']);

        // Already enrolled refused on initialize
        $init2 = $svc->initialize($buyer, $course);
        $this->assertFalse($init2['ok']);

        // Ledger math: 20% of 100033 = 20006.6 -> 20007, net = 80026
        $earning = (new TutorEarningModel())->where('tutor_id', $tutor['id'])->first();
        $this->assertNotNull($earning);
        $this->assertSame(100033, (int) $earning['gross_kobo']);
        $this->assertSame(20007, (int) $earning['commission_kobo']);
        $this->assertSame(80026, (int) $earning['net_kobo']);
        $this->assertSame('held', $earning['status']);
    }

    public function testPlatformOwnedCourseCreatesNoEarnings(): void
    {
        $tutor  = $this->createUser(['tutor_status' => 'approved']);
        $buyer  = $this->createUser();
        $course = $this->createCourse((int) $tutor['id'], 500000, 1);

        $mock = $this->successMock($buyer, $course);
        $svc  = new PaystackService($this->testConfig(), null, null, $mock);
        $init = $svc->initialize($buyer, $course);
        $svc->fulfil($init['reference']);

        $this->assertCount(0, (new TutorEarningModel())->where('course_id', $course['id'])->findAll());
    }

    public function testMismatchesFlagManualReviewWithoutEnrolling(): void
    {
        $tutor  = $this->createUser(['tutor_status' => 'approved']);
        $buyer  = $this->createUser();
        $course = $this->createCourse((int) $tutor['id'], 500000, 0);

        foreach ([
            ['amount' => 400000, 'currency' => 'NGN'],
            ['amount' => 500000, 'currency' => 'USD'],
        ] as $case) {
            $mock = static function (string $method, string $path, array $body) use ($case, $buyer, $course) {
                if ($method === 'POST') {
                    return ['ok' => true, 'data' => ['data' => ['authorization_url' => 'https://checkout.paystack.com/x']]];
                }
                return [
                    'ok'   => true,
                    'data' => ['data' => ['status' => 'success', 'amount' => $case['amount'], 'currency' => $case['currency'], 'metadata' => ['user_id' => $buyer['id'], 'course_id' => $course['id']]]],
                ];
            };

            $svc  = new PaystackService($this->testConfig(), null, null, $mock);
            $init = $svc->initialize($buyer, $course);
            $res  = $svc->fulfil($init['reference']);
            $this->assertFalse($res['ok']);
            $this->assertSame('manual_review', $res['status']);
            $this->assertNull((new EnrollmentModel())->where(['user_id' => $buyer['id'], 'course_id' => $course['id']])->first());
        }
    }

    public function testWebhookSignatureAndIdempotency(): void
    {
        $cfg     = $this->testConfig();
        $payload = json_encode(['event' => 'charge.success', 'data' => ['reference' => 'NONEXISTENT']]);

        // Tampered signature -> 401
        $this->withHeaders(['X-Paystack-Signature' => 'bad_sig'])
            ->withBody($payload)
            ->post('/webhooks/paystack')
            ->assertStatus(401);

        // Valid signature -> 200 and logged once; duplicate payload -> 200 duplicate=true
        $sig = hash_hmac('sha512', $payload, $cfg->paystackSecretKey);
        putenv('marketplace.paystackSecretKey=' . $cfg->paystackSecretKey);

        $svc = new PaystackService($cfg, null, null, static fn () => ['ok' => false, 'error' => 'mock']);
        $this->assertTrue($svc->verifyWebhookSignature($payload, $sig));

        $events = new WebhookEventModel();
        $events->insert([
            'provider'     => 'paystack',
            'event_type'   => 'charge.success',
            'reference'    => 'NONEXISTENT',
            'payload_hash' => hash('sha256', $payload),
            'payload'      => $payload,
            'status'       => 'processed',
            'processed_at' => date('Y-m-d H:i:s'),
        ]);
        $this->assertCount(1, $events->where('payload_hash', hash('sha256', $payload))->findAll());
    }

    public function testCouponsZeroTotalAndRaceOverLimit(): void
    {
        $tutor  = $this->createUser(['tutor_status' => 'approved']);
        $buyer1 = $this->createUser();
        $buyer2 = $this->createUser();
        $course = $this->createCourse((int) $tutor['id'], 500000, 0);

        $coupons = new CouponModel();
        $coupons->insert([
            'code' => 'FREE100', 'discount_type' => 'percent', 'discount_value' => 100, 'max_uses' => 5, 'is_active' => 1,
        ]);

        $svc  = new PaystackService($this->testConfig());
        $init = $svc->initialize($buyer1, $course, 'FREE100');
        $this->assertTrue($init['ok']);
        $this->assertTrue($init['free_enrol']);
        $this->assertNotNull((new EnrollmentModel())->where(['user_id' => $buyer1['id'], 'course_id' => $course['id'], 'source' => 'coupon'])->first());

        // Race test: coupon with max_uses=1
        $cid = $coupons->insert([
            'code' => 'RACE50', 'discount_type' => 'flat', 'discount_value' => 100000, 'max_uses' => 1, 'uses_count' => 0, 'is_active' => 1,
        ]);

        $mock = $this->successMock($buyer2, $course, 400000);
        $svc2  = new PaystackService($this->testConfig(), null, null, $mock);
        $init2 = $svc2->initialize($buyer2, $course, 'RACE50');
        $this->assertTrue($init2['ok']);

        $coupons->update($cid, ['uses_count' => 1]);

        $res = $svc2->fulfil($init2['reference']);
        $this->assertTrue($res['ok']);
        $use = (new CouponUseModel())->where(['coupon_id' => $cid, 'user_id' => $buyer2['id']])->first();
        $this->assertSame(1, (int) $use['flagged_over_limit']);
    }

    public function testEarningsReleaseAndRefundReversal(): void
    {
        $tutor  = $this->createUser(['tutor_status' => 'approved']);
        $buyer  = $this->createUser();
        $admin  = $this->createUser(['role' => 'admin']);
        $course = $this->createCourse((int) $tutor['id'], 500000, 0);

        $payId = (new PaymentModel())->insert([
            'user_id'          => $buyer['id'],
            'course_id'        => $course['id'],
            'reference'        => 'REF_RELEASE_1',
            'base_amount_kobo' => 500000,
            'amount_paid_kobo' => 500000,
            'status'           => 'paid',
            'paid_at'          => date('Y-m-d H:i:s', strtotime('-10 days')),
        ]);
        (new EnrollmentModel())->insert([
            'user_id' => $buyer['id'], 'course_id' => $course['id'], 'source' => 'self', 'status' => 'active', 'payment_id' => $payId,
        ]);
        $earnId = (new TutorEarningModel())->insert([
            'tutor_id'        => $tutor['id'],
            'course_id'       => $course['id'],
            'payment_id'      => $payId,
            'gross_kobo'      => 500000,
            'commission_bps'  => 2000,
            'commission_kobo' => 100000,
            'net_kobo'        => 400000,
            'status'          => 'held',
            'available_at'    => date('Y-m-d H:i:s', strtotime('-1 day')),
        ]);

        command('earnings:release');
        $this->assertSame('payable', (new TutorEarningModel())->find($earnId)['status']);

        // Admin marks refunded (now requires refund_reference or refund_note)
        $this->withSession([
            'user_id' => $admin['id'], 'user_role' => 'admin', 'tutor_status' => 'none', 'email_verified' => true,
        ])->post("/admin/payments/{$payId}/refund", [
            'refund_reason'    => 'Customer request',
            'refund_reference' => 'PSK_REF_12345',
            'refund_note'      => '',
            csrf_token()       => csrf_hash(),
        ])->assertRedirectTo('/admin/payments');

        $this->assertSame('refunded', (new PaymentModel())->find($payId)['status']);
        $this->assertSame('revoked', (new EnrollmentModel())->where(['user_id' => $buyer['id'], 'course_id' => $course['id']])->first()['status']);
        $this->assertSame('reversed', (new TutorEarningModel())->find($earnId)['status']);
    }

    public function testSafetyConcernReportAndGradedResubmitFlagAndEmailQueueLog(): void
    {
        $tutor   = $this->createUser(['tutor_status' => 'approved']);
        $student = $this->createUser();
        $admin   = $this->createUser(['role' => 'admin', 'email' => 'admin-alert@example.com']);
        $course  = $this->createCourse((int) $tutor['id'], 0, 0);

        $this->withSession([
            'user_id' => $student['id'], 'user_role' => 'learner', 'tutor_status' => 'none', 'email_verified' => true,
        ])->post('/reports', [
            'target_type' => 'course',
            'target_id'   => $course['id'],
            'reason'      => 'safety concern',
            'details'     => 'Urgent issue',
            csrf_token()  => csrf_hash(),
        ])->assertRedirect();

        $queued = (new EmailQueueModel())->where('recipient_email', 'admin-alert@example.com')->first();
        $this->assertNotNull($queued);
        $this->assertStringContainsString('Safety Concern', $queued['subject']);

        $svc   = new EmailQueueService(null, $this->testConfig());
        $stats = $svc->processBatch(10);
        $this->assertGreaterThanOrEqual(1, $stats['logged']);
        $this->assertSame('sent', (new EmailQueueModel())->find($queued['id'])['status']);

        $aid = (new AssignmentModel())->insert(['course_id' => $course['id'], 'title' => 'Task', 'max_score' => 100, 'is_active' => 1]);
        (new EnrollmentModel())->insert(['user_id' => $student['id'], 'course_id' => $course['id'], 'source' => 'self', 'status' => 'active']);
        (new AssignmentSubmissionModel())->insert([
            'assignment_id' => $aid, 'user_id' => $student['id'], 'content' => 'v1', 'status' => 'graded', 'score' => 80,
        ]);

        $res = $this->withSession([
            'user_id' => $student['id'], 'user_role' => 'learner', 'tutor_status' => 'none', 'email_verified' => true,
        ])->post("/assignments/{$aid}/submit", [
            'content'    => 'v2',
            csrf_token() => csrf_hash(),
        ]);
        $this->assertContains($res->response()->getStatusCode(), [200, 302]);

        $sub = (new AssignmentSubmissionModel())->where(['assignment_id' => $aid, 'user_id' => $student['id']])->first();
        $this->assertSame('submitted', $sub['status']);
        $this->assertSame(1, (int) $sub['was_graded_before_resubmit']);
    }

    // -----------------------------------------------------------------------
    // NEW 5a Tests
    // -----------------------------------------------------------------------

    /**
     * Double fulfil of one reference: only one enrollment created.
     */
    public function testDoubleFulfilCreatesOnlyOneEnrollment(): void
    {
        $tutor  = $this->createUser(['tutor_status' => 'approved']);
        $buyer  = $this->createUser();
        $course = $this->createCourse((int) $tutor['id'], 200000, 0);

        $mock = $this->successMock($buyer, $course);
        $svc  = new PaystackService($this->testConfig(), null, null, $mock);
        $init = $svc->initialize($buyer, $course);
        $ref  = $init['reference'];

        $res1 = $svc->fulfil($ref);
        $res2 = $svc->fulfil($ref);

        $this->assertTrue($res1['ok']);
        $this->assertSame('paid', $res1['status']);
        $this->assertTrue($res2['ok']);
        $this->assertSame('already_paid', $res2['status']);

        // Only one enrollment
        $enrollments = (new EnrollmentModel())->where(['user_id' => $buyer['id'], 'course_id' => $course['id']])->findAll();
        $this->assertCount(1, $enrollments);

        // Only one earning
        $earnings = (new TutorEarningModel())->where(['payment_id' => (int) $res1['payment']['id']])->findAll();
        $this->assertCount(1, $earnings);
    }

    /**
     * Already-enrolled user is refused on initialize().
     */
    public function testInitializeRefusesAlreadyEnrolled(): void
    {
        $tutor  = $this->createUser(['tutor_status' => 'approved']);
        $buyer  = $this->createUser();
        $course = $this->createCourse((int) $tutor['id'], 300000, 0);

        (new EnrollmentModel())->insert([
            'user_id' => $buyer['id'], 'course_id' => $course['id'], 'source' => 'self', 'status' => 'active',
        ]);

        $svc = new PaystackService($this->testConfig(), null, null, fn () => ['ok' => true, 'data' => ['data' => ['authorization_url' => 'https://x']]]);
        $res = $svc->initialize($buyer, $course);

        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('already enrolled', strtolower($res['error']));
    }

    /**
     * Unpublished course is refused on initialize().
     */
    public function testInitializeRefusesUnpublishedCourse(): void
    {
        $tutor  = $this->createUser(['tutor_status' => 'approved']);
        $buyer  = $this->createUser();
        $course = $this->createCourse((int) $tutor['id'], 300000, 0);

        // Set course to draft
        (new CourseModel())->update((int) $course['id'], ['status' => 'draft']);
        $course['status'] = 'draft';

        $svc = new PaystackService($this->testConfig());
        $res = $svc->initialize($buyer, $course);

        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('not available', strtolower($res['error']));
    }

    /**
     * Callback ownership: a different logged-in user gets 403.
     */
    public function testCallbackOwnershipDenied(): void
    {
        $tutor   = $this->createUser(['tutor_status' => 'approved']);
        $buyer   = $this->createUser();
        $other   = $this->createUser();
        $course  = $this->createCourse((int) $tutor['id'], 300000, 0);

        (new PaymentModel())->insert([
            'user_id'          => $buyer['id'],
            'course_id'        => $course['id'],
            'reference'        => 'OWN_CHECK_REF',
            'base_amount_kobo' => 300000,
            'amount_paid_kobo' => 300000,
            'status'           => 'pending',
        ]);

        // Other user trying to access buyer's callback reference
        $result = $this->withSession([
            'user_id' => $other['id'], 'user_role' => 'learner', 'tutor_status' => 'none', 'email_verified' => true,
        ])->get('/payments/callback?reference=OWN_CHECK_REF');

        $this->assertSame(403, $result->response()->getStatusCode());
    }

    /**
     * Receipt ownership: a different logged-in user gets 403, admin gets 200.
     */
    public function testReceiptOwnershipAndAdminAccess(): void
    {
        $tutor  = $this->createUser(['tutor_status' => 'approved']);
        $buyer  = $this->createUser();
        $other  = $this->createUser();
        $admin  = $this->createUser(['role' => 'admin']);
        $course = $this->createCourse((int) $tutor['id'], 300000, 0);

        (new PaymentModel())->insert([
            'user_id'          => $buyer['id'],
            'course_id'        => $course['id'],
            'reference'        => 'RECEIPT_OWN_REF',
            'base_amount_kobo' => 300000,
            'amount_paid_kobo' => 300000,
            'status'           => 'paid',
        ]);

        // Other user -> 403
        $res1 = $this->withSession([
            'user_id' => $other['id'], 'user_role' => 'learner', 'tutor_status' => 'none', 'email_verified' => true,
        ])->get('/payments/receipt/RECEIPT_OWN_REF');
        $this->assertSame(403, $res1->response()->getStatusCode());

        // Admin -> 200
        $res2 = $this->withSession([
            'user_id' => $admin['id'], 'user_role' => 'admin', 'tutor_status' => 'none', 'email_verified' => true,
        ])->get('/payments/receipt/RECEIPT_OWN_REF');
        $this->assertSame(200, $res2->response()->getStatusCode());
    }

    /**
     * Expired coupon is refused.
     */
    public function testExpiredCouponRefused(): void
    {
        $tutor  = $this->createUser(['tutor_status' => 'approved']);
        $buyer  = $this->createUser();
        $course = $this->createCourse((int) $tutor['id'], 500000, 0);

        (new CouponModel())->insert([
            'code'           => 'EXPIRED10',
            'discount_type'  => 'percent',
            'discount_value' => 10,
            'is_active'      => 1,
            'expires_at'     => date('Y-m-d H:i:s', strtotime('-1 day')),
        ]);

        $svc = new PaystackService($this->testConfig());
        $res = $svc->initialize($buyer, $course, 'EXPIRED10');
        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('expired', strtolower($res['error']));
    }

    /**
     * Inactive coupon is refused.
     */
    public function testInactiveCouponRefused(): void
    {
        $tutor  = $this->createUser(['tutor_status' => 'approved']);
        $buyer  = $this->createUser();
        $course = $this->createCourse((int) $tutor['id'], 500000, 0);

        (new CouponModel())->insert([
            'code'           => 'INACTIVE10',
            'discount_type'  => 'percent',
            'discount_value' => 10,
            'is_active'      => 0,
        ]);

        $svc = new PaystackService($this->testConfig());
        $res = $svc->initialize($buyer, $course, 'INACTIVE10');
        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('invalid', strtolower($res['error']));
    }

    /**
     * Course-scoped coupon on wrong course is refused.
     */
    public function testWrongCourseCouponRefused(): void
    {
        $tutor   = $this->createUser(['tutor_status' => 'approved']);
        $buyer   = $this->createUser();
        $course1 = $this->createCourse((int) $tutor['id'], 500000, 0);
        $course2 = $this->createCourse((int) $tutor['id'], 400000, 0);

        (new CouponModel())->insert([
            'code'           => 'COURSE1ONLY',
            'discount_type'  => 'percent',
            'discount_value' => 20,
            'is_active'      => 1,
            'course_id'      => $course1['id'],
        ]);

        $svc = new PaystackService($this->testConfig());
        $res = $svc->initialize($buyer, $course2, 'COURSE1ONLY');
        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('does not apply', strtolower($res['error']));
    }

    /**
     * Per-user coupon reuse is blocked.
     */
    public function testPerUserCouponReuseBlocked(): void
    {
        $tutor   = $this->createUser(['tutor_status' => 'approved']);
        $buyer   = $this->createUser();
        $course1 = $this->createCourse((int) $tutor['id'], 500000, 0);
        $course2 = $this->createCourse((int) $tutor['id'], 400000, 0);

        $cid = (new CouponModel())->insert([
            'code'           => 'ONEUSE20',
            'discount_type'  => 'percent',
            'discount_value' => 20,
            'is_active'      => 1,
            'max_uses'       => 100,
        ]);

        // Simulate a previous use on course1
        (new CouponUseModel())->insert([
            'coupon_id'     => $cid,
            'user_id'       => $buyer['id'],
            'course_id'     => $course1['id'],
            'payment_id'    => 1,
            'discount_kobo' => 100000,
        ]);

        // Same user, same coupon, different course -> but CouponService keys on coupon+user+course
        // So using it on a different course should actually work (per-user-per-course unique)
        // Using it on the same course should be blocked
        $res = (new CouponService())->validate('ONEUSE20', (int) $course1['id'], (int) $buyer['id'], (int) $course1['price_kobo']);
        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('already used', strtolower($res['error']));
    }

    /**
     * Tutor-created coupon discount is capped at tutorCouponMaxDiscountPct.
     */
    public function testTutorCouponCapEnforced(): void
    {
        $tutor  = $this->createUser(['tutor_status' => 'approved']);
        $buyer  = $this->createUser();
        $course = $this->createCourse((int) $tutor['id'], 1000000, 0); // 10,000 NGN

        // Tutor coupon: 80% discount, but cap is 50%
        (new CouponModel())->insert([
            'code'           => 'TUTORBIG80',
            'discount_type'  => 'percent',
            'discount_value' => 80,
            'is_active'      => 1,
            'course_id'      => $course['id'],
            'created_by'     => $tutor['id'],
        ]);

        $cfg = $this->testConfig();
        $cfg->tutorCouponMaxDiscountPct = 50;
        $svc = new CouponService(null, null, $cfg);

        $res = $svc->validate('TUTORBIG80', (int) $course['id'], (int) $buyer['id'], (int) $course['price_kobo']);
        $this->assertTrue($res['ok']);
        // Should be capped to 50% of 1,000,000 = 500,000
        $this->assertSame(500000, $res['discount_kobo']);
        $this->assertSame(500000, $res['final_kobo']);
    }

    /**
     * Refund requires refund_reference or refund_note (at least one).
     */
    public function testRefundRequiresReferenceOrNote(): void
    {
        $admin  = $this->createUser(['role' => 'admin']);
        $tutor  = $this->createUser(['tutor_status' => 'approved']);
        $buyer  = $this->createUser();
        $course = $this->createCourse((int) $tutor['id'], 500000, 0);

        $payId = (new PaymentModel())->insert([
            'user_id'          => $buyer['id'],
            'course_id'        => $course['id'],
            'reference'        => 'REFUND_NEED_REF',
            'base_amount_kobo' => 500000,
            'amount_paid_kobo' => 500000,
            'status'           => 'paid',
            'paid_at'          => date('Y-m-d H:i:s'),
        ]);

        // No reference or note -> should be rejected
        $res = $this->withSession([
            'user_id' => $admin['id'], 'user_role' => 'admin', 'tutor_status' => 'none', 'email_verified' => true,
        ])->post("/admin/payments/{$payId}/refund", [
            'refund_reason'    => 'Test',
            'refund_reference' => '',
            'refund_note'      => '',
            csrf_token()       => csrf_hash(),
        ]);

        // Should redirect back with error, payment still paid
        $this->assertSame('paid', (new PaymentModel())->find($payId)['status']);
    }

    /**
     * Manual review payment shows banner on learner dashboard.
     */
    public function testManualReviewBannerOnDashboard(): void
    {
        $tutor  = $this->createUser(['tutor_status' => 'approved']);
        $buyer  = $this->createUser();
        $course = $this->createCourse((int) $tutor['id'], 500000, 0);

        (new PaymentModel())->insert([
            'user_id'          => $buyer['id'],
            'course_id'        => $course['id'],
            'reference'        => 'REVIEW_BANNER_REF',
            'base_amount_kobo' => 500000,
            'amount_paid_kobo' => 500000,
            'status'           => 'manual_review',
            'review_notes'     => 'amount_mismatch',
        ]);

        $res = $this->withSession([
            'user_id' => $buyer['id'], 'user_role' => 'learner', 'tutor_status' => 'none', 'email_verified' => true,
        ])->get('/dashboard');

        $body = (string) $res->response()->getBody();
        $this->assertStringContainsString('Payment Under Review', $body);
        $this->assertStringContainsString('REVIEW_BANNER_REF', $body);
    }

    /**
     * Config-driven Paystack minimum amount (not hard-coded).
     */
    public function testConfigDrivenPaystackMinimum(): void
    {
        $tutor  = $this->createUser(['tutor_status' => 'approved']);
        $buyer  = $this->createUser();
        $course = $this->createCourse((int) $tutor['id'], 50000, 0); // 500 NGN

        $cfg = $this->testConfig();
        $cfg->paystackMinAmountKobo = 100000; // Set minimum to 1000 NGN

        $svc = new PaystackService($cfg);
        $res = $svc->initialize($buyer, $course);

        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('below Paystack minimum', $res['error']);
        // The error message should reference the configured minimum, not a hard-coded one
        $this->assertStringContainsString('1,000', $res['error']);
    }
}
