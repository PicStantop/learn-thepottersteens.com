<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Marketplace & LMS policy configuration.
 * Values can be overridden in .env using the `marketplace.` prefix.
 */
class Marketplace extends BaseConfig
{
    /**
     * Guardian consent policy for migrated cohort learners:
     * - 'recollect_with_grace': keep cohort access with banner; block purchase/posting after grace period
     * - 'grandfather': mark migrated learners as consented
     * - 'strict': require consent immediately before any action
     */
    public string $guardianConsentPolicy = 'recollect_with_grace';

    /**
     * Grace period in days for migrated learners before purchase/discussion blocks apply.
     */
    public int $guardianConsentGraceDays = 30;

    /**
     * Comma-separated list of emails granted role='superadmin' during backfill.
     */
    public string $superadminEmails = 'newstantop@gmail.com';

    /**
     * Comma-separated list of emails granted role='admin' during backfill.
     */
    public string $adminEmails = '';

    /**
     * Whether backfill should queue password resets for migrated tutors.
     * Keep false in staging; set true (or pass --queue-tutor-resets) at cutover.
     */
    public bool $queueTutorPasswordResetsOnBackfill = false;

    /**
     * Platform commission in basis points on gross amount (2000 = 20.00%).
     * Platform absorbs gateway fees.
     */
    public int $commissionBps = 2000;

    /**
     * Refund eligibility window in days and max watched percentage.
     */
    public int $refundWindowDays    = 7;
    public int $refundMaxWatchedPct = 30;

    /**
     * Tutor coupon rules: own courses only, expiry required, max discount % of course price.
     */
    public int  $tutorCouponMaxDiscountPct = 50;
    public bool $tutorCouponRequireExpiry  = true;

    /**
     * Whether tutor-created courses require admin approval before publishing.
     */
    public bool $coursesRequireAdminApproval = true;

    /**
     * Allow late assignment submissions (flagged as late when submitted after due_date).
     */
    public bool $allowLateAssignmentSubmissions = true;

    /**
     * Mail delivery mode: 'log' (writes to writable/mail/), 'sandbox' (sends to mailSandboxRecipient), or 'smtp'.
     * Outside production, 'smtp' is automatically downgraded to 'log' so real addresses are never emailed.
     */
    public string $mailMode             = 'log';
    public string $mailSandboxRecipient = '';

    /**
     * Paystack credentials (loaded from .env).
     */
    public string $paystackPublicKey     = '';
    public string $paystackSecretKey     = '';
    public int    $paystackMinAmountKobo = 10000; // 100 NGN default

    /**
     * Bunny Stream credentials & quotas (loaded from .env).
     */
    public string $bunnyLibraryId         = '';
    public string $bunnyApiKey            = '';
    public string $bunnyEmbedTokenKey     = '';
    public string $bunnyWebhookSecret     = '';
    public int    $bunnyMaxLessonsPerCourse = 50;
    public int    $bunnyMaxVideoMb        = 500;

    /**
     * Course pricing minimum (0 = free allowed; paid courses must be at least this in kobo).
     */
    public int $minPaidCourseKobo = 10000;

    /**
     * Optional token for web-triggered migrations/backfill when SSH is unavailable.
     */
    public string $deployMaintenanceToken = '';
}
