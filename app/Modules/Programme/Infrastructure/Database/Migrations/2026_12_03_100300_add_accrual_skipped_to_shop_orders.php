<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Zamówienie zapisane bez naliczeń (plan etapu C, sekcja 4): złożone na kod wyłączony przy zamknięciu albo
// wykluczeniu konta, zanim Biuro wyłączyło go w sklepie. Powód zostaje przy zamówieniu.
return new class extends Migration {
    public function up(): void
    {
        Schema::table('shop_orders', static function (Blueprint $table): void {
            $table->string('accrual_skipped', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('shop_orders', static function (Blueprint $table): void {
            $table->dropColumn('accrual_skipped');
        });
    }
};
