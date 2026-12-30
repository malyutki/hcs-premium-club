<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Http\Controllers;

use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Office\Presentation\Support\OfficeText;
use App\Modules\SharedKernel\Application\AuditLog;
use App\Modules\SharedKernel\Application\Settings;
use App\Modules\SharedKernel\Domain\EmailAddress;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

// Ustawienia etapu B: prefiks identyfikatora i dawne prefiksy, zasady kodu, wersja Regulaminu, adres Biura,
// lista kodów sklepu (do czasu API sklepu) z datą aktualizacji. Każda zmiana w dzienniku.
final class SettingsController
{
    // Kolumny discount_codes.code i partners.identifier mają 32 znaki.
    private const int CODE_MAX_LIMIT = 32;

    // Prefiks identyfikatora: od 1 do 8 liter A-Z i opcjonalny znak _ na końcu (PC_). Cyfra na końcu skleiłaby się z numerem (HCDS26 + 1).
    public const string PREFIX_PATTERN = '/^[A-Z]{1,8}_?$/';

    public function edit(Settings $settings): View
    {
        return view('office::settings', [
            'values' => [
                'identifier_prefix' => (string) $settings->get('identifier_prefix'),
                'identifier_past_prefixes' => implode("\n", array_map('strval', (array) $settings->get('identifier_past_prefixes'))),
                'code_min' => (int) $settings->get('code_min'),
                'code_max' => (int) $settings->get('code_max'),
                'code_pattern' => (string) $settings->get('code_pattern'),
                'regulamin_version' => (string) $settings->get('regulamin_version'),
                'biuro_email' => (string) $settings->get('biuro_email'),
                'shop_codes' => implode("\n", self::list($settings->get('shop_codes'))),
                'emaile_programu' => (bool) $settings->get('emaile_programu'),
                'ranking_dzien' => (string) $settings->get('ranking_dzien'),
                'faktura_instrukcja' => (string) $settings->get('faktura_instrukcja'),
            ],
            'shopCodesCount' => count(self::list($settings->get('shop_codes'))),
            'shopCodesUpdatedAt' => $settings->get('shop_codes_updated_at'),
        ]);
    }

    public function update(Request $request, Settings $settings, AuditLog $auditLog): RedirectResponse
    {
        $fields = ['identifier_prefix', 'identifier_past_prefixes', 'code_min', 'code_max', 'code_pattern', 'regulamin_version', 'biuro_email', 'shop_codes', 'ranking_dzien', 'faktura_instrukcja'];
        $input = $request->only($fields);
        $validator = Validator::make($input, [
            'identifier_prefix' => ['required', 'string', 'max:16', self::prefixRule()],
            'identifier_past_prefixes' => ['nullable', 'string', 'max:2000', self::pastPrefixesRule()],
            'code_min' => ['required', 'integer', 'min:1', 'max:' . self::CODE_MAX_LIMIT],
            'code_max' => ['required', 'integer', 'min:1', 'max:' . self::CODE_MAX_LIMIT, 'gte:code_min'],
            'code_pattern' => ['required', 'string', 'max:255', self::patternRule()],
            'regulamin_version' => ['required', 'string', 'max:64'],
            'biuro_email' => ['nullable', 'string', 'max:255', 'regex:' . EmailAddress::FORM_PATTERN],
            'shop_codes' => ['nullable', 'string', 'max:200000'],
            'ranking_dzien' => ['nullable', 'integer', 'between:1,7'],
            'faktura_instrukcja' => ['nullable', 'string', 'max:2000'],
        ], array_merge(ProfileController::messages(), [
            'integer' => OfficeText::get('bledy.liczba'),
            'min' => OfficeText::get('bledy.zakres', ['max' => self::CODE_MAX_LIMIT]),
            'code_min.max' => OfficeText::get('bledy.zakres', ['max' => self::CODE_MAX_LIMIT]),
            'code_max.max' => OfficeText::get('bledy.zakres', ['max' => self::CODE_MAX_LIMIT]),
            'gte' => OfficeText::get('bledy.min_max'),
            'between' => OfficeText::get('bledy.liczba'),
            'regex' => OfficeText::get('bledy.email'),
        ]));
        if ($validator->fails()) {
            return redirect('/biuro/ustawienia')->withErrors($validator, 'ustawienia')->withInput();
        }

        $data = $validator->validated();
        $oldPrefix = mb_strtoupper(trim((string) $settings->get('identifier_prefix')));
        $prefix = mb_strtoupper(trim((string) $data['identifier_prefix']));
        $past = self::list($data['identifier_past_prefixes'] ?? '');
        // Zmiana prefiksu: dawny prefiks trafia na listę dawnych, żeby kod nie mógł naśladować starych identyfikatorów (T29).
        if ($prefix !== $oldPrefix && $oldPrefix !== '') {
            $past[] = $oldPrefix;
        }
        $past = array_values(array_unique(array_filter($past, static fn (string $item): bool => $item !== $prefix)));

        $new = [
            'identifier_prefix' => $prefix,
            'identifier_past_prefixes' => $past,
            'code_min' => (int) $data['code_min'],
            'code_max' => (int) $data['code_max'],
            'code_pattern' => trim((string) $data['code_pattern']),
            'regulamin_version' => trim((string) $data['regulamin_version']),
            'biuro_email' => (string) EmailAddress::normalize((string) ($data['biuro_email'] ?? '')),
            'shop_codes' => self::list($data['shop_codes'] ?? ''),
            'emaile_programu' => $request->boolean('emaile_programu'),
            'ranking_dzien' => isset($data['ranking_dzien']) ? (int) $data['ranking_dzien'] : (int) $settings->get('ranking_dzien'),
            'faktura_instrukcja' => filled($data['faktura_instrukcja'] ?? null) ? trim((string) $data['faktura_instrukcja']) : (string) $settings->get('faktura_instrukcja'),
        ];

        $changes = [];
        DB::transaction(function () use ($settings, $new, &$changes): void {
            foreach ($new as $key => $value) {
                $before = $settings->get($key);
                $same = $key === 'shop_codes' ? self::list($before) === $value : $before === $value;
                if ($same) {
                    continue;
                }
                $settings->set($key, $value);
                $changes[$key] = $key === 'shop_codes'
                    ? ['przed' => count(self::list($before)), 'po' => count($value)]
                    : ['przed' => $before, 'po' => $value];
                if ($key === 'shop_codes') {
                    $settings->set('shop_codes_updated_at', now()->toIso8601String());
                }
            }
        });

        if ($changes !== []) {
            $user = $request->user('office');
            assert($user instanceof OfficeUser);
            $auditLog->record($user, 'office.settings_saved', null, $changes, $request->ip());
        }

        return redirect('/biuro/ustawienia')->with('biuro_status', OfficeText::get($changes === [] ? 'ustawienia.bez_zmian' : 'ustawienia.zapisano'));
    }

    // Lista z tekstu (nowe linie, przecinki, średniki, spacje) albo z tablicy: wielkie litery, bez pustych i powtórzeń.
    /** @return list<string> */
    public static function list(mixed $value): array
    {
        $items = is_string($value) ? (preg_split('/[\s,;]+/u', $value) ?: []) : (array) $value;
        $clean = array_map(static fn (mixed $item): string => is_scalar($item) ? mb_strtoupper(trim((string) $item)) : '', $items);

        return array_values(array_unique(array_filter($clean, static fn (string $item): bool => $item !== '')));
    }

    private static function prefixRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || preg_match(self::PREFIX_PATTERN, mb_strtoupper(trim($value))) !== 1) {
                $fail(OfficeText::get('bledy.prefiks'));
            }
        };
    }

    private static function pastPrefixesRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            foreach (self::list($value) as $prefix) {
                if (preg_match(self::PREFIX_PATTERN, $prefix) !== 1) {
                    $fail(OfficeText::get('bledy.prefiks'));

                    return;
                }
            }
        };
    }

    // Ten sam sposób użycia wzoru co w CodeAvailability: ograniczniki ~ i flaga u.
    private static function patternRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            $pattern = '~' . str_replace('~', '\~', trim((string) $value)) . '~u';
            if (@preg_match($pattern, '') === false) {
                $fail(OfficeText::get('bledy.wzor'));
            }
        };
    }
}
