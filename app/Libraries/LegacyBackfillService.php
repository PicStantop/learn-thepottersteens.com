<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Config\Marketplace;

/**
 * Idempotent backfill from the legacy database (`legacy` group)
 * into the unified database (`default` group).
 */
class LegacyBackfillService
{
    private BaseConnection $legacy;
    private BaseConnection $target;
    private Marketplace $config;

    /** @var array<string, array{created: int, skipped: int, reasons: array<string, int>}> */
    private array $report = [];

    /** @var array<int, int> */
    private array $tutorMap = [];

    /** @var array<int, int> */
    private array $studentMap = [];

    /** @var array<int, int> */
    private array $courseMap = [];

    /** @var array<int, int> */
    private array $lessonMap = [];

    /** @var array<int, int> */
    private array $assignmentMap = [];

    /** @var array<int, int> */
    private array $discussionMap = [];

    /** @var list<string> */
    private array $superadminEmails = [];

    /** @var list<string> */
    private array $adminEmails = [];

    private int $passwordResetsQueued = 0;
    private int $virtualIdCounter = -1;

    public function __construct(?BaseConnection $legacy = null, ?BaseConnection $target = null, ?Marketplace $config = null)
    {
        $this->legacy = $legacy ?? Database::connect('legacy');
        $this->target = $target ?? Database::connect('default');
        $this->config = $config ?? config('Marketplace');

        $this->superadminEmails = $this->parseEmailList($this->config->superadminEmails);
        $this->adminEmails      = $this->parseEmailList($this->config->adminEmails);
    }

    /** @return list<string> */
    private function parseEmailList(string $csv): array
    {
        return array_values(array_filter(array_map(
            static fn (string $e): string => strtolower(trim($e)),
            explode(',', $csv)
        )));
    }

    /**
     * Run the full backfill.
     *
     * @return array{dry_run: bool, password_resets_queued: int, tables: array<string, array{created: int, skipped: int, reasons: array<string, int>}>}
     */
    public function run(bool $dryRun = false, ?bool $queueTutorResets = null): array
    {
        $this->report               = [];
        $this->tutorMap             = [];
        $this->studentMap           = [];
        $this->courseMap            = [];
        $this->lessonMap            = [];
        $this->assignmentMap        = [];
        $this->discussionMap        = [];
        $this->passwordResetsQueued = 0;
        $this->virtualIdCounter     = -1;

        $queueTutors = $queueTutorResets ?? $this->config->queueTutorPasswordResetsOnBackfill;

        $this->preloadExistingMaps();

        if (! $dryRun) {
            $this->target->transException(true)->transStart();
        }

        try {
            $this->backfillTutors($dryRun, $queueTutors);
            $this->backfillStudents($dryRun);
            $this->backfillCourses($dryRun);
            $this->backfillStudentTrackEnrollments($dryRun);
            $this->backfillLessons($dryRun);
            $this->backfillLessonProgress($dryRun);
            $this->backfillAssignments($dryRun);
            $this->backfillSubmissions($dryRun);
            $this->backfillDiscussions($dryRun);
            $this->backfillCoupons($dryRun);
            $this->backfillTechverseEnrollments($dryRun);

            if (! $dryRun) {
                $this->target->transComplete();
            }
        } catch (\Throwable $e) {
            if (! $dryRun) {
                $this->target->transRollback();
            }
            throw $e;
        }

        return [
            'dry_run'                => $dryRun,
            'password_resets_queued' => $this->passwordResetsQueued,
            'tables'                 => $this->report,
        ];
    }

    private function preloadExistingMaps(): void
    {
        foreach ($this->target->table('users')->select('id, legacy_tutor_id, legacy_student_id')->get()->getResultArray() as $row) {
            if ($row['legacy_tutor_id'] !== null) {
                $this->tutorMap[(int) $row['legacy_tutor_id']] = (int) $row['id'];
            }
            if ($row['legacy_student_id'] !== null) {
                $this->studentMap[(int) $row['legacy_student_id']] = (int) $row['id'];
            }
        }
        foreach ($this->target->table('courses')->select('id, legacy_course_id')->where('legacy_course_id IS NOT NULL')->get()->getResultArray() as $row) {
            $this->courseMap[(int) $row['legacy_course_id']] = (int) $row['id'];
        }
        foreach ($this->target->table('lessons')->select('id, legacy_lesson_id')->where('legacy_lesson_id IS NOT NULL')->get()->getResultArray() as $row) {
            $this->lessonMap[(int) $row['legacy_lesson_id']] = (int) $row['id'];
        }
        foreach ($this->target->table('assignments')->select('id, legacy_assignment_id')->where('legacy_assignment_id IS NOT NULL')->get()->getResultArray() as $row) {
            $this->assignmentMap[(int) $row['legacy_assignment_id']] = (int) $row['id'];
        }
        foreach ($this->target->table('discussions')->select('id, legacy_discussion_id')->where('legacy_discussion_id IS NOT NULL')->get()->getResultArray() as $row) {
            $this->discussionMap[(int) $row['legacy_discussion_id']] = (int) $row['id'];
        }
    }

    private function record(string $table, bool $created, string $reason = ''): void
    {
        if (! isset($this->report[$table])) {
            $this->report[$table] = ['created' => 0, 'skipped' => 0, 'reasons' => []];
        }
        if ($created) {
            $this->report[$table]['created']++;
            return;
        }
        $this->report[$table]['skipped']++;
        if ($reason !== '') {
            $this->report[$table]['reasons'][$reason] = ($this->report[$table]['reasons'][$reason] ?? 0) + 1;
        }
    }

    private function sanitizeDate(?string $dt): string
    {
        if ($dt === null || $dt === '' || str_starts_with($dt, '0000-00-00')) {
            return date('Y-m-d H:i:s');
        }
        return $dt;
    }

    private function roleForEmail(string $email): string
    {
        $normalized = strtolower(trim($email));
        if (in_array($normalized, $this->superadminEmails, true)) {
            return 'superadmin';
        }
        if (in_array($normalized, $this->adminEmails, true)) {
            return 'admin';
        }
        return 'learner';
    }

    private function backfillTutors(bool $dryRun, bool $queueTutorResets): void
    {
        $rows = $this->legacy->table('tutors')->orderBy('id', 'ASC')->get()->getResultArray();
        $now  = date('Y-m-d H:i:s');
        foreach ($rows as $r) {
            $legacyId = (int) $r['id'];
            $email    = strtolower(trim((string) $r['email']));

            if (isset($this->tutorMap[$legacyId])) {
                $this->record('tutors', false, 'already_backfilled');
                continue;
            }

            $existing = $this->target->table('users')->where('LOWER(email)', $email)->get()->getRowArray();
            if ($existing) {
                $userId = (int) $existing['id'];
                if (! $dryRun) {
                    $this->target->table('users')->where('id', $userId)->update([
                        'legacy_tutor_id'  => $legacyId,
                        'tutor_status'     => 'approved',
                        'tutor_bio'        => $existing['tutor_bio'] ?? $r['bio'],
                        'tutor_photo_path' => $existing['tutor_photo_path'] ?? $r['photo_path'],
                    ]);
                }
                $this->tutorMap[$legacyId] = $userId;
                $this->record('tutors', false, 'merged_with_existing_email');
                continue;
            }

            if ($dryRun) {
                $this->tutorMap[$legacyId] = $this->virtualIdCounter--;
                if ($queueTutorResets) {
                    $this->passwordResetsQueued++;
                }
                $this->record('tutors', true);
                $this->record('tutor_applications', true);
                continue;
            }

            $this->target->table('users')->insert([
                'full_name'         => trim((string) $r['full_name']),
                'email'             => $email,
                'email_verified_at' => $now,
                'password_hash'     => (string) $r['password_hash'],
                'role'              => $this->roleForEmail($email),
                'tutor_status'      => 'approved',
                'tutor_bio'         => $r['bio'],
                'tutor_photo_path'  => $r['photo_path'],
                'is_active'         => (int) $r['is_active'],
                'legacy_tutor_id'   => $legacyId,
                'migrated_at'       => $now,
                'last_login'        => $r['last_login'],
                'created_at'        => $this->sanitizeDate($r['created_at'] ?? null),
            ]);
            $userId = (int) $this->target->insertID();
            $this->tutorMap[$legacyId] = $userId;

            $this->target->table('tutor_applications')->insert([
                'user_id'      => $userId,
                'bio'          => (string) ($r['bio'] ?: 'Legacy cohort tutor: ' . $r['track']),
                'expertise'    => (string) $r['track'],
                'status'       => 'approved',
                'review_notes' => 'Backfilled from legacy tutors table',
                'reviewed_at'  => $now,
            ]);

            if ($queueTutorResets) {
                $rawToken = bin2hex(random_bytes(32));
                $this->target->table('password_resets')->insert([
                    'email'      => $email,
                    'token'      => hash('sha256', $rawToken),
                    'expires_at' => date('Y-m-d H:i:s', strtotime('+7 days')),
                    'used'       => 0,
                ]);
                $this->passwordResetsQueued++;
            }

            $this->record('tutors', true);
            $this->record('tutor_applications', true);
        }
    }

    private function backfillStudents(bool $dryRun): void
    {
        $rows = $this->legacy->table('students')->orderBy('id', 'ASC')->get()->getResultArray();
        $grandfatherConsent = $this->config->guardianConsentPolicy === 'grandfather';
        $now = date('Y-m-d H:i:s');

        foreach ($rows as $r) {
            $legacyId = (int) $r['id'];
            $email    = strtolower(trim((string) $r['email']));

            if (isset($this->studentMap[$legacyId])) {
                $this->record('students', false, 'already_backfilled');
                continue;
            }

            $mustChange = (int) ($r['must_change_pass'] ?? 0) === 1;
            $pwHash     = $mustChange ? ('!RESET_REQUIRED!' . bin2hex(random_bytes(16))) : (string) $r['password_hash'];

            $existing = $this->target->table('users')->where('LOWER(email)', $email)->get()->getRowArray();
            if ($existing) {
                $userId = (int) $existing['id'];
                if (! $dryRun) {
                    $this->target->table('users')->where('id', $userId)->update([
                        'legacy_student_id' => $legacyId,
                    ]);
                }
                $this->studentMap[$legacyId] = $userId;
                $this->record('students', false, 'merged_with_existing_email');
                continue;
            }

            if ($dryRun) {
                $this->studentMap[$legacyId] = $this->virtualIdCounter--;
                if ($mustChange) {
                    $this->passwordResetsQueued++;
                }
                $this->record('students', true);
                continue;
            }

            $this->target->table('users')->insert([
                'full_name'               => trim((string) $r['full_name']),
                'email'                   => $email,
                'email_verified_at'       => $now,
                'phone'                   => $r['phone'] !== '' ? $r['phone'] : null,
                'password_hash'           => $pwHash,
                'dob'                     => null,
                'guardian_consent'        => $grandfatherConsent ? 1 : 0,
                'guardian_consent_at'     => $grandfatherConsent ? $now : null,
                'guardian_consent_source' => 'legacy_program',
                'role'                    => $this->roleForEmail($email),
                'tutor_status'            => 'none',
                'is_active'               => (int) $r['is_active'],
                'legacy_student_id'       => $legacyId,
                'migrated_at'             => $now,
                'last_login'              => $r['last_login'],
                'created_at'              => $this->sanitizeDate($r['created_at'] ?? null),
            ]);
            $userId = (int) $this->target->insertID();
            $this->studentMap[$legacyId] = $userId;

            if ($mustChange) {
                $rawToken = bin2hex(random_bytes(32));
                $this->target->table('password_resets')->insert([
                    'email'      => $email,
                    'token'      => hash('sha256', $rawToken),
                    'expires_at' => date('Y-m-d H:i:s', strtotime('+7 days')),
                    'used'       => 0,
                ]);
                $this->passwordResetsQueued++;
            }

            $this->record('students', true);
        }
    }

    private function backfillCourses(bool $dryRun): void
    {
        $rows = $this->legacy->table('courses')->orderBy('id', 'ASC')->get()->getResultArray();
        foreach ($rows as $r) {
            $legacyId = (int) $r['id'];
            if (isset($this->courseMap[$legacyId])) {
                $this->record('courses', false, 'already_backfilled');
                continue;
            }

            $tutorId = null;
            if ($r['tutor_id'] !== null && isset($this->tutorMap[(int) $r['tutor_id']])) {
                $tutorId = $this->tutorMap[(int) $r['tutor_id']];
            }

            if ($dryRun) {
                $this->courseMap[$legacyId] = $this->virtualIdCounter--;
                $this->record('courses', true);
                continue;
            }

            $this->target->table('courses')->insert([
                'public_token'      => bin2hex(random_bytes(16)),
                'tutor_id'          => $tutorId,
                'delivery_type'     => 'cohort',
                'track'             => $r['track'],
                'category'          => $r['track'],
                'level'             => 'beginner',
                'title'             => $r['title'],
                'description'       => $r['description'],
                'price_kobo'        => 0,
                'is_platform_owned' => 1,
                'status'            => ((int) $r['is_active'] === 1) ? 'published' : 'unpublished',
                'legacy_course_id'  => $legacyId,
                'created_at'        => $this->sanitizeDate($r['created_at'] ?? null),
            ]);
            $this->courseMap[$legacyId] = (int) $this->target->insertID();
            $this->record('courses', true);
        }
    }

    private function backfillStudentTrackEnrollments(bool $dryRun): void
    {
        $legacyCourses = $this->legacy->table('courses')->get()->getResultArray();
        $trackToLegacyCourse = [];
        foreach ($legacyCourses as $c) {
            $trackToLegacyCourse[strtolower(trim((string) $c['track']))] = (int) $c['id'];
        }

        $students = $this->legacy->table('students')->orderBy('id', 'ASC')->get()->getResultArray();
        foreach ($students as $s) {
            $legacySid = (int) $s['id'];
            $trackKey  = strtolower(trim((string) $s['track']));

            if (! isset($this->studentMap[$legacySid])) {
                $this->record('enrollments', false, 'student_not_mapped');
                continue;
            }
            if (! isset($trackToLegacyCourse[$trackKey]) || ! isset($this->courseMap[$trackToLegacyCourse[$trackKey]])) {
                $this->record('enrollments', false, 'no_matching_course_for_track:' . $trackKey);
                continue;
            }

            $userId   = $this->studentMap[$legacySid];
            $courseId = $this->courseMap[$trackToLegacyCourse[$trackKey]];

            if (! $dryRun) {
                $exists = $this->target->table('enrollments')
                    ->where(['user_id' => $userId, 'course_id' => $courseId])
                    ->get()->getRowArray();
                if ($exists) {
                    $this->record('enrollments', false, 'already_enrolled');
                    continue;
                }

                $this->target->table('enrollments')->insert([
                    'user_id'     => $userId,
                    'course_id'   => $courseId,
                    'source'      => 'admin',
                    'status'      => 'active',
                    'enrolled_at' => $this->sanitizeDate($s['created_at'] ?? null),
                ]);
            }
            $this->record('enrollments', true);
        }
    }

    private function backfillLessons(bool $dryRun): void
    {
        $rows = $this->legacy->table('lessons')->orderBy('id', 'ASC')->get()->getResultArray();
        foreach ($rows as $r) {
            $legacyId = (int) $r['id'];
            if (isset($this->lessonMap[$legacyId])) {
                $this->record('lessons', false, 'already_backfilled');
                continue;
            }

            $legacyCid = (int) $r['course_id'];
            if (! isset($this->courseMap[$legacyCid])) {
                $this->record('lessons', false, 'course_not_mapped');
                continue;
            }

            $status = strtolower(trim((string) $r['bunny_status']));
            if ($status === 'ready') {
                $status = 'encoded';
            }

            $createdBy = null;
            if ($r['created_by'] !== null && isset($this->tutorMap[(int) $r['created_by']])) {
                $createdBy = $this->tutorMap[(int) $r['created_by']];
            }

            if ($dryRun) {
                $this->lessonMap[$legacyId] = $this->virtualIdCounter--;
                $this->record('lessons', true);
                continue;
            }

            $this->target->table('lessons')->insert([
                'public_token'     => bin2hex(random_bytes(16)),
                'course_id'        => $this->courseMap[$legacyCid],
                'title'            => $r['title'],
                'description'      => $r['description'],
                'bunny_video_id'   => $r['bunny_video_id'],
                'bunny_status'     => $status,
                'duration_secs'    => $r['duration_secs'],
                'order_index'      => (int) $r['order_index'],
                'is_preview'       => 0,
                'is_published'     => (int) $r['is_published'],
                'created_by'       => $createdBy,
                'legacy_lesson_id' => $legacyId,
                'created_at'       => $this->sanitizeDate($r['created_at'] ?? null),
            ]);
            $this->lessonMap[$legacyId] = (int) $this->target->insertID();
            $this->record('lessons', true);
        }
    }

    private function backfillLessonProgress(bool $dryRun): void
    {
        $rows = $this->legacy->table('lesson_progress')->orderBy('id', 'ASC')->get()->getResultArray();
        foreach ($rows as $r) {
            $uid = $this->studentMap[(int) $r['student_id']] ?? null;
            $lid = $this->lessonMap[(int) $r['lesson_id']] ?? null;
            if ($uid === null || $lid === null) {
                $this->record('lesson_progress', false, 'user_or_lesson_not_mapped');
                continue;
            }

            if (! $dryRun) {
                $exists = $this->target->table('lesson_progress')
                    ->where(['user_id' => $uid, 'lesson_id' => $lid])
                    ->get()->getRowArray();
                if ($exists) {
                    $this->record('lesson_progress', false, 'already_backfilled');
                    continue;
                }
                $this->target->table('lesson_progress')->insert([
                    'user_id'      => $uid,
                    'lesson_id'    => $lid,
                    'watched_pct'  => (int) $r['watched_pct'],
                    'completed'    => (int) $r['completed'],
                    'last_watched' => $this->sanitizeDate($r['last_watched'] ?? null),
                ]);
            }
            $this->record('lesson_progress', true);
        }
    }

    private function backfillAssignments(bool $dryRun): void
    {
        $rows = $this->legacy->table('assignments')->orderBy('id', 'ASC')->get()->getResultArray();
        foreach ($rows as $r) {
            $legacyId = (int) $r['id'];
            if (isset($this->assignmentMap[$legacyId])) {
                $this->record('assignments', false, 'already_backfilled');
                continue;
            }

            $cid = $this->courseMap[(int) $r['course_id']] ?? null;
            if ($cid === null) {
                $this->record('assignments', false, 'course_not_mapped');
                continue;
            }

            $lid = $r['lesson_id'] !== null ? ($this->lessonMap[(int) $r['lesson_id']] ?? null) : null;

            if ($dryRun) {
                $this->assignmentMap[$legacyId] = $this->virtualIdCounter--;
                $this->record('assignments', true);
                continue;
            }

            $this->target->table('assignments')->insert([
                'course_id'            => $cid,
                'lesson_id'            => $lid,
                'title'                => $r['title'],
                'description'          => $r['description'],
                'due_date'             => $r['due_date'],
                'max_score'            => (int) $r['max_score'],
                'is_active'            => (int) $r['is_active'],
                'legacy_assignment_id' => $legacyId,
                'created_at'           => $this->sanitizeDate($r['created_at'] ?? null),
            ]);
            $this->assignmentMap[$legacyId] = (int) $this->target->insertID();
            $this->record('assignments', true);
        }
    }

    private function backfillSubmissions(bool $dryRun): void
    {
        $rows = $this->legacy->table('assignment_submissions')->orderBy('id', 'ASC')->get()->getResultArray();
        foreach ($rows as $r) {
            $legacyId = (int) $r['id'];
            $aid      = $this->assignmentMap[(int) $r['assignment_id']] ?? null;
            $uid      = $this->studentMap[(int) $r['student_id']] ?? null;

            if ($aid === null || $uid === null) {
                $this->record('assignment_submissions', false, 'assignment_or_user_not_mapped');
                continue;
            }

            if (! $dryRun) {
                $exists = $this->target->table('assignment_submissions')
                    ->where('legacy_submission_id', $legacyId)
                    ->get()->getRowArray();
                if ($exists) {
                    $this->record('assignment_submissions', false, 'already_backfilled');
                    continue;
                }

                $this->target->table('assignment_submissions')->insert([
                    'assignment_id'        => $aid,
                    'user_id'              => $uid,
                    'content'              => $r['content'],
                    'file_path'            => $r['file_path'],
                    'file_original_name'   => $r['file_original_name'],
                    'file_url'             => $r['file_url'],
                    'score'                => $r['score'],
                    'feedback'             => $r['feedback'],
                    'status'               => $r['status'],
                    'submitted_at'         => $this->sanitizeDate($r['submitted_at'] ?? null),
                    'graded_at'            => $r['graded_at'],
                    'legacy_submission_id' => $legacyId,
                ]);
            }
            $this->record('assignment_submissions', true);
        }
    }

    private function backfillDiscussions(bool $dryRun): void
    {
        $rows = $this->legacy->table('discussions')
            ->orderBy('parent_id IS NOT NULL', 'ASC', false)
            ->orderBy('id', 'ASC')
            ->get()->getResultArray();

        foreach ($rows as $r) {
            $legacyId = (int) $r['id'];
            if (isset($this->discussionMap[$legacyId])) {
                $this->record('discussions', false, 'already_backfilled');
                continue;
            }

            $cid = $this->courseMap[(int) $r['course_id']] ?? null;
            $uid = ($r['author_type'] === 'tutor')
                ? ($this->tutorMap[(int) $r['author_id']] ?? null)
                : ($this->studentMap[(int) $r['author_id']] ?? null);

            if ($cid === null || $uid === null) {
                $this->record('discussions', false, 'course_or_author_not_mapped');
                continue;
            }

            $lid      = $r['lesson_id'] !== null ? ($this->lessonMap[(int) $r['lesson_id']] ?? null) : null;
            $parentId = $r['parent_id'] !== null ? ($this->discussionMap[(int) $r['parent_id']] ?? null) : null;

            if ($dryRun) {
                $this->discussionMap[$legacyId] = $this->virtualIdCounter--;
                $this->record('discussions', true);
                continue;
            }

            $this->target->table('discussions')->insert([
                'course_id'            => $cid,
                'lesson_id'            => $lid,
                'user_id'              => $uid,
                'author_role'          => ($r['author_type'] === 'tutor') ? 'tutor' : 'learner',
                'parent_id'            => $parentId,
                'content'              => $r['content'],
                'is_pinned'            => (int) $r['is_pinned'],
                'is_hidden'            => 0,
                'legacy_discussion_id' => $legacyId,
                'created_at'           => $this->sanitizeDate($r['created_at'] ?? null),
            ]);
            $this->discussionMap[$legacyId] = (int) $this->target->insertID();
            $this->record('discussions', true);
        }
    }

    private function backfillCoupons(bool $dryRun): void
    {
        $rows = $this->legacy->table('techverse_coupons')->orderBy('id', 'ASC')->get()->getResultArray();
        foreach ($rows as $r) {
            $legacyId = (int) $r['id'];
            $code     = strtoupper(trim((string) $r['code']));

            $exists = $this->target->table('coupons')
                ->where('legacy_coupon_id', $legacyId)
                ->orWhere('code', $code)
                ->get()->getRowArray();

            if ($exists) {
                $this->record('coupons', false, 'already_backfilled');
                continue;
            }

            if (! $dryRun) {
                $this->target->table('coupons')->insert([
                    'code'             => $code,
                    'course_id'        => null,
                    'created_by'       => null,
                    'discount_type'    => 'flat',
                    'discount_value'   => (int) $r['discount_amount'] * 100,
                    'max_uses'         => (int) $r['max_uses'],
                    'uses_count'       => (int) $r['uses_count'],
                    'is_active'        => (int) $r['is_active'],
                    'note'             => $r['note'],
                    'legacy_coupon_id' => $legacyId,
                    'created_at'       => $this->sanitizeDate($r['created_at'] ?? null),
                ]);
            }
            $this->record('coupons', true);
        }
    }

    private function backfillTechverseEnrollments(bool $dryRun): void
    {
        $rows = $this->legacy->table('techverse_enrollments')->orderBy('id', 'ASC')->get()->getResultArray();
        foreach ($rows as $r) {
            if (($r['paystack_status'] ?? '') !== 'success') {
                $this->record('techverse_enrollments', false, 'status_not_success');
                continue;
            }

            $ref = trim((string) $r['paystack_ref']);
            if ($this->target->table('payments')->where('reference', $ref)->get()->getRowArray()) {
                $this->record('techverse_enrollments', false, 'duplicate_reference');
                continue;
            }

            $trackKey = strtolower(trim((string) $r['track']));
            $course   = $this->target->table('courses')->where('LOWER(TRIM(track))', $trackKey)->get()->getRowArray();
            if (! $course) {
                $this->record('techverse_enrollments', false, 'no_matching_course');
                continue;
            }

            if ($dryRun) {
                $this->record('techverse_enrollments', true);
                continue;
            }

            $email = strtolower(trim((string) $r['email']));
            $user  = $this->target->table('users')->where('LOWER(email)', $email)->get()->getRowArray();
            if (! $user) {
                $this->target->table('users')->insert([
                    'full_name'     => trim((string) $r['full_name']),
                    'email'         => $email,
                    'phone'         => $r['phone'],
                    'password_hash' => '!RESET_REQUIRED!' . bin2hex(random_bytes(16)),
                    'role'          => $this->roleForEmail($email),
                    'tutor_status'  => 'none',
                    'is_active'     => 1,
                ]);
                $userId = (int) $this->target->insertID();
                $this->target->table('password_resets')->insert([
                    'email'      => $email,
                    'token'      => bin2hex(random_bytes(32)),
                    'expires_at' => date('Y-m-d H:i:s', strtotime('+7 days')),
                    'used'       => 0,
                ]);
                $this->passwordResetsQueued++;
            } else {
                $userId = (int) $user['id'];
            }

            $this->target->table('payments')->insert([
                'user_id'          => $userId,
                'course_id'        => (int) $course['id'],
                'reference'        => $ref,
                'provider'         => 'paystack',
                'base_amount_kobo' => (int) $r['base_amount'] * 100,
                'discount_kobo'    => (int) $r['coupon_discount'] * 100,
                'amount_paid_kobo' => (int) $r['amount_paid'] * 100,
                'currency'         => 'NGN',
                'status'           => 'paid',
                'paid_at'          => $this->sanitizeDate($r['created_at'] ?? null),
                'created_at'       => $this->sanitizeDate($r['created_at'] ?? null),
            ]);
            $paymentId = (int) $this->target->insertID();

            $exists = $this->target->table('enrollments')
                ->where(['user_id' => $userId, 'course_id' => (int) $course['id']])
                ->get()->getRowArray();
            if (! $exists) {
                $this->target->table('enrollments')->insert([
                    'user_id'     => $userId,
                    'course_id'   => (int) $course['id'],
                    'source'      => 'techverse',
                    'status'      => 'active',
                    'payment_id'  => $paymentId,
                    'enrolled_at' => $this->sanitizeDate($r['created_at'] ?? null),
                ]);
            }

            $this->record('techverse_enrollments', true);
        }
    }
}
