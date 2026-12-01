<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="pt-between pt-mb-4">
    <div>
        <div class="pt-badge pt-badge--yellow pt-mb-2">COURSE CATALOG</div>
        <h1>Explore Courses</h1>
    </div>
</div>

<form method="get" action="<?= site_url('courses') ?>" class="pt-card pt-filter-bar">
    <label class="pt-label">Search
        <input class="pt-input" type="text" name="q" value="<?= esc((string) $filters['q']) ?>" placeholder="Title or keyword">
    </label>
    <label class="pt-label">Category
        <input class="pt-input" type="text" name="category" value="<?= esc((string) $filters['category']) ?>" placeholder="e.g. Robotics">
    </label>
    <label class="pt-label">Level
        <select class="pt-select" name="level">
            <option value="">All levels</option>
            <option value="beginner" <?= $filters['level'] === 'beginner' ? 'selected' : '' ?>>Beginner</option>
            <option value="intermediate" <?= $filters['level'] === 'intermediate' ? 'selected' : '' ?>>Intermediate</option>
            <option value="advanced" <?= $filters['level'] === 'advanced' ? 'selected' : '' ?>>Advanced</option>
        </select>
    </label>
    <label class="pt-label">Track
        <input class="pt-input" type="text" name="track" value="<?= esc((string) $filters['track']) ?>" placeholder="e.g. Creative Design">
    </label>
    <button type="submit" class="pt-btn pt-btn--navy">Filter</button>
</form>

<?php if (empty($courses)): ?>
    <div class="pt-card"><p class="pt-muted">No published courses match your filters.</p></div>
<?php else: ?>
    <div class="pt-grid">
        <?php foreach ($courses as $c): ?>
            <article class="pt-card pt-card--flush pt-card--interactive">
                <?php if (! empty($c['thumbnail_path'])): ?>
                    <img class="pt-course-thumb" loading="lazy" src="<?= site_url('courses/' . $c['public_token'] . '/thumbnail') ?>" alt="<?= esc((string) $c['title']) ?>">
                <?php endif; ?>
                <div class="pt-card--sm pt-stack">
                    <div>
                        <span class="pt-badge pt-badge--orange"><?= esc((string) ($c['category'] ?: $c['level'])) ?></span>
                        <span class="pt-badge"><?= esc((string) $c['level']) ?></span>
                    </div>
                    <h2>
                        <a href="<?= site_url('courses/' . $c['public_token']) ?>"><?= esc((string) $c['title']) ?></a>
                    </h2>
                    <p class="pt-text-sm pt-muted"><?= esc(mb_strimwidth((string) ($c['description'] ?? ''), 0, 110, '...')) ?></p>
                    <div class="pt-between pt-mt-2">
                        <strong><?= (int) $c['price_kobo'] === 0 ? 'Free' : ('NGN ' . number_format(((int) $c['price_kobo']) / 100)) ?></strong>
                        <a href="<?= site_url('courses/' . $c['public_token']) ?>" class="pt-btn pt-btn--sm">View Course &rarr;</a>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <div class="pt-pager"><?= $pager->links() ?></div>
<?php endif; ?>
<?= $this->endSection() ?>
