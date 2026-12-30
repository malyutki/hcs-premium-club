<?php

declare(strict_types=1);

namespace App\Modules\Office\Application;

use App\Modules\Academy\Domain\AcademyWaitlistEntry;
use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeTaskType;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Programme\Application\Cashback;
use App\Modules\Programme\Domain\CashbackRequest;
use App\Modules\Programme\Domain\CommissionInvoice;
use App\Modules\SharedKernel\Application\AuditLog;
use App\Modules\SharedKernel\Domain\AuditLogEntry;
use Illuminate\Auth\SessionGuard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

// Dane jednej osoby na jej prośbę (plik 02, rozdział 17; plan etapu B, 5.8): eksport do JSON i usunięcie.
// Usunięcie: konto i dane do rozliczeń znikają, kody zostają zajęte na zawsze (partner_id = null, bez powodu Biura),
// dziennik bez danych osoby (ten sam zbiór wpisów co w eksporcie), treść zadań Biura bez danych osoby, sesje, tokeny
// odzyskiwania hasła, oczekujące i nieudane zadania kolejki z jej identyfikatorem Partnera albo adresem, wpis na liście
// Akademii po tym samym adresie. Poza wierszami osoby dane szuka się tylko jako całych wartości (cały napis albo cały
// identyfikator w zadaniu kolejki, cała wartość pola, cała wartość w dzienniku), nigdy jako fragmentu tekstu: usunięcie
// Anny Nowak nie rusza Joanny Nowak.
// Zostaje jeden wpis w dzienniku: identyfikator i data (do ponownego zastosowania usunięcia po odtworzeniu kopii bazy).
final class PersonData
{
    // Pola treści zadania potrzebne do pracy Biura, bez danych osoby (kod zostaje zajęty na zawsze).
    private const array TASK_FIELDS = ['code', 'pair_task_id', 'replacement_code_id', 'cancelled', 'cashback_request_id', 'niezgodnosc'];

    // Krótsze imię albo adres są pomijane przy szukaniu w zadaniach kolejki.
    private const int MIN_QUEUE_NEEDLE = 3;

    public function __construct(
        private readonly AuditLog $auditLog,
        private readonly ShutDownPartnerCodes $shutDown,
    ) {
    }

    /** @return array<string, mixed> */
    public function export(Partner $partner): array
    {
        $partner->loadMissing('billing', 'discountCodes');
        $waitlist = AcademyWaitlistEntry::query()->where('email', $partner->email)->first();

        return [
            'wygenerowano' => now()->toIso8601String(),
            'konto' => [
                'id' => $partner->getKey(),
                'imie_nazwisko' => $partner->imie_nazwisko,
                'email' => $partner->email,
                'email_potwierdzony' => $partner->email_verified_at?->toIso8601String(),
                'zawod' => $partner->zawod,
                'profil_url' => $partner->profil_url,
                'telefon' => $partner->telefon,
                'status_profilu' => $partner->profile_status->value,
                'wykluczenie' => $partner->excluded,
                'notatka_biura' => $partner->office_note,
                'identyfikator' => $partner->identifier,
                'poziom' => $partner->level,
                'utm' => [
                    'source' => $partner->utm_source,
                    'medium' => $partner->utm_medium,
                    'campaign' => $partner->utm_campaign,
                    'content' => $partner->utm_content,
                ],
                'prosba_o_usuniecie' => $partner->deletion_requested_at?->toIso8601String(),
                'dodane_przez_biuro' => $partner->invited_at?->toIso8601String(),
                'utworzono' => $partner->created_at?->toIso8601String(),
                'zmieniono' => $partner->updated_at?->toIso8601String(),
            ],
            'dane_do_rozliczen' => $partner->billing === null ? null : [
                'nip' => $partner->billing->nip,
                'nazwa_firmy' => $partner->billing->nazwa_firmy,
                'adres_faktury' => $partner->billing->adres_faktury,
                'adres_wysylki' => $partner->billing->adres_wysylki,
            ],
            'kody' => $partner->discountCodes->sortBy('id')->values()->map(static fn (DiscountCode $code): array => [
                'kod' => $code->code,
                'rodzaj' => $code->kind->value,
                'stan' => $code->status->value,
                'powod_biura' => $code->office_reason,
                'zalozony_w_sklepie' => $code->shop_confirmed_at?->toIso8601String(),
                'zatwierdzony' => $code->approved_at?->toIso8601String(),
                'wylaczony' => $code->deactivated_at?->toIso8601String(),
                'utworzono' => $code->created_at?->toIso8601String(),
            ])->all(),
            'zgody' => [
                'regulamin_wersja' => $partner->regulamin_version,
                'regulamin_zaakceptowany' => $partner->regulamin_accepted_at?->toIso8601String(),
                'wersja_tresci_zgod' => $partner->consents_version,
                'oswiadczenie_apz' => $partner->apz_declared_at?->toIso8601String(),
                'zgoda_na_dane' => $partner->data_consent_at?->toIso8601String(),
                'zgoda_na_newsletter' => $partner->newsletter_consent_at?->toIso8601String(),
            ],
            'lista_akademii' => $waitlist === null ? [] : [[
                'email' => $waitlist->email,
                'miasto' => $waitlist->miasto,
                'wersja_informacji' => $waitlist->consent_text_version,
                'utm' => [
                    'source' => $waitlist->utm_source,
                    'medium' => $waitlist->utm_medium,
                    'campaign' => $waitlist->utm_campaign,
                    'content' => $waitlist->utm_content,
                ],
                'zapisano' => $waitlist->created_at?->toIso8601String(),
                'zmieniono' => $waitlist->updated_at?->toIso8601String(),
            ]],
            'dziennik' => $this->history($partner)->get()->map(static fn (AuditLogEntry $entry): array => [
                'kiedy' => $entry->created_at?->toIso8601String(),
                'kto' => $entry->actor_type,
                'co' => $entry->action,
                'czego_dotyczy' => $entry->subject_type,
                'zmiany' => Partner::withCurrentIdentifiers($entry->changes),
                'ip' => $entry->ip_address,
            ])->all(),
        ];
    }

    // Wpisy dziennika o koncie: zrobione przez Partnera, o Partnerze, o jego kodach i o zadaniach Biura dotyczących
    // Partnera albo jego kodów. Od najstarszych. Usunięcie danych czyści dokładnie ten sam zbiór (relatedSubjects).
    /** @return Builder<AuditLogEntry> */
    public function history(Partner $partner): Builder
    {
        $morph = $partner->getMorphClass();
        $subjects = $this->relatedSubjects($partner);

        return AuditLogEntry::query()
            ->where(static function (Builder $query) use ($morph, $partner, $subjects): void {
                $query->where(static fn (Builder $q): Builder => $q->where('subject_type', $morph)->where('subject_id', $partner->getKey()))
                    ->orWhere(static fn (Builder $q): Builder => $q->where('actor_type', $morph)->where('actor_id', $partner->getKey()));
                foreach ($subjects as $type => $ids) {
                    $query->orWhere(static fn (Builder $q): Builder => $q->where('subject_type', $type)->whereIn('subject_id', $ids));
                }
            })
            ->orderBy('id');
    }

    /**
     * Wiersze powiązane z osobą poza samym kontem: jej kody i zadania Biura o koncie albo o tych kodach.
     *
     * @return array<string, list<int>> subject_type => identyfikatory (tylko niepuste)
     */
    private function relatedSubjects(Partner $partner): array
    {
        $codeMorph = (new DiscountCode())->getMorphClass();
        $codeIds = array_map('intval', DiscountCode::query()->where('partner_id', $partner->getKey())->pluck('id')->all());
        $taskIds = array_map('intval', OfficeTask::query()
            ->where(static fn (Builder $query): Builder => $query
                ->where(static fn (Builder $q): Builder => $q->where('subject_type', $partner->getMorphClass())->where('subject_id', $partner->getKey()))
                ->when($codeIds !== [], static fn (Builder $q): Builder => $q->orWhere(
                    static fn (Builder $inner): Builder => $inner->where('subject_type', $codeMorph)->whereIn('subject_id', $codeIds),
                )))
            ->pluck('id')
            ->all());

        return array_filter([
            $codeMorph => $codeIds,
            (new OfficeTask())->getMorphClass() => $taskIds,
            // Faktury prowizyjne i paczki cashback osoby (wpisy dziennika o nich).
            (new CommissionInvoice())->getMorphClass() => array_map('intval', CommissionInvoice::query()->where('partner_id', $partner->getKey())->pluck('id')->all()),
            (new CashbackRequest())->getMorphClass() => array_map('intval', CashbackRequest::query()->where('partner_id', $partner->getKey())->pluck('id')->all()),
        ], static fn (array $ids): bool => $ids !== []);
    }

    public function delete(Partner $partner, OfficeUser $by): void
    {
        DB::transaction(function () use ($partner, $by): void {
            $locked = Partner::query()->whereKey($partner->getKey())->lockForUpdate()->firstOrFail();
            $locked->loadMissing('billing');
            $id = (int) $locked->getKey();
            $email = (string) $locked->email;
            $identifier = $locked->identifier;
            $number = $locked->identifier_number === null ? null : (int) $locked->identifier_number;
            $values = array_values(array_filter([
                $email,
                $locked->imie_nazwisko,
                $locked->telefon,
                $locked->profil_url,
                $locked->billing?->nip,
                $locked->billing?->nazwa_firmy,
                $locked->billing?->adres_faktury,
                $locked->billing?->adres_wysylki,
            ], static fn (?string $value): bool => $value !== null && trim($value) !== ''));
            // Powody Biura przy kodach osoby (eksport: powod_biura) też są jej danymi.
            $reasons = array_values(array_filter(
                DiscountCode::query()->where('partner_id', $id)->pluck('office_reason')->all(),
                static fn (?string $value): bool => $value !== null && trim($value) !== '',
            ));

            // Działający kod przestaje działać (zadanie "wyłącz w sklepie"), propozycje są odrzucone.
            $this->shutDown->handle($locked, $by, 'usuniecie_danych', null);

            // Zadania o tej osobie zostają (bez danych osobowych); prośba o usunięcie jest załatwiona.
            OfficeTask::query()
                ->where('type', OfficeTaskType::ProsbaOUsuniecie)
                ->where('subject_type', $locked->getMorphClass())
                ->where('subject_id', $id)
                ->whereNull('done_at')
                ->update(['done_at' => now(), 'done_by' => $by->getKey(), 'updated_at' => now()]);

            // Złożone paczki cashback nie zostaną wysłane (adres znika); uwagi Biura przy fakturach i paczkach to wolny tekst.
            Cashback::cancelForErasure($id, $by);
            CommissionInvoice::query()->where('partner_id', $id)->update(['office_note' => null, 'updated_at' => now()]);
            CashbackRequest::query()->where('partner_id', $id)->update(['office_note' => null, 'updated_at' => now()]);

            // Ten sam zbiór co w eksporcie (history), liczony po wyłączeniu kodów, więc z nowymi zadaniami "wyłącz".
            $subjects = $this->relatedSubjects($locked);
            $this->scrubTasks($subjects[(new OfficeTask())->getMorphClass()] ?? [], AuditLog::needles(array_merge($values, $reasons)));

            DiscountCode::query()->where('partner_id', $id)->update(['partner_id' => null, 'office_reason' => null, 'updated_at' => now()]);
            $locked->billing()->delete();
            $this->auditLog->scrubPerson($locked->getMorphClass(), $id, $values, $subjects);
            $this->deleteSessions($id);
            DB::table('password_reset_tokens')->where('email', $email)->delete();
            foreach (['jobs', 'failed_jobs'] as $table) {
                self::deleteQueuedWith($table, $id, mb_strlen($email) >= self::MIN_QUEUE_NEEDLE ? [$email] : []);
            }
            AcademyWaitlistEntry::query()->where('email', $email)->delete();
            $locked->delete();

            // Tylko kto, kiedy, identyfikator i jego numer (bez adresu IP): wpis służy do ponownego usunięcia po odtworzeniu
            // kopii bazy, a numer (liczba) nigdy nie wraca przy nadawaniu identyfikatorów (ProfileDecisions).
            $this->auditLog->record($by, 'office.person_deleted', $locked, ['identyfikator' => $identifier, 'numer' => $number]);
        });
    }

    /**
     * Treść zadań Biura bez danych osoby. Zadania osoby (o koncie albo o jej kodach) zachowują tylko pola potrzebne
     * do pracy (TASK_FIELDS: kod, para zadań, anulowanie); w pozostałych znika pole, którego cała wartość jest daną
     * osoby (AuditLog::holdsValue: bez względu na wielkość liter i spacje na brzegach, nigdy fragment tekstu).
     *
     * @param  list<int>  $relatedIds
     * @param  list<string>  $needles
     */
    private function scrubTasks(array $relatedIds, array $needles): void
    {
        OfficeTask::query()->whereNotNull('payload')->chunkById(200, function (Collection $tasks) use ($relatedIds, $needles): void {
            foreach ($tasks as $task) {
                $payload = (array) $task->payload;
                $related = in_array((int) $task->getKey(), $relatedIds, true);
                $kept = [];
                foreach ($payload as $key => $value) {
                    $structural = in_array($key, self::TASK_FIELDS, true);
                    if ($related ? $structural : ($structural || ! AuditLog::holdsValue($value, $needles))) {
                        $kept[$key] = $value;
                    }
                }
                if ($kept !== $payload) {
                    $task->forceFill(['payload' => $kept === [] ? null : $kept])->save();
                }
            }
        });
    }

    // Sesje z bazy (SESSION_DRIVER=database), w których ta osoba jest zalogowana do Panelu Partnera.
    private function deleteSessions(int $partnerId): void
    {
        $table = (string) config('session.table', 'sessions');
        if (! DB::getSchemaBuilder()->hasTable($table)) {
            return;
        }

        $key = 'login_partner_' . sha1(SessionGuard::class);
        DB::table($table)->select(['id', 'payload'])->orderBy('id')->chunk(200, static function (\Illuminate\Support\Collection $rows) use ($key, $partnerId, $table): void {
            $ids = $rows->filter(static function (object $row) use ($key, $partnerId): bool {
                $data = json_decode((string) base64_decode((string) $row->payload, true), true);

                return is_array($data) && isset($data[$key]) && (int) $data[$key] === $partnerId;
            })->pluck('id')->all();
            if ($ids !== []) {
                DB::table($table)->whereIn('id', $ids)->delete();
            }
        });
    }

    // Oczekujące albo nieudane zadania kolejki (np. e-maile) o osobie: z jej identyfikatorem Partnera (TemplateMail::$partnerId,
    // także powiadomienie Biura o nowym profilu, które idzie na adres Biura z samym imieniem, więc znika mimo późniejszej
    // zmiany imienia) albo z jej adresem. Samo imię i nazwisko nie wystarcza: osoba o tym samym imieniu zachowuje swoje
    // e-maile. Payload to JSON z poleceniem zserializowanym przez PHP; zadanie znika tylko wtedy, gdy identyfikator jest
    // w nim całą liczbą: s:9:"partnerId";i:<id>; albo adres jest całym napisem: s:<bajty>:"<adres>"; (w JSON
    // z cudzysłowami i ukośnikami poprzedzonymi \, dlatego porównanie idzie po zdekodowanym JSON). Wielkość liter
    // adresu nie ma znaczenia, liczba bajtów musi się zgadzać. Fragment innego napisu (kola@x.pl) ani innej liczby (12 przy 1) nie pasuje.
    /** @param array<int, string> $values */
    private static function deleteQueuedWith(string $table, int $partnerId, array $values): void
    {
        DB::table($table)->select(['id', 'payload'])->orderBy('id')->chunkById(200, static function (\Illuminate\Support\Collection $rows) use ($table, $partnerId, $values): void {
            $ids = $rows->filter(static fn (object $row): bool => self::payloadHoldsPerson((string) $row->payload, $partnerId, $values))->pluck('id')->all();
            if ($ids !== []) {
                DB::table($table)->whereIn('id', $ids)->delete();
            }
        });
    }

    /** @param array<int, string> $values */
    private static function payloadHoldsPerson(string $payload, int $partnerId, array $values): bool
    {
        // Napisy do przeszukania: cały payload (gdyby nie był JSON) i każdy napis z zdekodowanego JSON.
        $texts = [$payload];
        $decoded = json_decode($payload, true);
        if (is_array($decoded)) {
            array_walk_recursive($decoded, static function (mixed $item) use (&$texts): void {
                if (is_string($item)) {
                    $texts[] = $item;
                }
            });
        }

        $idToken = 's:9:"partnerId";i:' . $partnerId . ';';
        foreach ($texts as $text) {
            if (str_contains($text, $idToken)) {
                return true;
            }
        }

        foreach ($values as $value) {
            $pattern = '/s:(\d+):"(' . preg_quote($value, '/') . ')";/iu';
            foreach ($texts as $text) {
                if (preg_match_all($pattern, $text, $matches, PREG_SET_ORDER) > 0) {
                    foreach ($matches as $match) {
                        if ((int) $match[1] === strlen($match[2])) {
                            return true;
                        }
                    }
                }
            }
        }

        return false;
    }

    /** @return Collection<int, AuditLogEntry> */
    public function historyForView(Partner $partner, int $limit = 200): Collection
    {
        return $this->history($partner)->reorder('id', 'desc')->limit($limit)->get();
    }
}
