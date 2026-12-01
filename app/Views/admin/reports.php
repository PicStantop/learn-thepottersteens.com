<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<h1>Moderation Reports Queue</h1>

<?php if (empty($reports)): ?>
    <div class="pt-card"><p class="pt-muted">No reports found.</p></div>
<?php else: ?>
    <?php foreach ($reports as $r): ?>
        <div class="pt-card">
            <div class="pt-between pt-mb-2">
                <strong><?= esc(strtoupper((string) $r['target_type'])) ?> #<?= (int) $r['target_id'] ?></strong>
                <span class="pt-badge pt-badge--navy"><?= esc(strtoupper((string) $r['status'])) ?></span>
            </div>
            <div class="pt-text-sm">Reporter: <?= esc((string) $r['reporter_name']) ?> | Reason: <strong><?= esc((string) $r['reason']) ?></strong></div>
            <?php if (! empty($r['details'])): ?>
                <p class="pt-mt-2">Details: <?= esc((string) $r['details']) ?></p>
            <?php endif; ?>
            <?php if ($r['target_type'] === 'discussion' && $r['discussion_content'] !== null): ?>
                <div class="pt-disc-reply pt-mt-2 pt-mb-2">
                    <?= esc((string) $r['discussion_content']) ?>
                    <?php if ((int) $r['discussion_hidden'] === 1): ?>
                        <span class="pt-badge pt-badge--red">HIDDEN</span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="pt-row pt-mt-4">
                <?php if ($r['target_type'] === 'discussion' && $r['discussion_content'] !== null): ?>
                    <form method="post" action="<?= site_url('admin/reports/' . (int) $r['id'] . '/' . ((int) $r['discussion_hidden'] === 1 ? 'unhide' : 'hide')) ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="pt-btn pt-btn--sm pt-btn--navy">
                            <?= (int) $r['discussion_hidden'] === 1 ? 'Unhide Post' : 'Hide Post' ?>
                        </button>
                    </form>
                <?php endif; ?>
                <?php if ($r['status'] === 'open'): ?>
                    <form method="post" action="<?= site_url('admin/reports/' . (int) $r['id'] . '/resolve') ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="status" value="resolved">
                        <button type="submit" class="pt-btn pt-btn--sm pt-btn--green">Resolve</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>
<?= $this->endSection() ?>
