<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Miesiąc, którego poziom wyznacza stawkę prowizji wpisu (przegląd iteracji 3): miesiąc opłacenia zamówienia, także gdy
// wpis trafił do późniejszego miesiąca (zwrot, zamówienie po zamknięciu). Wcześniejsze wpisy: miesiąc wpisu.
return new class extends Migration {
    public function up(): void
    {
        Schema::table('partner_ledger', static function (Blueprint $table): void {
            $table->char('rate_month', 7)->nullable();
        });
        DB::table('partner_ledger')->whereNull('rate_month')->update(['rate_month' => DB::raw('month')]);
    }

    public function down(): void
    {
        Schema::table('partner_ledger', static function (Blueprint $table): void {
            $table->dropColumn('rate_month');
        });
    }
};
