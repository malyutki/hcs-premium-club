<?php

declare(strict_types=1);

namespace App\Modules\Partners\Presentation\Http\Controllers\Panel;

use App\Modules\Office\Domain\ProgramDocument;
use App\Modules\Office\Domain\ProgramDocumentSlot;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

// "Dokumenty programu" w Panelu (plik 03; plik 02, rozdział 9). Pliki leżą na prywatnym dysku "dokumenty" i wychodzą
// wyłącznie przez ten kontroler, po zalogowaniu (T24): bez publicznego ani stałego adresu pliku.
final class DocumentController
{
    // Kolejność z pliku 02, rozdział 9.
    private const array ORDER = [
        ProgramDocumentSlot::Regulamin,
        ProgramDocumentSlot::ZasadyWspolpracy,
        ProgramDocumentSlot::ZasadyFinansowe,
        ProgramDocumentSlot::SymulacjaZysku,
        ProgramDocumentSlot::TabelaPunktow,
    ];

    public function index(): View
    {
        $documents = ProgramDocument::query()->get()->keyBy(static fn (ProgramDocument $d): string => $d->slot->value);
        $disk = Storage::disk(ProgramDocument::DISK);

        $items = array_map(static function (ProgramDocumentSlot $slot) use ($documents, $disk): array {
            $document = $documents->get($slot->value);
            $available = $document !== null && $disk->exists($document->path);

            return [
                'slot' => $slot->value,
                'version' => $available ? $document->version_label : null,
                'size' => $available ? self::size($disk->size($document->path)) : null,
            ];
        }, self::ORDER);

        return view('partners::documents', ['items' => $items]);
    }

    public function download(ProgramDocumentSlot $slot): StreamedResponse
    {
        $document = ProgramDocument::query()->where('slot', $slot)->first();
        $disk = Storage::disk(ProgramDocument::DISK);
        abort_if($document === null || ! $disk->exists($document->path), 404);

        // Cache-Control i X-Robots-Tag ustawia też PrivateAreaHeaders; tu jawnie, bo dotyczą samego pliku.
        return $disk->download($document->path, $document->original_name, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    private static function size(int $bytes): string
    {
        if ($bytes >= 1024 * 1024) {
            return str_replace('.', ',', (string) round($bytes / (1024 * 1024), 1)) . ' MB';
        }

        return max(1, (int) round($bytes / 1024)) . ' KB';
    }
}
