<?php

declare(strict_types=1);

namespace App\Modules\Office\Application;

use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Partners\Application\CodeAvailability;
use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\DiscountCodeKind;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Domain\ProfileStatus;
use App\Modules\Programme\Application\ShopCodesWithoutAccount;
use App\Modules\SharedKernel\Application\AuditLog;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

// Kod przypisany Partnerowi przez Biuro. Kod ze sklepu bez konta zaczyna działać na koncie od razu (z zamówieniami),
// a nowy kod przechodzi tę samą drogę co propozycja Partnera zatwierdzona przez Biuro: zadanie dla sklepu,
// przy działającym kodzie także wyłączenie starego.
// Wynik to kod komunikatu z resources/content/biuro.php (kody.przypisanie).
final class AssignPartnerCode
{
    public const string LINKED = 'powiazany';

    public const string ASSIGNED = 'przypisany';

    public const string PENDING = 'czeka_propozycja';

    public const string HAS_CODE = 'ma_kod';

    public const string PROFILE_NOT_APPROVED = 'profil_niezatwierdzony';

    public const string OUTDATED = 'nieaktualne';

    public function __construct(
        private readonly CodeAvailability $availability,
        private readonly ShopCodesWithoutAccount $shopCodes,
        private readonly DiscountCodeDecisions $decisions,
        private readonly AuditLog $auditLog,
    ) {
    }

    // Powód, dla którego kodu nie da się przypisać; null, gdy można. Pyta sklep, więc nigdy wewnątrz transakcji.
    // Bez Partnera: sprawdzenie kodu przy dodawaniu nowej osoby.
    public function problem(string $input, ?Partner $partner = null): ?string
    {
        $state = $partner === null ? null : self::partnerProblem($partner);
        if ($state !== null) {
            return $state;
        }
        if (self::isWithoutAccount($input)) {
            return match (true) {
                $partner?->pendingCode() !== null => self::PENDING,
                $partner?->activeCode() !== null => self::HAS_CODE,
                default => null,
            };
        }

        return $this->availability->checkWithShop($input, $partner ?? new Partner())->reason;
    }

    public function handle(Partner $partner, string $input, OfficeUser $by, ?string $ip): string
    {
        $problem = $this->problem($input, $partner);
        if ($problem !== null) {
            return $problem;
        }

        if (self::isWithoutAccount($input)) {
            try {
                $this->shopCodes->link($input, $partner, $by, $ip);

                return self::LINKED;
            } catch (InvalidArgumentException|LockTimeoutException) {
                // Między sprawdzeniem a zapisem ktoś zmienił kod albo konto, albo trwa księgowanie zamówień.
                return self::OUTDATED;
            }
        }

        try {
            return DB::transaction(function () use ($partner, $input, $by, $ip): string {
                $locked = Partner::query()->whereKey($partner->getKey())->lockForUpdate()->firstOrFail();
                $problem = self::partnerProblem($locked);
                $verdict = $this->availability->check($input, $locked);
                if ($problem !== null || ! $verdict->isFree()) {
                    return $problem ?? (string) $verdict->reason;
                }

                $active = $locked->activeCode();
                // Kod odesłany do poprawy Biuro poprawia w tym samym wierszu, jak Partner w ProposeDiscountCode.
                $code = $locked->pendingCode() ?? new DiscountCode(['kind' => $active === null ? DiscountCodeKind::Pierwszy : DiscountCodeKind::Zmiana]);
                $corrected = $code->exists ? $code->code : null;
                $code->forceFill(['code' => $verdict->code, 'status' => DiscountCodeStatus::Proponowany, 'office_reason' => null]);
                $locked->discountCodes()->save($code);
                $this->auditLog->record($by, 'office.code_assigned', $code, array_filter([
                    'kod' => $code->code,
                    'rodzaj' => $code->kind->value,
                    'zastepuje' => $active?->code,
                    'poprzednio' => $corrected,
                ]), $ip);

                // Kod przypisany bez zatwierdzenia nie zostaje jako propozycja: wyjątek cofa zapis.
                $result = $this->decisions->approve($code, $by, $ip);
                if ($result !== DiscountCodeDecisions::APPROVED) {
                    throw new InvalidArgumentException($result);
                }

                return self::ASSIGNED;
            });
        } catch (UniqueConstraintViolationException|InvalidArgumentException) {
            return self::OUTDATED;
        }
    }

    public static function isWithoutAccount(string $input): bool
    {
        return DiscountCode::query()->where('code', CodeAvailability::normalize($input))->where('status', DiscountCodeStatus::SklepBezKonta)->exists();
    }

    // Propozycja czekająca na decyzję albo zakładana w sklepie blokuje przypisanie; odesłaną do poprawy można zastąpić.
    public static function partnerProblem(Partner $partner): ?string
    {
        return match (true) {
            $partner->profile_status !== ProfileStatus::Zatwierdzony || $partner->excluded => self::PROFILE_NOT_APPROVED,
            $partner->pendingCode()?->status === DiscountCodeStatus::Proponowany => self::PENDING,
            default => null,
        };
    }
}
