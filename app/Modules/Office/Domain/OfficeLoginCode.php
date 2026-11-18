<?php

declare(strict_types=1);

namespace App\Modules\Office\Domain;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class OfficeLoginCode extends Model
{
    protected $table = 'office_login_codes';

    protected $fillable = [
        'code_hmac',
        'expires_at',
    ];

    protected $hidden = [
        'code_hmac',
    ];

    protected $attributes = [
        'attempts' => 0,
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'used_at' => 'immutable_datetime',
            'attempts' => 'integer',
        ];
    }

    /** @return BelongsTo<OfficeUser, $this> */
    public function officeUser(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class);
    }
}
