<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<p class="pt-mb-2"><a href="<?= site_url('tutor') ?>">&larr; Back to Tutor Dashboard</a></p>
<h1>Announcements: <?= esc((string) $course['title']) ?></h1>

<div class="pt-card">
    <h2>Post Announcement (max <?= (int) $maxPerDay ?> per day)</h2>
    <p class="pt-text-sm pt-muted pt-mb-4">Enrolled learners receive this via the platform email queue without exposing their addresses.</p>
    <form method="post" action="<?= site_url('tutor/courses/' . $course['public_token'] . '/announcements') ?>" class="pt-form">
        <?= csrf_field() ?>
        <label class="pt-label">Subject
            <input class="pt-input" type="text" name="subject" required>
        </label>
        <label class="pt-label">Message
            <textarea class="pt-textarea" name="body" rows="4" required></textarea>
        </label>
        <div><button type="submit" class="pt-btn">Publish &amp; Notify Learners</button></div>
    </form>
</div>

<div class="pt-card">
    <h2>Previous Announcements</h2>
    <?php if (empty($announcements)): ?>
        <p class="pt-muted">None posted yet.</p>
    <?php else: ?>
        <?php foreach ($announcements as $a): ?>
            <div class="pt-announcement">
                <strong><?= esc((string) $a['subject']) ?></strong>
                <div class="pt-text-sm pt-muted"><?= esc((string) $a['created_at']) ?> | Emails queued: <?= (int) $a['emails_queued'] ?></div>
                <div class="pt-mt-2"><?= $a['body_html'] ?></div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
