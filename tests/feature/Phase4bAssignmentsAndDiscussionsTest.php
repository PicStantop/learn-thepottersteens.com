<?php

namespace Tests\Feature;

use App\Controllers\DiscussionController;
use App\Models\AssignmentModel;
use App\Models\AssignmentSubmissionModel;
use App\Models\CourseModel;
use App\Models\DiscussionModel;
use App\Models\EnrollmentModel;
use App\Models\ReportModel;
use App\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;

class Phase4bAssignmentsAndDiscussionsTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $namespace   = 'App';
    protected $refresh     = true;

    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        Services::throttler()->remove('throttle_discussion_' . md5('127.0.0.1'));
        Services::throttler()->remove('throttle_discussion_' . md5('0.0.0.0'));
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $f) {
            if (is_file($f)) {
                @unlink($f);
            }
        }
        $_FILES = [];
        Services::injectMock('superglobals', new \CodeIgniter\Superglobals($_SERVER, $_GET, $_POST, $_COOKIE, $_FILES));
        parent::tearDown();
    }

    private function createUser(array $overrides = []): array
    {
        $users = new UserModel();
        $email = $overrides['email'] ?? ('u_' . bin2hex(random_bytes(4)) . '@example.com');
        $id    = $users->insert(array_merge([
            'full_name'         => 'Jane Doe',
            'email'             => $email,
            'email_verified_at' => date('Y-m-d H:i:s'),
            'password_hash'     => password_hash('Password123!', PASSWORD_DEFAULT),
            'dob'               => '1998-05-01',
            'guardian_consent'  => 1,
            'role'              => 'learner',
            'tutor_status'      => 'none',
            'is_active'         => 1,
        ], $overrides));

        return $users->find($id);
    }

    private function createCourseAndAssignment(int $tutorId): array
    {
        $courses = new CourseModel();
        $cid     = $courses->insert([
            'public_token'  => bin2hex(random_bytes(16)),
            'tutor_id'      => $tutorId,
            'delivery_type' => 'self_paced',
            'title'         => 'Design 101',
            'price_kobo'    => 0,
            'status'        => 'published',
        ]);

        $assignments = new AssignmentModel();
        $aid         = $assignments->insert([
            'course_id' => $cid,
            'title'     => 'Logo Task',
            'max_score' => 100,
            'is_active' => 1,
        ]);

        return ['course' => $courses->find($cid), 'assignment' => $assignments->find($aid)];
    }

    private function makeTempFile(string $content, string $clientName): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'ci4test_');
        file_put_contents($tmp, $content);
        $this->tempFiles[] = $tmp;
        $_FILES['file']    = [
            'name'     => $clientName,
            'type'     => 'application/octet-stream',
            'tmp_name' => $tmp,
            'error'    => UPLOAD_ERR_OK,
            'size'     => strlen($content),
        ];
        Services::injectMock('superglobals', new \CodeIgniter\Superglobals($_SERVER, $_GET, $_POST, $_COOKIE, $_FILES));
        $this->request = null;
        return $tmp;
    }

    public function testFileUploadValidationAndResubmissionReplacesOldFile(): void
    {
        $tutor   = $this->createUser(['tutor_status' => 'approved']);
        $student = $this->createUser();
        $ca      = $this->createCourseAndAssignment((int) $tutor['id']);
        $aid     = (int) $ca['assignment']['id'];

        (new EnrollmentModel())->insert([
            'user_id' => $student['id'], 'course_id' => $ca['course']['id'], 'source' => 'self', 'status' => 'active',
        ]);

        $sess = [
            'user_id' => $student['id'], 'user_role' => 'learner', 'tutor_status' => 'none', 'email_verified' => true,
        ];

        // 1. Disallowed extension (.exe)
        $this->makeTempFile('MZtest', 'malware.exe');
        $r1 = $this->withSession($sess)->post("/assignments/{$aid}/submit", [csrf_token() => csrf_hash()]);
        $r1->assertStatus(422);
        $this->assertStringContainsString('extension', (string) $r1->getJSON());

        // 2. Double extension (shell.php.jpg)
        $this->makeTempFile("\xFF\xD8\xFF\xE0", 'shell.php.jpg');
        $this->withSession($sess)->post("/assignments/{$aid}/submit", [csrf_token() => csrf_hash()])->assertStatus(422);

        // 3. MIME mismatch (plain text disguised as .pdf)
        $this->makeTempFile('hello plain text', 'fake.pdf');
        $this->withSession($sess)->post("/assignments/{$aid}/submit", [csrf_token() => csrf_hash()])->assertStatus(422);

        // 4. Oversized (> 10 MB)
        $tmpBig = tempnam(sys_get_temp_dir(), 'big_');
        $fp     = fopen($tmpBig, 'wb');
        fwrite($fp, "%PDF-1.4\n" . str_repeat('A', 10485761));
        fclose($fp);
        $this->tempFiles[] = $tmpBig;
        $_FILES['file']    = [
            'name'     => 'big.pdf',
            'type'     => 'application/pdf',
            'tmp_name' => $tmpBig,
            'error'    => UPLOAD_ERR_OK,
            'size'     => filesize($tmpBig),
        ];
        Services::injectMock('superglobals', new \CodeIgniter\Superglobals($_SERVER, $_GET, $_POST, $_COOKIE, $_FILES));
        $this->request = null;
        $this->withSession($sess)->post("/assignments/{$aid}/submit", [csrf_token() => csrf_hash()])->assertStatus(422);

        // 5. Valid PDF upload
        $this->makeTempFile("%PDF-1.4\n1 0 obj\n<<>>\nendobj\n", 'first.pdf');
        $this->withSession($sess)->post("/assignments/{$aid}/submit", [
            'content'    => 'First attempt',
            csrf_token() => csrf_hash(),
        ])->assertRedirect();

        $subs = new AssignmentSubmissionModel();
        $sub1 = $subs->where(['assignment_id' => $aid, 'user_id' => $student['id']])->first();
        $this->assertNotNull($sub1);
        $this->assertNotEmpty($sub1['file_path']);
        $oldAbs = WRITEPATH . $sub1['file_path'];
        $this->assertTrue(is_file($oldAbs), 'Expected file at: ' . $oldAbs);
        $this->tempFiles[] = $oldAbs;

        // 6. Resubmit with valid PNG -> old file deleted, status reset to submitted
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $this->makeTempFile($pngBytes, 'second.png');
        $this->withSession($sess)->post("/assignments/{$aid}/submit", [
            'content'    => 'Second attempt',
            csrf_token() => csrf_hash(),
        ])->assertRedirect();

        $sub2 = $subs->find($sub1['id']);
        $this->assertFalse(is_file($oldAbs));
        $this->assertTrue(is_file(WRITEPATH . $sub2['file_path']));
        $this->tempFiles[] = WRITEPATH . $sub2['file_path'];
        $this->assertSame('submitted', $sub2['status']);
    }

    public function testDownloadAuthorizationAndGradingPermissions(): void
    {
        $ownerTutor   = $this->createUser(['tutor_status' => 'approved']);
        $otherTutor   = $this->createUser(['tutor_status' => 'approved']);
        $student      = $this->createUser();
        $otherStudent = $this->createUser();
        $admin        = $this->createUser(['role' => 'admin']);

        $ca = $this->createCourseAndAssignment((int) $ownerTutor['id']);
        $aid = (int) $ca['assignment']['id'];

        $relDir = "uploads/assignments/{$aid}/{$student['id']}";
        if (! is_dir(WRITEPATH . $relDir)) {
            mkdir(WRITEPATH . $relDir, 0755, true);
        }
        $absFile = WRITEPATH . $relDir . '/test.txt';
        file_put_contents($absFile, 'submission text');
        $this->tempFiles[] = $absFile;

        $subId = (new AssignmentSubmissionModel())->insert([
            'assignment_id'      => $aid,
            'user_id'            => $student['id'],
            'file_path'          => $relDir . '/test.txt',
            'file_original_name' => 'notes.txt',
            'status'             => 'submitted',
        ]);

        // Download authorization: submitter, owner tutor, admin -> 200 with headers; others -> 403
        foreach ([
            ['user_id' => $student['id'], 'user_role' => 'learner', 'tutor_status' => 'none', 'email_verified' => true],
            ['user_id' => $ownerTutor['id'], 'user_role' => 'learner', 'tutor_status' => 'approved', 'email_verified' => true],
            ['user_id' => $admin['id'], 'user_role' => 'admin', 'tutor_status' => 'none', 'email_verified' => true],
        ] as $sess) {
            $res = $this->withSession($sess)->get("/submissions/{$subId}/download");
            $res->assertStatus(200);
            $res->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringContainsString('attachment;', $res->response()->getHeaderLine('Content-Disposition'));
        }

        foreach ([
            ['user_id' => $otherStudent['id'], 'user_role' => 'learner', 'tutor_status' => 'none', 'email_verified' => true],
            ['user_id' => $otherTutor['id'], 'user_role' => 'learner', 'tutor_status' => 'approved', 'email_verified' => true],
        ] as $sess) {
            $this->withSession($sess)->get("/submissions/{$subId}/download")->assertStatus(403);
        }

        // Grading permissions: other tutor 403, learner 403, owner tutor out-of-range 422, valid 200
        $this->withSession([
            'user_id' => $otherTutor['id'], 'user_role' => 'learner', 'tutor_status' => 'approved', 'email_verified' => true,
        ])->post("/tutor/submissions/{$subId}/grade", ['score' => 80, csrf_token() => csrf_hash()])->assertStatus(403);

        $this->withSession([
            'user_id' => $student['id'], 'user_role' => 'learner', 'tutor_status' => 'none', 'email_verified' => true,
        ])->post("/tutor/submissions/{$subId}/grade", ['score' => 80, csrf_token() => csrf_hash()])->assertStatus(403);

        $this->withSession([
            'user_id' => $ownerTutor['id'], 'user_role' => 'learner', 'tutor_status' => 'approved', 'email_verified' => true,
        ])->post("/tutor/submissions/{$subId}/grade", ['score' => 150, csrf_token() => csrf_hash()])->assertStatus(422);

        $this->withSession([
            'user_id' => $ownerTutor['id'], 'user_role' => 'learner', 'tutor_status' => 'approved', 'email_verified' => true,
        ])->post("/tutor/submissions/{$subId}/grade", [
            'score' => 92, 'feedback' => 'Great work!', csrf_token() => csrf_hash(),
        ])->assertStatus(200);

        $graded = (new AssignmentSubmissionModel())->find($subId);
        $this->assertSame('graded', $graded['status']);
        $this->assertSame(92, (int) $graded['score']);
    }

    public function testDiscussionGatingEscapingRateLimitAndModeration(): void
    {
        $owner      = $this->createUser(['tutor_status' => 'approved', 'full_name' => 'Victor Olatunji']);
        $otherTutor = $this->createUser(['tutor_status' => 'approved']);
        $admin      = $this->createUser(['role' => 'admin']);
        $unverified = $this->createUser(['email_verified_at' => null]);
        $noConsent  = $this->createUser([
            'dob'                     => date('Y-m-d', strtotime('-15 years')),
            'guardian_consent'        => 0,
            'guardian_consent_source' => 'self_signup',
        ]);
        $notEnrol   = $this->createUser();
        $enrolled   = $this->createUser(['full_name' => 'Oreoluwa Oluitan']);

        $ca    = $this->createCourseAndAssignment((int) $owner['id']);
        $token = $ca['course']['public_token'];

        (new EnrollmentModel())->insert([
            'user_id' => $enrolled['id'], 'course_id' => $ca['course']['id'], 'source' => 'self', 'status' => 'active',
        ]);
        (new EnrollmentModel())->insert([
            'user_id' => $noConsent['id'], 'course_id' => $ca['course']['id'], 'source' => 'self', 'status' => 'active',
        ]);

        // Display name helper: First L.
        $this->assertSame('Oreoluwa O.', DiscussionController::formatDisplayName('Oreoluwa Oluitan', 'learner'));

        // Gating: unverified, no consent, not enrolled -> 403
        foreach ([$unverified, $noConsent, $notEnrol] as $u) {
            $this->withSession([
                'user_id'        => $u['id'],
                'user_role'      => 'learner',
                'tutor_status'   => 'none',
                'email_verified' => $u['email_verified_at'] !== null,
            ])->post("/courses/{$token}/discussions", [
                'content'    => 'Blocked post',
                csrf_token() => csrf_hash(),
            ])->assertStatus(403);
        }

        // Enrolled verified learner posts XSS payload -> stored and escaped on render
        $enrSess = [
            'user_id' => $enrolled['id'], 'user_role' => 'learner', 'tutor_status' => 'none', 'email_verified' => true,
        ];
        $this->withSession($enrSess)->post("/courses/{$token}/discussions", [
            'content'    => '<script>alert("xss")</script>',
            csrf_token() => csrf_hash(),
        ])->assertRedirect();

        $viewRes = $this->withSession($enrSess)->get("/courses/{$token}/discussions");
        $viewRes->assertStatus(200);
        $body = (string) $viewRes->getBody();
        $this->assertStringNotContainsString('<script>alert("xss")</script>', $body);
        $this->assertStringContainsString('&lt;script&gt;alert("xss")&lt;/script&gt;', $body);
        $this->assertStringContainsString('Oreoluwa O.', $body);

        $post = (new DiscussionModel())->where('course_id', $ca['course']['id'])->first();

        // Report -> Admin hide -> hidden from learner -> Admin unhide & resolve
        $this->withSession($enrSess)->post('/reports', [
            'target_type' => 'discussion',
            'target_id'   => $post['id'],
            'reason'      => 'spam',
            csrf_token()  => csrf_hash(),
        ])->assertRedirect();

        $report = (new ReportModel())->where('target_id', $post['id'])->first();
        $this->assertNotNull($report);

        $adminSess = [
            'user_id' => $admin['id'], 'user_role' => 'admin', 'tutor_status' => 'none', 'email_verified' => true,
        ];
        $this->withSession($adminSess)->post('/admin/reports/' . $report['id'] . '/hide', [
            csrf_token() => csrf_hash(),
        ])->assertRedirect();

        $hiddenBody = (string) $this->withSession($enrSess)->get("/courses/{$token}/discussions")->getBody();
        $this->assertStringNotContainsString('&lt;script&gt;alert("xss")&lt;/script&gt;', $hiddenBody);

        $this->withSession($adminSess)->post('/admin/reports/' . $report['id'] . '/unhide', [
            csrf_token() => csrf_hash(),
        ])->assertRedirect();
        $this->withSession($adminSess)->post('/admin/reports/' . $report['id'] . '/resolve', [
            'status' => 'resolved', csrf_token() => csrf_hash(),
        ])->assertRedirect();

        $this->assertSame('resolved', (new ReportModel())->find($report['id'])['status']);

        // Other tutor cannot pin/hide; owner tutor can
        $this->withSession([
            'user_id' => $otherTutor['id'], 'user_role' => 'learner', 'tutor_status' => 'approved', 'email_verified' => true,
        ])->post('/discussions/' . $post['id'] . '/hide', [csrf_token() => csrf_hash()])->assertStatus(403);

        $this->withSession([
            'user_id' => $owner['id'], 'user_role' => 'learner', 'tutor_status' => 'approved', 'email_verified' => true,
        ])->post('/discussions/' . $post['id'] . '/pin', [csrf_token() => csrf_hash()])->assertStatus(200);

        // Rate limit: reset bucket for this user, then 5 posts succeed and 6th returns 429
        Services::throttler()->remove('throttle_discussion_' . md5('user:' . $enrolled['id']));
        for ($i = 0; $i < 5; $i++) {
            $this->withSession($enrSess)->post("/courses/{$token}/discussions", [
                'content'    => 'Post #' . $i,
                csrf_token() => csrf_hash(),
            ])->assertRedirect();
        }
        $this->withSession($enrSess)->post("/courses/{$token}/discussions", [
            'content'    => 'Rate limited post',
            csrf_token() => csrf_hash(),
        ])->assertStatus(429);
    }
}
