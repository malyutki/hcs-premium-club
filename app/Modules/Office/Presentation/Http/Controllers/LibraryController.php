<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Http\Controllers;

use App\Modules\Knowledge\Application\LibraryFiles;
use App\Modules\Knowledge\Domain\CatalogProduct;
use App\Modules\Knowledge\Domain\LibraryFile;
use App\Modules\Knowledge\Domain\LibraryFileKind;
use App\Modules\Office\Application\ProgramDocuments;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Office\Presentation\Support\OfficeText;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Biblioteka po stronie Biura (plik 02, rozdziały 9 i 15): pliki PDF czterech rodzajów na produkt i tagi problemów.
final class LibraryController
{
    public function index(): View
    {
        $products = CatalogProduct::query()->orderBy('position')->with('libraryFiles')->get();

        return view('office::biblioteka', ['products' => $products, 'kinds' => LibraryFileKind::cases()]);
    }

    public function show(string $product): View
    {
        $item = self::product($product);
        $files = $item->libraryFiles()->with('uploader')->get()->keyBy(static fn (LibraryFile $file): string => $file->kind->value);

        return view('office::biblioteka-produkt', ['product' => $item, 'files' => $files, 'kinds' => LibraryFileKind::cases()]);
    }

    public function store(Request $request, LibraryFiles $library, string $product, LibraryFileKind $kind): RedirectResponse
    {
        $item = self::product($product);
        $bag = 'plik_' . $kind->value;
        $back = '/biuro/biblioteka/' . $item->shop_slug . '#' . $kind->value;
        $validator = Validator::make($request->only('plik', 'wersja'), [
            'plik' => ['required', 'file', 'mimes:pdf', 'max:' . LibraryFiles::MAX_KILOBYTES, self::pdfRule()],
            'wersja' => ['required', 'string', 'max:64'],
        ], array_merge(ProfileController::messages(), [
            'file' => OfficeText::get('bledy.pdf'),
            'mimes' => OfficeText::get('bledy.pdf'),
            'uploaded' => OfficeText::get('biblioteka.rozmiar_blad'),
            'plik.max' => OfficeText::get('biblioteka.rozmiar_blad'),
        ]));
        if ($validator->fails()) {
            return redirect($back)->withErrors($validator, $bag)->withInput($request->only('wersja'));
        }
        $file = $request->file('plik');
        assert($file instanceof UploadedFile);
        $library->store($item, $kind, (string) $file->getRealPath(), $file->getClientOriginalName(), (string) $validator->validated()['wersja'], self::user($request), $request->ip());

        return redirect($back)->with('biuro_status', OfficeText::get('biblioteka.zapisano', ['rodzaj' => OfficeText::get('biblioteka.rodzaje.' . $kind->value), 'produkt' => $item->name]));
    }

    public function destroy(Request $request, LibraryFiles $library, string $product, LibraryFileKind $kind): RedirectResponse
    {
        $item = self::product($product);
        $library->delete($item, $kind, self::user($request), $request->ip());

        return redirect('/biuro/biblioteka/' . $item->shop_slug . '#' . $kind->value)
            ->with('biuro_status', OfficeText::get('biblioteka.usunieto', ['rodzaj' => OfficeText::get('biblioteka.rodzaje.' . $kind->value), 'produkt' => $item->name]));
    }

    public function tags(Request $request, LibraryFiles $library, string $product): RedirectResponse
    {
        $item = self::product($product);
        $validator = Validator::make($request->only('tagi'), ['tagi' => ['nullable', 'string', 'max:500']], ProfileController::messages());
        if ($validator->fails()) {
            return redirect('/biuro/biblioteka/' . $item->shop_slug . '#tagi')->withErrors($validator, 'tagi')->withInput();
        }
        $tags = preg_split('/[,\n]+/', (string) ($validator->validated()['tagi'] ?? '')) ?: [];
        $library->saveTags($item, array_map('strval', $tags), self::user($request), $request->ip());

        return redirect('/biuro/biblioteka/' . $item->shop_slug . '#tagi')->with('biuro_status', OfficeText::get('biblioteka.tagi_zapisane'));
    }

    // Podgląd pliku dla Biura (tylko po zalogowaniu do Biura).
    public function download(string $product, LibraryFileKind $kind): StreamedResponse
    {
        $file = LibraryFile::query()->where('product_id', self::product($product)->getKey())->where('kind', $kind)->firstOrFail();

        return Storage::disk(LibraryFile::DISK)->download($file->path, $file->original_name, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private static function product(string $slug): CatalogProduct
    {
        return CatalogProduct::query()->where('shop_slug', $slug)->firstOrFail();
    }

    private static function pdfRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (! $value instanceof UploadedFile || ! ProgramDocuments::isPdf((string) $value->getRealPath())) {
                $fail(OfficeText::get('bledy.pdf'));
            }
        };
    }

    private static function user(Request $request): OfficeUser
    {
        $user = $request->user('office');
        assert($user instanceof OfficeUser);

        return $user;
    }
}
