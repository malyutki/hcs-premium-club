<?php

declare(strict_types=1);

namespace App\Modules\Partners\Presentation\Http;

use App\Modules\Partners\Presentation\Support\PanelText;
use Closure;

// Reguły i komunikaty walidacji formularzy Panelu, z tekstami z resources/content/panel.php.
final class PanelRules
{
    public const int PASSWORD_MIN_CHARS = 8;

    // bcrypt bierze pod uwagę najwyżej 72 bajty.
    public const int PASSWORD_MAX_BYTES = 72;

    /** @return list<mixed> */
    public static function newPassword(): array
    {
        return ['required', 'string', 'min:' . self::PASSWORD_MIN_CHARS, self::maxBytes(self::PASSWORD_MAX_BYTES)];
    }

    // Jak isUrl() w app.js i w rejestracji: http albo https i kropka w nazwie hosta.
    public static function httpUrl(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            $parts = is_string($value) ? parse_url(trim($value)) : false;
            $valid = is_array($parts)
                && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
                && str_contains($parts['host'] ?? '', '.');
            if (! $valid) {
                $fail(PanelText::get('bledy.url'));
            }
        };
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'required' => PanelText::get('bledy.required'),
            'accepted' => PanelText::get('bledy.potwierdzenie'),
            'email' => PanelText::get('bledy.email'),
            'regex' => PanelText::get('bledy.email'),
            'max' => PanelText::get('bledy.za_dlugie'),
            'string' => PanelText::get('bledy.required'),
            'password.min' => PanelText::get('bledy.password'),
            'password.required' => PanelText::get('bledy.required'),
        ];
    }

    private static function maxBytes(int $bytes): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($bytes): void {
            if (is_string($value) && strlen($value) > $bytes) {
                $fail(PanelText::get('bledy.password_max'));
            }
        };
    }
}
