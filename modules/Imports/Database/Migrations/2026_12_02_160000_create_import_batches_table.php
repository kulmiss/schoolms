<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An uploaded file waiting to be imported. The rows hold personal data: they are
        // encrypted, and the batch is deleted after the import or after one day (D66).
        Schema::create('import_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid('ulid')->unique();
            $table->string('type', 40);
            $table->string('file_name', 200);
            $table->longText('rows');
            // Plain id: only this person may run or see the batch.
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->index(['school_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_batches');
    }
};
