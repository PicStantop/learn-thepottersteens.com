<?php

namespace App\Controllers;

use App\Libraries\EmailQueueService;
use App\Models\CourseModel;
use App\Models\LessonModel;
use App\Models\UserModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;

class AdminCourseController extends BaseController
{
    public function review()
    {
        $db      = Database::connect();
        $courses = $db->table('courses c')
            ->select('c.*, u.full_name AS tutor_name, u.email AS tutor_email')
            ->join('users u', 'u.id = c.tutor_id', 'left')
            ->where('c.status', 'pending_review')
            ->orderBy('c.updated_at', 'ASC')
            ->get()
            ->getResultArray();

        // Newly added lessons on already-published courses
        $flaggedLessons = $db->table('lessons l')
            ->select('l.*, c.title AS course_title, c.public_token AS course_token')
            ->join('courses c', 'c.id = l.course_id')
            ->where('l.needs_review', 1)
            ->orderBy('l.created_at', 'ASC')
            ->get()
            ->getResultArray();

        return view('admin/courses_review', [
            'courses'        => $courses,
            'flaggedLessons' => $flaggedLessons,
        ]);
    }

    public function preview(int $courseId)
    {
        $course = (new CourseModel())->find($courseId);
        if (! $course) {
            throw PageNotFoundException::forPageNotFound();
        }

        $lessons = (new LessonModel())
            ->where('course_id', $courseId)
            ->orderBy('order_index', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        $tutor = ! empty($course['tutor_id']) ? (new UserModel())->find((int) $course['tutor_id']) : null;

        return view('admin/course_preview', [
            'course'  => $course,
            'lessons' => $lessons,
            'tutor'   => $tutor,
        ]);
    }

    public function approve(int $courseId)
    {
        $course = (new CourseModel())->find($courseId);
        if (! $course) {
            return redirect()->back()->with('error', 'Course not found.');
        }

        $adminId = (int) session()->get('user_id');
        (new CourseModel())->update($courseId, [
            'status'           => 'published',
            'rejection_reason' => null,
            'reviewed_by'      => $adminId,
            'reviewed_at'      => date('Y-m-d H:i:s'),
        ]);

        (new LessonModel())->where('course_id', $courseId)->set(['needs_review' => 0])->update();

        $tutor = ! empty($course['tutor_id']) ? (new UserModel())->find((int) $course['tutor_id']) : null;
        if ($tutor) {
            (new EmailQueueService())->queue(
                (string) $tutor['email'],
                (string) $tutor['full_name'],
                'Course Published: ' . $course['title'],
                '<p>Hi ' . esc((string) $tutor['full_name']) . ',</p><p>Your course <strong>' . esc((string) $course['title']) . '</strong> has been approved and is now published!</p>'
            );
        }

        return redirect()->to('/admin/courses/review')->with('success', 'Course approved and published.');
    }

    public function reject(int $courseId)
    {
        $course = (new CourseModel())->find($courseId);
        if (! $course) {
            return redirect()->back()->with('error', 'Course not found.');
        }

        $reason = trim((string) $this->request->getPost('rejection_reason'));
        if ($reason === '') {
            return redirect()->back()->with('error', 'Please provide a rejection reason.');
        }

        $adminId = (int) session()->get('user_id');
        (new CourseModel())->update($courseId, [
            'status'           => 'rejected',
            'rejection_reason' => $reason,
            'reviewed_by'      => $adminId,
            'reviewed_at'      => date('Y-m-d H:i:s'),
        ]);

        $tutor = ! empty($course['tutor_id']) ? (new UserModel())->find((int) $course['tutor_id']) : null;
        if ($tutor) {
            (new EmailQueueService())->queue(
                (string) $tutor['email'],
                (string) $tutor['full_name'],
                'Course Needs Changes: ' . $course['title'],
                '<p>Hi ' . esc((string) $tutor['full_name']) . ',</p><p>Your course <strong>' . esc((string) $course['title']) . '</strong> was not approved.</p><p>Reason: ' . esc($reason) . '</p>'
            );
        }

        return redirect()->to('/admin/courses/review')->with('success', 'Course rejected and tutor notified.');
    }

    public function unpublish(int $courseId)
    {
        $course = (new CourseModel())->find($courseId);
        if (! $course) {
            return redirect()->back()->with('error', 'Course not found.');
        }

        $reason  = trim((string) $this->request->getPost('reason')) ?: 'Unpublished by admin.';
        $adminId = (int) session()->get('user_id');

        (new CourseModel())->update($courseId, [
            'status'           => 'unpublished',
            'rejection_reason' => $reason,
            'reviewed_by'      => $adminId,
            'reviewed_at'      => date('Y-m-d H:i:s'),
        ]);

        $tutor = ! empty($course['tutor_id']) ? (new UserModel())->find((int) $course['tutor_id']) : null;
        if ($tutor) {
            (new EmailQueueService())->queue(
                (string) $tutor['email'],
                (string) $tutor['full_name'],
                'Course Unpublished: ' . $course['title'],
                '<p>Hi ' . esc((string) $tutor['full_name']) . ',</p><p>Your course <strong>' . esc((string) $course['title']) . '</strong> has been unpublished. Reason: ' . esc($reason) . '</p>'
            );
        }

        return redirect()->to('/admin/courses/review')->with('success', 'Course unpublished.');
    }

    public function approveLesson(int $lessonId)
    {
        (new LessonModel())->update($lessonId, ['needs_review' => 0]);
        return redirect()->to('/admin/courses/review')->with('success', 'Lesson review cleared.');
    }
}
