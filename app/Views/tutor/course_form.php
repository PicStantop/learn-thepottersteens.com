<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<p class="pt-mb-2"><a href="<?= site_url('tutor') ?>">&larr; Back to Tutor Dashboard</a></p>
<h1><?= $course ? 'Edit Course: ' . esc((string) $course['title']) : 'Create Course' ?></h1>

<form method="post" enctype="multipart/form-data" action="<?= $course ? site_url('tutor/courses/' . $course['public_token'] . '/update') : site_url('tutor/courses') ?>" class="pt-card pt-form pt-max-md">
    <?= csrf_field() ?>
    <label class="pt-label">Title
        <input class="pt-input" type="text" name="title" value="<?= esc((string) old('title', $course['title'] ?? '')) ?>" required>
    </label>
    <label class="pt-label">Description
        <textarea class="pt-textarea" name="description" rows="4"><?= esc((string) old('description', $course['description'] ?? '')) ?></textarea>
    </label>
    <label class="pt-label">Learning Outcomes
        <textarea class="pt-textarea" name="outcomes" rows="3"><?= esc((string) old('outcomes', $course['outcomes'] ?? '')) ?></textarea>
    </label>
    <div class="pt-grid--3">
        <label class="pt-label">Category
            <input class="pt-input" type="text" name="category" value="<?= esc((string) old('category', $course['category'] ?? '')) ?>" placeholder="e.g. Coding">
        </label>
        <label class="pt-label">Track
            <input class="pt-input" type="text" name="track" value="<?= esc((string) old('track', $course['track'] ?? '')) ?>" placeholder="e.g. web">
        </label>
        <label class="pt-label">Level
            <select class="pt-select" name="level">
                <?php $lvl = old('level', $course['level'] ?? 'beginner'); ?>
                <option value="beginner" <?= $lvl === 'beginner' ? 'selected' : '' ?>>Beginner</option>
                <option value="intermediate" <?= $lvl === 'intermediate' ? 'selected' : '' ?>>Intermediate</option>
                <option value="advanced" <?= $lvl === 'advanced' ? 'selected' : '' ?>>Advanced</option>
            </select>
        </label>
    </div>
    <label class="pt-label">Price in Naira (0 for free)
        <input class="pt-input" type="number" name="price_naira" min="0" step="1" value="<?= esc((string) old('price_naira', isset($course['price_kobo']) ? (int) ($course['price_kobo'] / 100) : 0)) ?>" required>
    </label>
    <label class="pt-label">Thumbnail (JPG or PNG, max 2 MB)
        <input class="pt-input" type="file" name="thumbnail" accept="image/jpeg,image/png">
    </label>
    <?php if ($course && ! empty($course['thumbnail_path'])): ?>
        <img class="pt-course-hero-thumb" loading="lazy" src="<?= site_url('courses/' . $course['public_token'] . '/thumbnail') ?>" alt="Current thumbnail">
    <?php endif; ?>
    <?php if ($course && $course['status'] === 'published'): ?>
        <div class="pt-alert pt-alert--warn">Note: Material edits to a published course will return it to admin review.</div>
    <?php endif; ?>
    <div>
        <button type="submit" class="pt-btn"><?= $course ? 'Save Changes' : 'Create Draft' ?></button>
    </div>
</form>
<?= $this->endSection() ?>
