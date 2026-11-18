<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Support;

use App\Modules\SharedKernel\Infrastructure\Csv\SafeCsv;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Pobranie CSV z Biura: zawsze załącznik (Content-Disposition: attachment), bez zapisu w pamięci podręcznej.
// Adres eksportu nie kończy się na .csv, więc żaden serwer plików ani pamięć podręczna nie potraktuje go jak pliku statycznego.
final class CsvDownload
{
    /** @param iterable<iterable<mixed>> $rows */
    public static function make(string $name, iterable $rows): StreamedResponse
    {
        $filename = $name . '-' . now()->timezone('Europe/Warsaw')->format('Y-m-d-His') . '.csv';

        return response()->streamDownload(static function () use ($rows): void {
            $handle = fopen('php://output', 'wb');
            SafeCsv::write($handle, $rows);
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
