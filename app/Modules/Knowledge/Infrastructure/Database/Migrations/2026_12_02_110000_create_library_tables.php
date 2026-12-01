<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Biblioteka Wiedzy i Przypadków (plik 02, rozdział 9; plik 05): 22 produkty PNB i do czterech plików na produkt.
// Produkty mają slug ze sklepu PNB, żeby katalog etapu C (punkty, stawki) mógł z nich korzystać.
// Bez punktów i stawek: tabela punktów nie trafia do publicznego repozytorium (plan etapu C, sekcja 3).
return new class extends Migration {
    public function up(): void
    {
        Schema::create('catalog_products', static function (Blueprint $table): void {
            $table->id();
            $table->string('shop_slug', 120)->unique();
            $table->string('name', 120);
            $table->boolean('is_shot')->default(false);
            $table->unsignedSmallInteger('position')->default(0);
            // Tagi problemów do wyszukiwarki Biblioteki (np. "tarczyca"); wpisuje Biuro.
            $table->json('problem_tags')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('library_files', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained('catalog_products')->restrictOnDelete();
            $table->string('kind', 32);
            $table->string('path');
            $table->string('original_name');
            $table->string('version_label', 64);
            $table->foreignId('uploaded_by')->nullable()->constrained('office_users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['product_id', 'kind']);
        });

        // Kolejność i nazwy z pliku 05 (Biblioteka).
        $products = [
            ['apetite-block-biotic', 'APETITE BLOCK BIOTIC', false],
            ['hash-stop-biotic', 'HASH STOP BIOTIC', false],
            ['probio-care-biotic', 'PROBIO CARE BIOTIC', false],
            ['d3-k2-chaga-biotic-forte', 'D3+K2 CHAGA BIOTIC FORTE', false],
            ['diabetic-care-daily-biotic', 'DIABETIC CARE DAILY BIOTIC', false],
            ['diabetic-care-biotic', 'DIABETIC CARE BIOTIC', true],
            ['flexi-care-biotic', 'FLEXI CARE BIOTIC', true],
            ['nephro-care-biotic', 'NEPHRO CARE BIOTIC', true],
            ['lipid-care-biotic', 'LIPID CARE BIOTIC', false],
            ['liver-care-biotic', 'LIVER CARE BIOTIC', false],
            ['magnesium-care-biotic', 'MAGNESIUM CARE BIOTIC', false],
            ['pure-omega-3-care', 'PURE OMEGA-3 CARE', false],
            ['mykefir-starter', 'MyKEFIR STARTER', false],
            ['d3-k2-chaga-biotic', 'D3+K2 CHAGA BIOTIC', false],
            ['immuno-care-biotic', 'IMMUNO CARE BIOTIC', true],
            ['sleep-care-biotic', 'SLEEP CARE BIOTIC', true],
            ['alkaline-biotic', 'ALKALINE BIOTIC', true],
            ['focu-cha-biotic', 'FOCU CHA BIOTIC', true],
            ['metal-detox-biotic', 'METAL DETOX BIOTIC', true],
            ['plastic-detox-biotic', 'PLASTIC DETOX BIOTIC', true],
            ['steel-durance', 'STEEL DURANCE', true],
            ['post-dial-biotic', 'POST-DIAL BIOTIC', true],
        ];
        $now = now();
        DB::table('catalog_products')->insert(array_map(static fn (array $row, int $index): array => [
            'shop_slug' => $row[0],
            'name' => $row[1],
            'is_shot' => $row[2],
            'position' => $index + 1,
            'active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ], $products, array_keys($products)));
    }

    public function down(): void
    {
        Schema::dropIfExists('library_files');
        Schema::dropIfExists('catalog_products');
    }
};
