<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A day plan of periods and breaks; each school day (0 = Sunday … 6 = Saturday) uses one.
        Schema::create('bell_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->string('name', 60);
            $table->json('weekdays');
            $table->timestamps();
        });

        Schema::create('periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('bell_schedule_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            // "HH:MM" (24 hours): the same text on every database, and it sorts correctly.
            $table->string('starts_at', 5);
            $table->string('ends_at', 5);
            $table->boolean('is_break')->default(false);
            $table->timestamps();

            $table->index(['school_id', 'bell_schedule_id']);
        });

        // One lesson: a section has a subject with a teacher, every week on this day and period.
        Schema::create('timetable_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->foreignId('section_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday');
            $table->foreignId('period_id')->constrained()->restrictOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            // null = no teacher chosen yet.
            $table->foreignId('teacher_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamps();

            // Short names: MySQL and MariaDB allow at most 64 letters.
            $table->index(['school_id', 'academic_year_id', 'section_id'], 'tt_entries_section_idx');
            $table->index(['school_id', 'academic_year_id', 'teacher_id', 'weekday'], 'tt_entries_teacher_idx');
        });

        // A lesson on one date taught by somebody else (or not taught: substitute empty).
        Schema::create('substitutions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('timetable_entry_id')->constrained()->cascadeOnDelete();
            $table->date('on_date');
            $table->foreignId('substitute_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->string('note', 200)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['timetable_entry_id', 'on_date']);
            $table->index(['school_id', 'on_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('substitutions');
        Schema::dropIfExists('timetable_entries');
        Schema::dropIfExists('periods');
        Schema::dropIfExists('bell_schedules');
    }
};
