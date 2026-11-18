<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Console;

use App\Modules\Office\Application\ProgramDocuments;
use App\Modules\Office\Domain\ProgramDocumentSlot;
use Illuminate\Console\Command;

// Wgranie dokumentu programu z pliku na serwerze (np. Regulamin PDF przy pierwszym wdrożeniu).
final class ImportDocumentCommand extends Command
{
    protected $signature = 'hcds:dokumenty-import
        {slot : regulamin, tabela_punktow, zasady_wspolpracy, zasady_finansowe albo symulacja_zysku}
        {path : Ścieżka do pliku PDF}
        {version_label : Wersja widoczna przy dokumencie, np. "3 z 07.10.2026"}';

    protected $description = 'Wgrywa albo podmienia PDF w Dokumentach programu.';

    public function handle(ProgramDocuments $documents): int
    {
        $slot = ProgramDocumentSlot::tryFrom((string) $this->argument('slot'));
        if ($slot === null) {
            $this->error('Nieznane miejsce. Dostępne: ' . implode(', ', array_map(static fn (ProgramDocumentSlot $s): string => $s->value, ProgramDocumentSlot::cases())) . '.');

            return self::FAILURE;
        }

        $path = (string) $this->argument('path');
        if (! is_file($path) || ! is_readable($path)) {
            $this->error('Nie ma takiego pliku albo nie da się go odczytać.');

            return self::FAILURE;
        }
        if (filesize($path) > ProgramDocuments::MAX_KILOBYTES * 1024) {
            $this->error('Plik jest większy niż ' . (ProgramDocuments::MAX_KILOBYTES / 1024) . ' MB.');

            return self::FAILURE;
        }
        if (! ProgramDocuments::isPdf($path)) {
            $this->error('To nie jest plik PDF.');

            return self::FAILURE;
        }

        $label = trim((string) $this->argument('version_label'));
        if ($label === '' || mb_strlen($label) > 64) {
            $this->error('Podaj wersję dokumentu (najwyżej 64 znaki).');

            return self::FAILURE;
        }

        $document = $documents->store($slot, $path, basename($path), $label, null, null);
        $this->info("Zapisano {$slot->value}: {$document->original_name}, wersja {$document->version_label}.");

        return self::SUCCESS;
    }
}
