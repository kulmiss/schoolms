<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Parent ↔ school messages (Phase 6 step 4, D120, D130–D133). A conversation is between one parent
 * and either the office (a shared inbox) or one teacher. School leadership can read them all.
 * Text only. Staff alerts wait for office hours (alert_due_at).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->string('subject', 120);
            // The parent side (a person with an account).
            $table->foreignId('parent_user_id')->constrained('users')->cascadeOnDelete();
            // The school side: one teacher, or none = the office.
            $table->foreignId('staff_membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->boolean('to_office');
            // The child it is about (optional).
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->foreignId('started_by')->constrained('users')->cascadeOnDelete();
            $table->timestamp('last_message_at');
            $table->timestamps();

            $table->index(['school_id', 'parent_user_id', 'last_message_at'], 'conversations_parent_idx');
            $table->index(['school_id', 'to_office', 'last_message_at'], 'conversations_office_idx');
            $table->index(['school_id', 'staff_membership_id', 'last_message_at'], 'conversations_staff_idx');
        });

        Schema::create('conversation_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conversation_id')->constrained('conversations')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            // From a parent: the staff alert waits until office hours (D131).
            $table->timestamp('alert_due_at')->nullable();
            $table->timestamp('alerted_at')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'id']);
            $table->index(['school_id', 'alerted_at', 'alert_due_at'], 'conversation_messages_alert_idx');
        });

        Schema::create('conversation_reads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conversation_id')->constrained('conversations')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // The last message this person has seen.
            $table->unsignedBigInteger('last_read_message_id');
            $table->timestamps();

            $table->unique(['conversation_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversation_reads');
        Schema::dropIfExists('conversation_messages');
        Schema::dropIfExists('conversations');
    }
};
