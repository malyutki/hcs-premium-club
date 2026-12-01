<?php

declare(strict_types=1);

namespace Tests\Feature\Knowledge;

use App\Modules\Knowledge\Application\ClinicSchedule;
use App\Modules\Knowledge\Domain\ClinicEpisode;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\SharedKernel\Application\Settings;
use App\Modules\SharedKernel\Domain\AuditLogEntry;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Office\Concerns\BrowsesOffice;
use Tests\TestCase;

// Piątkowa Klinika PNB (plik 02, rozdział 10): od poziomu 0, najbliższe spotkanie z ustawień Biura, archiwum odcinków,
// Biuro dodaje odcinek jednym formularzem, odtwarzacz youtube-nocookie dopiero po kliknięciu.
final class ClinicTest extends TestCase
{
    use BrowsesOffice;
    use RefreshDatabase;

    private OfficeUser $office;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->office = $this->makeOfficeUser();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function archive_starts_with_the_nine_episodes_from_file_05(): void
    {
        self::assertSame(range(0, 8), ClinicEpisode::query()->orderBy('number')->pluck('number')->all());
        self::assertSame('Wątroba', ClinicEpisode::query()->where('number', 8)->value('title'));
        self::assertSame(0, ClinicEpisode::query()->whereNotNull('video_id')->count());
    }

    #[Test]
    public function panel_requires_login_and_is_open_from_level_zero(): void
    {
        $this->visit('GET', '/panel/klinika')->assertRedirect('/panel');

        // Po zalogowaniu wraca na adres, który był wywołany.
        $this->login($this->makePartner())->assertRedirect('/panel/klinika');
        $this->visit('GET', '/panel/klinika')->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Piątkowa Klinika PNB')
            ->assertSee('Hashimoto')
            ->assertSee('Nagranie wkrótce.');
    }

    #[Test]
    public function player_is_a_link_until_clicked_and_hidden_episodes_stay_out_of_the_panel(): void
    {
        ClinicEpisode::query()->where('number', 2)->update(['video_id' => 'dQw4w9WgXcQ']);
        ClinicEpisode::query()->where('number', 3)->update(['published' => false]);
        $this->login($this->makePartner())->assertRedirect('/panel');

        $page = $this->visit('GET', '/panel/klinika')->assertOk();
        $page->assertSee('href="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ"', false)
            ->assertSee('data-video-src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?autoplay=1&amp;rel=0&amp;playsinline=1"', false)
            ->assertDontSee('<iframe', false)
            ->assertDontSee('Odporność');
    }

    #[Test]
    public function next_meeting_comes_from_the_office_until_its_day_then_falls_back_to_the_next_friday(): void
    {
        $settings = $this->app->make(Settings::class);
        $settings->set('klinika_data', '2026-12-04');
        $settings->set('klinika_temat', 'Tarczyca');
        $settings->set('klinika_link', 'https://example.com/transmisja');
        $schedule = $this->app->make(ClinicSchedule::class);

        $planned = $schedule->nextMeeting(CarbonImmutable::parse('2026-12-04 09:00', 'Europe/Warsaw'));
        self::assertTrue($planned['planned']);
        self::assertSame('2026-12-04 10:00', $planned['date']->format('Y-m-d H:i'));
        self::assertSame('Tarczyca', $planned['topic']);

        $after = $schedule->nextMeeting(CarbonImmutable::parse('2026-12-05 08:00', 'Europe/Warsaw'));
        self::assertFalse($after['planned']);
        self::assertSame('2026-12-11 10:00', $after['date']->format('Y-m-d H:i'));
        self::assertSame('', $after['topic']);
        self::assertSame('', $after['link']);
    }

    #[Test]
    public function office_adds_an_episode_from_a_youtube_address_in_one_form(): void
    {
        $this->loginOffice($this->office);

        $this->visit('POST', '/biuro/klinika/odcinki', [
            'numer' => '9', 'tytul' => 'Nerki', 'data' => '2026-11-20', 'nagranie' => 'https://youtu.be/dQw4w9WgXcQ?si=x', 'opublikowany' => '1',
        ], 'b')->assertRedirect();

        $episode = ClinicEpisode::query()->where('number', 9)->firstOrFail();
        self::assertSame('Nerki', $episode->title);
        self::assertSame('dQw4w9WgXcQ', $episode->video_id);
        self::assertTrue($episode->published);
        self::assertTrue(AuditLogEntry::query()->where('action', 'office.clinic_episode_added')->where('actor_id', $this->office->getKey())->exists());
    }

    #[Test]
    public function office_form_rejects_a_foreign_address_and_a_taken_number(): void
    {
        $this->loginOffice($this->office);

        $this->visit('POST', '/biuro/klinika/odcinki', [
            'numer' => '8', 'tytul' => 'Kopia', 'data' => '2026-11-20', 'nagranie' => 'https://evil.example/watch?v=dQw4w9WgXcQ',
        ], 'b')->assertRedirect('/biuro/klinika#nowy-odcinek')->assertSessionHasErrors(['numer', 'nagranie'], null, 'nowy');

        self::assertSame(9, ClinicEpisode::query()->count());
    }

    #[Test]
    public function office_edits_an_episode_and_hides_it(): void
    {
        $this->loginOffice($this->office);
        $episode = ClinicEpisode::query()->where('number', 1)->firstOrFail();

        $this->visit('POST', '/biuro/klinika/odcinki/' . $episode->getKey(), [
            'numer' => '1', 'tytul' => 'Forma płynna', 'data' => '2026-09-25', 'nagranie' => 'dQw4w9WgXcQ',
        ], 'b')->assertRedirect('/biuro/klinika#odcinek-' . $episode->getKey());

        $episode->refresh();
        self::assertSame('dQw4w9WgXcQ', $episode->video_id);
        self::assertFalse($episode->published);
    }

    #[Test]
    public function office_saves_the_next_meeting_with_an_https_link_only(): void
    {
        $this->loginOffice($this->office);

        $this->visit('POST', '/biuro/klinika/spotkanie', ['data' => '2026-12-04', 'temat' => 'Tarczyca', 'link' => 'http://example.com/x'], 'b')
            ->assertSessionHasErrors(['link'], null, 'spotkanie');
        $this->visit('POST', '/biuro/klinika/spotkanie', ['data' => '2026-12-04', 'temat' => 'Tarczyca', 'link' => 'https://example.com/x'], 'b')
            ->assertRedirect('/biuro/klinika#spotkanie');

        $settings = $this->app->make(Settings::class);
        self::assertSame('2026-12-04', $settings->get('klinika_data'));
        self::assertSame('https://example.com/x', $settings->get('klinika_link'));
        self::assertTrue(AuditLogEntry::query()->where('action', 'office.clinic_meeting_saved')->exists());
        $this->visit('GET', '/biuro/klinika', [], 'b')->assertOk()->assertSee('Tarczyca');
    }

    #[Test]
    public function topic_or_link_without_a_date_is_rejected_because_partners_would_not_see_it(): void
    {
        $this->loginOffice($this->office);

        $this->visit('POST', '/biuro/klinika/spotkanie', ['data' => '', 'temat' => 'Tarczyca', 'link' => 'https://example.com/x'], 'b')
            ->assertSessionHasErrors(['data'], null, 'spotkanie');
        self::assertSame('', $this->app->make(Settings::class)->get('klinika_temat'));
        // Pusty formularz czyści spotkanie i jest dozwolony.
        $this->visit('POST', '/biuro/klinika/spotkanie', ['data' => '', 'temat' => '', 'link' => ''], 'b')->assertSessionHasNoErrors();
    }

    #[Test]
    public function new_episode_defaults_to_the_last_meeting_day_not_the_next_one(): void
    {
        $schedule = $this->app->make(ClinicSchedule::class);
        self::assertSame('2026-12-04', $schedule->lastMeetingDay(CarbonImmutable::parse('2026-12-05 09:00', 'Europe/Warsaw'))->format('Y-m-d'));
        self::assertSame('2026-12-04', $schedule->lastMeetingDay(CarbonImmutable::parse('2026-12-04 18:00', 'Europe/Warsaw'))->format('Y-m-d'));
        self::assertSame('2026-11-27', $schedule->lastMeetingDay(CarbonImmutable::parse('2026-12-01 09:00', 'Europe/Warsaw'))->format('Y-m-d'));
    }

    #[Test]
    public function play_link_name_starts_with_its_visible_text(): void
    {
        ClinicEpisode::query()->where('number', 2)->update(['video_id' => 'dQw4w9WgXcQ']);
        $this->login($this->makePartner())->assertRedirect('/panel');

        $html = (string) $this->visit('GET', '/panel/klinika')->assertOk()->getContent();
        self::assertStringContainsString('<span>Otwórz nagranie</span><span class="sr-only">: Hashimoto</span></a>', $html);
        self::assertStringNotContainsString('aria-label="Odtwórz', $html);
    }

    #[Test]
    public function partner_cannot_reach_the_office_clinic_screen(): void
    {
        $this->login($this->makePartner())->assertRedirect('/panel');
        $this->visit('POST', '/biuro/klinika/odcinki', ['numer' => '9', 'tytul' => 'X', 'data' => '2026-11-20'])->assertRedirect();
        self::assertSame(9, ClinicEpisode::query()->count());
    }
}
