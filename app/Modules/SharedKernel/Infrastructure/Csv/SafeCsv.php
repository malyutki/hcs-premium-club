<?php

declare(strict_types=1);

namespace App\Modules\SharedKernel\Infrastructure\Csv;

use BackedEnum;
use DateTimeInterface;
use InvalidArgumentException;

// Eksport CSV dla Excela: UTF-8 z BOM, średnik jako separator, komórki zaczynające się od
// = + - @ tabulatora albo CR poprzedzone apostrofem, żeby arkusz nie wykonał ich jako formuły.
final class SafeCsv
{
    public const string BOM = "\u{FEFF}";

    private const string SEPARATOR = ';';

    private const array FORMULA_PREFIXES = ['=', '+', '-', '@', "\t", "\r"];

    /** @param iterable<iterable<mixed>> $rows */
    public static function toString(iterable $rows): string
    {
        $handle = fopen('php://temp', 'r+b');
        self::write($handle, $rows);
        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /**
     * Zapisuje BOM i wiersze do otwartego strumienia (np. php://output w odpowiedzi strumieniowej).
     *
     * @param  resource  $handle
     * @param  iterable<iterable<mixed>>  $rows
     */
    public static function write($handle, iterable $rows): void
    {
        if (! is_resource($handle)) {
            throw new InvalidArgumentException('SafeCsv::write wymaga otwartego strumienia.');
        }

        fwrite($handle, self::BOM);
        foreach ($rows as $row) {
            $cells = [];
            foreach ($row as $cell) {
                $cells[] = self::cell($cell);
            }
            fputcsv($handle, $cells, self::SEPARATOR, '"', '', "\r\n");
        }
    }

    public static function cell(mixed $value): string
    {
        $text = match (true) {
            $value === null => '',
            is_bool($value) => $value ? '1' : '0',
            is_int($value), is_float($value) => (string) $value,
            $value instanceof BackedEnum => (string) $value->value,
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i:s'),
            default => (string) $value,
        };

        // Liczby z bazy przechodzą bez zmian; tekst (także "-5" wpisane przez osobę) jest zabezpieczony.
        // Liczba dziesiętna z bazy (CsvDecimal) też bez apostrofu, o ile to naprawdę tylko cyfry, minus i przecinek.
        if ($value instanceof CsvDecimal && preg_match('/^-?\d+(,\d+)?$/', $text) === 1) {
            return $text;
        }
        if (is_string($value) || $value instanceof BackedEnum || $value instanceof \Stringable) {
            return self::neutralize($text);
        }

        return $text;
    }

    private static function neutralize(string $text): string
    {
        if ($text !== '' && in_array($text[0], self::FORMULA_PREFIXES, true)) {
            return "'" . $text;
        }

        return $text;
    }
}
