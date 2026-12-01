<?php

declare(strict_types=1);

namespace Tests\Feature\Knowledge;

use App\Modules\Knowledge\Domain\CatalogProduct;
use App\Modules\Knowledge\Domain\LibraryFile;
use App\Modules\Knowledge\Domain\LibraryFileKind;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\SharedKernel\Domain\AuditLogEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Office\Concerns\BrowsesOffice;
use Tests\TestCase;

// Biblioteka Wiedzy i Przypadków (plik 02, rozdział 9; plik 05): od poziomu 0, pliki tylko po zalogowaniu (T24),
// brakujący plik się nie wyświetla, wyszukiwanie po nazwie i problemie, Biuro wgrywa i podmienia pliki samo.
final class LibraryTest extends TestCase
{
    use BrowsesOffice;
    use RefreshDatabase;

    private const string PDF = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";

    private OfficeUser $office;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake(LibraryFile::DISK);
        $this->office = $this->makeOfficeUser();
    }

    private function product(string $slug): CatalogProduct
    {
        return CatalogProduct::query()->where('shop_slug', $slug)->firstOrFail();
    }

    private function file(string $slug, LibraryFileKind $kind, string $label = 'v1.1'): LibraryFile
    {
        $path = $slug . '/' . $kind->value . '/' . bin2hex(random_bytes(6)) . '.pdf';
        Storage::disk(LibraryFile::DISK)->put($path, self::PDF);

        return LibraryFile::query()->create(['product_id' => $this->product($slug)->getKey(), 'kind' => $kind, 'path' => $path, 'original_name' => $slug . '-' . $kind->value . '.pdf', 'version_label' => $label]);
    }

    #[Test]
    public function catalog_has_the_twenty_two_products_from_file_05_and_no_points_until_import(): void
    {
        self::assertSame(22, CatalogProduct::query()->count());
        self::assertSame(11, CatalogProduct::query()->where('is_shot', true)->count());
        self::assertSame('APETITE BLOCK BIOTIC', CatalogProduct::query()->orderBy('position')->value('name'));
        // Punkty i stawki przychodzą tylko z importu spoza repozytorium (hcds:katalog-import), migracje ich nie wpisują.
        self::assertSame(22, CatalogProduct::query()->whereNull('points_tenths')->whereNull('rate_bp_elite')->count());
    }

    /** @return iterable<string, array{LibraryFileKind}> */
    public static function kinds(): iterable
    {
        foreach (LibraryFileKind::cases() as $kind) {
            yield $kind->value => [$kind];
        }
    }

    #[Test]
    #[DataProvider('kinds')]
    public function every_kind_of_file_is_served_only_after_login(LibraryFileKind $kind): void
    {
        $this->file('hash-stop-biotic', $kind);

        // T24: bez logowania brak dostępu, także pod adresem pliku.
        $this->visit('GET', '/panel/biblioteka/hash-stop-biotic/' . $kind->value)->assertRedirect('/panel');
        $this->get('/storage/biblioteka/hash-stop-biotic')->assertNotFound();

        $this->login($this->makePartner())->assertRedirect('/panel/biblioteka/hash-stop-biotic/' . $kind->value);
        $response = $this->visit('GET', '/panel/biblioteka/hash-stop-biotic/' . $kind->value)->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
    }

    #[Test]
    public function product_page_shows_only_the_files_that_exist(): void
    {
        $this->file('lipid-care-biotic', LibraryFileKind::KartaKliniczna);
        $this->login($this->makePartner())->assertRedirect('/panel');

        $page = $this->visit('GET', '/panel/biblioteka/lipid-care-biotic')->assertOk();
        $page->assertSee('Karta kliniczna')
            ->assertSee('Od czego zaczyna się problem, dla kogo jest produkt, jak go stosować, literatura, bibliografia i ściąga.')
            ->assertDontSee('Ulotka A5')
            ->assertDontSee('/panel/biblioteka/lipid-care-biotic/ulotka');
        $this->visit('GET', '/panel/biblioteka/lipid-care-biotic/ulotka')->assertNotFound();
        $this->visit('GET', '/panel/biblioteka/nie-ma-takiego')->assertNotFound();
    }

    #[Test]
    public function search_finds_products_by_name_and_problem_without_polish_letters(): void
    {
        $this->product('hash-stop-biotic')->forceFill(['problem_tags' => ['tarczyca', 'hashimoto']])->save();
        $this->product('sleep-care-biotic')->forceFill(['problem_tags' => ['sen', 'stres']])->save();
        $this->login($this->makePartner())->assertRedirect('/panel');

        // Bez skryptu: formularz GET. Lista ma zawsze wszystkie produkty, niepasujące są ukryte (filtr w trakcie pisania działa na całości).
        $html = (string) $this->visit('GET', '/panel/biblioteka?q=TARCZYCA')->assertOk()->assertSee('Produkty: 1')->getContent();
        self::assertSame(22, substr_count($html, 'data-search="'));
        self::assertSame(21, preg_match_all('#data-search="[^"]*"\s+hidden\s*>#', $html));
        self::assertMatchesRegularExpression('#data-search="hash stop biotic tarczyca hashimoto"\s*>#', $html);
        self::assertMatchesRegularExpression('#data-search="sleep care biotic sen stres"\s+hidden\s*>#', $html);
        $this->visit('GET', '/panel/biblioteka?q=stop+hash')->assertOk()->assertSee('Produkty: 1');
        $this->visit('GET', '/panel/biblioteka?q=d3k2')->assertOk()->assertSee('Produkty: 2');
        $this->visit('GET', '/panel/biblioteka?q=xyz')->assertOk()->assertSee('Nic nie znaleźliśmy.');
        $this->visit('GET', '/panel/biblioteka')->assertOk()->assertSee('Produkty: 22');
    }

    #[Test]
    public function program_documents_are_a_tab_of_the_library(): void
    {
        $this->login($this->makePartner())->assertRedirect('/panel');
        $html = (string) $this->visit('GET', '/panel/dokumenty')->assertOk()->getContent();
        self::assertMatchesRegularExpression('#<a href="/panel/dokumenty"\s+aria-current="page"\s*>Dokumenty programu</a>#', $html);
        self::assertStringContainsString('<a href="/panel/biblioteka"', $html);
    }

    #[Test]
    public function office_uploads_replaces_and_deletes_a_file_with_audit_entries(): void
    {
        $this->loginOffice($this->office);
        $upload = fn (string $label) => $this->visit('POST', '/biuro/biblioteka/probio-care-biotic/ulotka', [
            'plik' => UploadedFile::fake()->createWithContent('Ulotka A5 - PROBIO 2026 v3.pdf', self::PDF),
            'wersja' => $label,
        ], 'b');

        $upload('2026 v3')->assertRedirect('/biuro/biblioteka/probio-care-biotic#ulotka');
        $first = LibraryFile::query()->sole();
        self::assertSame('2026 v3', $first->version_label);
        Storage::disk(LibraryFile::DISK)->assertExists($first->path);

        $upload('2026 v4')->assertRedirect();
        $second = LibraryFile::query()->sole();
        self::assertSame('2026 v4', $second->version_label);
        Storage::disk(LibraryFile::DISK)->assertMissing($first->path);

        $this->visit('POST', '/biuro/biblioteka/probio-care-biotic/ulotka/usun', [], 'b')->assertRedirect();
        self::assertSame(0, LibraryFile::query()->count());
        Storage::disk(LibraryFile::DISK)->assertMissing($second->path);

        self::assertSame(
            ['office.library_file_uploaded', 'office.library_file_replaced', 'office.library_file_deleted'],
            AuditLogEntry::query()->where('action', 'like', 'office.library_%')->orderBy('id')->pluck('action')->all(),
        );
    }

    #[Test]
    public function office_rejects_a_file_that_is_not_a_pdf(): void
    {
        $this->loginOffice($this->office);
        $this->visit('POST', '/biuro/biblioteka/probio-care-biotic/ulotka', [
            'plik' => UploadedFile::fake()->createWithContent('ulotka.pdf', '<html>nie pdf</html>'),
            'wersja' => 'v1',
        ], 'b')->assertSessionHasErrors(['plik'], null, 'plik_ulotka');
        self::assertSame(0, LibraryFile::query()->count());
    }

    #[Test]
    public function office_saves_problem_tags_normalised(): void
    {
        $this->loginOffice($this->office);
        $this->visit('POST', '/biuro/biblioteka/hash-stop-biotic/tagi', ['tagi' => ' Tarczyca, hashimoto ,tarczyca,'], 'b')->assertRedirect('/biuro/biblioteka/hash-stop-biotic#tagi');
        self::assertSame(['tarczyca', 'hashimoto'], $this->product('hash-stop-biotic')->refresh()->tags());
        $this->visit('GET', '/biuro/biblioteka', [], 'b')->assertOk()->assertSee('HASH STOP BIOTIC');
        $this->visit('GET', '/biuro/biblioteka/hash-stop-biotic', [], 'b')->assertOk()->assertSee('tarczyca, hashimoto');
    }
}
