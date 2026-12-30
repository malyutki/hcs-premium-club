<?php

declare(strict_types=1);

namespace Tests\Feature\SharedKernel;

use App\Modules\SharedKernel\Application\EmailTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class EmailTemplatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_defaults_cover_stage_b_and_programme_emails_in_plain_wording(): void
    {
        $templates = $this->app->make(EmailTemplates::class);

        self::assertSame(['potwierdz_adres', 'kod_dziala', 'popraw_kod', 'uzupelnienie', 'odzyskiwanie_hasla', 'biuro_nowy_profil', 'masz_juz_konto',
            'poziom_na_miesiac', 'miesiac_ochronny', 'zestawienie_prowizji', 'komplet_gabinetowy', 'ranking_tygodniowy'], $templates->keys());
        foreach ($templates->keys() as $key) {
            $template = $templates->get($key);
            $text = $templates->label($key) . "\n" . $template['subject'] . "\n" . $template['body'];
            self::assertFalse($template['overridden']);
            self::assertDoesNotMatchRegularExpression('/[\x{2013}\x{2014}]/u', $text, $key);
            self::assertDoesNotMatchRegularExpression('/klub|\bHCS\b/iu', $text, $key);
            // T40, T41 (29.12.2026): bez dawnej nazwy, certyfikatu i weryfikacji zawodu.
            self::assertDoesNotMatchRegularExpression('/HCDS|certyfikat|zawodow|weryfikacj/iu', $text, $key);
            preg_match_all('/\{(\w+)\}/', $text, $placeholders);
            self::assertSame([], array_diff($placeholders[1], EmailTemplates::PLACEHOLDERS), $key);
        }
    }

    public function test_render_fills_placeholders(): void
    {
        $email = $this->app->make(EmailTemplates::class)->render('popraw_kod', ['imie' => 'Anna', 'kod' => 'ANNA5', 'powod' => 'kod jest zajęty', 'link' => 'https://premiumclub.pro-noo-biotics.com/panel']);

        self::assertSame('Popraw swój kod', $email->subject);
        self::assertStringContainsString('Dzień dobry Anna,', $email->body);
        self::assertStringContainsString('kodu ANNA5. Powód: kod jest zajęty', $email->body);
        self::assertStringContainsString('https://premiumclub.pro-noo-biotics.com/panel', $email->body);
        self::assertStringNotContainsString('{', $email->body);
    }

    public function test_an_office_override_wins_until_it_is_reset(): void
    {
        $templates = $this->app->make(EmailTemplates::class);
        $templates->save('kod_dziala', 'Kod {kod} gotowy', "Cześć {imie}\nTwój kod: {kod}", 1);

        $email = $templates->render('kod_dziala', ['imie' => 'Ewa', 'kod' => "EWA1\nBcc: x@example.com"]);
        self::assertTrue($templates->get('kod_dziala')['overridden']);
        self::assertSame('Kod EWA1 Bcc: x@example.com gotowy', $email->subject);
        self::assertStringStartsWith('Cześć Ewa', $email->body);

        $templates->reset('kod_dziala');
        self::assertSame('Twój kod działa', $templates->render('kod_dziala')->subject);
    }
}
