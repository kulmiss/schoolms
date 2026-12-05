<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Which modules have given their default rights to this school's prebuilt roles (once per module).
        Schema::create('module_installs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('module_key', 40);
            $table->string('version', 20);
            $table->timestamps();

            $table->unique(['school_id', 'module_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('module_installs');
    }
};
