<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<h1>Course Review Queue</h1>

<?php if (empty($courses)): ?>
    <div class="pt-card"><p class="pt-muted">No courses pending review.</p></div>
<?php else: ?>
    <?php foreach ($courses as $c): ?>
        <div class="pt-card">
            <strong><?= esc((string) $c['title']) ?></strong>
            <div class="pt-text-sm pt-muted pt-mt-2">
                Tutor: <?= esc((string) $c['tutor_name']) ?> (<?= esc((string) $c['tutor_email']) ?>)
                | Price: <?= (int) $c['price_kobo'] === 0 ? 'Free' : ('NGN ' . number_format(((int) $c['price_kobo']) / 100, 2)) ?>
            </div>
            <div class="pt-row pt-mt-4">
                <a href="<?= site_url('admin/courses/' . (int) $c['id'] . '/preview') ?>" class="pt-btn pt-btn--sm pt-btn--navy">Preview Course</a>
                <form method="post" action="<?= site_url('admin/courses/' . (int) $c['id'] . '/approve') ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="pt-btn pt-btn--sm pt-btn--green">Approve &amp; Publish</button>
                </form>
                <form method="post" action="<?= site_url('admin/courses/' . (int) $c['id'] . '/reject') ?>" class="pt-row">
                    <?= csrf_field() ?>
                    <label class="sr-only" for="crej-<?= (int) $c['id'] ?>">Rejection reason</label>
                    <input class="pt-input" id="crej-<?= (int) $c['id'] ?>" type="text" name="rejection_reason" placeholder="Rejection reason" required>
                    <button type="submit" class="pt-btn pt-btn--sm pt-btn--danger">Reject</button>
                </form>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<h2>Newly Added Lessons on Published Courses (<?= count($flaggedLessons) ?>)</h2>
<?php if (empty($flaggedLessons)): ?>
    <div class="pt-card"><p class="pt-muted">No newly added lessons pending review.</p></div>
<?php else: ?>
    <?php foreach ($flaggedLessons as $fl): ?>
        <div class="pt-card pt-card--sm pt-between">
            <div>
                <strong><?= esc((string) $fl['title']) ?></strong> in <em><?= esc((string) $fl['course_title']) ?></em>
            </div>
            <form method="post" action="<?= site_url('admin/lessons/' . (int) $fl['id'] . '/approve') ?>">
                <?= csrf_field() ?>
                <button type="submit" class="pt-btn pt-btn--sm pt-btn--green">Mark Reviewed</button>
            </form>
        </div>
    <?php endforeach; ?>
<?php endif; ?>
<?= $this->endSection() ?>
