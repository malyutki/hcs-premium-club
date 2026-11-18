<?php

declare(strict_types=1);

namespace App\Modules\SharedKernel\Application;

use App\Modules\SharedKernel\Domain\AuditLogEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

// Dziennik działań: kto (actor), co (action), czego dotyczy (subject), jakie zmiany (changes), kiedy (created_at).
final class AuditLog
{
    // Krótsze wartości osoby są pomijane przy szukaniu jej danych w zmianach.
    private const int MIN_SCRUB_VALUE_LENGTH = 3;

    /**
     * @param  Model|string|null  $actor  konto (Biura albo Partnera) lub rodzaj bez konta, np. "system"
     * @param  array<string, mixed>  $changes
     */
    public function record(Model|string|null $actor, string $action, ?Model $subject = null, array $changes = [], ?string $ip = null): AuditLogEntry
    {
        return AuditLogEntry::query()->create([
            'actor_type' => $actor instanceof Model ? $actor->getMorphClass() : $actor,
            'actor_id' => $actor instanceof Model ? $actor->getKey() : null,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'changes' => $changes === [] ? null : $changes,
            'ip_address' => $ip,
        ]);
    }

    /**
     * Usuwa dane osoby z dziennika, zostawiając same wpisy (kto, kiedy, co):
     * czyści changes i adres IP we wpisach o tej osobie lub przez nią wykonanych, we wpisach o powiązanych wierszach
     * ($subjects, np. kody i zadania osoby) oraz we wpisach, w których changes jakaś cała wartość jest równa którejś
     * z podanych wartości (np. e-mail, imię i nazwisko, NIP; bez względu na wielkość liter i spacje na brzegach).
     * Wartość, która tylko zawiera dane osoby (Joanna Nowak przy Anna Nowak), nie jest jej wartością.
     *
     * @param  list<string|null>  $values
     * @param  array<string, list<int>>  $subjects  rodzaj (subject_type) => identyfikatory wierszy
     * @return int liczba wyczyszczonych wpisów
     */
    public function scrubPerson(string $morphType, int $id, array $values = [], array $subjects = []): int
    {
        $subjects = array_filter($subjects, static fn (array $ids): bool => $ids !== []);
        $scrubbed = AuditLogEntry::query()
            ->where(static function (Builder $query) use ($morphType, $id, $subjects): void {
                $query->where(static fn (Builder $q): Builder => $q->where('subject_type', $morphType)->where('subject_id', $id))
                    ->orWhere(static fn (Builder $q): Builder => $q->where('actor_type', $morphType)->where('actor_id', $id));
                foreach ($subjects as $type => $ids) {
                    $query->orWhere(static fn (Builder $q): Builder => $q->where('subject_type', $type)->whereIn('subject_id', $ids));
                }
            })
            ->where(static fn (Builder $q): Builder => $q->whereNotNull('changes')->orWhereNotNull('ip_address'))
            ->update(['changes' => null, 'ip_address' => null]);

        $needles = self::needles($values);

        if ($needles === []) {
            return $scrubbed;
        }

        AuditLogEntry::query()->whereNotNull('changes')->chunkById(200, function (Collection $entries) use ($needles, &$scrubbed): void {
            foreach ($entries as $entry) {
                if (self::holdsValue($entry->changes, $needles)) {
                    $entry->forceFill(['changes' => null, 'ip_address' => null])->save();
                    $scrubbed++;
                }
            }
        });

        return $scrubbed;
    }

    /**
     * Wartości osoby do porównania z całymi wartościami: małymi literami, bez spacji na brzegach, bez zbyt krótkich.
     *
     * @param  list<string|null>  $values
     * @return list<string>
     */
    public static function needles(array $values): array
    {
        return array_values(array_unique(array_filter(
            array_map(static fn (?string $value): string => mb_strtolower(trim((string) $value)), $values),
            static fn (string $value): bool => mb_strlen($value) >= self::MIN_SCRUB_VALUE_LENGTH,
        )));
    }

    /**
     * Czy wartość (tekst, liczba albo tablica przeszukana do liści) ma całą wartość równą którejś z needles()
     * (bez względu na wielkość liter i spacje na brzegach). Nigdy nie porównuje fragmentu tekstu.
     *
     * @param  list<string>  $needles
     */
    public static function holdsValue(mixed $value, array $needles): bool
    {
        if ($needles === []) {
            return false;
        }

        if (is_array($value)) {
            foreach ($value as $item) {
                if (self::holdsValue($item, $needles)) {
                    return true;
                }
            }

            return false;
        }

        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            return false;
        }

        return in_array(mb_strtolower(trim((string) $value)), $needles, true);
    }
}
