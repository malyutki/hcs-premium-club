<?php

declare(strict_types=1);

namespace App\Modules\Partners\Domain;

// Wynik sprawdzenia kodu dla pacjentów: wolny albo powód odmowy (kod komunikatu z resources/content/panel.php, kod.powody).
final readonly class CodeVerdict
{
    public const string EMPTY = 'pusty';

    public const string LENGTH = 'dlugosc';

    public const string CHARACTERS = 'znaki';

    public const string IDENTIFIER = 'identyfikator';

    public const string TAKEN = 'zajety';

    public const string IN_SHOP = 'sklep';

    public const string UNCHANGED = 'bez_zmian';

    // Biuro zatwierdziło propozycję i zakłada kod w sklepie.
    public const string IN_SETUP = 'zakladany';

    private function __construct(
        public string $code,
        public ?string $reason,
    ) {
    }

    public static function free(string $code): self
    {
        return new self($code, null);
    }

    public static function rejected(string $code, string $reason): self
    {
        return new self($code, $reason);
    }

    public function isFree(): bool
    {
        return $this->reason === null;
    }
}
