<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use CodeIgniter\Database\RawSql;

class CreateCoursesAndLessons extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'                => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'public_token'      => ['type' => 'CHAR', 'constraint' => 32],
            'tutor_id'          => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'delivery_type'     => ['type' => 'ENUM', 'constraint' => ['cohort', 'self_paced'], 'default' => 'self_paced'],
            'track'             => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'category'          => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'level'             => ['type' => 'ENUM', 'constraint' => ['beginner', 'intermediate', 'advanced'], 'default' => 'beginner'],
            'title'             => ['type' => 'VARCHAR', 'constraint' => 200],
            'description'       => ['type' => 'TEXT', 'null' => true],
            'outcomes'          => ['type' => 'TEXT', 'null' => true],
            'thumbnail_path'    => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'price_kobo'        => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'default' => 0],
            'is_platform_owned' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'status'            => ['type' => 'ENUM', 'constraint' => ['draft', 'pending_review', 'published', 'rejected', 'unpublished'], 'default' => 'draft'],
            'rejection_reason'  => ['type' => 'TEXT', 'null' => true],
            'legacy_course_id'  => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'created_at'        => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP')],
            'updated_at'        => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP')],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('public_token');
        $this->forge->addUniqueKey('legacy_course_id');
        $this->forge->addKey('tutor_id');
        $this->forge->addKey('track');
        $this->forge->addKey('status');
        $this->forge->addKey('delivery_type');
        $this->forge->addForeignKey('tutor_id', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('courses', true);

        $this->forge->addField([
            'id'               => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'public_token'     => ['type' => 'CHAR', 'constraint' => 32],
            'course_id'        => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'title'            => ['type' => 'VARCHAR', 'constraint' => 200],
            'description'      => ['type' => 'TEXT', 'null' => true],
            'bunny_video_id'   => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'bunny_status'     => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'pending'],
            'duration_secs'    => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'order_index'      => ['type' => 'SMALLINT', 'constraint' => 5, 'unsigned' => true, 'default' => 0],
            'is_preview'       => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'is_published'     => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'created_by'       => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'legacy_lesson_id' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'created_at'       => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP')],
            'updated_at'       => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP')],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('public_token');
        $this->forge->addUniqueKey('legacy_lesson_id');
        $this->forge->addKey('course_id');
        $this->forge->addKey('bunny_video_id');
        $this->forge->addKey(['course_id', 'order_index']);
        $this->forge->addForeignKey('course_id', 'courses', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('created_by', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('lessons', true);
    }

    public function down(): void
    {
        $this->forge->dropTable('lessons', true);
        $this->forge->dropTable('courses', true);
    }
}
