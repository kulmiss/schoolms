<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * School notices (Phase 6 step 3, D126–D129). A notice goes to targets (whole school, classes,
 * sections, groups, one parent, all staff); the people it reached are saved when it is sent, with
 * the time each one read it. Groups are named lists of students and staff (D127).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notice_groups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->string('name', 80);
            $table->timestamps();

            $table->unique(['school_id', 'name']);
        });

        Schema::create('notice_group_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('notice_group_id')->constrained('notice_groups')->cascadeOnDelete();
            // A student or a staff member (one of the two).
            $table->foreignId('student_id')->nullable()->constrained('students')->cascadeOnDelete();
            $table->foreignId('membership_id')->nullable()->constrained('memberships')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['notice_group_id', 'student_id'], 'notice_group_student_unique');
            $table->unique(['notice_group_id', 'membership_id'], 'notice_group_staff_unique');
        });

        Schema::create('notices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->string('title', 120);
            $table->text('body');
            // Who it is for, for student-based targets.
            $table->boolean('to_parents');
            $table->boolean('to_students');
            $table->boolean('to_staff');
            $table->foreignId('stored_file_id')->nullable()->constrained('stored_files')->nullOnDelete();
            $table->foreignId('sent_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamp('sent_at');
            $table->unsignedInteger('recipients');
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'sent_at']);
        });

        Schema::create('notice_targets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('notice_id')->constrained('notices')->cascadeOnDelete();
            // school | class | section | group | parent | staff
            $table->string('kind', 10);
            // The class, section, group or parent (user) id; none for school and staff.
            $table->unsignedBigInteger('target_id')->nullable();
            // The name at the time it was sent (the class or group may be renamed later).
            $table->string('label', 120);
            $table->timestamps();
        });

        Schema::create('notice_recipients', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('notice_id')->constrained('notices')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // parent | student | staff: why this person got it.
            $table->string('as', 10);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->unique(['notice_id', 'user_id']);
            $table->index(['school_id', 'user_id', 'read_at'], 'notice_recipients_inbox_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notice_recipients');
        Schema::dropIfExists('notice_targets');
        Schema::dropIfExists('notices');
        Schema::dropIfExists('notice_group_members');
        Schema::dropIfExists('notice_groups');
    }
};
