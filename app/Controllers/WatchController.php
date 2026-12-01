<?php

namespace App\Controllers;

use App\Libraries\AccessService;
use App\Libraries\BunnyService;
use App\Models\CourseModel;
use App\Models\LessonModel;
use App\Models\LessonProgressModel;
use App\Models\UserModel;
use CodeIgniter\Exceptions\PageNotFoundException;

class WatchController extends BaseController
{
    public function show(string $lessonPublicToken)
    {
        $lesson = (new LessonModel())->where('public_token', $lessonPublicToken)->first();
        if (! $lesson) {
            throw PageNotFoundException::forPageNotFound();
        }

        $course = (new CourseModel())->find((int) $lesson['course_id']);
        if (! $course) {
            throw PageNotFoundException::forPageNotFound();
        }

        $userId = (int) session()->get('user_id');
        $user   = $userId ? (new UserModel())->find($userId) : null;

        $access   = new AccessService();
        $decision = $access->canWatch($user, $course, $lesson);

        if (! $decision['allowed']) {
            if ($decision['reason'] === 'not_authenticated') {
                return redirect()->to('/login?next=' . rawurlencode('/watch/' . $lessonPublicToken));
            }
            if ($decision['reason'] === 'unpublished') {
                throw PageNotFoundException::forPageNotFound();
            }
            return service('response')->setStatusCode(403)->setBody('Access denied: enrolment required to watch this lesson.');
        }

        $allLessons = (new LessonModel())
            ->where('course_id', (int) $course['id'])
            ->where('is_published', 1)
            ->orderBy('order_index', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        $prevLesson = null;
        $nextLesson = null;
        foreach ($allLessons as $i => $l) {
            if ((int) $l['id'] === (int) $lesson['id']) {
                $prevLesson = $i > 0 ? $allLessons[$i - 1] : null;
                $nextLesson = $i < count($allLessons) - 1 ? $allLessons[$i + 1] : null;
                break;
            }
        }

        $watchedPct = 0;
        if ($decision['can_record_progress']) {
            $prog = (new LessonProgressModel())
                ->where('user_id', $userId)
                ->where('lesson_id', (int) $lesson['id'])
                ->first();
            $watchedPct = (int) ($prog['watched_pct'] ?? 0);
        }

        $embedUrl = null;
        if (! empty($lesson['bunny_video_id']) && $lesson['bunny_status'] === 'encoded') {
            $embedUrl = (new BunnyService())->embedUrl((string) $lesson['bunny_video_id']);
        }

        return view('watch/show', [
            'course'            => $course,
            'lesson'            => $lesson,
            'allLessons'        => $allLessons,
            'prevLesson'        => $prevLesson,
            'nextLesson'        => $nextLesson,
            'watchedPct'        => $watchedPct,
            'canRecordProgress' => $decision['can_record_progress'],
            'embedUrl'          => $embedUrl,
        ]);
    }
}
