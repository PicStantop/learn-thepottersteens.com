<?php

namespace App\Controllers;

use App\Libraries\EmailQueueService;
use App\Models\TutorEarningModel;
use App\Models\UserModel;
use Config\Database;

class AdminPayoutController extends BaseController
{
    public function index()
    {
        $db = Database::connect();

        // Payable balance per tutor
        $balances = $db->table('tutor_earnings te')
            ->select('te.tutor_id, u.full_name AS tutor_name, u.email AS tutor_email,
                      SUM(te.net_kobo) AS payable_kobo, COUNT(te.id) AS item_count')
            ->join('users u', 'u.id = te.tutor_id')
            ->where('te.status', 'payable')
            ->groupBy('te.tutor_id')
            ->orderBy('payable_kobo', 'DESC')
            ->get()
            ->getResultArray();

        $payableRows = $db->table('tutor_earnings te')
            ->select('te.*, u.full_name AS tutor_name, c.title AS course_title, p.reference AS payment_reference')
            ->join('users u', 'u.id = te.tutor_id')
            ->join('courses c', 'c.id = te.course_id')
            ->join('payments p', 'p.id = te.payment_id')
            ->where('te.status', 'payable')
            ->orderBy('te.tutor_id', 'ASC')
            ->orderBy('te.available_at', 'ASC')
            ->get()
            ->getResultArray();

        $paidRows = $db->table('tutor_earnings te')
            ->select('te.*, u.full_name AS tutor_name, c.title AS course_title')
            ->join('users u', 'u.id = te.tutor_id')
            ->join('courses c', 'c.id = te.course_id')
            ->where('te.status', 'paid')
            ->orderBy('te.paid_at', 'DESC')
            ->limit(50)
            ->get()
            ->getResultArray();

        return view('admin/payouts', [
            'balances'    => $balances,
            'payableRows' => $payableRows,
            'paidRows'    => $paidRows,
        ]);
    }

    public function markPaid()
    {
        $earningIds = $this->request->getPost('earning_ids');
        $ref        = trim((string) $this->request->getPost('payout_reference'));
        $notes      = trim((string) $this->request->getPost('payout_notes'));

        if (! is_array($earningIds) || empty($earningIds)) {
            return redirect()->back()->with('error', 'Select at least one payable earning.');
        }
        if ($ref === '') {
            return redirect()->back()->with('error', 'Payout reference is required.');
        }

        $ids     = array_values(array_unique(array_map('intval', $earningIds)));
        $adminId = (int) session()->get('user_id');
        $now     = date('Y-m-d H:i:s');
        $db      = Database::connect();

        $rows = (new TutorEarningModel())
            ->whereIn('id', $ids)
            ->where('status', 'payable')
            ->findAll();

        if (empty($rows)) {
            return redirect()->back()->with('error', 'No payable earnings matched your selection.');
        }

        $db->table('tutor_earnings')
            ->whereIn('id', array_column($rows, 'id'))
            ->where('status', 'payable')
            ->update([
                'status'           => 'paid',
                'paid_at'          => $now,
                'payout_reference' => $ref,
                'payout_notes'     => $notes !== '' ? $notes : null,
                'paid_by'          => $adminId,
            ]);

        // Notify each tutor
        $byTutor = [];
        foreach ($rows as $r) {
            $byTutor[(int) $r['tutor_id']] = ($byTutor[(int) $r['tutor_id']] ?? 0) + (int) $r['net_kobo'];
        }
        $mailer = new EmailQueueService();
        foreach ($byTutor as $tid => $totalKobo) {
            $tutor = (new UserModel())->find($tid);
            if ($tutor) {
                $amt = 'NGN ' . number_format($totalKobo / 100, 2);
                $mailer->queue(
                    (string) $tutor['email'],
                    (string) $tutor['full_name'],
                    'Payout Sent: ' . $amt,
                    '<p>Hi ' . esc((string) $tutor['full_name']) . ',</p><p>A payout of <strong>' . esc($amt)
                    . '</strong> has been marked paid (Reference: ' . esc($ref) . ').</p>'
                );
            }
        }

        return redirect()->to('/admin/payouts')->with('success', count($rows) . ' earning(s) marked paid (Ref: ' . $ref . ').');
    }

    public function exportCsv()
    {
        $db   = Database::connect();
        $rows = $db->table('tutor_earnings te')
            ->select('te.id, te.tutor_id, u.full_name AS tutor_name, u.email AS tutor_email, c.title AS course_title,
                      te.gross_kobo, te.commission_kobo, te.net_kobo, te.status, te.available_at, te.paid_at, te.payout_reference')
            ->join('users u', 'u.id = te.tutor_id')
            ->join('courses c', 'c.id = te.course_id')
            ->whereIn('te.status', ['payable', 'paid'])
            ->orderBy('te.tutor_id', 'ASC')
            ->get()
            ->getResultArray();

        $fh = fopen('php://temp', 'r+');
        fputcsv($fh, ['Earning ID', 'Tutor ID', 'Tutor Name', 'Tutor Email', 'Course', 'Gross (NGN)', 'Commission (NGN)', 'Net (NGN)', 'Status', 'Available At', 'Paid At', 'Payout Ref']);
        foreach ($rows as $r) {
            fputcsv($fh, [
                $r['id'],
                $r['tutor_id'],
                $r['tutor_name'],
                $r['tutor_email'],
                $r['course_title'],
                number_format(((int) $r['gross_kobo']) / 100, 2, '.', ''),
                number_format(((int) $r['commission_kobo']) / 100, 2, '.', ''),
                number_format(((int) $r['net_kobo']) / 100, 2, '.', ''),
                $r['status'],
                $r['available_at'],
                $r['paid_at'] ?? '',
                $r['payout_reference'] ?? '',
            ]);
        }
        rewind($fh);
        $csv = (string) stream_get_contents($fh);
        fclose($fh);

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="tutor-payouts-' . date('Y-m-d') . '.csv"')
            ->setBody($csv);
    }
}
