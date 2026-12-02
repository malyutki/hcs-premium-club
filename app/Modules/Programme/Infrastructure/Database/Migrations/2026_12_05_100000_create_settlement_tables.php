<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Rozliczenia (plik 02, rozdziały 7 i 15; plan etapu C, sekcja 3): korekty Biura przy zamówieniu, faktury prowizyjne
// Partnerów i paczki cashback.
return new class extends Migration {
    public function up(): void
    {
        // Korekta Biura nie ma pozycji zamówienia, ale może dotyczyć zamówienia (widać ją przy nim w Biurze i w Panelu).
        Schema::table('partner_ledger', static function (Blueprint $table): void {
            $table->foreignId('shop_order_id')->nullable()->constrained('shop_orders')->restrictOnDelete();
            // Stawki prowizji produktu w chwili zapisu (zmiana katalogu działa od następnego zamówienia): zamknięty
            // miesiąc i zwrot liczą się po stawce naliczenia, nie po bieżącym katalogu.
            foreach (['rate_bp_registered', 'rate_bp_active', 'rate_bp_clinical', 'rate_bp_elite'] as $column) {
                $table->unsignedSmallInteger($column)->nullable();
            }
            // Jednorazowy token formularza korekty Biura: ponowne wysłanie tego samego formularza nie dubluje wpisu.
            $table->string('operation_token', 64)->nullable()->unique();
        });
        foreach (DB::table('catalog_products')->get(['id', 'rate_bp_registered', 'rate_bp_active', 'rate_bp_clinical', 'rate_bp_elite']) as $product) {
            DB::table('partner_ledger')->where('product_id', $product->id)->whereNull('rate_bp_registered')->update([
                'rate_bp_registered' => $product->rate_bp_registered,
                'rate_bp_active' => $product->rate_bp_active,
                'rate_bp_clinical' => $product->rate_bp_clinical,
                'rate_bp_elite' => $product->rate_bp_elite,
            ]);
        }

        // Jedna faktura na Partnera i miesiąc; kwota z rozliczenia zamkniętego miesiąca w chwili wgrania.
        Schema::create('commission_invoices', static function (Blueprint $table): void {
            $table->id();
            // Bez kaskady: usunięcie konta zostawia rozliczenie bez powiązania z osobą.
            $table->foreignId('partner_id')->nullable()->constrained('partners')->nullOnDelete();
            // Rozliczenie miesiąca, którego dotyczy faktura (zostaje także po usunięciu konta).
            $table->foreignId('partner_month_id')->unique()->constrained('partner_months')->restrictOnDelete();
            $table->char('month', 7);
            $table->bigInteger('amount_minor');
            $table->string('path', 255);
            $table->string('original_name', 255);
            // wgrana, do_poprawy, przyjeta, oplacona
            $table->string('status', 16);
            $table->string('office_note', 500)->nullable();
            $table->timestamp('uploaded_at');
            $table->timestamp('accepted_at')->nullable();
            $table->foreignId('accepted_by')->nullable()->constrained('office_users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('office_users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['partner_id', 'month']);
            $table->index('month');
        });

        Schema::create('cashback_requests', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('partner_id')->nullable()->constrained('partners')->nullOnDelete();
            $table->bigInteger('value_minor');
            // Lista produktów: id, nazwa, ilość, cena katalogowa brutto w chwili wyboru.
            $table->json('items');
            // zlozona, wyslana, odrzucona
            $table->string('status', 16);
            $table->string('office_note', 500)->nullable();
            // Jednorazowy token formularza: ponowne wysłanie nie tworzy drugiej paczki.
            $table->string('operation_token', 64)->nullable()->unique();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('office_users')->nullOnDelete();
            $table->timestamps();
            $table->index(['partner_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cashback_requests');
        Schema::dropIfExists('commission_invoices');
        Schema::table('partner_ledger', static function (Blueprint $table): void {
            $table->dropUnique(['operation_token']);
            $table->dropColumn(['rate_bp_registered', 'rate_bp_active', 'rate_bp_clinical', 'rate_bp_elite', 'operation_token']);
            $table->dropConstrainedForeignId('shop_order_id');
        });
    }
};
