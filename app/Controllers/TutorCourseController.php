<?php

namespace App\Controllers;

use App\Libraries\EmailQueueService;
use App\Models\CourseModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;

class TutorCourseController extends BaseController
{
    private const MAX_THUMB_BYTES = 2097152; // 2 MB

    private const ALLOWED_THUMB_MIMES = [
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
    ];

    public function create()
    {
        return view('tutor/course_form', ['course' => null]);
    }

    public function store()
    {
        $tutorId = (int) session()->get('user_id');
        $parsed  = $this->parseAndValidateCourseInput();
        if (isset($parsed['error'])) {
            return redirect()->back()->withInput()->with('error', $parsed['error']);
        }

        $courses  = new CourseModel();
        $courseId = (int) $courses->insert(array_merge($parsed['data'], [
            'public_token'      => bin2hex(random_bytes(16)),
            'tutor_id'          => $tutorId,
            'delivery_type'     => 'self_paced',
            'is_platform_owned' => 0,
            'status'            => 'draft',
        ]));

        $thumbFile = $this->request->getFile('thumbnail');
        if ($thumbFile !== null && $thumbFile->getError() !== UPLOAD_ERR_NO_FILE) {
            $thumbRes = $this->handleThumbnailUpload($thumbFile, $courseId);
            if (isset($thumbRes['error'])) {
                return redirect()->to('/tutor/courses/' . $courses->find($courseId)['public_token'] . '/edit')
                    ->with('error', $thumbRes['error']);
            }
            $courses->update($courseId, ['thumbnail_path' => $thumbRes['path']]);
        }

        $course = $courses->find($courseId);
        return redirect()->to('/tutor/courses/' . $course['public_token'] . '/edit')
            ->with('success', 'Course draft created.');
    }

    public function edit(string $courseToken)
    {
        $course = $this->requireOwnedCourse($courseToken);
        if ($course instanceof \CodeIgniter\HTTP\ResponseInterface) {
            return $course;
        }

        return view('tutor/course_form', ['course' => $course]);
    }

    public function update(string $courseToken)
    {
        $course = $this->requireOwnedCourse($courseToken);
        if ($course instanceof \CodeIgniter\HTTP\ResponseInterface) {
            return $course;
        }

        $parsed = $this->parseAndValidateCourseInput();
        if (isset($parsed['error'])) {
            return redirect()->back()->withInput()->with('error', $parsed['error']);
        }

        $updateData = $parsed['data'];
        $thumbChanged = false;

        $thumbFile = $this->request->getFile('thumbnail');
        if ($thumbFile !== null && $thumbFile->getError() !== UPLOAD_ERR_NO_FILE) {
            $thumbRes = $this->handleThumbnailUpload($thumbFile, (int) $course['id'], $course['thumbnail_path'] ?? null);
            if (isset($thumbRes['error'])) {
                return redirect()->back()->withInput()->with('error', $thumbRes['error']);
            }
            $updateData['thumbnail_path'] = $thumbRes['path'];
            $thumbChanged                 = true;
        }

        // Material edits on a published course return it to pending_review
        $returnedToReview = false;
        if ($course['status'] === 'published') {
            $materialChanged = $thumbChanged
                || trim((string) $course['title']) !== $updateData['title']
                || trim((string) ($course['description'] ?? '')) !== $updateData['description']
                || trim((string) ($course['outcomes'] ?? '')) !== $updateData['outcomes']
                || trim((string) ($course['category'] ?? '')) !== $updateData['category']
                || trim((string) ($course['level'] ?? '')) !== $updateData['level']
                || trim((string) ($course['track'] ?? '')) !== $updateData['track']
                || (int) $course['price_kobo'] !== (int) $updateData['price_kobo'];

            if ($materialChanged) {
                $updateData['status'] = 'pending_review';
                $returnedToReview     = true;
            }
        }

        (new CourseModel())->update((int) $course['id'], $updateData);

        if ($returnedToReview) {
            (new EmailQueueService())->notifyAdmins(
                'Course updated and returned to review: ' . $updateData['title'],
                '<p>Tutor edited published course <strong>' . esc($updateData['title']) . '</strong>. It has been returned to pending_review.</p>'
            );
            return redirect()->to('/tutor/courses/' . $courseToken . '/edit')
                ->with('success', 'Course updated and returned to admin review because material details changed.');
        }

        return redirect()->to('/tutor/courses/' . $courseToken . '/edit')
            ->with('success', 'Course updated.');
    }

    public function submitReview(string $courseToken)
    {
        $course = $this->requireOwnedCourse($courseToken);
        if ($course instanceof \CodeIgniter\HTTP\ResponseInterface) {
            return $course;
        }

        if (! in_array($course['status'], ['draft', 'rejected', 'unpublished'], true)) {
            return redirect()->back()->with('error', 'Course cannot be submitted from its current status.');
        }

        (new CourseModel())->update((int) $course['id'], [
            'status'           => 'pending_review',
            'rejection_reason' => null,
        ]);

        (new EmailQueueService())->notifyAdmins(
            'Course submitted for review: ' . $course['title'],
            '<p>Course <strong>' . esc((string) $course['title']) . '</strong> was submitted for admin review.</p>'
        );

        return redirect()->to('/tutor')->with('success', 'Course submitted for admin review.');
    }

    /**
     * Serve course thumbnail safely from writable/uploads/thumbnails/.
     */
    public function thumbnail(string $courseToken)
    {
        $course = (new CourseModel())->where('public_token', $courseToken)->first();
        if (! $course || empty($course['thumbnail_path'])) {
            throw PageNotFoundException::forPageNotFound();
        }

        $absPath = WRITEPATH . $course['thumbnail_path'];
        $realBase = realpath(WRITEPATH . 'uploads/thumbnails');
        $realFile = realpath($absPath);

        if (! $realBase || ! $realFile || ! str_starts_with($realFile, $realBase) || ! is_file($realFile)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime  = (string) $finfo->file($realFile);
        if (! in_array($mime, ['image/jpeg', 'image/png'], true)) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->response
            ->setHeader('Content-Type', $mime)
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('Cache-Control', 'public, max-age=86400')
            ->setBody((string) file_get_contents($realFile));
    }

    /**
     * Student roster for a tutor's own course: First L. only (privacy rule).
     */
    public function roster(string $courseToken)
    {
        $course = $this->requireOwnedCourse($courseToken);
        if ($course instanceof \CodeIgniter\HTTP\ResponseInterface) {
            return $course;
        }

        $db   = Database::connect();
        $rows = $db->table('enrollments e')
            ->select('e.enrolled_at, e.status, u.full_name')
            ->join('users u', 'u.id = e.user_id')
            ->where('e.course_id', (int) $course['id'])
            ->where('e.status', 'active')
            ->orderBy('e.enrolled_at', 'DESC')
            ->get()
            ->getResultArray();

        $students = [];
        foreach ($rows as $r) {
            $parts     = preg_split('/\s+/', trim((string) $r['full_name']));
            $first     = $parts[0] ?? 'Learner';
            $lastInit  = isset($parts[1]) && $parts[1] !== '' ? strtoupper(substr($parts[1], 0, 1)) . '.' : '';
            $students[] = [
                'display_name' => trim($first . ' ' . $lastInit),
                'enrolled_at'  => $r['enrolled_at'],
            ];
        }

        return view('tutor/roster', [
            'course'   => $course,
            'students' => $students,
        ]);
    }

    /**
     * @return array| \CodeIgniter\HTTP\ResponseInterface
     */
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

    /**
     * @return array{data?: array, error?: string}
     */
    private function parseAndValidateCourseInput(): array
    {
        $title       = trim((string) $this->request->getPost('title'));
        $description = trim((string) $this->request->getPost('description'));
        $outcomes    = trim((string) $this->request->getPost('outcomes'));
        $category    = trim((string) $this->request->getPost('category'));
        $track       = trim((string) $this->request->getPost('track'));
        $level       = trim((string) $this->request->getPost('level'));
        $priceNaira  = trim((string) $this->request->getPost('price_naira'));

        if ($title === '' || mb_strlen($title) < 3) {
            return ['error' => 'Course title must be at least 3 characters.'];
        }
        if (! in_array($level, ['beginner', 'intermediate', 'advanced'], true)) {
            $level = 'beginner';
        }

        if ($priceNaira === '' || ! is_numeric($priceNaira) || (float) $priceNaira < 0) {
            return ['error' => 'Price must be 0 or a positive amount in Naira.'];
        }

        $priceKobo = (int) round((float) $priceNaira * 100);
        $config    = config('Marketplace');
        if ($priceKobo > 0 && $priceKobo < $config->minPaidCourseKobo) {
            $minNaira = number_format($config->minPaidCourseKobo / 100, 0);
            return ['error' => 'Paid courses must cost at least NGN ' . $minNaira . ' (or 0 for free).'];
        }

        return [
            'data' => [
                'title'       => $title,
                'description' => $description,
                'outcomes'    => $outcomes,
                'category'    => $category,
                'track'       => $track,
                'level'       => $level,
                'price_kobo'  => $priceKobo,
            ],
        ];
    }

    /**
     * @return array{path?: string, error?: string}
     */
    private function handleThumbnailUpload($file, int $courseId, ?string $oldRelPath = null): array
    {
        $isTestingBypass = (ENVIRONMENT === 'testing' && $file->getError() === UPLOAD_ERR_OK && is_file($file->getTempName()));
        if (! $isTestingBypass && ! $file->isValid()) {
            return ['error' => 'Thumbnail upload failed.'];
        }
        if ($file->getSize() > self::MAX_THUMB_BYTES) {
            return ['error' => 'Thumbnail exceeds 2 MB limit.'];
        }

        $originalName = basename($file->getClientName());
        $ext          = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (! isset(self::ALLOWED_THUMB_MIMES[$ext])) {
            return ['error' => 'Thumbnail must be a JPG or PNG image.'];
        }

        // Check for double extensions like image.php.jpg
        $parts = explode('.', strtolower($originalName));
        if (count($parts) > 2 && in_array($parts[count($parts) - 2], ['php', 'phtml', 'phar', 'js', 'html', 'svg'], true)) {
            return ['error' => 'Invalid thumbnail filename.'];
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime  = (string) $finfo->file($file->getTempName());
        if (! in_array($mime, self::ALLOWED_THUMB_MIMES[$ext], true)) {
            return ['error' => 'Thumbnail file content does not match its extension.'];
        }

        $relDir = 'uploads/thumbnails/' . $courseId;
        $absDir = WRITEPATH . $relDir;
        if (! is_dir($absDir) && ! mkdir($absDir, 0755, true)) {
            return ['error' => 'Could not create thumbnail directory.'];
        }

        $storedName = bin2hex(random_bytes(16)) . '.' . $ext;
        if (ENVIRONMENT === 'testing' && ! is_uploaded_file($file->getTempName())) {
            if (! @copy($file->getTempName(), $absDir . DIRECTORY_SEPARATOR . $storedName)) {
                return ['error' => 'Failed to save thumbnail.'];
            }
        } elseif (! $file->move($absDir, $storedName, true)) {
            return ['error' => 'Failed to save thumbnail.'];
        }

        if ($oldRelPath && str_starts_with($oldRelPath, 'uploads/thumbnails/')) {
            $oldAbs = WRITEPATH . $oldRelPath;
            if (is_file($oldAbs)) {
                @unlink($oldAbs);
            }
        }

        return ['path' => $relDir . '/' . $storedName];
    }
}
