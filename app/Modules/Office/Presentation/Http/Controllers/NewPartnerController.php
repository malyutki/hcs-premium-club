<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Http\Controllers;

use App\Modules\Office\Application\AddPartner;
use App\Modules\Office\Application\AssignPartnerCode;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Office\Presentation\Support\OfficeText;
use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Presentation\Http\PanelRules;
use App\Modules\SharedKernel\Domain\EmailAddress;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;

// Partner dodany przez Biuro, od razu z kodem albo bez. Reguły pól jak w rejestracji na stronie, tylko link do profilu jest opcjonalny.
final class NewPartnerController
{
    private const string PATH = '/biuro/partnerzy/nowy';

    private const array FIELDS = ['imie', 'nazwisko', 'email', 'zawod', 'profil_url', 'telefon', 'kod'];

    // GET /biuro/partnerzy/nowy: ?kod=... wpisuje kod wybrany w zakładce Kody.
    public function create(Request $request): View
    {
        $code = $request->query('kod');

        return view('office::partners.new', [
            'code' => is_string($code) ? mb_substr($code, 0, 32) : '',
            'shopCodes' => DiscountCode::query()->where('status', DiscountCodeStatus::SklepBezKonta)->orderBy('code')->pluck('code'),
        ]);
    }

    public function store(Request $request, AddPartner $addPartner, AssignPartnerCode $codes): RedirectResponse
    {
        $validator = Validator::make($request->only(...self::FIELDS), [
            // Razem ze spacją mieszczą się w partners.imie_nazwisko (255).
            'imie' => ['required', 'string', 'max:120'],
            'nazwisko' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'max:255', 'regex:' . EmailAddress::FORM_PATTERN, 'email:rfc'],
            'zawod' => ['required', 'string', Rule::in(Partner::PROFESSIONS)],
            'profil_url' => ['nullable', 'string', 'max:2048', PanelRules::httpUrl()],
            'telefon' => ['nullable', 'string', 'max:32'],
            'kod' => ['nullable', 'string', 'max:32'],
        ], ProfileController::messages() + ['email' => OfficeText::get('bledy.email'), 'regex' => OfficeText::get('bledy.email'), 'in' => OfficeText::get('bledy.required')]);

        $code = is_string($request->input('kod')) ? trim($request->input('kod')) : '';
        $validator->after(static function ($validator) use ($request, $code, $codes): void {
            $email = $request->input('email');
            if (! $validator->errors()->has('email') && Partner::query()->where('email', EmailAddress::normalize((string) $email))->exists()) {
                $validator->errors()->add('email', OfficeText::get('nowy_partner.jest_juz'));
            }
            if ($code === '' || $validator->errors()->has('kod')) {
                return;
            }
            if ($request->input('potwierdzenie') !== '1') {
                $validator->errors()->add('potwierdzenie', OfficeText::get('bledy.potwierdzenie'));
            }
            // Zły kod zatrzymuje formularz, zanim powstanie konto. Sklep pytamy dopiero przy poprawnych pozostałych polach.
            $problem = $validator->errors()->isEmpty() ? $codes->problem($code) : null;
            if ($problem !== null) {
                $validator->errors()->add('kod', DiscountCodeController::assignText($problem, $code));
            }
        });
        if ($validator->fails()) {
            return redirect(self::PATH)->withErrors($validator, 'nowy')->withInput($request->only('potwierdzenie', ...self::FIELDS));
        }

        $user = $request->user('office');
        assert($user instanceof OfficeUser);
        try {
            $data = $validator->validated();
            $partner = $addPartner->handle(['imie_nazwisko' => trim($data['imie']) . ' ' . trim($data['nazwisko'])] + $data, $user, $request->ip());
        } catch (RuntimeException $exception) {
            report($exception);

            return redirect(self::PATH)->with('biuro_error', OfficeText::get('nowy_partner.nie_udalo'))->withInput($request->only('potwierdzenie', ...self::FIELDS));
        }
        if ($partner === null) {
            return redirect(self::PATH)->withErrors(['email' => OfficeText::get('nowy_partner.jest_juz')], 'nowy')->withInput($request->only('potwierdzenie', ...self::FIELDS));
        }

        $status = OfficeText::get('nowy_partner.dodano', ['imie' => $partner->imie_nazwisko, 'identyfikator' => $partner->identifier]);
        $response = redirect('/biuro/partnerzy/' . $partner->getKey());
        if ($code === '') {
            return $response->with('biuro_status', $status);
        }

        $result = $codes->handle($partner, $code, $user, $request->ip());
        $text = DiscountCodeController::assignText($result, $code);

        return DiscountCodeController::assigned($result)
            ? $response->with('biuro_status', $status . ' ' . $text)
            : $response->with('biuro_status', $status)->with('biuro_error', OfficeText::get('nowy_partner.bez_kodu') . ' ' . $text);
    }
}
