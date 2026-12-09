<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every private file of a school (photos, documents). The size counts toward the plan's storage.
        Schema::create('stored_files', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('disk', 20);
            $table->string('path', 255);
            $table->string('purpose', 40);
            $table->string('original_name', 200);
            $table->string('mime', 100);
            $table->unsignedBigInteger('size');
            // Plain id, no foreign key: removing a user never changes file records.
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'purpose']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stored_files');
    }
};
