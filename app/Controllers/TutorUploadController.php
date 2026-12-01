<?php

namespace App\Controllers;

use App\Libraries\BunnyService;
use App\Models\CourseModel;
use App\Models\LessonModel;
use App\Models\UserModel;

class TutorUploadController extends BaseController
{
    public function uploadUrl(string $courseToken, int $lessonId, ?BunnyService $bunny = null)
    {
        $userId = (int) session()->get('user_id');
        $user   = $userId ? (new UserModel())->find($userId) : null;

        if (! $user || ($user['email_verified_at'] ?? null) === null || ($user['tutor_status'] ?? '') !== 'approved') {
            return $this->response->setStatusCode(403)->setJSON(['ok' => false, 'error' => 'Verified approved tutor required.']);
        }

        $course = (new CourseModel())->where('public_token', $courseToken)->first();
        if (! $course) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false, 'error' => 'Course not found.']);
        }
        if ((int) $course['tutor_id'] !== $userId) {
            return $this->response->setStatusCode(403)->setJSON(['ok' => false, 'error' => 'You do not own this course.']);
        }

        $lesson = (new LessonModel())->where(['id' => $lessonId, 'course_id' => (int) $course['id']])->first();
        if (! $lesson) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false, 'error' => 'Lesson not found.']);
        }

        $config    = config('Marketplace');
        $json      = $this->request->getJSON(true);
        $sizeBytes = (int) ($this->request->getPost('file_size_bytes') ?? ($json['file_size_bytes'] ?? 0));
        $maxBytes  = $config->bunnyMaxVideoMb * 1024 * 1024;
        if ($sizeBytes > $maxBytes) {
            return $this->response->setStatusCode(422)->setJSON([
                'ok'    => false,
                'error' => 'Video exceeds maximum allowed size of ' . $config->bunnyMaxVideoMb . ' MB.',
            ]);
        }

        $bunny = $bunny ?? new BunnyService($config);
        $title = $course['title'] . ' - ' . $lesson['title'];

        $videoId = (string) ($lesson['bunny_video_id'] ?? '');
        if ($videoId === '') {
            $created = $bunny->createVideo($title);
            if (! $created['ok']) {
                return $this->response->setStatusCode(502)->setJSON(['ok' => false, 'error' => $created['error'] ?? 'Bunny createVideo failed']);
            }
            $videoId = (string) $created['video_id'];
            (new LessonModel())->update($lessonId, [
                'bunny_video_id' => $videoId,
                'bunny_status'   => 'processing',
            ]);
        }

        $tus = $bunny->tusUploadParams($videoId);

        return $this->response->setJSON([
            'ok'  => true,
            'tus' => $tus,
        ]);
    }
}
