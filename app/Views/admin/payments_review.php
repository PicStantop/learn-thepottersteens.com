<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<p class="pt-mb-2"><a href="<?= site_url('admin/payments') ?>">&larr; Back to Payments</a></p>
<h1>Payment Review Queue</h1>

<?php if (empty($payments)): ?>
    <div class="pt-card"><p class="pt-muted">No payments pending manual review.</p></div>
<?php else: ?>
    <?php foreach ($payments as $p): ?>
        <div class="pt-card">
            <div class="pt-between pt-mb-2">
                <strong><?= esc((string) $p['reference']) ?></strong>
                <span class="pt-badge pt-badge--red">MANUAL REVIEW</span>
            </div>
            <div>Learner: <?= esc((string) $p['user_name']) ?> (<?= esc((string) $p['user_email']) ?>)</div>
            <div>Course: <?= esc((string) $p['course_title']) ?> | Amount: NGN <?= number_format(((int) $p['amount_paid_kobo']) / 100, 2) ?></div>
            <?php if (! empty($p['review_notes'])): ?>
                <div class="pt-alert pt-alert--warn pt-mt-2">Review note: <?= esc((string) $p['review_notes']) ?></div>
            <?php endif; ?>

            <div class="pt-row pt-mt-4">
                <form method="post" action="<?= site_url('admin/payments/' . (int) $p['id'] . '/review-resolve') ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="approve">
                    <button type="submit" class="pt-btn pt-btn--sm pt-btn--green">Approve (re-verify and fulfil)</button>
                </form>

                <form method="post" action="<?= site_url('admin/payments/' . (int) $p['id'] . '/review-resolve') ?>" class="pt-row">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="dismiss">
                    <label class="sr-only" for="dism-<?= (int) $p['id'] ?>">Dismiss reason</label>
                    <input class="pt-input" id="dism-<?= (int) $p['id'] ?>" type="text" name="notes" placeholder="Dismiss reason">
                    <button type="submit" class="pt-btn pt-btn--sm pt-btn--muted">Dismiss</button>
                </form>

                <form method="post" action="<?= site_url('admin/payments/' . (int) $p['id'] . '/review-resolve') ?>" class="pt-row">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="escalate">
                    <label class="sr-only" for="esc-<?= (int) $p['id'] ?>">Escalation notes</label>
                    <input class="pt-input" id="esc-<?= (int) $p['id'] ?>" type="text" name="notes" placeholder="Escalation notes">
                    <button type="submit" class="pt-btn pt-btn--sm">Escalate</button>
                </form>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>
<?= $this->endSection() ?>
