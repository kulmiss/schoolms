<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Super Admin tools (brief): maintenance mode (D171), "What's new" posts, feedback and bug
 * reports, closure requests and data retention (D170).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schools', function (Blueprint $table): void {
            // Maintenance for this school only (all schools: platform_settings "maintenance").
            $table->timestamp('maintenance_at')->nullable();
            $table->string('maintenance_message', 300)->nullable();
            $table->timestamp('maintenance_until')->nullable();
            // D170: when a closed school's data is deleted for good (null = keep).
            $table->date('delete_data_on')->nullable();
            $table->boolean('delete_warning_sent')->default(false);
            $table->timestamp('data_deleted_at')->nullable();
            $table->index('delete_data_on');
        });

        Schema::create('whats_new_posts', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('title', 150);
            $table->text('body');
            // everyone | staff | owners
            $table->string('audience', 10)->default('everyone');
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('published_at');
        });

        Schema::table('users', function (Blueprint $table): void {
            // The newest "What's new" post this person has seen.
            $table->timestamp('whats_new_seen_at')->nullable();
        });

        Schema::create('feedback_reports', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // bug | idea | other
            $table->string('kind', 8);
            $table->text('message');
            $table->string('page', 300)->nullable();
            $table->string('user_agent', 300)->nullable();
            // A private school file (never a public URL).
            $table->foreignId('screenshot_file_id')->nullable()->constrained('stored_files')->nullOnDelete();
            // new | seen | done
            $table->string('status', 8)->default('new');
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        Schema::create('closure_requests', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('reason');
            // open | approved | declined | withdrawn
            $table->string('status', 10)->default('open');
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('closure_requests');
        Schema::dropIfExists('feedback_reports');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('whats_new_seen_at');
        });

        Schema::dropIfExists('whats_new_posts');

        Schema::table('schools', function (Blueprint $table): void {
            $table->dropIndex(['delete_data_on']);
            $table->dropColumn(['maintenance_at', 'maintenance_message', 'maintenance_until', 'delete_data_on', 'delete_warning_sent', 'data_deleted_at']);
        });
    }
};
