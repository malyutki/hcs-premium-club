<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('office_tasks', function (Blueprint $table): void {
            // Kto załatwia zadanie w sklepie PNB: "auto", "stop" (sklep odmówił, decyduje Biuro), "reczne"; puste: zadanie
            // bez automatu albo sprzed jego włączenia. Osobne kolumny, bo payload nadpisuje zamknięcie konta.
            $table->string('shop_mode', 8)->nullable()->index();
            // Prośba mogła dotrzeć do sklepu: kod jest albo może w nim być, dopóki sklep jednoznacznie nie zaprzeczy.
            $table->timestamp('shop_started_at')->nullable();
            $table->string('shop_error', 32)->nullable();
            $table->timestamp('shop_next_attempt_at')->nullable();
            $table->boolean('done_by_system')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('office_tasks', function (Blueprint $table): void {
            $table->dropIndex(['shop_mode']);
            $table->dropColumn(['shop_mode', 'shop_started_at', 'shop_error', 'shop_next_attempt_at', 'done_by_system']);
        });
    }
};
