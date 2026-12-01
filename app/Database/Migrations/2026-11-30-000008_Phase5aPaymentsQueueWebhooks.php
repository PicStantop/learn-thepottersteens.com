<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use CodeIgniter\Database\RawSql;

class Phase5aPaymentsQueueWebhooks extends Migration
{
    public function up(): void
    {
        // 1. email_queue
        $this->forge->addField([
            'id'              => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'recipient_email' => ['type' => 'VARCHAR', 'constraint' => 150],
            'recipient_name'  => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'subject'         => ['type' => 'VARCHAR', 'constraint' => 255],
            'body_html'       => ['type' => 'LONGTEXT'],
            'body_text'       => ['type' => 'TEXT', 'null' => true],
            'status'          => ['type' => 'ENUM', 'constraint' => ['pending', 'processing', 'sent', 'failed'], 'default' => 'pending'],
            'attempts'        => ['type' => 'TINYINT', 'constraint' => 3, 'unsigned' => true, 'default' => 0],
            'last_error'      => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'scheduled_at'    => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP')],
            'sent_at'         => ['type' => 'DATETIME', 'null' => true],
            'created_at'      => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP')],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['status', 'scheduled_at']);
        $this->forge->createTable('email_queue', true);

        // 2. webhook_events
        $this->forge->addField([
            'id'           => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'provider'     => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'paystack'],
            'event_type'   => ['type' => 'VARCHAR', 'constraint' => 100],
            'reference'    => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'payload_hash' => ['type' => 'CHAR', 'constraint' => 64],
            'payload'      => ['type' => 'LONGTEXT'],
            'status'       => ['type' => 'ENUM', 'constraint' => ['processed', 'ignored', 'failed'], 'default' => 'processed'],
            'processed_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at'   => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP')],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['provider', 'payload_hash']);
        $this->forge->addKey('reference');
        $this->forge->createTable('webhook_events', true);

        // 3. Extend payments for manual_review
        $this->db->query("ALTER TABLE payments MODIFY COLUMN status ENUM('pending','paid','failed','refunded','manual_review') NOT NULL DEFAULT 'pending'");
        $this->forge->addColumn('payments', [
            'review_notes' => ['type' => 'TEXT', 'null' => true, 'after' => 'refund_reason'],
            'reviewed_by'  => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true, 'after' => 'review_notes'],
            'reviewed_at'  => ['type' => 'DATETIME', 'null' => true, 'after' => 'reviewed_by'],
        ]);

        // 4. Extend tutor_earnings for clawback
        $this->db->query("ALTER TABLE tutor_earnings MODIFY COLUMN status ENUM('held','payable','paid','reversed','clawback') NOT NULL DEFAULT 'held'");

        // 5. Extend coupon_uses for race over-limit flagging
        $this->forge->addColumn('coupon_uses', [
            'flagged_over_limit' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0, 'after' => 'discount_kobo'],
        ]);

        // 6. Extend assignment_submissions for resubmitted-after-grade note
        $this->forge->addColumn('assignment_submissions', [
            'was_graded_before_resubmit' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0, 'after' => 'status'],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('assignment_submissions', ['was_graded_before_resubmit']);
        $this->forge->dropColumn('coupon_uses', ['flagged_over_limit']);
        $this->forge->dropColumn('payments', ['review_notes', 'reviewed_by', 'reviewed_at']);
        $this->forge->dropTable('webhook_events', true);
        $this->forge->dropTable('email_queue', true);
    }
}
