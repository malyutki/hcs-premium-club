<?php

declare(strict_types=1);

namespace Tests\Feature\Partners;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

// panel.css trafia do wspólnego app.css, więc style pól Panelu nie mogą zmieniać Biura (to samo .hc-field),
// a drabinka poziomów po zawinięciu wiersza musi czytać się po kolei.
final class PanelCssScopeTest extends TestCase
{
    private static function css(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/resources/css/panel.css');
    }

    #[Test]
    public function file_input_styles_are_scoped_to_the_panel(): void
    {
        preg_match_all('/([^{}]*input\[type="file"\][^{}]*)\{/', self::css(), $rules);

        $this->assertNotEmpty($rules[1]);
        foreach ($rules[1] as $selector) {
            $this->assertStringStartsWith('.hc-panel-shell ', trim($selector));
        }
    }

    #[Test]
    public function level_ladder_never_reverses_a_wrapping_row(): void
    {
        preg_match_all('/\.hc-panel-ladder\{([^}]*)\}/', self::css(), $rules);

        $this->assertNotEmpty($rules[1]);
        foreach ($rules[1] as $body) {
            $this->assertFalse(str_contains($body, 'row-reverse') && str_contains($body, 'wrap'), $body);
        }
    }
}
