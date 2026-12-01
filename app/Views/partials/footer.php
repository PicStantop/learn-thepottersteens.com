<footer class="pt-footer">
    <div class="pt-footer-inner">
        <div>
            <div class="pt-footer-logo">THE POTTER'S TEENS</div>
            <div class="pt-footer-sub">Shaped by God. Equipped for Life.</div>
            <p>Raising teenagers who are spiritually grounded, emotionally whole, and practically equipped.</p>
        </div>
        <div>
            <h4>Learn</h4>
            <ul>
                <li><a href="<?= site_url('courses') ?>">Browse Courses</a></li>
                <?php if (session()->get('user_id')): ?>
                    <li><a href="<?= site_url('dashboard') ?>">My Dashboard</a></li>
                    <li><a href="<?= site_url('tutor/apply') ?>">Teach With Us</a></li>
                <?php else: ?>
                    <li><a href="<?= site_url('login') ?>">Sign In</a></li>
                    <li><a href="<?= site_url('signup') ?>">Create Account</a></li>
                <?php endif; ?>
            </ul>
        </div>
        <div>
            <h4>Main Site</h4>
            <ul>
                <li><a href="https://thepottersteens.com" rel="noopener">Home</a></li>
                <li><a href="https://thepottersteens.com/teenverse" rel="noopener">TeenVerse</a></li>
                <li><a href="https://thepottersteens.com/techverse" rel="noopener">TechVerse</a></li>
                <li><a href="https://thepottersteens.com/skillup" rel="noopener">Teen SkillUp</a></li>
            </ul>
        </div>
    </div>
    <div class="pt-footer-bottom">
        <span>&copy; <?= date('Y') ?> The Potter's Teens. All rights reserved.</span>
        <span>Shaped by God. Equipped for Life.</span>
    </div>
</footer>
