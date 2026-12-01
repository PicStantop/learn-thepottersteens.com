# Deployment, Cron and Email Setup

## Legacy Database Access

The legacy database connection (`legacyDb` in `app/Config/Database.php`) must use
a MySQL user with **SELECT-only** privileges in production. This prevents the
backfill or any app code from accidentally modifying legacy data.

```sql
CREATE USER 'legacy_ro'@'localhost' IDENTIFIED BY 'STRONG_RANDOM_PASSWORD';
GRANT SELECT ON fyphbhcf_thepottersteens.* TO 'legacy_ro'@'localhost';
FLUSH PRIVILEGES;
```

## cPanel Cron Setup

Identify the PHP binary path on your shared host. Common paths:

- `/usr/local/bin/php`
- `/usr/bin/php`
- `/usr/local/bin/ea-php82` (EasyApache 4)

Test from SSH (if available):
```bash
which php
php -v
```

### Cron Lines

Add these in cPanel > Cron Jobs:

```
# Process email queue every minute (limit to 20 per run)
* * * * * /usr/local/bin/php /home/USERNAME/public_html/learn/spark email:send --limit=20

# Reconcile stale payments every 5 minutes
*/5 * * * * /usr/local/bin/php /home/USERNAME/public_html/learn/spark payments:reconcile --minutes=15

# Release held earnings past refund window (hourly)
0 * * * * /usr/local/bin/php /home/USERNAME/public_html/learn/spark earnings:release
```

Replace `USERNAME` with your cPanel username and adjust the PHP path.

**Tip:** If your host provides a PHP selector, you may need:
```
/usr/local/bin/ea-php82 /home/USERNAME/public_html/learn/spark email:send --limit=20
```

### Environment for CLI

cPanel cron runs without the web server environment. The `.env` file at the
project root is loaded automatically by CI4's `spark` runner.

## Shared-Host Hourly Mail Limits

Most shared cPanel hosts limit outgoing email to **100 to 500 messages per hour**.
Check your host's documentation or the "Email Deliverability" page in cPanel.

**Recommended settings:**

| Host Limit  | email:send --limit | Cron Interval |
|-------------|-------------------|---------------|
| 100/hour    | 1                 | every minute  |
| 300/hour    | 5                 | every minute  |
| 500/hour    | 8                 | every minute  |
| Unlimited   | 20                | every minute  |

The `EmailQueueService` adds a 150ms sleep between messages when processing
multiple in one batch to avoid triggering rate limits.

## SPF, DKIM and DMARC

### SPF

Add a TXT record to your domain DNS:

```
v=spf1 include:_spf.google.com include:sendgrid.net a mx ~all
```

Replace the `include:` entries with your actual email provider. For cPanel's
built-in mail, `a mx` is usually sufficient:

```
v=spf1 a mx ~all
```

### DKIM

1. In cPanel, go to **Email Deliverability**.
2. Click **Manage** next to your domain.
3. If DKIM is not set up, click **Install the suggested record**.
4. The TXT record is added to DNS automatically on cPanel-managed nameservers.

For external DNS, copy the DKIM record and add it manually.

### DMARC

Add a TXT record for `_dmarc.yourdomain.com`:

```
v=DMARC1; p=quarantine; rua=mailto:dmarc-reports@yourdomain.com; pct=100
```

- `p=quarantine` tells receivers to quarantine (not reject) messages that fail.
- `rua=` is the mailbox for aggregate reports.

### Verification

Use cPanel's **Email Deliverability** tool to check all three records. External
tools: [MXToolbox](https://mxtoolbox.com/spf.aspx), [DMARC Analyzer](https://www.dmarcanalyzer.com/).

## Paystack Keys

- **Staging/Development:** Use only `sk_test_` and `pk_test_` keys.
- **Production:** Use `sk_live_` and `pk_live_` keys.
- The `PaystackService` constructor refuses to boot with a `sk_live_` key
  outside the production environment.

Set in `.env`:
```
marketplace.paystackPublicKey = pk_test_xxxxxxxxxxxx
marketplace.paystackSecretKey = sk_test_xxxxxxxxxxxx
```

## Mail Mode

| Environment | Config Value  | Behaviour                                                |
|-------------|---------------|----------------------------------------------------------|
| development | `log`         | Writes JSON to `writable/mail/` (default)                |
| testing     | `log`         | Same as development                                      |
| staging     | `sandbox`     | Sends to `mailSandboxRecipient` only                     |
| production  | `smtp`        | Sends via configured SMTP credentials                    |

**Safety:** Outside production, `smtp` is automatically downgraded to `log`.

Set in `.env`:
```
marketplace.mailMode = log
marketplace.mailSandboxRecipient = sandbox@yourdomain.com
```

## Bunny Stream Webhook Cutover

Each Bunny Stream library supports **only one webhook URL** at a time.

- In staging, use a dedicated Bunny staging library (`marketplace.bunnyLibraryId`) and point its webhook to `https://staging.yourdomain.com/webhooks/bunny?secret=YOUR_SECRET`.
- Do **not** point the shared legacy production library (`719304`) to staging.
- At cutover, update library `719304`'s webhook URL to `https://learn.yourdomain.com/webhooks/bunny?secret=YOUR_SECRET`, and configure `marketplace.bunnyWebhookSecret` in `.env`.
