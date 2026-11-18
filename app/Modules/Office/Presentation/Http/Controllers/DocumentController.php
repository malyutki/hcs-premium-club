<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Http\Controllers;

use App\Modules\Office\Application\ProgramDocuments;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Office\Domain\ProgramDocument;
use App\Modules\Office\Domain\ProgramDocumentSlot;
use App\Modules\Office\Presentation\Support\OfficeText;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\StreamedResponse;

// "Dokumenty programu" po stronie Biura: wgranie albo podmiana PDF z widoczną wersją i datą. Pliki leżą poza public/.
final class DocumentController
{
    public function index(): View
    {
        $documents = ProgramDocument::query()->with('uploader')->get()->keyBy(static fn (ProgramDocument $d): string => $d->slot->value);

        return view('office::documents', ['documents' => $documents, 'slots' => ProgramDocumentSlot::cases()]);
    }

    public function store(Request $request, ProgramDocumentSlot $slot, ProgramDocuments $documents): RedirectResponse
    {
        $validator = Validator::make($request->only('plik', 'wersja'), [
            'plik' => ['required', 'file', 'mimes:pdf', 'max:' . ProgramDocuments::MAX_KILOBYTES, self::pdfRule()],
            'wersja' => ['required', 'string', 'max:64'],
        ], array_merge(ProfileController::messages(), [
            'file' => OfficeText::get('bledy.pdf'),
            'mimes' => OfficeText::get('bledy.pdf'),
            'uploaded' => OfficeText::get('bledy.pdf_rozmiar'),
            'plik.max' => OfficeText::get('bledy.pdf_rozmiar'),
        ]));
        if ($validator->fails()) {
            return redirect('/biuro/dokumenty#' . $slot->value)->withErrors($validator, 'dokument_' . $slot->value)->withInput($request->only('wersja'));
        }

        $file = $request->file('plik');
        assert($file instanceof UploadedFile);
        $user = $request->user('office');
        assert($user instanceof OfficeUser);
        $documents->store($slot, (string) $file->getRealPath(), $file->getClientOriginalName(), (string) $validator->validated()['wersja'], $user, $request->ip());

        return redirect('/biuro/dokumenty#' . $slot->value)->with('biuro_status', OfficeText::get('dokumenty.zapisano', ['nazwa' => OfficeText::get('dokumenty.miejsca.' . $slot->value)]));
    }

    // Podgląd pliku dla Biura (tylko po zalogowaniu do Biura).
    public function download(ProgramDocumentSlot $slot): StreamedResponse
    {
        $document = ProgramDocument::query()->where('slot', $slot)->firstOrFail();

        return Storage::disk(ProgramDocument::DISK)->download($document->path, $document->original_name, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private static function pdfRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (! $value instanceof UploadedFile || ! ProgramDocuments::isPdf((string) $value->getRealPath())) {
                $fail(OfficeText::get('bledy.pdf'));
            }
        };
    }
}
