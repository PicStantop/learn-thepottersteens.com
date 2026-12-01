<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<p class="pt-mb-2"><a href="<?= site_url('tutor') ?>">&larr; Back to Tutor Dashboard</a></p>
<h1>Assignments: <?= esc((string) $course['title']) ?></h1>

<div class="pt-card">
    <h2>Create Assignment</h2>
    <form method="post" action="<?= site_url('tutor/courses/' . $course['public_token'] . '/assignments') ?>" class="pt-form">
        <?= csrf_field() ?>
        <label class="pt-label">Title
            <input class="pt-input" type="text" name="title" required>
        </label>
        <label class="pt-label">Description
            <textarea class="pt-textarea" name="description" rows="2"></textarea>
        </label>
        <div class="pt-grid--4">
            <label class="pt-label">Linked Lesson
                <select class="pt-select" name="lesson_id">
                    <option value="">Course-wide</option>
                    <?php foreach ($lessons as $l): ?>
                        <option value="<?= (int) $l['id'] ?>"><?= esc((string) $l['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="pt-label">Due Date
                <input class="pt-input" type="datetime-local" name="due_date">
            </label>
            <label class="pt-label">Max Score
                <input class="pt-input" type="number" name="max_score" value="100" min="1">
            </label>
            <label class="pt-label">Late Submissions
                <select class="pt-select" name="accept_late">
                    <option value="">Default (allowed, flagged)</option>
                    <option value="1">Allow late (flagged)</option>
                    <option value="0">Reject after due date</option>
                </select>
            </label>
        </div>
        <div><button type="submit" class="pt-btn">Create Assignment</button></div>
    </form>
</div>

<div class="pt-card">
    <h2>Existing Assignments</h2>
    <?php if (empty($assignments)): ?>
        <p class="pt-muted">No assignments yet.</p>
    <?php else: ?>
        <?php foreach ($assignments as $a): ?>
            <div class="pt-divider pt-between">
                <div>
                    <strong><?= esc((string) $a['title']) ?></strong>
                    <div class="pt-text-sm pt-muted">
                        Submissions: <?= (int) $a['total_submissions'] ?> | Pending grading: <?= (int) $a['pending_count'] ?>
                        | Max score: <?= (int) $a['max_score'] ?>
                    </div>
                </div>
                <a href="<?= site_url('tutor/assignments/' . (int) $a['id'] . '/submissions') ?>" class="pt-btn pt-btn--sm pt-btn--navy">View &amp; Grade</a>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
