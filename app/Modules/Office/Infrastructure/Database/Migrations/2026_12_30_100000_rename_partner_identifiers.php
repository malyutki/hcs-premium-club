<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Z32b (29.12.2026): identyfikator HCDS27 staje się PC_027, numer zostaje. Zadania Biura niosą identyfikator w payload.code.
// Dziennik zostaje bez zmian: to zapis tego, co było.
return new class extends Migration
{
    private const array TASK_TYPES = ['komplet_gabinetowy', 'paczka_cashback'];

    public function up(): void
    {
        $this->rename('/^HCDS([1-9]\d*)$/', static fn (int $number): string => sprintf('PC_%03d', $number));

        // Zapisany dawny prefiks ustępuje domyślnemu z config/hcds.php; zapisana lista dawnych prefiksów dostaje HCDS (T29).
        DB::table('settings')->where('key', 'identifier_prefix')->get()
            ->filter(static fn (object $row): bool => json_decode((string) $row->value, true) === 'HCDS')
            ->each(static fn (object $row): int => DB::table('settings')->where('key', $row->key)->delete());
        $past = DB::table('settings')->where('key', 'identifier_past_prefixes')->value('value');
        if ($past !== null) {
            $prefixes = array_values(array_unique([...(array) json_decode((string) $past, true), 'HCDS']));
            DB::table('settings')->where('key', 'identifier_past_prefixes')->update(['value' => json_encode($prefixes)]);
        }
    }

    public function down(): void
    {
        $this->rename('/^PC_(\d{3,})$/', static fn (int $number): string => 'HCDS' . $number);
    }

    // Konto i zadania osobno: zadanie może zostać po usuniętym koncie, a przerwaną migrację można uruchomić ponownie.
    private function rename(string $pattern, Closure $to): void
    {
        foreach (DB::table('partners')->whereNotNull('identifier')->orderBy('id')->get(['id', 'identifier', 'identifier_number']) as $partner) {
            if (preg_match($pattern, (string) $partner->identifier, $match) === 1 && (int) $match[1] === (int) $partner->identifier_number) {
                DB::table('partners')->where('id', $partner->id)->update(['identifier' => $to((int) $match[1])]);
            }
        }

        // Konto, którego identyfikator nie zgadza się z numerem, zostaje bez zmian, więc jego zadania też.
        $kept = DB::table('partners')->whereNotNull('identifier')->pluck('identifier')->all();
        foreach (DB::table('office_tasks')->whereIn('type', self::TASK_TYPES)->whereNotNull('payload')->get(['id', 'payload']) as $task) {
            $payload = (array) json_decode((string) $task->payload, true);
            if (is_string($payload['code'] ?? null) && ! in_array($payload['code'], $kept, true) && preg_match($pattern, $payload['code'], $match) === 1) {
                DB::table('office_tasks')->where('id', $task->id)->update(['payload' => json_encode(['code' => $to((int) $match[1])] + $payload)]);
            }
        }
    }
};
