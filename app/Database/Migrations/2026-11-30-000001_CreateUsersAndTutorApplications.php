<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use CodeIgniter\Database\RawSql;

class CreateUsersAndTutorApplications extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'                  => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'full_name'           => ['type' => 'VARCHAR', 'constraint' => 150],
            'email'               => ['type' => 'VARCHAR', 'constraint' => 150],
            'phone'               => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'password_hash'       => ['type' => 'VARCHAR', 'constraint' => 255],
            'dob'                 => ['type' => 'DATE', 'null' => true],
            'interest_tags'       => ['type' => 'TEXT', 'null' => true],
            'guardian_email'      => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'guardian_consent'    => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'guardian_consent_at' => ['type' => 'DATETIME', 'null' => true],
            'role'                => ['type' => 'ENUM', 'constraint' => ['learner', 'admin', 'superadmin'], 'default' => 'learner'],
            'tutor_status'        => ['type' => 'ENUM', 'constraint' => ['none', 'pending', 'approved', 'rejected', 'suspended'], 'default' => 'none'],
            'tutor_bio'           => ['type' => 'TEXT', 'null' => true],
            'tutor_photo_path'    => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'is_active'           => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'legacy_student_id'   => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'legacy_tutor_id'     => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'last_login'          => ['type' => 'DATETIME', 'null' => true],
            'created_at'          => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP')],
            'updated_at'          => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP')],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('email');
        $this->forge->addUniqueKey('legacy_student_id');
        $this->forge->addUniqueKey('legacy_tutor_id');
        $this->forge->addKey('role');
        $this->forge->addKey('tutor_status');
        $this->forge->createTable('users', true);

        $this->forge->addField([
            'id'           => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'user_id'      => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'bio'          => ['type' => 'TEXT'],
            'expertise'    => ['type' => 'VARCHAR', 'constraint' => 255],
            'sample_url'   => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'status'       => ['type' => 'ENUM', 'constraint' => ['pending', 'approved', 'rejected'], 'default' => 'pending'],
            'reviewed_by'  => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'review_notes' => ['type' => 'TEXT', 'null' => true],
            'reviewed_at'  => ['type' => 'DATETIME', 'null' => true],
            'created_at'   => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP')],
            'updated_at'   => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP')],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('user_id');
        $this->forge->addKey('status');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('reviewed_by', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('tutor_applications', true);
    }

    public function down(): void
    {
        $this->forge->dropTable('tutor_applications', true);
        $this->forge->dropTable('users', true);
    }
}
