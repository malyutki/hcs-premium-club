<?php

declare(strict_types=1);

namespace App\Modules\Programme\Application;

use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\DiscountCodeKind;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Domain\ProfileStatus;
use App\Modules\Programme\Domain\LedgerEntry;
use App\Modules\SharedKernel\Application\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

// Kody założone w sklepie przed kontem HCDS (np. MIRELLA, ZDROWOMYSLE, PODSTAWYPODSTAW; plan etapu C, sekcja 3):
// rejestracja bez Partnera (zamówienia synchronizują się od razu) i późniejsze powiązanie z kontem.
final class ShopCodesWithoutAccount
{
    public function __construct(private readonly AuditLog $auditLog)
    {
    }

    public function register(string $code, Model|string $by, ?string $ip = null): DiscountCode
    {
        $code = mb_strtoupper(trim($code));
        if (preg_match('/^[A-Z0-9]{2,32}$/', $code) !== 1) {
            throw new InvalidArgumentException('Kod: od 2 do 32 znaków A-Z i 0-9.');
        }

        return DB::transaction(function () use ($code, $by, $ip): DiscountCode {
            if (DiscountCode::query()->where('code', $code)->exists()) {
                throw new InvalidArgumentException("Kod {$code} jest już w HCDS.");
            }
            $row = new DiscountCode(['code' => $code, 'kind' => DiscountCodeKind::Pierwszy, 'status' => DiscountCodeStatus::SklepBezKonta]);
            $row->forceFill(['shop_confirmed_at' => now()])->save();
            $this->auditLog->record($by, 'programme.shop_code_registered', $row, ['kod' => $code], $ip);

            return $row;
        });
    }

    // Powiązanie przenosi kod na konto (działający kod Partnera) i przypisuje mu wpisy księgi z zamówień na ten kod.
    public function link(string $code, Partner $partner, Model|string $by, ?string $ip = null): DiscountCode
    {
        return DB::transaction(function () use ($code, $partner, $by, $ip): DiscountCode {
            $row = DiscountCode::query()->where('code', mb_strtoupper(trim($code)))->lockForUpdate()->first();
            if ($row === null || $row->status !== DiscountCodeStatus::SklepBezKonta) {
                throw new InvalidArgumentException('To nie jest kod sklepu bez konta.');
            }
            $locked = Partner::query()->whereKey($partner->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->profile_status !== ProfileStatus::Zatwierdzony || $locked->excluded) {
                throw new InvalidArgumentException('Partner musi mieć zatwierdzony profil.');
            }
            if ($locked->activeCode() !== null || $locked->pendingCode() !== null) {
                throw new InvalidArgumentException('Partner ma już działający albo proponowany kod.');
            }
            $row->forceFill(['partner_id' => $locked->getKey(), 'status' => DiscountCodeStatus::Aktywny, 'approved_at' => now()])->save();
            $entries = LedgerEntry::query()->where('discount_code_id', $row->getKey())->whereNull('partner_id')->update(['partner_id' => $locked->getKey()]);
            $this->auditLog->record($by, 'programme.shop_code_linked', $row, ['kod' => $row->code, 'partner' => $locked->identifier, 'wpisy_ksiegi' => $entries], $ip);

            return $row;
        });
    }
}
