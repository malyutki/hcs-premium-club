<?php

declare(strict_types=1);

namespace App\Modules\Office\Domain;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Aktualny plik PDF w jednym miejscu "Dokumentów programu". Plik leży na prywatnym dysku "dokumenty".
final class ProgramDocument extends Model
{
    public const string DISK = 'dokumenty';

    protected $table = 'program_documents';

    protected $fillable = [
        'slot',
        'original_name',
        'path',
        'version_label',
    ];

    protected function casts(): array
    {
        return [
            'slot' => ProgramDocumentSlot::class,
            'uploaded_by' => 'integer',
        ];
    }

    /** @return BelongsTo<OfficeUser, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'uploaded_by');
    }
}
