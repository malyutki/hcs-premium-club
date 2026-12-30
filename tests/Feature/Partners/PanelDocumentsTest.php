<?php

declare(strict_types=1);

namespace Tests\Feature\Partners;

use App\Modules\Office\Domain\ProgramDocument;
use App\Modules\Office\Domain\ProgramDocumentSlot;
use App\Modules\Partners\Domain\Partner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Partners\Concerns\BrowsesPanel;
use Tests\TestCase;

// "Dokumenty programu" w Panelu (plik 03; plik 02, rozdział 9): Regulamin PDF i Tabela Punktów tylko po zalogowaniu, bez publicznego adresu (T24).
final class PanelDocumentsTest extends TestCase
{
    use BrowsesPanel;
    use RefreshDatabase;

    private const string PDF = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(ProgramDocument::DISK);
    }

    private function document(ProgramDocumentSlot $slot, string $name, string $label): ProgramDocument
    {
        $path = $slot->value . '/' . bin2hex(random_bytes(8)) . '.pdf';
        Storage::disk(ProgramDocument::DISK)->put($path, self::PDF);

        return ProgramDocument::query()->create(['slot' => $slot, 'original_name' => $name, 'path' => $path, 'version_label' => $label]);
    }

    private function seedDocuments(): ProgramDocument
    {
        $this->document(ProgramDocumentSlot::TabelaPunktow, 'tabela-punktow-2026-10-07.pdf', 'Załącznik 5 z 07.10.2026');

        return $this->document(ProgramDocumentSlot::Regulamin, 'regulamin-v3-2026-10-07.pdf', 'Wersja 3 z 07.10.2026');
    }

    /** @param array<string, mixed> $attributes */
    private function loggedIn(array $attributes = []): Partner
    {
        $partner = $this->makePartner($attributes);
        $this->login($partner)->assertRedirect('/panel');

        return $partner;
    }

    public function test_partner_sees_uploaded_documents_with_versions_and_empty_slots_in_preparation(): void
    {
        $this->seedDocuments();
        $this->loggedIn();

        $html = (string) $this->visit('GET', '/panel/dokumenty')->assertOk()->getContent();

        self::assertSame(1, substr_count($html, '<h1'));
        foreach (['Regulamin Programu Partnerskiego HCDS 2026', 'Załącznik 1. Zasady współpracy', 'Załącznik 2. Zasady finansowe i tabela prowizji', 'Załącznik 4. Symulacja zysku', 'Załącznik 5. Tabela Punktów PNB'] as $title) {
            self::assertStringContainsString($title, $html);
        }
        self::assertStringContainsString('Wersja 3 z 07.10.2026', $html);
        self::assertStringContainsString('Załącznik 5 z 07.10.2026', $html);
        self::assertStringContainsString('href="/panel/dokumenty/regulamin/plik"', $html);
        self::assertStringContainsString('href="/panel/dokumenty/tabela_punktow/plik"', $html);
        self::assertStringNotContainsString('/panel/dokumenty/zasady_wspolpracy/plik', $html);
        self::assertSame(1, substr_count($html, 'Program działa teraz pod nazwą PNB Premium Club (wcześniej HCDS).'));
        self::assertSame(3, substr_count($html, '<span class="hc-badge">W przygotowaniu</span>'));
        self::assertStringContainsString('href="/regulamin"', $html);
        self::assertMatchesRegularExpression('#<a href="/panel/dokumenty"\s+aria-current="page"\s*>Dokumenty programu</a>#', $html);
        // Ścieżka pliku na dysku nigdy nie trafia do strony.
        foreach (ProgramDocument::query()->pluck('path') as $path) {
            self::assertStringNotContainsString((string) $path, $html);
        }
        self::assertDoesNotMatchRegularExpression('/[\x{2013}\x{2014}]|\bklub/iu', strip_tags($html));
    }

    public function test_partner_downloads_a_document_as_a_private_attachment(): void
    {
        $this->seedDocuments();
        $this->loggedIn();

        $response = $this->visit('GET', '/panel/dokumenty/regulamin/plik')->assertOk();

        self::assertSame(self::PDF, $response->streamedContent());
        self::assertSame('application/pdf', $response->headers->get('Content-Type'));
        self::assertSame('attachment; filename=regulamin-v3-2026-10-07.pdf', $response->headers->get('Content-Disposition'));
        $cache = (string) $response->headers->get('Cache-Control');
        self::assertStringContainsString('no-store', $cache);
        self::assertStringContainsString('private', $cache);
        self::assertStringNotContainsString('public', $cache);
        self::assertStringContainsString('noindex', (string) $response->headers->get('X-Robots-Tag'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function test_partner_with_unconfirmed_email_can_open_documents(): void
    {
        $this->seedDocuments();
        $this->loggedIn(['email_verified_at' => null]);

        $this->visit('GET', '/panel/dokumenty')->assertOk()->assertSee('Wersja 3 z 07.10.2026');
        self::assertSame(self::PDF, $this->visit('GET', '/panel/dokumenty/tabela_punktow/plik')->assertOk()->streamedContent());
    }

    public function test_empty_or_unknown_slot_is_not_found(): void
    {
        $this->seedDocuments();
        $this->loggedIn();

        $this->visit('GET', '/panel/dokumenty/zasady_wspolpracy/plik')->assertNotFound();
        $this->visit('GET', '/panel/dokumenty/cennik/plik')->assertNotFound();
    }

    public function test_guest_gets_the_login_screen_instead_of_a_file(): void
    {
        $this->seedDocuments();

        foreach (['/panel/dokumenty', '/panel/dokumenty/regulamin/plik', '/panel/dokumenty/tabela_punktow/plik'] as $url) {
            $response = $this->visit('GET', $url, [], 'gosc')->assertRedirect('/panel');
            self::assertStringNotContainsString('%PDF', (string) $response->getContent());
        }
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function lockedProfiles(): iterable
    {
        yield 'odrzucony' => [['profile_status' => 'odrzucony']];
        yield 'zamkniety' => [['profile_status' => 'zamkniety']];
        yield 'wykluczony' => [['excluded' => true, 'profile_status' => 'zatwierdzony']];
    }

    #[DataProvider('lockedProfiles')]
    public function test_locked_profile_cannot_open_documents(array $attributes): void
    {
        $this->seedDocuments();
        $this->loggedIn($attributes);

        $this->visit('GET', '/panel/dokumenty')->assertRedirect('/panel');
        $response = $this->visit('GET', '/panel/dokumenty/regulamin/plik')->assertRedirect('/panel');
        self::assertStringNotContainsString('%PDF', (string) $response->getContent());
        $this->visit('GET', '/panel')->assertSee('Panel Partnera jest niedostępny')->assertDontSee('href="/panel/dokumenty"', false);
    }

    public function test_guessed_storage_paths_are_not_found(): void
    {
        $path = $this->seedDocuments()->path;

        foreach (['/dokumenty/' . $path, '/storage/' . $path, '/storage/dokumenty/' . $path, '/storage/app/private/dokumenty/' . $path, '/' . $path, '/panel/dokumenty/' . $path] as $url) {
            $this->get($url)->assertNotFound();
        }
        self::assertFileDoesNotExist(public_path($path));
    }

    public function test_dashboard_links_to_documents_and_navigation_has_them(): void
    {
        $this->loggedIn();

        $html = (string) $this->visit('GET', '/panel')->assertOk()->getContent();

        // Od etapu C "Dokumenty programu" są zakładką Biblioteki (plik 02, rozdział 9): w menu jest Biblioteka.
        self::assertMatchesRegularExpression('#<li><a href="/panel/biblioteka"\s*>Biblioteka</a></li>#', $html);
        self::assertMatchesRegularExpression('#<section class="hc-card" aria-labelledby="dokumenty-tytul">.*?href="/panel/dokumenty".*?</section>#s', $html);
        self::assertStringNotContainsString('data-card="dokumenty"', $html);
        // Menu z grupami: przycisk na telefonie steruje menu o id panel-menu, Start zaznaczony jako bieżąca strona.
        self::assertStringContainsString('aria-controls="panel-menu" data-menu-toggle', $html);
        self::assertStringContainsString('id="panel-menu" data-menu', $html);
        foreach (['Mój program', 'Wiedza', 'Konto'] as $group) {
            self::assertStringContainsString('>' . $group . '</p>', $html);
        }
        self::assertStringContainsString('<li><a href="/panel" aria-current="page">Start</a></li>', $html);
    }
}
