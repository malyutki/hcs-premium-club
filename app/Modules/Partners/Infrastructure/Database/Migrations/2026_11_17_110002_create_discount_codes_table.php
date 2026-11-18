<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discount_codes', function (Blueprint $table): void {
            $table->id();
            // Po usunięciu konta kod zostaje zajęty na zawsze, bez powiązania z osobą.
            $table->foreignId('partner_id')->nullable()->constrained('partners')->nullOnDelete();
            // Jeden indeks dla wszystkich rodzajów i stanów: raz użyty kod nie wraca.
            $table->string('code', 32)->unique();
            $table->string('kind', 16);
            $table->string('status', 16)->index();
            $table->text('office_reason')->nullable();
            $table->timestamp('shop_confirmed_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discount_codes');
    }
};
