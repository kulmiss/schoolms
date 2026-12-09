<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Extra money, credit and refunds (Phase 5 step 4, D92, D108). Extra money on a payment waits for
 * the owner. Credit is a per-student book (append-only): approved extra money and opening credit
 * add to it; paying fees with it and refunds take from it. Never edited or deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            // The part above what was owed (0 = none), and the owner's decision on it.
            $table->unsignedBigInteger('advance')->default(0)->after('balance_after');
            $table->string('advance_status', 10)->nullable()->after('advance'); // waiting | approved | refused
            $table->foreignId('advance_decided_by')->nullable()->after('advance_status')->constrained('memberships')->nullOnDelete();
            $table->timestamp('advance_decided_at')->nullable()->after('advance_decided_by');
        });

        Schema::create('refunds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            // credit (from the credit book) | advance (extra money the owner refused)
            $table->string('kind', 8);
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('amount');
            $table->string('reason', 255);
            // waiting (for the owner) | approved (to pay out) | refused | paid (given back)
            $table->string('status', 10);
            $table->foreignId('requested_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('method', 10)->nullable();
            $table->string('reference', 60)->nullable();
            $table->date('paid_on')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'status']);
            $table->index(['school_id', 'student_id']);
        });

        Schema::create('credit_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            // advance (+, approved extra money) | opening (+, imported) | used (−, paid a fee)
            // | refund (−, given back) | void (−, its payment was voided)
            // | returned (+, a fee it paid was cancelled or changed)
            $table->string('kind', 8);
            $table->bigInteger('amount');
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('student_charge_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('refund_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'student_id']);
            $table->index(['school_id', 'student_charge_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_entries');
        Schema::dropIfExists('refunds');
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('advance_decided_by');
            $table->dropColumn(['advance', 'advance_status', 'advance_decided_at']);
        });
    }
};
