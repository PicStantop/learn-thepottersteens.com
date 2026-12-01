<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use CodeIgniter\Database\RawSql;

class CreateCouponsPaymentsEnrollments extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'               => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'code'             => ['type' => 'VARCHAR', 'constraint' => 50],
            'course_id'        => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'created_by'       => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'discount_type'    => ['type' => 'ENUM', 'constraint' => ['flat', 'percent'], 'default' => 'flat'],
            'discount_value'   => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'max_uses'         => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'uses_count'       => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'default' => 0],
            'expires_at'       => ['type' => 'DATETIME', 'null' => true],
            'is_active'        => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'note'             => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'legacy_coupon_id' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'created_at'       => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP')],
            'updated_at'       => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP')],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('code');
        $this->forge->addUniqueKey('legacy_coupon_id');
        $this->forge->addKey('course_id');
        $this->forge->addKey('is_active');
        $this->forge->addForeignKey('course_id', 'courses', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('created_by', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('coupons', true);

        $this->forge->addField([
            'id'               => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'user_id'          => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'course_id'        => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'reference'        => ['type' => 'VARCHAR', 'constraint' => 100],
            'provider'         => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'paystack'],
            'base_amount_kobo' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'discount_kobo'    => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'default' => 0],
            'amount_paid_kobo' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'currency'         => ['type' => 'CHAR', 'constraint' => 3, 'default' => 'NGN'],
            'status'           => ['type' => 'ENUM', 'constraint' => ['pending', 'paid', 'failed', 'refunded'], 'default' => 'pending'],
            'coupon_id'        => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'paid_at'          => ['type' => 'DATETIME', 'null' => true],
            'refunded_at'      => ['type' => 'DATETIME', 'null' => true],
            'refund_reason'    => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'metadata'         => ['type' => 'TEXT', 'null' => true],
            'created_at'       => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP')],
            'updated_at'       => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP')],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('reference');
        $this->forge->addKey('user_id');
        $this->forge->addKey('course_id');
        $this->forge->addKey('status');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('course_id', 'courses', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('coupon_id', 'coupons', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('payments', true);

        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'user_id'     => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'course_id'   => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'source'      => ['type' => 'ENUM', 'constraint' => ['techverse', 'self', 'admin', 'coupon'], 'default' => 'self'],
            'status'      => ['type' => 'ENUM', 'constraint' => ['active', 'revoked'], 'default' => 'active'],
            'payment_id'  => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'enrolled_at' => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP')],
            'revoked_at'  => ['type' => 'DATETIME', 'null' => true],
            'created_at'  => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP')],
            'updated_at'  => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP')],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['user_id', 'course_id']);
        $this->forge->addKey('course_id');
        $this->forge->addKey('status');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('course_id', 'courses', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('payment_id', 'payments', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('enrollments', true);

        $this->forge->addField([
            'id'            => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'coupon_id'     => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'user_id'       => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'course_id'     => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'payment_id'    => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'discount_kobo' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'default' => 0],
            'created_at'    => ['type' => 'DATETIME', 'default' => new RawSql('CURRENT_TIMESTAMP')],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['coupon_id', 'user_id', 'course_id']);
        $this->forge->addKey('user_id');
        $this->forge->addForeignKey('coupon_id', 'coupons', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('course_id', 'courses', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('payment_id', 'payments', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('coupon_uses', true);
    }

    public function down(): void
    {
        $this->forge->dropTable('coupon_uses', true);
        $this->forge->dropTable('enrollments', true);
        $this->forge->dropTable('payments', true);
        $this->forge->dropTable('coupons', true);
    }
}
