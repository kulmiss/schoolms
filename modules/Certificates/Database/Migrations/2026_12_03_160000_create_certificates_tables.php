<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Certificates and letters (Phase 4 step 6): the school's templates with placeholders, and
 * every paper given out, with its own number and the exact text printed (so a reprint is
 * always the same paper).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certificate_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            // certificate (sideways, big name) | letter (letterhead page)
            $table->string('kind', 12);
            $table->string('name', 80);
            $table->string('title', 120);
            $table->text('body');
            // Up to three signature lines, e.g. ["Principal", "Class teacher"].
            $table->json('signers');
            $table->string('paper', 8)->default('A4');
            // The ready template it came from (made once per school), or null.
            $table->string('built_in', 30)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['school_id', 'kind']);
            // Each ready template is made once per school (null = the school's own).
            $table->unique(['school_id', 'built_in']);
        });

        Schema::create('certificate_issues', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('template_id')->nullable()->constrained('certificate_templates')->nullOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            // CERT-2027-0001 / LET-2027-0001: running per school, kind and year.
            $table->string('number', 30);
            $table->string('kind', 12);
            $table->string('title', 120);
            // The text exactly as printed (placeholders filled in).
            $table->text('body');
            $table->json('signers');
            $table->string('paper', 8);
            $table->date('issued_on');
            $table->foreignId('issued_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoked_reason', 255)->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamps();

            $table->unique(['school_id', 'number']);
            $table->index(['school_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificate_issues');
        Schema::dropIfExists('certificate_templates');
    }
};
