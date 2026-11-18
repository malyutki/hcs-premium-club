<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_billing', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('partner_id')->unique()->constrained('partners')->cascadeOnDelete();
            $table->string('nip', 16)->nullable();
            $table->string('nazwa_firmy')->nullable();
            $table->text('adres_faktury')->nullable();
            $table->text('adres_wysylki')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_billing');
    }
};
