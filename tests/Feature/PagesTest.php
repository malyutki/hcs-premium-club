<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

final class PagesTest extends TestCase
{
    public function test_landing_has_one_h1_and_eleven_section_headings(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        self::assertSame(1, substr_count($html, '<h1'));
        self::assertSame(11, substr_count(explode('</main>', explode('<main', $html)[1])[0], '<h2'));
    }

    // Z18-Z31 (29.12.2026): nazwa HCDS zostaje na stronie tylko przy Akademii i w dwóch opiniach.
    public function test_old_programme_name_is_left_only_in_the_academy_and_two_opinions(): void
    {
        $landing = (string) $this->get('/')->getContent();
        $text = html_entity_decode(strip_tags((string) preg_replace('#<!--.*?-->#s', '', $landing)), ENT_QUOTES);
        $rest = str_replace(['Akademia HCDS', '„Program HCDS łączy moją pasję', '„HCDS to dla mnie coś więcej niż program partnerski'], '', $text);
        self::assertStringNotContainsString('HCDS', $rest);
        self::assertSame(1, preg_match_all('/certyfikat/iu', $text));
        self::assertSame(1, substr_count($text, 'Prowadzą: dr Piotr Kaczka i Marta Ciapczyńska.'));

        foreach (['/', '/rejestracja', '/regulamin'] as $path) {
            $html = (string) $this->get($path)->assertOk()->getContent();
            self::assertStringContainsString('<link rel="canonical" href="' . rtrim('https://premiumclub.pro-noo-biotics.com' . $path, '/') . '">', $html);
            self::assertStringNotContainsString('hcds.pl', $html);
            self::assertStringNotContainsString('utm_source=hcds', $html);
        }
    }

    public function test_draft_pages_stay_out_of_search(): void
    {
        foreach (['/', '/rejestracja', '/regulamin'] as $path) {
            $this->get($path)->assertOk()->assertSee('content="noindex, nofollow"', false);
        }
    }

    public function test_registration_page_has_the_block_with_h1(): void
    {
        $html = $this->get('/rejestracja')->assertOk()->getContent();

        self::assertSame(1, substr_count($html, '<h1'));
        self::assertStringContainsString('name="oswiadczenie_apz"', $html);
    }

    public function test_academy_redirects_temporarily_to_the_section(): void
    {
        $this->get('/akademia')->assertStatus(302)->assertRedirect('/#akademia');
    }

    public function test_old_club_address_redirects_permanently_to_the_partner_panel(): void
    {
        $this->get('/klub')->assertStatus(301)->assertRedirect('/panel');
    }

    public function test_partner_panel_shows_the_login_screen_and_privacy_policy_is_not_built_yet(): void
    {
        $this->get('/panel')->assertOk()->assertSee('Zaloguj się do Panelu Partnera');
        $this->get('/polityka-prywatnosci')->assertNotFound();
    }

    public function test_academy_waitlist_has_optional_city_field(): void
    {
        $html = $this->get('/')->getContent();

        self::assertStringContainsString('<select id="lista-miasto" name="miasto">', $html);
        self::assertSame(14, substr_count(explode('</select>', explode('id="lista-miasto"', $html)[1])[0], '<option'));
        self::assertStringContainsString('<a href="/polityka-prywatnosci">Polityce prywatności</a>', $html);
    }

    // Film Piotra z 31.12.2026 zamiast zdjęcia: start bez dźwięku, w pętli, lżejszy plik na telefon.
    public function test_hero_plays_the_muted_loop_with_a_lighter_file_for_phones(): void
    {
        $hero = explode('</section>', explode('id="hero"', (string) $this->get('/')->assertOk()->getContent())[1])[0];

        self::assertStringContainsString('<video class="hc-hero-film" autoplay muted loop playsinline', $hero);
        self::assertStringContainsString('aria-label="Dietetyczka przy biurku uczestniczy w szkoleniu online prowadzonym przez dr. Piotra Kaczkę"', $hero);
        self::assertStringNotContainsString('hcds-h01-hero', $hero);
        self::assertSame(3, preg_match_all('#(?:src|poster)="(/video/premium-club-hero-[^"]+)"#', $hero, $files));
        self::assertLessThan(strpos($hero, '1080p.mp4'), strpos($hero, '720p.mp4" type="video/mp4" media="(max-width: 768px)"'));
        foreach ($files[1] as $file) {
            self::assertFileExists(public_path($file));
        }
    }

    public function test_film_uses_its_own_class_so_video_tiles_stay_at_six(): void
    {
        $html = $this->get('/')->getContent();

        self::assertSame(6, substr_count($html, 'class="hc-video"'));
        self::assertSame(1, preg_match_all('/class="hc-film( is-vertical)?"/', $html));
    }

    public function test_opinion_videos_load_nothing_from_youtube_before_a_click(): void
    {
        $html = $this->get('/')->getContent();

        self::assertSame(6, substr_count($html, 'data-youtube-play'));
        self::assertSame(6, preg_match_all('#href="https://www\.youtube\.com/watch\?v=[\w-]{11}" target="_blank" rel="noopener"#', $html));
        self::assertStringNotContainsString('<iframe', $html);
        self::assertStringNotContainsString('ytimg.com', $html);
        self::assertStringNotContainsString('youtube-nocookie', $html);
    }

    public function test_structured_data_is_valid_json_with_all_questions(): void
    {
        $html = $this->get('/')->getContent();
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $matches);

        self::assertCount(2, $matches[1]);
        $faq = json_decode($matches[1][1], true, flags: JSON_THROW_ON_ERROR)['mainEntity'];
        self::assertCount(11, $faq);
        self::assertSame('Czy narzędzia AI mają mnie zastąpić?', $faq[10]['name']);
    }

    public function test_program_intro_shows_the_consultation_count_from_one_place(): void
    {
        $count = (require resource_path('content/program.php'))['konsultacje'];
        $html = $this->get('/')->assertOk()->getContent();

        self::assertIsInt($count);
        self::assertStringContainsString('było ich ' . number_format($count, 0, ',', "\u{00A0}") . ').', $html);
    }

    public function test_program_intro_sits_above_the_pinned_card_rail(): void
    {
        $section = explode('id="przewodnik"', explode('id="program"', $this->get('/')->getContent())[1])[0];

        self::assertLessThan(strpos($section, 'hc-rail"'), strpos($section, 'Nie musisz wiedzieć wszystkiego.'));
        self::assertGreaterThan(strpos($section, 'hc-rail-track'), strpos($section, 'Pacjent wychodzi z planem.'));
    }
}
