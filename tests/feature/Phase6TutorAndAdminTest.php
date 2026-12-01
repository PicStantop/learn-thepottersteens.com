<?php

namespace Tests\Feature;

use App\Libraries\AccessService;
use App\Libraries\BunnyService;
use App\Models\AnnouncementModel;
use App\Models\AssignmentModel;
use App\Models\CouponModel;
use App\Models\CourseModel;
use App\Models\EmailQueueModel;
use App\Models\EnrollmentModel;
use App\Models\LessonModel;
use App\Models\PaymentModel;
use App\Models\TutorApplicationModel;
use App\Models\TutorEarningModel;
use App\Models\UserModel;
use App\Models\WebhookEventModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Marketplace;

class Phase6TutorAndAdminTest extends CIUnitTestCase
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
            'full_name'         => 'Test Tutor',
            'email'             => $email,
            'email_verified_at' => date('Y-m-d H:i:s'),
            'password_hash'     => password_hash('Password123!', PASSWORD_DEFAULT),
            'dob'               => '1992-01-01',
            'guardian_consent'  => 1,
            'role'              => 'learner',
            'tutor_status'      => 'approved',
            'is_active'         => 1,
        ], $overrides));

        return $users->find($id);
    }

    private function createCourse(int $tutorId, array $overrides = []): array
    {
        $courses = new CourseModel();
        $cid     = $courses->insert(array_merge([
            'public_token'      => bin2hex(random_bytes(16)),
            'tutor_id'          => $tutorId,
            'delivery_type'     => 'self_paced',
            'title'             => 'Course ' . bin2hex(random_bytes(3)),
            'description'       => 'Description',
            'outcomes'          => 'Outcomes',
            'category'          => 'Coding',
            'track'             => 'web',
            'level'             => 'beginner',
            'price_kobo'        => 500000,
            'is_platform_owned' => 0,
            'status'            => 'draft',
        ], $overrides));

        return $courses->find($cid);
    }

    private function tutorSession(array $user): array
    {
        return [
            'user_id'        => $user['id'],
            'user_name'      => $user['full_name'],
            'user_role'      => $user['role'],
            'tutor_status'   => $user['tutor_status'],
            'email_verified' => $user['email_verified_at'] !== null,
        ];
    }

    public function testOwnershipChecksDenyOtherTutor(): void
    {
        $tutorA = $this->createUser();
        $tutorB = $this->createUser();
        $course = $this->createCourse((int) $tutorA['id']);
        $lessonId = (new LessonModel())->insert([
            'public_token' => bin2hex(random_bytes(16)),
            'course_id'    => $course['id'],
            'title'        => 'L1',
            'order_index'  => 1,
        ]);

        $sessionB = $this->tutorSession($tutorB);

        $this->withSession($sessionB)->get('/tutor/courses/' . $course['public_token'] . '/edit')->assertStatus(403);
        $this->withSession($sessionB)->post('/tutor/courses/' . $course['public_token'] . '/update', [
            'title' => 'Hijack', 'price_naira' => 5000, csrf_token() => csrf_hash(),
        ])->assertStatus(403);
        $this->withSession($sessionB)->post('/tutor/courses/' . $course['public_token'] . '/submit-review', [
            csrf_token() => csrf_hash(),
        ])->assertStatus(403);
        $this->withSession($sessionB)->get('/tutor/courses/' . $course['public_token'] . '/lessons')->assertStatus(403);
        $this->withSession($sessionB)->post('/tutor/courses/' . $course['public_token'] . '/lessons', [
            'title' => 'Hijack Lesson', csrf_token() => csrf_hash(),
        ])->assertStatus(403);
        $this->withSession($sessionB)->post('/tutor/courses/' . $course['public_token'] . '/lessons/' . $lessonId . '/upload-url', [
            'file_size_bytes' => 1000, csrf_token() => csrf_hash(),
        ])->assertStatus(403);
        $this->withSession($sessionB)->get('/tutor/courses/' . $course['public_token'] . '/roster')->assertStatus(403);
        $this->withSession($sessionB)->post('/tutor/courses/' . $course['public_token'] . '/announcements', [
            'subject' => 'Hi', 'body' => 'Body', csrf_token() => csrf_hash(),
        ])->assertStatus(403);
        $this->withSession($sessionB)->post('/tutor/coupons', [
            'course_id' => $course['id'], 'code' => 'HACK10', 'discount_type' => 'percent', 'discount_value' => 10,
            'expires_at' => date('Y-m-d', strtotime('+10 days')), csrf_token() => csrf_hash(),
        ])->assertStatus(403);
    }

    public function testCourseReviewWorkflowAndMaterialEditReturnsToReview(): void
    {
        $tutor  = $this->createUser();
        $admin  = $this->createUser(['role' => 'admin', 'tutor_status' => 'none']);
        $course = $this->createCourse((int) $tutor['id'], ['status' => 'draft']);

        // Tutor submits for review
        $this->withSession($this->tutorSession($tutor))
            ->post('/tutor/courses/' . $course['public_token'] . '/submit-review', [csrf_token() => csrf_hash()])
            ->assertRedirectTo('/tutor');

        $this->assertSame('pending_review', (new CourseModel())->find($course['id'])['status']);

        // Admin rejects with reason
        $this->withSession($this->tutorSession($admin))
            ->post('/admin/courses/' . $course['id'] . '/reject', [
                'rejection_reason' => 'Add more detail',
                csrf_token()       => csrf_hash(),
            ])->assertRedirectTo('/admin/courses/review');

        $rejected = (new CourseModel())->find($course['id']);
        $this->assertSame('rejected', $rejected['status']);
        $this->assertSame('Add more detail', $rejected['rejection_reason']);

        // Tutor resubmits, admin approves -> published
        $this->withSession($this->tutorSession($tutor))
            ->post('/tutor/courses/' . $course['public_token'] . '/submit-review', [csrf_token() => csrf_hash()]);
        $this->withSession($this->tutorSession($admin))
            ->post('/admin/courses/' . $course['id'] . '/approve', [csrf_token() => csrf_hash()]);

        $this->assertSame('published', (new CourseModel())->find($course['id'])['status']);

        // Material edit on published course returns it to pending_review
        $this->withSession($this->tutorSession($tutor))
            ->post('/tutor/courses/' . $course['public_token'] . '/update', [
                'title'       => 'Updated Published Title',
                'description' => 'Description',
                'outcomes'    => 'Outcomes',
                'category'    => 'Coding',
                'track'       => 'web',
                'level'       => 'beginner',
                'price_naira' => 5000,
                csrf_token()  => csrf_hash(),
            ]);

        $this->assertSame('pending_review', (new CourseModel())->find($course['id'])['status']);
    }

    public function testLessonAddedToPublishedCourseFlaggedForReviewAndQuota(): void
    {
        $tutor  = $this->createUser();
        $course = $this->createCourse((int) $tutor['id'], ['status' => 'published']);

        $this->withSession($this->tutorSession($tutor))
            ->post('/tutor/courses/' . $course['public_token'] . '/lessons', [
                'title'        => 'Bonus Lesson',
                'is_published' => 1,
                csrf_token()   => csrf_hash(),
            ])->assertRedirect();

        $lesson = (new LessonModel())->where('course_id', $course['id'])->first();
        $this->assertNotNull($lesson);
        $this->assertSame(1, (int) $lesson['is_published']);
        $this->assertSame(1, (int) $lesson['needs_review']);

        // Quota enforcement
        $cfg = config('Marketplace');
        $prevMax = $cfg->bunnyMaxLessonsPerCourse;
        $cfg->bunnyMaxLessonsPerCourse = 1;
        $this->withSession($this->tutorSession($tutor))
            ->post('/tutor/courses/' . $course['public_token'] . '/lessons', [
                'title'      => 'Over Quota Lesson',
                csrf_token() => csrf_hash(),
            ]);
        $cfg->bunnyMaxLessonsPerCourse = $prevMax;
        $this->assertCount(1, (new LessonModel())->where('course_id', $course['id'])->findAll());
    }

    public function testUploadQuotaAndBunnyWebhookRefetch(): void
    {
        $tutor  = $this->createUser();
        $course = $this->createCourse((int) $tutor['id'], ['status' => 'draft']);
        $lid    = (new LessonModel())->insert([
            'public_token' => bin2hex(random_bytes(16)),
            'course_id'    => $course['id'],
            'title'        => 'Video Lesson',
            'order_index'  => 1,
        ]);

        // Over max size -> 422
        $res = $this->withSession($this->tutorSession($tutor))
            ->post('/tutor/courses/' . $course['public_token'] . '/lessons/' . $lid . '/upload-url', [
                'file_size_bytes' => 600 * 1024 * 1024, // 600 MB > 500 MB default
                csrf_token()      => csrf_hash(),
            ]);
        $this->assertSame(422, $res->response()->getStatusCode());

        // BunnyService createVideo + TUS params with mock transport
        $cfg = new Marketplace();
        $cfg->bunnyLibraryId = '999999';
        $cfg->bunnyApiKey    = 'test_bunny_key';

        $mockBunny = new BunnyService($cfg, static function (string $method, string $path, array $body) {
            if ($method === 'POST' && str_ends_with($path, '/videos')) {
                return ['ok' => true, 'data' => ['guid' => 'vid-guid-123']];
            }
            if ($method === 'GET' && str_ends_with($path, '/videos/vid-guid-123')) {
                return ['ok' => true, 'data' => ['guid' => 'vid-guid-123', 'status' => 3, 'length' => 185.4]];
            }
            return ['ok' => false, 'error' => 'unexpected'];
        });

        $created = $mockBunny->createVideo('Video Lesson');
        $this->assertTrue($created['ok']);
        $this->assertSame('vid-guid-123', $created['video_id']);
        (new LessonModel())->update($lid, ['bunny_video_id' => 'vid-guid-123', 'bunny_status' => 'processing']);

        $tus = $mockBunny->tusUploadParams('vid-guid-123');
        $this->assertSame('https://video.bunnycdn.com/tusupload', $tus['endpoint']);
        $this->assertNotEmpty($tus['signature']);

        // Bunny webhook rejects invalid secret
        $payload = json_encode(['VideoGuid' => 'vid-guid-123', 'Status' => 5]); // payload lies (says 5=failed)
        $this->withHeaders(['X-Bunny-Secret' => 'wrong'])
            ->withBody($payload)
            ->post('/webhooks/bunny')
            ->assertStatus(401);

        // Valid secret -> controller re-fetches from Bunny API (status=3, length=185.4 -> encoded, 185s)
        $appCfg = config('Marketplace');
        $prevSecret = $appCfg->bunnyWebhookSecret;
        $appCfg->bunnyWebhookSecret = 'bunny_sec_123';
        $ctrl = new \App\Controllers\WebhookController();
        $req  = service('request');
        $req->setHeader('X-Bunny-Secret', 'bunny_sec_123');
        $req->setBody($payload);
        $ctrl->initController($req, service('response'), service('logger'));
        $resp = $ctrl->bunny($mockBunny);
        $appCfg->bunnyWebhookSecret = $prevSecret;
        $this->assertSame(200, $resp->getStatusCode());

        $updatedLesson = (new LessonModel())->find($lid);
        $this->assertSame('encoded', $updatedLesson['bunny_status']);
        $this->assertSame(185, (int) $updatedLesson['duration_secs']);
        $this->assertNotNull((new WebhookEventModel())->where(['provider' => 'bunny', 'reference' => 'vid-guid-123'])->first());
    }

    public function testAnnouncementPrivacyAndDailyRateLimit(): void
    {
        $tutor   = $this->createUser();
        $learner = $this->createUser([
            'full_name'    => 'Ada Lovelace',
            'email'        => 'secret-student@example.com',
            'role'         => 'learner',
            'tutor_status' => 'none',
        ]);
        $course  = $this->createCourse((int) $tutor['id'], ['status' => 'published']);
        (new EnrollmentModel())->insert([
            'user_id' => $learner['id'], 'course_id' => $course['id'], 'source' => 'self', 'status' => 'active',
        ]);

        // Roster shows First L. only, never learner email
        $rosterRes = $this->withSession($this->tutorSession($tutor))
            ->get('/tutor/courses/' . $course['public_token'] . '/roster');
        $rosterBody = (string) $rosterRes->response()->getBody();
        $this->assertStringContainsString('Ada L.', $rosterBody);
        $this->assertStringNotContainsString('secret-student@example.com', $rosterBody);

        // Post 3 announcements -> all succeed and queue emails
        for ($i = 1; $i <= 3; $i++) {
            $this->withSession($this->tutorSession($tutor))
                ->post('/tutor/courses/' . $course['public_token'] . '/announcements', [
                    'subject'    => 'Notice ' . $i,
                    'body'       => 'Message ' . $i,
                    csrf_token() => csrf_hash(),
                ])->assertRedirect();
        }
        $this->assertCount(3, (new AnnouncementModel())->where('course_id', $course['id'])->findAll());
        $this->assertCount(3, (new EmailQueueModel())->where('recipient_email', 'secret-student@example.com')->findAll());

        // 4th announcement on same day -> 429
        $res4 = $this->withSession($this->tutorSession($tutor))
            ->post('/tutor/courses/' . $course['public_token'] . '/announcements', [
                'subject'    => 'Notice 4',
                'body'       => 'Message 4',
                csrf_token() => csrf_hash(),
            ]);
        $this->assertSame(429, $res4->response()->getStatusCode());
    }

    public function testTutorSuspensionBlocksEnrolledLearnerAndReinstatementRestores(): void
    {
        $tutor   = $this->createUser(['tutor_status' => 'approved']);
        $admin   = $this->createUser(['role' => 'admin', 'tutor_status' => 'none']);
        $learner = $this->createUser(['role' => 'learner', 'tutor_status' => 'none']);
        $course  = $this->createCourse((int) $tutor['id'], ['status' => 'published']);
        $lid     = (new LessonModel())->insert([
            'public_token' => bin2hex(random_bytes(16)),
            'course_id'    => $course['id'],
            'title'        => 'L1',
            'is_published' => 1,
            'order_index'  => 1,
        ]);
        $lesson = (new LessonModel())->find($lid);
        (new EnrollmentModel())->insert([
            'user_id' => $learner['id'], 'course_id' => $course['id'], 'source' => 'self', 'status' => 'active',
        ]);

        // Before suspension -> allowed
        $access = new AccessService();
        $this->assertTrue($access->canWatch($learner, $course, $lesson)['allowed']);

        // Admin suspends tutor
        $this->withSession($this->tutorSession($admin))
            ->post('/admin/tutors/' . $tutor['id'] . '/suspend', [
                'notes' => 'Policy violation', csrf_token() => csrf_hash(),
            ])->assertRedirectTo('/admin/tutors');

        // Enrolled learner is now blocked
        $this->assertFalse($access->canWatch($learner, $course, $lesson)['allowed']);

        // Admin reinstates tutor -> learner access restored
        $this->withSession($this->tutorSession($admin))
            ->post('/admin/tutors/' . $tutor['id'] . '/reinstate', [csrf_token() => csrf_hash()])
            ->assertRedirectTo('/admin/tutors');

        $this->assertTrue($access->canWatch($learner, $course, $lesson)['allowed']);
    }

    public function testAdminPayoutMarkPaidAndCsvExport(): void
    {
        $tutor  = $this->createUser();
        $buyer  = $this->createUser(['role' => 'learner', 'tutor_status' => 'none']);
        $admin  = $this->createUser(['role' => 'admin', 'tutor_status' => 'none']);
        $course = $this->createCourse((int) $tutor['id'], ['status' => 'published']);

        $payId = (new PaymentModel())->insert([
            'user_id'          => $buyer['id'],
            'course_id'        => $course['id'],
            'reference'        => 'PAYOUT_TEST_1',
            'base_amount_kobo' => 500000,
            'amount_paid_kobo' => 500000,
            'status'           => 'paid',
            'paid_at'          => date('Y-m-d H:i:s', strtotime('-10 days')),
        ]);

        $earnId = (new TutorEarningModel())->insert([
            'tutor_id'        => $tutor['id'],
            'course_id'       => $course['id'],
            'payment_id'      => $payId,
            'gross_kobo'      => 500000,
            'commission_bps'  => 2000,
            'commission_kobo' => 100000,
            'net_kobo'        => 400000,
            'status'          => 'payable',
            'available_at'    => date('Y-m-d H:i:s', strtotime('-1 day')),
        ]);

        $this->withSession($this->tutorSession($admin))
            ->post('/admin/payouts/mark-paid', [
                'earning_ids'      => [$earnId],
                'payout_reference' => 'BANK_TRF_999',
                'payout_notes'     => 'March payout',
                csrf_token()       => csrf_hash(),
            ])->assertRedirectTo('/admin/payouts');

        $updated = (new TutorEarningModel())->find($earnId);
        $this->assertSame('paid', $updated['status']);
        $this->assertSame('BANK_TRF_999', $updated['payout_reference']);
        $this->assertSame((int) $admin['id'], (int) $updated['paid_by']);

        $csvRes = $this->withSession($this->tutorSession($admin))->get('/admin/payouts/export');
        $this->assertSame(200, $csvRes->response()->getStatusCode());
        $this->assertStringContainsString('BANK_TRF_999', (string) $csvRes->response()->getBody());
    }
}
