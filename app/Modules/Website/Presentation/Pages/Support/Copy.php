<?php

declare(strict_types=1);

namespace App\Modules\Website\Presentation\Pages\Support;

/** Zatwierdzony tekst na HTML: nie zmienia słów, dokłada tylko znaczniki z wytycznych. */
final class Copy
{
    public static function html(string $text): string
    {
        $escaped = htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $bold = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $escaped) ?? $escaped;

        return str_replace('PRO-NOO-BIOTICS', '<span class="nb">PRO-NOO-BIOTICS</span>', $bold);
    }

    public static function plain(string $text): string
    {
        return str_replace('**', '', $text);
    }
}
