<?php

namespace App\Models;

use CodeIgniter\Model;

class UserModel extends Model
{
    protected $table          = 'users';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'full_name',
        'email',
        'email_verified_at',
        'email_verify_token',
        'email_verify_expires_at',
        'phone',
        'password_hash',
        'dob',
        'interest_tags',
        'guardian_email',
        'guardian_consent',
        'guardian_consent_at',
        'guardian_consent_source',
        'role',
        'tutor_status',
        'tutor_bio',
        'tutor_photo_path',
        'is_active',
        'legacy_student_id',
        'legacy_tutor_id',
        'migrated_at',
        'last_login',
    ];
}
