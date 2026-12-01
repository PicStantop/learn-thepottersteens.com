<?php

namespace App\Models;

use CodeIgniter\Model;

class WebhookEventModel extends Model
{
    protected $table          = 'webhook_events';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = false;
    protected $allowedFields  = [
        'provider',
        'event_type',
        'reference',
        'payload_hash',
        'payload',
        'status',
        'processed_at',
    ];
}
