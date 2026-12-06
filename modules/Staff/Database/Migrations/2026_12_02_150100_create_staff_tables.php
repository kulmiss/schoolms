<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One record per staff member of a school (a membership with a staff role).
        Schema::create('staff_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('membership_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('staff_no', 40);
            $table->string('job_title', 80)->nullable();
            $table->string('department', 80)->nullable();
            // full_time | part_time | contract | volunteer
            $table->string('employment_type', 20)->nullable();
            $table->date('started_on')->nullable();
            $table->date('ended_on')->nullable();
            $table->string('gender', 10)->nullable();
            // Behind the field permission "staff.personal".
            $table->date('date_of_birth')->nullable();
            $table->string('national_id', 60)->nullable();
            $table->text('address')->nullable();
            $table->string('emergency_name', 120)->nullable();
            $table->string('emergency_phone', 32)->nullable();
            $table->string('emergency_relation', 40)->nullable();
            // [{title, institution, year}]
            $table->json('qualifications')->nullable();
            $table->timestamps();

            $table->unique(['school_id', 'staff_no']);
        });

        // Bank details: every value encrypted; field permission "staff.bank" (owner + accountant).
        Schema::create('staff_bank_details', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_profile_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('bank_name')->nullable();
            $table->text('branch_name')->nullable();
            $table->text('account_name')->nullable();
            $table->text('account_number')->nullable();
            $table->text('mobile_money')->nullable();
            $table->timestamps();
        });

        // Contracts and other documents (private files), field permission "staff.documents".
        Schema::create('staff_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('staff_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stored_file_id')->constrained('stored_files');
            // contract | certificate | cv | id_document | other
            $table->string('type', 30);
            $table->string('title', 120);
            // Contracts: from / until (until empty = open-ended).
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['school_id', 'staff_profile_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_documents');
        Schema::dropIfExists('staff_bank_details');
        Schema::dropIfExists('staff_profiles');
    }
};
