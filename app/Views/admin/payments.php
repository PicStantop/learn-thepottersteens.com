<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="pt-between pt-mb-4">
    <h1>Payments &amp; Refunds</h1>
    <a href="<?= site_url('admin/payments/review') ?>" class="pt-btn pt-btn--sm">Review Queue</a>
</div>

<?php if (empty($payments)): ?>
    <div class="pt-card"><p class="pt-muted">No payments recorded yet.</p></div>
<?php else: ?>
    <?php foreach ($payments as $p): ?>
        <div class="pt-card">
            <div class="pt-between pt-mb-2">
                <strong><?= esc((string) $p['reference']) ?></strong>
                <span class="pt-badge pt-badge--navy"><?= esc(strtoupper((string) $p['status'])) ?></span>
            </div>
            <div>Learner: <?= esc((string) $p['user_name']) ?> (<?= esc((string) $p['user_email']) ?>)</div>
            <div>Course: <?= esc((string) $p['course_title']) ?> | Paid: NGN <?= number_format(((int) $p['amount_paid_kobo']) / 100, 2) ?></div>
            <div class="pt-text-sm pt-muted pt-mt-2">
                Soft signal: Days since payment: <?= $p['days_since_paid'] !== null ? (int) $p['days_since_paid'] : 'N/A' ?> |
                Max watched: <?= (int) $p['max_watched_pct'] ?>%
            </div>
            <?php if (! empty($p['review_notes'])): ?>
                <div class="pt-alert pt-alert--warn pt-mt-2">Review note: <?= esc((string) $p['review_notes']) ?></div>
            <?php endif; ?>
            <?php if ($p['status'] === 'paid'): ?>
                <form method="post" action="<?= site_url('admin/payments/' . (int) $p['id'] . '/refund') ?>" class="pt-form pt-mt-4">
                    <?= csrf_field() ?>
                    <div class="pt-grid--3">
                        <label class="pt-label">Paystack Refund Ref
                            <input class="pt-input" type="text" name="refund_reference">
                        </label>
                        <label class="pt-label">Refund Note
                            <input class="pt-input" type="text" name="refund_note">
                        </label>
                        <label class="pt-label">Reason (shown to learner)
                            <input class="pt-input" type="text" name="refund_reason">
                        </label>
                    </div>
                    <div class="pt-between">
                        <span class="pt-text-sm pt-muted">At least one of refund reference or refund note is required.</span>
                        <button type="submit" class="pt-btn pt-btn--sm pt-btn--danger">Mark Refunded &amp; Revoke</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
<?php endif; ?>
<?= $this->endSection() ?>
