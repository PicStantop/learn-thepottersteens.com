<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use CodeIgniter\Database\RawSql;

class Phase6TutorAndAdminReview extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('courses', [
            'reviewed_by' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true, 'after' => 'rejection_reason'],
            'reviewed_at' => ['type' => 'DATETIME', 'null' => true, 'after' => 'reviewed_by'],
        ]);

        $this->forge->addColumn('lessons', [
            'needs_review' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0, 'after' => 'is_published'],
        ]);

        $this->forge->addColumn('assignments', [
            'accept_late' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => true, 'default' => null, 'after' => 'is_active'],
        ]);

        $this->forge->addColumn('tutor_earnings', [
            'paid_by' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true, 'after' => 'payout_notes'],
        ]);

        // Ensure 'clawback' is supported in tutor_earnings.status
        $this->db->query("ALTER TABLE tutor_earnings MODIFY COLUMN status ENUM('held','payable','paid','reversed','clawback') NOT NULL DEFAULT 'held'");

        $this->forge->addField([
            'id'            => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'course_id'     => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'tutor_id'      => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'subject'       => ['type' => 'VARCHAR', 'constraint' => 200],
            'body_html'     => ['type' => 'TEXT'],
            'is_published'  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'emails_queued' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'default' => 0],
            'created_at'    => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP')],
            'updated_at'    => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP')],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['course_id', 'created_at']);
        $this->forge->addKey('tutor_id');
        $this->forge->addForeignKey('course_id', 'courses', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('tutor_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('announcements', true);
    }

    public function down(): void
    {
        $this->forge->dropTable('announcements', true);
        $this->db->query("ALTER TABLE tutor_earnings MODIFY COLUMN status ENUM('held','payable','paid','reversed') NOT NULL DEFAULT 'held'");
        $this->forge->dropColumn('tutor_earnings', ['paid_by']);
        $this->forge->dropColumn('assignments', ['accept_late']);
        $this->forge->dropColumn('lessons', ['needs_review']);
        $this->forge->dropColumn('courses', ['reviewed_by', 'reviewed_at']);
    }
}
