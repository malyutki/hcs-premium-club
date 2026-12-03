<?php

declare(strict_types=1);

namespace App\Modules\Programme\Application;

use App\Modules\Knowledge\Domain\CatalogProduct;
use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeTaskType;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Domain\ProfileStatus;
use App\Modules\Programme\Domain\ClosingDecision;
use App\Modules\Programme\Domain\ClosingParticipant;
use App\Modules\Programme\Domain\LedgerEntry;
use App\Modules\Programme\Domain\Level;
use App\Modules\Programme\Domain\LevelChange;
use App\Modules\Programme\Domain\Money;
use App\Modules\Programme\Domain\MonthClosing;
use App\Modules\Programme\Domain\MonthClosingCalculator;
use App\Modules\Programme\Domain\PartnerMonth;
use App\Modules\SharedKernel\Application\AuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Zamknięcie miesiąca (plan etapu C, sekcja 5a). Podgląd liczy poziomy na kolejny miesiąc z wyników zamykanego;
 * zastosowanie zapisuje wyniki, prowizję i cashback miesiąca, poziomy kolejnego miesiąca, historię i zadania kompletów.
 * Miesiąc zamyka się raz; zastosowania nie da się cofnąć, korekty robi Biuro ręczną zmianą poziomu.
 */
final class MonthClosings
{
    public const string TIMEZONE = 'Europe/Warsaw';

    public function __construct(private readonly AuditLog $auditLog)
    {
    }

    public static function previousMonth(?CarbonImmutable $now = null): string
    {
        return ($now ?? CarbonImmutable::now())->setTimezone(self::TIMEZONE)->startOfMonth()->subMonth()->format('Y-m');
    }

    public static function currentMonth(?CarbonImmutable $now = null): string
    {
        return ($now ?? CarbonImmutable::now())->setTimezone(self::TIMEZONE)->format('Y-m');
    }

    // Poziom Partnera obowiązujący w miesiącu: z zamknięcia albo decyzji Biura, a bez wpisu Registered Partner.
    public static function levelIn(int $partnerId, string $month): array
    {
        $row = PartnerMonth::query()->where('partner_id', $partnerId)->where('month', $month)->first();

        return ['level' => Level::normalize($row?->level), 'protected' => (bool) $row?->protected];
    }

    /**
     * Uczestnicy zamknięcia: Partnerzy z identyfikatorem, bez zamkniętych i wykluczonych kont (plik 02, rozdział 8).
     *
     * @return list<ClosingParticipant>
     */
    public function participants(string $month): array
    {
        $partners = Partner::query()->whereNotNull('identifier')->where('excluded', false)
            ->where('profile_status', '!=', ProfileStatus::Zamkniety)->get();
        $sums = LedgerEntry::query()->where('month', $month)->whereNotNull('partner_id')
            ->groupBy('partner_id')
            ->selectRaw('partner_id, SUM(points_tenths) AS points, SUM(net_minor) AS net, SUM(d3_packages) AS d3')
            ->get()->keyBy('partner_id');
        $levels = PartnerMonth::query()->where('month', $month)->get()->keyBy('partner_id');

        return $partners->map(static function (Partner $partner) use ($sums, $levels): ClosingParticipant {
            $sum = $sums->get($partner->getKey());
            $row = $levels->get($partner->getKey());

            return new ClosingParticipant(
                (int) $partner->getKey(),
                (string) $partner->identifier,
                Level::normalize($row?->level),
                (bool) $row?->protected,
                (int) ($sum?->getAttribute('points') ?? 0),
                (int) ($sum?->getAttribute('net') ?? 0),
                (int) ($sum?->getAttribute('d3') ?? 0),
            );
        })->values()->all();
    }

    // Liczy (albo przelicza) podgląd zamknięcia; zastosowanego zamknięcia nie rusza.
    public function preview(string $month, ?CarbonImmutable $now = null): MonthClosing
    {
        self::assertClosable($month, $now);

        return DB::transaction(function () use ($month): MonthClosing {
            $closing = MonthClosing::query()->where('month', $month)->lockForUpdate()->first() ?? new MonthClosing(['month' => $month]);
            if ($closing->exists && $closing->isApplied()) {
                return $closing;
            }
            $this->refresh($closing);

            return $closing;
        });
    }

    // Wersja podglądu: Biuro potwierdza zastosowanie dokładnie tego wyniku, który widziało.
    public static function version(MonthClosing $closing): string
    {
        return sha1((string) json_encode([$closing->result, $closing->ties]));
    }

    private function refresh(MonthClosing $closing): void
    {
        $month = $closing->month;
        $participants = $this->participants($month);
        $result = MonthClosingCalculator::compute($participants, $closing->resolutions ?? []);
        $closing->fill([
            'status' => MonthClosing::STATUS_PREVIEW,
            'result' => self::serialize($participants, $result['decisions'], PartnerMonth::next($month)),
            'ties' => array_map(static fn (array $t): array => [
                'level' => $t['tie']->level,
                'partner_ids' => $t['tie']->partnerIds,
                'seats' => $t['tie']->seats,
                'key' => $t['tie']->key(),
                'resolved' => $t['resolved'],
            ], $result['ties']),
            'computed_at' => CarbonImmutable::now(),
        ])->save();
    }

    /** @param list<int> $order identyfikatory Partnerów w kolejności, którą wybrało Biuro */
    public function resolveTie(string $month, string $tieKey, array $order, OfficeUser $by, ?string $ip = null): MonthClosing
    {
        DB::transaction(function () use ($month, $tieKey, $order, $by, $ip): void {
            $closing = MonthClosing::query()->where('month', $month)->lockForUpdate()->firstOrFail();
            if ($closing->isApplied()) {
                throw new InvalidArgumentException('Ten miesiąc jest już zamknięty.');
            }
            $resolutions = $closing->resolutions ?? [];
            $resolutions[$tieKey] = array_values(array_map('intval', $order));
            $closing->forceFill(['resolutions' => $resolutions])->save();
            $this->auditLog->record($by, 'programme.closing_tie_resolved', $closing, ['miesiac' => $month, 'remis' => $tieKey, 'kolejnosc' => $resolutions[$tieKey]], $ip);
        });

        return $this->preview($month);
    }

    /**
     * @param string|null $expectedVersion wersja podglądu, który Biuro sprawdziło; gdy wynik się zmienił (np. nowe
     *                                     zamówienia z synchronizacji), zastosowanie jest odrzucane z nowym podglądem
     */
    public function apply(string $month, ?OfficeUser $by = null, ?string $ip = null, ?CarbonImmutable $now = null, ?string $expectedVersion = null): MonthClosing
    {
        $this->preview($month, $now);

        // Wspólna blokada z księgowaniem zamówień: w trakcie zamykania synchronizacja nie dopisuje wpisów.
        return LedgerLock::run(fn (): MonthClosing => DB::transaction(function () use ($month, $by, $ip, $expectedVersion): MonthClosing {
            $closing = MonthClosing::query()->where('month', $month)->lockForUpdate()->firstOrFail();
            if ($closing->isApplied()) {
                return $closing;
            }
            // Wynik liczony od nowa pod blokadą: te same dane trafiają do poziomów i do rozliczenia.
            $this->refresh($closing);
            if ($expectedVersion !== null && ! hash_equals(self::version($closing), $expectedVersion)) {
                throw new StaleClosingPreview('Podgląd zmienił się od chwili, gdy go otwarto (nowe zamówienia albo decyzje). Sprawdź go jeszcze raz.');
            }
            if ($closing->hasOpenTies()) {
                throw new InvalidArgumentException('Zamknięcie ma remisy do decyzji.');
            }
            $next = PartnerMonth::next($month);
            $current = self::currentMonth();
            $rates = CatalogProduct::query()->get()->keyBy('id');
            $now = CarbonImmutable::now();
            foreach ($closing->result as $row) {
                $partnerId = (int) $row['partner_id'];
                $levelInMonth = Level::normalize($row['level_before']);
                [$commission, $cashback] = $this->settlement($partnerId, $month, $levelInMonth, $rates);
                PartnerMonth::query()->updateOrCreate(['partner_id' => $partnerId, 'month' => $month], [
                    'level' => $levelInMonth,
                    'protected' => (bool) $row['protected_before'],
                    'level_source' => PartnerMonth::query()->where('partner_id', $partnerId)->where('month', $month)->value('level_source') ?? PartnerMonth::SOURCE_CLOSING,
                    'points_tenths' => $row['points_tenths'],
                    'net_minor' => $row['net_minor'],
                    'd3_packages' => $row['d3_packages'],
                    'place' => $row['place'],
                    'commission_minor' => $commission,
                    'cashback_minor' => $cashback,
                    'closed_at' => $now,
                ]);
                $this->setLevel($partnerId, $next, (string) $row['level'], (bool) $row['protected'], PartnerMonth::SOURCE_CLOSING, self::reasonText((string) $row['reason']), null, $current);
                $this->kitTaskIfDue($partnerId, $next);
            }
            $closing->forceFill(['status' => MonthClosing::STATUS_APPLIED, 'applied_at' => $now, 'applied_by' => $by?->getKey()])->save();
            foreach ($closing->result as $row) {
                self::refreshLevelCopy((int) $row['partner_id']);
            }
            $this->auditLog->record($by ?? 'system', 'programme.month_closed', $closing, ['miesiac' => $month, 'uczestnicy' => count($closing->result)], $ip);
            // E-maile o poziomie, Miesiącu Ochronnym i prowizji (wysyłka po zatwierdzeniu transakcji, gdy włączona).
            app(ProgrammeMails::class)->afterClosing($closing);

            return $closing;
        }));
    }

    // partners.level to tylko kopia poziomu bieżącego miesiąca (plan, uwaga M7); odświeżana po każdej zmianie poziomów.
    public static function refreshLevelCopy(int $partnerId): void
    {
        Partner::query()->whereKey($partnerId)->update(['level' => self::levelIn($partnerId, self::currentMonth())['level']]);
    }

    // Ręczna zmiana poziomu przez Biuro z obowiązkowym powodem (plik 02, rozdział 6).
    public function changeLevel(Partner $partner, string $month, string $level, string $reason, OfficeUser $by, ?string $ip = null): void
    {
        if (! in_array($level, Level::ORDER, true) || trim($reason) === '') {
            throw new InvalidArgumentException('Wybierz poziom i wpisz powód.');
        }
        DB::transaction(function () use ($partner, $month, $level, $reason, $by, $ip): void {
            $this->setLevel((int) $partner->getKey(), $month, $level, false, PartnerMonth::SOURCE_OFFICE, trim($reason), $by, self::currentMonth());
            self::refreshLevelCopy((int) $partner->getKey());
            $this->auditLog->record($by, 'programme.level_changed', $partner, ['miesiac' => $month, 'poziom' => $level, 'powod' => trim($reason)], $ip);
        });
    }

    /**
     * Prowizja i cashback miesiąca według poziomu w tym miesiącu, z zaokrągleniem na wpis księgi. Cashback liczy się
     * od prowizji z podstawy bez shotów kupionych pojedynczo (plik 02, rozdział 7).
     *
     * @param \Illuminate\Support\Collection<int|string, CatalogProduct> $products
     * @return array{0: int, 1: int}
     */
    private function settlement(int $partnerId, string $month, string $level, \Illuminate\Support\Collection $products): array
    {
        $commission = 0;
        // Podstawa cashbacku według poziomu miesiąca opłacenia (PLAN 5a.9): zwrot zamówienia z innego miesiąca cofa
        // cashback po procencie tamtego poziomu, nie poziomu miesiąca zamknięcia.
        $eligible = [];
        $levels = [$month => $level];
        foreach (LedgerEntry::query()->where('partner_id', $partnerId)->where('month', $month)->get() as $entry) {
            // Stawka z poziomu w miesiącu opłacenia zamówienia (plik 02, rozdział 7): zwrot cofa po stawce naliczenia,
            // a zamówienie zaksięgowane po zamknięciu liczy się po stawce swojego miesiąca.
            $rateMonth = $entry->rateMonth();
            $levels[$rateMonth] ??= self::levelIn($partnerId, $rateMonth)['level'];
            $rate = $entry->rateBp($levels[$rateMonth], $products->get($entry->product_id));
            $commission += Money::percentOf($entry->net_minor, $rate);
            $eligible[$levels[$rateMonth]] = ($eligible[$levels[$rateMonth]] ?? 0) + Money::percentOf($entry->cashback_eligible_net_minor, $rate);
        }
        $cashback = 0;
        foreach ($eligible as $entryLevel => $base) {
            $cashback += Money::percentOf($base, Level::CASHBACK_BP[$entryLevel]);
        }

        return [$commission, $cashback];
    }

    private function setLevel(int $partnerId, string $month, string $level, bool $protected, string $source, string $reason, ?OfficeUser $by, string $currentMonth): void
    {
        $row = PartnerMonth::query()->where('partner_id', $partnerId)->where('month', $month)->lockForUpdate()->first();
        // Decyzji Biura dla tego miesiąca zamknięcie nie nadpisuje.
        if ($row !== null && $row->level_source === PartnerMonth::SOURCE_OFFICE && $source === PartnerMonth::SOURCE_CLOSING) {
            return;
        }
        $previous = $row?->level ?? self::levelIn($partnerId, PartnerMonth::previous($month))['level'];
        $row ??= new PartnerMonth(['partner_id' => $partnerId, 'month' => $month]);
        $row->fill(['level' => $level, 'protected' => $protected, 'level_source' => $source])->save();
        if ($previous !== $level || $protected) {
            LevelChange::query()->create([
                'partner_id' => $partnerId,
                'month' => $month,
                'from_level' => $previous,
                'to_level' => $level,
                'protected' => $protected,
                'source' => $source,
                'reason' => $reason,
                'actor_id' => $by?->getKey(),
            ]);
        }
    }

    // Trzeci miesiąc z rzędu powyżej Registered Partner: jednorazowe zadanie "wyślij komplet gabinetowy" (T17).
    private function kitTaskIfDue(int $partnerId, string $month): void
    {
        $months = [$month, PartnerMonth::previous($month), PartnerMonth::previous(PartnerMonth::previous($month))];
        foreach ($months as $m) {
            if (self::levelIn($partnerId, $m)['level'] === Level::REGISTERED) {
                return;
            }
        }
        $partner = Partner::query()->find($partnerId);
        if ($partner === null || OfficeTask::query()->where('type', OfficeTaskType::KompletGabinetowy)
            ->where('subject_type', $partner->getMorphClass())->where('subject_id', $partnerId)->exists()) {
            return;
        }
        $task = new OfficeTask(['type' => OfficeTaskType::KompletGabinetowy, 'payload' => ['code' => (string) $partner->identifier, 'miesiac' => $month]]);
        $task->subject()->associate($partner);
        $task->save();
    }

    /**
     * @param list<ClosingParticipant> $participants
     * @param array<int, ClosingDecision> $decisions
     * @return list<array<string, mixed>>
     */
    private static function serialize(array $participants, array $decisions, string $nextMonth): array
    {
        // Decyzja Biura na kolejny miesiąc ma pierwszeństwo przed wynikiem zamknięcia; podgląd ją pokazuje.
        $overrides = PartnerMonth::query()->where('month', $nextMonth)->where('level_source', PartnerMonth::SOURCE_OFFICE)->pluck('level', 'partner_id');
        $rows = [];
        foreach ($participants as $p) {
            $d = $decisions[$p->partnerId];
            $rows[] = [
                'partner_id' => $p->partnerId,
                'identifier' => $p->identifier,
                'level_before' => $p->level,
                'protected_before' => $p->protected,
                'points_tenths' => $p->pointsTenths,
                'net_minor' => $p->netMinor,
                'd3_packages' => $p->d3Packages,
                'place' => $d->place,
                'level' => $d->level,
                'protected' => $d->protected,
                'reason' => $d->reason,
                'office_level' => $overrides->get($p->partnerId),
            ];
        }
        usort($rows, static fn (array $a, array $b): int => [$a['place'], $a['identifier']] <=> [$b['place'], $b['identifier']]);

        return $rows;
    }

    private static function reasonText(string $reason): string
    {
        return match ($reason) {
            'miesiac_ochronny' => 'Zamknięcie miesiąca: Miesiąc Ochronny',
            'limit_elite' => 'Zamknięcie miesiąca: próg Elite Authority, poza limitem 5 miejsc',
            'limit_clinical' => 'Zamknięcie miesiąca: próg Clinical Expert, poza limitem 25 miejsc',
            'brak_progu' => 'Zamknięcie miesiąca: bez progu Active Specialist',
            default => 'Zamknięcie miesiąca: wynik miesiąca',
        };
    }

    private static function assertClosable(string $month, ?CarbonImmutable $now): void
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1) {
            throw new InvalidArgumentException('Miesiąc w formacie RRRR-MM.');
        }
        if ($month >= self::currentMonth($now)) {
            throw new InvalidArgumentException('Zamknąć można tylko miesiąc, który się skończył.');
        }
        // Poziomy miesiąca pochodzą z zamknięcia poprzedniego, więc miesiące zamyka się po kolei od startu programu.
        $first = CarbonImmutable::parse((string) config('hcds.program_start'))->setTimezone(self::TIMEZONE)->format('Y-m');
        $previous = PartnerMonth::previous($month);
        if ($month < $first) {
            throw new InvalidArgumentException("Program działa od {$first}: wcześniejszych miesięcy się nie zamyka.");
        }
        if ($previous >= $first && ! MonthClosing::isClosed($previous)) {
            throw new InvalidArgumentException("Najpierw trzeba zamknąć miesiąc {$previous}.");
        }
    }
}
