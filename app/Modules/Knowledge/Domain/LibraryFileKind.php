<?php

declare(strict_types=1);

namespace App\Modules\Knowledge\Domain;

// Cztery rodzaje plików Biblioteki (plik 02, rozdział 9), w kolejności z tabeli specyfikacji.
enum LibraryFileKind: string
{
    case KartaProduktu = 'karta_produktu';
    case KartaKliniczna = 'karta_kliniczna';
    case Zalecenia = 'zalecenia';
    case Ulotka = 'ulotka';
}
