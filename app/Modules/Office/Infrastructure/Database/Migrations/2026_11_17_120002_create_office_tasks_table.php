<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('office_tasks', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 32)->index();
            // Czego dotyczy zadanie (np. kod albo Partner); po usunięciu osoby zadanie zostaje.
            $table->nullableMorphs('subject');
            $table->json('payload')->nullable();
            $table->timestamp('done_at')->nullable()->index();
            $table->foreignId('done_by')->nullable()->constrained('office_users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('office_tasks');
    }
};
