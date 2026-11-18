<?php

declare(strict_types=1);

namespace App\Modules\SharedKernel\Domain;

use Illuminate\Database\Eloquent\Model;

// Treść nadpisana przez Biuro; brak wiersza oznacza tekst domyślny z resources/content/emaile.php.
final class EmailTemplate extends Model
{
    protected $table = 'email_templates';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'key',
        'subject',
        'body',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'updated_by' => 'integer',
        ];
    }
}
