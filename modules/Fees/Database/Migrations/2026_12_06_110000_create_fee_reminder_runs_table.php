<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fee reminders sent to parents (Phase 6, D96, D113): one row per school and day, so a day's
 * reminders go out once only, even when the sending runs again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_reminder_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            // Students reminded and parents told that day.
            $table->unsignedInteger('students');
            $table->unsignedInteger('parents');
            $table->timestamps();

            $table->unique(['school_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_reminder_runs');
    }
};
