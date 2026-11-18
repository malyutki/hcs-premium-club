<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Wiersz blokowany (lockForUpdate) przy nadawaniu identyfikatora, bez sekwencji PostgreSQL.
        Schema::create('identifier_counter', function (Blueprint $table): void {
            $table->string('prefix', 32)->primary();
            $table->unsignedInteger('last_number')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('identifier_counter');
    }
};
