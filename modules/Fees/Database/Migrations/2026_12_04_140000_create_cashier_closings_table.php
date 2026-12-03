<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cashier daily closing (Phase 5 step 5, D110–D112). One closing per cashier and school day; a
 * reopened closing stays (marked reopened) and a new one is made when the day is closed again.
 * The totals are a snapshot of the moment of closing. Never edited (except the reopen fields)
 * or deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cashier_closings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            // The cashier (who received the money) and the school day closed.
            $table->foreignId('membership_id')->constrained('memberships')->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('receipts');
            // Cash in minus cash given back; can be below 0 when more was given back than taken.
            $table->bigInteger('expected_cash');
            $table->unsignedBigInteger('counted_cash');
            $table->bigInteger('difference');
            $table->unsignedBigInteger('bank');
            $table->unsignedBigInteger('mobile');
            $table->unsignedBigInteger('cash_out');
            $table->string('reason', 255)->nullable();
            $table->timestamp('closed_at');
            $table->foreignId('reopened_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamp('reopened_at')->nullable();
            $table->string('reopen_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['school_id', 'day']);
            $table->index(['school_id', 'membership_id', 'day']);
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->index(['school_id', 'received_by', 'paid_on']);
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropIndex(['school_id', 'received_by', 'paid_on']);
        });
        Schema::dropIfExists('cashier_closings');
    }
};
