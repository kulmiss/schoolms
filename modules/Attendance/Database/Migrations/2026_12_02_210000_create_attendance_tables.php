<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Present, absent, late, excused (built in, key set) + the school's own (key null).
        Schema::create('attendance_statuses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->string('key', 20)->nullable();
            $table->string('name', 40);
            $table->string('code', 3);
            $table->string('color', 10);
            // What it means in reports and alerts: present, absent, late or excused.
            $table->string('counts_as', 10);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['school_id', 'key'], 'att_statuses_key_unique');
            $table->unique(['school_id', 'name'], 'att_statuses_name_unique');
        });

        // One taking of attendance: a section on a day (slot 0) or in one lesson (slot = period id).
        Schema::create('attendance_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->foreignId('section_id')->constrained('sections')->cascadeOnDelete();
            $table->date('on_date');
            $table->unsignedBigInteger('slot')->default(0);
            // The lesson (per-lesson mode). No database link: the timetable is an optional module.
            $table->unsignedBigInteger('timetable_entry_id')->nullable();
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->nullOnDelete();
            $table->foreignId('taken_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('memberships')->nullOnDelete();
            // Set by the phone that saved it offline, so sending it twice saves it once.
            $table->uuid('client_uuid')->nullable();
            // +1 on every save: a phone that saves an older copy is told, never overwrites silently.
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->unique(['school_id', 'section_id', 'on_date', 'slot'], 'att_sessions_slot_unique');
            $table->unique(['school_id', 'client_uuid'], 'att_sessions_client_unique');
            $table->index(['school_id', 'on_date'], 'att_sessions_day_idx');
        });

        Schema::create('attendance_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('attendance_session_id')->constrained('attendance_sessions')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('status_id')->constrained('attendance_statuses')->restrictOnDelete();
            // Copied from the session so a student's history is one index read.
            $table->date('on_date');
            $table->string('note', 200)->nullable();
            $table->timestamps();

            $table->unique(['attendance_session_id', 'student_id'], 'att_records_once_unique');
            $table->index(['school_id', 'student_id', 'on_date'], 'att_records_student_idx');
            $table->index(['school_id', 'on_date', 'status_id'], 'att_records_day_idx');
        });

        // Absent / late alerts for parents. Recorded now, sent by notifications (Phase 6, D73).
        Schema::create('attendance_alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('attendance_record_id')->unique()->constrained('attendance_records')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->date('on_date');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'sent_at'], 'att_alerts_unsent_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_alerts');
        Schema::dropIfExists('attendance_records');
        Schema::dropIfExists('attendance_sessions');
        Schema::dropIfExists('attendance_statuses');
    }
};
