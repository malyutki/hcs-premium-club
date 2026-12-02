<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Support;

// Liczby wpisywane w Biurze po polsku ("-12,5", "1 234,56"): na liczbę całkowitą w jednostkach (dziesiąte punktu,
// grosze, setne procentu). Null: wpis nie jest liczbą albo ma za dużo miejsc po przecinku.
final class OfficeNumber
{
    public static function parse(mixed $value, int $decimals, bool $signed = false): ?int
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }
        $text = str_replace([' ', "\u{00A0}", 'zł', '%', 'pkt'], '', trim((string) $value));
        $text = str_replace(',', '.', $text);
        $pattern = '/^' . ($signed ? '[-+]?' : '') . '\d{1,9}(\.\d{1,' . max(1, $decimals) . '})?$/';
        if ($decimals === 0) {
            $pattern = '/^' . ($signed ? '[-+]?' : '') . '\d{1,9}$/';
        }
        if (preg_match($pattern, $text) !== 1) {
            return null;
        }
        $negative = str_starts_with($text, '-');
        $text = ltrim($text, '+-');
        [$whole, $fraction] = array_pad(explode('.', $text, 2), 2, '');
        $units = (int) $whole * (10 ** $decimals) + (int) str_pad($fraction, $decimals, '0');

        return $negative ? -$units : $units;
    }

    // Odwrotnie: wartość w jednostkach do pola formularza ("12,5").
    public static function format(?int $units, int $decimals): string
    {
        if ($units === null) {
            return '';
        }
        $sign = $units < 0 ? '-' : '';
        $abs = abs($units);
        if ($decimals === 0) {
            return $sign . $abs;
        }
        $fraction = rtrim(str_pad((string) ($abs % (10 ** $decimals)), $decimals, '0', STR_PAD_LEFT), '0');

        return $sign . intdiv($abs, 10 ** $decimals) . ($fraction === '' ? '' : ',' . $fraction);
    }
}
