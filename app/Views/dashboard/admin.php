<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="pt-badge pt-badge--teal pt-mb-2">ADMIN CONSOLE</div>
<h1>Admin Dashboard</h1>

<div class="pt-card">
    <p class="pt-mb-4">Signed in as: <strong><?= esc((string) session()->get('user_role')) ?></strong></p>
    <div class="pt-row">
        <a href="<?= site_url('admin/tutors') ?>" class="pt-btn">Tutor Review</a>
        <a href="<?= site_url('admin/courses/review') ?>" class="pt-btn pt-btn--navy">Course Review Queue</a>
        <a href="<?= site_url('admin/payouts') ?>" class="pt-btn pt-btn--green">Tutor Payouts</a>
        <a href="<?= site_url('admin/payments') ?>" class="pt-btn pt-btn--teal">Payments &amp; Refunds</a>
        <a href="<?= site_url('admin/payments/review') ?>" class="pt-btn pt-btn--yellow">Payment Review Queue</a>
        <a href="<?= site_url('admin/reports') ?>" class="pt-btn pt-btn--muted">Moderation Reports</a>
        <a href="<?= site_url('admin/learners') ?>" class="pt-btn pt-btn--white">Learners</a>
        <a href="<?= site_url('admin/coupons') ?>" class="pt-btn pt-btn--navy">Platform Coupons</a>
    </div>
</div>
<?= $this->endSection() ?>
