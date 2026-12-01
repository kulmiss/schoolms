<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The student's photo: a private file, shown only through a permission check.
        Schema::table('students', function (Blueprint $table): void {
            $table->foreignId('photo_file_id')->nullable()->after('national_id')->constrained('stored_files')->nullOnDelete();
        });

        // Medical notes, behind the "students.medical" field permission. Texts are encrypted at rest.
        Schema::create('student_medical', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('blood_group')->nullable();
            $table->text('allergies')->nullable();
            $table->text('conditions')->nullable();
            $table->text('medications')->nullable();
            $table->text('notes')->nullable();
            // true when there are allergies or conditions: class teachers see an alert (D62).
            $table->boolean('has_alert')->default(false);
            $table->timestamps();
        });

        // Documents (birth certificate, previous school, ...), behind "students.documents".
        Schema::create('student_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stored_file_id')->constrained('stored_files');
            $table->string('type', 30);
            $table->string('title', 120);
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['school_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_documents');
        Schema::dropIfExists('student_medical');
        Schema::table('students', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('photo_file_id');
        });
    }
};
