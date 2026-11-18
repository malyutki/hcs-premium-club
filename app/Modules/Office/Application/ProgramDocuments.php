<?php

declare(strict_types=1);

namespace App\Modules\Office\Application;

use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Office\Domain\ProgramDocument;
use App\Modules\Office\Domain\ProgramDocumentSlot;
use App\Modules\SharedKernel\Application\AuditLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

// "Dokumenty programu": jeden aktualny PDF na miejsce, na prywatnym dysku "dokumenty" (storage/app/private/dokumenty).
// Nowy plik zastępuje poprzedni; stary plik znika z dysku po zapisaniu nowego.
final class ProgramDocuments
{
    public const int MAX_KILOBYTES = 20 * 1024;

    public function __construct(private readonly AuditLog $auditLog)
    {
    }

    // Czy zawartość to PDF (nagłówek %PDF-), niezależnie od rozszerzenia i typu podanego przez przeglądarkę.
    public static function isPdf(string $path): bool
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }
        $head = (string) fread($handle, 1024);
        fclose($handle);

        return str_contains($head, '%PDF-');
    }

    public function store(ProgramDocumentSlot $slot, string $sourcePath, string $originalName, string $versionLabel, ?OfficeUser $by, ?string $ip): ProgramDocument
    {
        if (! self::isPdf($sourcePath)) {
            throw new InvalidArgumentException('Plik nie jest dokumentem PDF.');
        }

        $disk = Storage::disk(ProgramDocument::DISK);
        $path = $slot->value . '/' . Str::uuid()->toString() . '.pdf';
        $stream = fopen($sourcePath, 'rb');
        $disk->writeStream($path, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }

        $name = self::cleanName($originalName);
        $label = trim($versionLabel);

        try {
            [$document, $oldPath] = DB::transaction(function () use ($slot, $path, $name, $label, $by, $ip): array {
                $document = ProgramDocument::query()->where('slot', $slot)->lockForUpdate()->first() ?? new ProgramDocument(['slot' => $slot]);
                $oldPath = $document->exists ? $document->path : null;
                $document->fill(['original_name' => $name, 'path' => $path, 'version_label' => $label]);
                $document->forceFill(['uploaded_by' => $by?->getKey()])->save();
                $this->auditLog->record($by ?? 'system', $oldPath === null ? 'office.document_uploaded' : 'office.document_replaced', $document, [
                    'miejsce' => $slot->value,
                    'plik' => $name,
                    'wersja' => $label,
                ], $ip);

                return [$document, $oldPath];
            });
        } catch (\Throwable $exception) {
            $disk->delete($path);

            throw $exception;
        }

        if ($oldPath !== null && $oldPath !== $path) {
            $disk->delete($oldPath);
        }

        return $document;
    }

    // Nazwa do pobrania: bez ścieżki i znaków sterujących, z rozszerzeniem .pdf.
    private static function cleanName(string $name): string
    {
        $base = basename(str_replace('\\', '/', $name));
        $base = preg_replace('/[\x00-\x1F\x7F"]+/u', '', $base) ?? '';
        $base = mb_substr(trim($base), 0, 200);
        if ($base === '' || $base === '.pdf') {
            $base = 'dokument.pdf';
        }

        return str_ends_with(mb_strtolower($base), '.pdf') ? $base : $base . '.pdf';
    }
}
