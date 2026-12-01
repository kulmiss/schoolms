<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Which sections (and subjects) a teacher teaches. Teachers see the students of these
        // sections and of the sections they are class teacher of (D64).
        Schema::create('teacher_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_id')->constrained()->cascadeOnDelete();
            $table->foreignId('section_id')->constrained()->cascadeOnDelete();
            // null = the whole section (all subjects).
            $table->foreignId('subject_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'membership_id']);
            $table->index(['school_id', 'section_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_assignments');
    }
};
