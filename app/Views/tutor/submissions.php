<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<p class="pt-mb-2"><a href="<?= site_url('tutor/courses/' . $course['public_token'] . '/assignments') ?>">&larr; Back to Assignments</a></p>
<h1>Submissions: <?= esc((string) $assignment['title']) ?></h1>

<?php if (empty($submissions)): ?>
    <div class="pt-card"><p class="pt-muted">No submissions yet.</p></div>
<?php else: ?>
    <?php foreach ($submissions as $s): ?>
        <div class="pt-card">
            <div class="pt-between pt-mb-2">
                <strong><?= esc((string) $s['student_display']) ?></strong>
                <div class="pt-row">
                    <span class="pt-badge pt-badge--teal"><?= esc(strtoupper((string) $s['status'])) ?></span>
                    <?php if ((int) ($s['was_graded_before_resubmit'] ?? 0) === 1): ?>
                        <span class="pt-badge pt-badge--yellow">RESUBMITTED AFTER GRADING</span>
                    <?php endif; ?>
                </div>
            </div>
            <?php if (! empty($s['content'])): ?>
                <p><?= nl2br(esc((string) $s['content'])) ?></p>
            <?php endif; ?>
            <?php if (! empty($s['file_url'])): ?>
                <p>Link: <a href="<?= esc((string) $s['file_url']) ?>" target="_blank" rel="noopener"><?= esc((string) $s['file_url']) ?></a></p>
            <?php endif; ?>
            <?php if (! empty($s['file_path'])): ?>
                <p><a href="<?= site_url('submissions/' . (int) $s['id'] . '/download') ?>">Download File (<?= esc((string) $s['file_original_name']) ?>)</a></p>
            <?php endif; ?>

            <form method="post" action="<?= site_url('tutor/submissions/' . (int) $s['id'] . '/grade') ?>" class="pt-row pt-mt-4">
                <?= csrf_field() ?>
                <label class="sr-only" for="score-<?= (int) $s['id'] ?>">Score</label>
                <input class="pt-input" id="score-<?= (int) $s['id'] ?>" type="number" name="score" min="0" max="<?= (int) $assignment['max_score'] ?>" value="<?= esc((string) ($s['score'] ?? '')) ?>" placeholder="Score (0-<?= (int) $assignment['max_score'] ?>)" required>
                <label class="sr-only" for="fb-<?= (int) $s['id'] ?>">Feedback</label>
                <input class="pt-input" id="fb-<?= (int) $s['id'] ?>" type="text" name="feedback" value="<?= esc((string) ($s['feedback'] ?? '')) ?>" placeholder="Feedback for learner">
                <button type="submit" class="pt-btn pt-btn--sm">Save Grade</button>
            </form>
        </div>
    <?php endforeach; ?>
<?php endif; ?>
<?= $this->endSection() ?>
