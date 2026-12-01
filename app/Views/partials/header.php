<?php
$uriPath  = trim(service('uri')->getPath(), '/');
$isTutor  = str_starts_with($uriPath, 'tutor');
$isAdmin  = str_starts_with($uriPath, 'admin');
$userId   = session()->get('user_id');
$userRole = session()->get('user_role');
$tutorSt  = session()->get('tutor_status');

$headerClass = 'pt-header';
$brandLogo   = base_url('assets/logos/logo-main.png');
$brandTitle  = "THE POTTER'S TEENS";
$brandSub    = 'Learn Platform';

if ($isTutor) {
    $headerClass .= ' pt-header--tutor';
    $brandLogo    = base_url('assets/logos/logo-skillup.png');
    $brandTitle   = 'TEEN SKILLUP';
    $brandSub     = 'Tutor Studio';
} elseif ($isAdmin) {
    $headerClass .= ' pt-header--admin';
    $brandTitle   = "THE POTTER'S TEENS";
    $brandSub     = 'Admin Console';
}
?>
<header class="<?= $headerClass ?>">
    <a href="<?= site_url('courses') ?>" class="pt-brand">
        <img src="<?= esc($brandLogo) ?>" alt="<?= esc($brandTitle) ?>" width="40" height="40">
        <div>
            <div class="pt-brand-title"><?= esc($brandTitle) ?></div>
            <div class="pt-brand-sub"><?= esc($brandSub) ?></div>
        </div>
    </a>

    <nav class="pt-nav" id="ptNav" aria-label="Main navigation">
        <?php if ($isAdmin && in_array($userRole, ['admin', 'superadmin'], true)): ?>
            <a href="<?= site_url('admin') ?>" class="<?= $uriPath === 'admin' ? 'active' : '' ?>">Overview</a>
            <a href="<?= site_url('admin/tutors') ?>" class="<?= str_starts_with($uriPath, 'admin/tutors') ? 'active' : '' ?>">Tutors</a>
            <a href="<?= site_url('admin/courses/review') ?>" class="<?= str_starts_with($uriPath, 'admin/courses') ? 'active' : '' ?>">Courses</a>
            <a href="<?= site_url('admin/payments') ?>" class="<?= str_starts_with($uriPath, 'admin/payments') ? 'active' : '' ?>">Payments</a>
            <a href="<?= site_url('admin/payouts') ?>" class="<?= str_starts_with($uriPath, 'admin/payouts') ? 'active' : '' ?>">Payouts</a>
            <a href="<?= site_url('admin/reports') ?>" class="<?= str_starts_with($uriPath, 'admin/reports') ? 'active' : '' ?>">Reports</a>
            <a href="<?= site_url('courses') ?>">Catalog</a>
        <?php elseif ($isTutor && $tutorSt === 'approved'): ?>
            <a href="<?= site_url('tutor') ?>" class="<?= $uriPath === 'tutor' ? 'active' : '' ?>">Home</a>
            <a href="<?= site_url('tutor/courses/create') ?>" class="<?= $uriPath === 'tutor/courses/create' ? 'active' : '' ?>">New Course</a>
            <a href="<?= site_url('tutor/coupons') ?>" class="<?= str_starts_with($uriPath, 'tutor/coupons') ? 'active' : '' ?>">Coupons</a>
            <a href="<?= site_url('tutor/earnings') ?>" class="<?= str_starts_with($uriPath, 'tutor/earnings') ? 'active' : '' ?>">Earnings</a>
            <a href="<?= site_url('dashboard') ?>">Learner View</a>
        <?php else: ?>
            <a href="<?= site_url('courses') ?>" class="<?= ($uriPath === '' || str_starts_with($uriPath, 'courses')) ? 'active' : '' ?>">Courses</a>
            <?php if ($userId): ?>
                <a href="<?= site_url('dashboard') ?>" class="<?= $uriPath === 'dashboard' ? 'active' : '' ?>">Dashboard</a>
                <?php if ($tutorSt === 'approved'): ?>
                    <a href="<?= site_url('tutor') ?>">Tutor Studio</a>
                <?php endif; ?>
                <?php if (in_array($userRole, ['admin', 'superadmin'], true)): ?>
                    <a href="<?= site_url('admin') ?>">Admin</a>
                <?php endif; ?>
            <?php endif; ?>
            <a href="https://thepottersteens.com" rel="noopener">Main Site</a>
        <?php endif; ?>
    </nav>

    <div class="pt-header-right">
        <?php if ($userId): ?>
            <span class="pt-whoami"><?= esc((string) session()->get('user_name')) ?></span>
            <form method="post" action="<?= site_url('logout') ?>">
                <?= csrf_field() ?>
                <button type="submit" class="pt-nav-btn">Sign Out</button>
            </form>
        <?php else: ?>
            <a href="<?= site_url('login') ?>" class="pt-nav-btn">Sign In</a>
            <a href="<?= site_url('signup') ?>" class="pt-nav-btn pt-nav-btn--solid">Sign Up</a>
        <?php endif; ?>
        <button type="button" class="pt-burger" id="ptBurger" aria-label="Toggle navigation" aria-expanded="false">
            <span></span><span></span><span></span>
        </button>
    </div>
</header>
