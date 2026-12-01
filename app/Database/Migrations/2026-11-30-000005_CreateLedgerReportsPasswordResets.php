<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use CodeIgniter\Database\RawSql;

class CreateLedgerReportsPasswordResets extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'               => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'tutor_id'         => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'course_id'        => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'payment_id'       => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'gross_kobo'       => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'commission_bps'   => ['type' => 'SMALLINT', 'constraint' => 5, 'unsigned' => true],
            'commission_kobo'  => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'net_kobo'         => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'status'           => ['type' => 'ENUM', 'constraint' => ['held', 'payable', 'paid', 'reversed'], 'default' => 'held'],
            'available_at'     => ['type' => 'DATETIME'],
            'paid_at'          => ['type' => 'DATETIME', 'null' => true],
            'payout_reference' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'payout_notes'     => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'       => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP')],
            'updated_at'       => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP')],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('payment_id');
        $this->forge->addKey('tutor_id');
        $this->forge->addKey('status');
        $this->forge->addForeignKey('tutor_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('course_id', 'courses', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('payment_id', 'payments', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tutor_earnings', true);

        $this->forge->addField([
            'id'               => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'reporter_id'      => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'target_type'      => ['type' => 'ENUM', 'constraint' => ['discussion', 'course', 'user']],
            'target_id'        => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'reason'           => ['type' => 'VARCHAR', 'constraint' => 100],
            'details'          => ['type' => 'TEXT', 'null' => true],
            'status'           => ['type' => 'ENUM', 'constraint' => ['open', 'resolved', 'dismissed'], 'default' => 'open'],
            'resolved_by'      => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'resolution_notes' => ['type' => 'TEXT', 'null' => true],
            'created_at'       => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP')],
            'resolved_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('reporter_id');
        $this->forge->addKey('status');
        $this->forge->addKey(['target_type', 'target_id']);
        $this->forge->addForeignKey('reporter_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('resolved_by', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('reports', true);

        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'email'      => ['type' => 'VARCHAR', 'constraint' => 150],
            'token'      => ['type' => 'VARCHAR', 'constraint' => 100],
            'expires_at' => ['type' => 'DATETIME'],
            'used'       => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP')],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('token');
        $this->forge->addKey('email');
        $this->forge->createTable('password_resets', true);
    }

    public function down(): void
    {
        $this->forge->dropTable('password_resets', true);
        $this->forge->dropTable('reports', true);
        $this->forge->dropTable('tutor_earnings', true);
    }
}
