<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Days the school is closed (attendance is not taken; due dates move).
        Schema::create('holidays', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->string('name', 80);
            $table->date('starts_on');
            $table->date('ends_on');
            // null = every branch.
            $table->foreignId('branch_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['school_id', 'starts_on', 'ends_on']);
            $table->index(['school_id', 'deleted_at']);
        });

        Schema::create('events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->string('title', 120);
            $table->text('description')->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            // Local school time, HH:MM. Both null = all day.
            $table->string('starts_at', 5)->nullable();
            $table->string('ends_at', 5)->nullable();
            // everyone | staff | parents | students
            $table->string('audience', 16)->default('everyone');
            $table->foreignId('branch_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['school_id', 'starts_on', 'ends_on']);
            $table->index(['school_id', 'deleted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
        Schema::dropIfExists('holidays');
    }
};
