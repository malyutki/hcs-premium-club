<?php

declare(strict_types=1);

namespace App\Modules\Website\Presentation\Pages\Support;

final class Icon
{
    /** @var array<string, string>|null */
    private static ?array $icons = null;

    public static function svg(string $name): string
    {
        self::$icons ??= require resource_path('content/icons.php');

        return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . self::$icons[$name] . '</svg>';
    }
}
