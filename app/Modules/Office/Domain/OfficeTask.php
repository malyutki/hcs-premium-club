<?php

declare(strict_types=1);

namespace App\Modules\Office\Domain;

use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

final class OfficeTask extends Model
{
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
        ];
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

    // Któreś zadanie zakładania kodu (pierwszy kod albo para "załóż nowy" i "wyłącz stary" przy zmianie) jest już odhaczone,
    // nie anulowane: kod jest albo może być w sklepie, a stary kod mógł z niego zniknąć. Odesłać do poprawy już nie można.
    public static function setupStarted(DiscountCode $code): bool
    {
        foreach (self::setupTasks($code) as $setup) {
            if ($setup->isCancelled()) {
                continue;
            }
            if ($setup->isDone()) {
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

    // Zadanie "załóż w sklepie" dla kodu odhaczone, nie anulowane: kod jest albo może być w sklepie.
    public static function createdInShop(DiscountCode $code): bool
    {
        return self::setupTasks($code)->contains(static fn (self $task): bool => $task->isDone() && ! $task->isCancelled());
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
