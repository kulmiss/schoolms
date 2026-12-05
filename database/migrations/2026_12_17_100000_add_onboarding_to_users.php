<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** "Getting started" (Phase 9): the parts of the checklist only the person's own device can tell. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('tour_seen_at')->nullable();
            $table->timestamp('app_installed_at')->nullable();
            $table->timestamp('checklist_hidden_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['tour_seen_at', 'app_installed_at', 'checklist_hidden_at']);
        });
    }
};
