<?php

declare(strict_types=1);

namespace App\Modules\Partners\Application;

use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Partners\Domain\CodeVerdict;
use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\DiscountCodeKind;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\Partners\Domain\Partner;
use App\Modules\SharedKernel\Application\AuditLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

// Propozycja kodu dla pacjentów z Panelu (plan etapu B, 5.4). Bez działającego kodu: pierwszy kod; z działającym: prośba o zmianę.
// Czekającą propozycję (proponowany albo do_poprawy) Partner poprawia w tym samym wierszu, który wraca do Biura jako proponowany.
final class ProposeDiscountCode
{
    public const string CREATED = 'zapisano';

    public const string UPDATED = 'poprawiono';

    public const string CHANGE_REQUESTED = 'zmiana_zapisana';

    public function __construct(
        private readonly CodeAvailability $availability,
        private readonly AuditLog $auditLog,
    ) {
    }

    /** @return array{verdict: CodeVerdict, result: string|null} */
    public function handle(Partner $partner, string $input, ?string $ip): array
    {
        $beforeSaving = $this->availability->checkWithShop($input, $partner);
        if (! $beforeSaving->isFree()) {
            return ['verdict' => $beforeSaving, 'result' => null];
        }
        try {
            return DB::transaction(function () use ($partner, $input, $ip): array {
                // Blokada wiersza Partnera: dwa równoczesne wysłania nie tworzą dwóch propozycji.
                $locked = Partner::query()->whereKey($partner->getKey())->lockForUpdate()->firstOrFail();

                $verdict = $this->availability->check($input, $locked);
                if (! $verdict->isFree()) {
                    return ['verdict' => $verdict, 'result' => null];
                }

                $active = $locked->activeCode();
                $pending = $locked->pendingCode();

                // Kod zatwierdzony przez Biuro i zakładany w sklepie: tej propozycji Partner już nie poprawia.
                if ($pending !== null && OfficeTask::setupInProgress($pending)) {
                    return ['verdict' => CodeVerdict::rejected($verdict->code, CodeVerdict::IN_SETUP), 'result' => null];
                }

                if ($pending !== null) {
                    $before = ['code' => $pending->code, 'status' => $pending->status->value, 'office_reason' => $pending->office_reason];
                    $pending->forceFill(['code' => $verdict->code, 'status' => DiscountCodeStatus::Proponowany, 'office_reason' => null])->save();
                    $this->auditLog->record($locked, 'partner.code_updated', $pending, [
                        'kind' => $pending->kind->value,
                        'before' => $before,
                        'after' => ['code' => $pending->code, 'status' => $pending->status->value],
                    ], $ip);

                    return ['verdict' => $verdict, 'result' => self::UPDATED];
                }

                $kind = $active === null ? DiscountCodeKind::Pierwszy : DiscountCodeKind::Zmiana;
                $code = new DiscountCode(['code' => $verdict->code, 'kind' => $kind, 'status' => DiscountCodeStatus::Proponowany]);
                $locked->discountCodes()->save($code);
                $this->auditLog->record($locked, $kind === DiscountCodeKind::Pierwszy ? 'partner.code_proposed' : 'partner.code_change_requested', $code, array_filter([
                    'code' => $code->code,
                    'kind' => $kind->value,
                    'replaces' => $active?->code,
                ]), $ip);

                return ['verdict' => $verdict, 'result' => $kind === DiscountCodeKind::Pierwszy ? self::CREATED : self::CHANGE_REQUESTED];
            });
        } catch (UniqueConstraintViolationException) {
            // Ktoś zapisał ten sam kod między sprawdzeniem a zapisem: unikalny indeks rozstrzyga, Partner dostaje zwykły komunikat.
            return ['verdict' => CodeVerdict::rejected(CodeAvailability::normalize($input), CodeVerdict::TAKEN), 'result' => null];
        }
    }
}
