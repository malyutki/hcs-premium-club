<?php

declare(strict_types=1);

namespace App\Modules\Partners\Domain;

use Illuminate\Database\Eloquent\Model;

final class IdentifierCounter extends Model
{
    protected $table = 'identifier_counter';

    protected $primaryKey = 'prefix';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = [
        'prefix',
        'last_number',
    ];

    protected function casts(): array
    {
        return [
            'last_number' => 'integer',
        ];
    }
}
