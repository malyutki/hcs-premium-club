<?php

declare(strict_types=1);

namespace App\Modules\SharedKernel\Domain;

use Illuminate\Database\Eloquent\Model;

final class Setting extends Model
{
    protected $table = 'settings';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'key',
        'value',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'json',
        ];
    }
}
