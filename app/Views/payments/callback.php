<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="pt-card pt-max-md">
    <h1>Payment Status</h1>
    <?php if ($result['ok']): ?>
        <div class="pt-alert pt-alert--success"><?= esc((string) $result['message']) ?></div>
        <a href="<?= site_url('payments/receipt/' . $reference) ?>" class="pt-btn">View Receipt &rarr;</a>
    <?php else: ?>
        <div class="pt-alert pt-alert--warn"><?= esc((string) $result['message']) ?></div>
        <p><strong>Reference:</strong> <?= esc($reference) ?></p>
        <a href="<?= site_url('dashboard') ?>" class="pt-btn pt-btn--navy">Go to Dashboard</a>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
