<?php $this->setData(['bodyClass' => 'pt-auth-body', 'hideChrome' => true]); ?>
<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<main class="pt-auth-wrap">
    <a href="<?= site_url('courses') ?>" class="pt-auth-logo">
        <img src="<?= base_url('assets/logos/logo-main.png') ?>" alt="The Potter's Teens" width="48" height="48">
        <div>
            <div class="pt-auth-brand">THE POTTER'S TEENS</div>
            <div class="pt-auth-sub">Set New Password</div>
        </div>
    </a>
    <div class="pt-auth-box">
        <h1>Reset Password</h1>
        <?= view('partials/alerts') ?>
        <form method="post" action="<?= site_url('reset-password') ?>" class="pt-form">
            <?= csrf_field() ?>
            <input type="hidden" name="token" value="<?= esc((string) ($token ?? '')) ?>">
            <label class="pt-label">New Password
                <small>Minimum 8 characters</small>
                <input class="pt-input" type="password" name="password" minlength="8" required>
            </label>
            <label class="pt-label">Confirm New Password
                <input class="pt-input" type="password" name="password_confirm" minlength="8" required>
            </label>
            <button type="submit" class="pt-btn pt-btn--navy pt-btn--block">Update Password</button>
        </form>
    </div>
</main>
<?= $this->endSection() ?>
