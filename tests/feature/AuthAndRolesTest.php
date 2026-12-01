<?php

namespace Tests\Feature;

use App\Models\UserModel;
use CodeIgniter\Security\Exceptions\SecurityException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;

class AuthAndRolesTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $namespace   = 'App';
    protected $refresh     = true;

    protected function setUp(): void
    {
        parent::setUp();
        Services::throttler()->remove('throttle_login_' . md5('127.0.0.1|' . 'nobody@example.com'));
        Services::throttler()->remove('throttle_login_' . md5('0.0.0.0|' . 'nobody@example.com'));
        Services::throttler()->remove('throttle_login_' . md5('127.0.0.1'));
        Services::throttler()->remove('throttle_login_' . md5('0.0.0.0'));
    }

    public function testLoginWithMigratedBcryptHashAndRoleRedirect(): void
    {
        // Legacy PHP password_hash(..., PASSWORD_DEFAULT) produces $2y$10$... bcrypt hashes
        $legacyHash = password_hash('SecretPass123!', PASSWORD_BCRYPT, ['cost' => 10]);

        $users = new UserModel();
        $users->insert([
            'full_name'         => 'Migrated Learner',
            'email'             => 'learner@example.com',
            'password_hash'     => $legacyHash,
            'role'              => 'learner',
            'tutor_status'      => 'none',
            'is_active'         => 1,
            'legacy_student_id' => 99,
        ]);

        $result = $this->withHeaders([])
            ->post('/login', [
                'email'                  => 'learner@example.com',
                'password'               => 'SecretPass123!',
                csrf_token()             => csrf_hash(),
            ]);

        $result->assertRedirectTo('/dashboard');
        $this->assertNotEmpty(session()->get('user_id'));
    }

    public function testLoginThrottlingBlocksAfterFiveAttempts(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $res = $this->post('/login', [
                'email'      => 'nobody@example.com',
                'password'   => 'wrongpass',
                csrf_token() => csrf_hash(),
            ]);
            $this->assertNotSame(429, $res->response()->getStatusCode());
        }

        $blocked = $this->post('/login', [
            'email'      => 'nobody@example.com',
            'password'   => 'wrongpass',
            csrf_token() => csrf_hash(),
        ]);

        $blocked->assertStatus(429);
    }

    public function testCsrfRejectsPostWithoutToken(): void
    {
        $this->expectException(SecurityException::class);

        $this->post('/login', [
            'email'    => 'learner@example.com',
            'password' => 'SecretPass123!',
        ]);
    }

    public function testRoleFiltersEnforceAccess(): void
    {
        // Unauthenticated -> /login
        $this->get('/dashboard')->assertRedirectTo('/login');

        // Learner cannot access /tutor or /admin
        $this->withSession([
            'user_id'      => 10,
            'user_name'    => 'Learner',
            'user_role'    => 'learner',
            'tutor_status' => 'none',
        ])->get('/tutor')->assertStatus(403);

        $this->withSession([
            'user_id'      => 10,
            'user_name'    => 'Learner',
            'user_role'    => 'learner',
            'tutor_status' => 'none',
        ])->get('/admin')->assertStatus(403);

        // Approved tutor (verified) can access /tutor, not /admin
        $this->withSession([
            'user_id'        => 11,
            'user_name'      => 'Tutor',
            'user_role'      => 'learner',
            'tutor_status'   => 'approved',
            'email_verified' => true,
        ])->get('/tutor')->assertStatus(200);

        $this->withSession([
            'user_id'        => 11,
            'user_name'      => 'Tutor',
            'user_role'      => 'learner',
            'tutor_status'   => 'approved',
            'email_verified' => true,
        ])->get('/admin')->assertStatus(403);

        // Unverified tutor cannot access /tutor
        $this->withSession([
            'user_id'        => 11,
            'user_name'      => 'Tutor',
            'user_role'      => 'learner',
            'tutor_status'   => 'approved',
            'email_verified' => false,
        ])->get('/tutor')->assertStatus(403);

        // Admin (verified) can access /admin
        $this->withSession([
            'user_id'        => 12,
            'user_name'      => 'Admin',
            'user_role'      => 'admin',
            'tutor_status'   => 'none',
            'email_verified' => true,
        ])->get('/admin')->assertStatus(200);
    }

    public function testNextRedirectRejectsExternalUrlsAndAllowsRelative(): void
    {
        $users = new UserModel();
        $users->insert([
            'full_name'     => 'Next Tester',
            'email'         => 'next@example.com',
            'password_hash' => password_hash('SecretPass123!', PASSWORD_DEFAULT),
            'role'          => 'learner',
            'tutor_status'  => 'none',
            'is_active'     => 1,
        ]);

        // External URL must be ignored and fall back to /dashboard
        $this->post('/login', [
            'email'      => 'next@example.com',
            'password'   => 'SecretPass123!',
            'next'       => 'https://evil.example.com/phish',
            csrf_token() => csrf_hash(),
        ])->assertRedirectTo('/dashboard');

        // Same-site relative path must be honored
        $this->post('/login', [
            'email'      => 'next@example.com',
            'password'   => 'SecretPass123!',
            'next'       => '/courses',
            csrf_token() => csrf_hash(),
        ])->assertRedirectTo('/courses');
    }

    public function testResetPasswordHashesTokenInvalidatesOldAndVerifiesEmail(): void
    {
        $users = new UserModel();
        $uid   = $users->insert([
            'full_name'     => 'Reset User',
            'email'         => 'reset@example.com',
            'password_hash' => password_hash('OldPassword1!', PASSWORD_DEFAULT),
            'role'          => 'learner',
            'tutor_status'  => 'none',
            'is_active'     => 1,
        ]);

        $resets = new \App\Models\PasswordResetModel();
        $resets->insert([
            'email'      => 'reset@example.com',
            'token'      => hash('sha256', 'old-raw-token'),
            'expires_at' => date('Y-m-d H:i:s', strtotime('+2 hours')),
            'used'       => 0,
        ]);

        // Requesting forgot-password invalidates old token and stores hashed new token
        $this->post('/forgot-password', [
            'email'      => 'reset@example.com',
            csrf_token() => csrf_hash(),
        ])->assertRedirectTo('/forgot-password');

        $oldRow = $resets->where('token', hash('sha256', 'old-raw-token'))->first();
        $this->assertSame(1, (int) $oldRow['used']);

        $newRow = $resets->where('email', 'reset@example.com')->where('used', 0)->first();
        $this->assertNotNull($newRow);
        $this->assertSame(64, strlen($newRow['token']));

        // Simulate reset with known raw token
        $knownRaw = bin2hex(random_bytes(16));
        $resets->insert([
            'email'      => 'reset@example.com',
            'token'      => hash('sha256', $knownRaw),
            'expires_at' => date('Y-m-d H:i:s', strtotime('+2 hours')),
            'used'       => 0,
        ]);

        $this->post('/reset-password', [
            'token'            => $knownRaw,
            'password'         => 'NewStrongPass99!',
            'password_confirm' => 'NewStrongPass99!',
            csrf_token()       => csrf_hash(),
        ])->assertRedirectTo('/login');

        $updated = $users->find($uid);
        $this->assertNotNull($updated['email_verified_at']);
        $this->assertTrue(password_verify('NewStrongPass99!', $updated['password_hash']));
    }
}
