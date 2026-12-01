<?php

declare(strict_types=1);

namespace App\Modules\Knowledge\Domain;

use App\Modules\Office\Domain\OfficeUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aktualny PDF jednego rodzaju dla jednego produktu Biblioteki, na prywatnym dysku "biblioteka".
 *
 * @property int $id
 * @property int $product_id
 * @property LibraryFileKind $kind
 * @property string $path
 * @property string $original_name
 * @property string $version_label
 */
final class LibraryFile extends Model
{
    public const string DISK = 'biblioteka';

    protected $table = 'library_files';

    protected $fillable = ['product_id', 'kind', 'path', 'original_name', 'version_label'];

    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'kind' => LibraryFileKind::class,
            'uploaded_by' => 'integer',
        ];
    }

    /** @return BelongsTo<CatalogProduct, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(CatalogProduct::class, 'product_id');
    }

    /** @return BelongsTo<OfficeUser, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'uploaded_by');
    }
}
