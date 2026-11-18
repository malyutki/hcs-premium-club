<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners', function (Blueprint $table): void {
            $table->id();
            $table->string('imie_nazwisko');
            // Przycięty i małymi literami (model Partner), więc indeks pilnuje jednego konta na adres.
            $table->string('email')->unique();
            $table->string('password');
            $table->string('zawod');
            $table->string('profil_url', 2048);
            $table->string('telefon', 32)->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('profile_status', 16)->default('nowy')->index();
            $table->boolean('excluded')->default(false);
            $table->text('office_note')->nullable();
            $table->string('identifier', 32)->nullable()->unique();
            $table->unsignedInteger('identifier_number')->nullable()->unique();
            $table->string('level', 32)->default('registered_partner');
            $table->string('utm_source')->nullable();
            $table->string('utm_medium')->nullable();
            $table->string('utm_campaign')->nullable();
            $table->string('utm_content')->nullable();
            $table->string('regulamin_version', 64)->nullable();
            $table->timestamp('regulamin_accepted_at')->nullable();
            $table->unsignedInteger('consents_version')->nullable();
            $table->timestamp('apz_declared_at')->nullable();
            $table->timestamp('data_consent_at')->nullable();
            $table->timestamp('newsletter_consent_at')->nullable();
            $table->timestamp('deletion_requested_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partners');
    }
};
