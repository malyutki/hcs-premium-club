<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Http\Controllers;

use App\Modules\Academy\Domain\AcademyWaitlistEntry;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Office\Presentation\Support\CsvDownload;
use App\Modules\SharedKernel\Application\AuditLog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Lista oczekujących Akademii (plik 02, rozdział 15; plik 03): e-mail, miasto, data, źródło; eksport CSV zapisany w dzienniku.
final class WaitlistController
{
    private const int PER_PAGE = 100;

    public function index(): View
    {
        return view('office::waitlist', [
            'entries' => AcademyWaitlistEntry::query()->latest('created_at')->latest('id')->paginate(self::PER_PAGE),
        ]);
    }

    public function export(Request $request, AuditLog $auditLog): StreamedResponse
    {
        $user = $request->user('office');
        assert($user instanceof OfficeUser);
        $auditLog->record($user, 'office.waitlist_exported', null, ['wiersze' => AcademyWaitlistEntry::query()->count()], $request->ip());

        return CsvDownload::make('lista-akademii', (static function (): \Generator {
            yield ['E-mail', 'Miasto', 'Data zapisu', 'Wersja informacji', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content'];
            foreach (AcademyWaitlistEntry::query()->lazyById(200) as $entry) {
                yield [
                    $entry->email, $entry->miasto, $entry->created_at?->timezone('Europe/Warsaw'), $entry->consent_text_version,
                    $entry->utm_source, $entry->utm_medium, $entry->utm_campaign, $entry->utm_content,
                ];
            }
        })());
    }
}
