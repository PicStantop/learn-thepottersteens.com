<?php

namespace App\Controllers;

use App\Libraries\AccessService;
use App\Models\AssignmentModel;
use App\Models\AssignmentSubmissionModel;
use App\Models\CourseModel;
use App\Models\EnrollmentModel;
use App\Models\UserModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;

class AssignmentController extends BaseController
{
    private const MAX_FILE_BYTES = 10485760; // 10 MB

    private const ALLOWED_EXTENSIONS = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'zip', 'txt'];

    private const EXTENSION_MIMES = [
        'pdf'  => ['application/pdf'],
        'doc'  => ['application/msword'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
        'zip'  => ['application/zip', 'application/x-zip-compressed'],
        'txt'  => ['text/plain'],
    ];

    private const DANGEROUS_SEGMENTS = [
        'php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'php8',
        'exe', 'sh', 'bat', 'cmd', 'js', 'html', 'htm', 'svg',
        'asp', 'aspx', 'jsp', 'cgi', 'pl', 'py', 'rb', 'htaccess',
    ];

    public function index(string $coursePublicToken)
    {
        $userId = (int) session()->get('user_id');
        $course = (new CourseModel())->where('public_token', $coursePublicToken)->first();
        if (! $course) {
            throw PageNotFoundException::forPageNotFound();
        }

        $enrollment = (new EnrollmentModel())
            ->where(['user_id' => $userId, 'course_id' => (int) $course['id'], 'status' => 'active'])
            ->first();

        if (! $enrollment) {
            return service('response')->setStatusCode(403)->setBody('Active enrolment required.');
        }

        $db          = Database::connect();
        $assignments = $db->table('assignments a')
            ->select('a.*, l.title AS lesson_title, l.public_token AS lesson_token,
                      s.id AS sub_id, s.status AS sub_status, s.score, s.feedback,
                      s.submitted_at, s.graded_at, s.content AS sub_content,
                      s.file_path, s.file_original_name, s.file_url')
            ->join('lessons l', 'l.id = a.lesson_id', 'left')
            ->join('assignment_submissions s', 's.assignment_id = a.id AND s.user_id = ' . $userId, 'left')
            ->where('a.course_id', (int) $course['id'])
            ->where('a.is_active', 1)
            ->orderBy('a.due_date', 'ASC')
            ->orderBy('a.created_at', 'ASC')
            ->get()
            ->getResultArray();

        return view('courses/assignments', [
            'course'      => $course,
            'assignments' => $assignments,
        ]);
    }

    public function submit(int $assignmentId)
    {
        $userId = (int) session()->get('user_id');
        $user   = (new UserModel())->find($userId);
        if (! $user) {
            return $this->response->setStatusCode(401)->setJSON(['ok' => false, 'error' => 'Not authenticated']);
        }

        $assignment = (new AssignmentModel())->where('is_active', 1)->find($assignmentId);
        if (! $assignment) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false, 'error' => 'Assignment not found']);
        }

        $course = (new CourseModel())->find((int) $assignment['course_id']);
        if (! $course) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false, 'error' => 'Course not found']);
        }

        $enrollment = (new EnrollmentModel())
            ->where(['user_id' => $userId, 'course_id' => (int) $course['id'], 'status' => 'active'])
            ->first();

        if (! $enrollment) {
            return $this->response->setStatusCode(403)->setJSON(['ok' => false, 'error' => 'Active enrolment required']);
        }

        // Check tutor suspension via AccessService
        $access = new AccessService();
        if (! $access->canViewCourse($user, $course)) {
            return $this->response->setStatusCode(403)->setJSON(['ok' => false, 'error' => 'Course access denied']);
        }

        // Late submission rule (per-assignment override, or global config default)
        $config     = config('Marketplace');
        $acceptLate = $assignment['accept_late'] !== null
            ? ((int) $assignment['accept_late'] === 1)
            : $config->allowLateAssignmentSubmissions;
        $isLate = ! empty($assignment['due_date']) && strtotime((string) $assignment['due_date']) < time();
        if ($isLate && ! $acceptLate) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'error' => 'Submission deadline has passed']);
        }

        $content = trim((string) $this->request->getPost('content'));
        $fileUrl = trim((string) $this->request->getPost('file_url'));
        $file    = $this->request->getFile('file');
        $hasFile = $file !== null && $file->getError() !== UPLOAD_ERR_NO_FILE;

        if ($content === '' && $fileUrl === '' && ! $hasFile) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'error' => 'Provide text, a URL, or a file']);
        }

        if ($fileUrl !== '' && ! $this->isValidHttpUrl($fileUrl)) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'error' => 'URL must be a valid http or https link']);
        }

        $submissions = new AssignmentSubmissionModel();
        $existing    = $submissions->where(['assignment_id' => $assignmentId, 'user_id' => $userId])->first();

        $filePath         = null;
        $fileOriginalName = null;

        if ($hasFile) {
            $validationError = $this->validateUploadedFile($file);
            if ($validationError !== null) {
                return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'error' => $validationError]);
            }

            $originalName = basename($file->getClientName());
            $ext          = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            $storedName   = bin2hex(random_bytes(16)) . '.' . $ext;
            $relDir       = 'uploads/assignments/' . $assignmentId . '/' . $userId;
            $absDir       = WRITEPATH . $relDir;

            if (! is_dir($absDir) && ! mkdir($absDir, 0755, true)) {
                return $this->response->setStatusCode(500)->setJSON(['ok' => false, 'error' => 'Could not create upload directory']);
            }

            if (ENVIRONMENT === 'testing' && ! is_uploaded_file($file->getTempName())) {
                if (! @copy($file->getTempName(), $absDir . DIRECTORY_SEPARATOR . $storedName)) {
                    return $this->response->setStatusCode(500)->setJSON(['ok' => false, 'error' => 'Failed to store uploaded file']);
                }
            } elseif (! $file->move($absDir, $storedName, true)) {
                return $this->response->setStatusCode(500)->setJSON(['ok' => false, 'error' => 'Failed to store uploaded file']);
            }
            $filePath         = $relDir . '/' . $storedName;
            $fileOriginalName = $originalName;
        }

        // Delete old file on resubmission if it was stored in writable/
        if ($existing && ! empty($existing['file_path'])) {
            $oldAbs = $this->resolveSafeFilePath((string) $existing['file_path']);
            if ($oldAbs !== null && is_file($oldAbs)) {
                @unlink($oldAbs);
            }
        }

        $wasGradedBefore = $existing && ($existing['status'] === 'graded' || (int) ($existing['was_graded_before_resubmit'] ?? 0) === 1);

        $data = [
            'assignment_id'              => $assignmentId,
            'user_id'                    => $userId,
            'content'                    => $content !== '' ? $content : null,
            'file_path'                  => $filePath,
            'file_original_name'         => $fileOriginalName,
            'file_url'                   => $fileUrl !== '' ? $fileUrl : null,
            'score'                      => null,
            'feedback'                   => null,
            'status'                     => 'submitted',
            'was_graded_before_resubmit' => $wasGradedBefore ? 1 : 0,
            'submitted_at'               => date('Y-m-d H:i:s'),
            'graded_at'                  => null,
        ];

        if ($existing) {
            $submissions->update((int) $existing['id'], $data);
            $subId = (int) $existing['id'];
        } else {
            $subId = (int) $submissions->insert($data);
        }

        if ($this->request->isAJAX() || str_contains($this->request->getHeaderLine('Accept'), 'application/json')) {
            return $this->response->setJSON([
                'ok'            => true,
                'submission_id' => $subId,
                'is_late'       => $isLate,
            ]);
        }

        return redirect()->back()->with('success', $isLate ? 'Assignment submitted (marked late).' : 'Assignment submitted.');
    }

    public function download(int $submissionId)
    {
        $userId = (int) session()->get('user_id');
        $user   = (new UserModel())->find($userId);
        if (! $user) {
            return $this->response->setStatusCode(401)->setBody('Not authenticated');
        }

        $sub = (new AssignmentSubmissionModel())->find($submissionId);
        if (! $sub) {
            throw PageNotFoundException::forPageNotFound();
        }

        $assignment = (new AssignmentModel())->find((int) $sub['assignment_id']);
        $course     = $assignment ? (new CourseModel())->find((int) $assignment['course_id']) : null;
        if (! $course) {
            throw PageNotFoundException::forPageNotFound();
        }

        $isSubmitter = (int) $sub['user_id'] === $userId;
        $isVerified  = ($user['email_verified_at'] ?? null) !== null;
        $isAdmin     = $isVerified && in_array($user['role'], ['admin', 'superadmin'], true);
        $isOwner     = $isVerified && $user['tutor_status'] === 'approved' && (int) $course['tutor_id'] === $userId;

        if (! $isSubmitter && ! $isOwner && ! $isAdmin) {
            return $this->response->setStatusCode(403)->setBody('Access denied.');
        }

        if (empty($sub['file_path'])) {
            throw PageNotFoundException::forPageNotFound();
        }

        $absPath = $this->resolveSafeFilePath((string) $sub['file_path']);
        if ($absPath === null || ! is_file($absPath)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $originalName = preg_replace('/[^a-zA-Z0-9._-]/', '_', (string) ($sub['file_original_name'] ?: 'submission'));
        $mime         = (new \finfo(FILEINFO_MIME_TYPE))->file($absPath) ?: 'application/octet-stream';

        return $this->response
            ->setHeader('Content-Type', $mime)
            ->setHeader('Content-Disposition', 'attachment; filename="' . $originalName . '"')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('Content-Length', (string) filesize($absPath))
            ->setBody((string) file_get_contents($absPath));
    }

    public function grade(int $submissionId)
    {
        $tutorId = (int) session()->get('user_id');
        $sub     = (new AssignmentSubmissionModel())->find($submissionId);
        if (! $sub) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false, 'error' => 'Submission not found']);
        }

        $assignment = (new AssignmentModel())->find((int) $sub['assignment_id']);
        $course     = $assignment ? (new CourseModel())->find((int) $assignment['course_id']) : null;

        if (! $course || (int) $course['tutor_id'] !== $tutorId) {
            return $this->response->setStatusCode(403)->setJSON(['ok' => false, 'error' => 'You do not own this course']);
        }

        $scoreRaw = $this->request->getPost('score');
        if ($scoreRaw === null || $scoreRaw === '' || ! is_numeric($scoreRaw)) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'error' => 'Score is required']);
        }

        $score    = (int) $scoreRaw;
        $maxScore = (int) $assignment['max_score'];
        if ($score < 0 || $score > $maxScore) {
            return $this->response->setStatusCode(422)->setJSON([
                'ok'    => false,
                'error' => "Score must be between 0 and {$maxScore}",
            ]);
        }

        $feedback = trim((string) $this->request->getPost('feedback'));

        (new AssignmentSubmissionModel())->update($submissionId, [
            'score'     => $score,
            'feedback'  => $feedback !== '' ? $feedback : null,
            'status'    => 'graded',
            'graded_at' => date('Y-m-d H:i:s'),
        ]);

        return $this->response->setJSON(['ok' => true, 'score' => $score]);
    }

    private function validateUploadedFile(\CodeIgniter\HTTP\Files\UploadedFile $file): ?string
    {
        if ($file->getError() !== UPLOAD_ERR_OK) {
            return 'File upload error: ' . $file->getErrorString();
        }
        if (ENVIRONMENT !== 'testing' && ! $file->isValid()) {
            return 'File upload error: ' . $file->getErrorString();
        }
        if ($file->getSize() > self::MAX_FILE_BYTES) {
            return 'File exceeds 10 MB limit.';
        }

        $originalName = basename($file->getClientName());
        $parts        = explode('.', $originalName);
        if (count($parts) < 2) {
            return 'File must have a valid extension.';
        }

        // Reject double-extension / embedded dangerous segments (e.g. shell.php.jpg)
        foreach (array_slice($parts, 0, -1) as $segment) {
            if (in_array(strtolower($segment), self::DANGEROUS_SEGMENTS, true)) {
                return 'Disallowed filename pattern.';
            }
        }

        $ext = strtolower((string) end($parts));
        if (! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            return 'File extension not allowed.';
        }

        $tmpPath = $file->getTempName();
        if (! is_file($tmpPath)) {
            return 'Uploaded file missing.';
        }

        $detectedMime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmpPath);
        $allowedForExt = self::EXTENSION_MIMES[$ext] ?? [];
        if (! in_array($detectedMime, $allowedForExt, true)) {
            return 'File MIME type does not match extension.';
        }

        return null;
    }

    private function isValidHttpUrl(string $url): bool
    {
        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        return in_array($scheme, ['http', 'https'], true);
    }

    private function resolveSafeFilePath(string $relativePath): ?string
    {
        $clean = ltrim(str_replace(['\\', "\0"], ['/', ''], $relativePath), '/');
        if (str_contains($clean, '..')) {
            return null;
        }
        if (! str_starts_with($clean, 'uploads/assignments/')) {
            return null;
        }
        return WRITEPATH . $clean;
    }
}
