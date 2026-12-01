<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<p class="pt-mb-2"><a href="<?= site_url('admin/courses/review') ?>">&larr; Back to Course Review Queue</a></p>
<h1>Preview: <?= esc((string) $course['title']) ?></h1>

<div class="pt-card">
    <p><strong>Status:</strong> <span class="pt-badge pt-badge--yellow"><?= esc(strtoupper((string) $course['status'])) ?></span></p>
    <p><strong>Tutor:</strong> <?= esc((string) ($tutor['full_name'] ?? 'Platform')) ?></p>
    <p><strong>Price:</strong> <?= (int) $course['price_kobo'] === 0 ? 'Free' : ('NGN ' . number_format(((int) $course['price_kobo']) / 100, 2)) ?></p>
    <p><?= nl2br(esc((string) ($course['description'] ?? ''))) ?></p>
    <?php if (! empty($course['outcomes'])): ?>
        <div class="pt-alert pt-alert--info pt-mt-4">
            <strong>Outcomes:</strong>
            <p class="pt-mt-2"><?= nl2br(esc((string) $course['outcomes'])) ?></p>
        </div>
    <?php endif; ?>
    <h2 class="pt-mt-4">Lessons (<?= count($lessons) ?>)</h2>
    <div class="pt-lesson-list">
        <?php foreach ($lessons as $idx => $l): ?>
            <div class="pt-lesson-row">
                <span class="pt-lesson-num"><?= $idx + 1 ?></span>
                <a href="<?= site_url('watch/' . $l['public_token']) ?>"><?= esc((string) $l['title']) ?></a>
                <span class="pt-badge"><?= esc((string) $l['bunny_status']) ?></span>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?= $this->endSection() ?>
