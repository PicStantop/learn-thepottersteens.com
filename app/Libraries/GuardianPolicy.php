<?php

namespace App\Libraries;

use Config\Marketplace;
use DateTimeImmutable;

/**
 * Evaluates minor status, guardian consent, and migrated-learner grace periods.
 */
class GuardianPolicy
{
    private Marketplace $config;

    public function __construct(?Marketplace $config = null)
    {
        $this->config = $config ?? config('Marketplace');
    }

    public function calculateAge(?string $dob, ?DateTimeImmutable $now = null): ?int
    {
        if ($dob === null || trim($dob) === '') {
            return null;
        }
        $birth = DateTimeImmutable::createFromFormat('Y-m-d', trim($dob));
        if (! $birth || $birth->format('Y-m-d') !== trim($dob)) {
            return null;
        }
        $today = $now ?? new DateTimeImmutable('today');
        if ($birth > $today) {
            return null;
        }
        return $birth->diff($today)->y;
    }

    public function isMinor(array $user, ?DateTimeImmutable $now = null): bool
    {
        $age = $this->calculateAge($user['dob'] ?? null, $now);
        return $age === null || $age < 18;
    }

    public function needsGuardianConsent(array $user, ?DateTimeImmutable $now = null): bool
    {
        if (! $this->isMinor($user, $now)) {
            return false;
        }
        return (int) ($user['guardian_consent'] ?? 0) !== 1;
    }

    public function isLegacyMigrated(array $user): bool
    {
        return ($user['guardian_consent_source'] ?? null) === 'legacy_program';
    }

    public function graceDaysRemaining(array $user, ?DateTimeImmutable $now = null): int
    {
        if (! $this->isLegacyMigrated($user) || $this->config->guardianConsentPolicy !== 'recollect_with_grace') {
            return 0;
        }
        $anchor = $user['migrated_at'] ?? $user['created_at'] ?? null;
        if (! $anchor) {
            return 0;
        }
        try {
            $start   = new DateTimeImmutable((string) $anchor);
            $expires = $start->modify('+' . $this->config->guardianConsentGraceDays . ' days');
            $today   = $now ?? new DateTimeImmutable('now');
            if ($today >= $expires) {
                return 0;
            }
            return max(1, (int) $today->diff($expires)->days);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public function isInGracePeriod(array $user, ?DateTimeImmutable $now = null): bool
    {
        if (! $this->needsGuardianConsent($user, $now)) {
            return false;
        }
        return $this->graceDaysRemaining($user, $now) > 0;
    }

    /**
     * Whether the user is allowed to enroll, purchase, or post in discussions.
     */
    public function canEnrollPayOrPost(array $user, ?DateTimeImmutable $now = null): bool
    {
        if (! $this->needsGuardianConsent($user, $now)) {
            return true;
        }
        if ($this->config->guardianConsentPolicy === 'grandfather' && $this->isLegacyMigrated($user)) {
            return true;
        }
        return $this->isInGracePeriod($user, $now);
    }

    /**
     * Summary for views and controllers.
     *
     * @return array{is_minor: bool, needs_consent: bool, in_grace_period: bool, grace_days_left: int, can_enroll_pay_post: bool, show_banner: bool}
     */
    public function evaluate(array $user, ?DateTimeImmutable $now = null): array
    {
        $isMinor        = $this->isMinor($user, $now);
        $needsConsent   = $this->needsGuardianConsent($user, $now);
        $graceDaysLeft  = $this->graceDaysRemaining($user, $now);
        $inGrace        = $needsConsent && $graceDaysLeft > 0;
        $canAct         = $this->canEnrollPayOrPost($user, $now);
        $showBanner     = $needsConsent && $this->isLegacyMigrated($user) && $this->config->guardianConsentPolicy !== 'grandfather';

        return [
            'is_minor'            => $isMinor,
            'needs_consent'       => $needsConsent,
            'in_grace_period'     => $inGrace,
            'grace_days_left'     => $graceDaysLeft,
            'can_enroll_pay_post' => $canAct,
            'show_banner'         => $showBanner,
        ];
    }
}
