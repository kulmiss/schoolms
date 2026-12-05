<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payments and receipts (Phase 5 step 2). Every payment is a receipt with its own number per
 * branch (D95). Never edited or deleted: a mistake is voided with a reason, which gives the
 * money back to what it paid. Allocations say which charges a payment paid.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('receipt_no', 30);
            $table->unsignedBigInteger('amount');
            // What the student still owed right after this payment (printed on the receipt, also on reprints).
            $table->unsignedBigInteger('balance_after');
            // cash | bank | mobile (mobile money)
            $table->string('method', 10);
            $table->string('reference', 60)->nullable();
            $table->date('paid_on');
            $table->foreignId('received_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();

            $table->unique(['school_id', 'receipt_no']);
            $table->index(['school_id', 'paid_on']);
            $table->index(['school_id', 'student_id']);
        });

        Schema::create('payment_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_charge_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount');
            $table->timestamps();

            $table->index(['school_id', 'student_charge_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_allocations');
        Schema::dropIfExists('payments');
    }
};
