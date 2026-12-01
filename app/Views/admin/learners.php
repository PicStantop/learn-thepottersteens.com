<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<h1>Learners</h1>

<form method="get" action="<?= site_url('admin/learners') ?>" class="pt-row pt-mb-4 pt-max-sm">
    <label class="sr-only" for="learnerSearch">Search name or email</label>
    <input class="pt-input" id="learnerSearch" type="text" name="q" value="<?= esc((string) $q) ?>" placeholder="Search name or email">
    <button type="submit" class="pt-btn pt-btn--navy">Search</button>
</form>

<div class="pt-card">
    <?php if (empty($learners)): ?>
        <p class="pt-muted">No learners found.</p>
    <?php else: ?>
        <?php foreach ($learners as $l): ?>
            <div class="pt-divider pt-between">
                <div>
                    <strong><?= esc((string) $l['full_name']) ?></strong> (<?= esc((string) $l['email']) ?>)
                    <span class="pt-badge <?= (int) $l['is_active'] === 1 ? 'pt-badge--green' : 'pt-badge--red' ?>">
                        <?= (int) $l['is_active'] === 1 ? 'Active' : 'Deactivated' ?>
                    </span>
                </div>
                <form method="post" action="<?= site_url('admin/learners/' . (int) $l['id'] . '/toggle-active') ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="pt-btn pt-btn--sm <?= (int) $l['is_active'] === 1 ? 'pt-btn--danger' : 'pt-btn--green' ?>">
                        <?= (int) $l['is_active'] === 1 ? 'Deactivate' : 'Activate' ?>
                    </button>
                </form>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
