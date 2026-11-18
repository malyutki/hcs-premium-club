<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('office_login_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_user_id')->constrained('office_users')->cascadeOnDelete();
            // HMAC-SHA256 kodu (hex), nigdy sam kod.
            $table->string('code_hmac', 64);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamps();

            $table->index(['office_user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('office_login_codes');
    }
};
