<?php

namespace App\Controllers;

use App\Libraries\EmailQueueService;
use App\Models\ReportModel;

class ReportController extends BaseController
{
    public function create()
    {
        $userId     = (int) session()->get('user_id');
        $targetType = trim((string) $this->request->getPost('target_type'));
        $targetId   = (int) $this->request->getPost('target_id');
        $reason     = trim((string) $this->request->getPost('reason'));
        $details    = trim((string) $this->request->getPost('details'));

        if (! in_array($targetType, ['discussion', 'course', 'user'], true) || $targetId <= 0 || $reason === '') {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'error' => 'Valid target and reason required']);
        }

        $id = (new ReportModel())->insert([
            'reporter_id' => $userId,
            'target_type' => $targetType,
            'target_id'   => $targetId,
            'reason'      => mb_substr($reason, 0, 100),
            'details'     => $details !== '' ? $details : null,
            'status'      => 'open',
        ]);

        if (strtolower($reason) === 'safety concern' || strtolower($reason) === 'safety_concern') {
            (new EmailQueueService())->notifyAdmins(
                'URGENT: Safety Concern Report #' . (int) $id,
                '<p>A safety concern report (#' . (int) $id . ') was filed on ' . esc($targetType) . ' #' . $targetId . '.</p>'
                . ($details !== '' ? '<p>Details: ' . esc($details) . '</p>' : '')
            );
        }

        if ($this->request->isAJAX() || str_contains($this->request->getHeaderLine('Accept'), 'application/json')) {
            return $this->response->setJSON(['ok' => true, 'report_id' => (int) $id]);
        }

        return redirect()->back()->with('success', 'Report submitted. Our team will review it.');
    }
}
