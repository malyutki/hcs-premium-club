<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Support;

use Illuminate\Support\Arr;
use InvalidArgumentException;

// Teksty Biura HCDS z resources/content/biuro.php (do akceptacji Piotra). Znaczniki {nazwa} uzupełnia $values.
final class OfficeText
{
    /** @var array<string, mixed>|null */
    private static ?array $texts = null;

    /** @param array<string, string|int|null> $values */
    public static function get(string $key, array $values = []): string
    {
        $text = Arr::get(self::all(), $key);
        if (! is_string($text)) {
            throw new InvalidArgumentException("Brak tekstu Biura: {$key}");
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
        return self::$texts ??= require resource_path('content/biuro.php');
    }
}
