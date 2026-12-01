<?php

namespace App\Controllers;

use App\Libraries\EmailQueueService;
use App\Models\AnnouncementModel;
use App\Models\CourseModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;

class TutorAnnouncementController extends BaseController
{
    private const MAX_PER_COURSE_PER_DAY = 3;

    public function index(string $courseToken)
    {
        $course = $this->requireOwnedCourse($courseToken);
        if ($course instanceof \CodeIgniter\HTTP\ResponseInterface) {
            return $course;
        }

        $announcements = (new AnnouncementModel())
            ->where('course_id', (int) $course['id'])
            ->orderBy('created_at', 'DESC')
            ->findAll();

        return view('tutor/announcements', [
            'course'        => $course,
            'announcements' => $announcements,
            'maxPerDay'     => self::MAX_PER_COURSE_PER_DAY,
        ]);
    }

    public function store(string $courseToken)
    {
        $course = $this->requireOwnedCourse($courseToken);
        if ($course instanceof \CodeIgniter\HTTP\ResponseInterface) {
            return $course;
        }

        $subject  = trim((string) $this->request->getPost('subject'));
        $bodyText = trim((string) $this->request->getPost('body'));
        if ($subject === '' || $bodyText === '') {
            return redirect()->back()->with('error', 'Subject and message body are required.');
        }

        $annModel = new AnnouncementModel();
        $since    = date('Y-m-d H:i:s', time() - 86400);
        $recent   = $annModel
            ->where('course_id', (int) $course['id'])
            ->where('created_at >=', $since)
            ->countAllResults();

        if ($recent >= self::MAX_PER_COURSE_PER_DAY) {
            return $this->response->setStatusCode(429)->setBody('Daily announcement limit reached (max 3 per course per day).');
        }

        $bodyHtml = nl2br(esc($bodyText));

        // Query active enrolled learners internally; never expose addresses to tutor
        $db       = Database::connect();
        $learners = $db->table('enrollments e')
            ->select('u.email, u.full_name')
            ->join('users u', 'u.id = e.user_id')
            ->where('e.course_id', (int) $course['id'])
            ->where('e.status', 'active')
            ->where('u.is_active', 1)
            ->get()
            ->getResultArray();

        $mailer      = new EmailQueueService();
        $queuedCount = 0;
        $emailHtml   = '<p><strong>Announcement from ' . esc((string) $course['title']) . '</strong></p>'
            . '<p>' . $bodyHtml . '</p>'
            . '<p style="font-size:12px;color:#777;">Sent via The Potter\'s Teens platform. Do not reply to this email.</p>';

        foreach ($learners as $l) {
            $mailer->queue(
                (string) $l['email'],
                (string) $l['full_name'],
                '[' . $course['title'] . '] ' . $subject,
                $emailHtml
            );
            $queuedCount++;
        }

        $annModel->insert([
            'course_id'     => (int) $course['id'],
            'tutor_id'      => (int) session()->get('user_id'),
            'subject'       => $subject,
            'body_html'     => $bodyHtml,
            'is_published'  => 1,
            'emails_queued' => $queuedCount,
        ]);

        return redirect()->to('/tutor/courses/' . $courseToken . '/announcements')
            ->with('success', 'Announcement published and ' . $queuedCount . ' notification(s) queued.');
    }

    private function requireOwnedCourse(string $courseToken)
    {
        $course = (new CourseModel())->where('public_token', $courseToken)->first();
        if (! $course) {
            throw PageNotFoundException::forPageNotFound();
        }
        $userId = (int) session()->get('user_id');
        if ((int) $course['tutor_id'] !== $userId) {
            return $this->response->setStatusCode(403)->setBody('You do not own this course.');
        }
        return $course;
    }
}
