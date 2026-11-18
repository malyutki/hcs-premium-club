<?php

declare(strict_types=1);

namespace App\Modules\Academy\Application;

use App\Modules\Academy\Domain\AcademyWaitlistEntry;
use App\Modules\SharedKernel\Domain\EmailAddress;

// Zapis na listę oczekujących Akademii (plan etapu B 5.2). Ponowny zapis tego samego adresu aktualizuje miasto, UTM i datę.
final class JoinWaitlist
{
    private const array UTM = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content'];

    /** @param array<string, mixed> $data dane po walidacji */
    public function handle(array $data, string $consentTextVersion): void
    {
        $values = ['miasto' => $data['miasto'] ?? null, 'consent_text_version' => $consentTextVersion];
        // UTM nadpisujemy tylko nowymi wartościami: wejście bez UTM nie kasuje źródła z pierwszego zapisu.
        $utm = array_filter(array_intersect_key($data, array_flip(self::UTM)), static fn (mixed $value): bool => $value !== null && $value !== '');
        if ($utm !== []) {
            $values += array_fill_keys(self::UTM, null);
            $values = array_merge($values, $utm);
        }

        $entry = AcademyWaitlistEntry::query()->updateOrCreate(['email' => EmailAddress::normalize((string) $data['email'])], $values);
        if (! $entry->wasRecentlyCreated && ! $entry->wasChanged()) {
            $entry->touch();
        }
    }
}
