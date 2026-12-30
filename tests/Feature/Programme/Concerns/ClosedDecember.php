<?php

declare(strict_types=1);

namespace Tests\Feature\Programme\Concerns;

use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\DiscountCodeKind;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Domain\ProfileStatus;
use App\Modules\Programme\Application\CatalogImport;
use App\Modules\Programme\Application\MonthClosings;
use App\Modules\Programme\Application\ShopOrdersClient;
use App\Modules\Programme\Application\SyncShopOrders;
use App\Modules\Programme\Domain\PartnerMonth;
use Carbon\CarbonImmutable;

// Grudzień 2026 z zamówieniami T33 i nowym T8 na kod ANNA (Active Specialist w grudniu), zamknięty 2 stycznia 2027.
// Katalog fikcyjny (punkty), stawki z Regulaminu v4. Wymaga BrowsesPanel.
trait ClosedDecember
{
    protected FakeShop $shop;

    protected const string PDF = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";

    protected function importTestCatalog(): void
    {
        $this->shop = new FakeShop();
        $this->app->instance(ShopOrdersClient::class, $this->shop);
        $path = tempnam(sys_get_temp_dir(), 'katalog');
        file_put_contents($path, implode("\n", [
            'produkt;flexi-care-biotic;500;1499;3;900;1170;1440;1800',
            'produkt;d3-k2-chaga-biotic-forte;2300;13400;70;1050;1365;1680;2100',
            'produkt;liver-care-biotic;800;16800;11;1050;1365;1680;2100',
            'zestaw;zdrowe-stawy-kosci:recommended;flexi-care-biotic;30;0',
            'zestaw;zdrowe-stawy-kosci:recommended;d3-k2-chaga-biotic-forte;1;0',
        ]));
        $this->app->make(CatalogImport::class)->import($path);
        unlink($path);
    }

    /** @param array<string, mixed> $attributes */
    protected function approvedPartner(int $number, array $attributes = []): Partner
    {
        $partner = $this->makePartner($attributes);
        $partner->forceFill(['profile_status' => ProfileStatus::Zatwierdzony, 'identifier' => Partner::identifierFor('PC_', $number), 'identifier_number' => $number])->save();

        return $partner->fresh();
    }

    protected function closedDecember(bool $billing = true): Partner
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-20 12:00:00'));
        $this->importTestCatalog();
        $partner = $this->approvedPartner(1);
        if ($billing) {
            $partner->billing()->create(['nip' => '5260250995', 'nazwa_firmy' => 'Gabinet Anna', 'adres_faktury' => 'ul. Krzywa 7, Lublin', 'adres_wysylki' => 'ul. Krzywa 7, Lublin']);
        }
        PartnerMonth::query()->create(['partner_id' => $partner->getKey(), 'month' => '2026-12', 'level' => 'active_specialist', 'protected' => false, 'level_source' => 'biuro']);
        $code = new DiscountCode(['code' => 'ANNA', 'kind' => DiscountCodeKind::Pierwszy, 'status' => DiscountCodeStatus::Aktywny]);
        $code->forceFill(['partner_id' => $partner->getKey()])->save();
        $this->shop->add('00000000-0000-7000-8000-000000000801', 'ANNA', '2026-12-03T10:00:00+00:00', [[1, 'bundle', 'zdrowe-stawy-kosci:recommended', 1, 54900, 0]]);
        $this->shop->add('00000000-0000-7000-8000-000000000802', 'ANNA', '2026-12-05T10:00:00+00:00', [
            [2, 'product', 'liver-care-biotic', 10, 168000, 900],
            [3, 'product', 'flexi-care-biotic', 30, 44970, 1170],
        ]);
        $this->shop->asOf = '2026-12-20T12:00:00+00:00';
        $this->app->make(SyncShopOrders::class)->run(CarbonImmutable::parse('2026-12-20 12:00:00'));

        $this->travelTo(CarbonImmutable::parse('2027-01-02 10:00:00', 'Europe/Warsaw'));
        $this->app->make(MonthClosings::class)->apply('2026-12');

        return $partner->fresh();
    }
}
