<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $table): void {
            // Biuro dodaje Partnera także bez linku; rejestracja na stronie nadal go wymaga.
            $table->string('profil_url', 2048)->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('partners')->whereNull('profil_url')->update(['profil_url' => '']);
        Schema::table('partners', function (Blueprint $table): void {
            $table->string('profil_url', 2048)->nullable(false)->change();
        });
    }
};
