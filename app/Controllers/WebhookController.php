<?php

namespace App\Controllers;

use App\Libraries\BunnyService;
use App\Libraries\EmailQueueService;
use App\Libraries\PaystackService;
use App\Models\LessonModel;
use App\Models\PaymentModel;
use App\Models\WebhookEventModel;

class WebhookController extends BaseController
{
    public function paystack(?PaystackService $paystack = null)
    {
        $rawBody   = (string) $this->request->getBody();
        $signature = $this->request->getHeaderLine('X-Paystack-Signature');
        $paystack  = $paystack ?? new PaystackService();

        if (! $paystack->verifyWebhookSignature($rawBody, $signature)) {
            return $this->response->setStatusCode(401)->setJSON(['ok' => false, 'error' => 'Invalid signature']);
        }

        $payload = json_decode($rawBody, true);
        if (! is_array($payload) || empty($payload['event'])) {
            return $this->response->setStatusCode(400)->setJSON(['ok' => false, 'error' => 'Invalid JSON']);
        }

        $eventType   = (string) $payload['event'];
        $reference   = isset($payload['data']['reference']) ? (string) $payload['data']['reference'] : null;
        $payloadHash = hash('sha256', $rawBody);

        $events   = new WebhookEventModel();
        $existing = $events->where(['provider' => 'paystack', 'payload_hash' => $payloadHash])->first();
        if ($existing) {
            return $this->response->setStatusCode(200)->setJSON(['ok' => true, 'duplicate' => true]);
        }

        $status = 'ignored';

        if ($eventType === 'charge.success' && $reference) {
            $res    = $paystack->fulfil($reference);
            $status = $res['ok'] ? 'processed' : 'failed';
        } elseif ($eventType === 'refund.processed' && $reference) {
            $status = $this->handleRefundProcessed($payload['data'] ?? [], $reference);
        }

        $events->insert([
            'provider'     => 'paystack',
            'event_type'   => $eventType,
            'reference'    => $reference,
            'payload_hash' => $payloadHash,
            'payload'      => $rawBody,
            'status'       => $status,
            'processed_at' => date('Y-m-d H:i:s'),
        ]);

        return $this->response->setStatusCode(200)->setJSON(['ok' => true]);
    }

    /**
     * When Paystack fires refund.processed, check that our app already shows refunded.
     * If not, flag the mismatch and notify admins.
     */
    private function handleRefundProcessed(array $data, string $reference): string
    {
        $payment = (new PaymentModel())->where('reference', $reference)->first();
        if (! $payment) {
            return 'ignored';
        }

        if ($payment['status'] === 'refunded') {
            return 'processed';
        }

        // Mismatch: Paystack says refunded but our app does not
        $mailer = new EmailQueueService();
        $mailer->notifyAdmins(
            'Refund mismatch: ' . $reference,
            '<p>Paystack fired <strong>refund.processed</strong> for reference <strong>' . esc($reference)
            . '</strong>, but app status is <strong>' . esc((string) $payment['status'])
            . '</strong>. Manual investigation required.</p>'
        );

        return 'mismatch';
    }

    /**
     * Bunny Stream webhook handler (POST /webhooks/bunny).
     * Never trusts payload status/duration directly; always re-fetches from Bunny API.
     */
    public function bunny(?BunnyService $bunny = null)
    {
        $config   = config('Marketplace');
        $secret   = $config->bunnyWebhookSecret;
        $provided = $this->request->getHeaderLine('X-Bunny-Secret')
            ?: (string) $this->request->getGet('secret');

        if ($secret === '' || $provided === '' || ! hash_equals($secret, $provided)) {
            return $this->response->setStatusCode(401)->setJSON(['ok' => false, 'error' => 'Invalid webhook secret']);
        }

        $rawBody = (string) $this->request->getBody();
        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            return $this->response->setStatusCode(400)->setJSON(['ok' => false, 'error' => 'Invalid JSON']);
        }

        $videoGuid = trim((string) ($payload['VideoGuid'] ?? $payload['video_guid'] ?? ''));
        if ($videoGuid === '') {
            return $this->response->setStatusCode(400)->setJSON(['ok' => false, 'error' => 'Missing VideoGuid']);
        }

        $payloadHash = hash('sha256', $rawBody);
        $events      = new WebhookEventModel();
        $existing    = $events->where(['provider' => 'bunny', 'payload_hash' => $payloadHash])->first();
        if ($existing) {
            return $this->response->setStatusCode(200)->setJSON(['ok' => true, 'duplicate' => true]);
        }

        // Re-fetch authoritative state from Bunny API (never trust webhook payload)
        $bunny   = $bunny ?? new BunnyService($config);
        $fetched = $bunny->getVideo($videoGuid);
        $status  = 'failed';

        if ($fetched['ok'] && ! empty($fetched['data'])) {
            $data         = $fetched['data'];
            $bunnyStatus  = BunnyService::mapStatus((int) ($data['status'] ?? 0));
            $durationSecs = isset($data['length']) && (float) $data['length'] > 0
                ? (int) round((float) $data['length'])
                : null;

            $update = ['bunny_status' => $bunnyStatus];
            if ($durationSecs !== null) {
                $update['duration_secs'] = $durationSecs;
            }

            (new LessonModel())->where('bunny_video_id', $videoGuid)->set($update)->update();
            $status = 'processed';
        }

        $events->insert([
            'provider'     => 'bunny',
            'event_type'   => 'video.status.' . (string) ($payload['Status'] ?? 'unknown'),
            'reference'    => $videoGuid,
            'payload_hash' => $payloadHash,
            'payload'      => $rawBody,
            'status'       => $status,
            'processed_at' => date('Y-m-d H:i:s'),
        ]);

        return $this->response->setStatusCode(200)->setJSON(['ok' => true, 'status' => $status]);
    }
}
