<?php $this->setData(['mainClass' => 'pt-main--wide']); ?>
<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<p class="pt-mb-2"><a href="<?= site_url('courses/' . $course['public_token']) ?>">&larr; <?= esc((string) $course['title']) ?></a></p>
<h1><?= esc((string) $lesson['title']) ?></h1>

<div class="pt-watch-grid">
    <div>
        <div class="pt-card pt-card--flush pt-mb-4">
            <?php if ($embedUrl !== null): ?>
                <div class="pt-video-wrap">
                    <iframe src="<?= esc($embedUrl) ?>" loading="lazy"
                            title="<?= esc((string) $lesson['title']) ?>"
                            allow="accelerometer;gyroscope;autoplay;encrypted-media;picture-in-picture;"
                            allowfullscreen="true"></iframe>
                </div>
            <?php elseif ($lesson['bunny_status'] === 'processing'): ?>
                <div class="pt-video-placeholder">Video is processing. Please check back shortly.</div>
            <?php else: ?>
                <div class="pt-video-placeholder">Video not yet available.</div>
            <?php endif; ?>
        </div>

        <?php if (! empty($lesson['description'])): ?>
            <div class="pt-card pt-card--sm">
                <h2>Lesson Notes</h2>
                <p><?= nl2br(esc((string) $lesson['description'])) ?></p>
            </div>
        <?php endif; ?>

        <div class="pt-between pt-mb-4">
            <?php if ($prevLesson): ?>
                <a href="<?= site_url('watch/' . $prevLesson['public_token']) ?>" class="pt-btn pt-btn--white">&larr; <?= esc((string) $prevLesson['title']) ?></a>
            <?php else: ?>
                <span></span>
            <?php endif; ?>
            <?php if ($nextLesson): ?>
                <a href="<?= site_url('watch/' . $nextLesson['public_token']) ?>" class="pt-btn"><?= esc((string) $nextLesson['title']) ?> &rarr;</a>
            <?php endif; ?>
        </div>
    </div>

    <aside class="pt-card pt-card--sm" aria-label="Course lessons">
        <h2>Lessons</h2>
        <ol class="pt-sidebar-list">
            <?php foreach ($allLessons as $idx => $al): ?>
                <li class="pt-sidebar-item <?= (int) $al['id'] === (int) $lesson['id'] ? 'pt-sidebar-item--active' : '' ?>">
                    <a href="<?= site_url('watch/' . $al['public_token']) ?>">
                        <span class="pt-badge pt-badge--yellow"><?= $idx + 1 ?></span>
                        <span><?= esc((string) $al['title']) ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ol>
    </aside>
</div>

<?php if ($canRecordProgress): ?>
<script>
(function () {
    const PROGRESS_URL = <?= json_encode(site_url('lessons/' . $lesson['public_token'] . '/progress')) ?>;
    const CSRF_NAME    = <?= json_encode(csrf_token()) ?>;
    const CSRF_HASH    = <?= json_encode(csrf_hash()) ?>;
    let lastPct     = <?= (int) $watchedPct ?>;
    let isPlaying   = false;
    let duration    = 0;
    let currentTime = 0;

    function report(pct) {
        pct = Math.min(100, Math.max(0, Math.round(pct)));
        if (pct <= lastPct) return;
        lastPct = pct;
        const fd = new FormData();
        fd.append('watchedPct', pct);
        fd.append(CSRF_NAME, CSRF_HASH);
        navigator.sendBeacon(PROGRESS_URL, fd);
    }

    window.addEventListener('message', function (e) {
        if (e.origin !== 'https://player.mediadelivery.net' && e.origin !== 'https://iframe.mediadelivery.net') return;
        if (!e.data || typeof e.data !== 'object') return;
        const type = e.data.type || '';
        if (type === 'onplay')   { isPlaying = true; }
        if (type === 'onpause')  { isPlaying = false; }
        if (type === 'onseeked') { currentTime = e.data.currentTime || currentTime; }
        if (type === 'ontimeupdate') {
            isPlaying   = true;
            currentTime = e.data.currentTime || 0;
            duration    = e.data.duration || duration;
            if (duration > 0) report((currentTime / duration) * 100);
        }
        if (type === 'onended') {
            isPlaying = false;
            report(100);
        }
    });

    setInterval(function () {
        if (!isPlaying) return;
        if (duration > 0) report((currentTime / duration) * 100);
        else report(lastPct + 1);
    }, 20000);

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') {
            report(duration > 0 ? (currentTime / duration) * 100 : lastPct);
        }
    });
    window.addEventListener('beforeunload', function () {
        report(duration > 0 ? (currentTime / duration) * 100 : lastPct);
    });
})();
</script>
<?php endif; ?>
<?= $this->endSection() ?>
