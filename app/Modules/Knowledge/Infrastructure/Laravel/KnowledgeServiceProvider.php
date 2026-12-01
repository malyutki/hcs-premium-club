<?php

declare(strict_types=1);

namespace App\Modules\Knowledge\Infrastructure\Laravel;

use App\Modules\Knowledge\Domain\CatalogProduct;
use App\Modules\Knowledge\Domain\ClinicEpisode;
use App\Modules\Knowledge\Domain\LibraryFile;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

// Treści Panelu Partnera (plik 02, rozdziały 9-10): Piątkowa Klinika PNB i Biblioteka. Widoki są w modułach
// Partners (Panel) i Office (Biuro); tu dane i zasady zapisu.
final class KnowledgeServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        Relation::morphMap([
            'clinic_episode' => ClinicEpisode::class,
            'catalog_product' => CatalogProduct::class,
            'library_file' => LibraryFile::class,
        ]);
    }
}
