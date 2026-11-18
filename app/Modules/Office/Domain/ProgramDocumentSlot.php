<?php

declare(strict_types=1);

namespace App\Modules\Office\Domain;

// Miejsca na "Dokumenty programu" (plik 02, rozdział 15; plik 03). Zasady współpracy, Zasady finansowe
// i Symulacja zysku czekają na treść od Piotra, więc na razie zostają puste.
enum ProgramDocumentSlot: string
{
    case Regulamin = 'regulamin';
    case TabelaPunktow = 'tabela_punktow';
    case ZasadyWspolpracy = 'zasady_wspolpracy';
    case ZasadyFinansowe = 'zasady_finansowe';
    case SymulacjaZysku = 'symulacja_zysku';
}
