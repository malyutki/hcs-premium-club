<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Http\Controllers;

use App\Modules\Office\Application\PersonData;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Office\Presentation\Support\OfficeText;
use App\Modules\Partners\Domain\Partner;
use App\Modules\SharedKernel\Application\AuditLog;
use App\Modules\SharedKernel\Domain\EmailAddress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

// Dane jednej osoby (plik 02, rozdział 17; plan etapu B, 5.8): eksport JSON i usunięcie po wpisaniu identyfikatora albo e-maila.
final class PersonDataController
{
    public function export(Request $request, Partner $partner, PersonData $personData, AuditLog $auditLog): Response
    {
        $user = self::user($request);
        $auditLog->record($user, 'office.person_exported', $partner, [], $request->ip());

        $name = 'dane-' . ($partner->identifier ?? 'partner-' . $partner->getKey()) . '-' . now()->timezone('Europe/Warsaw')->format('Y-m-d') . '.json';
        $json = (string) json_encode($personData->export($partner), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return new Response($json, 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, Partner $partner, PersonData $personData): RedirectResponse
    {
        $typed = is_string($request->input('potwierdzenie')) ? trim($request->input('potwierdzenie')) : '';
        $matches = $typed !== '' && (
            EmailAddress::normalize($typed) === $partner->email
            || ($partner->identifier !== null && mb_strtoupper($typed) === mb_strtoupper($partner->identifier))
        );
        if (! $matches) {
            return redirect('/biuro/partnerzy/' . $partner->getKey() . '#usuniecie')
                ->withErrors(['potwierdzenie' => OfficeText::get('dane.usun_blad')], 'usuniecie');
        }

        $label = $partner->identifier ?? '#' . $partner->getKey();
        $personData->delete($partner, self::user($request));

        return redirect('/biuro/partnerzy')->with('biuro_status', OfficeText::get('dane.usunieto', ['identyfikator' => $label]));
    }

    private static function user(Request $request): OfficeUser
    {
        $user = $request->user('office');
        assert($user instanceof OfficeUser);

        return $user;
    }
}
