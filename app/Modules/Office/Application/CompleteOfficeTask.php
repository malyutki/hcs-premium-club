<?php

declare(strict_types=1);

namespace App\Modules\Office\Application;

use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeTaskType;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\Partners\Domain\Partner;
use App\Modules\SharedKernel\Application\AuditLog;
use App\Modules\SharedKernel\Infrastructure\Mail\TemplateMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use LogicException;

// Odhaczenie zadania Biura (kto i kiedy). "Załóż kod w sklepie" uruchamia kod: stan "aktywny", shop_confirmed_at,
// approved_at i e-mail "Twój kod działa". Przy zmianie kodu dopiero oba zadania (wyłącz stary, załóż nowy)
// kończą zmianę: stary kod "wylaczony", nowy "aktywny".
final class CompleteOfficeTask
{
    public const string DONE = 'wykonano';

    public const string CODE_ACTIVE = 'kod_dziala';

    public const string WAITING_FOR_PAIR = 'czeka_na_drugie';

    public const string ALREADY_DONE = 'juz_wykonane';

    public const string STALE = 'nieaktualne';

    // Zadanie prowadzi automat sklepu: Biuro może je najpierw przejąć ("Załatwiam ręcznie").
    public const string AUTOMATIC = 'automat';

    // "Wyłącz stary kod" dopiero po założeniu nowego: pacjent ma cały czas działający kod, a nowy, którego sklep nie przyjmie,
    // można jeszcze odesłać do poprawy.
    public const string NEW_CODE_FIRST = 'najpierw_nowy';

    public function __construct(private readonly AuditLog $auditLog)
    {
    }

    // $by puste: automat sklepu, po potwierdzeniu ze sklepu (RunShopCodeTasks). Tylko dla zadań "załóż" i "wyłącz kod".
    public function handle(OfficeTask $task, ?OfficeUser $by, ?string $ip): string
    {
        return DB::transaction(function () use ($task, $by, $ip): string {
            $locked = OfficeTask::lockWithCodes($task);
            if ($locked->isDone()) {
                return self::ALREADY_DONE;
            }
            if ($by !== null && $locked->isAutomatic()) {
                return self::AUTOMATIC;
            }

            $result = match ($locked->type) {
                OfficeTaskType::ZalozKodWSklepie, OfficeTaskType::WylaczKodWSklepie => $this->shopResult($locked),
                OfficeTaskType::ProsbaOUsuniecie, OfficeTaskType::NieznanaPozycja, OfficeTaskType::KompletGabinetowy, OfficeTaskType::KodNiezgodny => self::DONE,
                // Paczka cashback: odhaczenie oznacza wysyłkę (odrzucona paczka ma już anulowane zadanie).
                OfficeTaskType::PaczkaCashback => $by !== null && \App\Modules\Programme\Application\Cashback::markSent($locked, $by) ? self::DONE : self::ALREADY_DONE,
            };
            if (in_array($result, [self::ALREADY_DONE, self::STALE, self::NEW_CODE_FIRST], true)) {
                return $result;
            }

            $locked->forceFill(['done_at' => now(), 'done_by' => $by?->getKey(), 'done_by_system' => $by === null, 'shop_error' => null, 'shop_next_attempt_at' => null])->save();
            $this->auditLog->record($by ?? 'system', 'office.task_done', $locked, array_filter([
                'typ' => $locked->type->value,
                'kod' => $locked->payload['code'] ?? null,
            ]), $ip);

            if ($by === null && $locked->type === OfficeTaskType::WylaczKodWSklepie) {
                // Sklep prowadził ten kod, a nocne porównanie już go nie zobaczy (lista pomija wycofane): jak w CompareShopCodes
                // zamówienia pobierają się jeszcze raz od początku programu.
                DiscountCode::query()->whereKey($locked->subject_id)->whereNull('shop_managed_at')->update(['shop_managed_at' => now(), 'orders_synced_at' => null]);
            }
            if ($result === self::CODE_ACTIVE) {
                $this->activate($locked, $by, $ip);
            }
            if ($locked->type === OfficeTaskType::KompletGabinetowy && $locked->subject instanceof Partner) {
                // E-mail "Komplet gabinetowy w drodze" (plik 02, rozdział 16), gdy Biuro włączy e-maile programu.
                app(\App\Modules\Programme\Application\ProgrammeMails::class)->kitSent($locked->subject);
            }

            return $result;
        });
    }

    // Czy odhaczenie zadania sklepu niczego by już nie uruchomiło. Automat pyta o to przed wysłaniem prośby do sklepu,
    // przy zablokowanych wierszach (OfficeTask::lockWithCodes).
    public function isStale(OfficeTask $locked): bool
    {
        return $this->shopResult($locked) === self::STALE;
    }

    private function shopResult(OfficeTask $task): string
    {
        return $task->type === OfficeTaskType::ZalozKodWSklepie ? $this->codeCreatedInShop($task) : $this->codeRemovedFromShop($task);
    }

    // "Załóż kod w sklepie": kod nadal jest dokładnie tą propozycją, którą Biuro zatwierdziło. Przy zmianie kodu para
    // ("wyłącz stary") nie jest anulowana ani przejęta przez wyłączenie konta, a stary kod nadal działa w HCDS.
    private function codeCreatedInShop(OfficeTask $task): string
    {
        $new = $this->lockedCode($task);
        if (! $this->isApprovedProposal($new, $task)) {
            return self::STALE;
        }

        if (! isset($task->payload['pair_task_id'])) {
            return self::CODE_ACTIVE;
        }
        $pair = $this->pair($task);
        if ($pair === null || ! $this->isPairedShutdown($pair, $new)) {
            return self::STALE;
        }

        return $pair->isDone() ? self::CODE_ACTIVE : self::WAITING_FOR_PAIR;
    }

    // "Wyłącz kod w sklepie": samo wyłączenie (konto wyłączone) zawsze się udaje. Przy zmianie kodu sprawdzamy całą parę:
    // nowy kod nadal czeka jako zatwierdzona propozycja, a zadanie "załóż" nie jest anulowane.
    private function codeRemovedFromShop(OfficeTask $task): string
    {
        if (! isset($task->payload['replacement_code_id'])) {
            return self::DONE;
        }

        $setup = $this->pair($task);
        if ($setup === null || $setup->type !== OfficeTaskType::ZalozKodWSklepie || $setup->isCancelled()) {
            return self::STALE;
        }
        $new = $this->lockedCode($setup);
        if (! $this->isApprovedProposal($new, $setup) || $new->getKey() !== $task->payload['replacement_code_id'] || ! $this->isPairedShutdown($task, $new)) {
            return self::STALE;
        }

        return $setup->isDone() ? self::CODE_ACTIVE : self::NEW_CODE_FIRST;
    }

    /** @phpstan-assert-if-true DiscountCode $code */
    private function isApprovedProposal(?DiscountCode $code, OfficeTask $setup): bool
    {
        return $code !== null
            && $code->partner_id !== null
            && $code->status === DiscountCodeStatus::Proponowany
            && $code->code === ($setup->payload['code'] ?? null);
    }

    // Zadanie "wyłącz stary kod" należy do tej zmiany: nieanulowane, wskazuje nowy kod, a stary kod nadal działa w HCDS.
    private function isPairedShutdown(OfficeTask $shutdown, DiscountCode $new): bool
    {
        if ($shutdown->type !== OfficeTaskType::WylaczKodWSklepie || $shutdown->isCancelled() || ($shutdown->payload['replacement_code_id'] ?? null) !== $new->getKey()) {
            return false;
        }
        $old = $this->lockedCode($shutdown);

        return $old !== null && $old->status === DiscountCodeStatus::Aktywny && (int) $old->partner_id === (int) $new->partner_id;
    }

    // Uruchamia nowy kod (i wyłącza stary przy zmianie). $task to właśnie odhaczone zadanie z pary albo pojedyncze "załóż".
    // Stan sprawdziły codeCreatedInShop albo codeRemovedFromShop w tej samej transakcji, przy zablokowanych wierszach.
    private function activate(OfficeTask $task, ?OfficeUser $by, ?string $ip): void
    {
        $setup = $task->type === OfficeTaskType::ZalozKodWSklepie ? $task : $this->pair($task);
        $shutdown = $task->type === OfficeTaskType::WylaczKodWSklepie ? $task : $this->pair($task);
        $new = $setup === null ? null : $this->lockedCode($setup);
        if ($setup === null || ! $this->isApprovedProposal($new, $setup)) {
            throw new LogicException('Kod do uruchomienia nie jest zatwierdzoną propozycją.');
        }

        $now = now();
        $old = $shutdown !== null ? $this->lockedCode($shutdown) : null;
        if ($old !== null && $old->status === DiscountCodeStatus::Aktywny) {
            $old->forceFill(['status' => DiscountCodeStatus::Wylaczony, 'deactivated_at' => $now])->save();
        }

        $new->forceFill([
            'status' => DiscountCodeStatus::Aktywny,
            'shop_confirmed_at' => $now,
            'approved_at' => $now,
            'office_reason' => null,
            // Założony przez API sklep od razu prowadzi jako kod HCDS; założony ręcznie dopiero po przekazaniu (CompareShopCodes).
            'shop_managed_at' => $setup->shop_started_at !== null && $setup->done_by_system ? $now : $new->shop_managed_at,
        ])->save();
        $this->auditLog->record($by ?? 'system', 'office.code_activated', $new, array_filter(['kod' => $new->code, 'zastepuje' => $old?->code]), $ip);

        $partner = $new->partner_id === null ? null : Partner::query()->find($new->partner_id);
        // Osoba dodana przez Biuro, bez hasła do Panelu: e-mail kieruje do Panelu, więc wyprzedziłby zaproszenie. Kod zobaczy po wejściu.
        if ($partner === null || $partner->invitationPending()) {
            return;
        }
        Mail::to($partner->email)->queue(new TemplateMail('kod_dziala', [
            'imie' => $partner->imie_nazwisko,
            'kod' => $new->code,
            'identyfikator' => $partner->identifier,
            'link' => rtrim((string) config('app.url'), '/') . '/panel/rozliczenia',
        ], partnerId: (int) $partner->getKey()));
    }

    private function pair(OfficeTask $task): ?OfficeTask
    {
        $pairId = $task->payload['pair_task_id'] ?? null;

        return is_int($pairId) ? OfficeTask::query()->whereKey($pairId)->lockForUpdate()->first() : null;
    }

    private function lockedCode(OfficeTask $task): ?DiscountCode
    {
        if ($task->subject_type !== (new DiscountCode())->getMorphClass() || $task->subject_id === null) {
            return null;
        }

        return DiscountCode::query()->whereKey($task->subject_id)->lockForUpdate()->first();
    }
}
