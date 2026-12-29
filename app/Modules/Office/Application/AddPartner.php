<?php

declare(strict_types=1);

namespace App\Modules\Office\Application;

use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Partners\Domain\Partner;
use App\Modules\SharedKernel\Application\AuditLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

// Partner dodany przez Biuro: profil od razu zatwierdzony, z identyfikatorem. Hasło jest losowe i nikt go nie zna,
// a zgód nie zapisujemy: jedno i drugie ustawia sama osoba z linku zaproszenia (PartnerInvitation).
final class AddPartner
{
    public function __construct(
        private readonly ProfileDecisions $profiles,
        private readonly AuditLog $auditLog,
    ) {
    }

    /**
     * @param  array{imie_nazwisko: string, email: string, zawod: string, profil_url?: string|null, telefon?: string|null}  $data  dane po walidacji
     * @return Partner|null  null, gdy konto z tym adresem już jest
     */
    public function handle(array $data, OfficeUser $by, ?string $ip): ?Partner
    {
        try {
            return DB::transaction(function () use ($data, $by, $ip): Partner {
                $partner = new Partner([
                    'imie_nazwisko' => trim($data['imie_nazwisko']),
                    'email' => $data['email'],
                    'password' => Str::random(40),
                    'zawod' => $data['zawod'],
                    'profil_url' => isset($data['profil_url']) ? trim($data['profil_url']) : null,
                    'telefon' => $data['telefon'] ?? null,
                ]);
                $partner->forceFill(['invited_at' => now()])->save();
                $this->auditLog->record($by, 'office.partner_added', $partner, [], $ip);

                // Konto bez identyfikatora nie zostaje: nieudane zatwierdzenie cofa całość.
                $result = $this->profiles->approve($partner, $by, $ip);
                if ($result !== ProfileDecisions::APPROVED) {
                    throw new RuntimeException('Nie udało się zatwierdzić profilu dodanego przez Biuro: ' . $result);
                }

                return $partner->fresh() ?? $partner;
            });
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }
}
