<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddAuthAndConsentFields extends Migration
{
    public function up(): void
    {
        $fields = [
            'email_verified_at' => [
                'type'  => 'DATETIME',
                'null'  => true,
                'after' => 'email',
            ],
            'email_verify_token' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
                'after'      => 'email_verified_at',
            ],
            'guardian_consent_source' => [
                'type'       => 'ENUM',
                'constraint' => ['legacy_program', 'self_signup', 'recollected'],
                'null'       => true,
                'after'      => 'guardian_consent_at',
            ],
            'migrated_at' => [
                'type'  => 'DATETIME',
                'null'  => true,
                'after' => 'legacy_tutor_id',
            ],
        ];

        $this->forge->addColumn('users', $fields);
        $this->db->query('ALTER TABLE users ADD UNIQUE KEY idx_email_verify_token (email_verify_token)');
    }

    public function down(): void
    {
        $this->db->query('ALTER TABLE users DROP INDEX idx_email_verify_token');
        $this->forge->dropColumn('users', [
            'email_verified_at',
            'email_verify_token',
            'guardian_consent_source',
            'migrated_at',
        ]);
    }
}
