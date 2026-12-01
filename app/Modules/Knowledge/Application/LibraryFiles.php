<?php

declare(strict_types=1);

namespace App\Modules\Knowledge\Application;

use App\Modules\Knowledge\Domain\CatalogProduct;
use App\Modules\Knowledge\Domain\LibraryFile;
use App\Modules\Knowledge\Domain\LibraryFileKind;
use App\Modules\Office\Application\ProgramDocuments;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\SharedKernel\Application\AuditLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

// Pliki Biblioteki: Biuro dodaje, podmienia i usuwa PDF samo (plik 02, rozdział 9). Jeden aktualny plik
// na produkt i rodzaj; nowy zastępuje poprzedni, stary znika z dysku po zapisaniu nowego. Wszystko w dzienniku.
final class LibraryFiles
{
    public const int MAX_KILOBYTES = 30 * 1024;

    public function __construct(private readonly AuditLog $auditLog)
    {
    }

    public function store(CatalogProduct $product, LibraryFileKind $kind, string $sourcePath, string $originalName, string $versionLabel, ?OfficeUser $by, ?string $ip): LibraryFile
    {
        if (! ProgramDocuments::isPdf($sourcePath)) {
            throw new InvalidArgumentException('Plik nie jest dokumentem PDF.');
        }

        $disk = Storage::disk(LibraryFile::DISK);
        $path = $product->shop_slug . '/' . $kind->value . '/' . Str::uuid()->toString() . '.pdf';
        $stream = fopen($sourcePath, 'rb');
        $disk->writeStream($path, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }
        $name = ProgramDocuments::cleanName($originalName);
        $label = trim($versionLabel);

        try {
            [$file, $oldPath] = DB::transaction(function () use ($product, $kind, $path, $name, $label, $by, $ip): array {
                $file = LibraryFile::query()->where('product_id', $product->getKey())->where('kind', $kind)->lockForUpdate()->first()
                    ?? new LibraryFile(['product_id' => $product->getKey(), 'kind' => $kind]);
                $oldPath = $file->exists ? $file->path : null;
                $file->fill(['original_name' => $name, 'path' => $path, 'version_label' => $label]);
                $file->forceFill(['uploaded_by' => $by?->getKey()])->save();
                $this->auditLog->record($by ?? 'system', $oldPath === null ? 'office.library_file_uploaded' : 'office.library_file_replaced', $file, [
                    'produkt' => $product->shop_slug,
                    'rodzaj' => $kind->value,
                    'plik' => $name,
                    'wersja' => $label,
                ], $ip);

                return [$file, $oldPath];
            });
        } catch (\Throwable $exception) {
            $disk->delete($path);

            throw $exception;
        }

        if ($oldPath !== null && $oldPath !== $path) {
            $disk->delete($oldPath);
        }

        return $file;
    }

    public function delete(CatalogProduct $product, LibraryFileKind $kind, OfficeUser $by, ?string $ip): bool
    {
        $path = DB::transaction(function () use ($product, $kind, $by, $ip): ?string {
            $file = LibraryFile::query()->where('product_id', $product->getKey())->where('kind', $kind)->lockForUpdate()->first();
            if ($file === null) {
                return null;
            }
            $this->auditLog->record($by, 'office.library_file_deleted', $file, [
                'produkt' => $product->shop_slug,
                'rodzaj' => $kind->value,
                'plik' => $file->original_name,
            ], $ip);
            $file->delete();

            return $file->path;
        });
        if ($path !== null) {
            Storage::disk(LibraryFile::DISK)->delete($path);
        }

        return $path !== null;
    }

    /** @param list<string> $tags */
    public function saveTags(CatalogProduct $product, array $tags, OfficeUser $by, ?string $ip): void
    {
        $clean = array_values(array_unique(array_filter(array_map(
            static fn (string $tag): string => mb_strtolower(trim($tag), 'UTF-8'),
            $tags,
        ), static fn (string $tag): bool => $tag !== '')));
        $before = $product->tags();
        if ($before === $clean) {
            return;
        }
        DB::transaction(function () use ($product, $clean, $before, $by, $ip): void {
            $product->forceFill(['problem_tags' => $clean])->save();
            $this->auditLog->record($by, 'office.library_tags_saved', $product, ['przed' => $before, 'po' => $clean], $ip);
        });
    }
}
