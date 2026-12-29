<?php

declare(strict_types=1);

namespace App\Modules\Office\Application;

use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeTaskType;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Partners\Application\CodeAvailability;
use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\DiscountCodeKind;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Domain\ProfileStatus;
use App\Modules\SharedKernel\Application\AuditLog;
use App\Modules\SharedKernel\Domain\ShopCodes;
use App\Modules\SharedKernel\Infrastructure\Mail\TemplateMail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

// Decyzje Biura o kodzie zniżkowym (plik 02, rozdział 4; plan etapu B, 5.4 i 5.5).
// Zatwierdzenie nie uruchamia kodu: tworzy zadanie "załóż kod w sklepie" (przy zmianie także "wyłącz stary kod"),
// a kod działa dopiero po odhaczeniu zadania (CompleteOfficeTask). Odesłanie do poprawy: e-mail "Popraw swój kod";
// po odhaczeniu któregokolwiek zadania zakładania albo po wysłaniu prośby do sklepu przez automat (kod jest albo może być
// w sklepie, a stary mógł z niego zniknąć) odesłać nie można.
final class DiscountCodeDecisions
{
    public const string APPROVED = 'zatwierdzono';

    public const string ALREADY_APPROVED = 'juz_zatwierdzony';

    public const string NOT_PENDING = 'nie_czeka';

    public const string UNVERIFIED = 'niepotwierdzony';

    public const string PROFILE_NOT_APPROVED = 'profil_niezatwierdzony';

    public const string TAKEN = 'zajety';

    public const string IN_SHOP = 'w_sklepie';

    public const string LOOKS_LIKE_IDENTIFIER = 'identyfikator';

    public const string SENT_BACK = 'odeslano';

    public const string SETUP_STARTED = 'zakladany';

    public function __construct(
        private readonly CodeAvailability $availability,
        private readonly ShopCodes $shopCodes,
        private readonly AuditLog $auditLog,
    ) {
    }

    public function approve(DiscountCode $code, OfficeUser $by, ?string $ip): string
    {
        try {
            return DB::transaction(function () use ($code, $by, $ip): string {
                // Partner przed kodem, jak przy zamykaniu konta i odhaczaniu zadań (OfficeTask::lockWithCodes).
                $partner = Partner::query()->whereKey(DiscountCode::query()->whereKey($code->getKey())->value('partner_id'))->lockForUpdate()->first();
                $locked = DiscountCode::query()->whereKey($code->getKey())->lockForUpdate()->firstOrFail();
                if ($locked->status !== DiscountCodeStatus::Proponowany || $partner === null || (int) $locked->partner_id !== (int) $partner->getKey()) {
                    return self::NOT_PENDING;
                }
                if (! $partner->hasVerifiedEmail()) {
                    return self::UNVERIFIED;
                }
                if ($partner->profile_status !== ProfileStatus::Zatwierdzony || $partner->excluded) {
                    return self::PROFILE_NOT_APPROVED;
                }
                if (OfficeTask::setupInProgress($locked)) {
                    return self::ALREADY_APPROVED;
                }

                // Ponowne sprawdzenie w transakcji: od propozycji mogły się zmienić lista kodów sklepu albo prefiks identyfikatora.
                $problem = $this->conflict($locked);
                if ($problem !== null) {
                    return $problem;
                }

                $setup = OfficeTask::createForShop(OfficeTaskType::ZalozKodWSklepie, $locked);

                $old = $locked->kind === DiscountCodeKind::Zmiana ? $partner->activeCode() : null;
                if ($old !== null && ! $old->is($locked)) {
                    $shutdown = OfficeTask::createForShop(OfficeTaskType::WylaczKodWSklepie, $old, [
                        'replacement_code_id' => $locked->getKey(),
                        'pair_task_id' => $setup->getKey(),
                    ]);
                    $setup->forceFill(['payload' => ['code' => $locked->code, 'pair_task_id' => $shutdown->getKey()]])->save();
                }

                $this->auditLog->record($by, 'office.code_approved', $locked, array_filter([
                    'kod' => $locked->code,
                    'rodzaj' => $locked->kind->value,
                    'zastepuje' => $old?->code,
                ]), $ip);

                return self::APPROVED;
            });
        } catch (UniqueConstraintViolationException) {
            return self::TAKEN;
        }
    }

    public function sendBack(DiscountCode $code, OfficeUser $by, string $reason, ?string $ip): string
    {
        return DB::transaction(function () use ($code, $by, $reason, $ip): string {
            $locked = DiscountCode::query()->whereKey($code->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== DiscountCodeStatus::Proponowany || $locked->partner_id === null) {
                return self::NOT_PENDING;
            }
            $partner = Partner::query()->whereKey($locked->partner_id)->firstOrFail();
            // Zadania pary blokujemy przed sprawdzeniem, żeby równoległe odhaczenie nie przeszło między sprawdzeniem a anulowaniem.
            OfficeTask::query()
                ->where('type', OfficeTaskType::ZalozKodWSklepie)
                ->where('subject_type', $locked->getMorphClass())
                ->where('subject_id', $locked->getKey())
                ->lockForUpdate()
                ->get();
            if (OfficeTask::setupStarted($locked)) {
                return self::SETUP_STARTED;
            }

            // Zatwierdzony, ale jeszcze niezałożony w sklepie kod też można odesłać: zadania znikają, stary kod działa dalej.
            ShutDownPartnerCodes::cancelSetup($locked, $by);
            // Następna propozycja w tym wierszu to inny kod w sklepie, więc dostaje nowy identyfikator.
            $locked->forceFill(['status' => DiscountCodeStatus::DoPoprawy, 'office_reason' => $reason, 'shop_reference' => (string) Str::uuid(), 'shop_managed_at' => null])->save();
            $this->auditLog->record($by, 'office.code_sent_back', $locked, ['kod' => $locked->code, 'powod' => $reason], $ip);

            Mail::to($partner->email)->queue(new TemplateMail('popraw_kod', [
                'imie' => $partner->imie_nazwisko,
                'kod' => $locked->code,
                'powod' => $reason,
                'link' => rtrim((string) config('app.url'), '/') . '/panel',
            ], partnerId: (int) $partner->getKey()));

            return self::SENT_BACK;
        });
    }

    private function conflict(DiscountCode $code): ?string
    {
        if (DiscountCode::query()->where('code', $code->code)->whereKeyNot($code->getKey())->exists()) {
            return self::TAKEN;
        }
        if ($this->availability->looksLikeIdentifier($code->code)) {
            return self::LOOKS_LIKE_IDENTIFIER;
        }
        if ($this->shopCodes->exists($code->code)) {
            return self::IN_SHOP;
        }

        return null;
    }
}
