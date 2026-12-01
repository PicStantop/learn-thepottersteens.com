# Backfill Verification Report (Staging)

Generated against `pottersteens_legacy_staging` (restored from `fyphbhcf_thepottersteens.sql`) and `pottersteens_learn_staging`.

## 1. Table Count Comparison

| Legacy Table | Legacy Rows | New Table | New Rows | Notes |
|---|---:|---|---:|---|
| `tutors` | 5 | `users` (`legacy_tutor_id IS NOT NULL`) | 5 | All `tutor_status = 'approved'` |
| `tutors` | 5 | `tutor_applications` | 5 | Synced `status = 'approved'` |
| `students` | 5 | `users` (`legacy_student_id IS NOT NULL`) | 5 | `guardian_consent_source = 'legacy_program'`, `guardian_consent = 0` |
| `courses` | 2 | `courses` | 2 | `delivery_type = 'cohort'`, `is_platform_owned = 1`, `status = 'published'` |
| `students` (track) | 5 | `enrollments` | 5 | `source = 'admin'`, `status = 'active'` |
| `lessons` | 22 | `lessons` | 22 | `bunny_status = 'encoded'`, zero dates sanitized |
| `lesson_progress` | 0 | `lesson_progress` | 0 | - |
| `assignments` | 13 | `assignments` | 13 | All mapped to `CANVA MASTERY COURSE` |
| `assignment_submissions` | 13 | `assignment_submissions` | 13 | All mapped to `dimejioluitan@yahoo.com` |
| `discussions` | 6 | `discussions` | 6 | Top-level posts inserted before replies |
| `techverse_coupons` | 1 | `coupons` | 1 | `DIGLAB` migrated as `flat`, `500000` kobo, `max_uses = 15` |
| `techverse_enrollments` | 0 | `payments` | 0 | - |

## 2. Spot Checks

### Student 1 Enrollment (Lowercase Track)
- Legacy `students.id = 1` (`dimejioluitan@yahoo.com`) has `track = 'creative design'` (lowercase).
- Legacy `courses.id = 2` (`CANVA MASTERY COURSE`) has `track = 'Creative Design'`.
- Backfill matched case-insensitively and created `enrollments.id = 1` (`user_id = 6`, `course_id = 2`, `source = 'admin'`, `status = 'active'`).

### Role & Superadmin Check
- `users.id = 1` (`newstantop@gmail.com`) has `role = 'superadmin'` and `tutor_status = 'approved'`.
- All other 4 migrated tutors have `role = 'learner'` and `tutor_status = 'approved'`.
- All 5 migrated students have `role = 'learner'` and `tutor_status = 'none'`.

### Discussion `parent_id` & Author Mapping
| New ID | Legacy ID | `parent_id` | `author_role` | Author | Content Snippet |
|---:|---:|---:|---|---|---|
| 1 | 1 | `NULL` | `learner` | Oluitan Oreoluwa | `Are flyers the same thing as IG post` |
| 2 | 2 | `NULL` | `tutor` | Victor Olatunji | `Greetings, creatives...` |
| 3 | 6 | `NULL` | `learner` | Adisa Demilade | `Mr Stanley, Will the Robot we create be` |
| 4 | 3 | `1` | `tutor` | Victor Olatunji | `Not necessarily. If you are referring to` |
| 5 | 4 | `2` | `learner` | Oluitan Oreoluwa | `Ok sir` |
| 6 | 5 | `1` | `learner` | Oluitan Oreoluwa | `Ok sir,thank you sir` |

### Submission File Paths
| New ID | Legacy ID | `file_path` | `file_original_name` |
|---:|---:|---|---|
| 4 | 6 | `uploads/assignments/12/1/1786732379_WHERE_INNOVATION_MEETS_EXCELLENCE.png` | `WHERE INNOVATION MEETS EXCELLENCE.png` |
| 5 | 7 | `uploads/assignments/9/1/1786980868_Social_Awareness_Campaigns.pdf` | `Social Awareness Campaigns.pdf` |
| 6 | 8 | `uploads/assignments/10/1/1786982331_5_THINGS_CANVA_CAN_HELP_US_CREATE_ARE.pdf` | `5 THINGS CANVA CAN HELP US CREATE ARE.pdf` |
| 9 | 11 | `uploads/assignments/16/1/1788210702_3_file_png.png` | `3 file png.png` |

## 3. Collation Check
- Production legacy database uses `utf8mb4_0900_ai_ci` (MySQL 8.0).
- Local staging uses MariaDB 10.4 with `utf8mb4_unicode_ci`.
- Both collations are case-insensitive and accent-insensitive for email uniqueness, and `LegacyBackfillService` and `AuthController` normalize all email addresses with `strtolower(trim($email))` before querying or inserting.
