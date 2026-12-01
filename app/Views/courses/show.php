<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<p class="pt-mb-2"><a href="<?= site_url('courses') ?>">&larr; Back to Courses</a></p>

<article class="pt-card">
    <div class="pt-row pt-mb-2">
        <span class="pt-badge pt-badge--orange"><?= esc((string) ($course['category'] ?: $course['delivery_type'])) ?></span>
        <span class="pt-badge"><?= esc((string) $course['level']) ?></span>
        <?php if (! empty($course['track'])): ?>
            <span class="pt-badge pt-badge--navy"><?= esc((string) $course['track']) ?></span>
        <?php endif; ?>
    </div>
    <h1><?= esc((string) $course['title']) ?></h1>

    <?php if (! empty($course['thumbnail_path'])): ?>
        <img class="pt-course-hero-thumb" loading="lazy" src="<?= site_url('courses/' . $course['public_token'] . '/thumbnail') ?>" alt="<?= esc((string) $course['title']) ?>">
    <?php endif; ?>

    <?php if (! empty($course['description'])): ?>
        <p><?= nl2br(esc((string) $course['description'])) ?></p>
    <?php endif; ?>

    <?php if (! empty($course['outcomes'])): ?>
        <div class="pt-alert pt-alert--info pt-mt-4">
            <strong>What you will learn:</strong>
            <p class="pt-mt-2"><?= nl2br(esc((string) $course['outcomes'])) ?></p>
        </div>
    <?php endif; ?>

    <p class="pt-mt-4"><strong>Price:</strong> <?= (int) $course['price_kobo'] === 0 ? 'Free' : ('NGN ' . number_format(((int) $course['price_kobo']) / 100)) ?></p>

    <?php if ($enrollment && $enrollment['status'] === 'active'): ?>
        <div class="pt-alert pt-alert--success">You are enrolled in this course.</div>
        <div class="pt-row">
            <?php if (! empty($lessons)): ?>
                <a href="<?= site_url('watch/' . $lessons[0]['public_token']) ?>" class="pt-btn">Start / Continue Learning &rarr;</a>
            <?php endif; ?>
            <a href="<?= site_url('courses/' . $course['public_token'] . '/assignments') ?>" class="pt-btn pt-btn--navy">Assignments</a>
            <a href="<?= site_url('courses/' . $course['public_token'] . '/discussions') ?>" class="pt-btn pt-btn--teal">Discussions</a>
        </div>
    <?php elseif ((int) $course['price_kobo'] === 0): ?>
        <?php if (session()->get('user_id')): ?>
            <form method="post" action="<?= site_url('courses/' . $course['public_token'] . '/enrol') ?>">
                <?= csrf_field() ?>
                <button type="submit" class="pt-btn">Enrol for Free &rarr;</button>
            </form>
        <?php else: ?>
            <a href="<?= site_url('login?next=' . rawurlencode('/courses/' . $course['public_token'])) ?>" class="pt-btn">Sign in to Enrol &rarr;</a>
        <?php endif; ?>
    <?php else: ?>
        <?php if (session()->get('user_id')): ?>
            <form method="post" action="<?= site_url('courses/' . $course['public_token'] . '/checkout') ?>" class="pt-form pt-max-sm">
                <?= csrf_field() ?>
                <label class="pt-label">Coupon Code (optional)
                    <input class="pt-input" type="text" name="coupon_code" placeholder="Enter coupon code">
                </label>
                <div>
                    <button type="submit" class="pt-btn">Buy Course &rarr;</button>
                </div>
            </form>
        <?php else: ?>
            <a href="<?= site_url('login?next=' . rawurlencode('/courses/' . $course['public_token'])) ?>" class="pt-btn">Sign in to Buy &rarr;</a>
        <?php endif; ?>
    <?php endif; ?>
</article>

<?php if (! empty($announcements)): ?>
<section class="pt-card" aria-labelledby="announcementsHeading">
    <h2 id="announcementsHeading">Course Announcements</h2>
    <?php foreach ($announcements as $ann): ?>
        <div class="pt-announcement">
            <strong><?= esc((string) $ann['subject']) ?></strong>
            <div class="pt-text-sm pt-muted"><?= esc((string) $ann['created_at']) ?></div>
            <div class="pt-mt-2"><?= $ann['body_html'] ?></div>
        </div>
    <?php endforeach; ?>
</section>
<?php endif; ?>

<section class="pt-card" aria-labelledby="syllabusHeading">
    <h2 id="syllabusHeading">Syllabus (<?= count($lessons) ?> lessons)</h2>
    <?php if (empty($lessons)): ?>
        <p class="pt-muted">No lessons published yet.</p>
    <?php else: ?>
        <div class="pt-lesson-list">
            <?php foreach ($lessons as $idx => $l): ?>
                <div class="pt-lesson-row">
                    <span class="pt-lesson-num"><?= $idx + 1 ?></span>
                    <div class="pt-between">
                        <?php if (($enrollment && $enrollment['status'] === 'active') || (int) $l['is_preview'] === 1): ?>
                            <a href="<?= site_url('watch/' . $l['public_token']) ?>"><?= esc((string) $l['title']) ?></a>
                        <?php else: ?>
                            <strong><?= esc((string) $l['title']) ?></strong>
                        <?php endif; ?>
                        <?php if ((int) $l['is_preview'] === 1): ?>
                            <span class="pt-badge pt-badge--yellow">PREVIEW</span>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?= $this->endSection() ?>
