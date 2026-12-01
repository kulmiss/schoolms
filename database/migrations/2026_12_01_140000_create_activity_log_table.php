<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Append-only, hash-chained log of changes, one chain per school.
        Schema::create('activity_log', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            // 1, 2, 3 ... per school. A gap means a row was removed.
            $table->unsignedBigInteger('seq');
            // No foreign key on purpose: deleting a person must never change a log row (that would break the chain).
            $table->unsignedBigInteger('actor_user_id')->nullable()->index();
            $table->string('action', 64);
            $table->string('subject_type', 40)->nullable();
            $table->string('subject_id', 40)->nullable();
            $table->string('subject_label')->nullable();
            // Canonical JSON text. Stored as text (not JSON) so the exact bytes that were hashed are kept.
            $table->longText('changes');
            $table->string('ip', 45)->nullable();
            // dateTime, not timestamp: no time-zone conversion, so the hashed text reads back the same.
            $table->dateTime('created_at');
            $table->char('prev_hash', 64);
            $table->char('hash', 64);

            $table->unique(['school_id', 'seq']);
            $table->index(['school_id', 'created_at']);
            $table->index(['school_id', 'action']);
        });

        // The head of each school's chain. Removing the newest rows is detected by comparing with this.
        Schema::table('schools', function (Blueprint $table): void {
            $table->unsignedBigInteger('activity_seq')->default(0);
            $table->char('activity_head', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('schools', function (Blueprint $table): void {
            $table->dropColumn(['activity_seq', 'activity_head']);
        });
        Schema::dropIfExists('activity_log');
    }
};
