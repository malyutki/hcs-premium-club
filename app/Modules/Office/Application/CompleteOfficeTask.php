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

    public function __construct(private readonly AuditLog $auditLog)
    {
    }

    public function handle(OfficeTask $task, OfficeUser $by, ?string $ip): string
    {
        return DB::transaction(function () use ($task, $by, $ip): string {
            $locked = OfficeTask::query()->whereKey($task->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->isDone()) {
                return self::ALREADY_DONE;
            }

            $result = match ($locked->type) {
                OfficeTaskType::ZalozKodWSklepie => $this->codeCreatedInShop($locked),
                OfficeTaskType::WylaczKodWSklepie => $this->codeRemovedFromShop($locked),
                OfficeTaskType::ProsbaOUsuniecie, OfficeTaskType::NieznanaPozycja, OfficeTaskType::KompletGabinetowy => self::DONE,
                // Paczka cashback: odhaczenie oznacza wysyłkę (odrzucona paczka ma już anulowane zadanie).
                OfficeTaskType::PaczkaCashback => \App\Modules\Programme\Application\Cashback::markSent($locked, $by) ? self::DONE : self::ALREADY_DONE,
            };
            if ($result === self::ALREADY_DONE) {
                return $result;
            }
            if ($result === self::STALE) {
                return $result;
            }

            $locked->forceFill(['done_at' => now(), 'done_by' => $by->getKey()])->save();
            $this->auditLog->record($by, 'office.task_done', $locked, array_filter([
                'typ' => $locked->type->value,
                'kod' => $locked->payload['code'] ?? null,
            ]), $ip);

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

        return $setup->isDone() ? self::CODE_ACTIVE : self::WAITING_FOR_PAIR;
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
    private function activate(OfficeTask $task, OfficeUser $by, ?string $ip): void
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
        ])->save();
        $this->auditLog->record($by, 'office.code_activated', $new, array_filter(['kod' => $new->code, 'zastepuje' => $old?->code]), $ip);

        $partner = $new->partner_id === null ? null : Partner::query()->find($new->partner_id);
        if ($partner === null) {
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
