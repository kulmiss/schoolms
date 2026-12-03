<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The simple expense and other income log (Phase 5 step 6, D114–D117). Entries are never edited
 * or deleted, only voided with a reason. A bill photo or PDF is a private stored file.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->string('kind', 8); // expense | income
            $table->string('name', 60);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['school_id', 'kind']);
        });

        Schema::create('finance_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->string('kind', 8); // expense | income
            $table->foreignId('category_id')->constrained('finance_categories')->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->date('happened_on');
            $table->string('method', 10); // cash | bank | mobile
            $table->string('reference', 60)->nullable();
            // Paid to (expense) or received from (income).
            $table->string('party', 120)->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('stored_file_id')->nullable()->constrained('stored_files')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['school_id', 'happened_on']);
            $table->index(['school_id', 'kind', 'happened_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_entries');
        Schema::dropIfExists('finance_categories');
    }
};
