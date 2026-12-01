<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use CodeIgniter\Database\RawSql;

class CreateLearningTables extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'           => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'user_id'      => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'lesson_id'    => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'watched_pct'  => ['type' => 'TINYINT', 'constraint' => 3, 'unsigned' => true, 'default' => 0],
            'completed'    => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'last_watched' => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP')],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['user_id', 'lesson_id']);
        $this->forge->addKey('lesson_id');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('lesson_id', 'lessons', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('lesson_progress', true);

        $this->forge->addField([
            'id'                   => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'course_id'            => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'lesson_id'            => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'title'                => ['type' => 'VARCHAR', 'constraint' => 255],
            'description'          => ['type' => 'TEXT', 'null' => true],
            'due_date'             => ['type' => 'DATETIME', 'null' => true],
            'max_score'            => ['type' => 'SMALLINT', 'constraint' => 5, 'unsigned' => true, 'default' => 100],
            'is_active'            => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'legacy_assignment_id' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'created_at'           => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP')],
            'updated_at'           => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP')],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('legacy_assignment_id');
        $this->forge->addKey('course_id');
        $this->forge->addKey('lesson_id');
        $this->forge->addForeignKey('course_id', 'courses', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('lesson_id', 'lessons', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('assignments', true);

        $this->forge->addField([
            'id'                   => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'assignment_id'        => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'user_id'              => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'content'              => ['type' => 'TEXT', 'null' => true],
            'file_path'            => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'file_original_name'   => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'file_url'             => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'score'                => ['type' => 'SMALLINT', 'constraint' => 5, 'unsigned' => true, 'null' => true],
            'feedback'             => ['type' => 'TEXT', 'null' => true],
            'status'               => ['type' => 'ENUM', 'constraint' => ['submitted', 'graded', 'returned'], 'default' => 'submitted'],
            'submitted_at'         => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP')],
            'graded_at'            => ['type' => 'DATETIME', 'null' => true],
            'legacy_submission_id' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['assignment_id', 'user_id']);
        $this->forge->addUniqueKey('legacy_submission_id');
        $this->forge->addKey('user_id');
        $this->forge->addForeignKey('assignment_id', 'assignments', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('assignment_submissions', true);

        $this->forge->addField([
            'id'                   => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'course_id'            => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'lesson_id'            => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'user_id'              => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'author_role'          => ['type' => 'ENUM', 'constraint' => ['learner', 'tutor', 'admin'], 'default' => 'learner'],
            'parent_id'            => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'content'              => ['type' => 'TEXT'],
            'is_pinned'            => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'is_hidden'            => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'legacy_discussion_id' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'created_at'           => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP')],
            'updated_at'           => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP')],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('legacy_discussion_id');
        $this->forge->addKey('course_id');
        $this->forge->addKey('lesson_id');
        $this->forge->addKey('parent_id');
        $this->forge->addForeignKey('course_id', 'courses', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('lesson_id', 'lessons', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('parent_id', 'discussions', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('discussions', true);
    }

    public function down(): void
    {
        $this->forge->dropTable('discussions', true);
        $this->forge->dropTable('assignment_submissions', true);
        $this->forge->dropTable('assignments', true);
        $this->forge->dropTable('lesson_progress', true);
    }
}
