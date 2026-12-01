<?php

namespace App\Libraries;

use App\Models\EmailQueueModel;
use App\Models\UserModel;
use Config\Marketplace;
use Config\Services;

/**
 * Queues emails in `email_queue` and sends them via `processBatch()`.
 * Outside production, never delivers to real user addresses:
 * - 'log': writes JSON/HTML payload to writable/mail/
 * - 'sandbox': redirects To address to marketplace.mailSandboxRecipient
 */
class EmailQueueService
{
    private EmailQueueModel $queue;
    private Marketplace $config;

    public function __construct(?EmailQueueModel $queue = null, ?Marketplace $config = null)
    {
        $this->queue  = $queue ?? new EmailQueueModel();
        $this->config = $config ?? config('Marketplace');
    }

    public function queue(string $email, string $name, string $subject, string $html, string $text = ''): int
    {
        return (int) $this->queue->insert([
            'recipient_email' => strtolower(trim($email)),
            'recipient_name'  => trim($name),
            'subject'         => $subject,
            'body_html'       => $html,
            'body_text'       => $text !== '' ? $text : strip_tags($html),
            'status'          => 'pending',
            'attempts'        => 0,
            'scheduled_at'    => date('Y-m-d H:i:s'),
        ]);
    }

    public function notifyAdmins(string $subject, string $html): int
    {
        $admins = (new UserModel())
            ->whereIn('role', ['admin', 'superadmin'])
            ->where('is_active', 1)
            ->findAll();

        $emails = [];
        foreach ($admins as $a) {
            $emails[strtolower(trim((string) $a['email']))] = (string) $a['full_name'];
        }

        foreach ([$this->config->superadminEmails, $this->config->adminEmails] as $csv) {
            foreach (array_filter(array_map('trim', explode(',', $csv))) as $e) {
                $key = strtolower($e);
                $emails[$key] ??= 'Admin';
            }
        }

        $count = 0;
        foreach ($emails as $email => $name) {
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->queue($email, $name, $subject, $html);
                $count++;
            }
        }
        return $count;
    }

    /**
     * Effective mail mode: outside production, 'smtp' is downgraded to 'log'.
     */
    public function effectiveMode(): string
    {
        $mode = strtolower(trim($this->config->mailMode));
        if (ENVIRONMENT !== 'production' && $mode === 'smtp') {
            return 'log';
        }
        return in_array($mode, ['log', 'sandbox', 'smtp'], true) ? $mode : 'log';
    }

    /**
     * @return array{sent: int, failed: int, logged: int}
     */
    public function processBatch(int $limit = 30): array
    {
        $now  = date('Y-m-d H:i:s');
        $rows = $this->queue
            ->where('status', 'pending')
            ->where('scheduled_at <=', $now)
            ->orderBy('id', 'ASC')
            ->limit($limit)
            ->findAll();

        $stats = ['sent' => 0, 'failed' => 0, 'logged' => 0];
        $mode  = $this->effectiveMode();

        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $this->queue->update($id, ['status' => 'processing']);

            try {
                if ($mode === 'log') {
                    $this->writeMailLog($row);
                    $this->queue->update($id, ['status' => 'sent', 'sent_at' => date('Y-m-d H:i:s')]);
                    $stats['logged']++;
                    $stats['sent']++;
                    continue;
                }

                $targetEmail = (string) $row['recipient_email'];
                $subject     = (string) $row['subject'];
                if ($mode === 'sandbox') {
                    if (! filter_var($this->config->mailSandboxRecipient, FILTER_VALIDATE_EMAIL)) {
                        $this->writeMailLog($row);
                        $this->queue->update($id, ['status' => 'sent', 'sent_at' => date('Y-m-d H:i:s')]);
                        $stats['logged']++;
                        $stats['sent']++;
                        continue;
                    }
                    $subject     = '[SANDBOX for ' . $targetEmail . '] ' . $subject;
                    $targetEmail = $this->config->mailSandboxRecipient;
                }

                $mailer = Services::email(null, false);
                $mailer->setTo($targetEmail);
                $mailer->setSubject($subject);
                $mailer->setMessage((string) $row['body_html']);
                $mailer->setAltMessage((string) ($row['body_text'] ?? ''));

                if (! $mailer->send()) {
                    throw new \RuntimeException((string) $mailer->printDebugger(['headers']));
                }

                $this->queue->update($id, ['status' => 'sent', 'sent_at' => date('Y-m-d H:i:s')]);
                $stats['sent']++;
                if (count($rows) > 1) {
                    usleep(150000);
                }
            } catch (\Throwable $e) {
                $attempts = (int) $row['attempts'] + 1;
                $newState = $attempts >= 3 ? 'failed' : 'pending';
                $this->queue->update($id, [
                    'status'     => $newState,
                    'attempts'   => $attempts,
                    'last_error' => mb_substr($e->getMessage(), 0, 500),
                ]);
                $stats['failed']++;
            }
        }

        return $stats;
    }

    private function writeMailLog(array $row): void
    {
        $dir = WRITEPATH . 'mail';
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $filename = date('Ymd_His') . '_id' . (int) $row['id'] . '_' . bin2hex(random_bytes(4)) . '.json';
        file_put_contents($dir . DIRECTORY_SEPARATOR . $filename, json_encode([
            'to'      => $row['recipient_email'],
            'name'    => $row['recipient_name'],
            'subject' => $row['subject'],
            'html'    => $row['body_html'],
            'logged'  => date('c'),
        ], JSON_PRETTY_PRINT));
    }
}
