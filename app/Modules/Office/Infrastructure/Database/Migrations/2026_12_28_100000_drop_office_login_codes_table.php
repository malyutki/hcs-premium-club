<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Biuro loguje się e-mailem i hasłem, bez kodu z e-maila (decyzja z 28.12.2026). Kody były ważne 10 minut.
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('office_login_codes');
    }

    public function down(): void
    {
        Schema::create('office_login_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_user_id')->constrained('office_users')->cascadeOnDelete();
            $table->string('code_hmac', 64);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamps();

            $table->index(['office_user_id', 'created_at']);
        });
    }
};
