<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Zamknięcie miesiąca (plan etapu C, sekcja 5a): poziom Partnera w każdym miesiącu, wyniki i rozliczenie miesiąca,
// zamknięcia z remisami do decyzji i historia zmian poziomu.
return new class extends Migration {
    public function up(): void
    {
        // Jeden wiersz na Partnera i miesiąc: poziom obowiązujący w tym miesiącu (z zamknięcia poprzedniego albo z decyzji
        // Biura) oraz wyniki i rozliczenie tego miesiąca, wpisane przy jego zamknięciu.
        Schema::create('partner_months', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('partner_id')->nullable()->constrained('partners')->nullOnDelete();
            $table->char('month', 7);
            $table->string('level', 32);
            $table->boolean('protected')->default(false);
            $table->string('level_source', 16);
            $table->integer('points_tenths')->nullable();
            $table->bigInteger('net_minor')->nullable();
            $table->integer('d3_packages')->nullable();
            $table->unsignedInteger('place')->nullable();
            $table->bigInteger('commission_minor')->nullable();
            $table->bigInteger('cashback_minor')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->unique(['partner_id', 'month']);
            $table->index('month');
        });

        Schema::create('month_closings', static function (Blueprint $table): void {
            $table->id();
            $table->char('month', 7)->unique();
            $table->string('status', 16);
            $table->json('result');
            $table->json('ties');
            $table->json('resolutions')->nullable();
            $table->timestamp('computed_at');
            $table->timestamp('applied_at')->nullable();
            $table->foreignId('applied_by')->nullable()->constrained('office_users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('level_history', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('partner_id')->nullable()->constrained('partners')->nullOnDelete();
            $table->char('month', 7);
            $table->string('from_level', 32);
            $table->string('to_level', 32);
            $table->boolean('protected')->default(false);
            $table->string('source', 16);
            $table->string('reason', 500);
            $table->foreignId('actor_id')->nullable()->constrained('office_users')->nullOnDelete();
            $table->timestamp('created_at');
            $table->index(['partner_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('level_history');
        Schema::dropIfExists('month_closings');
        Schema::dropIfExists('partner_months');
    }
};
