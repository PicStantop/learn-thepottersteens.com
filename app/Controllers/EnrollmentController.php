<?php

namespace App\Controllers;

use App\Libraries\GuardianPolicy;
use App\Models\CourseModel;
use App\Models\EnrollmentModel;
use App\Models\UserModel;
use CodeIgniter\Exceptions\PageNotFoundException;

class EnrollmentController extends BaseController
{
    public function freeEnrol(string $publicToken)
    {
        $userId = (int) session()->get('user_id');
        $user   = (new UserModel())->find($userId);

        if (! $user) {
            return redirect()->to('/login');
        }

        $course = (new CourseModel())->where('public_token', $publicToken)->first();
        if (! $course || $course['status'] !== 'published') {
            throw PageNotFoundException::forPageNotFound();
        }

        if ((int) $course['price_kobo'] > 0) {
            return redirect()->to('/courses/' . $publicToken)
                ->with('error', 'This is a paid course. Free enrolment is only available for free courses.');
        }

        if ($user['email_verified_at'] === null) {
            return redirect()->to('/courses/' . $publicToken)
                ->with('error', 'Please verify your email address before enrolling.');
        }

        $policy = new GuardianPolicy();
        if (! $policy->canEnrollPayOrPost($user)) {
            return redirect()->to('/courses/' . $publicToken)
                ->with('error', 'Parent/guardian consent is required before enrolling.');
        }

        $enrollments = new EnrollmentModel();
        $existing    = $enrollments->where('user_id', $userId)
            ->where('course_id', (int) $course['id'])
            ->first();

        if ($existing) {
            if ($existing['status'] === 'revoked') {
                return redirect()->to('/courses/' . $publicToken)
                    ->with('error', 'Your enrolment in this course was revoked.');
            }
            return redirect()->to('/courses/' . $publicToken)
                ->with('success', 'You are already enrolled in this course.');
        }

        $enrollments->insert([
            'user_id'     => $userId,
            'course_id'   => (int) $course['id'],
            'source'      => 'self',
            'status'      => 'active',
            'enrolled_at' => date('Y-m-d H:i:s'),
        ]);

        return redirect()->to('/courses/' . $publicToken)
            ->with('success', 'Enrolment confirmed! You can now watch all lessons.');
    }
}
