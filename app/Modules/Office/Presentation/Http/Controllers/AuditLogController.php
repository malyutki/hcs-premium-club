<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Http\Controllers;

use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Partners\Domain\Partner;
use App\Modules\SharedKernel\Domain\AuditLogEntry;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

// Dziennik działań: filtr po tym, czego wpis dotyczy (subject), i po tym, kto działał (actor). Najnowsze na górze.
final class AuditLogController
{
    public const array TYPES = ['partner', 'discount_code', 'office_user', 'office_task', 'academy_waitlist_entry', 'program_document', 'system'];

    private const int PER_PAGE = 100;

    public function __invoke(Request $request): View
    {
        $filters = [
            'subject_type' => self::type($request->query('subject_type')),
            'subject_id' => self::id($request->query('subject_id')),
            'actor_type' => self::type($request->query('actor_type')),
            'actor_id' => self::id($request->query('actor_id')),
        ];

        $entries = AuditLogEntry::query()
            ->when($filters['subject_type'] !== null, static fn (Builder $q): Builder => $q->where('subject_type', $filters['subject_type']))
            ->when($filters['subject_id'] !== null, static fn (Builder $q): Builder => $q->where('subject_id', $filters['subject_id']))
            ->when($filters['actor_type'] !== null, static fn (Builder $q): Builder => $q->where('actor_type', $filters['actor_type']))
            ->when($filters['actor_id'] !== null, static fn (Builder $q): Builder => $q->where('actor_id', $filters['actor_id']))
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $officeIds = $entries->getCollection()->where('actor_type', 'office_user')->pluck('actor_id')->filter()->unique()->all();
        $partnerIds = $entries->getCollection()->flatMap(static fn (AuditLogEntry $entry): array => array_filter([
            $entry->actor_type === 'partner' ? $entry->actor_id : null,
            $entry->subject_type === 'partner' ? $entry->subject_id : null,
        ]))->unique()->all();

        return view('office::audit', [
            'entries' => $entries,
            'filters' => $filters,
            'officeNames' => OfficeUser::query()->whereKey($officeIds)->pluck('name', 'id')->all(),
            'partnerLabels' => Partner::query()->whereKey($partnerIds)->get(['id', 'identifier', 'imie_nazwisko'])
                ->mapWithKeys(static fn (Partner $p): array => [$p->id => $p->identifier ?? $p->imie_nazwisko])->all(),
        ]);
    }

    private static function type(mixed $value): ?string
    {
        return is_string($value) && in_array($value, self::TYPES, true) ? $value : null;
    }

    private static function id(mixed $value): ?int
    {
        return is_string($value) && preg_match('/^\d{1,18}$/', $value) === 1 ? (int) $value : null;
    }
}
