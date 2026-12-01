<?php

namespace App\Controllers;

use App\Libraries\BunnyService;
use App\Libraries\EmailQueueService;
use App\Models\CourseModel;
use App\Models\LessonModel;
use CodeIgniter\Exceptions\PageNotFoundException;

class TutorLessonController extends BaseController
{
    public function index(string $courseToken)
    {
        $course = $this->requireOwnedCourse($courseToken);
        if ($course instanceof \CodeIgniter\HTTP\ResponseInterface) {
            return $course;
        }

        $lessons = (new LessonModel())
            ->where('course_id', (int) $course['id'])
            ->orderBy('order_index', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        return view('tutor/lessons', [
            'course'  => $course,
            'lessons' => $lessons,
            'maxLessons' => config('Marketplace')->bunnyMaxLessonsPerCourse,
        ]);
    }

    public function store(string $courseToken)
    {
        $course = $this->requireOwnedCourse($courseToken);
        if ($course instanceof \CodeIgniter\HTTP\ResponseInterface) {
            return $course;
        }

        $lessonModel = new LessonModel();
        $config      = config('Marketplace');
        $count       = $lessonModel->where('course_id', (int) $course['id'])->countAllResults();
        if ($count >= $config->bunnyMaxLessonsPerCourse) {
            return redirect()->back()->with('error', 'Lesson limit reached (' . $config->bunnyMaxLessonsPerCourse . ' lessons max per course).');
        }

        $title = trim((string) $this->request->getPost('title'));
        if ($title === '') {
            return redirect()->back()->with('error', 'Lesson title is required.');
        }

        $isPublished = (int) ($this->request->getPost('is_published') ? 1 : 0);
        $isPreview   = (int) ($this->request->getPost('is_preview') ? 1 : 0);

        // Lessons added to a published course are visible immediately if published,
        // and flagged for admin review.
        $needsReview = ($course['status'] === 'published') ? 1 : 0;

        $lessonModel->insert([
            'public_token' => bin2hex(random_bytes(16)),
            'course_id'    => (int) $course['id'],
            'title'        => $title,
            'description'  => trim((string) $this->request->getPost('description')),
            'order_index'  => $count + 1,
            'is_preview'   => $isPreview,
            'is_published' => $isPublished,
            'needs_review' => $needsReview,
            'bunny_status' => 'pending',
            'created_by'   => (int) session()->get('user_id'),
        ]);

        if ($needsReview === 1) {
            (new EmailQueueService())->notifyAdmins(
                'New lesson added to published course: ' . $course['title'],
                '<p>A new lesson (<strong>' . esc($title) . '</strong>) was added to published course <strong>'
                . esc((string) $course['title']) . '</strong> and is queued for review.</p>'
            );
        }

        return redirect()->to('/tutor/courses/' . $courseToken . '/lessons')->with('success', 'Lesson added.');
    }

    public function update(string $courseToken, int $lessonId)
    {
        $course = $this->requireOwnedCourse($courseToken);
        if ($course instanceof \CodeIgniter\HTTP\ResponseInterface) {
            return $course;
        }

        $lesson = (new LessonModel())->where(['id' => $lessonId, 'course_id' => (int) $course['id']])->first();
        if (! $lesson) {
            throw PageNotFoundException::forPageNotFound();
        }

        $title = trim((string) $this->request->getPost('title'));
        if ($title === '') {
            return redirect()->back()->with('error', 'Lesson title is required.');
        }

        (new LessonModel())->update($lessonId, [
            'title'       => $title,
            'description' => trim((string) $this->request->getPost('description')),
        ]);

        return redirect()->to('/tutor/courses/' . $courseToken . '/lessons')->with('success', 'Lesson updated.');
    }

    public function reorder(string $courseToken)
    {
        $course = $this->requireOwnedCourse($courseToken);
        if ($course instanceof \CodeIgniter\HTTP\ResponseInterface) {
            return $course;
        }

        $order = $this->request->getPost('order');
        if (! is_array($order)) {
            $json  = $this->request->getJSON(true);
            $order = is_array($json['order'] ?? null) ? $json['order'] : [];
        }

        $lessonModel = new LessonModel();
        foreach (array_values($order) as $idx => $lid) {
            $lessonModel->where(['id' => (int) $lid, 'course_id' => (int) $course['id']])
                ->set(['order_index' => $idx + 1])
                ->update();
        }

        return $this->response->setJSON(['ok' => true]);
    }

    public function togglePublish(string $courseToken, int $lessonId)
    {
        $course = $this->requireOwnedCourse($courseToken);
        if ($course instanceof \CodeIgniter\HTTP\ResponseInterface) {
            return $course;
        }

        $lesson = (new LessonModel())->where(['id' => $lessonId, 'course_id' => (int) $course['id']])->first();
        if (! $lesson) {
            throw PageNotFoundException::forPageNotFound();
        }

        (new LessonModel())->update($lessonId, ['is_published' => (int) $lesson['is_published'] === 1 ? 0 : 1]);

        return redirect()->to('/tutor/courses/' . $courseToken . '/lessons')->with('success', 'Lesson publish state updated.');
    }

    public function togglePreview(string $courseToken, int $lessonId)
    {
        $course = $this->requireOwnedCourse($courseToken);
        if ($course instanceof \CodeIgniter\HTTP\ResponseInterface) {
            return $course;
        }

        $lesson = (new LessonModel())->where(['id' => $lessonId, 'course_id' => (int) $course['id']])->first();
        if (! $lesson) {
            throw PageNotFoundException::forPageNotFound();
        }

        (new LessonModel())->update($lessonId, ['is_preview' => (int) $lesson['is_preview'] === 1 ? 0 : 1]);

        return redirect()->to('/tutor/courses/' . $courseToken . '/lessons')->with('success', 'Lesson preview state updated.');
    }

    public function delete(string $courseToken, int $lessonId, ?BunnyService $bunny = null)
    {
        $course = $this->requireOwnedCourse($courseToken);
        if ($course instanceof \CodeIgniter\HTTP\ResponseInterface) {
            return $course;
        }

        $lesson = (new LessonModel())->where(['id' => $lessonId, 'course_id' => (int) $course['id']])->first();
        if (! $lesson) {
            throw PageNotFoundException::forPageNotFound();
        }

        if (! empty($lesson['bunny_video_id'])) {
            $bunny = $bunny ?? new BunnyService();
            $bunny->deleteVideo((string) $lesson['bunny_video_id']);
        }

        (new LessonModel())->delete($lessonId);

        return redirect()->to('/tutor/courses/' . $courseToken . '/lessons')->with('success', 'Lesson deleted.');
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
