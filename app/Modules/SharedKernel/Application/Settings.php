<?php

declare(strict_types=1);

namespace App\Modules\SharedKernel\Application;

use App\Modules\SharedKernel\Domain\Setting;
use InvalidArgumentException;

// Ustawienia Biura: wiersz w tabeli settings nadpisuje wartość domyślną z config/hcds.php (klucz settings).
final class Settings
{
    /** @var array<string, mixed>|null */
    private ?array $stored = null;

    /** @param array<string, mixed> $defaults */
    public function __construct(private readonly array $defaults)
    {
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys($this->defaults);
    }

    public function get(string $key): mixed
    {
        $this->assertKnown($key);
        $stored = $this->stored();

        return array_key_exists($key, $stored) ? $stored[$key] : $this->defaults[$key];
    }

    public function default(string $key): mixed
    {
        $this->assertKnown($key);

        return $this->defaults[$key];
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return array_merge($this->defaults, array_intersect_key($this->stored(), $this->defaults));
    }

    public function set(string $key, mixed $value): void
    {
        $this->assertKnown($key);
        Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        $this->stored = null;
    }

    // Powrót do wartości domyślnej.
    public function forget(string $key): void
    {
        $this->assertKnown($key);
        Setting::query()->whereKey($key)->delete();
        $this->stored = null;
    }

    /** @return array<string, mixed> */
    private function stored(): array
    {
        return $this->stored ??= Setting::query()->get()
            ->mapWithKeys(static fn (Setting $setting): array => [$setting->key => $setting->value])
            ->all();
    }

    private function assertKnown(string $key): void
    {
        if (! array_key_exists($key, $this->defaults)) {
            throw new InvalidArgumentException("Nieznane ustawienie: {$key}");
        }
    }
}
