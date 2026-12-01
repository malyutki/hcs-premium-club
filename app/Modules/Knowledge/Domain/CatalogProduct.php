<?php

declare(strict_types=1);

namespace App\Modules\Knowledge\Domain;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Produkt PNB po stronie HCDS (slug ze sklepu). W etapie C dojdą punkty i stawki, importowane spoza repozytorium.
 *
 * @property int $id
 * @property string $shop_slug
 * @property string $name
 * @property bool $is_shot
 * @property int $position
 * @property list<string>|null $problem_tags
 * @property bool $active
 */
final class CatalogProduct extends Model
{
    protected $table = 'catalog_products';

    protected $fillable = ['problem_tags'];

    protected function casts(): array
    {
        return [
            'is_shot' => 'boolean',
            'position' => 'integer',
            'problem_tags' => 'array',
            'active' => 'boolean',
        ];
    }

    /** @param Builder<self> $query */
    public function scopeListed(Builder $query): void
    {
        $query->where('active', true)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<LibraryFile, $this> */
    public function libraryFiles(): HasMany
    {
        return $this->hasMany(LibraryFile::class, 'product_id');
    }

    /** @return list<string> */
    public function tags(): array
    {
        return array_values(array_filter(array_map('strval', $this->problem_tags ?? []), static fn (string $tag): bool => $tag !== ''));
    }

    // Tekst, w którym szuka wyszukiwarka Biblioteki: nazwa i tagi problemów, znormalizowane (searchText).
    public function searchText(): string
    {
        return self::normalize($this->name . ' ' . implode(' ', $this->tags()));
    }

    // Wyszukiwanie po nazwie produktu i po problemie: każde słowo zapytania, w dowolnej kolejności, musi wystąpić
    // w nazwie albo w tagach. Bez wielkości liter, polskich znaków i separatorów ("d3k2", "omega 3", "post dial").
    // Ten sam algorytm jest w resources/js/panel.js (filtr w trakcie pisania).
    public function matches(string $query): bool
    {
        return self::textMatches($this->searchText(), $query);
    }

    public static function textMatches(string $searchText, string $query): bool
    {
        $compact = str_replace(' ', '', $searchText);
        foreach (array_filter(explode(' ', self::normalize($query))) as $token) {
            if (! str_contains($searchText, $token) && ! str_contains($compact, $token)) {
                return false;
            }
        }

        return true;
    }

    // Małe litery, bez polskich znaków; wszystko poza literami a-z i cyframi (także +, -, spacja twarda) to jedna spacja.
    public static function normalize(string $text): string
    {
        $text = mb_strtolower($text, 'UTF-8');
        $text = strtr($text, ['ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n', 'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z']);

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $text));
    }
}
