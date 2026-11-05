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

    public function test_club_and_privacy_policy_are_not_built_yet(): void
    {
        $this->get('/klub')->assertNotFound();
        $this->get('/polityka-prywatnosci')->assertNotFound();
    }

    public function test_structured_data_is_valid_json_with_all_questions(): void
    {
        $html = $this->get('/')->getContent();
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $matches);

        self::assertCount(2, $matches[1]);
        self::assertCount(11, json_decode($matches[1][1], true, flags: JSON_THROW_ON_ERROR)['mainEntity']);
    }
}
