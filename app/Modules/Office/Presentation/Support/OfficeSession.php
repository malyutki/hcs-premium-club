<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Support;

use Illuminate\Http\Request;

// Bezczynność w Biurze: czas ostatniego zapytania zalogowanego konta leży w sesji.
final class OfficeSession
{
    public const string LAST_ACTIVITY = 'biuro.ostatnia_aktywnosc';

    public const int IDLE_MINUTES = 30;

    public static function touch(Request $request): void
    {
        $request->session()->put(self::LAST_ACTIVITY, now()->getTimestamp());
    }

    public static function idle(Request $request): bool
    {
        $last = $request->session()->get(self::LAST_ACTIVITY);

        return ! is_int($last) || now()->getTimestamp() - $last > self::IDLE_MINUTES * 60;
    }
}
