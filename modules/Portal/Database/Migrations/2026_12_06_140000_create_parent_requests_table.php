<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Parent requests (Phase 6 step 5, D134, D136): an absence/leave for days, or a letter. The office
 * approves or refuses with a note. An approved letter is issued in Certificates and linked here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parent_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            // absence | letter
            $table->string('kind', 10);
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('parent_user_id')->constrained('users')->cascadeOnDelete();
            $table->date('from_on')->nullable();
            $table->date('to_on')->nullable();
            $table->string('reason', 500);
            $table->foreignId('template_id')->nullable()->constrained('certificate_templates')->nullOnDelete();
            // waiting | approved | refused
            $table->string('status', 10);
            $table->foreignId('decided_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 255)->nullable();
            $table->foreignId('certificate_issue_id')->nullable()->constrained('certificate_issues')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'status', 'id']);
            $table->index(['school_id', 'parent_user_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parent_requests');
    }
};
