<?php

namespace App\Controllers;

use App\Models\DiscussionModel;
use App\Models\ReportModel;
use Config\Database;

class AdminReportController extends BaseController
{
    public function index()
    {
        $db      = Database::connect();
        $reports = $db->table('reports r')
            ->select('r.*, u.full_name AS reporter_name, d.content AS discussion_content, d.is_hidden AS discussion_hidden')
            ->join('users u', 'u.id = r.reporter_id')
            ->join('discussions d', 'r.target_type = "discussion" AND d.id = r.target_id', 'left')
            ->orderBy('FIELD(r.status, "open", "resolved", "dismissed")', '', false)
            ->orderBy('r.created_at', 'DESC')
            ->get()
            ->getResultArray();

        return view('admin/reports', ['reports' => $reports]);
    }

    public function hideTarget(int $reportId)
    {
        return $this->setDiscussionHidden($reportId, 1);
    }

    public function unhideTarget(int $reportId)
    {
        return $this->setDiscussionHidden($reportId, 0);
    }

    public function resolve(int $reportId)
    {
        $reports = new ReportModel();
        $report  = $reports->find($reportId);
        if (! $report) {
            return redirect()->back()->with('error', 'Report not found.');
        }

        $status = (string) $this->request->getPost('status');
        if (! in_array($status, ['resolved', 'dismissed'], true)) {
            $status = 'resolved';
        }

        $reports->update($reportId, [
            'status'           => $status,
            'resolved_by'      => (int) session()->get('user_id'),
            'resolution_notes' => trim((string) $this->request->getPost('resolution_notes')) ?: null,
            'resolved_at'      => date('Y-m-d H:i:s'),
        ]);

        return redirect()->to('/admin/reports')->with('success', 'Report updated.');
    }

    private function setDiscussionHidden(int $reportId, int $hidden)
    {
        $report = (new ReportModel())->find($reportId);
        if (! $report || $report['target_type'] !== 'discussion') {
            return redirect()->back()->with('error', 'Target is not a discussion post.');
        }

        (new DiscussionModel())->update((int) $report['target_id'], ['is_hidden' => $hidden]);

        return redirect()->to('/admin/reports')->with('success', $hidden ? 'Post hidden.' : 'Post unhidden.');
    }
}
