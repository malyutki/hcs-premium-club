<?php

declare(strict_types=1);

namespace App\Modules\Partners\Domain;

enum DiscountCodeKind: string
{
    case Pierwszy = 'pierwszy';
    case Zmiana = 'zmiana';
}
