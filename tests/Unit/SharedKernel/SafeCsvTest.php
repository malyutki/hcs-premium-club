<?php

declare(strict_types=1);

namespace Tests\Unit\SharedKernel;

use App\Modules\SharedKernel\Infrastructure\Csv\SafeCsv;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SafeCsvTest extends TestCase
{
    public function test_file_starts_with_utf8_bom_and_uses_semicolons(): void
    {
        $csv = SafeCsv::toString([['email', 'miasto'], ['anna@example.com', 'Łódź']]);

        self::assertStringStartsWith("\xEF\xBB\xBF", $csv);
        self::assertSame("\xEF\xBB\xBFemail;miasto\r\nanna@example.com;Łódź\r\n", $csv);
    }

    /** @return iterable<string, array{string, string}> */
    public static function formulaCells(): iterable
    {
        yield 'equals' => ['=HYPERLINK("http://x")', '\'=HYPERLINK("http://x")'];
        yield 'plus' => ['+48 531', "'+48 531"];
        yield 'minus' => ['-2+3', "'-2+3"];
        yield 'at' => ['@SUM(A1)', "'@SUM(A1)"];
        yield 'tab' => ["\tcmd", "'\tcmd"];
        yield 'carriage return' => ["\rcmd", "'\rcmd"];
    }

    #[DataProvider('formulaCells')]
    public function test_cells_that_spreadsheets_read_as_formulas_get_an_apostrophe(string $value, string $expected): void
    {
        self::assertSame($expected, SafeCsv::cell($value));
    }

    public function test_safe_text_and_inner_characters_stay_unchanged(): void
    {
        self::assertSame('Anna Nowak', SafeCsv::cell('Anna Nowak'));
        self::assertSame('a=b', SafeCsv::cell('a=b'));
        self::assertSame('anna@example.com', SafeCsv::cell('anna@example.com'));
        self::assertSame('', SafeCsv::cell(''));
    }

    public function test_non_text_values_are_written_plainly(): void
    {
        self::assertSame('-5', SafeCsv::cell(-5));
        self::assertSame('1.5', SafeCsv::cell(1.5));
        self::assertSame('', SafeCsv::cell(null));
        self::assertSame('1', SafeCsv::cell(true));
        self::assertSame('0', SafeCsv::cell(false));
        self::assertSame('2026-11-17 10:05:00', SafeCsv::cell(new DateTimeImmutable('2026-11-17 10:05:00')));
    }

    public function test_separator_quotes_and_new_lines_inside_cells_are_quoted(): void
    {
        $csv = SafeCsv::toString([['a;b', 'say "hi"', "line\nbreak", '=1;2']]);

        self::assertSame("\xEF\xBB\xBF\"a;b\";\"say \"\"hi\"\"\";\"line\nbreak\";\"'=1;2\"\r\n", $csv);
    }

    public function test_writes_to_an_open_stream(): void
    {
        $handle = fopen('php://memory', 'r+b');
        SafeCsv::write($handle, (static function (): iterable {
            yield ['x'];
            yield ['@y'];
        })());
        rewind($handle);

        self::assertSame("\xEF\xBB\xBFx\r\n'@y\r\n", stream_get_contents($handle));
    }

    public function test_decimals_from_the_database_stay_numbers_also_when_negative(): void
    {
        self::assertSame('-12,34', SafeCsv::cell(\App\Modules\SharedKernel\Infrastructure\Csv\CsvDecimal::fromInt(-1234, 2)));
        self::assertSame('-3,5', SafeCsv::cell(\App\Modules\SharedKernel\Infrastructure\Csv\CsvDecimal::fromInt(-35, 1)));
        self::assertSame('402,75', SafeCsv::cell(\App\Modules\SharedKernel\Infrastructure\Csv\CsvDecimal::fromInt(40275, 2)));
        // Ten sam tekst wpisany przez osobę nadal dostaje apostrof.
        self::assertSame("'-12,34", SafeCsv::cell('-12,34'));
    }
}
