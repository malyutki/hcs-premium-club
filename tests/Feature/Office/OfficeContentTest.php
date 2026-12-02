<?php

declare(strict_types=1);

namespace Tests\Feature\Office;

use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Office\Domain\ProgramDocument;
use App\Modules\SharedKernel\Application\EmailTemplates;
use App\Modules\SharedKernel\Application\Settings;
use App\Modules\SharedKernel\Domain\AuditLogEntry;
use App\Modules\SharedKernel\Domain\EmailTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Office\Concerns\BrowsesOffice;
use Tests\TestCase;

final class OfficeContentTest extends TestCase
{
    use BrowsesOffice;
    use RefreshDatabase;

    private const string PDF = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";

    private OfficeUser $user;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->user = $this->makeOfficeUser(['name' => 'Ewa Biuro']);
        $this->loginOffice($this->user);
    }

    public function test_templates_list_shows_all_eight_with_placeholders_and_preview(): void
    {
        $response = $this->office('GET', '/biuro/szablony')->assertOk();
        foreach (['Potwierdź adres', 'Twój kod działa', 'Popraw swój kod', 'Potrzebujemy uzupełnienia', 'Odzyskiwanie hasła', 'Powiadomienie Biura o nowym profilu', 'Kod logowania Biura', 'Masz już konto'] as $label) {
            $response->assertSee($label);
        }
        self::assertCount(13, app(EmailTemplates::class)->keys());

        $this->office('GET', '/biuro/szablony/kod_dziala')->assertOk()
            ->assertSee('{imie}')->assertSee('{kod}')->assertSee('{link}')->assertSee('{powod}')->assertSee('{identyfikator}')
            ->assertSee('Twój kod dla pacjentów ANNA5 działa')
            ->assertSee('Twój identyfikator Partnera: HCDS27.');
        $this->office('GET', '/biuro/szablony/nieznany')->assertNotFound();
    }

    public function test_template_preview_does_not_save_and_save_and_reset_are_logged(): void
    {
        $this->office('POST', '/biuro/szablony/popraw_kod', ['temat' => 'Nowy temat {kod}', 'tresc' => 'Cześć {imie}, powód: {powod}', 'akcja' => 'podglad'])
            ->assertOk()->assertSee('Nowy temat ANNA5')->assertSee('Cześć Anna Nowak, powód: Prosimy o link do profilu zawodowego.')
            ->assertSee('Zmiany nie są jeszcze zapisane.');
        self::assertSame(0, EmailTemplate::query()->count());

        $this->office('POST', '/biuro/szablony/popraw_kod', ['temat' => 'Nowy temat {kod}', 'tresc' => 'Cześć {imie}', 'akcja' => 'zapisz'])
            ->assertRedirect('/biuro/szablony/popraw_kod');
        self::assertSame('Nowy temat {kod}', app(EmailTemplates::class)->get('popraw_kod')['subject']);
        self::assertSame($this->user->id, EmailTemplate::query()->sole()->updated_by);
        self::assertTrue(AuditLogEntry::query()->where('action', 'office.template_saved')->exists());

        $this->office('POST', '/biuro/szablony/popraw_kod', ['temat' => '', 'tresc' => ''])->assertSessionHasErrors(['temat', 'tresc'], null, 'szablon');

        $this->office('POST', '/biuro/szablony/popraw_kod/domyslny')->assertRedirect('/biuro/szablony/popraw_kod');
        self::assertSame('Popraw swój kod', app(EmailTemplates::class)->get('popraw_kod')['subject']);
        self::assertTrue(AuditLogEntry::query()->where('action', 'office.template_reset')->exists());
    }

    public function test_settings_are_saved_validated_and_logged(): void
    {
        $this->office('GET', '/biuro/ustawienia')->assertOk()->assertSee('HCDS')->assertSee('Ostatnia aktualizacja: nigdy.');

        $this->office('POST', '/biuro/ustawienia', $this->settings(['code_min' => 10, 'code_max' => 5, 'code_pattern' => '[A-Z', 'identifier_prefix' => 'hc ds', 'biuro_email' => 'zly']))
            ->assertSessionHasErrors(['code_max', 'code_pattern', 'identifier_prefix', 'biuro_email'], null, 'ustawienia');
        self::assertSame(4, app(Settings::class)->get('code_min'));

        $this->office('POST', '/biuro/ustawienia', $this->settings([
            'identifier_prefix' => 'pnb',
            'code_min' => 5,
            'code_max' => 12,
            'regulamin_version' => '4 z 01.12.2026',
            'biuro_email' => 'Biuro@Example.com',
            'shop_codes' => "zima10\nLATO5, lato5;  ",
        ]))->assertSessionHas('biuro_status', 'Ustawienia zapisane.');

        $settings = app(Settings::class);
        self::assertSame('PNB', $settings->get('identifier_prefix'));
        self::assertSame(['HCDS'], $settings->get('identifier_past_prefixes'));
        self::assertSame(5, $settings->get('code_min'));
        self::assertSame(12, $settings->get('code_max'));
        self::assertSame('4 z 01.12.2026', $settings->get('regulamin_version'));
        self::assertSame('biuro@example.com', $settings->get('biuro_email'));
        self::assertSame(['ZIMA10', 'LATO5'], $settings->get('shop_codes'));
        self::assertNotNull($settings->get('shop_codes_updated_at'));

        $entry = AuditLogEntry::query()->where('action', 'office.settings_saved')->sole();
        self::assertSame(['przed' => 'HCDS', 'po' => 'PNB'], $entry->changes['identifier_prefix']);
        self::assertSame(['przed' => 0, 'po' => 2], $entry->changes['shop_codes']);

        $this->office('GET', '/biuro/ustawienia')->assertSee('Kodów na liście: 2.')->assertDontSee('Ostatnia aktualizacja: nigdy.');
    }

    public function test_document_upload_is_stored_on_the_private_disk_and_logged(): void
    {
        Storage::fake(ProgramDocument::DISK);

        $this->office('GET', '/biuro/dokumenty')->assertOk()->assertSee('Regulamin Programu Partnerskiego')->assertSee('Tabela Punktów PNB')
            ->assertSee('Zasady współpracy')->assertSee('Czeka na treść od Piotra.');

        $file = UploadedFile::fake()->createWithContent('Regulamin HCDS.pdf', self::PDF);
        $this->office('POST', '/biuro/dokumenty/regulamin', ['plik' => $file, 'wersja' => 'Wersja 3 z 07.10.2026'])->assertRedirect('/biuro/dokumenty#regulamin');

        $document = ProgramDocument::query()->sole();
        self::assertSame('regulamin', $document->slot->value);
        self::assertSame('Regulamin HCDS.pdf', $document->original_name);
        self::assertSame('Wersja 3 z 07.10.2026', $document->version_label);
        self::assertSame($this->user->id, $document->uploaded_by);
        self::assertStringStartsWith('regulamin/', $document->path);
        Storage::disk(ProgramDocument::DISK)->assertExists($document->path);
        self::assertTrue(AuditLogEntry::query()->where('action', 'office.document_uploaded')->exists());

        $this->office('GET', '/biuro/dokumenty')->assertSee('Regulamin HCDS.pdf, Wersja 3 z 07.10.2026');
        $download = $this->office('GET', '/biuro/dokumenty/regulamin/plik')->assertOk();
        self::assertStringContainsString('attachment', (string) $download->headers->get('Content-Disposition'));

        // Podmiana: nowy plik zastępuje stary, stary znika z dysku.
        $old = $document->path;
        $this->office('POST', '/biuro/dokumenty/regulamin', ['plik' => UploadedFile::fake()->createWithContent('nowy.pdf', self::PDF), 'wersja' => '4 z 01.12.2026']);
        $document->refresh();
        self::assertSame('4 z 01.12.2026', $document->version_label);
        Storage::disk(ProgramDocument::DISK)->assertMissing($old);
        Storage::disk(ProgramDocument::DISK)->assertExists($document->path);
        self::assertSame(1, ProgramDocument::query()->count());
        self::assertTrue(AuditLogEntry::query()->where('action', 'office.document_replaced')->exists());
    }

    public function test_only_pdf_files_are_accepted(): void
    {
        Storage::fake(ProgramDocument::DISK);

        $this->office('POST', '/biuro/dokumenty/tabela_punktow', ['plik' => UploadedFile::fake()->createWithContent('tabela.pdf', '<html>nie pdf</html>'), 'wersja' => '1'])
            ->assertSessionHasErrors('plik', null, 'dokument_tabela_punktow');
        $this->office('POST', '/biuro/dokumenty/tabela_punktow', ['plik' => UploadedFile::fake()->createWithContent('tabela.pdf', self::PDF)])
            ->assertSessionHasErrors('wersja', null, 'dokument_tabela_punktow');
        $this->office('POST', '/biuro/dokumenty/nieznane', ['plik' => UploadedFile::fake()->createWithContent('a.pdf', self::PDF), 'wersja' => '1'])->assertNotFound();

        self::assertSame(0, ProgramDocument::query()->count());
    }

    public function test_documents_live_outside_public_and_have_no_public_url(): void
    {
        $root = (string) config('filesystems.disks.dokumenty.root');
        self::assertSame(storage_path('app/private/dokumenty'), $root);
        self::assertStringStartsNotWith(public_path(), $root);
        self::assertFalse((bool) config('filesystems.disks.dokumenty.serve'));
        self::assertArrayNotHasKey('url', (array) config('filesystems.disks.dokumenty'));

        Storage::fake(ProgramDocument::DISK);
        $this->office('POST', '/biuro/dokumenty/regulamin', ['plik' => UploadedFile::fake()->createWithContent('r.pdf', self::PDF), 'wersja' => '3']);
        $path = ProgramDocument::query()->sole()->path;

        foreach (['/dokumenty/' . $path, '/storage/' . $path, '/storage/dokumenty/' . $path, '/' . $path] as $url) {
            self::assertContains($this->get($url)->getStatusCode(), [403, 404], $url);
        }
        self::assertFileDoesNotExist(public_path($path));

        // Plik w Biurze tylko po zalogowaniu do Biura; Partner i gość trafiają na logowanie Biura.
        $this->visit('GET', '/biuro/dokumenty/regulamin/plik', [], 'gosc')->assertRedirect('/biuro');
        $partner = $this->makePartner();
        $this->login($partner, 'p');
        $this->visit('GET', '/biuro/dokumenty/regulamin/plik', [], 'p')->assertRedirect('/biuro');
    }

    /** @param array<string, mixed> $overrides */
    private function settings(array $overrides = []): array
    {
        return array_merge([
            'identifier_prefix' => 'HCDS',
            'identifier_past_prefixes' => '',
            'code_min' => 4,
            'code_max' => 16,
            'code_pattern' => '^[A-Z0-9]+$',
            'regulamin_version' => '3 z 07.10.2026',
            'biuro_email' => '',
            'shop_codes' => '',
        ], $overrides);
    }
}
