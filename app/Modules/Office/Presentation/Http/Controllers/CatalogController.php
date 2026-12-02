<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Http\Controllers;

use App\Modules\Knowledge\Domain\CatalogProduct;
use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeTaskType;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Office\Presentation\Support\OfficeNumber;
use App\Modules\Office\Presentation\Support\OfficeText;
use App\Modules\Programme\Application\CatalogEditor;
use App\Modules\Programme\Application\SyncShopOrders;
use App\Modules\Programme\Domain\CatalogBundle;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Throwable;

// Katalog programu (plik 02, rozdział 5; plan etapu C, C4): produkty i zestawy sklepu z punktami, VAT, ceną i stawkami.
// Biuro uzupełnia tu pozycje z zadań "pozycja spoza katalogu"; zaległe pozycje księgują się zaraz po zapisie.
final class CatalogController
{
    // Pole formularza => [kolumna, miejsca po przecinku].
    private const array NUMBERS = [
        'vat' => ['vat_rate_bp', 2],
        'cena' => ['price_minor', 2],
        'punkty' => ['points_tenths', 1],
        'stawka_registered' => ['rate_bp_registered', 2],
        'stawka_active' => ['rate_bp_active', 2],
        'stawka_clinical' => ['rate_bp_clinical', 2],
        'stawka_elite' => ['rate_bp_elite', 2],
    ];

    // Górne granice (stawki i VAT: 100%). Punkty najwyżej 10 000 na sztukę, cena najwyżej 100 000 zł: iloczyn z liczbą
    // sztuk pozycji mieści się w kolumnach księgi.
    private const array LIMITS = ['price_minor' => 10_000_000, 'points_tenths' => 100_000];

    public function index(): View
    {
        return view('office::katalog.index', [
            'products' => CatalogProduct::query()->orderBy('position')->orderBy('id')->get(),
            'bundles' => CatalogBundle::query()->with('items.product')->orderBy('shop_reference')->get(),
            'unknown' => OfficeTask::query()->where('type', OfficeTaskType::NieznanaPozycja)->whereNull('done_at')->latest('id')->get(),
        ]);
    }

    public function product(?CatalogProduct $product = null): View
    {
        return view('office::katalog.produkt', ['product' => $product, 'numbers' => self::NUMBERS]);
    }

    public function saveProduct(Request $request, CatalogEditor $editor, SyncShopOrders $sync, ?CatalogProduct $product = null): RedirectResponse
    {
        $back = $product === null ? '/biuro/katalog/produkt' : '/biuro/katalog/produkt/' . $product->getKey();
        $rules = ['nazwa' => ['required', 'string', 'max:120']];
        if ($product === null) {
            $rules['slug'] = ['required', 'string', 'max:120', 'regex:' . CatalogEditor::SLUG_PATTERN, 'unique:catalog_products,shop_slug'];
        }
        $validator = Validator::make($request->all(), $rules, array_merge(ProfileController::messages(), [
            'regex' => OfficeText::get('katalog.blad_slug'),
            'unique' => OfficeText::get('katalog.blad_slug_zajety'),
        ]));
        $data = [];
        $validator->after(static function ($validator) use ($request, &$data): void {
            foreach (self::NUMBERS as $field => [$column, $decimals]) {
                $value = OfficeNumber::parse($request->input($field), $decimals);
                $limit = self::LIMITS[$column] ?? 10000;
                if ($value === null || $value > $limit || ($column === 'price_minor' && $value === 0)) {
                    $validator->errors()->add($field, OfficeText::get('katalog.blad_liczba'));

                    continue;
                }
                $data[$column] = $value;
            }
        });
        if ($validator->fails()) {
            return redirect($back)->withErrors($validator, 'produkt')->withInput();
        }
        $data += ['name' => trim((string) $request->input('nazwa')), 'is_shot' => $request->boolean('shot'), 'active' => $request->boolean('aktywny')];
        $user = self::user($request);
        try {
            $saved = $editor->saveProduct($product, $product === null ? (string) $request->input('slug') : null, $data, $user, $request->ip());
        } catch (InvalidArgumentException $exception) {
            return redirect($back)->withErrors(['slug' => $exception->getMessage()], 'produkt')->withInput();
        }
        self::postPending($sync);

        return redirect('/biuro/katalog/produkt/' . $saved->getKey())->with('biuro_status', OfficeText::get('katalog.zapisano'));
    }

    public function bundle(Request $request): View
    {
        $reference = $request->query('zestaw');
        $bundle = is_string($reference) ? CatalogBundle::query()->with('items')->where('shop_reference', $reference)->first() : null;

        return view('office::katalog.zestaw', [
            'bundle' => $bundle,
            'reference' => is_string($reference) ? $reference : '',
            'products' => CatalogProduct::query()->orderBy('position')->orderBy('id')->get(),
        ]);
    }

    public function saveBundle(Request $request, CatalogEditor $editor, SyncShopOrders $sync): RedirectResponse
    {
        $reference = trim((string) $request->input('zestaw'));
        $back = '/biuro/katalog/zestaw?zestaw=' . rawurlencode($reference);
        $items = [];
        $errors = [];
        foreach ((array) $request->input('ilosc', []) as $productId => $quantity) {
            if ($quantity === null || $quantity === '' || $quantity === '0') {
                continue;
            }
            $value = OfficeNumber::parse($quantity, 0);
            if ($value === null || $value < 1 || $value > 999) {
                $errors['ilosc.' . $productId] = OfficeText::get('katalog.blad_ilosc');

                continue;
            }
            $items[] = ['product_id' => (int) $productId, 'quantity' => $value, 'gift' => (bool) ($request->input('gratis.' . $productId))];
        }
        if ($errors !== []) {
            return redirect($back)->withErrors($errors, 'zestaw')->withInput();
        }
        $known = CatalogProduct::query()->whereIn('id', array_column($items, 'product_id'))->pluck('id')->all();
        $items = array_values(array_filter($items, static fn (array $item): bool => in_array($item['product_id'], $known, true)));
        try {
            $editor->saveBundle($reference, $items, self::user($request), $request->ip());
        } catch (InvalidArgumentException $exception) {
            return redirect($back)->withErrors(['zestaw' => $exception->getMessage()], 'zestaw')->withInput();
        }
        self::postPending($sync);

        return redirect('/biuro/katalog/zestaw?zestaw=' . rawurlencode($reference))->with('biuro_status', OfficeText::get('katalog.zapisano'));
    }

    // Pozycje czekające na katalog księgują się od razu (bez zapytania do sklepu); błąd zostawia je harmonogramowi.
    private static function postPending(SyncShopOrders $sync): void
    {
        try {
            $sync->postLedger();
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private static function user(Request $request): OfficeUser
    {
        $user = $request->user('office');
        assert($user instanceof OfficeUser);

        return $user;
    }
}
