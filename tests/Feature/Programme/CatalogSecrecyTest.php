<?php

declare(strict_types=1);

namespace Tests\Feature\Programme;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

// Tabela punktów nie może trafić do publicznego repozytorium (plan etapu C, sekcja 3). Test porównuje pliki śledzone
// przez git z katalogiem spoza gitu: wiersz katalogu z prawdziwymi punktami produktu nie może się w nich pojawić.
// Bez pliku katalogu (np. w CI) test jest pomijany.
final class CatalogSecrecyTest extends TestCase
{
    #[Test]
    public function tracked_files_do_not_contain_real_points_of_any_product(): void
    {
        $root = dirname(__DIR__, 3);
        $catalog = $root . '/docs/sources/HCDS_KODY_2026-12-01/katalog-hcds.csv';
        if (! is_file($catalog)) {
            self::markTestSkipped('Brak katalogu spoza repozytorium.');
        }
        $secrets = [];
        foreach (file($catalog, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $cells = explode(';', $line);
            if (($cells[0] ?? '') === 'produkt' && count($cells) >= 5) {
                // Format importu i fixtur: slug;vat;cena;punkty. Same punkty przy slugu też są wyciekiem.
                $secrets[$cells[1]] = '/' . preg_quote($cells[1], '/') . ';\d+;\d+;' . preg_quote($cells[4], '/') . ';/';
            }
        }
        self::assertNotEmpty($secrets);
        exec('git -C ' . escapeshellarg($root) . ' ls-files -z --cached --others --exclude-standard', $out);
        $files = array_filter(explode("\0", implode("\0", $out)), static fn (string $f): bool => $f !== '' && ! str_starts_with($f, 'docs/sources/'));
        $leaks = [];
        foreach ($files as $file) {
            unset($content); // filmy mają po kilkadziesiąt MB, dwa naraz nie mieszczą się w limicie pamięci
            $content = @file_get_contents($root . '/' . $file);
            if ($content === false || str_contains($file, 'vendor/')) {
                continue;
            }
            foreach ($secrets as $slug => $pattern) {
                if (preg_match($pattern, $content) === 1) {
                    $leaks[] = $file . ' (' . $slug . ')';
                }
            }
        }
        self::assertSame([], $leaks, 'Prawdziwe punkty produktów w plikach repozytorium.');
    }
}
