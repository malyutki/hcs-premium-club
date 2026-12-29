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
    // Paczka cashback wybrana przez Partnera w Panelu (plik 02, rozdział 7): odhaczenie oznacza wysyłkę.
    case PaczkaCashback = 'paczka_cashback';
    // Nocne porównanie: stan kodu w HCDS i w sklepie PNB się różni (CompareShopCodes).
    case KodNiezgodny = 'kod_niezgodny';

    /** @return list<self> zadania, które może załatwić automat sklepu */
    public static function shopCodes(): array
    {
        return [self::ZalozKodWSklepie, self::WylaczKodWSklepie];
    }

    public function isShopCode(): bool
    {
        return in_array($this, self::shopCodes(), true);
    }
}
