<?php

declare(strict_types=1);

namespace App\Modules\Partners\Presentation\Http\Controllers\Panel;

use App\Modules\Knowledge\Domain\CatalogProduct;
use App\Modules\Knowledge\Domain\LibraryFile;
use App\Modules\Knowledge\Domain\LibraryFileKind;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Biblioteka Wiedzy i Przypadków w Panelu (plik 02, rozdział 9), od poziomu 0. Pliki wychodzą wyłącznie przez ten
// kontroler, po zalogowaniu (T24): bez publicznego ani stałego adresu pliku. Brakujący plik po prostu się nie wyświetla (plik 05).
final class LibraryController
{
    public function index(Request $request): View
    {
        $query = mb_substr(trim((string) $request->query('q', '')), 0, 80);
        // Zawsze cała lista: niepasujące produkty są ukryte, żeby filtr w trakcie pisania działał na wszystkich (także po wysłaniu formularza).
        $products = CatalogProduct::query()->listed()->withCount('libraryFiles')->get();
        $matching = $products->filter(static fn (CatalogProduct $product): bool => $product->matches($query))->pluck('id')->all();

        return view('partners::biblioteka', ['products' => $products, 'matching' => $matching, 'query' => $query]);
    }

    public function show(string $product): View
    {
        $item = self::product($product);
        $files = $item->libraryFiles()->get()->keyBy(static fn (LibraryFile $file): string => $file->kind->value);
        $disk = Storage::disk(LibraryFile::DISK);
        $available = [];
        foreach (LibraryFileKind::cases() as $kind) {
            $file = $files->get($kind->value);
            if ($file !== null && $disk->exists($file->path)) {
                $available[] = ['kind' => $kind->value, 'version' => $file->version_label, 'size' => self::size($disk->size($file->path))];
            }
        }

        return view('partners::biblioteka-produkt', ['product' => $item, 'files' => $available]);
    }

    public function download(string $product, LibraryFileKind $kind): StreamedResponse
    {
        $file = LibraryFile::query()->where('product_id', self::product($product)->getKey())->where('kind', $kind)->first();
        $disk = Storage::disk(LibraryFile::DISK);
        abort_if($file === null || ! $disk->exists($file->path), 404);

        return $disk->download($file->path, $file->original_name, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    private static function product(string $slug): CatalogProduct
    {
        return CatalogProduct::query()->where('shop_slug', $slug)->where('active', true)->firstOrFail();
    }

    private static function size(int $bytes): string
    {
        if ($bytes >= 1024 * 1024) {
            return str_replace('.', ',', (string) round($bytes / (1024 * 1024), 1)) . ' MB';
        }

        return max(1, (int) round($bytes / 1024)) . ' KB';
    }
}
