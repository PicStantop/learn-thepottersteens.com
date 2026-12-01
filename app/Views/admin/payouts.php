<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="pt-between pt-mb-4">
    <h1>Tutor Payouts</h1>
    <a href="<?= site_url('admin/payouts/export') ?>" class="pt-btn pt-btn--navy">Export CSV</a>
</div>

<div class="pt-card">
    <h2>Payable Balances by Tutor</h2>
    <?php if (empty($balances)): ?>
        <p class="pt-muted">No payable earnings at this time.</p>
    <?php else: ?>
        <?php foreach ($balances as $b): ?>
            <div class="pt-divider pt-between">
                <span><strong><?= esc((string) $b['tutor_name']) ?></strong> (<?= esc((string) $b['tutor_email']) ?>)</span>
                <span>Payable: <strong>NGN <?= number_format(((int) $b['payable_kobo']) / 100, 2) ?></strong> (<?= (int) $b['item_count'] ?> item(s))</span>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php if (! empty($payableRows)): ?>
<form method="post" action="<?= site_url('admin/payouts/mark-paid') ?>" class="pt-card pt-form">
    <?= csrf_field() ?>
    <h2>Mark Selected Payable Earnings as Paid</h2>
    <p class="pt-text-sm pt-muted">Bank details are collected outside this app and not stored here.</p>
    <?php foreach ($payableRows as $pr): ?>
        <label class="pt-check pt-divider">
            <input type="checkbox" name="earning_ids[]" value="<?= (int) $pr['id'] ?>">
            <span><?= esc((string) $pr['tutor_name']) ?> | <?= esc((string) $pr['course_title']) ?> | Ref: <?= esc((string) $pr['payment_reference']) ?> | Net: <strong>NGN <?= number_format(((int) $pr['net_kobo']) / 100, 2) ?></strong></span>
        </label>
    <?php endforeach; ?>
    <div class="pt-grid--2">
        <label class="pt-label">Bank / Transfer Reference
            <input class="pt-input" type="text" name="payout_reference" required>
        </label>
        <label class="pt-label">Notes (optional)
            <input class="pt-input" type="text" name="payout_notes">
        </label>
    </div>
    <div><button type="submit" class="pt-btn pt-btn--green">Mark Paid</button></div>
</form>
<?php endif; ?>

<div class="pt-card">
    <h2>Recent Paid History</h2>
    <?php if (empty($paidRows)): ?>
        <p class="pt-muted">No payouts recorded yet.</p>
    <?php else: ?>
        <div class="pt-table-wrap">
            <table class="pt-table">
                <thead>
                    <tr><th>Tutor</th><th>Course</th><th>Net</th><th>Payout Ref</th><th>Paid At</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($paidRows as $r): ?>
                        <tr>
                            <td><?= esc((string) $r['tutor_name']) ?></td>
                            <td><?= esc((string) $r['course_title']) ?></td>
                            <td>NGN <?= number_format(((int) $r['net_kobo']) / 100, 2) ?></td>
                            <td><strong><?= esc((string) $r['payout_reference']) ?></strong></td>
                            <td><?= esc((string) $r['paid_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
