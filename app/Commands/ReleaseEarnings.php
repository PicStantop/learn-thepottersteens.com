<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;

class ReleaseEarnings extends BaseCommand
{
    protected $group       = 'Marketplace';
    protected $name        = 'earnings:release';
    protected $description = 'Move held tutor_earnings whose available_at has passed to payable.';

    public function run(array $params)
    {
        $db  = Database::connect();
        $now = date('Y-m-d H:i:s');

        $db->query(
            'UPDATE tutor_earnings SET status = "payable" WHERE status = "held" AND available_at <= ?',
            [$now]
        );

        CLI::write('Released ' . $db->affectedRows() . ' earning record(s) to payable.', 'green');
    }
}
