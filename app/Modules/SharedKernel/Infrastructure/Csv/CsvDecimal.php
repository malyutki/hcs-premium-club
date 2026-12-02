<?php

declare(strict_types=1);

namespace App\Modules\SharedKernel\Infrastructure\Csv;

use InvalidArgumentException;
use Stringable;

// Liczba dziesiętna z bazy w zapisie polskim (np. -12,34) do CSV: SafeCsv zostawia ją bez apostrofu, żeby arkusz
// liczył ją jako liczbę. Przyjmuje tylko cyfry z opcjonalnym minusem i przecinkiem, więc nie przeniesie formuły.
final class CsvDecimal implements Stringable
{
    private function __construct(private readonly string $text)
    {
    }

    public static function fromInt(int $value, int $decimals): self
    {
        if ($decimals < 0 || $decimals > 6) {
            throw new InvalidArgumentException('Liczba miejsc po przecinku poza zakresem.');
        }

        return new self(number_format($value / 10 ** $decimals, $decimals, ',', ''));
    }

    public function __toString(): string
    {
        return $this->text;
    }
}
