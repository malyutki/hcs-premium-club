<?php

declare(strict_types=1);

namespace App\Modules\Partners\Presentation\Support;

use Illuminate\Support\Arr;
use InvalidArgumentException;

// Teksty Panelu Partnera z resources/content/panel.php (do akceptacji Piotra). Znaczniki {nazwa} uzupełnia $values.
final class PanelText
{
    /** @var array<string, mixed>|null */
    private static ?array $texts = null;

    /** @param array<string, string|int|null> $values */
    public static function get(string $key, array $values = []): string
    {
        $text = Arr::get(self::all(), $key);
        if (! is_string($text)) {
            throw new InvalidArgumentException("Brak tekstu Panelu: {$key}");
        }

        $replacements = [];
        foreach ($values as $name => $value) {
            $replacements['{' . $name . '}'] = (string) $value;
        }

        return strtr($text, $replacements);
    }

    /** @return array<string, mixed> */
    public static function all(): array
    {
        return self::$texts ??= require resource_path('content/panel.php');
    }
}
