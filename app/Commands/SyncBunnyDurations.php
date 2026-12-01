<?php

namespace App\Commands;

use App\Libraries\BunnyService;
use App\Models\LessonModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class SyncBunnyDurations extends BaseCommand
{
    protected $group       = 'Marketplace';
    protected $name        = 'bunny:sync-durations';
    protected $description = 'Sync duration_secs and bunny_status from Bunny Stream API for lessons missing duration.';

    public function run(array $params)
    {
        $lessons = (new LessonModel())
            ->where('bunny_video_id IS NOT NULL')
            ->groupStart()
                ->where('duration_secs IS NULL')
                ->orWhere('duration_secs', 0)
            ->groupEnd()
            ->findAll();

        if (empty($lessons)) {
            CLI::write('All lessons already have duration_secs populated.', 'green');
            return;
        }

        $bunny   = new BunnyService();
        $model   = new LessonModel();
        $updated = 0;
        $failed  = 0;

        foreach ($lessons as $l) {
            $res = $bunny->getVideo((string) $l['bunny_video_id']);
            if (! $res['ok']) {
                CLI::write("Lesson #{$l['id']} ({$l['bunny_video_id']}): {$res['error']}", 'red');
                $failed++;
                continue;
            }

            $length   = (int) ($res['data']['length'] ?? 0);
            $bs       = (int) ($res['data']['status'] ?? 0);
            $dbStatus = $bs === 3 ? 'encoded' : ($bs >= 4 ? 'failed' : 'processing');

            $model->update((int) $l['id'], [
                'duration_secs' => $length > 0 ? $length : null,
                'bunny_status'  => $dbStatus,
            ]);
            $updated++;
        }

        CLI::write("Synced {$updated} lesson(s), {$failed} failed.", 'cyan');
    }
}
