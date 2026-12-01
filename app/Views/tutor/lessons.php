<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<p class="pt-mb-2"><a href="<?= site_url('tutor') ?>">&larr; Back to Tutor Dashboard</a></p>
<h1>Lessons: <?= esc((string) $course['title']) ?></h1>

<div class="pt-card">
    <h2>Add Lesson (<?= count($lessons) ?> / <?= (int) $maxLessons ?>)</h2>
    <form method="post" action="<?= site_url('tutor/courses/' . $course['public_token'] . '/lessons') ?>" class="pt-form">
        <?= csrf_field() ?>
        <label class="pt-label">Lesson Title
            <input class="pt-input" type="text" name="title" required>
        </label>
        <label class="pt-label">Description
            <textarea class="pt-textarea" name="description" rows="2"></textarea>
        </label>
        <div class="pt-row">
            <label class="pt-check">
                <input type="checkbox" name="is_published" value="1" checked>
                <span>Published</span>
            </label>
            <label class="pt-check">
                <input type="checkbox" name="is_preview" value="1">
                <span>Free Preview</span>
            </label>
        </div>
        <div><button type="submit" class="pt-btn">Add Lesson</button></div>
    </form>
</div>

<div class="pt-card">
    <h2>Course Lessons</h2>
    <?php if (empty($lessons)): ?>
        <p class="pt-muted">No lessons yet.</p>
    <?php else: ?>
        <?php foreach ($lessons as $l): ?>
            <div class="pt-divider">
                <div class="pt-between">
                    <div>
                        <strong>#<?= (int) $l['order_index'] ?> <?= esc((string) $l['title']) ?></strong>
                        <div class="pt-text-sm pt-muted pt-mt-2">
                            Video: <?= esc((string) ($l['bunny_video_id'] ?: 'none')) ?> (<?= esc((string) $l['bunny_status']) ?>)
                            | <?= (int) $l['is_published'] === 1 ? 'Published' : 'Hidden' ?>
                            <?= (int) $l['is_preview'] === 1 ? '| Preview' : '' ?>
                            <?= (int) ($l['needs_review'] ?? 0) === 1 ? '| Queued for Review' : '' ?>
                        </div>
                    </div>
                    <div class="pt-row">
                        <form method="post" action="<?= site_url('tutor/courses/' . $course['public_token'] . '/lessons/' . (int) $l['id'] . '/toggle-publish') ?>">
                            <?= csrf_field() ?>
                            <button type="submit" class="pt-btn pt-btn--sm"><?= (int) $l['is_published'] === 1 ? 'Unpublish' : 'Publish' ?></button>
                        </form>
                        <form method="post" action="<?= site_url('tutor/courses/' . $course['public_token'] . '/lessons/' . (int) $l['id'] . '/toggle-preview') ?>">
                            <?= csrf_field() ?>
                            <button type="submit" class="pt-btn pt-btn--sm pt-btn--navy"><?= (int) $l['is_preview'] === 1 ? 'Remove Preview' : 'Make Preview' ?></button>
                        </form>
                        <form method="post" action="<?= site_url('tutor/courses/' . $course['public_token'] . '/lessons/' . (int) $l['id'] . '/delete') ?>">
                            <?= csrf_field() ?>
                            <button type="submit" class="pt-btn pt-btn--sm pt-btn--danger">Delete</button>
                        </form>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
