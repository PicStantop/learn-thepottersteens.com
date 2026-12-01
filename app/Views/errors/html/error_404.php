<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= lang('Errors.pageNotFound') ?> | The Potter's Teens</title>
    <link rel="icon" type="image/png" href="<?= base_url('assets/logos/logo-main.png') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bangers&family=Nunito:wght@400;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= base_url('assets/css/tokens.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/base.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/components.css') ?>">
</head>
<body class="pt-auth-body">
    <main class="pt-err-card">
        <div class="pt-err-code">404</div>
        <h1>Page Not Found</h1>
        <p class="pt-mt-2">
            <?php if (ENVIRONMENT !== 'production') : ?>
                <?= nl2br(esc($message)) ?>
            <?php else : ?>
                <?= lang('Errors.sorryCannotFind') ?>
            <?php endif; ?>
        </p>
        <div class="pt-row pt-row--center pt-mt-4">
            <a href="<?= site_url('courses') ?>" class="pt-btn pt-btn--yellow">Browse Courses</a>
            <a href="https://thepottersteens.com" class="pt-btn pt-btn--white" rel="noopener">Main Site</a>
        </div>
    </main>
</body>
</html>
