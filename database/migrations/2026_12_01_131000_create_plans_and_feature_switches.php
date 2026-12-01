<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 32)->unique();
            $table->string('name');
            $table->unsignedSmallInteger('sort')->default(0);
            // Limits: null = unlimited.
            $table->unsignedInteger('max_students')->nullable();
            $table->unsignedInteger('max_branches')->nullable();
            $table->unsignedInteger('max_staff')->nullable();
            $table->unsignedInteger('storage_mb')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Default plans (D23). Super Admin can edit them later.
        $now = now();
        DB::table('plans')->insert([
            ['key' => 'free', 'name' => 'Free', 'sort' => 1, 'max_students' => 50, 'max_branches' => 1, 'max_staff' => 10, 'storage_mb' => 1024, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'basic', 'name' => 'Basic', 'sort' => 2, 'max_students' => 300, 'max_branches' => 1, 'max_staff' => null, 'storage_mb' => 10240, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'pro', 'name' => 'Pro', 'sort' => 3, 'max_students' => 1000, 'max_branches' => 3, 'max_staff' => null, 'storage_mb' => 40960, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);

        Schema::table('schools', function (Blueprint $table): void {
            $table->foreignId('plan_id')->nullable()->after('owner_id')->constrained('plans')->nullOnDelete();
        });

        Schema::create('feature_switches', function (Blueprint $table): void {
            $table->id();
            // global | plan | school (set by platform) | school_pref (set by the school owner)
            $table->string('scope', 16);
            // 0 for global, else the plan id or school id.
            $table->unsignedBigInteger('scope_id')->default(0);
            // "module" or "module.feature"
            $table->string('key', 81);
            $table->boolean('enabled');
            $table->timestamps();

            $table->unique(['scope', 'scope_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feature_switches');

        Schema::table('schools', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('plan_id');
        });

        Schema::dropIfExists('plans');
    }
};
