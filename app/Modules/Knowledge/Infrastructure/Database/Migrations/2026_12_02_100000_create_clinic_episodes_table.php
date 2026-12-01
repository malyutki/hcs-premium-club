<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Archiwum Piątkowej Kliniki PNB (plik 02, rozdział 10). Odcinki 00-08 z pliku 05; adresy nagrań dopisze Biuro.
return new class extends Migration {
    public function up(): void
    {
        Schema::create('clinic_episodes', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('number')->unique();
            $table->string('title', 160);
            $table->date('held_on');
            // Identyfikator nagrania YouTube (11 znaków); bez niego odcinek jest na liście bez odtwarzacza.
            $table->string('video_id', 11)->nullable();
            $table->boolean('published')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('office_users')->nullOnDelete();
            $table->timestamps();
        });

        $now = now();
        DB::table('clinic_episodes')->insert(array_map(static fn (array $row): array => [
            'number' => $row[0],
            'title' => $row[1],
            'held_on' => $row[2],
            'published' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ], [
            [0, 'Otwarcie', '2026-09-18'],
            [1, 'Forma płynna', '2026-09-25'],
            [2, 'Hashimoto', '2026-10-02'],
            [3, 'Odporność', '2026-10-09'],
            [4, 'Cena', '2026-10-16'],
            [5, 'Leki', '2026-10-23'],
            [6, 'Insulinooporność', '2026-10-30'],
            [7, 'Lipidy', '2026-11-06'],
            [8, 'Wątroba', '2026-11-13'],
        ]));
    }

    public function down(): void
    {
        Schema::dropIfExists('clinic_episodes');
    }
};
