<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notifications (Phase 6): what each person was told (the bell), the deliveries by push, email,
 * SMS and WhatsApp (an outbox sent a little at a time), what each person chose, their browsers
 * for push, the school's SMS/WhatsApp credits (D119) and its own Twilio keys.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 60);
            $table->string('title', 120);
            $table->string('body', 1000);
            $table->string('url', 255)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'user_id', 'read_at']);
            $table->index(['school_id', 'user_id', 'id']);
        });

        Schema::create('notification_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('notification_id')->constrained('user_notifications')->cascadeOnDelete();
            $table->string('channel', 10); // push | email | sms | whatsapp
            // waiting → sent | failed | skipped (e.g. no credits, no phone)
            $table->string('status', 10)->default('waiting');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedInteger('credits')->default(0);
            $table->string('note', 255)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'channel', 'id']);
            $table->index(['school_id', 'channel', 'sent_at']);
        });

        Schema::create('notification_preferences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 60);
            $table->string('channel', 10);
            $table->boolean('enabled');
            $table->timestamps();

            $table->unique(['school_id', 'user_id', 'type', 'channel'], 'notification_preferences_unique');
        });

        // A person's browsers and phones for push; not tied to one school.
        Schema::create('push_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('endpoint_hash', 64)->unique();
            $table->text('endpoint');
            $table->string('public_key', 255);
            $table->string('auth_token', 255);
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();
        });

        // SMS/WhatsApp credits bought from the platform (D119): + added by the Super Admin, − used, + given back.
        Schema::create('message_credits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10); // added | used | returned
            $table->integer('change');
            $table->foreignId('notification_delivery_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'id']);
        });

        // A school's own Twilio account (instead of platform credits). The token is encrypted.
        Schema::create('message_providers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('provider', 20)->default('twilio');
            $table->string('account_sid', 64);
            $table->text('auth_token');
            $table->string('sms_from', 32)->nullable();
            $table->string('whatsapp_from', 32)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_providers');
        Schema::dropIfExists('message_credits');
        Schema::dropIfExists('push_subscriptions');
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('notification_deliveries');
        Schema::dropIfExists('user_notifications');
    }
};
