<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Private, append-only log of what platform staff (Super Admin, helpers) do.
        // Only the platform owner can read it. One hash chain for the whole platform.
        Schema::create('platform_audit_log', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seq')->unique();
            // Plain ids, no foreign keys: deleting a person or school must never change a log row.
            $table->unsignedBigInteger('actor_user_id')->nullable()->index();
            $table->unsignedBigInteger('target_school_id')->nullable()->index();
            $table->string('action', 64);
            $table->string('subject_type', 40)->nullable();
            $table->string('subject_id', 40)->nullable();
            $table->string('subject_label')->nullable();
            $table->longText('changes');
            $table->string('ip', 45)->nullable();
            $table->dateTime('created_at');
            $table->char('prev_hash', 64);
            $table->char('hash', 64);
        });

        // The newest row of each platform-wide chain (removing the newest rows is then detected).
        Schema::create('chain_heads', function (Blueprint $table): void {
            $table->string('name', 40)->primary();
            $table->unsignedBigInteger('seq')->default(0);
            $table->char('hash', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chain_heads');
        Schema::dropIfExists('platform_audit_log');
    }
};
