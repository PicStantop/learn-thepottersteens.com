<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddTokenExpiryAndSecurityFields extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('users', [
            'email_verify_expires_at' => [
                'type'  => 'DATETIME',
                'null'  => true,
                'after' => 'email_verify_token',
            ],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('users', ['email_verify_expires_at']);
    }
}
