<?php

namespace App\Controllers;

use App\Libraries\AccessService;
use App\Models\CourseModel;
use App\Models\LessonModel;
use App\Models\LessonProgressModel;
use App\Models\UserModel;
use Config\Database;

class ProgressController extends BaseController
{
    public function update(string $lessonPublicToken)
    {
        $userId = (int) session()->get('user_id');
        $user   = $userId ? (new UserModel())->find($userId) : null;

        if (! $user) {
            return $this->response->setStatusCode(401)->setJSON(['ok' => false, 'error' => 'Not authenticated']);
        }

        $lesson = (new LessonModel())->where('public_token', $lessonPublicToken)->first();
        if (! $lesson) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false, 'error' => 'Lesson not found']);
        }

        $course = (new CourseModel())->find((int) $lesson['course_id']);
        if (! $course) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false, 'error' => 'Course not found']);
        }

        $access = new AccessService();
        if (! $access->canRecordProgress($user, $course, $lesson)) {
            return $this->response->setStatusCode(403)->setJSON(['ok' => false, 'error' => 'Active enrolment required']);
        }

        $watchedPct = min(100, max(0, (int) $this->request->getPost('watchedPct')));

        // Plausibility check when lesson duration is known and prior progress exists
        $durationSecs = (int) ($lesson['duration_secs'] ?? 0);
        if ($durationSecs > 0) {
            $existing = (new LessonProgressModel())
                ->where('user_id', $userId)
                ->where('lesson_id', (int) $lesson['id'])
                ->first();

            if ($existing) {
                $oldPct  = (int) $existing['watched_pct'];
                $elapsed = max(0, time() - strtotime((string) $existing['last_watched']));
                // Allow elapsed time + 30s buffer + 10% tolerance
                $maxGain = (int) ceil((($elapsed + 30) / $durationSecs) * 100) + 10;
                if (($watchedPct - $oldPct) > $maxGain) {
                    return $this->response->setStatusCode(422)->setJSON([
                        'ok'    => false,
                        'error' => 'Progress jump exceeds elapsed time.',
                    ]);
                }
            }
        }

        $completed = $watchedPct >= 85 ? 1 : 0;

        $db = Database::connect();
        $db->query(
            'INSERT INTO lesson_progress (user_id, lesson_id, watched_pct, completed, last_watched)
             VALUES (?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE
                watched_pct  = GREATEST(watched_pct, VALUES(watched_pct)),
                completed    = GREATEST(completed, VALUES(completed)),
                last_watched = NOW()',
            [$userId, (int) $lesson['id'], $watchedPct, $completed]
        );

        return $this->response->setJSON([
            'ok'          => true,
            'watched_pct' => $watchedPct,
            'completed'   => (bool) $completed,
        ]);
    }
}
