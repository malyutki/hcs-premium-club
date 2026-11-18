<?php

declare(strict_types=1);

namespace App\Modules\Partners\Domain;

enum ProfileStatus: string
{
    case Nowy = 'nowy';
    case Dopytanie = 'dopytanie';
    case Zatwierdzony = 'zatwierdzony';
    case Odrzucony = 'odrzucony';
    case Zamkniety = 'zamkniety';
}
