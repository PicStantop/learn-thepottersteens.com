<?php

namespace App\Commands;

use App\Libraries\PaystackService;
use App\Models\PaymentModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Re-verifies pending payments older than N minutes via Paystack API
 * and either fulfils, fails, or marks them abandoned.
 *
 * Usage: php spark payments:reconcile [--minutes=15]
 */
class ReconcilePayments extends BaseCommand
{
    protected $group       = 'Payments';
    protected $name        = 'payments:reconcile';
    protected $description = 'Reconcile stale pending payments with Paystack.';

    protected $options = [
        '--minutes' => 'Minimum age in minutes of pending payments to reconcile (default 15).',
    ];

    public function run(array $params)
    {
        $minutes  = (int) ($params['minutes'] ?? CLI::getOption('minutes') ?? 15);
        $cutoff   = date('Y-m-d H:i:s', time() - ($minutes * 60));
        $payments = new PaymentModel();

        $stale = $payments
            ->where('status', 'pending')
            ->where('created_at <=', $cutoff)
            ->findAll();

        if (empty($stale)) {
            CLI::write('No stale pending payments found.', 'green');
            return;
        }

        CLI::write(count($stale) . ' stale payment(s) to reconcile.', 'yellow');
        $svc = new PaystackService();

        foreach ($stale as $payment) {
            $ref = (string) $payment['reference'];
            CLI::write('Verifying ' . $ref . '...', 'white');

            // Skip free/coupon references (they never go through Paystack)
            if (str_starts_with($ref, 'FREE_')) {
                $payments->update((int) $payment['id'], ['status' => 'abandoned']);
                CLI::write('  Marked FREE_ reference as abandoned.', 'light_gray');
                continue;
            }

            $verify = $svc->requestPaystack('GET', '/transaction/verify/' . rawurlencode($ref));

            if (! $verify['ok'] || ! isset($verify['data']['data']['status'])) {
                CLI::write('  Could not reach Paystack for ' . $ref . '. Skipping.', 'red');
                continue;
            }

            $psStatus = (string) $verify['data']['data']['status'];

            if ($psStatus === 'success') {
                $res = $svc->fulfil($ref);
                CLI::write('  Fulfil result: ' . ($res['status'] ?? 'unknown'), $res['ok'] ? 'green' : 'red');
            } elseif (in_array($psStatus, ['failed', 'reversed'], true)) {
                $payments->update((int) $payment['id'], [
                    'status'       => 'failed',
                    'review_notes' => 'Reconciled: paystack_status=' . $psStatus,
                ]);
                CLI::write('  Marked as failed (Paystack status: ' . $psStatus . ').', 'yellow');
            } elseif ($psStatus === 'abandoned') {
                $payments->update((int) $payment['id'], [
                    'status'       => 'abandoned',
                    'review_notes' => 'Reconciled: paystack_status=abandoned',
                ]);
                CLI::write('  Marked as abandoned.', 'light_gray');
            } else {
                CLI::write('  Unknown Paystack status: ' . $psStatus . '. Skipping.', 'red');
            }
        }

        CLI::write('Reconciliation complete.', 'green');
    }
}
