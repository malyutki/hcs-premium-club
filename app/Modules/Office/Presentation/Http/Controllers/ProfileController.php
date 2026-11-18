<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Http\Controllers;

use App\Modules\Office\Application\ProfileDecisions;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Office\Presentation\Support\OfficeRedirect;
use App\Modules\Office\Presentation\Support\OfficeText;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Domain\ProfileStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

// Kolejka profili i decyzje o profilu (plik 02, rozdział 4 i 15; plan etapu B, 5.5).
final class ProfileController
{
    private const int MAX_TEXT = 2000;

    // GET /biuro/profile: profile "nowy" i "dopytanie", najstarsze na górze.
    public function queue(): View
    {
        $partners = Partner::query()
            ->whereIn('profile_status', [ProfileStatus::Nowy, ProfileStatus::Dopytanie])
            ->with('discountCodes')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        return view('office::queue', ['partners' => $partners]);
    }

    public function approve(Request $request, Partner $partner, ProfileDecisions $decisions): RedirectResponse
    {
        return $this->done($request, $partner, $decisions->approve($partner, self::user($request), $request->ip()));
    }

    public function reject(Request $request, Partner $partner, ProfileDecisions $decisions): RedirectResponse
    {
        $reason = $this->requiredText($request, 'powod', 'odrzuc');
        if ($reason instanceof RedirectResponse) {
            return $reason;
        }

        return $this->done($request, $partner, $decisions->reject($partner, self::user($request), $reason, $request->ip()));
    }

    public function ask(Request $request, Partner $partner, ProfileDecisions $decisions): RedirectResponse
    {
        $message = $this->requiredText($request, 'wiadomosc', 'dopytaj');
        if ($message instanceof RedirectResponse) {
            return $message;
        }

        return $this->done($request, $partner, $decisions->ask($partner, self::user($request), $message, $request->ip()));
    }

    public function note(Request $request, Partner $partner, ProfileDecisions $decisions): RedirectResponse
    {
        $validator = Validator::make($request->only('notatka'), ['notatka' => ['nullable', 'string', 'max:' . self::MAX_TEXT]], self::messages());
        if ($validator->fails()) {
            return OfficeRedirect::back($request, self::fallback($partner))->withErrors($validator, 'notatka_' . $partner->getKey())->withInput();
        }

        return $this->done($request, $partner, $decisions->note($partner, self::user($request), $validator->validated()['notatka'] ?? null, $request->ip()));
    }

    public function exclusion(Request $request, Partner $partner, ProfileDecisions $decisions): RedirectResponse
    {
        return $this->done($request, $partner, $decisions->setExclusion($partner, self::user($request), $request->boolean('wykluczenie'), $request->ip()));
    }

    public function close(Request $request, Partner $partner, ProfileDecisions $decisions): RedirectResponse
    {
        if (! $request->boolean('potwierdzenie')) {
            return OfficeRedirect::back($request, self::fallback($partner))
                ->withErrors(['potwierdzenie' => OfficeText::get('bledy.potwierdzenie')], 'zamknij_' . $partner->getKey());
        }

        return $this->done($request, $partner, $decisions->close($partner, self::user($request), $request->ip()));
    }

    private function requiredText(Request $request, string $field, string $bag): string|RedirectResponse
    {
        $partner = $request->route('partner');
        assert($partner instanceof Partner);
        $validator = Validator::make($request->only($field), [$field => ['required', 'string', 'max:' . self::MAX_TEXT]], self::messages());
        if ($validator->fails()) {
            return OfficeRedirect::back($request, self::fallback($partner))->withErrors($validator, $bag . '_' . $partner->getKey())->withInput();
        }

        return trim((string) $validator->validated()[$field]);
    }

    private function done(Request $request, Partner $partner, string $result): RedirectResponse
    {
        $ok = in_array($result, [
            ProfileDecisions::APPROVED, ProfileDecisions::REJECTED, ProfileDecisions::ASKED, ProfileDecisions::NOTE_SAVED,
            ProfileDecisions::EXCLUDED, ProfileDecisions::INCLUDED, ProfileDecisions::CLOSED,
        ], true);
        $fresh = $partner->fresh();

        return OfficeRedirect::back($request, self::fallback($partner))->with(
            $ok ? 'biuro_status' : 'biuro_error',
            OfficeText::get('profil.wyniki.' . $result, ['imie' => $fresh?->imie_nazwisko, 'identyfikator' => $fresh?->identifier]),
        );
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'required' => OfficeText::get('bledy.required'),
            'string' => OfficeText::get('bledy.required'),
            'max' => OfficeText::get('bledy.za_dlugie'),
        ];
    }

    private static function fallback(Partner $partner): string
    {
        return '/biuro/partnerzy/' . $partner->getKey();
    }

    private static function user(Request $request): OfficeUser
    {
        $user = $request->user('office');
        assert($user instanceof OfficeUser);

        return $user;
    }
}
