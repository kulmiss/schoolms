<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The school's logo and main colour, shown on report cards, ID cards, certificates and receipts. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schools', function (Blueprint $table): void {
            $table->foreignId('logo_file_id')->nullable()->constrained('stored_files')->nullOnDelete();
            $table->string('brand_color', 7)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('schools', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('logo_file_id');
            $table->dropColumn('brand_color');
        });
    }
};
