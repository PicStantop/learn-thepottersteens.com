<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<p class="pt-mb-2"><a href="<?= site_url('tutor') ?>">&larr; Back to Tutor Dashboard</a></p>
<h1>Earnings Ledger</h1>

<div class="pt-stats-row">
    <div class="pt-stat-card">
        <div class="pt-stat-num">NGN <?= number_format($totals['held'] / 100, 2) ?></div>
        <div class="pt-stat-label">Held (Refund Window)</div>
    </div>
    <div class="pt-stat-card">
        <div class="pt-stat-num">NGN <?= number_format($totals['payable'] / 100, 2) ?></div>
        <div class="pt-stat-label">Payable</div>
    </div>
    <div class="pt-stat-card">
        <div class="pt-stat-num">NGN <?= number_format($totals['paid'] / 100, 2) ?></div>
        <div class="pt-stat-label">Paid</div>
    </div>
</div>

<div class="pt-card">
    <p class="pt-text-sm pt-muted pt-mb-4">Payouts are processed externally by administration. Bank details are not stored in this application.</p>
    <?php if (empty($rows)): ?>
        <p class="pt-muted">No earnings recorded yet.</p>
    <?php else: ?>
        <div class="pt-table-wrap">
            <table class="pt-table">
                <thead>
                    <tr>
                        <th>Course</th>
                        <th>Payment Ref</th>
                        <th>Gross</th>
                        <th>Commission</th>
                        <th>Net</th>
                        <th>Status</th>
                        <th>Payout Ref</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td><strong><?= esc((string) $r['course_title']) ?></strong></td>
                            <td><?= esc((string) $r['payment_reference']) ?></td>
                            <td>NGN <?= number_format(((int) $r['gross_kobo']) / 100, 2) ?></td>
                            <td>NGN <?= number_format(((int) $r['commission_kobo']) / 100, 2) ?></td>
                            <td><strong>NGN <?= number_format(((int) $r['net_kobo']) / 100, 2) ?></strong></td>
                            <td><span class="pt-badge pt-badge--navy"><?= esc(strtoupper((string) $r['status'])) ?></span></td>
                            <td><?= esc((string) ($r['payout_reference'] ?? '')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
