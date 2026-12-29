<?php

declare(strict_types=1);

namespace App\Modules\SharedKernel\Domain;

// Odpowiedź sklepu na założenie albo wyłączenie kodu.
final class ShopCodeResult
{
    // Powody spoza umowy ze sklepem: nie wiadomo, czy sklep wykonał prośbę, albo na pewno jej nie wykonał.
    public const string NO_ANSWER = 'brak_odpowiedzi';

    public const string CONFIGURATION = 'konfiguracja';

    private function __construct(public readonly bool $done, public readonly ?string $refusal, public readonly ?string $retry)
    {
    }

    public static function done(): self
    {
        return new self(true, null, null);
    }

    // Jednoznaczna odmowa sklepu (taken, retired, inactive, not_managed, reference_mismatch, template_invalid): ponawianie nic nie da.
    public static function refused(string $reason): self
    {
        return new self(false, $reason, null);
    }

    public static function retry(string $reason): self
    {
        return new self(false, null, $reason);
    }
}
