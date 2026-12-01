<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schools', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('name');
            $table->string('code', 32)->unique();
            // One owner can own only ONE school: the unique index enforces it.
            $table->foreignId('owner_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->char('country', 2)->nullable();
            $table->char('currency', 3)->default('USD');
            $table->string('timezone', 64)->default('UTC');
            $table->string('locale', 16)->default('en');
            $table->string('calendar', 16)->default('gregorian');
            $table->string('date_format', 16)->default('DD/MM/YYYY');
            $table->unsignedTinyInteger('week_start')->default(1);
            $table->json('weekend_days')->nullable();
            $table->string('status', 16)->default('active')->index();
            $table->boolean('is_demo')->default(false)->index();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schools');
    }
};
