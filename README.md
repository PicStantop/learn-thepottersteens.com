<<<<<<< HEAD
# learn-thepottersteens.com
=======
# The Potter's Teens Learning & Course Marketplace (`learn/`)

CodeIgniter 4 application unifying the TechVerse cohort LMS and the self-paced course marketplace on a single database.

## 1. Requirements (cPanel Shared Hosting)

- PHP 8.1+ (8.2 recommended)
- Required PHP extensions: `intl`, `mbstring`, `curl`, `mysqli`, `json`, `fileinfo`, `openssl`
- MySQL 8.0+ (or MariaDB 10.4+)
- Composer (for local/CI dependency installation; `vendor/` can be uploaded via zip/SFTP if Composer is not available on shared hosting)

## 2. cPanel Deployment & Staging Setup

### Subdomain & Docroot
1. In cPanel -> **Domains**, create the subdomain (`learn.thepottersteens.com` for production, or `staging-learn.thepottersteens.com` for staging).
2. Set the subdomain **Document Root** to `/home/<cpanel_user>/public_html/learn/public` (or wherever `learn/public` is placed). Never point the docroot at `learn/` itself; `.env`, `app/`, and `writable/` must remain outside the web root.
3. Ensure SSL (AutoSSL / Let's Encrypt) is active on the subdomain.

### Environment File (`.env`)
1. Copy `.env.example` to `.env` in `learn/`.
2. Set `CI_ENVIRONMENT = production`.
3. Set `app.baseURL` to the exact HTTPS subdomain URL with trailing slash (e.g. `https://staging-learn.thepottersteens.com/`).
4. Generate an encryption key (`php spark key:generate` locally and paste into `encryption.key`).
5. Fill in `database.default.*` (the NEW unified database), `database.legacy.*` (a restored copy of the legacy database for backfill, using a **SELECT-only MySQL user** in production), Paystack keys, Bunny Stream API key, and SMTP credentials.
6. Set `marketplace.superadminEmails` (and `marketplace.adminEmails` if needed) before running the backfill.
7. Never commit `.env` to git.

> Note on Collation: Production legacy tables use `utf8mb4_0900_ai_ci` (MySQL 8.0) while local MariaDB 10.4 staging uses `utf8mb4_unicode_ci`. Both are case-insensitive and accent-insensitive for email uniqueness, and the application normalizes all emails with `strtolower(trim($email))` before lookup or storage. On production MySQL 8.0, you may create the new database with `utf8mb4_0900_ai_ci` or `utf8mb4_unicode_ci` consistently.

### Permissions
Ensure `learn/writable/` (including `cache/`, `logs/`, `session/`, `uploads/`) is writable by PHP (`0755` or `0775`).

## 3. Running Migrations & Backfill

### With SSH / Terminal
```bash
cd /path/to/learn
php spark migrate --all
php spark backfill:legacy --dry-run
php spark backfill:legacy
```

### Without SSH (cPanel Shared Hosting)
If Terminal/SSH is disabled on your cPanel plan:
1. Create a temporary cPanel **Cron Job** (set to run once in the next minute, then delete it immediately after):
   ```bash
   /usr/local/bin/php /home/<cpanel_user>/public_html/learn/spark migrate --all >> /home/<cpanel_user>/learn-migrate.log 2>&1
   ```
2. Run the backfill the same way (first with `--dry-run`, inspect `learn-migrate.log`, then without `--dry-run`):
   ```bash
   /usr/local/bin/php /home/<cpanel_user>/public_html/learn/spark backfill:legacy --dry-run >> /home/<cpanel_user>/learn-backfill.log 2>&1
   ```
3. Delete the one-off cron job and remove the log files once verified.

## 4. Live Server Assets to Copy Before Cutover

The following assets exist only on the live server (not in git) and must be copied before cutover:
- `uploads/assignments/` (existing student assignment submissions referenced by `assignment_submissions.file_path`; copy into `learn/writable/uploads/assignments/` and map paths in the download controller).
- Any uploaded tutor photos (`tutors.photo_path`) if populated on live.
- Any `error_log` archives you wish to retain before archiving legacy endpoints.

## 5. Design Notes (For Later Phases, Not Implemented Yet)

### Moving TechVerse Checkout into CI4
1. **Checkout Initialization (`POST /techverse/checkout`):** Validate student details (name, email, phone, DOB, track) and optional coupon code against `courses` (where `delivery_type = 'cohort'`) and `coupons`. Compute `base_amount_kobo`, `discount_kobo`, and `amount_paid_kobo` server-side. Create a `pending` row in `payments` with a unique `reference`, then call Paystack `/transaction/initialize` with an absolute `callback_url` pointing to `https://learn.thepottersteens.com/payments/callback`.
2. **Unified Fulfilment (`PaystackService::fulfil($reference)`):** Called by both the browser callback and `POST /webhooks/paystack` (HMAC SHA-512 verified, excluded from CSRF). Inside a single DB transaction:
   - Lock/check `payments.reference` for idempotency.
   - Verify with Paystack `/transaction/verify/{ref}` and assert `amount_paid_kobo >= expected_kobo`.
   - If a coupon was used, atomically increment `coupons.uses_count` with `UPDATE coupons SET uses_count = uses_count + 1 WHERE id = ? AND (max_uses IS NULL OR uses_count < max_uses)` and insert `coupon_uses`.
   - Find or create the `users` row by email (new users get an unusable password hash + `password_resets` token so they set their own password via email link).
   - Create `enrollments` row with `source = 'techverse'`, `status = 'active'`, `payment_id = $paymentId`.
   - After commit, dispatch confirmation + password-setup email and admin notification.

### Cron-Driven Bulk Email Send Queue
cPanel shared hosting has short HTTP execution timeouts and SMTP rate limits. Instead of sending in a web request loop:
1. Create `email_queue` (`id`, `recipient_email`, `recipient_name`, `subject`, `body_html`, `body_text`, `status` ENUM `pending,processing,sent,failed`, `attempts`, `last_error`, `scheduled_at`, `sent_at`, `created_at`).
2. Web actions (tutor class announcement, admin broadcast, password-reset batch after backfill) insert rows into `email_queue` in one fast query.
3. A CI4 Spark command (`php spark mail:process --limit=30`) runs every 1 to 2 minutes via a cPanel Cron Job:
   - Claims up to N `pending` rows (using `processing` status + timestamp lock to prevent overlapping cron runs).
   - Sends via PHPMailer/CI4 Email over SMTP with a small sleep (`usleep(150000)`) between messages.
   - Marks `sent` or increments `attempts` (retrying up to 3 times before marking `failed`).
>>>>>>> d760e4b (Initial commit)
