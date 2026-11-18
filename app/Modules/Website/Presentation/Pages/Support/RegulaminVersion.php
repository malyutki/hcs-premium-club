<?php

declare(strict_types=1);

namespace App\Modules\Website\Presentation\Pages\Support;

use App\Modules\SharedKernel\Application\Settings;
use Illuminate\Database\QueryException;

// Linia "Wersja {wartość}" na /regulamin z ustawienia regulamin_version (to samo ustawienie zapisuje się przy koncie).
// Strona prawna ma działać także bez bazy albo bez tabeli settings (np. przed migracją): wtedy wartość domyślna z config/hcds.php.
final class RegulaminVersion
{
    public static function line(Settings $settings): string
    {
        try {
            $value = $settings->get('regulamin_version');
        } catch (QueryException) {
            // Bez zgłaszania błędu: brak bazy i tak widać od razu w Panelu i przy rejestracji.
            $value = $settings->default('regulamin_version');
        }

        return 'Wersja ' . trim((string) $value);
    }
}
