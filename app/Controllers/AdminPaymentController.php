<?php

namespace App\Controllers;

use App\Libraries\EmailQueueService;
use App\Libraries\PaystackService;
use App\Models\EnrollmentModel;
use App\Models\PaymentModel;
use App\Models\TutorEarningModel;
use Config\Database;

class AdminPaymentController extends BaseController
{
    public function index()
    {
        $db       = Database::connect();
        $payments = $db->table('payments p')
            ->select('p.*, u.full_name AS user_name, u.email AS user_email, c.title AS course_title,
                      COALESCE(MAX(lp.watched_pct), 0) AS max_watched_pct')
            ->join('users u', 'u.id = p.user_id')
            ->join('courses c', 'c.id = p.course_id')
            ->join('lessons l', 'l.course_id = c.id', 'left')
            ->join('lesson_progress lp', 'lp.lesson_id = l.id AND lp.user_id = p.user_id', 'left')
            ->groupBy('p.id')
            ->orderBy('p.created_at', 'DESC')
            ->get()
            ->getResultArray();

        foreach ($payments as &$p) {
            $p['days_since_paid'] = ! empty($p['paid_at'])
                ? (int) floor((time() - strtotime((string) $p['paid_at'])) / 86400)
                : null;
        }
        unset($p);

        return view('admin/payments', ['payments' => $payments]);
    }

    /**
     * Admin manual review queue: payments flagged for review.
     */
    public function review()
    {
        $db = Database::connect();
        $payments = $db->table('payments p')
            ->select('p.*, u.full_name AS user_name, u.email AS user_email, c.title AS course_title')
            ->join('users u', 'u.id = p.user_id')
            ->join('courses c', 'c.id = p.course_id')
            ->where('p.status', 'manual_review')
            ->orderBy('p.created_at', 'DESC')
            ->get()
            ->getResultArray();

        return view('admin/payments_review', ['payments' => $payments]);
    }

    /**
     * Resolve a manual_review payment: approve (re-verify and fulfil), dismiss, or escalate.
     */
    public function reviewResolve(int $paymentId)
    {
        $payment = (new PaymentModel())->find($paymentId);
        if (! $payment || $payment['status'] !== 'manual_review') {
            return redirect()->back()->with('error', 'Payment not found or not in review.');
        }

        $action = (string) $this->request->getPost('action');
        $notes  = trim((string) $this->request->getPost('notes'));
        $db     = Database::connect();

        switch ($action) {
            case 'approve':
                // Re-verify via Paystack and fulfil
                $svc = new PaystackService();
                // Reset to pending so fulfil() can re-process
                $db->table('payments')->where('id', $paymentId)->update(['status' => 'pending']);
                $res = $svc->fulfil((string) $payment['reference']);

                if ($res['ok']) {
                    return redirect()->to('/admin/payments/review')
                        ->with('success', 'Payment approved and enrolment confirmed (ref: ' . $payment['reference'] . ').');
                }

                // If fulfil still fails, put back to manual_review
                $db->table('payments')->where('id', $paymentId)->update([
                    'status'       => 'manual_review',
                    'review_notes' => ($payment['review_notes'] ?? '') . '; approve_failed: ' . ($res['message'] ?? 'unknown'),
                ]);

                return redirect()->to('/admin/payments/review')
                    ->with('error', 'Approve failed: ' . ($res['message'] ?? 'Could not verify with Paystack.'));

            case 'dismiss':
                $db->table('payments')->where('id', $paymentId)->update([
                    'status'       => 'failed',
                    'review_notes' => ($payment['review_notes'] ?? '') . '; dismissed: ' . $notes,
                ]);

                return redirect()->to('/admin/payments/review')
                    ->with('success', 'Payment dismissed.');

            case 'escalate':
                $db->table('payments')->where('id', $paymentId)->update([
                    'review_notes' => ($payment['review_notes'] ?? '') . '; escalated: ' . $notes,
                ]);

                (new EmailQueueService())->notifyAdmins(
                    'Payment escalated: ' . $payment['reference'],
                    '<p>Payment <strong>' . esc((string) $payment['reference'])
                    . '</strong> escalated by admin. Notes: ' . esc($notes) . '</p>'
                );

                return redirect()->to('/admin/payments/review')
                    ->with('success', 'Payment escalated and admins notified.');

            default:
                return redirect()->back()->with('error', 'Invalid action.');
        }
    }

    public function refund(int $paymentId)
    {
        $payment = (new PaymentModel())->find($paymentId);
        if (! $payment) {
            return redirect()->back()->with('error', 'Payment not found.');
        }
        if ($payment['status'] !== 'paid') {
            return redirect()->back()->with('error', 'Only paid payments can be marked refunded.');
        }

        $refundRef  = trim((string) $this->request->getPost('refund_reference'));
        $refundNote = trim((string) $this->request->getPost('refund_note'));
        $reason     = trim((string) $this->request->getPost('refund_reason')) ?: 'Manual refund';

        if ($refundRef === '' && $refundNote === '') {
            return redirect()->back()->with('error', 'Please provide a Paystack refund reference or a refund note.');
        }

        $now = date('Y-m-d H:i:s');
        $db  = Database::connect();

        $db->transException(true)->transStart();

        $db->table('payments')->where('id', $paymentId)->update([
            'status'           => 'refunded',
            'refunded_at'      => $now,
            'refund_reason'    => $reason,
            'review_notes'     => trim(($payment['review_notes'] ?? '') . '; refund_ref=' . $refundRef . ' note=' . $refundNote),
        ]);

        $db->table('enrollments')
            ->where(['user_id' => (int) $payment['user_id'], 'course_id' => (int) $payment['course_id']])
            ->update([
                'status'     => 'revoked',
                'revoked_at' => $now,
            ]);

        $earning = (new TutorEarningModel())->where('payment_id', $paymentId)->first();
        if ($earning) {
            $newEarningStatus = ($earning['status'] === 'paid') ? 'clawback' : 'reversed';
            $db->table('tutor_earnings')->where('id', (int) $earning['id'])->update([
                'status' => $newEarningStatus,
            ]);
        }

        $db->transComplete();

        $user = $db->table('users')->where('id', (int) $payment['user_id'])->get()->getRowArray();
        if ($user) {
            (new EmailQueueService())->queue(
                (string) $user['email'],
                (string) $user['full_name'],
                'Refund Processed: ' . $payment['reference'],
                '<p>Hi ' . esc((string) $user['full_name']) . ',</p><p>Your payment (' . esc((string) $payment['reference']) . ') has been marked refunded and course access has been revoked.</p>'
            );
        }

        return redirect()->to('/admin/payments')->with('success', 'Payment marked refunded, enrolment revoked, and earning reversed.');
    }
}
