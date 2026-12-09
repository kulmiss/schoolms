<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Staff leave (Phase 7 step 1, D157–D158): school-set types with yearly days, request → approve.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_types', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->string('name', 60);
            // Working days per school year; null = no limit.
            $table->unsignedSmallInteger('days_per_year')->nullable();
            // Paid leave is never cut from pay; approved unpaid leave is (D157).
            $table->boolean('paid');
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('leave_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('membership_id')->constrained('memberships')->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained('leave_types')->restrictOnDelete();
            // The school year the days count against.
            $table->foreignId('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            // Working days (weekends and holidays not counted).
            $table->unsignedSmallInteger('days');
            $table->text('reason')->nullable();
            // pending | approved | refused | cancelled
            $table->string('status', 10);
            $table->foreignId('decided_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'membership_id', 'starts_on']);
            $table->index(['school_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('leave_types');
    }
};
