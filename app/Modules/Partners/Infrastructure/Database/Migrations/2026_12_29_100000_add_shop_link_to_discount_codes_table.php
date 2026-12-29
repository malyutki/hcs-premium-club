<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('discount_codes', function (Blueprint $table): void {
            // Tajny identyfikator kodu wspólny ze sklepem PNB: tylko z nim da się kod wyłączyć przez API.
            $table->uuid('shop_reference')->nullable()->unique();
            // Od kiedy sklep prowadzi ten kod jako kod HCDS (założony automatem albo przekazany).
            $table->timestamp('shop_managed_at')->nullable();
        });
        foreach (DB::table('discount_codes')->orderBy('id')->pluck('id') as $id) {
            DB::table('discount_codes')->where('id', $id)->update(['shop_reference' => (string) Str::uuid()]);
        }
    }

    public function down(): void
    {
        Schema::table('discount_codes', function (Blueprint $table): void {
            $table->dropUnique(['shop_reference']);
            $table->dropColumn(['shop_reference', 'shop_managed_at']);
        });
    }
};
