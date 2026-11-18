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
}
