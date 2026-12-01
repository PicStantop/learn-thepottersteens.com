<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<h1>Tutor Review &amp; Management</h1>

<div class="pt-row pt-mb-4">
    <a href="<?= site_url('admin/tutors') ?>" class="pt-btn pt-btn--sm pt-btn--navy">All</a>
    <a href="<?= site_url('admin/tutors?status=pending') ?>" class="pt-btn pt-btn--sm">Pending</a>
    <a href="<?= site_url('admin/tutors?status=approved') ?>" class="pt-btn pt-btn--sm pt-btn--green">Approved</a>
    <a href="<?= site_url('admin/tutors?status=rejected') ?>" class="pt-btn pt-btn--sm pt-btn--muted">Rejected</a>
    <a href="<?= site_url('admin/tutors?status=suspended') ?>" class="pt-btn pt-btn--sm pt-btn--danger">Suspended</a>
</div>

<?php if (empty($tutors)): ?>
    <div class="pt-card"><p class="pt-muted">No tutors found.</p></div>
<?php else: ?>
    <?php foreach ($tutors as $t): ?>
        <div class="pt-card">
            <div class="pt-between pt-mb-2">
                <div>
                    <strong><?= esc((string) $t['full_name']) ?></strong> (<?= esc((string) $t['email']) ?>)
                </div>
                <span class="pt-badge pt-badge--navy"><?= esc(strtoupper((string) $t['tutor_status'])) ?></span>
            </div>
            <?php if (! empty($t['expertise'])): ?>
                <div class="pt-text-sm"><strong>Expertise:</strong> <?= esc((string) $t['expertise']) ?></div>
            <?php endif; ?>
            <?php if (! empty($t['bio'])): ?>
                <p class="pt-mt-2"><?= nl2br(esc((string) $t['bio'])) ?></p>
            <?php endif; ?>
            <?php if (! empty($t['sample_url'])): ?>
                <div class="pt-text-sm">Sample: <a href="<?= esc((string) $t['sample_url']) ?>" target="_blank" rel="noopener"><?= esc((string) $t['sample_url']) ?></a></div>
            <?php endif; ?>

            <div class="pt-row pt-mt-4">
                <?php if ($t['tutor_status'] !== 'approved'): ?>
                    <form method="post" action="<?= site_url('admin/tutors/' . (int) $t['id'] . '/approve') ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="pt-btn pt-btn--sm pt-btn--green">Approve</button>
                    </form>
                <?php endif; ?>
                <?php if ($t['tutor_status'] === 'pending'): ?>
                    <form method="post" action="<?= site_url('admin/tutors/' . (int) $t['id'] . '/reject') ?>" class="pt-row">
                        <?= csrf_field() ?>
                        <label class="sr-only" for="rej-<?= (int) $t['id'] ?>">Rejection notes</label>
                        <input class="pt-input" id="rej-<?= (int) $t['id'] ?>" type="text" name="notes" placeholder="Rejection notes">
                        <button type="submit" class="pt-btn pt-btn--sm pt-btn--muted">Reject</button>
                    </form>
                <?php endif; ?>
                <?php if ($t['tutor_status'] === 'approved'): ?>
                    <form method="post" action="<?= site_url('admin/tutors/' . (int) $t['id'] . '/suspend') ?>" class="pt-row">
                        <?= csrf_field() ?>
                        <label class="sr-only" for="sus-<?= (int) $t['id'] ?>">Suspension reason</label>
                        <input class="pt-input" id="sus-<?= (int) $t['id'] ?>" type="text" name="notes" placeholder="Suspension reason">
                        <button type="submit" class="pt-btn pt-btn--sm pt-btn--danger">Suspend</button>
                    </form>
                <?php endif; ?>
                <?php if ($t['tutor_status'] === 'suspended'): ?>
                    <form method="post" action="<?= site_url('admin/tutors/' . (int) $t['id'] . '/reinstate') ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="pt-btn pt-btn--sm pt-btn--green">Reinstate</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>
<?= $this->endSection() ?>
