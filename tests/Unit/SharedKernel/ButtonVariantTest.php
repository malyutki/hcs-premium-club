<?php

declare(strict_types=1);

namespace Tests\Unit\SharedKernel;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

// Przycisk .hc-btn bez wariantu (primary, secondary, on-dark) nie ma tła: przeglądarka rysuje szary przycisk,
// który wygląda na nieaktywny. Każdy przycisk w widokach ma wariant.
final class ButtonVariantTest extends TestCase
{
    #[Test]
    public function every_button_in_views_has_a_variant(): void
    {
        $root = dirname(__DIR__, 3);
        $bare = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/app/Modules', \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            foreach (preg_split('/\R/', (string) file_get_contents($file->getPathname())) ?: [] as $number => $line) {
                foreach (preg_match_all('/class="(hc-btn(?:\s[^"]*)?)"/', $line, $matches) ? $matches[1] : [] as $classes) {
                    $list = preg_split('/\s+/', trim($classes)) ?: [];
                    // Wariant z wyrażenia Blade (np. primary albo secondary) sprawdza test widoku, nie ten skan.
                    if (! str_contains($classes, '{{') && array_intersect($list, ['primary', 'secondary', 'on-dark']) === []) {
                        $bare[] = str_replace($root . '/', '', $file->getPathname()) . ':' . ($number + 1);
                    }
                }
            }
        }

        self::assertSame([], $bare);
    }
}
