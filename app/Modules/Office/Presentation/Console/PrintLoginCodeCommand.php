<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Console;

use App\Modules\Office\Application\OfficeLogin;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\SharedKernel\Application\AuditLog;
use App\Modules\SharedKernel\Domain\EmailAddress;
use Illuminate\Console\Command;

// Awaryjny kod logowania do Biura, gdy poczta nie działa (plan etapu B, 5.6). Kod działa tak samo jak kod z e-maila:
// 10 minut, jeden raz, po poprawnym haśle w przeglądarce. Polecenie ma dostęp do serwera, więc pomija limit 3 kodów.
final class PrintLoginCodeCommand extends Command
{
    protected $signature = 'hcds:biuro-kod {email : Adres konta Biura}';

    protected $description = 'Wypisuje nowy kod logowania do Biura HCDS (gdy poczta nie działa).';

    public function handle(OfficeLogin $login, AuditLog $auditLog): int
    {
        $user = OfficeUser::query()->where('email', EmailAddress::normalize((string) $this->argument('email')))->first();
        if ($user === null) {
            $this->error('Nie ma konta Biura z tym adresem.');

            return self::FAILURE;
        }
        if ($user->isLocked()) {
            $this->error('Konto jest zablokowane po nieudanych próbach logowania. Spróbuj po ' . $user->locked_until?->timezone('Europe/Warsaw')->format('H:i') . '.');

            return self::FAILURE;
        }

        $code = (string) $login->issueCode($user, ignoreLimit: true);
        $auditLog->record('system', 'office.login_code_printed', $user);
        $this->line('Kod logowania: ' . $code);
        $this->line('Ważny ' . OfficeLogin::CODE_TTL_MINUTES . ' minut, działa jeden raz, po wpisaniu hasła na /biuro.');

        return self::SUCCESS;
    }
}
