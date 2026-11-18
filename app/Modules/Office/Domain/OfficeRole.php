<?php

declare(strict_types=1);

namespace App\Modules\Office\Domain;

// W etapie B obie role mają te same uprawnienia.
enum OfficeRole: string
{
    case Biuro = 'biuro';
    case Piotr = 'piotr';
}
