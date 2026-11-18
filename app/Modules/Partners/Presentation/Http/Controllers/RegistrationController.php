<?php

declare(strict_types=1);

namespace App\Modules\Partners\Presentation\Http\Controllers;

use App\Modules\Partners\Application\RegisterPartner;
use App\Modules\Partners\Domain\Partner;
use App\Modules\SharedKernel\Domain\EmailAddress;
use App\Modules\SharedKernel\Infrastructure\Http\FieldErrors;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

// POST /api/rejestracja: JSON z formularza v1. Bez sesji i ciasteczek; ochronę dają Origin, JSON, limity i pułapka "firma".
final class RegistrationController
{
    private const int PASSWORD_MIN_CHARS = 8;

    // bcrypt bierze pod uwagę najwyżej 72 bajty.
    private const int PASSWORD_MAX_BYTES = 72;

    private const array CODES = [
        'email' => 'email',
        'haslo' => 'password',
        'zawod' => 'select',
        'profil_url' => 'url',
        'zgoda_regulamin' => 'consent',
        'oswiadczenie_apz' => 'consent',
        'zgoda_dane' => 'consent',
    ];

    public function __invoke(Request $request, RegisterPartner $register): JsonResponse
    {
        $input = $request->json()->all();

        // Pułapka na boty: ta sama odpowiedź co przy sukcesie, nic nie zapisujemy.
        if (is_string($input['firma'] ?? null) && trim($input['firma']) !== '') {
            return self::ok();
        }

        $validator = Validator::make($input, [
            'imie_nazwisko' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'max:255', 'regex:' . EmailAddress::FORM_PATTERN, 'email:rfc'],
            'haslo' => ['required', 'string', 'min:' . self::PASSWORD_MIN_CHARS, self::maxBytes(self::PASSWORD_MAX_BYTES)],
            'zawod' => ['required', 'string', Rule::in(Partner::PROFESSIONS)],
            'profil_url' => ['required', 'string', 'max:2048', self::httpUrl()],
            'telefon' => ['nullable', 'string', 'max:32'],
            'zgoda_regulamin' => ['accepted'],
            'oswiadczenie_apz' => ['accepted'],
            'zgoda_dane' => ['accepted'],
            'utm_source' => ['nullable', 'string', 'max:200'],
            'utm_medium' => ['nullable', 'string', 'max:200'],
            'utm_campaign' => ['nullable', 'string', 'max:200'],
            'utm_content' => ['nullable', 'string', 'max:200'],
        ]);

        if ($validator->fails()) {
            $response = FieldErrors::response($validator, self::CODES, ['zawod', 'zgoda_regulamin', 'oswiadczenie_apz', 'zgoda_dane']);
            // Za długie hasło ma własny komunikat; "co najmniej 8 znaków" byłoby nieprawdą.
            $haslo = $input['haslo'] ?? null;
            if (is_string($haslo) && strlen($haslo) > self::PASSWORD_MAX_BYTES && isset($response->getData(true)['errors']['haslo'])) {
                $errors = $response->getData(true)['errors'];
                $errors['haslo'] = 'password_max';
                $response->setData(['errors' => $errors]);
            }

            return $response;
        }

        $data = $validator->validated();
        $data['newsletter'] = filter_var($input['newsletter'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $register->handle($data, $request->ip());

        return self::ok();
    }

    private static function ok(): JsonResponse
    {
        return new JsonResponse(['ok' => true]);
    }

    private static function maxBytes(int $bytes): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($bytes): void {
            if (is_string($value) && strlen($value) > $bytes) {
                $fail('password');
            }
        };
    }

    // Jak isUrl() w app.js: http albo https i kropka w nazwie hosta.
    private static function httpUrl(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            $parts = is_string($value) ? parse_url(trim($value)) : false;
            $valid = is_array($parts)
                && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
                && str_contains($parts['host'] ?? '', '.');
            if (! $valid) {
                $fail('url');
            }
        };
    }
}
