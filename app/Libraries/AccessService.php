<?php

namespace App\Libraries;

use App\Models\EnrollmentModel;
use App\Models\UserModel;

/**
 * Centralized access control for watching lessons and recording progress.
 *
 * Unpublished / Rejected Course Rule:
 * - New visitors and non-enrolled users see 404 / are denied.
 * - Existing active enrollees KEEP access to published lessons when a course is
 *   unpublished or rejected, UNLESS the course's tutor has been suspended
 *   (`tutor_status = 'suspended'`), in which case access is denied for everyone
 *   except verified admins.
 *
 * Access Matrix for canWatch():
 * | Caller | Published + Preview | Published + Non-Preview | Unpublished Course (Tutor Active) | Unpublished Course (Tutor Suspended) |
 * |---|---|---|---|---|
 * | Logged out | DENY | DENY | DENY | DENY |
 * | Verified Admin / Superadmin | ALLOW | ALLOW | ALLOW | ALLOW |
 * | Verified Course Owner (approved) | ALLOW | ALLOW | ALLOW | DENY (suspended) |
 * | Active Enrolled Learner | ALLOW (progress=yes) | ALLOW (progress=yes) | ALLOW (progress=yes) | DENY |
 * | Revoked Enrollment | DENY | DENY | DENY | DENY |
 * | Not Enrolled (or Other Tutor) | ALLOW (progress=no) | DENY | DENY | DENY |
 */
class AccessService
{
    private EnrollmentModel $enrollments;
    private UserModel $users;

    public function __construct(?EnrollmentModel $enrollments = null, ?UserModel $users = null)
    {
        $this->enrollments = $enrollments ?? new EnrollmentModel();
        $this->users       = $users ?? new UserModel();
    }

    /**
     * @return array{allowed: bool, reason: string, can_record_progress: bool}
     */
    public function canWatch(?array $user, array $course, array $lesson, ?array $enrollment = null): array
    {
        if (! $user || empty($user['id']) || ! (int) ($user['is_active'] ?? 1)) {
            return ['allowed' => false, 'reason' => 'not_authenticated', 'can_record_progress' => false];
        }

        // Confirm the lesson actually belongs to the provided course
        if ((int) ($lesson['course_id'] ?? 0) !== (int) ($course['id'] ?? -1)) {
            return ['allowed' => false, 'reason' => 'lesson_course_mismatch', 'can_record_progress' => false];
        }

        $userId     = (int) $user['id'];
        $isVerified = ($user['email_verified_at'] ?? null) !== null;
        $isAdmin    = $isVerified && in_array($user['role'] ?? '', ['admin', 'superadmin'], true);
        $isOwner    = $isVerified
            && ($user['tutor_status'] ?? '') === 'approved'
            && (int) ($course['tutor_id'] ?? 0) === $userId;

        if ($isAdmin) {
            return ['allowed' => true, 'reason' => 'admin', 'can_record_progress' => false];
        }

        // Check if the course tutor is suspended
        $tutorSuspended = false;
        if (! empty($course['tutor_id'])) {
            $tutor          = $this->users->select('tutor_status')->find((int) $course['tutor_id']);
            $tutorSuspended = ($tutor['tutor_status'] ?? '') === 'suspended';
        }

        if ($tutorSuspended) {
            return ['allowed' => false, 'reason' => 'tutor_suspended', 'can_record_progress' => false];
        }

        $coursePublished = ($course['status'] ?? '') === 'published';
        $lessonPublished = (int) ($lesson['is_published'] ?? 0) === 1;

        if ($isOwner) {
            return ['allowed' => true, 'reason' => 'owner', 'can_record_progress' => false];
        }

        if (! $lessonPublished) {
            return ['allowed' => false, 'reason' => 'unpublished', 'can_record_progress' => false];
        }

        if ($enrollment === null) {
            $enrollment = $this->enrollments
                ->where('user_id', $userId)
                ->where('course_id', (int) $course['id'])
                ->first();
        }

        if ($enrollment !== null) {
            if (($enrollment['status'] ?? '') === 'revoked') {
                return ['allowed' => false, 'reason' => 'enrollment_revoked', 'can_record_progress' => false];
            }
            if (($enrollment['status'] ?? '') === 'active') {
                // Active enrollees keep access even if course was later unpublished/rejected (unless tutor suspended)
                return ['allowed' => true, 'reason' => 'enrolled', 'can_record_progress' => true];
            }
        }

        if (! $coursePublished) {
            return ['allowed' => false, 'reason' => 'unpublished', 'can_record_progress' => false];
        }

        if ((int) ($lesson['is_preview'] ?? 0) === 1) {
            return ['allowed' => true, 'reason' => 'preview', 'can_record_progress' => false];
        }

        return ['allowed' => false, 'reason' => 'not_enrolled', 'can_record_progress' => false];
    }

    public function canViewCourse(?array $user, array $course): bool
    {
        if (($course['status'] ?? '') === 'published') {
            return true;
        }
        if (! $user || empty($user['id'])) {
            return false;
        }
        $userId     = (int) $user['id'];
        $isVerified = ($user['email_verified_at'] ?? null) !== null;
        if ($isVerified && in_array($user['role'] ?? '', ['admin', 'superadmin'], true)) {
            return true;
        }
        if ($isVerified && ($user['tutor_status'] ?? '') === 'approved' && (int) ($course['tutor_id'] ?? 0) === $userId) {
            return true;
        }
        // Existing active enrollees keep access unless tutor is suspended
        $enr = $this->enrollments->where('user_id', $userId)->where('course_id', (int) $course['id'])->first();
        if ($enr && ($enr['status'] ?? '') === 'active') {
            if (! empty($course['tutor_id'])) {
                $tutor = $this->users->select('tutor_status')->find((int) $course['tutor_id']);
                if (($tutor['tutor_status'] ?? '') === 'suspended') {
                    return false;
                }
            }
            return true;
        }
        return false;
    }

    public function canRecordProgress(?array $user, array $course, array $lesson, ?array $enrollment = null): bool
    {
        $decision = $this->canWatch($user, $course, $lesson, $enrollment);
        return $decision['allowed'] && $decision['can_record_progress'];
    }
}
