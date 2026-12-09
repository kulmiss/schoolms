<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll (Phase 7 steps 2–3, D153–D156, D161). Money in whole minor units (cents), never floats.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Allowances and the school's deduction rules (D155).
        Schema::create('pay_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->string('name', 60);
            // allowance | deduction
            $table->string('kind', 10);
            // fixed | basic (% of basic) | gross (% of gross; deductions only)
            $table->string('method', 10);
            // fixed: the amount; percentages: basis points (100 = 1%).
            $table->unsignedBigInteger('value');
            // Highest amount, for percentages; null = no cap.
            $table->unsignedBigInteger('cap')->nullable();
            // Everyone on the payroll, or only the people it is given to.
            $table->boolean('for_everyone');
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('staff_pay', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_id')->constrained('memberships')->cascadeOnDelete();
            $table->unsignedBigInteger('basic');
            // On the monthly payroll or not (a volunteer, someone who left).
            $table->boolean('on_payroll')->default(true);
            $table->timestamps();

            $table->unique(['school_id', 'membership_id']);
        });

        // A person's own item: an allowance given to them, a different amount, or "not for this person".
        Schema::create('staff_pay_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_pay_id')->constrained('staff_pay')->cascadeOnDelete();
            $table->foreignId('pay_item_id')->constrained('pay_items')->cascadeOnDelete();
            // A fixed amount or a rate (basis points) of their own; null = the item's value.
            $table->unsignedBigInteger('value')->nullable();
            $table->boolean('excluded')->default(false);
            $table->timestamps();

            $table->unique(['staff_pay_id', 'pay_item_id']);
        });

        Schema::create('payroll_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            // The school's month (an E.C. money month in Ethiopian-calendar schools, D10).
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->date('period_from');
            $table->date('period_to');
            $table->unsignedSmallInteger('working_days');
            // draft | approved
            $table->string('status', 10);
            $table->unsignedBigInteger('gross')->default(0);
            $table->unsignedBigInteger('deductions')->default(0);
            $table->bigInteger('net')->default(0);
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['school_id', 'year', 'month']);
        });

        Schema::create('payslips', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('payroll_run_id')->constrained('payroll_runs')->cascadeOnDelete();
            $table->foreignId('membership_id')->constrained('memberships')->cascadeOnDelete();
            // Names at the time (a person may be renamed later).
            $table->string('name', 160);
            $table->string('job_title', 120)->nullable();
            $table->unsignedBigInteger('basic');
            $table->unsignedSmallInteger('leave_days');
            // Days the owner adds (D161).
            $table->unsignedSmallInteger('extra_days')->default(0);
            // A hint only: working days without a check-in.
            $table->unsignedSmallInteger('missing_checkins')->default(0);
            $table->unsignedBigInteger('absence_cut');
            // [{name, kind, amount}]
            $table->json('lines');
            $table->unsignedBigInteger('gross');
            $table->unsignedBigInteger('deductions');
            // Signed: a draft may show deductions bigger than the pay; such a month cannot be approved.
            $table->bigInteger('net');
            $table->timestamps();

            $table->unique(['payroll_run_id', 'membership_id']);
            $table->index(['school_id', 'membership_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payslips');
        Schema::dropIfExists('payroll_runs');
        Schema::dropIfExists('staff_pay_items');
        Schema::dropIfExists('staff_pay');
        Schema::dropIfExists('pay_items');
    }
};
