<?php

namespace App\Commands;

use App\Libraries\LegacyBackfillService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class BackfillLegacy extends BaseCommand
{
    protected $group       = 'Database';
    protected $name        = 'backfill:legacy';
    protected $description = 'Idempotently backfill data from the legacy database into the unified schema.';
    protected $usage       = 'backfill:legacy [--dry-run] [--queue-tutor-resets]';
    protected $options     = [
        '--dry-run'             => 'Simulate the backfill without writing any rows to the target database.',
        '--queue-tutor-resets'  => 'Queue password reset tokens for all migrated tutors (use at cutover only).',
    ];

    public function run(array $params)
    {
        $dryRun          = array_key_exists('dry-run', $params) || CLI::getOption('dry-run') !== null;
        $queueTutorReset = (array_key_exists('queue-tutor-resets', $params) || CLI::getOption('queue-tutor-resets') !== null) ? true : null;

        CLI::write('Starting legacy backfill' . ($dryRun ? ' [DRY RUN]' : '') . '...', 'yellow');

        $service = new LegacyBackfillService();
        $result  = $service->run($dryRun, $queueTutorReset);

        CLI::newLine();
        foreach ($result['tables'] as $table => $stats) {
            $line = sprintf(
                '%-24s created: %-4d  skipped: %-4d',
                $table,
                $stats['created'],
                $stats['skipped']
            );
            if (! empty($stats['reasons'])) {
                $parts = [];
                foreach ($stats['reasons'] as $reason => $count) {
                    $parts[] = "{$reason}={$count}";
                }
                $line .= '  (' . implode(', ', $parts) . ')';
            }
            CLI::write($line, $stats['created'] > 0 ? 'green' : 'white');
        }

        CLI::newLine();
        CLI::write('Password resets queued: ' . $result['password_resets_queued'], 'cyan');
        CLI::write($dryRun ? 'Dry run complete. No rows were written.' : 'Backfill complete.', 'green');
    }
}
