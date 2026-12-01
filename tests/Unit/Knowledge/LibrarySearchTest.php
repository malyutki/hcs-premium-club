<?php

declare(strict_types=1);

namespace Tests\Unit\Knowledge;

use App\Modules\Knowledge\Domain\CatalogProduct;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

// Wyszukiwarka Biblioteki: każde słowo zapytania, w dowolnej kolejności, w nazwie albo tagach; bez wielkości liter,
// polskich znaków i separatorów. Ten sam algorytm ma filtr w resources/js/panel.js.
final class LibrarySearchTest extends TestCase
{
    /** @return iterable<string, array{string, string, list<string>, bool}> */
    public static function queries(): iterable
    {
        yield 'pusty' => ['', 'HASH STOP BIOTIC', [], true];
        yield 'wielkie litery' => ['HASH', 'HASH STOP BIOTIC', [], true];
        yield 'polskie znaki w tagu' => ['tarczyca', 'HASH STOP BIOTIC', ['tarczyca'], true];
        yield 'bez polskich znaków' => ['wątroba', 'LIVER CARE BIOTIC', ['watroba'], true];
        yield 'd3 k2' => ['d3 k2', 'D3+K2 CHAGA BIOTIC', [], true];
        yield 'd3k2' => ['d3k2', 'D3+K2 CHAGA BIOTIC', [], true];
        yield 'd3+k2 forte' => ['d3+k2 forte', 'D3+K2 CHAGA BIOTIC FORTE', [], true];
        yield 'omega 3' => ['omega 3', 'PURE OMEGA-3 CARE', [], true];
        yield 'omega3' => ['omega3', 'PURE OMEGA-3 CARE', [], true];
        yield 'post dial' => ['post dial', 'POST-DIAL BIOTIC', [], true];
        yield 'postdial' => ['postdial', 'POST-DIAL BIOTIC', [], true];
        yield 'my kefir' => ['my kefir', 'MyKEFIR STARTER', [], true];
        yield 'podwójna spacja' => ['hash  stop', 'HASH STOP BIOTIC', [], true];
        yield 'twarda spacja' => ["hash\u{00A0}stop", 'HASH STOP BIOTIC', [], true];
        yield 'odwrotna kolejność' => ['stop hash', 'HASH STOP BIOTIC', [], true];
        yield 'tagi w innej kolejności' => ['hashimoto tarczyca', 'HASH STOP BIOTIC', ['tarczyca', 'hashimoto'], true];
        yield 'nazwa i problem' => ['hash tarczyca', 'HASH STOP BIOTIC', ['tarczyca'], true];
        yield 'jedno słowo nie pasuje' => ['hash sen', 'HASH STOP BIOTIC', ['tarczyca'], false];
        yield 'inny produkt' => ['sleep', 'HASH STOP BIOTIC', ['tarczyca'], false];
    }

    /** @param list<string> $tags */
    #[Test]
    #[DataProvider('queries')]
    public function matches_every_word_of_the_query(string $query, string $name, array $tags, bool $expected): void
    {
        $searchText = CatalogProduct::normalize($name . ' ' . implode(' ', $tags));

        self::assertSame($expected, CatalogProduct::textMatches($searchText, $query));
    }
}
