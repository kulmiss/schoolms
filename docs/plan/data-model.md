# Data model (Phase 0 draft)

Plain-English rules first, then the tables per area.

## Global rules

| Rule | How |
|---|---|
| Every school row is tagged | Every tenant table has `school_id` (NOT NULL, indexed, first column of every composite index). A `BelongsToSchool` trait adds a global scope + sets `school_id` on create. |
| Branch-level data | Tables that belong to a branch also have `branch_id` (nullable = "whole school"). |
| No cross-school links | Every foreign key between tenant tables is checked in the same school (composite FK `(school_id, id)` where possible, plus validation rules + tests). |
| Archive, not delete | Soft deletes (`deleted_at`, `deleted_by`). Recycle bin = soft-deleted rows < 30 days. A nightly job purges older rows, **except** protected tables (money, published marks, logs), which can never be purged. |
| Money | Stored as **whole minor units** in `BIGINT` (e.g. 1250 = 12.50) + the school's currency code. The number of decimals comes from ISO 4217 (0 for UGX/JPY, 2 for USD/ETB, 3 for KWD). No floats anywhere. |
| Dates | Stored as Gregorian (`DATE` / UTC `DATETIME`). The Ethiopian calendar is a display + input layer, plus E.C. month boundaries for monthly fees/payroll (Pagume joins Nehase). |
| IDs | `BIGINT` auto-increment internally, plus a `ulid` public id for URLs/API (no guessable ids in URLs). |
| Audit | Every change to marks, fees, payments, settings, roles writes an append-only `activity_log` row (hash-chained so edits are detectable). |
| DB support | MySQL 8 **and** MariaDB 10.11+ (no JSON features or functions that differ between them; tested on both in CI). SQLite for fast tests. |

## 1. Platform (not tenant-scoped)

| Table | Purpose / key columns |
|---|---|
| `users` | One person = one account. `name`, `email` (unique, nullable), `phone` (unique, nullable), `username` (unique worldwide, nullable), `password`, `pin_hash`, `google_id`, `two_factor_secret` (encrypted), `locale`, `theme`, `platform_role` (null / owner / support / billing) |
| `schools` | The tenant. `name`, `code`, `country`, `currency`, `timezone`, `date_format`, `calendar` (gregorian/ethiopian), `week_start`, `weekend_days`, `student_id_mode` + `student_id_format`, `logo_file_id`, `brand_colors`, `status` (active / read_only / suspended / closing / closed), `is_demo`, `data_keep_until` |
| `modules` | Registry: `key`, `name`, `is_core`, `version` |
| `feature_switches` | `module_key` / `feature_key`, `scope` (global / plan / school), `scope_id`, `enabled`. Effective = all levels ON. |
| `plans`, `plan_limits`, `plan_prices` | Free/Basic/Pro; limits (students, branches, storage MB, modules); prices per region tier + period (month / term / year) |
| `subscriptions` | school, plan, period, `starts_at`, `ends_at`, `grace_ends_at`, `activated_by` |
| `platform_invoices`, `platform_receipts` | Your invoices/receipts to schools (sequential numbers, tax %, company details snapshot) |
| `upgrade_requests`, `closure_requests` | From schools → Super Admin + Telegram |
| `sms_providers`, `sms_provider_countries` | Pluggable providers per country (credentials encrypted) |
| `message_credit_ledger` | Credits bought / used per school (SMS, WhatsApp), append-only |
| `whats_new_posts`, `maintenance_windows` | In-app news; maintenance (message or block, per school or all) |
| `feedback_reports` | Bug/feedback with screenshot file |
| `platform_audit_log` | Private log of Super Admin + helper actions (incl. "log in as"); only the platform owner can read it |
| `login_history`, `user_sessions` | Device, IP, time; "sign out all devices" |
| `push_subscriptions` | Web push endpoints per user/device |
| `backups`, `watchdog_events` | Backup runs, alerts |

## 2. Core tenant tables

| Table | Purpose |
|---|---|
| `branches` | A school's branches |
| `memberships` | user ↔ school link (status, `last_used_at`). Owner: max one school with role owner. |
| `roles`, `permissions`, `role_permission` | Prebuilt + custom roles per school |
| `membership_roles` | membership, role, `branch_id` (null = all branches) |
| `field_permissions` | role × entity × field → hidden / view / edit |
| `teacher_scopes` | membership × section × subject (what a teacher can see) |
| `invitations` | email/SMS link or code, expiry, role |
| `settings` | `school_id`, `module_key`, `key`, `value` (typed) |
| `files` | Private files: `disk`, `path`, `size`, `mime`, owner (morph), `visibility` = private. Served only through signed, permission-checked routes. |
| `activity_log` | Append-only, hash-chained |
| `notifications`, `notification_preferences` | Per type × channel per user |
| `outgoing_messages` | Email/SMS/WhatsApp/push queue log with status (for throttling + credits) |
| `insights`, `fraud_alerts` | Rule results |

## 3. School structure + people (Phase 2)

| Table | Purpose |
|---|---|
| `academic_years`, `terms` | Per school; a year is archived = read-only |
| `holidays`, `events` | Holidays block attendance / move due dates; events shown to parents + iCal |
| `levels` | KG / primary / secondary / course (for tuition centres) |
| `classes`, `sections` | Section has `class_teacher_id` |
| `subjects`, `class_subjects`, `student_subjects` | Core + electives |
| `students` | `student_no`, names, dob, gender, photo, address, status (active / left / alumni), `user_id` (login, optional), `family_id` |
| `enrollments` | student × year × branch × section (full history; branch moves create a new row) |
| `families` | Groups siblings (for sibling discount + parent switcher) |
| `guardians`, `student_guardian` | Several guardians, relation, primary, emergency contact, `user_id` for portal |
| `medical_records`, `student_documents` | Field-permission protected |
| `staff`, `staff_branch`, `staff_contracts`, `staff_documents`, `staff_qualifications` | Staff records |
| `staff_bank_details` | Encrypted columns; owner/accountant only |
| `imports`, `import_rows` | Excel/CSV import with per-row errors + duplicate warnings |
| `bell_schedules`, `periods` | Periods + breaks per weekday |
| `timetable_entries` | section × period × subject × teacher × weekday (× term) |
| `timetable_rules`, `teacher_unavailability` | Generator rules |
| `substitutions` | date × period × absent teacher × substitute |

## 4. Attendance (Phase 3)

`attendance_statuses` (school custom + built-in), `attendance_sessions` (section, date, period nullable, taken_by, `client_uuid` for offline), `attendance_records`, `staff_attendance` (check in/out), `student_card_tokens` (random QR codes).

## 5. Exams + reports (Phase 4)

`exam_types` (weight), `exams`, `exam_subjects` (max marks, date, time), `marks` (value, `version`, `client_uuid`), `grading_scales`, `grade_bands`, `result_publications` (lock), `mark_change_requests` (principal approval), `report_card_templates`, `report_cards` (draft / approved / published, pdf file), `comment_rules`, `report_comments`, `promotion_runs`, `promotion_items`, `document_templates` (certificates/letters with placeholders), `issued_documents`, `id_card_templates`.

## 6. Fees + finance (Phase 5)

| Table | Purpose |
|---|---|
| `fee_types`, `fee_structures`, `fee_instalments` | Per class/year, due dates |
| `student_charges` | What a student owes (amount, due date, moved due date, status) |
| `discounts`, `discount_approvals` | Approved by owner/principal |
| `discount_rules` | Sibling rule (approved once by owner) |
| `late_fee_rules`, `late_fee_waivers` | Fixed or %, waiver needs reason |
| `payments`, `payment_allocations` | Oldest debt first, cashier can change |
| `receipts`, `receipt_sequences` | Sequential per branch, never edited, void only (+reason) |
| `refunds`, `credit_ledger` | Owner approval, logged |
| `opening_balances` | Import for new schools |
| `cashier_closings` | Daily closing per cashier |
| `expenses`, `expense_categories` | Simple expense log |
| `reminder_schedules` | e.g. −7, 0, +7 days |

Protected (never purged, never hard-deleted): `payments`, `payment_allocations`, `receipts`, `refunds`, `credit_ledger`, `cashier_closings`, `marks` of published results, `report_cards` (published), `activity_log`.

## 7. Portal + communication (Phase 6)

`notices`, `notice_targets`, `notice_reads`, `conversations`, `conversation_participants`, `messages`, `homework`, `question_bank`, `questions`, `quizzes`, `quiz_questions`, `quiz_attempts`, `quiz_answers`, `behaviour_records`, `parent_requests`, `surveys`, `survey_questions`, `survey_responses`, `calendar_feed_tokens`.

## 8. Staff tools (Phase 7)

`salary_structures`, `salary_components` (allowances/deductions), `deduction_rules`, `payroll_runs`, `payslips`, `payslip_lines`, `leave_types`, `leave_requests`, `lesson_plans`, `diary_entries`.

## Scale check (10,000 students)

| Table | Rows per year (10k students) | Plan |
|---|---|---|
| `attendance_records` (per period, 7/day, 190 days) | ~13 million | Index `(school_id, session_id)`, monthly summary table for dashboards |
| `marks` | ~1 million | Index `(school_id, exam_subject_id, student_id)` |
| `activity_log` | ~2–5 million | Index `(school_id, created_at)`, archive by year |

Dashboards read from **summary tables** updated by queued jobs, never from raw rows, so pages stay fast on shared hosting.
