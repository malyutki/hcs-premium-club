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

    // PC_001, PC_027, PC_140, a po numerze 999 PC_1000 (Z32b).
    public static function identifierFor(string $prefix, int $number): string
    {
        return $prefix . str_pad((string) $number, 3, '0', STR_PAD_LEFT);
    }

    // Dziennik przechowuje wpisy tak, jak powstały; przy wyświetlaniu dawny identyfikator (HCDS27) ma obecną postać (T38).
    // Identyfikator, który jakieś konto nadal ma (niezgodny z numerem, migracja go nie zmienia), zostaje taki sam.
    /**
     * @param  array<array-key, mixed>|null  $changes
     * @return array<array-key, mixed>|null
     */
    public static function withCurrentIdentifiers(?array $changes): ?array
    {
        $keys = ['identyfikator', 'partner'];
        // Odhaczone zadanie o komplecie albo paczce ma identyfikator w polu "kod"; w innych wpisach to prawdziwy kod zniżkowy.
        if (in_array($changes['typ'] ?? null, ['komplet_gabinetowy', 'paczka_cashback'], true)) {
            $keys[] = 'kod';
        }
        foreach ($keys as $key) {
            if (is_string($changes[$key] ?? null) && preg_match('/^HCDS([1-9]\d*)$/', $changes[$key], $match) === 1
                && ! self::query()->where('identifier', $changes[$key])->exists()) {
                $changes[$key] = self::identifierFor('PC_', (int) $match[1]);
            }
        }

        return $changes;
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
