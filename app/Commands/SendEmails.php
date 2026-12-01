<?php

namespace App\Commands;

use App\Libraries\EmailQueueService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class SendEmails extends BaseCommand
{
    protected $group       = 'Marketplace';
    protected $name        = 'email:send';
    protected $description = 'Process pending emails in email_queue.';
    protected $usage       = 'email:send [--limit=30]';

    public function run(array $params)
    {
        $limit = (int) (CLI::getOption('limit') ?? $params['limit'] ?? 30);
        $svc   = new EmailQueueService();
        $stats = $svc->processBatch(max(1, $limit));

        CLI::write(
            sprintf('Mode: %s | Sent: %d | Logged: %d | Failed: %d', $svc->effectiveMode(), $stats['sent'], $stats['logged'], $stats['failed']),
            'green'
        );
    }
}
