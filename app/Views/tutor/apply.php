<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="pt-card pt-max-md">
    <div class="pt-badge pt-badge--orange pt-mb-2">TUTOR APPLICATION</div>
    <h1>Apply to Teach</h1>
    <?php if ($application && $user['tutor_status'] === 'pending'): ?>
        <div class="pt-alert pt-alert--warn">Your tutor application is currently under review.</div>
    <?php elseif ($user['tutor_status'] === 'approved'): ?>
        <div class="pt-alert pt-alert--success">You are an approved tutor. <a href="<?= site_url('tutor') ?>">Go to Tutor Studio</a></div>
    <?php else: ?>
        <form method="post" action="<?= site_url('tutor/apply') ?>" class="pt-form">
            <?= csrf_field() ?>
            <label class="pt-label">Date of Birth
                <small>Must be 18 or older</small>
                <input class="pt-input" type="date" name="dob" value="<?= esc((string) ($user['dob'] ?? old('dob'))) ?>" required>
            </label>
            <label class="pt-label">Area of Expertise
                <input class="pt-input" type="text" name="expertise" value="<?= esc((string) old('expertise')) ?>" required>
            </label>
            <label class="pt-label">Bio
                <small>Minimum 20 characters</small>
                <textarea class="pt-textarea" name="bio" rows="4" required><?= esc((string) old('bio')) ?></textarea>
            </label>
            <label class="pt-label">Sample Work URL (optional)
                <input class="pt-input" type="url" name="sample_url" value="<?= esc((string) old('sample_url')) ?>">
            </label>
            <div>
                <button type="submit" class="pt-btn">Submit Application &rarr;</button>
            </div>
        </form>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
