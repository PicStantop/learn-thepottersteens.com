<?php

namespace App\Controllers;

use App\Libraries\GuardianPolicy;
use App\Models\PasswordResetModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\RedirectResponse;

class AuthController extends BaseController
{
    private const DUMMY_HASH = '$2y$10$usesomesillystringforsalt$abcdefghijklmnopqrstuu';

    public function loginForm()
    {
        $next = $this->sanitizeNextUrl((string) $this->request->getGet('next'));

        if (session()->get('user_id')) {
            if ($next !== null) {
                return redirect()->to($next);
            }
            return $this->redirectByRole((string) session()->get('user_role'), (string) session()->get('tutor_status'));
        }

        return view('auth/login', ['next' => $next]);
    }

    public function loginSubmit()
    {
        $email    = strtolower(trim((string) $this->request->getPost('email')));
        $password = (string) $this->request->getPost('password');
        $next     = $this->sanitizeNextUrl((string) $this->request->getPost('next'));

        if ($email === '' || $password === '') {
            return redirect()->back()->withInput()->with('error', 'Incorrect email or password.');
        }

        $users = new UserModel();
        $user  = $users->where('LOWER(email)', $email)->first();

        $hashToCheck = $user ? (string) $user['password_hash'] : self::DUMMY_HASH;
        $validPass   = password_verify($password, $hashToCheck);

        if (! $user || ! (int) $user['is_active'] || ! $validPass) {
            return redirect()->back()->withInput()->with('error', 'Incorrect email or password.');
        }

        $updates = ['last_login' => date('Y-m-d H:i:s')];
        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            $updates['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        }
        $users->update((int) $user['id'], $updates);

        $session = session();
        $session->regenerate(true);
        $session->set([
            'user_id'        => (int) $user['id'],
            'user_name'      => (string) $user['full_name'],
            'user_email'     => (string) $user['email'],
            'user_role'      => (string) $user['role'],
            'tutor_status'   => (string) $user['tutor_status'],
            'email_verified' => $user['email_verified_at'] !== null,
        ]);

        if ($next !== null) {
            return redirect()->to($next);
        }

        return $this->redirectByRole((string) $user['role'], (string) $user['tutor_status']);
    }

    public function signupForm()
    {
        if (session()->get('user_id')) {
            return redirect()->to('/dashboard');
        }
        return view('auth/signup');
    }

    public function signupSubmit()
    {
        $rules = [
            'full_name'        => 'required|min_length[2]|max_length[150]',
            'email'            => 'required|valid_email|max_length[150]',
            'password'         => 'required|min_length[8]',
            'password_confirm' => 'required|matches[password]',
            'dob'              => 'permit_empty|valid_date[Y-m-d]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $email         = strtolower(trim((string) $this->request->getPost('email')));
        $dob           = trim((string) $this->request->getPost('dob')) ?: null;
        $guardianEmail = strtolower(trim((string) $this->request->getPost('guardian_email'))) ?: null;
        $consentGiven  = (string) $this->request->getPost('guardian_consent') === '1';

        $users = new UserModel();
        if ($users->where('LOWER(email)', $email)->first()) {
            return redirect()->back()->withInput()->with('error', 'An account with this email already exists.');
        }

        $policy  = new GuardianPolicy();
        $isMinor = $policy->isMinor(['dob' => $dob]);

        if ($isMinor) {
            if (! $guardianEmail || ! filter_var($guardianEmail, FILTER_VALIDATE_EMAIL)) {
                return redirect()->back()->withInput()->with('error', 'A valid parent/guardian email is required for learners under 18 (or when date of birth is not provided).');
            }
            if (! $consentGiven) {
                return redirect()->back()->withInput()->with('error', 'Parent/guardian consent is required to create an account for a minor.');
            }
        }

        $tagsRaw = $this->request->getPost('interest_tags');
        $tags    = is_array($tagsRaw) ? array_values(array_filter(array_map('trim', $tagsRaw))) : [];

        $rawVerifyToken = bin2hex(random_bytes(32));
        $now            = date('Y-m-d H:i:s');

        $users->insert([
            'full_name'               => trim((string) $this->request->getPost('full_name')),
            'email'                   => $email,
            'email_verify_token'      => hash('sha256', $rawVerifyToken),
            'email_verify_expires_at' => date('Y-m-d H:i:s', strtotime('+24 hours')),
            'phone'                   => trim((string) $this->request->getPost('phone')) ?: null,
            'password_hash'           => password_hash((string) $this->request->getPost('password'), PASSWORD_DEFAULT),
            'dob'                     => $dob,
            'interest_tags'           => json_encode($tags),
            'guardian_email'          => $guardianEmail,
            'guardian_consent'        => $consentGiven ? 1 : 0,
            'guardian_consent_at'     => $consentGiven ? $now : null,
            'guardian_consent_source' => $consentGiven ? 'self_signup' : null,
            'role'                    => 'learner',
            'tutor_status'            => 'none',
            'is_active'               => 1,
        ]);

        $this->sendVerificationEmail($email, trim((string) $this->request->getPost('full_name')), $rawVerifyToken);

        return redirect()->to('/login')->with('success', 'Account created! Please check your email to verify your address, then sign in.');
    }

    public function verifyEmail(string $token)
    {
        $tokenHash = hash('sha256', $token);
        $users     = new UserModel();
        $user      = $users->where('email_verify_token', $tokenHash)
            ->where('email_verify_expires_at >=', date('Y-m-d H:i:s'))
            ->first();

        if (! $user) {
            return redirect()->to('/login')->with('error', 'Invalid or expired verification link.');
        }

        $users->update((int) $user['id'], [
            'email_verified_at'       => date('Y-m-d H:i:s'),
            'email_verify_token'      => null,
            'email_verify_expires_at' => null,
        ]);

        if ((int) session()->get('user_id') === (int) $user['id']) {
            session()->set('email_verified', true);
        }

        return redirect()->to('/login')->with('success', 'Email verified! You can now sign in.');
    }

    public function resendVerification()
    {
        $userId = (int) session()->get('user_id');
        $users  = new UserModel();
        $user   = $users->find($userId);

        if (! $user) {
            return redirect()->to('/login');
        }
        if ($user['email_verified_at'] !== null) {
            return redirect()->to('/dashboard')->with('success', 'Your email is already verified.');
        }

        $rawToken = bin2hex(random_bytes(32));
        $users->update($userId, [
            'email_verify_token'      => hash('sha256', $rawToken),
            'email_verify_expires_at' => date('Y-m-d H:i:s', strtotime('+24 hours')),
        ]);

        $this->sendVerificationEmail((string) $user['email'], (string) $user['full_name'], $rawToken);

        return redirect()->back()->with('success', 'Verification link sent. Please check your inbox.');
    }

    public function forgotPasswordForm()
    {
        return view('auth/forgot_password');
    }

    public function forgotPasswordSubmit()
    {
        $email = strtolower(trim((string) $this->request->getPost('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return redirect()->to('/forgot-password')->with('success', 'If an account matches that email, a password reset link has been sent.');
        }

        $users = new UserModel();
        $user  = $users->where('LOWER(email)', $email)->where('is_active', 1)->first();

        if ($user) {
            $rawToken = bin2hex(random_bytes(32));
            $resets   = new PasswordResetModel();

            $db = \Config\Database::connect();
            $db->transException(true)->transStart();
            // Invalidate prior unused tokens for this email
            $resets->where('LOWER(email)', $email)->where('used', 0)->set(['used' => 1])->update();
            $resets->insert([
                'email'      => $email,
                'token'      => hash('sha256', $rawToken),
                'expires_at' => date('Y-m-d H:i:s', strtotime('+2 hours')),
                'used'       => 0,
            ]);
            $db->transComplete();

            $this->sendResetEmail($email, (string) $user['full_name'], $rawToken);
        }

        return redirect()->to('/forgot-password')->with('success', 'If an account matches that email, a password reset link has been sent.');
    }

    public function resetPasswordForm(string $token)
    {
        $resets = new PasswordResetModel();
        $record = $resets->where('token', hash('sha256', $token))
            ->where('used', 0)
            ->where('expires_at >=', date('Y-m-d H:i:s'))
            ->first();

        if (! $record) {
            return redirect()->to('/forgot-password')->with('error', 'This password reset link is invalid or has expired.');
        }

        return view('auth/reset_password', ['token' => $token]);
    }

    public function resetPasswordSubmit()
    {
        $token = (string) $this->request->getPost('token');
        $rules = [
            'token'            => 'required',
            'password'         => 'required|min_length[8]',
            'password_confirm' => 'required|matches[password]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->with('errors', $this->validator->getErrors());
        }

        $resets = new PasswordResetModel();
        $record = $resets->where('token', hash('sha256', $token))
            ->where('used', 0)
            ->where('expires_at >=', date('Y-m-d H:i:s'))
            ->first();

        if (! $record) {
            return redirect()->to('/forgot-password')->with('error', 'This password reset link is invalid or has expired.');
        }

        $email = strtolower((string) $record['email']);
        $users = new UserModel();
        $user  = $users->where('LOWER(email)', $email)->first();

        if ($user) {
            $db = \Config\Database::connect();
            $db->transException(true)->transStart();

            $userUpdates = [
                'password_hash'           => password_hash((string) $this->request->getPost('password'), PASSWORD_DEFAULT),
                'email_verify_token'      => null,
                'email_verify_expires_at' => null,
            ];
            if ($user['email_verified_at'] === null) {
                $userUpdates['email_verified_at'] = date('Y-m-d H:i:s');
            }
            $users->update((int) $user['id'], $userUpdates);

            // Invalidate all reset tokens for this email
            $resets->where('LOWER(email)', $email)->where('used', 0)->set(['used' => 1])->update();

            $db->transComplete();
        }

        return redirect()->to('/login')->with('success', 'Your password has been updated. You can now sign in.');
    }

    public function saveGuardianConsent()
    {
        $userId        = (int) session()->get('user_id');
        $guardianEmail = strtolower(trim((string) $this->request->getPost('guardian_email')));
        $consent       = (string) $this->request->getPost('guardian_consent') === '1';

        if (! filter_var($guardianEmail, FILTER_VALIDATE_EMAIL) || ! $consent) {
            return redirect()->back()->with('error', 'Please provide a valid guardian email and confirm consent.');
        }

        $users = new UserModel();
        $users->update($userId, [
            'guardian_email'          => $guardianEmail,
            'guardian_consent'        => 1,
            'guardian_consent_at'     => date('Y-m-d H:i:s'),
            'guardian_consent_source' => 'recollected',
        ]);

        return redirect()->to('/dashboard')->with('success', 'Guardian consent recorded. Thank you!');
    }

    public function logout()
    {
        $session = session();
        $session->remove(['user_id', 'user_name', 'user_email', 'user_role', 'tutor_status', 'email_verified']);
        $session->destroy();
        return redirect()->to('/login')->with('success', 'You have been signed out.');
    }

    /**
     * Allow only same-site relative paths (e.g. "/courses/abc").
     * Rejects protocol-relative ("//evil.com"), absolute URLs, backslashes, and control chars.
     */
    private function sanitizeNextUrl(string $next): ?string
    {
        $next = trim($next);
        if ($next === '' || preg_match('/[\x00-\x1F\x7F\\\\]/', $next)) {
            return null;
        }
        if ($next[0] !== '/' || str_starts_with($next, '//')) {
            return null;
        }
        if (str_contains($next, '://')) {
            return null;
        }
        return $next;
    }

    private function redirectByRole(string $role, string $tutorStatus): RedirectResponse
    {
        if (in_array($role, ['admin', 'superadmin'], true)) {
            return redirect()->to('/admin');
        }
        if ($tutorStatus === 'approved') {
            return redirect()->to('/tutor');
        }
        return redirect()->to('/dashboard');
    }

    private function sendVerificationEmail(string $email, string $name, string $token): void
    {
        $url = site_url('verify-email/' . $token);
        (new \App\Libraries\EmailQueueService())->queue(
            $email,
            $name,
            "Verify your email - The Potter's Teens",
            '<p>Hi ' . esc($name) . ',</p><p>Verify your email: <a href="' . esc($url) . '">' . esc($url) . '</a></p>'
        );
    }

    private function sendResetEmail(string $email, string $name, string $token): void
    {
        $url = site_url('reset-password/' . $token);
        (new \App\Libraries\EmailQueueService())->queue(
            $email,
            $name,
            "Password Reset - The Potter's Teens",
            '<p>Hi ' . esc($name) . ',</p><p>Reset your password: <a href="' . esc($url) . '">' . esc($url) . '</a></p>'
        );
    }
}
