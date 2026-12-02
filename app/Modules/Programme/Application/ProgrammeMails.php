<?php

declare(strict_types=1);

namespace App\Modules\Programme\Application;

use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Domain\ProfileStatus;
use App\Modules\Partners\Presentation\Support\PanelFormat;
use App\Modules\Partners\Presentation\Support\PanelText;
use App\Modules\Programme\Domain\MonthClosing;
use App\Modules\Programme\Domain\PartnerMonth;
use App\Modules\SharedKernel\Application\Settings;
use App\Modules\SharedKernel\Infrastructure\Mail\TemplateMail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

/**
 * E-maile programu (plik 02, rozdział 16): poziom na miesiąc, Miesiąc Ochronny i zestawienie prowizji po zamknięciu
 * miesiąca, komplet gabinetowy po wysyłce i ranking raz w tygodniu. Szablony robocze edytuje Biuro; wysyłka działa
 * dopiero po włączeniu w ustawieniach (treści czekają na Piotra).
 */
final class ProgrammeMails
{
    public function __construct(private readonly Settings $settings, private readonly ProgrammeRanking $ranking)
    {
    }

    public function enabled(): bool
    {
        return (bool) $this->settings->get('emaile_programu');
    }

    public function afterClosing(MonthClosing $closing): int
    {
        if (! $this->enabled()) {
            return 0;
        }
        $next = PartnerMonth::next($closing->month);

        $sent = 0;
        foreach ($closing->result as $row) {
            $partner = self::recipient((int) $row['partner_id']);
            if ($partner === null) {
                continue;
            }
            $level = MonthClosings::levelIn((int) $partner->getKey(), $next);
            $values = ['imie' => $partner->imie_nazwisko, 'identyfikator' => $partner->identifier, 'poziom' => self::levelName($level['level']), 'link' => self::link('/panel')];
            $this->queue($partner, 'poziom_na_miesiac', $values + ['miesiac' => self::monthName($next)]);
            if ($level['protected']) {
                $this->queue($partner, 'miesiac_ochronny', $values + ['miesiac' => self::monthName($next)]);
            }
            $commission = CommissionInvoices::payables((int) $partner->getKey())[$closing->month]['payable'] ?? 0;
            if ($commission > 0) {
                $this->queue($partner, 'zestawienie_prowizji', array_replace($values, [
                    'miesiac' => self::monthName($closing->month),
                    'kwota' => PanelFormat::money($commission),
                    'link' => self::link('/panel/zamowienia?miesiac=' . $closing->month),
                ]));
            }
            $sent++;
        }

        return $sent;
    }

    public function kitSent(Partner $partner): void
    {
        if ($this->enabled() && self::recipient((int) $partner->getKey()) !== null) {
            $this->queue($partner, 'komplet_gabinetowy', ['imie' => $partner->imie_nazwisko, 'identyfikator' => $partner->identifier, 'link' => self::link('/panel')]);
        }
    }

    // Ranking tygodniowy: raz w tygodniu (tydzień ISO), w wybranym dniu tygodnia, każdemu uczestnikowi rankingu.
    // Zajęcie tygodnia jest atomowe, więc harmonogram i ręczne uruchomienie polecenia nie wyślą go dwa razy.
    public function weeklyRanking(?CarbonImmutable $now = null): int
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone(MonthClosings::TIMEZONE);
        if (! $this->enabled() || $now->dayOfWeekIso !== (int) $this->settings->get('ranking_dzien')) {
            return 0;
        }
        if (! $this->settings->claim('ranking_wyslany', $now->format('o-\\WW'))) {
            return 0;
        }
        $month = $now->format('Y-m');
        $sent = 0;
        foreach ($this->ranking->table($month) as $row) {
            $partner = self::recipient($row['partner_id']);
            if ($partner === null) {
                continue;
            }
            $next = \App\Modules\Programme\Application\PartnerEarnings::nextLevel($row['level'], $row['points_tenths'], (int) \App\Modules\Programme\Domain\LedgerEntry::query()
                ->where('partner_id', $row['partner_id'])->where('month', $month)->sum('net_minor'));
            $this->queue($partner, 'ranking_tygodniowy', [
                'imie' => $partner->imie_nazwisko,
                'identyfikator' => $partner->identifier,
                'miejsce' => $row['place'],
                'punkty' => PanelFormat::points($row['points_tenths']),
                'punkty_rok' => PanelFormat::points($row['year_points_tenths']),
                'brakuje' => $next === null ? PanelText::get('zarobki.progi_spelnione') : self::missingText($next),
                'link' => self::link('/panel/ranking'),
            ]);
            $sent++;
        }

        return $sent;
    }

    /** @param array<string, string|int|null> $values */
    private function queue(Partner $partner, string $template, array $values): void
    {
        Mail::to($partner->email)->queue(new TemplateMail($template, $values, partnerId: (int) $partner->getKey()));
    }

    private static function recipient(int $partnerId): ?Partner
    {
        $partner = Partner::query()->find($partnerId);
        if ($partner === null || blank($partner->email) || $partner->excluded || $partner->profile_status === ProfileStatus::Zamkniety) {
            return null;
        }

        return $partner;
    }

    /** @param array{level: string, points_tenths: int, net_minor: int} $next */
    private static function missingText(array $next): string
    {
        $values = ['{poziom}' => self::levelName($next['level']), '{punkty}' => PanelFormat::points($next['points_tenths']), '{netto}' => PanelFormat::money($next['net_minor'])];
        $key = $next['points_tenths'] === 0 ? 'brakuje_tylko_netto' : ($next['net_minor'] > 0 ? 'brakuje_netto' : 'brakuje');

        return strtr((string) PanelText::all()['zarobki'][$key], $values);
    }

    public static function monthName(string $month): string
    {
        return PanelText::all()['zarobki']['miesiace'][substr($month, 5, 2)] . ' ' . substr($month, 0, 4);
    }

    private static function levelName(string $level): string
    {
        return (string) (PanelText::all()['poziom']['nazwy'][$level] ?? $level);
    }

    private static function link(string $path): string
    {
        return rtrim((string) config('app.url'), '/') . $path;
    }
}
