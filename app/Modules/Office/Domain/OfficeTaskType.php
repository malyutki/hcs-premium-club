<?php

declare(strict_types=1);

namespace App\Modules\Office\Domain;

enum OfficeTaskType: string
{
    case ZalozKodWSklepie = 'zaloz_kod_w_sklepie';
    case WylaczKodWSklepie = 'wylacz_kod_w_sklepie';
    case ProsbaOUsuniecie = 'prosba_o_usuniecie';
}
