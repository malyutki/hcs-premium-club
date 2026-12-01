<?php

declare(strict_types=1);

namespace Tests\Unit\Knowledge;

use App\Modules\Knowledge\Application\LibraryFiles;
use App\Modules\Office\Application\ProgramDocuments;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

// Limit pliku w formularzach Biura musi zmieścić się w limitach PHP na produkcji, inaczej Biuro dostaje błędny
// komunikat albo stronę błędu zamiast komunikatu przy polu (przegląd etapu C, iteracja 1).
final class UploadLimitsTest extends TestCase
{
    #[Test]
    public function production_php_limits_fit_every_office_upload(): void
    {
        $ini = parse_ini_file(dirname(__DIR__, 3) . '/docker/production/php.ini');
        self::assertIsArray($ini);
        $upload = self::kilobytes((string) $ini['upload_max_filesize']);
        $post = self::kilobytes((string) $ini['post_max_size']);

        self::assertGreaterThanOrEqual(LibraryFiles::MAX_KILOBYTES, $upload);
        self::assertGreaterThanOrEqual(ProgramDocuments::MAX_KILOBYTES, $upload);
        // Zapas na pozostałe pola formularza: plik powyżej limitu aplikacji dostaje komunikat przy polu, nie 413.
        self::assertGreaterThan($upload, $post);
    }

    private static function kilobytes(string $value): int
    {
        $number = (int) $value;

        return match (strtoupper(substr(trim($value), -1))) {
            'G' => $number * 1024 * 1024,
            'M' => $number * 1024,
            'K' => $number,
            default => intdiv($number, 1024),
        };
    }
}
