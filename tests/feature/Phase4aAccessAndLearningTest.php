<?php

namespace Tests\Feature;

use App\Libraries\AccessService;
use App\Models\CourseModel;
use App\Models\EnrollmentModel;
use App\Models\LessonModel;
use App\Models\LessonProgressModel;
use App\Models\UserModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Security\Exceptions\SecurityException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

class Phase4aAccessAndLearningTest extends CIUnitTestCase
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
        $email = $overrides['email'] ?? ('user_' . bin2hex(random_bytes(4)) . '@example.com');
        $id    = $users->insert(array_merge([
            'full_name'         => 'Test User',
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

    private function createCourseWithLessons(int $tutorId, int $priceKobo = 0, string $status = 'published'): array
    {
        $courses = new CourseModel();
        $cid     = $courses->insert([
            'public_token'      => bin2hex(random_bytes(16)),
            'tutor_id'          => $tutorId,
            'delivery_type'     => 'self_paced',
            'category'          => 'Coding',
            'level'             => 'beginner',
            'title'             => 'Test Course ' . $priceKobo,
            'price_kobo'        => $priceKobo,
            'is_platform_owned' => 0,
            'status'            => $status,
        ]);

        $lessons   = new LessonModel();
        $previewId = $lessons->insert([
            'public_token'   => bin2hex(random_bytes(16)),
            'course_id'      => $cid,
            'title'          => 'Preview Lesson',
            'bunny_video_id' => 'vid-prev',
            'bunny_status'   => 'encoded',
            'order_index'    => 1,
            'is_preview'     => 1,
            'is_published'   => 1,
        ]);
        $paidId = $lessons->insert([
            'public_token'   => bin2hex(random_bytes(16)),
            'course_id'      => $cid,
            'title'          => 'Paid Lesson',
            'bunny_video_id' => 'vid-paid',
            'bunny_status'   => 'encoded',
            'order_index'    => 2,
            'is_preview'     => 0,
            'is_published'   => 1,
        ]);

        return [
            'course'  => $courses->find($cid),
            'preview' => $lessons->find($previewId),
            'paid'    => $lessons->find($paidId),
        ];
    }

    public function testAccessMatrix(): void
    {
        $owner      = $this->createUser(['tutor_status' => 'approved']);
        $otherTutor = $this->createUser(['tutor_status' => 'approved']);
        $admin      = $this->createUser(['role' => 'admin']);
        $unverified = $this->createUser(['email_verified_at' => null]);
        $notEnrol   = $this->createUser();
        $enrolled   = $this->createUser();
        $revoked    = $this->createUser();

        $data    = $this->createCourseWithLessons((int) $owner['id'], 500000, 'published');
        $course  = $data['course'];
        $preview = $data['preview'];
        $paid    = $data['paid'];

        $enrollments = new EnrollmentModel();
        $enrollments->insert(['user_id' => $enrolled['id'], 'course_id' => $course['id'], 'source' => 'techverse', 'status' => 'active']);
        $enrollments->insert(['user_id' => $revoked['id'], 'course_id' => $course['id'], 'source' => 'techverse', 'status' => 'revoked']);

        $access = new AccessService();

        // Logged out
        $this->assertFalse($access->canWatch(null, $course, $preview)['allowed']);
        $this->assertFalse($access->canWatch(null, $course, $paid)['allowed']);

        // Unverified: can watch preview (logged in), denied non-preview
        $this->assertTrue($access->canWatch($unverified, $course, $preview)['allowed']);
        $this->assertFalse($access->canWatch($unverified, $course, $paid)['allowed']);

        // Not enrolled: preview allowed (no progress), non-preview denied
        $resPrev = $access->canWatch($notEnrol, $course, $preview);
        $this->assertTrue($resPrev['allowed']);
        $this->assertFalse($resPrev['can_record_progress']);
        $this->assertFalse($access->canWatch($notEnrol, $course, $paid)['allowed']);

        // Enrolled: both allowed, progress enabled
        $resEnr = $access->canWatch($enrolled, $course, $paid);
        $this->assertTrue($resEnr['allowed']);
        $this->assertTrue($resEnr['can_record_progress']);

        // Revoked: denied
        $this->assertFalse($access->canWatch($revoked, $course, $paid)['allowed']);
        $this->assertFalse($access->canWatch($revoked, $course, $preview)['allowed']);

        // Owner tutor: allowed
        $this->assertTrue($access->canWatch($owner, $course, $paid)['allowed']);

        // Other tutor (not enrolled): denied non-preview
        $this->assertFalse($access->canWatch($otherTutor, $course, $paid)['allowed']);

        // Admin: allowed
        $this->assertTrue($access->canWatch($admin, $course, $paid)['allowed']);
    }

    public function testUnpublishedCourseReturns404ExceptOwnerAndAdmin(): void
    {
        $owner = $this->createUser(['tutor_status' => 'approved']);
        $other = $this->createUser();
        $admin = $this->createUser(['role' => 'admin']);
        $data  = $this->createCourseWithLessons((int) $owner['id'], 0, 'draft');
        $token = $data['course']['public_token'];

        // Guest / regular learner -> 404
        try {
            $this->withSession([
                'user_id'        => $other['id'],
                'user_name'      => $other['full_name'],
                'user_role'      => 'learner',
                'tutor_status'   => 'none',
                'email_verified' => true,
            ])->get('/courses/' . $token);
            $this->fail('Expected PageNotFoundException for draft course');
        } catch (PageNotFoundException $e) {
            $this->assertTrue(true);
        }

        // Owner -> 200
        $this->withSession([
            'user_id'        => $owner['id'],
            'user_name'      => $owner['full_name'],
            'user_role'      => 'learner',
            'tutor_status'   => 'approved',
            'email_verified' => true,
        ])->get('/courses/' . $token)->assertStatus(200);

        // Admin -> 200
        $this->withSession([
            'user_id'        => $admin['id'],
            'user_name'      => $admin['full_name'],
            'user_role'      => 'admin',
            'tutor_status'   => 'none',
            'email_verified' => true,
        ])->get('/courses/' . $token)->assertStatus(200);
    }

    public function testFreeEnrolRefusesPaidCoursesAndUnverifiedAndIsIdempotent(): void
    {
        $owner      = $this->createUser(['tutor_status' => 'approved']);
        $learner    = $this->createUser();
        $unverified = $this->createUser(['email_verified_at' => null]);

        $paidCourse = $this->createCourseWithLessons((int) $owner['id'], 250000, 'published')['course'];
        $freeCourse = $this->createCourseWithLessons((int) $owner['id'], 0, 'published')['course'];

        $enrollments = new EnrollmentModel();

        // Paid course refused
        $this->withSession([
            'user_id'        => $learner['id'],
            'user_role'      => 'learner',
            'tutor_status'   => 'none',
            'email_verified' => true,
        ])->post('/courses/' . $paidCourse['public_token'] . '/enrol', [
            csrf_token() => csrf_hash(),
        ])->assertRedirect();

        $this->assertNull($enrollments->where(['user_id' => $learner['id'], 'course_id' => $paidCourse['id']])->first());

        // Unverified learner refused on free course
        $this->withSession([
            'user_id'        => $unverified['id'],
            'user_role'      => 'learner',
            'tutor_status'   => 'none',
            'email_verified' => false,
        ])->post('/courses/' . $freeCourse['public_token'] . '/enrol', [
            csrf_token() => csrf_hash(),
        ])->assertRedirect();

        $this->assertNull($enrollments->where(['user_id' => $unverified['id'], 'course_id' => $freeCourse['id']])->first());

        // Verified learner succeeds + idempotent on repeat
        for ($i = 0; $i < 2; $i++) {
            $this->withSession([
                'user_id'        => $learner['id'],
                'user_role'      => 'learner',
                'tutor_status'   => 'none',
                'email_verified' => true,
            ])->post('/courses/' . $freeCourse['public_token'] . '/enrol', [
                csrf_token() => csrf_hash(),
            ])->assertRedirect();
        }

        $rows = $enrollments->where(['user_id' => $learner['id'], 'course_id' => $freeCourse['id']])->findAll();
        $this->assertCount(1, $rows);
        $this->assertSame('self', $rows[0]['source']);
    }

    public function testProgressMonotonicityAndEnrollmentGate(): void
    {
        $owner    = $this->createUser(['tutor_status' => 'approved']);
        $enrolled = $this->createUser();
        $guest    = $this->createUser();
        $data     = $this->createCourseWithLessons((int) $owner['id'], 0, 'published');
        $course   = $data['course'];
        $lesson   = $data['paid'];
        $preview  = $data['preview'];

        (new EnrollmentModel())->insert([
            'user_id'   => $enrolled['id'],
            'course_id' => $course['id'],
            'source'    => 'self',
            'status'    => 'active',
        ]);

        // Non-enrolled user cannot record progress even on preview
        $this->withSession([
            'user_id'        => $guest['id'],
            'user_role'      => 'learner',
            'tutor_status'   => 'none',
            'email_verified' => true,
        ])->post('/lessons/' . $preview['public_token'] . '/progress', [
            'watchedPct' => 50,
            csrf_token() => csrf_hash(),
        ])->assertStatus(403);

        // Enrolled user: 60% -> not completed
        $this->withSession([
            'user_id'        => $enrolled['id'],
            'user_role'      => 'learner',
            'tutor_status'   => 'none',
            'email_verified' => true,
        ])->post('/lessons/' . $lesson['public_token'] . '/progress', [
            'watchedPct' => 60,
            csrf_token() => csrf_hash(),
        ])->assertStatus(200);

        $prog = (new LessonProgressModel())->where(['user_id' => $enrolled['id'], 'lesson_id' => $lesson['id']])->first();
        $this->assertSame(60, (int) $prog['watched_pct']);
        $this->assertSame(0, (int) $prog['completed']);

        // Lower value (20%) must NOT decrease watched_pct
        $this->withSession([
            'user_id'        => $enrolled['id'],
            'user_role'      => 'learner',
            'tutor_status'   => 'none',
            'email_verified' => true,
        ])->post('/lessons/' . $lesson['public_token'] . '/progress', [
            'watchedPct' => 20,
            csrf_token() => csrf_hash(),
        ])->assertStatus(200);

        $prog = (new LessonProgressModel())->where(['user_id' => $enrolled['id'], 'lesson_id' => $lesson['id']])->first();
        $this->assertSame(60, (int) $prog['watched_pct']);

        // >= 85% marks completed
        $this->withSession([
            'user_id'        => $enrolled['id'],
            'user_role'      => 'learner',
            'tutor_status'   => 'none',
            'email_verified' => true,
        ])->post('/lessons/' . $lesson['public_token'] . '/progress', [
            'watchedPct' => 85,
            csrf_token() => csrf_hash(),
        ])->assertStatus(200);

        $prog = (new LessonProgressModel())->where(['user_id' => $enrolled['id'], 'lesson_id' => $lesson['id']])->first();
        $this->assertSame(85, (int) $prog['watched_pct']);
        $this->assertSame(1, (int) $prog['completed']);
    }

    public function testThreeConsecutiveProgressPostsWithSameCsrfAndPlausibility(): void
    {
        $owner    = $this->createUser(['tutor_status' => 'approved']);
        $enrolled = $this->createUser();
        $data     = $this->createCourseWithLessons((int) $owner['id'], 0, 'published');
        $course   = $data['course'];
        $lesson   = $data['paid'];

        (new LessonModel())->update((int) $lesson['id'], ['duration_secs' => 600]);
        (new EnrollmentModel())->insert([
            'user_id'   => $enrolled['id'],
            'course_id' => $course['id'],
            'source'    => 'self',
            'status'    => 'active',
        ]);

        $csrfName  = csrf_token();
        $csrfValue = csrf_hash();
        $sess      = [
            'user_id'        => $enrolled['id'],
            'user_role'      => 'learner',
            'tutor_status'   => 'none',
            'email_verified' => true,
        ];

        // 3 consecutive POSTs with the exact same CSRF token must all succeed
        foreach ([5, 10, 15] as $pct) {
            $this->withSession($sess)->post('/lessons/' . $lesson['public_token'] . '/progress', [
                'watchedPct' => $pct,
                $csrfName    => $csrfValue,
            ])->assertStatus(200);
        }

        // Implausible jump from 15% to 95% in 0s on a 600s video must be rejected
        $this->withSession($sess)->post('/lessons/' . $lesson['public_token'] . '/progress', [
            'watchedPct' => 95,
            $csrfName    => $csrfValue,
        ])->assertStatus(422);
    }

    public function testUnpublishedCourseKeepsEnrolleeAccessUnlessTutorSuspended(): void
    {
        $owner    = $this->createUser(['tutor_status' => 'approved']);
        $enrolled = $this->createUser();
        $data     = $this->createCourseWithLessons((int) $owner['id'], 0, 'unpublished');
        $course   = $data['course'];
        $lesson   = $data['paid'];

        (new EnrollmentModel())->insert([
            'user_id'   => $enrolled['id'],
            'course_id' => $course['id'],
            'source'    => 'self',
            'status'    => 'active',
        ]);

        $access = new AccessService();
        $this->assertTrue($access->canWatch($enrolled, $course, $lesson)['allowed']);

        // Suspend tutor -> access denied for enrollee
        (new UserModel())->update((int) $owner['id'], ['tutor_status' => 'suspended']);
        $this->assertFalse($access->canWatch($enrolled, $course, $lesson)['allowed']);
    }

    public function testCsrfRequiredOnPhase4aPosts(): void
    {
        $owner  = $this->createUser(['tutor_status' => 'approved']);
        $data   = $this->createCourseWithLessons((int) $owner['id'], 0, 'published');

        $this->expectException(SecurityException::class);
        $this->withSession([
            'user_id'        => $owner['id'],
            'user_role'      => 'learner',
            'tutor_status'   => 'approved',
            'email_verified' => true,
        ])->post('/courses/' . $data['course']['public_token'] . '/enrol', []);
    }
}
