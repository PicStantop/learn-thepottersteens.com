<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<p class="pt-mb-2"><a href="<?= site_url('tutor') ?>">&larr; Back to Tutor Dashboard</a></p>
<h1>My Course Coupons</h1>

<div class="pt-card">
    <h2>Create Coupon (own courses only, max <?= (int) $maxPct ?>% discount<?= $reqExpiry ? ', expiry required' : '' ?>)</h2>
    <form method="post" action="<?= site_url('tutor/coupons') ?>" class="pt-form">
        <?= csrf_field() ?>
        <div class="pt-grid--3">
            <label class="pt-label">Course
                <select class="pt-select" name="course_id" required>
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= (int) $c['id'] ?>"><?= esc((string) $c['title']) ?> (NGN <?= number_format(((int) $c['price_kobo']) / 100) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="pt-label">Code
                <input class="pt-input" type="text" name="code" placeholder="SAVE20" required>
            </label>
            <label class="pt-label">Discount Type
                <select class="pt-select" name="discount_type">
                    <option value="percent">Percent (%)</option>
                    <option value="flat">Flat (NGN)</option>
                </select>
            </label>
        </div>
        <div class="pt-grid--3">
            <label class="pt-label">Value (% or NGN)
                <input class="pt-input" type="number" name="discount_value" min="1" required>
            </label>
            <label class="pt-label">Expires On
                <input class="pt-input" type="date" name="expires_at" <?= $reqExpiry ? 'required' : '' ?>>
            </label>
            <label class="pt-label">Max Uses (optional)
                <input class="pt-input" type="number" name="max_uses" min="1">
            </label>
        </div>
        <div><button type="submit" class="pt-btn">Create Coupon</button></div>
    </form>
</div>

<div class="pt-card">
    <h2>My Coupons</h2>
    <?php if (empty($coupons)): ?>
        <p class="pt-muted">No coupons created yet.</p>
    <?php else: ?>
        <?php foreach ($coupons as $cp): ?>
            <div class="pt-divider pt-between">
                <div>
                    <strong><?= esc((string) $cp['code']) ?></strong> - <?= esc((string) $cp['course_title']) ?>
                    (<?= $cp['discount_type'] === 'percent' ? ((int) $cp['discount_value'] . '%') : ('NGN ' . number_format(((int) $cp['discount_value']) / 100)) ?>)
                    | Uses: <?= (int) $cp['uses_count'] ?> / <?= $cp['max_uses'] ?? 'unlimited' ?>
                    | <span class="pt-badge <?= (int) $cp['is_active'] === 1 ? 'pt-badge--green' : 'pt-badge--red' ?>"><?= (int) $cp['is_active'] === 1 ? 'Active' : 'Inactive' ?></span>
                </div>
                <form method="post" action="<?= site_url('tutor/coupons/' . (int) $cp['id'] . '/toggle') ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="pt-btn pt-btn--sm pt-btn--navy"><?= (int) $cp['is_active'] === 1 ? 'Disable' : 'Enable' ?></button>
                </form>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
