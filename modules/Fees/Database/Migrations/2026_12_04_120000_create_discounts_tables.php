<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Discounts, scholarships, the sibling rule and late fees (Phase 5 step 3, D102–D107).
 * charge_discounts says which discount lowered which charge by how much; student_charges.discount
 * is their sum, kept in the same transaction.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_charges', function (Blueprint $table): void {
            // A late fee points to the charge it was added for: one late fee per charge, ever.
            $table->foreignId('late_for_charge_id')->nullable()->after('fee_instalment_id')->unique()
                ->constrained('student_charges')->nullOnDelete();
        });

        Schema::create('discounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            // percent (value in hundredths of a percent: 10000 = 100%) | fixed (value in minor units)
            $table->string('kind', 8);
            $table->unsignedBigInteger('value');
            $table->json('fee_type_ids');
            $table->string('reason', 255);
            $table->foreignId('given_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamp('ended_at')->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->string('end_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['school_id', 'student_id', 'academic_year_id']);
        });

        Schema::create('sibling_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->unique()->constrained()->cascadeOnDelete();
            // Hundredths of a percent for the 2nd, 3rd and 4th-or-later child (D93).
            $table->unsignedSmallInteger('second_bp')->default(0);
            $table->unsignedSmallInteger('third_bp')->default(0);
            $table->unsignedSmallInteger('fourth_bp')->default(0);
            $table->json('fee_type_ids');
            $table->foreignId('set_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('charge_discounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_charge_id')->constrained()->cascadeOnDelete();
            // The discount, or null for the sibling rule.
            $table->foreignId('discount_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount');
            $table->timestamps();

            $table->index(['school_id', 'student_charge_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('charge_discounts');
        Schema::dropIfExists('sibling_rules');
        Schema::dropIfExists('discounts');
        Schema::table('student_charges', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('late_for_charge_id');
        });
    }
};
