<?php

declare(strict_types=1);

namespace App\Modules\Office\Domain;

enum OfficeTaskType: string
{
    case ZalozKodWSklepie = 'zaloz_kod_w_sklepie';
    case WylaczKodWSklepie = 'wylacz_kod_w_sklepie';
    case ProsbaOUsuniecie = 'prosba_o_usuniecie';
    // Pozycja zamówienia ze sklepu, której katalog HCDS nie zna: bez punktów, dopóki Biuro nie uzupełni katalogu.
    case NieznanaPozycja = 'nieznana_pozycja';
    // Trzeci miesiąc z rzędu powyżej Registered Partner (plik 02, rozdział 6; T17): wyślij komplet gabinetowy, jednorazowo.
    case KompletGabinetowy = 'komplet_gabinetowy';
}
