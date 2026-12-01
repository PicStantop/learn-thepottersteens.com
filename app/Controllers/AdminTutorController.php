<?php

namespace App\Controllers;

use App\Libraries\EmailQueueService;
use App\Models\TutorApplicationModel;
use App\Models\UserModel;
use Config\Database;

class AdminTutorController extends BaseController
{
    public function index()
    {
        $status = trim((string) $this->request->getGet('status'));
        $db     = Database::connect();

        $builder = $db->table('users u')
            ->select('u.id, u.full_name, u.email, u.tutor_status, u.is_active,
                      ta.bio, ta.expertise, ta.sample_url, ta.review_notes, ta.status AS app_status, ta.created_at AS applied_at')
            ->join('tutor_applications ta', 'ta.user_id = u.id', 'left')
            ->where('u.tutor_status !=', 'none');

        if (in_array($status, ['pending', 'approved', 'rejected', 'suspended'], true)) {
            $builder->where('u.tutor_status', $status);
        }

        $tutors = $builder->orderBy('u.id', 'DESC')->get()->getResultArray();

        return view('admin/tutors', [
            'tutors' => $tutors,
            'status' => $status,
        ]);
    }

    public function approve(int $userId)
    {
        $user = (new UserModel())->find($userId);
        if (! $user) {
            return redirect()->back()->with('error', 'User not found.');
        }

        $adminId = (int) session()->get('user_id');
        $notes   = trim((string) $this->request->getPost('notes'));

        (new UserModel())->update($userId, [
            'tutor_status' => 'approved',
        ]);

        (new TutorApplicationModel())
            ->where('user_id', $userId)
            ->set([
                'status'       => 'approved',
                'reviewed_by'  => $adminId,
                'review_notes' => $notes !== '' ? $notes : null,
                'reviewed_at'  => date('Y-m-d H:i:s'),
            ])
            ->update();

        (new EmailQueueService())->queue(
            (string) $user['email'],
            (string) $user['full_name'],
            'Tutor Application Approved',
            '<p>Hi ' . esc((string) $user['full_name']) . ',</p><p>Congratulations! Your tutor application has been approved. You can now create and submit courses from your Tutor Dashboard.</p>'
        );

        return redirect()->to('/admin/tutors')->with('success', 'Tutor approved.');
    }

    public function reject(int $userId)
    {
        $user = (new UserModel())->find($userId);
        if (! $user) {
            return redirect()->back()->with('error', 'User not found.');
        }

        $adminId = (int) session()->get('user_id');
        $notes   = trim((string) $this->request->getPost('notes')) ?: 'Application did not meet requirements at this time.';

        (new UserModel())->update($userId, ['tutor_status' => 'rejected']);

        (new TutorApplicationModel())
            ->where('user_id', $userId)
            ->set([
                'status'       => 'rejected',
                'reviewed_by'  => $adminId,
                'review_notes' => $notes,
                'reviewed_at'  => date('Y-m-d H:i:s'),
            ])
            ->update();

        (new EmailQueueService())->queue(
            (string) $user['email'],
            (string) $user['full_name'],
            'Tutor Application Update',
            '<p>Hi ' . esc((string) $user['full_name']) . ',</p><p>Your tutor application was not approved at this time.</p><p>Notes: ' . esc($notes) . '</p>'
        );

        return redirect()->to('/admin/tutors')->with('success', 'Tutor rejected.');
    }

    public function suspend(int $userId)
    {
        $user = (new UserModel())->find($userId);
        if (! $user) {
            return redirect()->back()->with('error', 'User not found.');
        }

        $notes = trim((string) $this->request->getPost('notes')) ?: 'Account suspended by admin.';
        (new UserModel())->update($userId, ['tutor_status' => 'suspended']);

        (new EmailQueueService())->queue(
            (string) $user['email'],
            (string) $user['full_name'],
            'Tutor Account Suspended',
            '<p>Hi ' . esc((string) $user['full_name']) . ',</p><p>Your tutor privileges have been suspended. Reason: ' . esc($notes) . '</p>'
        );

        return redirect()->to('/admin/tutors')->with('success', 'Tutor suspended. Access to their courses is now blocked.');
    }

    public function reinstate(int $userId)
    {
        $user = (new UserModel())->find($userId);
        if (! $user) {
            return redirect()->back()->with('error', 'User not found.');
        }

        (new UserModel())->update($userId, ['tutor_status' => 'approved']);

        (new EmailQueueService())->queue(
            (string) $user['email'],
            (string) $user['full_name'],
            'Tutor Account Reinstated',
            '<p>Hi ' . esc((string) $user['full_name']) . ',</p><p>Your tutor account has been reinstated.</p>'
        );

        return redirect()->to('/admin/tutors')->with('success', 'Tutor reinstated.');
    }
}
