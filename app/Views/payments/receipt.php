<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="pt-card pt-max-md">
    <div class="pt-badge pt-badge--yellow pt-mb-2">PAYMENT RECEIPT</div>
    <h1>Receipt</h1>
    <div class="pt-table-wrap">
        <table class="pt-table">
            <tbody>
                <tr><th>Reference</th><td><?= esc((string) $payment['reference']) ?></td></tr>
                <tr><th>Course</th><td><?= esc((string) ($course['title'] ?? 'Course #' . $payment['course_id'])) ?></td></tr>
                <tr><th>Base Price</th><td>NGN <?= number_format(((int) $payment['base_amount_kobo']) / 100, 2) ?></td></tr>
                <tr><th>Discount</th><td>NGN <?= number_format(((int) $payment['discount_kobo']) / 100, 2) ?></td></tr>
                <tr><th>Amount Paid</th><td><strong>NGN <?= number_format(((int) $payment['amount_paid_kobo']) / 100, 2) ?></strong></td></tr>
                <tr><th>Status</th><td><span class="pt-badge pt-badge--green"><?= esc(strtoupper((string) $payment['status'])) ?></span></td></tr>
                <tr><th>Paid At</th><td><?= esc((string) ($payment['paid_at'] ?? 'Pending')) ?></td></tr>
            </tbody>
        </table>
    </div>
    <?php if (! empty($course['public_token'])): ?>
        <a href="<?= site_url('courses/' . $course['public_token']) ?>" class="pt-btn">Go to Course &rarr;</a>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
