<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<p class="pt-mb-2"><a href="<?= site_url('courses/' . $course['public_token']) ?>">&larr; <?= esc((string) $course['title']) ?></a></p>
<h1>Discussions<?= $lesson ? ' | ' . esc((string) $lesson['title']) : '' ?></h1>

<div class="pt-card">
    <form method="post" action="<?= site_url('courses/' . $course['public_token'] . '/discussions') ?>" class="pt-form">
        <?= csrf_field() ?>
        <?php if ($lesson): ?>
            <input type="hidden" name="lesson_id" value="<?= (int) $lesson['id'] ?>">
        <?php endif; ?>
        <label class="pt-label">Ask a question or share a thought
            <small>Max 2000 characters</small>
            <textarea class="pt-textarea" name="content" rows="3" maxlength="2000" required></textarea>
        </label>
        <div><button type="submit" class="pt-btn">Post Message</button></div>
    </form>
</div>

<?php foreach ($topPosts as $post): ?>
    <article class="pt-disc-post <?= (int) $post['is_pinned'] === 1 ? 'pt-disc-post--pinned' : '' ?>">
        <div class="pt-between pt-mb-2">
            <strong><?= esc((string) $post['display_name']) ?> <span class="pt-badge pt-badge--navy"><?= esc((string) $post['author_role']) ?></span></strong>
            <span class="pt-row">
                <?php if ((int) $post['is_pinned'] === 1): ?><span class="pt-badge pt-badge--yellow">PINNED</span><?php endif; ?>
                <?php if ((int) $post['is_hidden'] === 1): ?><span class="pt-badge pt-badge--red">HIDDEN</span><?php endif; ?>
                <small class="pt-muted"><?= esc((string) $post['created_at']) ?></small>
            </span>
        </div>
        <p><?= nl2br(esc((string) $post['content'])) ?></p>

        <div class="pt-row pt-mb-4">
            <form method="post" action="<?= site_url('reports') ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="target_type" value="discussion">
                <input type="hidden" name="target_id" value="<?= (int) $post['id'] ?>">
                <input type="hidden" name="reason" value="inappropriate">
                <button type="submit" class="pt-btn pt-btn--sm pt-btn--muted">Report</button>
            </form>
            <?php if ($isOwnerOrAdmin): ?>
                <form method="post" action="<?= site_url('discussions/' . (int) $post['id'] . '/pin') ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="pt-btn pt-btn--sm pt-btn--yellow"><?= (int) $post['is_pinned'] === 1 ? 'Unpin' : 'Pin' ?></button>
                </form>
                <form method="post" action="<?= site_url('discussions/' . (int) $post['id'] . '/hide') ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="pt-btn pt-btn--sm pt-btn--danger"><?= (int) $post['is_hidden'] === 1 ? 'Unhide' : 'Hide' ?></button>
                </form>
            <?php endif; ?>
        </div>

        <?php if (! empty($repliesByParent[$post['id']])): ?>
            <div class="pt-disc-replies pt-mb-4">
                <?php foreach ($repliesByParent[$post['id']] as $reply): ?>
                    <div class="pt-disc-reply">
                        <strong><?= esc((string) $reply['display_name']) ?> (<?= esc((string) $reply['author_role']) ?>)</strong>
                        <small class="pt-muted"><?= esc((string) $reply['created_at']) ?></small>
                        <p class="pt-mt-2"><?= nl2br(esc((string) $reply['content'])) ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= site_url('courses/' . $course['public_token'] . '/discussions') ?>" class="pt-row">
            <?= csrf_field() ?>
            <?php if ($lesson): ?>
                <input type="hidden" name="lesson_id" value="<?= (int) $lesson['id'] ?>">
            <?php endif; ?>
            <input type="hidden" name="parent_id" value="<?= (int) $post['id'] ?>">
            <label class="sr-only" for="reply-<?= (int) $post['id'] ?>">Reply</label>
            <input class="pt-input" id="reply-<?= (int) $post['id'] ?>" type="text" name="content" placeholder="Write a reply..." maxlength="2000" required>
            <button type="submit" class="pt-btn pt-btn--sm pt-btn--navy">Reply</button>
        </form>
    </article>
<?php endforeach; ?>
<?= $this->endSection() ?>
