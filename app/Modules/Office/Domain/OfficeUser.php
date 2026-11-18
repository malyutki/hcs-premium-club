<?php

declare(strict_types=1);

namespace App\Modules\Office\Domain;

use App\Modules\SharedKernel\Domain\EmailAddress;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

final class OfficeUser extends Authenticatable
{
    protected $table = 'office_users';

    // Bez "zapamiętaj mnie": tabela nie ma kolumny remember_token.
    protected $rememberTokenName = '';

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
    ];

    protected $hidden = [
        'password',
    ];

    protected $attributes = [
        'role' => 'biuro',
        'failed_attempts' => 0,
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => OfficeRole::class,
            'failed_attempts' => 'integer',
            'locked_until' => 'immutable_datetime',
        ];
    }

    protected function email(): Attribute
    {
        return Attribute::make(set: static fn (?string $value): ?string => EmailAddress::normalize($value));
    }

    // Blokada po 10 błędach hasła albo kodu łącznie (plan etapu B, 5.6).
    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    /** @return HasMany<OfficeLoginCode, $this> */
    public function loginCodes(): HasMany
    {
        return $this->hasMany(OfficeLoginCode::class);
    }
}
