<?php if (session()->getFlashdata('error')): ?>
    <div class="pt-alert pt-alert--error"><?= esc((string) session()->getFlashdata('error')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('success')): ?>
    <div class="pt-alert pt-alert--success"><?= esc((string) session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if ($errs = session()->getFlashdata('errors')): ?>
    <div class="pt-alert pt-alert--error">
        <?php foreach ((array) $errs as $err): ?>
            <div><?= esc((string) $err) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
