<?php

namespace App\Controllers;

use App\Libraries\GuardianPolicy;
use App\Models\TutorApplicationModel;
use App\Models\UserModel;
use Config\Database;

class TutorApplicationController extends BaseController
{
    public function index()
    {
        $userId = (int) session()->get('user_id');
        $user   = (new UserModel())->find($userId);

        if (! $user) {
            return redirect()->to('/login');
        }

        $apps        = new TutorApplicationModel();
        $application = $apps->where('user_id', $userId)->orderBy('id', 'DESC')->first();

        return view('tutor/apply', [
            'user'        => $user,
            'application' => $application,
        ]);
    }

    public function submit()
    {
        $userId = (int) session()->get('user_id');
        $users  = new UserModel();
        $user   = $users->find($userId);

        if (! $user) {
            return redirect()->to('/login');
        }

        if ($user['email_verified_at'] === null) {
            return redirect()->to('/dashboard')->with('error', 'Please verify your email address before applying as a tutor.');
        }

        if (in_array($user['tutor_status'], ['pending', 'approved'], true)) {
            return redirect()->to('/tutor/apply')->with('error', 'You already have a pending or approved tutor status.');
        }

        $dobInput = trim((string) $this->request->getPost('dob'));
        $dob      = $dobInput !== '' ? $dobInput : ($user['dob'] ?? null);

        $policy = new GuardianPolicy();
        $age    = $policy->calculateAge($dob);
        if ($age === null || $age < 18) {
            return redirect()->back()->withInput()->with('error', 'Tutor applicants must be 18 years or older (please provide a valid date of birth).');
        }

        $rules = [
            'bio'        => 'required|min_length[20]|max_length[2000]',
            'expertise'  => 'required|min_length[3]|max_length[255]',
            'sample_url' => 'permit_empty|valid_url_strict|max_length[500]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $db = Database::connect();
        $db->transException(true)->transStart();

        $users->update($userId, [
            'dob'          => $dob,
            'tutor_status' => 'pending',
        ]);

        (new TutorApplicationModel())->insert([
            'user_id'    => $userId,
            'bio'        => trim((string) $this->request->getPost('bio')),
            'expertise'  => trim((string) $this->request->getPost('expertise')),
            'sample_url' => trim((string) $this->request->getPost('sample_url')) ?: null,
            'status'     => 'pending',
        ]);

        $db->transComplete();

        session()->set('tutor_status', 'pending');

        return redirect()->to('/tutor/apply')->with('success', 'Your tutor application has been submitted for admin review.');
    }
}
