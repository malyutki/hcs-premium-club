<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Blokada konta Biura (plan etapu B, 5.6): 10 błędów hasła albo kodu łącznie, potem 15 minut przerwy.
        Schema::table('office_users', function (Blueprint $table): void {
            $table->unsignedSmallInteger('failed_attempts')->default(0);
            $table->timestamp('locked_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('office_users', function (Blueprint $table): void {
            $table->dropColumn(['failed_attempts', 'locked_until']);
        });
    }
};
