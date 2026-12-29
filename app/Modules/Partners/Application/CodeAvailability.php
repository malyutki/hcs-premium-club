<?php

declare(strict_types=1);

namespace App\Modules\Partners\Application;

use App\Modules\Partners\Domain\CodeVerdict;
use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\Partner;
use App\Modules\SharedKernel\Application\Settings;
use App\Modules\SharedKernel\Domain\ShopCodes;
use App\Modules\SharedKernel\Domain\ShopCodesClient;
use Illuminate\Support\Facades\Log;

// Czy kod dla pacjentów jest wolny (plan etapu B, 5.4): reguły z ustawień (code_min, code_max, code_pattern),
// kod nie wygląda jak Identyfikator Partnera z obecnym ani dawnym prefiksem (T29),
// nie ma go w discount_codes (żaden stan i rodzaj) ani na liście kodów sklepu (T28).
final class CodeAvailability
{
    public function __construct(
        private readonly Settings $settings,
        private readonly ShopCodes $shopCodes,
        private readonly ShopCodesClient $shop,
    ) {
    }

    public static function normalize(string $code): string
    {
        return mb_strtoupper(trim($code));
    }

    public function check(string $input, Partner $partner): CodeVerdict
    {
        $code = self::normalize($input);

        $format = $this->formatProblem($code);
        if ($format !== null) {
            return CodeVerdict::rejected($code, $format);
        }

        if ($this->looksLikeIdentifier($code)) {
            return CodeVerdict::rejected($code, CodeVerdict::IDENTIFIER);
        }

        $existing = DiscountCode::query()->where('code', $code)->first();
        if ($existing !== null) {
            $pending = $partner->pendingCode();

            return CodeVerdict::rejected($code, $pending?->is($existing) === true ? CodeVerdict::UNCHANGED : CodeVerdict::TAKEN);
        }

        if ($this->shopCodes->exists($code)) {
            return CodeVerdict::rejected($code, CodeVerdict::IN_SHOP);
        }

        return CodeVerdict::free($code);
    }

    // To samo z pytaniem do sklepu na żywo, gdy jest podłączony. Nigdy wewnątrz transakcji: sklep może odpowiadać kilka sekund.
    // Bez odpowiedzi rozstrzyga założenie kodu, a Biuro dostaje odmowę sklepu w Zadaniach.
    public function checkWithShop(string $input, Partner $partner): CodeVerdict
    {
        $verdict = $this->check($input, $partner);

        return $verdict->isFree() && $this->shop->nameTaken($verdict->code) === true ? CodeVerdict::rejected($verdict->code, CodeVerdict::IN_SHOP) : $verdict;
    }

    /** @return array{min: int, max: int} */
    public function lengths(): array
    {
        return ['min' => (int) $this->settings->get('code_min'), 'max' => (int) $this->settings->get('code_max')];
    }

    private function formatProblem(string $code): ?string
    {
        if ($code === '') {
            return CodeVerdict::EMPTY;
        }

        $pattern = '~' . str_replace('~', '\~', (string) $this->settings->get('code_pattern')) . '~u';
        $matches = @preg_match($pattern, $code);
        if ($matches === false) {
            Log::warning('Ustawienie code_pattern nie jest poprawnym wyrażeniem: kod odrzucony.', ['pattern' => $pattern]);
        }
        if ($matches !== 1) {
            return CodeVerdict::CHARACTERS;
        }

        ['min' => $min, 'max' => $max] = $this->lengths();
        $length = mb_strlen($code);

        return $length < $min || $length > $max ? CodeVerdict::LENGTH : null;
    }

    // Publiczne także dla Biura: ponowne sprawdzenie przy zatwierdzaniu kodu (plan etapu B, 5.5).
    public function looksLikeIdentifier(string $code): bool
    {
        $prefixes = [(string) $this->settings->get('identifier_prefix'), ...array_map('strval', (array) $this->settings->get('identifier_past_prefixes'))];

        foreach ($prefixes as $prefix) {
            $prefix = self::normalize($prefix);
            if ($prefix !== '' && preg_match('/^' . preg_quote($prefix, '/') . '\d+$/u', $code) === 1) {
                return true;
            }
        }

        return false;
    }
}
