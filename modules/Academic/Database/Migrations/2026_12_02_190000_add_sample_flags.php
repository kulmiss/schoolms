<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Classes and subjects added by "Add sample classes" in the setup wizard: one click removes them again.
        Schema::table('classes', function (Blueprint $table): void {
            $table->boolean('is_sample')->default(false)->after('sort');
        });
        Schema::table('subjects', function (Blueprint $table): void {
            $table->boolean('is_sample')->default(false)->after('code');
        });
    }

    public function down(): void
    {
        Schema::table('classes', fn (Blueprint $table) => $table->dropColumn('is_sample'));
        Schema::table('subjects', fn (Blueprint $table) => $table->dropColumn('is_sample'));
    }
};
