<?php

declare(strict_types=1);

namespace App\Modules\Programme\Application;

use App\Modules\Office\Application\ProgramDocuments;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Programme\Domain\CommissionInvoice;
use App\Modules\Programme\Domain\PartnerMonth;
use App\Modules\SharedKernel\Application\AuditLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Faktury prowizyjne (plik 02, rozdział 7): Partner wgrywa fakturę za zamknięty miesiąc z dodatnią prowizją,
 * Biuro przyjmuje albo odsyła do poprawy i oznacza jako opłaconą. Przyjęcie dopisuje cashback miesiąca do salda.
 * Ujemna prowizja miesiąca (zwroty) przechodzi na kolejne miesiące i pomniejsza kwotę do faktury (plan etapu C,
 * sekcja 7; założenie do potwierdzenia przez Piotra).
 */
final class CommissionInvoices
{
    public const int MAX_KILOBYTES = 10 * 1024;

    public function __construct(private readonly AuditLog $auditLog)
    {
    }

    // Kwota do faktury za zamknięty miesiąc (prowizja pomniejszona o ujemne saldo wcześniejszych miesięcy, nie mniej niż 0);
    // null, gdy miesiąc nie jest zamknięty.
    public static function amountDue(Partner $partner, string $month): ?int
    {
        return self::payables((int) $partner->getKey())[$month]['payable'] ?? null;
    }

    /**
     * Rozliczenie kolejnych zamkniętych miesięcy Partnera: prowizja miesiąca, ujemne saldo przeniesione z wcześniejszych
     * miesięcy (0 albo mniej) i kwota do faktury.
     *
     * @return array<string, array{commission: int, carried: int, payable: int}>
     */
    public static function payables(int $partnerId): array
    {
        $carry = 0;
        $result = [];
        foreach (PartnerMonth::query()->where('partner_id', $partnerId)->whereNotNull('closed_at')->orderBy('month')->get(['month', 'commission_minor']) as $row) {
            $commission = (int) $row->commission_minor;
            $total = $carry + $commission;
            $result[$row->month] = ['commission' => $commission, 'carried' => $carry, 'payable' => max(0, $total)];
            $carry = min(0, $total);
        }

        return $result;
    }

    public static function billingComplete(Partner $partner): bool
    {
        $billing = $partner->billing;

        return $billing !== null && filled($billing->nip) && filled($billing->nazwa_firmy) && filled($billing->adres_faktury);
    }

    public static function of(Partner $partner, string $month): ?CommissionInvoice
    {
        return CommissionInvoice::query()->where('partner_id', $partner->getKey())->where('month', $month)->first();
    }

    public function upload(Partner $partner, string $month, string $sourcePath, string $originalName, ?string $ip = null): CommissionInvoice
    {
        $amount = self::amountDue($partner, $month);
        if ($amount === null || $amount <= 0) {
            throw new InvalidArgumentException('Fakturę wgrywa się za zamknięty miesiąc z prowizją do wypłaty.');
        }
        if (! self::billingComplete($partner)) {
            throw new InvalidArgumentException('Najpierw uzupełnij dane do rozliczeń.');
        }
        if (! ProgramDocuments::isPdf($sourcePath)) {
            throw new InvalidArgumentException('Plik nie jest dokumentem PDF.');
        }
        $disk = Storage::disk(CommissionInvoice::DISK);
        $path = $partner->getKey() . '/' . $month . '/' . Str::uuid()->toString() . '.pdf';
        $stream = fopen($sourcePath, 'rb');
        $disk->writeStream($path, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }

        try {
            [$invoice, $oldPath] = DB::transaction(function () use ($partner, $month, $amount, $path, $originalName, $ip): array {
                // Blokada rozliczenia miesiąca: dwa równoczesne pierwsze wgrania czekają na siebie zamiast łamać unikalność.
                $settled = PartnerMonth::query()->where('partner_id', $partner->getKey())->where('month', $month)->whereNotNull('closed_at')->lockForUpdate()->firstOrFail();
                $invoice = CommissionInvoice::query()->where('partner_month_id', $settled->getKey())->lockForUpdate()->first();
                if ($invoice !== null && ! $invoice->replaceable()) {
                    throw new InvalidArgumentException('Biuro przyjęło już fakturę za ten miesiąc.');
                }
                $oldPath = $invoice?->path;
                $invoice ??= new CommissionInvoice(['partner_id' => $partner->getKey(), 'partner_month_id' => $settled->getKey(), 'month' => $month]);
                $invoice->fill([
                    'amount_minor' => $amount,
                    'path' => $path,
                    'original_name' => ProgramDocuments::cleanName($originalName),
                    'status' => CommissionInvoice::UPLOADED,
                    'office_note' => null,
                    'uploaded_at' => now(),
                ])->save();
                $this->auditLog->record($partner, $oldPath === null ? 'partner.invoice_uploaded' : 'partner.invoice_replaced', $invoice, ['miesiac' => $month], $ip);

                return [$invoice, $oldPath];
            });
        } catch (\Throwable $exception) {
            $disk->delete($path);

            throw $exception;
        }
        if ($oldPath !== null) {
            $disk->delete($oldPath);
        }

        return $invoice;
    }

    /** @param string $revision wersja pliku, którą Biuro widziało (CommissionInvoice::revision); bez niej decyzja jest odrzucona */
    public function accept(CommissionInvoice $invoice, OfficeUser $by, string $revision, ?string $ip = null): void
    {
        $this->transition($invoice, [CommissionInvoice::UPLOADED], CommissionInvoice::ACCEPTED, $by, $ip, 'office.invoice_accepted', ['accepted_at' => now(), 'accepted_by' => $by->getKey()], $revision);
    }

    public function sendBack(CommissionInvoice $invoice, string $note, OfficeUser $by, string $revision, ?string $ip = null): void
    {
        $note = trim($note);
        if ($note === '' || mb_strlen($note) > 500) {
            throw new InvalidArgumentException('Wpisz, co Partner ma poprawić (najwyżej 500 znaków).');
        }
        $this->transition($invoice, [CommissionInvoice::UPLOADED], CommissionInvoice::SENT_BACK, $by, $ip, 'office.invoice_sent_back', ['office_note' => $note], $revision);
    }

    public function markPaid(CommissionInvoice $invoice, OfficeUser $by, ?string $ip = null): void
    {
        $this->transition($invoice, [CommissionInvoice::ACCEPTED], CommissionInvoice::PAID, $by, $ip, 'office.invoice_paid', ['paid_at' => now(), 'paid_by' => $by->getKey()]);
    }

    /**
     * @param list<string> $from
     * @param array<string, mixed> $fields
     */
    private function transition(CommissionInvoice $invoice, array $from, string $to, OfficeUser $by, ?string $ip, string $action, array $fields, ?string $revision = null): void
    {
        DB::transaction(function () use ($invoice, $from, $to, $by, $ip, $action, $fields, $revision): void {
            $locked = CommissionInvoice::query()->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, $from, true)) {
                throw new InvalidArgumentException('Stan faktury zmienił się w międzyczasie. Odśwież stronę.');
            }
            // Partner mógł podmienić plik po tym, jak Biuro go pobrało: decyzja dotyczy tylko oglądanej wersji
            // (null: oznaczenie opłaty, bez pliku do porównania).
            if ($revision === '') {
                throw new InvalidArgumentException('Odśwież stronę i sprawdź fakturę jeszcze raz.');
            }
            if ($revision !== null && ! hash_equals($locked->revision(), $revision)) {
                throw new InvalidArgumentException('Partner wgrał w międzyczasie nowy plik faktury. Pobierz go i sprawdź ponownie.');
            }
            $locked->forceFill(['status' => $to] + $fields)->save();
            // Bez treści uwagi (wolny tekst Biura): jest przy fakturze.
            $this->auditLog->record($by, $action, $locked, ['miesiac' => $locked->month], $ip);
        });
    }
}
