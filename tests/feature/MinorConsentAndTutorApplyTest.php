<?php

namespace Tests\Feature;

use App\Libraries\GuardianPolicy;
use App\Models\TutorApplicationModel;
use App\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;
use DateTimeImmutable;

class MinorConsentAndTutorApplyTest extends CIUnitTestCase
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
        Services::throttler()->remove('throttle_signup_' . md5('127.0.0.1'));
        Services::throttler()->remove('throttle_signup_' . md5('0.0.0.0'));
    }

    public function testSignupMinorOrUnknownDobRequiresGuardianConsent(): void
    {
        // Under 18 without guardian consent -> rejected
        $this->post('/signup', [
            'full_name'        => 'Young Teen',
            'email'            => 'teen@example.com',
            'dob'              => date('Y-m-d', strtotime('-15 years')),
            'password'         => 'Password123!',
            'password_confirm' => 'Password123!',
            csrf_token()       => csrf_hash(),
        ])->assertRedirect();

        $users = new UserModel();
        $this->assertNull($users->where('email', 'teen@example.com')->first());

        // Unknown DOB without guardian consent -> treated as minor and rejected
        $this->post('/signup', [
            'full_name'        => 'Unknown Age',
            'email'            => 'unknown@example.com',
            'dob'              => '',
            'password'         => 'Password123!',
            'password_confirm' => 'Password123!',
            csrf_token()       => csrf_hash(),
        ])->assertRedirect();

        $this->assertNull($users->where('email', 'unknown@example.com')->first());

        // Under 18 WITH guardian email + consent -> succeeds
        $this->post('/signup', [
            'full_name'        => 'Young Teen',
            'email'            => 'teen@example.com',
            'dob'              => date('Y-m-d', strtotime('-15 years')),
            'guardian_email'   => 'parent@example.com',
            'guardian_consent' => '1',
            'password'         => 'Password123!',
            'password_confirm' => 'Password123!',
            csrf_token()       => csrf_hash(),
        ])->assertRedirectTo('/login');

        $created = $users->where('email', 'teen@example.com')->first();
        $this->assertNotNull($created);
        $this->assertSame('self_signup', $created['guardian_consent_source']);
        $this->assertSame(1, (int) $created['guardian_consent']);
    }

    public function testMigratedMinorGracePeriodAndRecollection(): void
    {
        $policy = new GuardianPolicy();
        $now    = new DateTimeImmutable('2026-12-10 12:00:00');

        $withinGrace = [
            'dob'                     => null,
            'guardian_consent'        => 0,
            'guardian_consent_source' => 'legacy_program',
            'migrated_at'             => '2026-11-30 12:00:00',
        ];
        $eval1 = $policy->evaluate($withinGrace, $now);
        $this->assertTrue($eval1['show_banner']);
        $this->assertTrue($eval1['in_grace_period']);
        $this->assertTrue($eval1['can_enroll_pay_post']);

        $pastGrace = [
            'dob'                     => null,
            'guardian_consent'        => 0,
            'guardian_consent_source' => 'legacy_program',
            'migrated_at'             => '2026-10-01 12:00:00',
        ];
        $eval2 = $policy->evaluate($pastGrace, $now);
        $this->assertTrue($eval2['show_banner']);
        $this->assertFalse($eval2['in_grace_period']);
        $this->assertFalse($eval2['can_enroll_pay_post']);

        // Recollect consent via endpoint
        $users = new UserModel();
        $uid   = $users->insert([
            'full_name'               => 'Legacy Teen',
            'email'                   => 'legacyteen@example.com',
            'password_hash'           => password_hash('Password123!', PASSWORD_DEFAULT),
            'guardian_consent'        => 0,
            'guardian_consent_source' => 'legacy_program',
            'migrated_at'             => '2026-10-01 12:00:00',
            'role'                    => 'learner',
            'tutor_status'            => 'none',
            'is_active'               => 1,
        ]);

        $this->withSession([
            'user_id'      => $uid,
            'user_name'    => 'Legacy Teen',
            'user_role'    => 'learner',
            'tutor_status' => 'none',
        ])->post('/account/guardian-consent', [
            'guardian_email'   => 'guardian@example.com',
            'guardian_consent' => '1',
            csrf_token()       => csrf_hash(),
        ])->assertRedirectTo('/dashboard');

        $updated = $users->find($uid);
        $this->assertSame('recollected', $updated['guardian_consent_source']);
        $this->assertSame(1, (int) $updated['guardian_consent']);
        $this->assertTrue($policy->canEnrollPayOrPost($updated, $now));
    }

    public function testTutorApplicationRequiresAdultAndSyncsStatus(): void
    {
        $users = new UserModel();
        $uid   = $users->insert([
            'full_name'         => 'Adult User',
            'email'             => 'adult@example.com',
            'email_verified_at' => date('Y-m-d H:i:s'),
            'password_hash'     => password_hash('Password123!', PASSWORD_DEFAULT),
            'role'              => 'learner',
            'tutor_status'      => 'none',
            'is_active'         => 1,
        ]);

        // Under 18 rejected
        $this->withSession([
            'user_id'      => $uid,
            'user_name'    => 'Adult User',
            'user_role'    => 'learner',
            'tutor_status' => 'none',
        ])->post('/tutor/apply', [
            'dob'        => date('Y-m-d', strtotime('-17 years')),
            'expertise'  => 'Web Design',
            'bio'        => 'I have been teaching web design for five years.',
            csrf_token() => csrf_hash(),
        ])->assertRedirect();

        $this->assertSame('none', $users->find($uid)['tutor_status']);

        // 18+ accepted and synced
        $this->withSession([
            'user_id'      => $uid,
            'user_name'    => 'Adult User',
            'user_role'    => 'learner',
            'tutor_status' => 'none',
        ])->post('/tutor/apply', [
            'dob'        => date('Y-m-d', strtotime('-22 years')),
            'expertise'  => 'Web Design',
            'bio'        => 'I have been teaching web design for five years to teens.',
            csrf_token() => csrf_hash(),
        ])->assertRedirectTo('/tutor/apply');

        $this->assertSame('pending', $users->find($uid)['tutor_status']);
        $app = (new TutorApplicationModel())->where('user_id', $uid)->first();
        $this->assertNotNull($app);
        $this->assertSame('pending', $app['status']);
    }
}
