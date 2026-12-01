<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Od kiedy zamówienia kodu są pobierane ze sklepu. Kod bez tej daty (nowy w synchronizacji) pobiera się od początku
// programu, żeby nie zgubić zamówień sprzed włączenia kodu w HCDS (przegląd iteracji 2).
return new class extends Migration {
    public function up(): void
    {
        Schema::table('discount_codes', static function (Blueprint $table): void {
            $table->timestamp('orders_synced_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('discount_codes', static function (Blueprint $table): void {
            $table->dropColumn('orders_synced_at');
        });
    }
};
