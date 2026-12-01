<?php

namespace App\Controllers;

use App\Models\CourseModel;
use App\Models\TutorEarningModel;
use Config\Database;

class TutorDashboardController extends BaseController
{
    public function index()
    {
        $tutorId = (int) session()->get('user_id');
        $db      = Database::connect();

        $courses = (new CourseModel())
            ->where('tutor_id', $tutorId)
            ->orderBy('created_at', 'DESC')
            ->findAll();

        $courseIds = array_column($courses, 'id');

        $totalEnrolled   = 0;
        $pendingGrading  = 0;
        $avgCompletion   = 0;

        if (! empty($courseIds)) {
            $enrolledByCourse = [];
            $enrRows = $db->table('enrollments')
                ->select('course_id, COUNT(*) AS cnt')
                ->whereIn('course_id', $courseIds)
                ->where('status', 'active')
                ->groupBy('course_id')
                ->get()
                ->getResultArray();
            foreach ($enrRows as $r) {
                $enrolledByCourse[(int) $r['course_id']] = (int) $r['cnt'];
                $totalEnrolled += (int) $r['cnt'];
            }

            $activeLearnersRow = $db->table('enrollments')
                ->select('COUNT(DISTINCT user_id) AS cnt')
                ->whereIn('course_id', $courseIds)
                ->where('status', 'active')
                ->get()
                ->getRowArray();
            $activeLearners = (int) ($activeLearnersRow['cnt'] ?? 0);

            $pendingRow = $db->table('assignment_submissions s')
                ->select('COUNT(*) AS cnt')
                ->join('assignments a', 'a.id = s.assignment_id')
                ->whereIn('a.course_id', $courseIds)
                ->where('s.status', 'submitted')
                ->get()
                ->getRowArray();
            $pendingGrading = (int) ($pendingRow['cnt'] ?? 0);

            // Average completion % across active enrollments in tutor's courses
            $compRow = $db->query(
                'SELECT AVG(COALESCE(done_cnt, 0) * 100.0 / NULLIF(total_cnt, 0)) AS avg_pct
                 FROM enrollments e
                 JOIN (SELECT course_id, COUNT(*) AS total_cnt FROM lessons WHERE is_published = 1 GROUP BY course_id) lt
                   ON lt.course_id = e.course_id
                 LEFT JOIN (
                     SELECT lp.user_id, l.course_id, COUNT(*) AS done_cnt
                     FROM lesson_progress lp
                     JOIN lessons l ON l.id = lp.lesson_id
                     WHERE lp.completed = 1 AND l.is_published = 1
                     GROUP BY lp.user_id, l.course_id
                 ) lc ON lc.user_id = e.user_id AND lc.course_id = e.course_id
                 WHERE e.status = "active" AND e.course_id IN (' . implode(',', array_map('intval', $courseIds)) . ')'
            )->getRowArray();
            $avgCompletion = (int) round((float) ($compRow['avg_pct'] ?? 0));

            foreach ($courses as &$c) {
                $c['enrolled_count'] = $enrolledByCourse[(int) $c['id']] ?? 0;
            }
            unset($c);
        } else {
            $activeLearners = 0;
        }

        // Earnings summary
        $earningRows = (new TutorEarningModel())
            ->select('status, SUM(net_kobo) AS total_kobo')
            ->where('tutor_id', $tutorId)
            ->groupBy('status')
            ->findAll();

        $earnings = ['held' => 0, 'payable' => 0, 'paid' => 0];
        foreach ($earningRows as $er) {
            if (isset($earnings[$er['status']])) {
                $earnings[$er['status']] = (int) $er['total_kobo'];
            }
        }

        return view('dashboard/tutor', [
            'courses'        => $courses,
            'totalEnrolled'  => $totalEnrolled,
            'activeLearners' => $activeLearners,
            'avgCompletion'  => $avgCompletion,
            'pendingGrading' => $pendingGrading,
            'earnings'       => $earnings,
        ]);
    }
}
