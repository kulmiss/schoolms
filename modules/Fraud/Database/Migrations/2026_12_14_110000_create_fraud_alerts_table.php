<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Something that looked wrong, for the owner (D163). Kept as written; the owner marks it seen.
        Schema::create('fraud_alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            // mark_change | deletions | void_after_closing | many_voids
            $table->string('kind', 20);
            // Who did it (a person can leave the school later: the name stays).
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name', 120);
            $table->string('label', 255)->nullable();
            // Numbers for the text: points, count, limit.
            $table->json('details');
            $table->timestamp('seen_at')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'created_at']);
            $table->index(['school_id', 'kind', 'user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fraud_alerts');
    }
};
