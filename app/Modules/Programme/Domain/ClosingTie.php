<?php

declare(strict_types=1);

namespace App\Modules\Programme\Domain;

// Pełny remis na granicy limitu (plik 02, rozdział 6, krok 3; T14): osoby z tym samym wynikiem, które spełniają próg,
// a miejsc wystarcza tylko dla części z nich. Decyduje Biuro (Piotr), wybierając kolejność.
final readonly class ClosingTie
{
    /** @param list<int> $partnerIds */
    public function __construct(
        public string $level,
        public array $partnerIds,
        public int $seats,
    ) {
    }

    public function key(): string
    {
        $ids = $this->partnerIds;
        sort($ids);

        return $this->level . ':' . implode(',', $ids);
    }
}
