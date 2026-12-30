<?php

declare(strict_types=1);

namespace App\Modules\Office\Application;

use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Partners\Domain\IdentifierCounter;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Domain\ProfileStatus;
use App\Modules\SharedKernel\Application\AuditLog;
use App\Modules\SharedKernel\Application\Settings;
use App\Modules\SharedKernel\Domain\AuditLogEntry;
use App\Modules\SharedKernel\Infrastructure\Mail\TemplateMail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

// Decyzje Biura o profilu Partnera (plik 02, rozdział 4 i 15; plan etapu B, 5.5): zatwierdź (nadaje identyfikator),
// odrzuć i dopytaj (e-mail "Potrzebujemy uzupełnienia"), notatka, wykluczenie, zamknięcie konta.
// Wynik to kod komunikatu z resources/content/biuro.php (profil.wyniki).
final class ProfileDecisions
{
    public const string APPROVED = 'zatwierdzono';

    public const string ALREADY_APPROVED = 'juz_zatwierdzony';

    public const string UNVERIFIED = 'niepotwierdzony';

    public const string NOT_ALLOWED = 'niedozwolone';

    public const string CONFLICT = 'konflikt';

    public const string REJECTED = 'odrzucono';

    public const string ASKED = 'dopytano';

    public const string NOTE_SAVED = 'notatka';

    public const string EXCLUDED = 'wykluczono';

    public const string INCLUDED = 'przywrocono';

    public const string CLOSED = 'zamknieto';

    public const string ALREADY_CLOSED = 'juz_zamkniety';

    // Klucz wspólnego wiersza licznika: prefiks ma tylko wielkie litery, więc "*" nie zderzy się z żadnym prefiksem.
    public const string GLOBAL_COUNTER = '*';

    // Wpisy dziennika z numerem identyfikatora w changes.numer (nadanie i usunięcie danych osoby).
    private const array IDENTIFIER_ACTIONS = ['office.profile_approved', 'office.person_deleted'];

    // Odrzucić albo dopytać można profil czekający w kolejce.
    private const array QUEUE_STATUSES = [ProfileStatus::Nowy, ProfileStatus::Dopytanie];

    public function __construct(
        private readonly Settings $settings,
        private readonly AuditLog $auditLog,
        private readonly ShutDownPartnerCodes $shutDown,
    ) {
    }

    // Zatwierdzenie z potwierdzonym e-mailem. Identyfikator: prefiks + kolejny numer (PC_027), nadany raz (warunek identifier IS NULL).
    public function approve(Partner $partner, OfficeUser $by, ?string $ip): string
    {
        try {
            return DB::transaction(function () use ($partner, $by, $ip): string {
                $prefix = mb_strtoupper(trim((string) $this->settings->get('identifier_prefix')));
                $this->lockNumbering();
                $locked = Partner::query()->whereKey($partner->getKey())->lockForUpdate()->firstOrFail();

                if (! $locked->canBeApproved()) {
                    return self::UNVERIFIED;
                }
                if ($locked->excluded || $locked->profile_status === ProfileStatus::Zamkniety) {
                    return self::NOT_ALLOWED;
                }
                if ($locked->profile_status === ProfileStatus::Zatwierdzony && $locked->identifier !== null) {
                    return self::ALREADY_APPROVED;
                }

                $before = $locked->profile_status->value;
                $changes = ['status' => ['przed' => $before, 'po' => ProfileStatus::Zatwierdzony->value]];

                if ($locked->identifier === null) {
                    $number = $this->nextNumber();
                    $identifier = Partner::identifierFor($prefix, $number);
                    $this->saveNumber($prefix, $number);
                    $updated = Partner::query()->whereKey($locked->getKey())->whereNull('identifier')->update([
                        'identifier' => $identifier,
                        'identifier_number' => $number,
                        'profile_status' => ProfileStatus::Zatwierdzony->value,
                        'updated_at' => now(),
                    ]);
                    if ($updated !== 1) {
                        throw new RuntimeException('Identyfikator Partnera został nadany równolegle.');
                    }
                    $changes['identyfikator'] = $identifier;
                    $changes['numer'] = $number;
                } else {
                    $locked->forceFill(['profile_status' => ProfileStatus::Zatwierdzony])->save();
                }

                $this->auditLog->record($by, 'office.profile_approved', $locked, $changes, $ip);

                return self::APPROVED;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            return self::CONFLICT;
        }
    }

    public function reject(Partner $partner, OfficeUser $by, string $reason, ?string $ip): string
    {
        return $this->askOrReject($partner, $by, $reason, $ip, ProfileStatus::Odrzucony, 'office.profile_rejected', self::REJECTED);
    }

    public function ask(Partner $partner, OfficeUser $by, string $message, ?string $ip): string
    {
        return $this->askOrReject($partner, $by, $message, $ip, ProfileStatus::Dopytanie, 'office.profile_asked', self::ASKED);
    }

    public function note(Partner $partner, OfficeUser $by, ?string $note, ?string $ip): string
    {
        $note = $note === null || trim($note) === '' ? null : trim($note);
        $partner->forceFill(['office_note' => $note])->save();
        // W dzienniku bez treści notatki: może zawierać dane osoby.
        $this->auditLog->record($by, 'office.note_saved', $partner, ['pusta' => $note === null], $ip);

        return self::NOTE_SAVED;
    }

    public function setExclusion(Partner $partner, OfficeUser $by, bool $excluded, ?string $ip): string
    {
        return DB::transaction(function () use ($partner, $by, $excluded, $ip): string {
            $locked = Partner::query()->whereKey($partner->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->excluded === $excluded) {
                return $excluded ? self::EXCLUDED : self::INCLUDED;
            }

            $locked->forceFill(['excluded' => $excluded])->save();
            $codes = $excluded ? $this->shutDown->handle($locked, $by, 'wykluczenie', $ip) : [];
            $this->auditLog->record($by, $excluded ? 'office.partner_excluded' : 'office.partner_included', $locked, array_filter(['wylaczone_kody' => $codes]), $ip);

            return $excluded ? self::EXCLUDED : self::INCLUDED;
        });
    }

    public function close(Partner $partner, OfficeUser $by, ?string $ip): string
    {
        return DB::transaction(function () use ($partner, $by, $ip): string {
            $locked = Partner::query()->whereKey($partner->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->profile_status === ProfileStatus::Zamkniety) {
                return self::ALREADY_CLOSED;
            }

            $before = $locked->profile_status->value;
            $locked->forceFill(['profile_status' => ProfileStatus::Zamkniety])->save();
            $codes = $this->shutDown->handle($locked, $by, 'zamkniecie_konta', $ip);
            $this->auditLog->record($by, 'office.account_closed', $locked, array_filter([
                'status' => ['przed' => $before, 'po' => ProfileStatus::Zamkniety->value],
                'wylaczone_kody' => $codes,
            ]), $ip);

            return self::CLOSED;
        });
    }

    private function askOrReject(Partner $partner, OfficeUser $by, string $text, ?string $ip, ProfileStatus $status, string $action, string $result): string
    {
        return DB::transaction(function () use ($partner, $by, $text, $ip, $status, $action, $result): string {
            $locked = Partner::query()->whereKey($partner->getKey())->lockForUpdate()->firstOrFail();
            if (! in_array($locked->profile_status, self::QUEUE_STATUSES, true)) {
                return self::NOT_ALLOWED;
            }

            $before = $locked->profile_status->value;
            $locked->forceFill(['profile_status' => $status])->save();
            $this->auditLog->record($by, $action, $locked, [
                'status' => ['przed' => $before, 'po' => $status->value],
                'powod' => $text,
            ], $ip);

            // Kolejka po zatwierdzeniu transakcji (TemplateMail::afterCommit).
            Mail::to($locked->email)->queue(new TemplateMail('uzupelnienie', [
                'imie' => $locked->imie_nazwisko,
                'powod' => $text,
                'link' => rtrim((string) config('app.url'), '/') . '/panel',
            ], partnerId: (int) $locked->getKey()));

            return $result;
        });
    }

    // Jeden wspólny wiersz licznika (GLOBAL_COUNTER) blokowany do końca transakcji: nadawanie numerów dla wszystkich
    // prefiksów idzie po kolei. Wiersze z prefiksem zostają tylko do podglądu ostatniego numeru danego prefiksu.
    private function lockNumbering(): void
    {
        IdentifierCounter::query()->insertOrIgnore(['prefix' => self::GLOBAL_COUNTER, 'last_number' => 0]);
        IdentifierCounter::query()->whereKey(self::GLOBAL_COUNTER)->lockForUpdate()->firstOrFail();
    }

    // Numer wspólny dla wszystkich prefiksów, nigdy nie wraca: o 1 większy od największej z liczb: liczników, numerów
    // Partnerów (partners.identifier_number) i numerów zapisanych w dzienniku (changes.numer przy nadaniu i przy usunięciu
    // danych osoby, zostaje tam po usunięciu). Tylko liczby całkowite, nigdy cyfry odczytane z tekstu identyfikatora.
    private function nextNumber(): int
    {
        $highest = max(
            (int) IdentifierCounter::query()->max('last_number'),
            (int) Partner::query()->max('identifier_number'),
        );

        AuditLogEntry::query()
            ->whereIn('action', self::IDENTIFIER_ACTIONS)
            ->whereNotNull('changes')
            ->select(['id', 'changes'])
            ->chunkById(500, static function ($entries) use (&$highest): void {
                foreach ($entries as $entry) {
                    $number = $entry->changes['numer'] ?? null;
                    if (is_int($number)) {
                        $highest = max($highest, $number);
                    }
                }
            });

        return $highest + 1;
    }

    private function saveNumber(string $prefix, int $number): void
    {
        IdentifierCounter::query()->whereKey(self::GLOBAL_COUNTER)->update(['last_number' => $number]);
        IdentifierCounter::query()->insertOrIgnore(['prefix' => $prefix, 'last_number' => 0]);
        IdentifierCounter::query()->whereKey($prefix)->update(['last_number' => $number]);
    }
}
