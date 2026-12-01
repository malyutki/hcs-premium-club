<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Katalog programu (plan etapu C, C4): VAT, cena katalogowa brutto (podział ceny zestawu), punkty za sztukę i stawki
// prowizji na cztery poziomy. Puste do importu: wartości nie trafiają do publicznego repozytorium (hcds:katalog-import).
return new class extends Migration {
    public function up(): void
    {
        Schema::table('catalog_products', static function (Blueprint $table): void {
            // Setne części procentu: 5% = 500, 13,65% = 1365.
            $table->unsignedSmallInteger('vat_rate_bp')->nullable();
            $table->unsignedInteger('price_minor')->nullable();
            // Dziesiąte części punktu (punkty bywają ułamkowe).
            $table->unsignedInteger('points_tenths')->nullable();
            $table->unsignedSmallInteger('rate_bp_registered')->nullable();
            $table->unsignedSmallInteger('rate_bp_active')->nullable();
            $table->unsignedSmallInteger('rate_bp_clinical')->nullable();
            $table->unsignedSmallInteger('rate_bp_elite')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('catalog_products', static function (Blueprint $table): void {
            $table->dropColumn(['vat_rate_bp', 'price_minor', 'points_tenths', 'rate_bp_registered', 'rate_bp_active', 'rate_bp_clinical', 'rate_bp_elite']);
        });
    }
};
