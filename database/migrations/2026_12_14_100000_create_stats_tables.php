<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Day totals that dashboards read (attendance per class, money collected, ...), made by the modules.
        Schema::create('stat_days', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            // Which module made it, e.g. "attendance".
            $table->string('source', 30);
            $table->date('on_date');
            // What it is split by, e.g. "section:12"; empty for the whole school.
            $table->string('dim', 40)->default('');
            $table->string('metric', 30);
            $table->bigInteger('value');
            $table->timestamps();

            $table->unique(['school_id', 'source', 'on_date', 'dim', 'metric'], 'stat_days_unique');
        });

        // A past day whose totals are up to date. A change to that day removes its row; the next read counts it again.
        Schema::create('stat_fresh_days', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('source', 30);
            $table->date('on_date');
            $table->timestamps();

            $table->unique(['school_id', 'source', 'on_date'], 'stat_fresh_days_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stat_fresh_days');
        Schema::dropIfExists('stat_days');
    }
};
