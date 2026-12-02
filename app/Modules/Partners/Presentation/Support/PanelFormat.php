<?php

declare(strict_types=1);

namespace App\Modules\Partners\Presentation\Support;

// Liczby w Panelu po polsku: punkty z dziesiątych ("15,5"), kwoty z groszy ("1 234,56 zł", spacja twarda w tysiącach).
final class PanelFormat
{
    public static function points(int $tenths): string
    {
        $whole = intdiv(abs($tenths), 10);
        $fraction = abs($tenths) % 10;

        return ($tenths < 0 ? '-' : '') . number_format($whole, 0, ',', "\u{00A0}") . ($fraction === 0 ? '' : ',' . $fraction);
    }

    public static function money(int $minor): string
    {
        return ($minor < 0 ? '-' : '') . number_format(abs($minor) / 100, 2, ',', "\u{00A0}") . "\u{00A0}zł";
    }
}
