<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The code in a student's or staff member's QR card: random, no personal data (D75).
        Schema::create('attendance_cards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('holder_type', 10); // student | staff
            $table->unsignedBigInteger('holder_id');
            $table->string('code', 40)->unique();
            $table->timestamps();

            $table->unique(['school_id', 'holder_type', 'holder_id'], 'att_cards_holder_unique');
        });

        Schema::create('staff_attendance', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_id')->constrained('memberships')->cascadeOnDelete();
            $table->date('on_date');
            $table->timestamp('checked_in_at');
            $table->timestamp('checked_out_at')->nullable();
            // How: self (own phone), gate (kiosk scan) or office.
            $table->string('method', 10);
            $table->timestamps();

            $table->unique(['school_id', 'membership_id', 'on_date'], 'staff_att_day_unique');
            $table->index(['school_id', 'on_date'], 'staff_att_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_attendance');
        Schema::dropIfExists('attendance_cards');
    }
};
