<?php

declare(strict_types=1);

namespace App\Modules\Partners\Domain;

enum DiscountCodeStatus: string
{
    case Proponowany = 'proponowany';
    case DoPoprawy = 'do_poprawy';
    case Aktywny = 'aktywny';
    case Wylaczony = 'wylaczony';
    case Odrzucony = 'odrzucony';
    // Kod założony w sklepie przez Biuro, zanim osoba miała konto HCDS (plan etapu C, sekcja 3). Zamówienia zapisują się
    // od razu, a przypisują do Partnera po powiązaniu kodu.
    case SklepBezKonta = 'sklep_bez_konta';
}
