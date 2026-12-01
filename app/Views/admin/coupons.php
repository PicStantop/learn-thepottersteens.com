<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<h1>Platform Coupons</h1>

<div class="pt-card">
    <h2>Create Platform Coupon (all courses)</h2>
    <form method="post" action="<?= site_url('admin/coupons') ?>" class="pt-form">
        <?= csrf_field() ?>
        <div class="pt-grid--3">
            <label class="pt-label">Code
                <input class="pt-input" type="text" name="code" required>
            </label>
            <label class="pt-label">Type
                <select class="pt-select" name="discount_type">
                    <option value="percent">Percent (%)</option>
                    <option value="flat">Flat (NGN)</option>
                </select>
            </label>
            <label class="pt-label">Value (% or NGN)
                <input class="pt-input" type="number" name="discount_value" min="1" required>
            </label>
        </div>
        <div class="pt-grid--2">
            <label class="pt-label">Expires On (optional)
                <input class="pt-input" type="date" name="expires_at">
            </label>
            <label class="pt-label">Max Uses (optional)
                <input class="pt-input" type="number" name="max_uses" min="1">
            </label>
        </div>
        <div><button type="submit" class="pt-btn">Create Coupon</button></div>
    </form>
</div>

<div class="pt-card">
    <h2>All Coupons</h2>
    <?php foreach ($coupons as $cp): ?>
        <div class="pt-divider pt-between">
            <div>
                <strong><?= esc((string) $cp['code']) ?></strong>
                (<?= $cp['discount_type'] === 'percent' ? ((int) $cp['discount_value'] . '%') : ('NGN ' . number_format(((int) $cp['discount_value']) / 100)) ?>)
                | Uses: <?= (int) $cp['uses_count'] ?> / <?= $cp['max_uses'] ?? 'unlimited' ?>
                | <span class="pt-badge <?= (int) $cp['is_active'] === 1 ? 'pt-badge--green' : 'pt-badge--red' ?>"><?= (int) $cp['is_active'] === 1 ? 'Active' : 'Inactive' ?></span>
            </div>
            <form method="post" action="<?= site_url('admin/coupons/' . (int) $cp['id'] . '/toggle') ?>">
                <?= csrf_field() ?>
                <button type="submit" class="pt-btn pt-btn--sm pt-btn--navy"><?= (int) $cp['is_active'] === 1 ? 'Disable' : 'Enable' ?></button>
            </form>
        </div>
    <?php endforeach; ?>
</div>
<?= $this->endSection() ?>
