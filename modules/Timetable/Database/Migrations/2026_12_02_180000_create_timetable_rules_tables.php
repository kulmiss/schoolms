<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // School-wide limits for teachers (used by the generator, and as warnings by hand).
        Schema::create('timetable_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('teacher_max_per_day')->default(6);
            $table->unsignedSmallInteger('teacher_max_per_week')->default(30);
            $table->timestamps();
        });

        // Times a teacher cannot teach: one period, or a whole day (period empty).
        Schema::create('teacher_unavailability', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday');
            $table->foreignId('period_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'membership_id'], 'tt_unavail_member_idx');
        });

        // How many double lessons a week a subject has in a class.
        Schema::create('timetable_subject_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('doubles')->default(0);
            $table->timestamps();

            $table->unique(['class_id', 'subject_id'], 'tt_subject_rules_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timetable_subject_rules');
        Schema::dropIfExists('teacher_unavailability');
        Schema::dropIfExists('timetable_settings');
    }
};
