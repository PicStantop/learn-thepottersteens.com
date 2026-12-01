<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($title ?? "The Potter's Teens Learn") ?></title>
    <link rel="icon" type="image/png" href="<?= base_url('assets/logos/logo-main.png') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bangers&family=Nunito:wght@400;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= base_url('assets/css/tokens.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/base.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/components.css') ?>">
</head>
<body class="<?= esc($bodyClass ?? '') ?>">
<?php if (empty($hideChrome)): ?>
    <?= view('partials/header') ?>
    <main class="pt-main <?= esc($mainClass ?? '') ?>">
        <?php if (session()->get('user_id') && ! session()->get('email_verified')): ?>
            <div class="pt-alert pt-alert--warn pt-between">
                <span>Please verify your email address before enrolling, purchasing, or posting in discussions.</span>
                <form method="post" action="<?= site_url('resend-verification') ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="pt-btn pt-btn--sm">Resend Verification</button>
                </form>
            </div>
        <?php endif; ?>
        <?= view('partials/alerts') ?>
        <?= $this->renderSection('content') ?>
    </main>
    <?= view('partials/footer') ?>
<?php else: ?>
    <?= $this->renderSection('content') ?>
<?php endif; ?>
<script src="<?= base_url('assets/js/app.js') ?>" defer></script>
</body>
</html>
