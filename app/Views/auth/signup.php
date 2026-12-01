<?php $this->setData(['bodyClass' => 'pt-auth-body', 'hideChrome' => true]); ?>
<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<main class="pt-auth-wrap">
    <a href="<?= site_url('courses') ?>" class="pt-auth-logo">
        <img src="<?= base_url('assets/logos/logo-main.png') ?>" alt="The Potter's Teens" width="48" height="48">
        <div>
            <div class="pt-auth-brand">THE POTTER'S TEENS</div>
            <div class="pt-auth-sub">Create Learner Account</div>
        </div>
    </a>
    <div class="pt-auth-box">
        <h1>Sign Up</h1>
        <?= view('partials/alerts') ?>
        <form method="post" action="<?= site_url('signup') ?>" class="pt-form">
            <?= csrf_field() ?>
            <label class="pt-label">Full Name
                <input class="pt-input" type="text" name="full_name" value="<?= esc((string) old('full_name')) ?>" required autocomplete="name">
            </label>
            <label class="pt-label">Email
                <input class="pt-input" type="email" name="email" value="<?= esc((string) old('email')) ?>" required autocomplete="email">
            </label>
            <label class="pt-label">Phone (optional)
                <input class="pt-input" type="text" name="phone" value="<?= esc((string) old('phone')) ?>" autocomplete="tel">
            </label>
            <label class="pt-label">Date of Birth
                <input class="pt-input" type="date" name="dob" value="<?= esc((string) old('dob')) ?>">
            </label>
            <label class="pt-label">Interests (optional)
                <select class="pt-select" name="interest_tags[]" multiple>
                    <option value="UI/UX Design">UI/UX Design</option>
                    <option value="Front-End Development">Front-End Development</option>
                    <option value="Back-End Development">Back-End Development</option>
                    <option value="Creative Design">Creative Design</option>
                    <option value="Robotics">Robotics</option>
                    <option value="Mobile Photography">Mobile Photography</option>
                    <option value="Mobile Videography">Mobile Videography</option>
                </select>
            </label>
            <label class="pt-label">Parent/Guardian Email
                <small>Required if under 18 or DOB not provided</small>
                <input class="pt-input" type="email" name="guardian_email" value="<?= esc((string) old('guardian_email')) ?>">
            </label>
            <label class="pt-check">
                <input type="checkbox" name="guardian_consent" value="1" <?= old('guardian_consent') === '1' ? 'checked' : '' ?>>
                <span>Parent/guardian consents to this learner's registration.</span>
            </label>
            <label class="pt-label">Password
                <small>Minimum 8 characters</small>
                <input class="pt-input" type="password" name="password" minlength="8" required autocomplete="new-password">
            </label>
            <label class="pt-label">Confirm Password
                <input class="pt-input" type="password" name="password_confirm" minlength="8" required autocomplete="new-password">
            </label>
            <button type="submit" class="pt-btn pt-btn--navy pt-btn--block">Create Account &rarr;</button>
        </form>
        <p class="pt-auth-foot">
            Already have an account? <a href="<?= site_url('login') ?>">Sign in</a>
        </p>
    </div>
</main>
<?= $this->endSection() ?>
