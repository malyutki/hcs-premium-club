<?php

declare(strict_types=1);

namespace App\Modules\Partners\Domain;

use App\Modules\SharedKernel\Domain\EmailAddress;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;

final class Partner extends Authenticatable
{
    public const string LEVEL_REGISTERED = 'registered_partner';

    // Sześć opcji pola "Zawód" z formularza v1 (partials/rejestracja.blade.php), w tej samej kolejności.
    public const array PROFESSIONS = ['dietetyk kliniczny', 'dietetyk sportowy', 'trener', 'fizjoterapeuta', 'farmaceuta', 'inny'];

    protected $table = 'partners';

    // Bez "zapamiętaj mnie": tabela nie ma kolumny remember_token.
    protected $rememberTokenName = '';

    // Tylko pola wpisywane przez osobę; stan profilu, identyfikator i zgody ustawia aplikacja.
    protected $fillable = [
        'imie_nazwisko',
        'email',
        'password',
        'zawod',
        'profil_url',
        'telefon',
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'utm_content',
    ];

    protected $hidden = [
        'password',
    ];

    protected $attributes = [
        'profile_status' => 'nowy',
        'excluded' => false,
        'level' => self::LEVEL_REGISTERED,
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'email_verified_at' => 'immutable_datetime',
            'profile_status' => ProfileStatus::class,
            'excluded' => 'boolean',
            'identifier_number' => 'integer',
            'regulamin_accepted_at' => 'immutable_datetime',
            'consents_version' => 'integer',
            'apz_declared_at' => 'immutable_datetime',
            'data_consent_at' => 'immutable_datetime',
            'newsletter_consent_at' => 'immutable_datetime',
            'deletion_requested_at' => 'immutable_datetime',
            'invited_at' => 'immutable_datetime',
        ];
    }

    protected function email(): Attribute
    {
        return Attribute::make(set: static fn (?string $value): ?string => EmailAddress::normalize($value));
    }

    /** @return HasOne<PartnerBilling, $this> */
    public function billing(): HasOne
    {
        return $this->hasOne(PartnerBilling::class);
    }

    /** @return HasMany<DiscountCode, $this> */
    public function discountCodes(): HasMany
    {
        return $this->hasMany(DiscountCode::class);
    }

    public function hasVerifiedEmail(): bool
    {
        return $this->email_verified_at !== null;
    }

    // Osobę dodaną przez Biuro sprawdziło już Biuro, więc jej profil i kod zatwierdza się bez potwierdzonego adresu.
    public function canBeApproved(): bool
    {
        return $this->hasVerifiedEmail() || $this->invited_at !== null;
    }

    // Konto dodane przez Biuro, na które osoba jeszcze nie weszła: bez jej hasła i zgód nie ma dostępu do Panelu.
    public function invitationPending(): bool
    {
        return $this->invited_at !== null && $this->regulamin_accepted_at === null;
    }

    // Odrzucony, wykluczony albo zamknięty profil: Panel pokazuje tylko informację i kontakt (plan etapu B, 5.3).
    public function isLockedOut(): bool
    {
        return $this->excluded
            || in_array($this->profile_status, [ProfileStatus::Odrzucony, ProfileStatus::Zamkniety], true);
    }

    // Kod, który działa w sklepie (najwyżej jeden).
    public function activeCode(): ?DiscountCode
    {
        return $this->discountCodes()->where('status', DiscountCodeStatus::Aktywny)->latest('id')->first();
    }

    // Propozycja czekająca na Biuro albo odesłana do poprawy: pierwszy kod albo zmiana kodu.
    public function pendingCode(): ?DiscountCode
    {
        return $this->discountCodes()
            ->whereIn('status', [DiscountCodeStatus::Proponowany, DiscountCodeStatus::DoPoprawy])
            ->latest('id')
            ->first();
    }
}
