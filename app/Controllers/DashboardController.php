<?php

namespace App\Controllers;

use App\Libraries\GuardianPolicy;
use App\Models\CourseModel;
use App\Models\EnrollmentModel;
use App\Models\LessonModel;
use App\Models\LessonProgressModel;
use App\Models\PaymentModel;
use App\Models\UserModel;

class DashboardController extends BaseController
{
    public function learner()
    {
        $userId = (int) session()->get('user_id');
        $user   = (new UserModel())->find($userId);

        if (! $user) {
            return redirect()->to('/login');
        }

        $policy  = new GuardianPolicy();
        $consent = $policy->evaluate($user);

        $enrollments = (new EnrollmentModel())
            ->select('enrollments.*, courses.title, courses.public_token, courses.delivery_type')
            ->join('courses', 'courses.id = enrollments.course_id')
            ->where('enrollments.user_id', $userId)
            ->where('enrollments.status', 'active')
            ->findAll();

        $lessonModel   = new LessonModel();
        $progressModel = new LessonProgressModel();

        foreach ($enrollments as &$enr) {
            $cid     = (int) $enr['course_id'];
            $lessons = $lessonModel->where('course_id', $cid)
                ->where('is_published', 1)
                ->orderBy('order_index', 'ASC')
                ->orderBy('id', 'ASC')
                ->findAll();

            $total     = count($lessons);
            $completed = 0;
            $nextToken = $lessons[0]['public_token'] ?? null;
            $latestAt  = null;

            if ($total > 0) {
                $lessonIds = array_column($lessons, 'id');
                $progRows  = $progressModel->where('user_id', $userId)
                    ->whereIn('lesson_id', $lessonIds)
                    ->findAll();

                $progByLesson = [];
                foreach ($progRows as $pr) {
                    $progByLesson[(int) $pr['lesson_id']] = $pr;
                    if ((int) $pr['completed'] === 1) {
                        $completed++;
                    }
                }

                // Continue where left off: most recently watched incomplete lesson, or first incomplete lesson
                foreach ($lessons as $l) {
                    $lid = (int) $l['id'];
                    if (isset($progByLesson[$lid]) && (int) $progByLesson[$lid]['completed'] === 0) {
                        if ($latestAt === null || ($progByLesson[$lid]['last_watched'] ?? '') > $latestAt) {
                            $latestAt  = $progByLesson[$lid]['last_watched'] ?? '';
                            $nextToken = $l['public_token'];
                        }
                    }
                }
                if ($latestAt === null) {
                    foreach ($lessons as $l) {
                        $lid = (int) $l['id'];
                        if (! isset($progByLesson[$lid]) || (int) $progByLesson[$lid]['completed'] === 0) {
                            $nextToken = $l['public_token'];
                            break;
                        }
                    }
                }
            }

            $enr['total_lessons']     = $total;
            $enr['completed_lessons'] = $completed;
            $enr['progress_pct']      = $total > 0 ? (int) round(($completed / $total) * 100) : 0;
            $enr['continue_token']    = $nextToken;
        }
        unset($enr);

        // Check for payments stuck in manual_review for this learner
        $reviewPayments = (new PaymentModel())
            ->select('payments.*, courses.title AS course_title')
            ->join('courses', 'courses.id = payments.course_id')
            ->where('payments.user_id', $userId)
            ->where('payments.status', 'manual_review')
            ->findAll();

        return view('dashboard/learner', [
            'user'           => $user,
            'consent'        => $consent,
            'enrollments'    => $enrollments,
            'reviewPayments' => $reviewPayments,
        ]);
    }

    public function tutor()
    {
        $userId  = (int) session()->get('user_id');
        $courses = (new CourseModel())->where('tutor_id', $userId)->findAll();

        return view('dashboard/tutor', [
            'courses' => $courses,
        ]);
    }

    public function admin()
    {
        return view('dashboard/admin');
    }
}
