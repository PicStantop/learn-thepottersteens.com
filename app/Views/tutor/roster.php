<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<p class="pt-mb-2"><a href="<?= site_url('tutor') ?>">&larr; Back to Tutor Dashboard</a></p>
<h1>Student Roster: <?= esc((string) $course['title']) ?></h1>

<div class="pt-card">
    <p class="pt-text-sm pt-muted pt-mb-4">For learner privacy, only first name and last initial are shown.</p>
    <?php if (empty($students)): ?>
        <p class="pt-muted">No active learners enrolled yet.</p>
    <?php else: ?>
        <div class="pt-table-wrap">
            <table class="pt-table">
                <thead>
                    <tr><th>Learner</th><th>Enrolled At</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($students as $s): ?>
                        <tr>
                            <td><strong><?= esc((string) $s['display_name']) ?></strong></td>
                            <td><?= esc((string) $s['enrolled_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
