<?php

declare(strict_types=1);

namespace Tests\Feature\Office;

use App\Modules\Office\Application\CompleteOfficeTask;
use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeTaskType;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Office\Infrastructure\Queue\RunShopCodeTasksJob;
use App\Modules\Partners\Application\PartnerInvitation;
use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\DiscountCodeKind;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Domain\ProfileStatus;
use App\Modules\SharedKernel\Domain\AuditLogEntry;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\Office\Concerns\BrowsesOffice;
use Tests\TestCase;

// Biuro dodaje Partnera i przypisuje mu kod, a osoba uruchamia konto z linku zaproszenia.
final class OfficeAddPartnerTest extends TestCase
{
    use BrowsesOffice;
    use RefreshDatabase;

    private const array CONSENTS = ['zgoda_regulamin' => '1', 'oswiadczenie_apz' => '1', 'zgoda_dane' => '1'];

    private OfficeUser $user;

    /** @var list<string> kody, o które pytaliśmy sklep */
    private array $asked = [];

    /** @var list<string> kody zajęte w sklepie */
    private array $inShop = [];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Queue::fake([RunShopCodeTasksJob::class]);
        config(['hcds.shop_api_url' => 'https://sklep.example', 'hcds.shop_codes_api_token' => str_repeat('t', 40), 'hcds.shop_codes_auto' => true]);
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            self::assertSame('GET', $request->method());
            $this->asked[] = $code = basename($request->url());

            return Http::response(['exists' => in_array($code, $this->inShop, true), 'managed' => false]);
        });
        $this->user = $this->makeOfficeUser();
        $this->loginOffice($this->user);
    }

    public function test_office_adds_a_partner_without_a_code_and_without_their_consents(): void
    {
        $this->office('GET', '/biuro/partnerzy')->assertOk()->assertSee('href="/biuro/partnerzy/nowy"', false);
        $this->office('GET', '/biuro/partnerzy/nowy')->assertOk()->assertSee('Nowy Partner');

        $partner = $this->add(['email' => ' Joanna@Example.com ', 'telefon' => '600 000 000']);

        self::assertSame(['joanna@example.com', 'Joanna Nowa', 'dietetyk kliniczny', '600 000 000'], [$partner->email, $partner->imie_nazwisko, $partner->zawod, $partner->telefon]);
        self::assertSame([ProfileStatus::Zatwierdzony, 'PC_001'], [$partner->profile_status, $partner->identifier]);
        self::assertNotNull($partner->invited_at);
        self::assertSame([null, null, null, null, null], [$partner->email_verified_at, $partner->regulamin_accepted_at, $partner->apz_declared_at, $partner->data_consent_at, $partner->newsletter_consent_at]);
        self::assertSame(0, DiscountCode::query()->count());
        self::assertSame(['office.partner_added', 'office.profile_approved'], AuditLogEntry::query()->where('subject_id', $partner->id)->where('subject_type', $partner->getMorphClass())->orderBy('id')->pluck('action')->all());
        Mail::assertNothingOutgoing();

        $this->office('GET', '/biuro/partnerzy/' . $partner->id)->assertOk()
            ->assertSee('Partner dodany: Joanna Nowa, identyfikator PC_001.')
            ->assertSee('Zaproszenie do Panelu')->assertSee('/panel/zaproszenie/' . $partner->id . '/', false)
            ->assertSee('Zgody: ta osoba zaznaczy je przy pierwszym wejściu do Panelu.');
        $this->office('GET', '/biuro/dziennik')->assertSee('Partner dodany przez Biuro');
    }

    public function test_the_profile_link_is_optional(): void
    {
        $this->office('GET', '/biuro/partnerzy/nowy')->assertSee('Link do profilu (opcjonalnie)');
        $partner = $this->add(['profil_url' => '']);

        self::assertNull($partner->profil_url);
        $this->office('GET', '/biuro/partnerzy/' . $partner->id)->assertOk()->assertDontSee('href="" target="_blank"', false);

        // W ustawieniach Panelu brak linku nie blokuje zapisu, a podanego linku nie da się już usunąć.
        $this->visit('POST', PartnerInvitation::path($partner), ['password' => self::PASSWORD] + self::CONSENTS)->assertRedirect('/panel');
        $this->visit('GET', '/panel/ustawienia')->assertOk()->assertSee('Link do profilu (opcjonalnie)');
        $save = fn (string $url) => $this->visit('POST', '/panel/ustawienia/dane', ['imie_nazwisko' => 'Joanna Nowa', 'telefon' => '600 000 001', 'profil_url' => $url]);
        $save('')->assertSessionHasNoErrors();
        self::assertSame([null, '600 000 001'], [$partner->fresh()->profil_url, $partner->fresh()->telefon]);
        $save('https://example.com/joanna')->assertSessionHasNoErrors();
        $save('')->assertSessionHasErrors(['profil_url'], null, 'dane');
        self::assertSame('https://example.com/joanna', $partner->fresh()->profil_url);
    }

    public function test_form_errors_keep_the_input_and_create_nothing(): void
    {
        $this->makePartner(['email' => 'zajety@example.com']);

        $this->office('POST', '/biuro/partnerzy/nowy', ['imie' => '', 'email' => 'zly', 'zawod' => 'kosmonauta', 'profil_url' => 'instagram', 'kod' => 'JOANNA'])
            ->assertRedirect('/biuro/partnerzy/nowy')->assertSessionHasErrors(['imie', 'nazwisko', 'email', 'zawod', 'profil_url', 'potwierdzenie'], null, 'nowy');
        $this->office('GET', '/biuro/partnerzy/nowy')->assertSee('value="JOANNA"', false)->assertSee('Zaznacz potwierdzenie.')
            // Pole wyboru wysyła "1", a nie wpisany kod.
            ->assertSee('id="przypisz-potwierdzenie" name="potwierdzenie" type="checkbox" value="1"', false);
        self::assertSame([], $this->asked);

        $this->postNew(['email' => 'ZAJETY@example.com'])->assertSessionHasErrors(['email' => 'Konto z tym adresem już jest. Znajdziesz je w zakładce Partnerzy.'], null, 'nowy');
        self::assertSame(1, Partner::query()->count());
    }

    #[DataProvider('refusedCodes')]
    public function test_a_wrong_code_stops_the_form_before_the_account_is_created(string $code, string $message): void
    {
        $this->inShop = ['WSKLEPIE'];
        $this->giveCode($this->makePartner(), 'ZAJETY');

        $this->postNew(['kod' => $code, 'potwierdzenie' => '1'])->assertSessionHasErrors(['kod' => $message], null, 'nowy');

        self::assertSame(1, Partner::query()->count());
        self::assertSame(1, DiscountCode::query()->count());
    }

    /** @return array<string, array{string, string}> */
    public static function refusedCodes(): array
    {
        return [
            'krótki' => ['AB', 'Kod ma mieć od 4 do 16 znaków.'],
            'polskie znaki' => ['ŻÓŁTY', 'Kod może mieć tylko wielkie litery i cyfry, bez spacji i polskich znaków.'],
            'jak identyfikator' => ['HCDS12', 'Kod nie może wyglądać jak Identyfikator Partnera. Wpisz inny.'],
            'zajęty w HCDS' => ['zajety', 'Kod ZAJETY jest już zajęty w PNB Premium Club. Wpisz inny.'],
            'w sklepie' => ['wsklepie', 'Kod WSKLEPIE jest już w sklepie. Jeśli to kod tej osoby, najpierw zarejestruj go w zakładce Kody („Kody ze sklepu bez konta w PNB Premium Club”).'],
        ];
    }

    public function test_a_new_partner_gets_a_shop_code_that_already_works(): void
    {
        $this->shopCode('MIRELLA');
        $this->office('GET', '/biuro/kody')->assertSee('href="/biuro/partnerzy/nowy?kod=MIRELLA"', false);
        $this->office('GET', '/biuro/partnerzy/nowy?kod=MIRELLA')->assertSee('value="MIRELLA"', false);

        $partner = $this->add(['kod' => 'mirella', 'potwierdzenie' => '1']);

        self::assertSame('MIRELLA', $partner->activeCode()?->code);
        self::assertSame(0, OfficeTask::query()->count());
        // Kod już działa w sklepie: nie pytamy o jego nazwę i niczego nie zakładamy.
        self::assertSame([], $this->asked);
        Queue::assertNothingPushed();
        $this->office('GET', '/biuro/partnerzy/' . $partner->id)->assertSee('Kod MIRELLA działa teraz na koncie tej osoby.');
    }

    public function test_a_new_partner_gets_a_new_code_that_the_automation_creates_in_the_shop(): void
    {
        $partner = $this->add(['kod' => 'joanna', 'potwierdzenie' => '1']);

        $code = $partner->discountCodes()->sole();
        self::assertSame(['JOANNA', DiscountCodeKind::Pierwszy, DiscountCodeStatus::Proponowany], [$code->code, $code->kind, $code->status]);
        $task = OfficeTask::query()->sole();
        self::assertSame([OfficeTaskType::ZalozKodWSklepie, 'auto'], [$task->type, $task->shop_mode]);
        Queue::assertPushed(RunShopCodeTasksJob::class, 1);
        self::assertSame(['office.code_assigned', 'office.code_approved'], AuditLogEntry::query()->where('subject_type', $code->getMorphClass())->orderBy('id')->pluck('action')->all());
        $this->office('GET', '/biuro/partnerzy/' . $partner->id)->assertSee('PNB Premium Club zakłada go teraz w sklepie PNB');
        // Drugiego kodu nie da się przypisać, dopóki pierwszy jest zakładany.
        $this->assign($partner, 'JOANNA2')->assertSessionHas('biuro_error', 'Ta osoba ma już inny kod w toku: czeka na decyzję, na poprawę albo jest zakładany w sklepie.');
        $this->office('GET', '/biuro/partnerzy/' . $partner->id)->assertSee('Ta osoba ma już inny kod w toku');
    }

    public function test_without_the_automation_the_office_gets_a_task(): void
    {
        config(['hcds.shop_codes_auto' => false]);
        $partner = $this->add();

        $this->assign($partner, 'JOANNA')->assertSessionHas('biuro_status', 'Kod JOANNA przypisany. Załóż go w sklepie PNB i odhacz zadanie w Zadaniach.');

        self::assertNull(OfficeTask::query()->sole()->shop_mode);
        Queue::assertNothingPushed();
    }

    public function test_a_new_code_replaces_the_working_one_as_a_pair_of_tasks(): void
    {
        $partner = $this->approved();
        $this->giveCode($partner, 'STARY');
        $this->shopCode('MIRELLA');
        $this->office('GET', '/biuro/partnerzy/' . $partner->id)->assertSee('Zmień kod')->assertDontSee('<option value="MIRELLA">', false);

        $this->assign($partner, 'MIRELLA')->assertSessionHasErrors(['kod' => 'Ta osoba ma już działający kod. Kod ze sklepu bez konta przypiszesz tylko osobie bez działającego kodu.'], null, 'przypisz');
        $this->assign($partner, 'NOWY')->assertSessionHas('biuro_status');

        self::assertSame(DiscountCodeKind::Zmiana, DiscountCode::query()->where('code', 'NOWY')->sole()->kind);
        self::assertSame('STARY', $partner->activeCode()?->code);
        self::assertEqualsCanonicalizing([OfficeTaskType::ZalozKodWSklepie, OfficeTaskType::WylaczKodWSklepie], OfficeTask::query()->get()->pluck('type')->all());
        self::assertSame(DiscountCodeStatus::SklepBezKonta, DiscountCode::query()->where('code', 'MIRELLA')->sole()->status);
    }

    public function test_code_is_refused_for_an_unapproved_or_excluded_profile_and_without_confirmation(): void
    {
        $new = $this->makePartner();
        $excluded = $this->approved(['excluded' => true]);
        foreach ([$new, $excluded] as $partner) {
            $this->assign($partner, 'NOWY')->assertSessionHas('biuro_error', 'Najpierw zatwierdź profil tej osoby.');
        }
        $this->office('POST', '/biuro/partnerzy/' . $this->approved()->id . '/kod', ['kod' => ''])->assertSessionHasErrors(['kod', 'potwierdzenie'], null, 'przypisz');
        self::assertSame(0, DiscountCode::query()->count());
    }

    public function test_the_office_corrects_a_code_it_sent_back(): void
    {
        config(['hcds.shop_codes_auto' => false]);
        $this->shopCode('MIRELLA');
        $partner = $this->approved();
        $code = $this->giveCode($partner, 'LITEROWKA', DiscountCodeStatus::DoPoprawy);

        $this->assign($partner, 'LITEROWKA')->assertSessionHasErrors(['kod' => 'Ten kod został odesłany do poprawy. Wpisz inny.'], null, 'przypisz');
        $this->assign($partner, 'MIRELLA')->assertSessionHasErrors(['kod'], null, 'przypisz');
        $this->assign($partner, 'POPRAWNY')->assertSessionHas('biuro_status');

        self::assertSame(['POPRAWNY', DiscountCodeStatus::Proponowany], [$code->fresh()->code, $code->fresh()->status]);
        self::assertSame(1, $partner->discountCodes()->count());
        self::assertSame(1, OfficeTask::query()->count());
        self::assertSame('LITEROWKA', AuditLogEntry::query()->where('action', 'office.code_assigned')->sole()->changes['poprzednio'] ?? null);
    }

    public function test_the_code_email_does_not_overtake_the_invitation(): void
    {
        config(['hcds.shop_codes_auto' => false]);
        $partner = $this->add(['kod' => 'JOANNA', 'potwierdzenie' => '1']);

        app(CompleteOfficeTask::class)->handle(OfficeTask::query()->sole(), $this->user, null);

        self::assertSame('JOANNA', $partner->activeCode()?->code);
        Mail::assertNothingOutgoing();
    }

    public function test_an_expired_session_returns_to_the_invitation(): void
    {
        $path = PartnerInvitation::path($this->add());
        $request = \Illuminate\Http\Request::create($path, 'POST');
        $response = app(ExceptionHandler::class)->render($request, new HttpException(419));

        self::assertStringEndsWith($path, (string) $response->headers->get('Location'));
    }

    public function test_only_the_office_adds_partners_and_codes(): void
    {
        $partner = $this->approved();
        $this->office('GET', '/biuro/partnerzy/nowy', browser: 'obcy')->assertRedirect();
        $this->office('POST', '/biuro/partnerzy/nowy', $this->form(), 'obcy')->assertRedirect();
        $this->office('POST', '/biuro/partnerzy/' . $partner->id . '/kod', ['kod' => 'NOWY', 'potwierdzenie' => '1'], 'obcy')->assertRedirect();

        self::assertSame([1, 0], [Partner::query()->count(), DiscountCode::query()->count()]);
    }

    public function test_the_invited_person_sets_a_password_and_consents_and_enters_the_panel(): void
    {
        $partner = $this->add();
        $path = PartnerInvitation::path($partner);
        $this->visit('GET', $path)->assertOk()->assertSee('joanna@example.com')->assertSee('Oświadczam, że nie współpracuję z siecią APZ')->assertSee('<a href="/regulamin"', false)
            ->assertDontSee('id="panel-menu"', false);

        $this->visit('POST', $path, ['password' => 'krotkie'] + ['zgoda_dane' => '1'])->assertRedirect($path)
            ->assertSessionHasErrors(['password', 'zgoda_regulamin', 'oswiadczenie_apz'], null, 'zaproszenie');
        self::assertNull($partner->fresh()->regulamin_accepted_at);

        $this->visit('POST', $path, ['password' => self::PASSWORD, 'newsletter' => '1'] + self::CONSENTS)->assertRedirect('/panel');
        self::assertTrue(Auth::guard('partner')->check());
        $fresh = $partner->fresh();
        self::assertFalse($fresh->invitationPending());
        self::assertTrue($fresh->hasVerifiedEmail());
        self::assertSame(1, $fresh->consents_version);
        foreach (['regulamin_version', 'regulamin_accepted_at', 'apz_declared_at', 'data_consent_at', 'newsletter_consent_at'] as $field) {
            self::assertNotNull($fresh->{$field}, $field);
        }
        self::assertTrue(AuditLogEntry::query()->where('action', 'partner.invitation_accepted')->where('actor_id', $partner->id)->exists());
        $this->visit('GET', '/panel')->assertOk()->assertSee('Konto uruchomione. Jesteś w Panelu Partnera.')->assertSee('PC_001');

        // Ten sam link drugi raz nie zmienia hasła.
        $this->visit('POST', $path, ['password' => 'inne-haslo-123'] + self::CONSENTS, 'c')->assertForbidden()->assertSee('Ten link już nie działa');
        $this->login($fresh, 'd')->assertRedirect('/panel');
        $this->office('GET', '/biuro/partnerzy/' . $partner->id)->assertDontSee('Zaproszenie do Panelu');
    }

    public function test_consents_are_required_as_a_real_newsletter_choice(): void
    {
        $partner = $this->add();
        $this->visit('POST', PartnerInvitation::path($partner), ['password' => self::PASSWORD] + self::CONSENTS)->assertRedirect('/panel');

        self::assertNull($partner->fresh()->newsletter_consent_at);
    }

    public function test_expired_changed_and_foreign_links_do_not_work(): void
    {
        $partner = $this->add();
        $path = PartnerInvitation::path($partner);
        $registered = $this->makePartner(['regulamin_accepted_at' => now()]);

        foreach ([$path . '0', str_replace('/zaproszenie/' . $partner->id . '/', '/zaproszenie/' . $registered->id . '/', $path), PartnerInvitation::path($registered), strtok($path, '?')] as $wrong) {
            $this->visit('GET', (string) $wrong)->assertForbidden()->assertSee('Ten link już nie działa');
            $this->visit('POST', (string) $wrong, ['password' => self::PASSWORD] + self::CONSENTS)->assertForbidden();
        }

        $this->travel(PartnerInvitation::VALID_DAYS + 1)->days();
        $this->visit('GET', $path)->assertForbidden();
        $this->travelBack();

        $partner->forceFill(['email' => 'nowa@example.com'])->save();
        $this->visit('GET', $path)->assertForbidden();
        $path = PartnerInvitation::path($partner);
        $partner->forceFill(['excluded' => true])->save();
        $this->visit('GET', $path)->assertForbidden();
        self::assertTrue($partner->fresh()->invitationPending());
    }

    public function test_a_password_reset_does_not_bypass_the_consents(): void
    {
        $partner = $this->add();
        $token = Password::broker('partners')->createToken($partner);
        $this->visit('POST', '/panel/haslo/nowe', ['token' => $token, 'email' => $partner->email, 'password' => self::PASSWORD])->assertRedirect('/panel');

        foreach (['/panel', '/panel/biblioteka', '/panel/ustawienia'] as $uri) {
            $target = (string) $this->visit('GET', $uri)->assertRedirect()->headers->get('Location');
            self::assertStringContainsString('/panel/zaproszenie/' . $partner->id . '/', $target);
        }
        $this->visit('GET', '/panel/kod/sprawdz?kod=ANNA5', headers: ['Accept' => 'application/json'])->assertForbidden();

        $path = (string) parse_url($target, PHP_URL_PATH) . '?' . parse_url($target, PHP_URL_QUERY);
        $this->visit('GET', $path)->assertOk()->assertDontSee('href="/panel/ranking"', false);
        $this->visit('POST', $path, ['password' => self::PASSWORD] + self::CONSENTS)->assertRedirect('/panel');
        $this->visit('GET', '/panel')->assertOk();
    }

    /** @return array<string, string> */
    private function form(): array
    {
        return ['imie' => ' Joanna', 'nazwisko' => 'Nowa ', 'email' => 'joanna@example.com', 'zawod' => 'dietetyk kliniczny', 'profil_url' => 'https://example.com/joanna'];
    }

    /** @param array<string, string> $data */
    private function postNew(array $data = []): \Illuminate\Testing\TestResponse
    {
        return $this->office('POST', '/biuro/partnerzy/nowy', $data + $this->form());
    }

    /** @param array<string, string> $data */
    private function add(array $data = []): Partner
    {
        $response = $this->postNew($data)->assertSessionHasNoErrors();
        $partner = Partner::query()->whereNotNull('invited_at')->latest('id')->firstOrFail();
        $response->assertRedirect('/biuro/partnerzy/' . $partner->id);

        return $partner;
    }

    private function assign(Partner $partner, string $code): \Illuminate\Testing\TestResponse
    {
        return $this->office('POST', '/biuro/partnerzy/' . $partner->id . '/kod', ['kod' => $code, 'potwierdzenie' => '1'])->assertRedirect('/biuro/partnerzy/' . $partner->id . '#przypisz');
    }

    /** @param array<string, mixed> $attributes */
    private function approved(array $attributes = []): Partner
    {
        static $number = 900;
        $number++;

        return $this->makePartner($attributes + ['profile_status' => ProfileStatus::Zatwierdzony, 'identifier' => Partner::identifierFor('PC_', $number), 'identifier_number' => $number]);
    }

    private function shopCode(string $code): void
    {
        DiscountCode::query()->create(['code' => $code, 'kind' => DiscountCodeKind::Pierwszy, 'status' => DiscountCodeStatus::SklepBezKonta]);
    }
}
