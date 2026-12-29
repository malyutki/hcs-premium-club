<?php

declare(strict_types=1);

namespace App\Modules\Office\Domain;

use App\Modules\Office\Infrastructure\Queue\RunShopCodeTasksJob;
use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\Partners\Domain\Partner;
use App\Modules\SharedKernel\Domain\ShopCodeResult;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\DB;

final class OfficeTask extends Model
{
    // Kto załatwia zadanie w sklepie PNB (kolumna shop_mode); puste: człowiek, jak przed automatem.
    public const string SHOP_AUTO = 'auto';

    // Sklep odmówił: automat czeka na decyzję Biura.
    public const string SHOP_STOPPED = 'stop';

    public const string SHOP_MANUAL = 'reczne';

    protected $table = 'office_tasks';

    protected $fillable = [
        'type',
        'payload',
    ];

    protected function casts(): array
    {
        return [
            'type' => OfficeTaskType::class,
            'payload' => 'array',
            'done_at' => 'immutable_datetime',
            'shop_started_at' => 'immutable_datetime',
            'shop_next_attempt_at' => 'immutable_datetime',
            'done_by_system' => 'boolean',
        ];
    }

    public static function shopAutomationEnabled(): bool
    {
        return (bool) config('hcds.shop_codes_auto');
    }

    /**
     * Zadanie sklepu dla kodu. Przy włączonym automacie prowadzi je automat, zaraz po zapisaniu transakcji.
     *
     * @param array<string, mixed> $payload
     */
    public static function createForShop(OfficeTaskType $type, DiscountCode $code, array $payload = []): self
    {
        $task = new self(['type' => $type, 'payload' => ['code' => $code->code] + $payload]);
        $task->subject()->associate($code);
        if (self::shopAutomationEnabled()) {
            $task->forceFill(['shop_mode' => self::SHOP_AUTO]);
            self::runShopTasksAfterCommit();
        }
        $task->save();

        return $task;
    }

    public static function runShopTasksAfterCommit(): void
    {
        DB::afterCommit(static fn () => dispatch(new RunShopCodeTasksJob()));
    }

    // Zadanie razem z wierszami, od których zależy, zawsze w tej samej kolejności co zamknięcie konta (Partner, kody,
    // zadanie): dwie operacje naraz nie blokują się nawzajem i nie mijają. Wywoływać wewnątrz transakcji.
    public static function lockWithCodes(self $task): self
    {
        if ($task->subject_type === (new DiscountCode())->getMorphClass() && $task->subject_id !== null) {
            $partnerId = DiscountCode::query()->whereKey($task->subject_id)->value('partner_id');
            if ($partnerId !== null) {
                Partner::query()->whereKey($partnerId)->lockForUpdate()->first();
                DiscountCode::query()->where('partner_id', $partnerId)->orderBy('id')->lockForUpdate()->get();
            } else {
                DiscountCode::query()->whereKey($task->subject_id)->lockForUpdate()->first();
            }
        }

        return self::query()->whereKey($task->getKey())->lockForUpdate()->firstOrFail();
    }

    // Zadanie prowadzi automat (także zatrzymany odmową sklepu): człowiek go nie odhacza, dopóki nie przejmie go przyciskiem.
    public function isAutomatic(): bool
    {
        return self::shopAutomationEnabled() && in_array($this->shop_mode, [self::SHOP_AUTO, self::SHOP_STOPPED], true);
    }

    // Ostatnia próba nie dała odpowiedzi i automat ją ponowi (inaczej niż przy odmowie sklepu).
    public function willRetry(): bool
    {
        return in_array($this->shop_error, [ShopCodeResult::NO_ANSWER, ShopCodeResult::CONFIGURATION], true);
    }

    // Zatwierdzony kod zakłada teraz automat, a nie człowiek.
    public static function setupIsAutomatic(DiscountCode $code): bool
    {
        return self::openFor(OfficeTaskType::ZalozKodWSklepie, $code)->first()?->isAutomatic() ?? false;
    }

    // "Wyłącz stary kod" przy zmianie: automat czeka, aż nowy kod będzie w sklepie.
    public function waitsForNewCode(): bool
    {
        if ($this->type !== OfficeTaskType::WylaczKodWSklepie || ! isset($this->payload['replacement_code_id'])) {
            return false;
        }
        $setup = self::query()->find($this->payload['pair_task_id'] ?? 0);

        return $setup !== null && ! $setup->isDone();
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Otwarte zadania danego rodzaju dla wiersza (np. kodu zniżkowego).
     *
     * @return Builder<self>
     */
    public static function openFor(OfficeTaskType $type, Model $subject): Builder
    {
        return self::query()
            ->where('type', $type)
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->whereNull('done_at');
    }

    // Biuro zatwierdziło propozycję i zakłada ją w sklepie: kod wciąż "proponowany" i ma nieanulowane zadanie "załóż"
    // (otwarte albo odhaczone przy zmianie kodu, gdy czeka drugie zadanie). Od tej chwili Partner nie poprawia już tej propozycji.
    // Anulowane zakładanie albo kod w innym stanie (odesłany, odrzucony, działający) nie blokuje Partnera.
    public static function setupInProgress(DiscountCode $code): bool
    {
        if ($code->status !== DiscountCodeStatus::Proponowany) {
            return false;
        }

        return self::setupTasks($code)->contains(static fn (self $task): bool => ! $task->isCancelled());
    }

    // Któreś zadanie zakładania kodu (pierwszy kod albo para "załóż nowy" i "wyłącz stary" przy zmianie) jest już odhaczone
    // albo automat zapytał o nie sklep (shop_started_at), nie anulowane: kod jest albo może być w sklepie, a stary kod mógł z niego zniknąć. Odesłać do poprawy już nie można.
    public static function setupStarted(DiscountCode $code): bool
    {
        foreach (self::setupTasks($code) as $setup) {
            if ($setup->isCancelled()) {
                continue;
            }
            if ($setup->isDone() || $setup->shop_started_at !== null) {
                return true;
            }
            $pairId = $setup->payload['pair_task_id'] ?? null;
            $pair = is_int($pairId) ? self::query()->find($pairId) : null;
            if ($pair !== null && $pair->isDone() && ! $pair->isCancelled() && ($pair->payload['replacement_code_id'] ?? null) === $code->getKey()) {
                return true;
            }
        }

        return false;
    }

    // Zadanie "wyłącz w sklepie" dla kodu odhaczone, nie anulowane: kodu nie ma już w sklepie.
    public static function removedFromShop(DiscountCode $code): bool
    {
        return self::query()
            ->where('type', OfficeTaskType::WylaczKodWSklepie)
            ->where('subject_type', $code->getMorphClass())
            ->where('subject_id', $code->getKey())
            ->whereNotNull('done_at')
            ->get()
            ->contains(static fn (self $task): bool => ! $task->isCancelled());
    }

    // Zadanie "załóż w sklepie" dla kodu odhaczone albo rozpoczęte przez automat, nie anulowane: kod jest albo może być w sklepie.
    public static function createdInShop(DiscountCode $code): bool
    {
        return self::setupTasks($code)->contains(static fn (self $task): bool => ($task->isDone() || $task->shop_started_at !== null || $task->shop_error === 'inactive') && ! $task->isCancelled());
    }

    /** @return Collection<int, self> */
    private static function setupTasks(DiscountCode $code): Collection
    {
        return self::query()
            ->where('type', OfficeTaskType::ZalozKodWSklepie)
            ->where('subject_type', $code->getMorphClass())
            ->where('subject_id', $code->getKey())
            ->orderBy('id')
            ->get();
    }

    public function isCancelled(): bool
    {
        return (bool) ($this->payload['cancelled'] ?? false);
    }

    public function isDone(): bool
    {
        return $this->done_at !== null;
    }

    /** @return BelongsTo<OfficeUser, $this> */
    public function doneBy(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'done_by');
    }
}
