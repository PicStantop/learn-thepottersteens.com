<?php

namespace App\Controllers;

use App\Libraries\AccessService;
use App\Libraries\GuardianPolicy;
use App\Models\CourseModel;
use App\Models\DiscussionModel;
use App\Models\EnrollmentModel;
use App\Models\LessonModel;
use App\Models\UserModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;

class DiscussionController extends BaseController
{
    public static function formatDisplayName(string $fullName, string $authorRole): string
    {
        $parts = preg_split('/\s+/', trim($fullName)) ?: [];
        if ($authorRole !== 'learner' || count($parts) < 2) {
            return trim($fullName) ?: 'User';
        }
        $first   = $parts[0];
        $initial = mb_strtoupper(mb_substr((string) end($parts), 0, 1));
        return $first . ' ' . $initial . '.';
    }

    public function index(string $coursePublicToken)
    {
        $userId = (int) session()->get('user_id');
        $user   = $userId ? (new UserModel())->find($userId) : null;
        $course = (new CourseModel())->where('public_token', $coursePublicToken)->first();

        if (! $course || ! $this->canAccessCourseDiscussions($user, $course)) {
            if (! $course) {
                throw PageNotFoundException::forPageNotFound();
            }
            return service('response')->setStatusCode(403)->setBody('Enrolment required to view discussions.');
        }

        $lessonToken = trim((string) $this->request->getGet('lesson'));
        $lesson      = null;
        if ($lessonToken !== '') {
            $lesson = (new LessonModel())
                ->where('public_token', $lessonToken)
                ->where('course_id', (int) $course['id'])
                ->first();
        }

        $isAdminOrOwner = $this->isOwnerOrAdmin($user, $course);
        $threads        = $this->loadThreads((int) $course['id'], $lesson ? (int) $lesson['id'] : null, $isAdminOrOwner);

        return view('courses/discussions', [
            'course'         => $course,
            'lesson'         => $lesson,
            'topPosts'       => $threads['top'],
            'repliesByParent'=> $threads['replies'],
            'isOwnerOrAdmin' => $isAdminOrOwner,
        ]);
    }

    public function post(string $coursePublicToken)
    {
        $userId = (int) session()->get('user_id');
        $user   = $userId ? (new UserModel())->find($userId) : null;
        if (! $user) {
            return $this->response->setStatusCode(401)->setJSON(['ok' => false, 'error' => 'Not authenticated']);
        }

        $course = (new CourseModel())->where('public_token', $coursePublicToken)->first();
        if (! $course) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false, 'error' => 'Course not found']);
        }

        if (($user['email_verified_at'] ?? null) === null) {
            return $this->response->setStatusCode(403)->setJSON(['ok' => false, 'error' => 'Verified email required to post']);
        }

        $isOwner = ($user['tutor_status'] ?? '') === 'approved' && (int) $course['tutor_id'] === $userId;
        $isAdmin = in_array($user['role'] ?? '', ['admin', 'superadmin'], true);

        if (! $isOwner && ! $isAdmin) {
            if (! (new GuardianPolicy())->canEnrollPayOrPost($user)) {
                return $this->response->setStatusCode(403)->setJSON(['ok' => false, 'error' => 'Guardian consent required to post']);
            }
            $enr = (new EnrollmentModel())
                ->where(['user_id' => $userId, 'course_id' => (int) $course['id'], 'status' => 'active'])
                ->first();
            if (! $enr) {
                return $this->response->setStatusCode(403)->setJSON(['ok' => false, 'error' => 'Active enrolment required']);
            }
        }

        $content = trim((string) $this->request->getPost('content'));
        if ($content === '') {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'error' => 'Content is required']);
        }
        if (mb_strlen($content) > 2000) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'error' => 'Maximum 2000 characters allowed']);
        }

        $lessonId = $this->request->getPost('lesson_id');
        $lessonId = ($lessonId !== null && $lessonId !== '') ? (int) $lessonId : null;
        if ($lessonId !== null) {
            $validLesson = (new LessonModel())->where(['id' => $lessonId, 'course_id' => (int) $course['id']])->first();
            if (! $validLesson) {
                return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'error' => 'Invalid lesson']);
            }
        }

        $parentId = $this->request->getPost('parent_id');
        $parentId = ($parentId !== null && $parentId !== '') ? (int) $parentId : null;
        if ($parentId !== null) {
            $validParent = (new DiscussionModel())->where(['id' => $parentId, 'course_id' => (int) $course['id']])->first();
            if (! $validParent) {
                return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'error' => 'Invalid parent post']);
            }
        }

        $authorRole = $isAdmin ? 'admin' : ($isOwner ? 'tutor' : 'learner');
        $isPinned   = ($isOwner || $isAdmin) && $this->request->getPost('is_pinned') === '1' ? 1 : 0;

        $discussions = new DiscussionModel();
        $id          = (int) $discussions->insert([
            'course_id'   => (int) $course['id'],
            'lesson_id'   => $lessonId,
            'user_id'     => $userId,
            'author_role' => $authorRole,
            'parent_id'   => $parentId,
            'content'     => $content,
            'is_pinned'   => $isPinned,
            'is_hidden'   => 0,
        ]);

        if ($this->request->isAJAX() || str_contains($this->request->getHeaderLine('Accept'), 'application/json')) {
            return $this->response->setJSON([
                'ok'           => true,
                'id'           => $id,
                'display_name' => self::formatDisplayName((string) $user['full_name'], $authorRole),
                'author_role'  => $authorRole,
            ]);
        }

        return redirect()->back()->with('success', 'Post added.');
    }

    public function togglePin(int $discussionId)
    {
        $userId = (int) session()->get('user_id');
        $user   = $userId ? (new UserModel())->find($userId) : null;
        $post   = (new DiscussionModel())->find($discussionId);

        if (! $post) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false, 'error' => 'Post not found']);
        }
        $course = (new CourseModel())->find((int) $post['course_id']);
        if (! $course || ! $this->isOwnerOrAdmin($user, $course)) {
            return $this->response->setStatusCode(403)->setJSON(['ok' => false, 'error' => 'Access denied']);
        }

        $newPinned = (int) $post['is_pinned'] === 1 ? 0 : 1;
        (new DiscussionModel())->update($discussionId, ['is_pinned' => $newPinned]);

        return $this->response->setJSON(['ok' => true, 'is_pinned' => (bool) $newPinned]);
    }

    public function toggleHide(int $discussionId)
    {
        $userId = (int) session()->get('user_id');
        $user   = $userId ? (new UserModel())->find($userId) : null;
        $post   = (new DiscussionModel())->find($discussionId);

        if (! $post) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false, 'error' => 'Post not found']);
        }
        $course = (new CourseModel())->find((int) $post['course_id']);
        if (! $course || ! $this->isOwnerOrAdmin($user, $course)) {
            return $this->response->setStatusCode(403)->setJSON(['ok' => false, 'error' => 'Access denied']);
        }

        $newHidden = (int) $post['is_hidden'] === 1 ? 0 : 1;
        (new DiscussionModel())->update($discussionId, ['is_hidden' => $newHidden]);

        return $this->response->setJSON(['ok' => true, 'is_hidden' => (bool) $newHidden]);
    }

    /**
     * @return array{top: list<array>, replies: array<int, list<array>>}
     */
    public function loadThreads(int $courseId, ?int $lessonId, bool $includeHidden = false): array
    {
        $db      = Database::connect();
        $builder = $db->table('discussions d')
            ->select('d.*, u.full_name')
            ->join('users u', 'u.id = d.user_id')
            ->where('d.course_id', $courseId)
            ->where('d.parent_id IS NULL');

        if ($lessonId !== null) {
            $builder->where('d.lesson_id', $lessonId);
        } else {
            $builder->where('d.lesson_id IS NULL');
        }
        if (! $includeHidden) {
            $builder->where('d.is_hidden', 0);
        }

        $top = $builder->orderBy('d.is_pinned', 'DESC')
            ->orderBy('d.created_at', 'ASC')
            ->get()
            ->getResultArray();

        foreach ($top as &$p) {
            $p['display_name'] = self::formatDisplayName((string) $p['full_name'], (string) $p['author_role']);
        }
        unset($p);

        $rBuilder = $db->table('discussions d')
            ->select('d.*, u.full_name')
            ->join('users u', 'u.id = d.user_id')
            ->where('d.course_id', $courseId)
            ->where('d.parent_id IS NOT NULL');

        if ($lessonId !== null) {
            $rBuilder->where('d.lesson_id', $lessonId);
        } else {
            $rBuilder->where('d.lesson_id IS NULL');
        }
        if (! $includeHidden) {
            $rBuilder->where('d.is_hidden', 0);
        }

        $repliesRaw = $rBuilder->orderBy('d.created_at', 'ASC')->get()->getResultArray();
        $replies    = [];
        foreach ($repliesRaw as $r) {
            $r['display_name']               = self::formatDisplayName((string) $r['full_name'], (string) $r['author_role']);
            $replies[(int) $r['parent_id']][] = $r;
        }

        return ['top' => $top, 'replies' => $replies];
    }

    private function isOwnerOrAdmin(?array $user, array $course): bool
    {
        if (! $user) {
            return false;
        }
        $isVerified = ($user['email_verified_at'] ?? null) !== null;
        if ($isVerified && in_array($user['role'] ?? '', ['admin', 'superadmin'], true)) {
            return true;
        }
        return $isVerified
            && ($user['tutor_status'] ?? '') === 'approved'
            && (int) ($course['tutor_id'] ?? 0) === (int) $user['id'];
    }

    private function canAccessCourseDiscussions(?array $user, array $course): bool
    {
        if (! $user) {
            return false;
        }
        if ($this->isOwnerOrAdmin($user, $course)) {
            return true;
        }
        $enr = (new EnrollmentModel())
            ->where(['user_id' => (int) $user['id'], 'course_id' => (int) $course['id'], 'status' => 'active'])
            ->first();
        if (! $enr) {
            return false;
        }
        return (new AccessService())->canViewCourse($user, $course);
    }
}
