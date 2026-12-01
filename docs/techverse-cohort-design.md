# TechVerse Cohort Funnel Design (Phase 7 Proposal)

**Status:** Design only, awaiting approval before implementation.

## 1. Cohort Shells vs. Free Waitlist

Tracks are only offered as paid **cohort shells** when **both** conditions are met:
1. An approved tutor (`tutor_status = 'approved'`) is assigned to the track/cohort.
2. A concrete `cohort_start_date` is set in the future.

All other tracks without an approved tutor and a scheduled start date display a **free waitlist** form only (no payment initialization, no checkout button).

### Proposed Schema Additions (`courses` + `cohort_waitlists`)

On `courses` (for `delivery_type = 'cohort'`):
- `cohort_start_date` (DATETIME, nullable)
- `cohort_end_date` (DATETIME, nullable)
- `cohort_capacity` (SMALLINT unsigned, nullable; null = unlimited)
- `cohort_class_link` (VARCHAR 500, nullable; e.g., Google Meet / Zoom link, shown only to active enrollees)

New table `cohort_waitlists`:
- `id`, `track` (VARCHAR 100), `course_id` (nullable), `user_id` (nullable), `full_name`, `email`, `guardian_email` (nullable), `created_at`
- Unique on `(track, email)` so learners do not double-register.
- When an admin later publishes a cohort shell for that `track` with an approved tutor and start date, waitlisted learners can be notified via `email_queue`.

## 2. Pricing from Legacy `TECHVERSE_BASE_PRICE`

- Read `TECHVERSE_BASE_PRICE` from the legacy config/env (or `marketplace.techverseBasePriceKobo`, seeded from legacy `TECHVERSE_BASE_PRICE` in Naira * 100).
- Cohort shells default to this base price unless overridden per cohort by an admin.
- Capacity enforcement: `checkout()` and `PaystackService::initialize()` check active enrollments count against `cohort_capacity` before creating a pending payment (and re-check inside the fulfilment transaction; if capacity was filled during a concurrent checkout, flag `manual_review` and notify admins for refund/placement).

## 3. Cohort-Specific Refund Rule

Separate from the self-paced rule (`refundWindowDays = 7`, `refundMaxWatchedPct = 30`):
- **Before `cohort_start_date`:** Eligible for full refund (100%) if requested before the cohort start timestamp (configurable `cohortRefundBeforeStartDays`, default 0 = any time before start).
- **After `cohort_start_date`:** Non-refundable once the cohort has started, or eligible only within a configurable grace window (`cohortRefundAfterStartDays`, default 0 = no refund after start) subject to admin manual review.
- Tutor earnings for cohorts remain `held` until `cohort_start_date + cohortRefundAfterStartDays` (instead of `paid_at + refundWindowDays`).

## 4. Guardian-Pays Flow (for Minors)

Because TechVerse targets teens (many under 18):
1. A minor learner (or a learner needing guardian consent) selects a cohort and chooses **"Send Payment Link to Parent/Guardian"** (or enters `guardian_email` at checkout).
2. The app creates a `payments` row with `status = 'pending'` and a random single-use `guardian_pay_token` (stored hashed, expiring in 72 hours) tied to that payment and `guardian_email`.
3. `email_queue` sends an email to `guardian_email` with:
   - Learner's name (`First L.` or full name since the guardian is their parent), cohort title, start date, and amount in NGN.
   - A public, unauthenticated link `/payments/guardian/{token}` (no learner login required for the parent).
4. On `/payments/guardian/{token}`:
   - The parent/guardian sees the course summary, refund policy, and a **required consent checkbox**:
     *"I am the parent/legal guardian of [Learner Name] and I consent to their participation in this cohort."*
   - Submitting the form records `guardian_consent = 1`, `guardian_email`, `guardian_consent_at = NOW()`, `guardian_consent_source = 'guardian_payment'` on the learner's `users` row (only after consent is checked), and redirects to Paystack Checkout.
5. Once Paystack confirms payment via callback/webhook, `PaystackService::fulfil()` enrols the learner and sends receipts to both the learner and `guardian_email`.

