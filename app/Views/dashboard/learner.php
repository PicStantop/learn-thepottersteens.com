<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="pt-between pt-mb-4">
    <div>
        <div class="pt-badge pt-badge--yellow pt-mb-2">LEARNER DASHBOARD</div>
        <h1>Welcome, <?= esc((string) $user['full_name']) ?></h1>
    </div>
    <a href="<?= site_url('courses') ?>" class="pt-btn pt-btn--teal">Browse Courses</a>
</div>

<?php if (! empty($reviewPayments)): ?>
    <?php foreach ($reviewPayments as $rp): ?>
        <div class="pt-alert pt-alert--warn">
            <strong>Payment Under Review:</strong> Your payment for <strong><?= esc((string) $rp['course_title']) ?></strong>
            (Ref: <?= esc((string) $rp['reference']) ?>) is being verified by our team.
            If this persists for more than 24 hours, please contact support.
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php if ($consent['show_banner']): ?>
    <div class="pt-alert pt-alert--warn">
        <?php if ($consent['in_grace_period']): ?>
            <strong>Guardian Consent Needed:</strong> You have <?= (int) $consent['grace_days_left'] ?> day(s) remaining in your grace period to record parent/guardian consent before purchasing courses or posting in discussions.
        <?php else: ?>
            <strong>Guardian Consent Required:</strong> Your grace period has ended. Please record parent/guardian consent below to purchase courses or post in discussions.
        <?php endif; ?>
        <form method="post" action="<?= site_url('account/guardian-consent') ?>" class="pt-form pt-mt-4 pt-max-sm">
            <?= csrf_field() ?>
            <label class="pt-label">Parent/Guardian Email
                <input class="pt-input" type="email" name="guardian_email" required>
            </label>
            <label class="pt-check">
                <input type="checkbox" name="guardian_consent" value="1" required>
                <span>Parent/guardian consents to this learner's participation.</span>
            </label>
            <button type="submit" class="pt-btn pt-btn--navy">Save Guardian Consent</button>
        </form>
    </div>
<?php endif; ?>

<section class="pt-card" aria-labelledby="enrolledHeading">
    <h2 id="enrolledHeading">My Enrolled Courses (<?= count($enrollments) ?>)</h2>
    <?php if (empty($enrollments)): ?>
        <p class="pt-muted">You are not enrolled in any courses yet. <a href="<?= site_url('courses') ?>">Browse courses</a> to get started.</p>
    <?php else: ?>
        <?php foreach ($enrollments as $e): ?>
            <div class="pt-divider">
                <div class="pt-between">
                    <div>
                        <strong><a href="<?= site_url('courses/' . $e['public_token']) ?>"><?= esc((string) $e['title']) ?></a></strong>
                        <div class="pt-text-sm pt-muted">
                            <?= (int) $e['completed_lessons'] ?> / <?= (int) $e['total_lessons'] ?> lessons completed (<?= (int) $e['progress_pct'] ?>%)
                        </div>
                    </div>
                    <?php if (! empty($e['continue_token'])): ?>
                        <a href="<?= site_url('watch/' . $e['continue_token']) ?>" class="pt-btn pt-btn--sm">Continue Learning &rarr;</a>
                    <?php endif; ?>
                </div>
                <progress class="pt-progress" value="<?= (int) $e['progress_pct'] ?>" max="100" aria-label="<?= esc((string) $e['title']) ?> progress"></progress>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<?php if ($user['tutor_status'] === 'none'): ?>
    <div class="pt-card pt-card--navy pt-between">
        <div>
            <h3>Want to teach on The Potter's Teens?</h3>
            <p class="pt-text-sm">Share practical skills with teens across Nigeria (18+ only).</p>
        </div>
        <a href="<?= site_url('tutor/apply') ?>" class="pt-btn pt-btn--yellow">Apply as a Tutor &rarr;</a>
    </div>
<?php endif; ?>
<?= $this->endSection() ?>
