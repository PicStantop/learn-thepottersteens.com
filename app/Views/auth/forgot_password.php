<?php $this->setData(['bodyClass' => 'pt-auth-body', 'hideChrome' => true]); ?>
<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<main class="pt-auth-wrap">
    <a href="<?= site_url('courses') ?>" class="pt-auth-logo">
        <img src="<?= base_url('assets/logos/logo-main.png') ?>" alt="The Potter's Teens" width="48" height="48">
        <div>
            <div class="pt-auth-brand">THE POTTER'S TEENS</div>
            <div class="pt-auth-sub">Password Recovery</div>
        </div>
    </a>
    <div class="pt-auth-box">
        <h1>Forgot Password</h1>
        <?= view('partials/alerts') ?>
        <form method="post" action="<?= site_url('forgot-password') ?>" class="pt-form">
            <?= csrf_field() ?>
            <label class="pt-label">Email Address
                <input class="pt-input" type="email" name="email" value="<?= esc((string) old('email')) ?>" required autofocus>
            </label>
            <button type="submit" class="pt-btn pt-btn--navy pt-btn--block">Send Reset Link</button>
        </form>
        <p class="pt-auth-foot">
            <a href="<?= site_url('login') ?>">&larr; Back to Sign In</a>
        </p>
    </div>
</main>
<?= $this->endSection() ?>
