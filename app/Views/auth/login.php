<?php $this->setData(['bodyClass' => 'pt-auth-body', 'hideChrome' => true]); ?>
<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<main class="pt-auth-wrap">
    <a href="<?= site_url('courses') ?>" class="pt-auth-logo">
        <img src="<?= base_url('assets/logos/logo-main.png') ?>" alt="The Potter's Teens" width="48" height="48">
        <div>
            <div class="pt-auth-brand">THE POTTER'S TEENS</div>
            <div class="pt-auth-sub">Learn &amp; Tutor Portal</div>
        </div>
    </a>
    <div class="pt-auth-box">
        <h1>Sign In</h1>
        <?= view('partials/alerts') ?>
        <form method="post" action="<?= site_url('login') ?>" class="pt-form" novalidate>
            <?= csrf_field() ?>
            <?php if (! empty($next)): ?>
                <input type="hidden" name="next" value="<?= esc((string) $next) ?>">
            <?php endif; ?>
            <label class="pt-label">Email Address
                <input class="pt-input" type="email" name="email" value="<?= esc((string) old('email')) ?>" required autofocus autocomplete="email">
            </label>
            <label class="pt-label">Password
                <input class="pt-input" type="password" name="password" required autocomplete="current-password">
            </label>
            <button type="submit" class="pt-btn pt-btn--navy pt-btn--block">Sign In &rarr;</button>
        </form>
        <p class="pt-auth-foot">
            <a href="<?= site_url('forgot-password') ?>">Forgot password?</a>
            &middot;
            <a href="<?= site_url('signup') ?>">Create an account</a>
        </p>
        <p class="pt-auth-foot">
            <a href="<?= site_url('courses') ?>">Browse courses</a>
            &middot;
            <a href="https://thepottersteens.com" rel="noopener">Back to main site</a>
        </p>
    </div>
</main>
<?= $this->endSection() ?>
