<?php

declare(strict_types=1);

namespace App\Modules\Programme\Presentation\Console;

use App\Modules\Programme\Application\CatalogImport;
use Illuminate\Console\Command;
use InvalidArgumentException;

final class ImportCatalogCommand extends Command
{
    protected $signature = 'hcds:katalog-import {plik : Ścieżka do pliku CSV spoza repozytorium}';

    protected $description = 'Wczytuje punkty, VAT, ceny i stawki produktów oraz składy zestawów (plan etapu C, C4).';

    public function handle(CatalogImport $import): int
    {
        try {
            $result = $import->import((string) $this->argument('plik'));
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->info("Zaktualizowano produkty: {$result['products']}, zestawy: {$result['bundles']}.");

        return self::SUCCESS;
    }
}
