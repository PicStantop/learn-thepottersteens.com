<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="pt-between pt-mb-4">
    <div>
        <div class="pt-badge pt-badge--orange pt-mb-2">TUTOR STUDIO</div>
        <h1>Tutor Dashboard</h1>
    </div>
    <div class="pt-row">
        <a href="<?= site_url('tutor/courses/create') ?>" class="pt-btn">+ Create Course</a>
        <a href="<?= site_url('tutor/coupons') ?>" class="pt-btn pt-btn--navy">My Coupons</a>
        <a href="<?= site_url('tutor/earnings') ?>" class="pt-btn pt-btn--green">Earnings Ledger</a>
    </div>
</div>

<div class="pt-stats-row">
    <div class="pt-stat-card">
        <div class="pt-stat-num"><?= (int) $totalEnrolled ?></div>
        <div class="pt-stat-label">Enrolled</div>
    </div>
    <div class="pt-stat-card">
        <div class="pt-stat-num"><?= (int) $activeLearners ?></div>
        <div class="pt-stat-label">Active Learners</div>
    </div>
    <div class="pt-stat-card">
        <div class="pt-stat-num"><?= (int) $avgCompletion ?>%</div>
        <div class="pt-stat-label">Avg Completion</div>
    </div>
    <div class="pt-stat-card">
        <div class="pt-stat-num"><?= (int) $pendingGrading ?></div>
        <div class="pt-stat-label">Pending Grading</div>
    </div>
</div>

<div class="pt-card pt-card--sm pt-between">
    <strong>Earnings Summary</strong>
    <div class="pt-row">
        <span class="pt-badge">Held: NGN <?= number_format($earnings['held'] / 100, 2) ?></span>
        <span class="pt-badge pt-badge--teal">Payable: NGN <?= number_format($earnings['payable'] / 100, 2) ?></span>
        <span class="pt-badge pt-badge--green">Paid: NGN <?= number_format($earnings['paid'] / 100, 2) ?></span>
    </div>
</div>

<section class="pt-card" aria-labelledby="tutorCoursesHeading">
    <h2 id="tutorCoursesHeading">My Courses (<?= count($courses) ?>)</h2>
    <?php if (empty($courses)): ?>
        <p class="pt-muted">You have not created any courses yet.</p>
    <?php else: ?>
        <?php foreach ($courses as $c): ?>
            <div class="pt-divider">
                <div class="pt-between">
                    <div>
                        <strong><?= esc((string) $c['title']) ?></strong>
                        <span class="pt-badge pt-badge--yellow"><?= esc(strtoupper((string) $c['status'])) ?></span>
                        <div class="pt-text-sm pt-muted pt-mt-2">
                            Price: <?= (int) $c['price_kobo'] === 0 ? 'Free' : ('NGN ' . number_format(((int) $c['price_kobo']) / 100, 2)) ?>
                            | Enrolled: <?= (int) ($c['enrolled_count'] ?? 0) ?>
                        </div>
                        <?php if ($c['status'] === 'rejected' && ! empty($c['rejection_reason'])): ?>
                            <div class="pt-alert pt-alert--warn pt-mt-2">Rejection reason: <?= esc((string) $c['rejection_reason']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="pt-row">
                        <a href="<?= site_url('tutor/courses/' . $c['public_token'] . '/edit') ?>" class="pt-btn pt-btn--sm">Edit</a>
                        <a href="<?= site_url('tutor/courses/' . $c['public_token'] . '/lessons') ?>" class="pt-btn pt-btn--sm pt-btn--navy">Lessons</a>
                        <a href="<?= site_url('tutor/courses/' . $c['public_token'] . '/assignments') ?>" class="pt-btn pt-btn--sm pt-btn--teal">Assignments</a>
                        <a href="<?= site_url('tutor/courses/' . $c['public_token'] . '/roster') ?>" class="pt-btn pt-btn--sm pt-btn--white">Roster</a>
                        <a href="<?= site_url('tutor/courses/' . $c['public_token'] . '/announcements') ?>" class="pt-btn pt-btn--sm pt-btn--yellow">Announcements</a>
                        <?php if (in_array($c['status'], ['draft', 'rejected', 'unpublished'], true)): ?>
                            <form method="post" action="<?= site_url('tutor/courses/' . $c['public_token'] . '/submit-review') ?>">
                                <?= csrf_field() ?>
                                <button type="submit" class="pt-btn pt-btn--sm pt-btn--green">Submit for Review</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>
<?= $this->endSection() ?>
