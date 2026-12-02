<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Http\Controllers;

use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Office\Presentation\Support\CsvDownload;
use App\Modules\Office\Presentation\Support\OfficeText;
use App\Modules\Programme\Application\Cashback;
use App\Modules\Programme\Application\CommissionInvoices;
use App\Modules\Programme\Application\MonthClosings;
use App\Modules\Programme\Domain\CashbackRequest;
use App\Modules\Programme\Domain\CommissionInvoice;
use App\Modules\Programme\Domain\MonthClosing;
use App\Modules\Programme\Domain\PartnerMonth;
use App\Modules\SharedKernel\Application\AuditLog;
use App\Modules\SharedKernel\Infrastructure\Csv\CsvDecimal;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Rozliczenia (plik 02, rozdział 15): prowizja i cashback zamkniętego miesiąca, stan faktur (przyjęta, opłacona),
// eksport CSV dla księgowości i paczki cashback. Każde działanie w dzienniku.
final class SettlementController
{
    public function index(Request $request): View
    {
        $months = MonthClosing::query()->where('status', MonthClosing::STATUS_APPLIED)->orderByDesc('month')->pluck('month')->all();
        $query = $request->query('miesiac');
        $month = is_string($query) && in_array($query, $months, true) ? $query : ($months[0] ?? null);

        return view('office::rozliczenia', [
            'months' => $months,
            'month' => $month,
            'rows' => $month === null ? collect() : self::rows($month),
            'requests' => CashbackRequest::query()->with('partner')
                ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [CashbackRequest::SUBMITTED])
                ->orderByDesc('id')->limit(50)->get(),
        ]);
    }

    public function download(CommissionInvoice $invoice): StreamedResponse
    {
        return Storage::disk(CommissionInvoice::DISK)->download($invoice->path, $invoice->original_name, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function accept(Request $request, CommissionInvoices $invoices, CommissionInvoice $invoice): RedirectResponse
    {
        return self::act($invoice, fn () => $invoices->accept($invoice, self::user($request), self::revision($request), $request->ip()), 'rozliczenia.przyjeta');
    }

    public function sendBack(Request $request, CommissionInvoices $invoices, CommissionInvoice $invoice): RedirectResponse
    {
        $note = trim((string) $request->input('uwaga', ''));
        if ($note === '' || mb_strlen($note) > 500) {
            return redirect(self::back($invoice))->withErrors(['uwaga' => OfficeText::get('rozliczenia.blad_uwaga')], 'faktura_' . $invoice->getKey());
        }

        return self::act($invoice, fn () => $invoices->sendBack($invoice, $note, self::user($request), self::revision($request), $request->ip()), 'rozliczenia.odeslana');
    }

    public function paid(Request $request, CommissionInvoices $invoices, CommissionInvoice $invoice): RedirectResponse
    {
        return self::act($invoice, fn () => $invoices->markPaid($invoice, self::user($request), $request->ip()), 'rozliczenia.oplacona');
    }

    public function rejectCashback(Request $request, Cashback $cashback, CashbackRequest $cashbackRequest): RedirectResponse
    {
        // Błąd przy paczce, której dotyczy (kotwica przewija do niej, baner nad tabelą byłby poza ekranem).
        $back = '/biuro/rozliczenia#cashback-' . $cashbackRequest->getKey();
        $bag = 'cashback_' . $cashbackRequest->getKey();
        $note = trim((string) $request->input('powod', ''));
        if ($note === '' || mb_strlen($note) > 500) {
            return redirect($back)->withErrors(['powod' => OfficeText::get('rozliczenia.blad_powod')], $bag);
        }
        try {
            $cashback->reject($cashbackRequest, $note, self::user($request), $request->ip());
        } catch (InvalidArgumentException $exception) {
            return redirect($back)->withErrors(['paczka' => $exception->getMessage()], $bag);
        }

        return redirect($back)->with('biuro_status', OfficeText::get('rozliczenia.cashback_odrzucony'));
    }

    // POST /biuro/rozliczenia/eksport: CSV zamkniętego miesiąca dla księgowości (dane do faktury to dane osobowe: w dzienniku).
    public function export(Request $request, AuditLog $auditLog): StreamedResponse|RedirectResponse
    {
        $month = (string) $request->input('miesiac', '');
        if (! MonthClosing::isClosed($month)) {
            return redirect('/biuro/rozliczenia')->with('biuro_error', OfficeText::get('rozliczenia.brak_miesiaca'));
        }
        $rows = self::rows($month);
        $auditLog->record(self::user($request), 'office.settlement_exported', null, ['miesiac' => $month, 'wiersze' => $rows->count()], $request->ip());
        $levels = OfficeText::all()['poziomy'];
        $statuses = OfficeText::all()['rozliczenia']['stany'];
        $money = static fn (?int $minor): CsvDecimal|string => $minor === null ? '' : CsvDecimal::fromInt($minor, 2);
        $date = static fn ($value): string => $value?->timezone(MonthClosings::TIMEZONE)->format('Y-m-d') ?? '';

        return CsvDownload::make('rozliczenia-' . $month, (static function () use ($rows, $month, $levels, $statuses, $money, $date): \Generator {
            yield ['Miesiąc', 'Identyfikator', 'Imię i nazwisko', 'NIP', 'Nazwa firmy', 'Adres do faktury', 'Poziom w miesiącu', 'Punkty', 'Netto zamówień (zł)',
                'Prowizja netto (zł)', 'Do faktury (zł)', 'Cashback (zł)', 'Faktura', 'Wgrana', 'Przyjęta', 'Opłacona'];
            foreach ($rows as $row) {
                $partner = $row->partner;
                $invoice = $row->getRelationValue('invoice');
                yield [
                    $month, $partner?->identifier, $partner?->imie_nazwisko, $partner?->billing?->nip, $partner?->billing?->nazwa_firmy, $partner?->billing?->adres_faktury,
                    $levels[$row->level] ?? $row->level, CsvDecimal::fromInt((int) $row->points_tenths, 1), $money($row->net_minor),
                    $money($row->commission_minor), $money((int) $row->getAttribute('payable_minor')), $money($row->cashback_minor),
                    $invoice !== null ? ($statuses[$invoice->status] ?? $invoice->status) : '', $date($invoice?->uploaded_at), $date($invoice?->accepted_at), $date($invoice?->paid_at),
                ];
            }
        })());
    }

    /** @return \Illuminate\Support\Collection<int, PartnerMonth> wiersze zamkniętego miesiąca z Partnerem i fakturą */
    private static function rows(string $month): \Illuminate\Support\Collection
    {
        $rows = PartnerMonth::query()->with('partner.billing')->where('month', $month)->whereNotNull('closed_at')
            ->orderByDesc('commission_minor')->orderBy('place')->get();
        // Faktura po rozliczeniu miesiąca (nie po partner_id: po usunięciu kont kilka wierszy ma partner_id = null).
        $invoices = CommissionInvoice::query()->whereIn('partner_month_id', $rows->modelKeys())->get()->keyBy('partner_month_id');
        foreach ($rows as $row) {
            $row->setRelation('invoice', $invoices->get($row->getKey()));
            // Kwota do faktury: z ujemnym saldem wcześniejszych miesięcy (konto usunięte: tylko ten miesiąc).
            $settled = $row->partner_id === null ? null : (CommissionInvoices::payables((int) $row->partner_id)[$month] ?? null);
            $row->setAttribute('payable_minor', $settled['payable'] ?? max(0, (int) $row->commission_minor));
            $row->setAttribute('carried_minor', $settled['carried'] ?? 0);
        }

        return $rows;
    }

    private static function act(CommissionInvoice $invoice, \Closure $action, string $message): RedirectResponse
    {
        try {
            $action();
        } catch (InvalidArgumentException $exception) {
            // Błąd w wierszu faktury: kotwica przewija do wiersza, więc baner nad tabelą byłby poza ekranem.
            return redirect(self::back($invoice))->withErrors(['faktura' => $exception->getMessage()], 'faktura_' . $invoice->getKey());
        }

        return redirect(self::back($invoice))->with('biuro_status', OfficeText::get($message));
    }

    private static function back(CommissionInvoice $invoice): string
    {
        return '/biuro/rozliczenia?miesiac=' . $invoice->month . '#faktura-' . $invoice->getKey();
    }

    // Wersja pliku z formularza ('' bez pola: decyzja odrzucona, Biuro odświeża stronę).
    private static function revision(Request $request): string
    {
        $value = $request->input('wersja');

        return is_string($value) ? mb_substr($value, 0, 64) : '';
    }

    private static function user(Request $request): OfficeUser
    {
        $user = $request->user('office');
        assert($user instanceof OfficeUser);

        return $user;
    }
}
