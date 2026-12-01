<?php

namespace App\Controllers;

use App\Libraries\AccessService;
use App\Models\AnnouncementModel;
use App\Models\CourseModel;
use App\Models\EnrollmentModel;
use App\Models\LessonModel;
use App\Models\UserModel;
use CodeIgniter\Exceptions\PageNotFoundException;

class CourseController extends BaseController
{
    public function index()
    {
        $category = trim((string) $this->request->getGet('category'));
        $level    = trim((string) $this->request->getGet('level'));
        $track    = trim((string) $this->request->getGet('track'));
        $q        = trim((string) $this->request->getGet('q'));

        $courses = new CourseModel();
        $courses->where('status', 'published');

        if ($category !== '') {
            $courses->where('category', $category);
        }
        if ($level !== '') {
            $courses->where('level', $level);
        }
        if ($track !== '') {
            $courses->where('track', $track);
        }
        if ($q !== '') {
            $courses->groupStart()
                ->like('title', $q)
                ->orLike('description', $q)
                ->groupEnd();
        }

        $list  = $courses->orderBy('created_at', 'DESC')->paginate(12);
        $pager = $courses->pager;

        return view('courses/index', [
            'courses'  => $list,
            'pager'    => $pager,
            'filters'  => compact('category', 'level', 'track', 'q'),
        ]);
    }

    public function show(string $publicToken)
    {
        $course = (new CourseModel())->where('public_token', $publicToken)->first();
        if (! $course) {
            throw PageNotFoundException::forPageNotFound();
        }

        $userId = (int) session()->get('user_id');
        $user   = $userId ? (new UserModel())->find($userId) : null;

        $access = new AccessService();
        if (! $access->canViewCourse($user, $course)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $isOwnerOrAdmin = $user && (
            (($user['email_verified_at'] ?? null) !== null && in_array($user['role'], ['admin', 'superadmin'], true))
            || (($user['email_verified_at'] ?? null) !== null && $user['tutor_status'] === 'approved' && (int) $course['tutor_id'] === $userId)
        );

        $lessonQuery = (new LessonModel())
            ->where('course_id', (int) $course['id'])
            ->orderBy('order_index', 'ASC')
            ->orderBy('id', 'ASC');

        if (! $isOwnerOrAdmin) {
            $lessonQuery->where('is_published', 1);
        }
        $lessons = $lessonQuery->findAll();

        $enrollment = null;
        if ($user) {
            $enrollment = (new EnrollmentModel())
                ->where('user_id', $userId)
                ->where('course_id', (int) $course['id'])
                ->first();
        }

        $announcements = [];
        if (($enrollment && $enrollment['status'] === 'active') || $isOwnerOrAdmin) {
            $announcements = (new AnnouncementModel())
                ->where('course_id', (int) $course['id'])
                ->where('is_published', 1)
                ->orderBy('created_at', 'DESC')
                ->findAll();
        }

        return view('courses/show', [
            'course'        => $course,
            'lessons'       => $lessons,
            'enrollment'    => $enrollment,
            'user'          => $user,
            'announcements' => $announcements,
        ]);
    }
}
