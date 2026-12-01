<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<p class="pt-mb-2"><a href="<?= site_url('courses/' . $course['public_token']) ?>">&larr; <?= esc((string) $course['title']) ?></a></p>
<h1>Assignments</h1>

<?php if (empty($assignments)): ?>
    <div class="pt-card"><p class="pt-muted">No assignments posted yet.</p></div>
<?php else: ?>
    <?php foreach ($assignments as $a): ?>
        <?php
            $status = $a['sub_id'] ? ($a['sub_status'] === 'graded' ? 'graded' : 'submitted') : 'pending';
            $isLate = $a['sub_id'] && ! empty($a['due_date']) && strtotime((string) $a['submitted_at']) > strtotime((string) $a['due_date']);
            $badgeClass = $status === 'graded' ? 'pt-badge--green' : ($status === 'submitted' ? 'pt-badge--teal' : 'pt-badge--orange');
        ?>
        <article class="pt-card">
            <div class="pt-between pt-mb-2">
                <h2><?= esc((string) $a['title']) ?></h2>
                <span class="pt-badge <?= $badgeClass ?>"><?= strtoupper(esc($status)) ?><?= $isLate ? ' (LATE)' : '' ?></span>
            </div>

            <?php if (! empty($a['lesson_title'])): ?>
                <div class="pt-text-sm pt-muted pt-mb-2">Lesson: <?= esc((string) $a['lesson_title']) ?></div>
            <?php endif; ?>
            <?php if (! empty($a['due_date'])): ?>
                <div class="pt-text-sm pt-mb-2"><strong>Due:</strong> <?= esc((string) $a['due_date']) ?> | <strong>Max score:</strong> <?= (int) $a['max_score'] ?></div>
            <?php endif; ?>
            <?php if (! empty($a['description'])): ?>
                <p><?= nl2br(esc((string) $a['description'])) ?></p>
            <?php endif; ?>

            <?php if ($status === 'graded'): ?>
                <div class="pt-alert pt-alert--success">
                    <strong>Score: <?= (int) $a['score'] ?> / <?= (int) $a['max_score'] ?></strong>
                    <?php if (! empty($a['feedback'])): ?>
                        <div class="pt-mt-2">Feedback: <?= nl2br(esc((string) $a['feedback'])) ?></div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if ($a['sub_id']): ?>
                <div class="pt-alert pt-alert--info">
                    Submitted at <?= esc((string) $a['submitted_at']) ?>.
                    <?php if (! empty($a['file_path'])): ?>
                        <a href="<?= site_url('submissions/' . (int) $a['sub_id'] . '/download') ?>">Download uploaded file (<?= esc((string) $a['file_original_name']) ?>)</a>
                    <?php endif; ?>
                    <?php if (! empty($a['file_url'])): ?>
                        <a href="<?= esc((string) $a['file_url']) ?>" target="_blank" rel="noopener">Submitted Link</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= site_url('assignments/' . (int) $a['id'] . '/submit') ?>" enctype="multipart/form-data" class="pt-form pt-mt-4">
                <?= csrf_field() ?>
                <label class="pt-label">Written Response
                    <textarea class="pt-textarea" name="content" rows="3"><?= esc((string) ($a['sub_content'] ?? '')) ?></textarea>
                </label>
                <label class="pt-label">File Upload
                    <small>Max 10 MB: pdf, doc, docx, jpg, png, zip, txt</small>
                    <input class="pt-input" type="file" name="file">
                </label>
                <label class="pt-label">Or Link (http/https)
                    <input class="pt-input" type="url" name="file_url" value="<?= esc((string) ($a['file_url'] ?? '')) ?>">
                </label>
                <div>
                    <button type="submit" class="pt-btn"><?= $a['sub_id'] ? 'Resubmit Assignment' : 'Submit Assignment' ?></button>
                </div>
            </form>
        </article>
    <?php endforeach; ?>
<?php endif; ?>
<?= $this->endSection() ?>
