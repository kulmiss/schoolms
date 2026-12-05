<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every default right already given ("role|permission" or "role|field:key=level").
        // A newer module version gives only the ones missing here, so a school's own changes stay.
        Schema::table('module_installs', function (Blueprint $table): void {
            $table->json('granted')->nullable()->after('version');
        });
    }

    public function down(): void
    {
        Schema::table('module_installs', function (Blueprint $table): void {
            $table->dropColumn('granted');
        });
    }
};
