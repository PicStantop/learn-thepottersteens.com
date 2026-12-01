<?php

namespace App\Controllers;

use App\Models\AssignmentModel;
use App\Models\AssignmentSubmissionModel;
use App\Models\CourseModel;
use App\Models\LessonModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;

class TutorAssignmentController extends BaseController
{
    public function index(string $courseToken)
    {
        $course = $this->requireOwnedCourse($courseToken);
        if ($course instanceof \CodeIgniter\HTTP\ResponseInterface) {
            return $course;
        }

        $db          = Database::connect();
        $assignments = $db->table('assignments a')
            ->select('a.*, l.title AS lesson_title,
                      SUM(CASE WHEN s.status = "submitted" THEN 1 ELSE 0 END) AS pending_count,
                      COUNT(s.id) AS total_submissions')
            ->join('lessons l', 'l.id = a.lesson_id', 'left')
            ->join('assignment_submissions s', 's.assignment_id = a.id', 'left')
            ->where('a.course_id', (int) $course['id'])
            ->groupBy('a.id')
            ->orderBy('a.created_at', 'DESC')
            ->get()
            ->getResultArray();

        $lessons = (new LessonModel())
            ->where('course_id', (int) $course['id'])
            ->orderBy('order_index', 'ASC')
            ->findAll();

        return view('tutor/assignments', [
            'course'      => $course,
            'assignments' => $assignments,
            'lessons'     => $lessons,
        ]);
    }

    public function store(string $courseToken)
    {
        $course = $this->requireOwnedCourse($courseToken);
        if ($course instanceof \CodeIgniter\HTTP\ResponseInterface) {
            return $course;
        }

        $title = trim((string) $this->request->getPost('title'));
        if ($title === '') {
            return redirect()->back()->with('error', 'Assignment title is required.');
        }

        $lessonId = (int) $this->request->getPost('lesson_id');
        if ($lessonId > 0) {
            $lesson = (new LessonModel())->where(['id' => $lessonId, 'course_id' => (int) $course['id']])->first();
            if (! $lesson) {
                return redirect()->back()->with('error', 'Invalid lesson selected.');
            }
        } else {
            $lessonId = null;
        }

        $dueDateRaw = trim((string) $this->request->getPost('due_date'));
        $dueDate    = $dueDateRaw !== '' ? date('Y-m-d H:i:s', strtotime($dueDateRaw)) : null;
        $maxScore   = max(1, (int) ($this->request->getPost('max_score') ?: 100));
        $acceptLateRaw = $this->request->getPost('accept_late');
        $acceptLate = ($acceptLateRaw === '' || $acceptLateRaw === null) ? null : ((int) $acceptLateRaw === 1 ? 1 : 0);

        (new AssignmentModel())->insert([
            'course_id'   => (int) $course['id'],
            'lesson_id'   => $lessonId,
            'title'       => $title,
            'description' => trim((string) $this->request->getPost('description')),
            'due_date'    => $dueDate,
            'max_score'   => $maxScore,
            'is_active'   => 1,
            'accept_late' => $acceptLate,
        ]);

        return redirect()->to('/tutor/courses/' . $courseToken . '/assignments')->with('success', 'Assignment created.');
    }

    public function update(string $courseToken, int $assignmentId)
    {
        $course = $this->requireOwnedCourse($courseToken);
        if ($course instanceof \CodeIgniter\HTTP\ResponseInterface) {
            return $course;
        }

        $assignment = (new AssignmentModel())->where(['id' => $assignmentId, 'course_id' => (int) $course['id']])->first();
        if (! $assignment) {
            throw PageNotFoundException::forPageNotFound();
        }

        $title = trim((string) $this->request->getPost('title'));
        if ($title === '') {
            return redirect()->back()->with('error', 'Assignment title is required.');
        }

        $dueDateRaw    = trim((string) $this->request->getPost('due_date'));
        $dueDate       = $dueDateRaw !== '' ? date('Y-m-d H:i:s', strtotime($dueDateRaw)) : null;
        $maxScore      = max(1, (int) ($this->request->getPost('max_score') ?: 100));
        $acceptLateRaw = $this->request->getPost('accept_late');
        $acceptLate    = ($acceptLateRaw === '' || $acceptLateRaw === null) ? null : ((int) $acceptLateRaw === 1 ? 1 : 0);
        $isActive      = $this->request->getPost('is_active') !== null ? ((int) $this->request->getPost('is_active') ? 1 : 0) : (int) $assignment['is_active'];

        (new AssignmentModel())->update($assignmentId, [
            'title'       => $title,
            'description' => trim((string) $this->request->getPost('description')),
            'due_date'    => $dueDate,
            'max_score'   => $maxScore,
            'accept_late' => $acceptLate,
            'is_active'   => $isActive,
        ]);

        return redirect()->to('/tutor/courses/' . $courseToken . '/assignments')->with('success', 'Assignment updated.');
    }

    public function submissions(int $assignmentId)
    {
        $assignment = (new AssignmentModel())->find($assignmentId);
        if (! $assignment) {
            throw PageNotFoundException::forPageNotFound();
        }

        $course = (new CourseModel())->find((int) $assignment['course_id']);
        $userId = (int) session()->get('user_id');
        if (! $course || (int) $course['tutor_id'] !== $userId) {
            return $this->response->setStatusCode(403)->setBody('You do not own this course.');
        }

        $db   = Database::connect();
        $rows = $db->table('assignment_submissions s')
            ->select('s.*, u.full_name')
            ->join('users u', 'u.id = s.user_id')
            ->where('s.assignment_id', $assignmentId)
            ->orderBy('s.submitted_at', 'DESC')
            ->get()
            ->getResultArray();

        // Format learner names as First L. only (never expose email/DOB/guardian data)
        foreach ($rows as &$r) {
            $parts    = preg_split('/\s+/', trim((string) $r['full_name']));
            $first    = $parts[0] ?? 'Learner';
            $lastInit = isset($parts[1]) && $parts[1] !== '' ? strtoupper(substr($parts[1], 0, 1)) . '.' : '';
            $r['student_display'] = trim($first . ' ' . $lastInit);
            unset($r['full_name']);
        }
        unset($r);

        return view('tutor/submissions', [
            'course'      => $course,
            'assignment'  => $assignment,
            'submissions' => $rows,
        ]);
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
