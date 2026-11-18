<?php

declare(strict_types=1);

namespace App\Modules\Academy\Domain;

use App\Modules\SharedKernel\Domain\EmailAddress;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

// Lista oczekujących Akademii: osobna tabela, administratorem danych jest PPBHC (plik 03).
final class AcademyWaitlistEntry extends Model
{
    protected $table = 'academy_waitlist';

    protected $fillable = [
        'email',
        'miasto',
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'utm_content',
        'consent_text_version',
    ];

    protected function email(): Attribute
    {
        return Attribute::make(set: static fn (?string $value): ?string => EmailAddress::normalize($value));
    }
}
