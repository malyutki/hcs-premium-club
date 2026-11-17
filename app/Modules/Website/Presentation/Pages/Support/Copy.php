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

    /** Każde słowo w osobnym znaczniku, do animacji. Słowa i odstępy zostają bez zmian. */
    public static function words(string $text, int $start = 0): string
    {
        $words = [];

        foreach (preg_split('/\s+/u', trim($text)) ?: [] as $offset => $word) {
            $words[] = sprintf('<span class="w" style="--i:%d"><span>%s</span></span>', $start + $offset, self::html($word));
        }

        return implode(' ', $words);
    }

    public static function plain(string $text): string
    {
        return str_replace('**', '', $text);
    }
}
