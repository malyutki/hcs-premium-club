<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Zestawy, zamówienia ze sklepu PNB i księga faktów (plan etapu C, sekcje 3-5).
return new class extends Migration {
    public function up(): void
    {
        // Wariant zestawu tak, jak sklep zapisuje go w pozycji zamówienia: "slug-zestawu:start|recommended|full".
        Schema::create('catalog_bundles', static function (Blueprint $table): void {
            $table->id();
            $table->string('shop_reference', 160)->unique();
            $table->timestamps();
        });

        Schema::create('catalog_bundle_items', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bundle_id')->constrained('catalog_bundles')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('catalog_products')->restrictOnDelete();
            $table->unsignedSmallInteger('quantity');
            // Gratis nie daje punktów ani prowizji i nie dostaje części ceny zestawu.
            $table->boolean('is_gift')->default(false);
            $table->unsignedSmallInteger('position')->default(0);
        });

        // Zamówienie z kodem Partnera, bez danych klienta (tylko to, co podaje endpoint sklepu).
        Schema::create('shop_orders', static function (Blueprint $table): void {
            $table->id();
            $table->uuid('shop_order_id')->unique();
            $table->string('code', 64)->index();
            $table->foreignId('discount_code_id')->nullable()->constrained('discount_codes')->nullOnDelete();
            $table->timestamp('placed_at');
            $table->timestamp('paid_at');
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamp('synced_at');
            $table->timestamps();
        });

        Schema::create('shop_order_lines', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shop_order_id')->constrained('shop_orders')->cascadeOnDelete();
            $table->unsignedBigInteger('shop_line_id')->unique();
            $table->string('kind', 16);
            $table->string('reference', 160);
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('gross_minor');
            $table->unsignedInteger('discount_minor')->nullable();
        });

        // Księga: same fakty, każde zdarzenie osobnym wpisem, nic się nie nadpisuje. Prowizję liczy zamknięcie miesiąca.
        Schema::create('partner_ledger', static function (Blueprint $table): void {
            $table->id();
            // Bez kaskady: usunięcie konta zostawia wpisy rozliczeniowe bez powiązania z osobą.
            $table->foreignId('partner_id')->nullable()->constrained('partners')->nullOnDelete();
            $table->foreignId('discount_code_id')->nullable()->constrained('discount_codes')->nullOnDelete();
            $table->foreignId('shop_order_line_id')->nullable()->constrained('shop_order_lines')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('catalog_products')->restrictOnDelete();
            $table->char('month', 7)->index();
            $table->integer('points_tenths');
            $table->integer('net_minor');
            $table->integer('cashback_eligible_net_minor');
            $table->integer('d3_packages')->default(0);
            $table->string('reason', 16);
            $table->foreignId('created_by')->nullable()->constrained('office_users')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at');
            $table->unique(['shop_order_line_id', 'product_id', 'reason']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_ledger');
        Schema::dropIfExists('shop_order_lines');
        Schema::dropIfExists('shop_orders');
        Schema::dropIfExists('catalog_bundle_items');
        Schema::dropIfExists('catalog_bundles');
    }
};
