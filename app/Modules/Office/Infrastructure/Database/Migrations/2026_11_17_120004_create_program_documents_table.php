<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Dokumenty programu (PDF): jeden aktualny plik na miejsce, na prywatnym dysku "dokumenty" (nigdy w public/).
        Schema::create('program_documents', function (Blueprint $table): void {
            $table->id();
            $table->string('slot', 32)->unique();
            $table->string('original_name');
            // Ścieżka względem dysku "dokumenty" (storage/app/private/dokumenty).
            $table->string('path');
            $table->string('version_label', 64);
            $table->foreignId('uploaded_by')->nullable()->constrained('office_users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('program_documents');
    }
};
