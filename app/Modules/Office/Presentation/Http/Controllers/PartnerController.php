<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Http\Controllers;

use App\Modules\Office\Application\PersonData;
use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Office\Presentation\Support\CsvDownload;
use App\Modules\Office\Application\AssignPartnerCode;
use App\Modules\Partners\Application\PartnerInvitation;
use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Domain\ProfileStatus;
use App\Modules\SharedKernel\Application\AuditLog;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Partnerzy (plik 02, rozdział 15): lista z identyfikatorem, kodem, stanem, poziomem, datą rejestracji i UTM,
// filtr stanu, karta Partnera z historią konta z dziennika, eksport CSV (każdy zapisany w dzienniku).
final class PartnerController
{
    public const string FILTER_EXCLUDED = 'wykluczeni';

    private const int PER_PAGE = 50;

    public function index(Request $request): View
    {
        [$status, $search] = self::filters($request);

        $partners = self::query($status, $search)->paginate(self::PER_PAGE)->withQueryString();

        return view('office::partners.index', [
            'partners' => $partners,
            // Punkty bieżącego miesiąca z księgi (plik 02, rozdział 15: lista z poziomem i punktami).
            'points' => \App\Modules\Programme\Domain\LedgerEntry::query()->whereIn('partner_id', $partners->getCollection()->modelKeys())
                ->where('month', \App\Modules\Programme\Application\MonthClosings::currentMonth())
                ->groupBy('partner_id')->selectRaw('partner_id, SUM(points_tenths) AS points')->pluck('points', 'partner_id'),
            'status' => $status,
            'search' => $search,
        ]);
    }

    public function show(Partner $partner, PersonData $personData): View
    {
        $partner->load(['billing', 'discountCodes']);
        $codeIds = $partner->discountCodes->modelKeys();

        return view('office::partners.show', [
            'partner' => $partner,
            'history' => $personData->historyForView($partner),
            'levels' => MonthClosingController::historyOf($partner),
            'levelNow' => \App\Modules\Programme\Application\MonthClosings::levelIn((int) $partner->getKey(), \App\Modules\Programme\Application\MonthClosings::currentMonth()),
            'months' => [\App\Modules\Programme\Application\MonthClosings::currentMonth(), \App\Modules\Programme\Domain\PartnerMonth::next(\App\Modules\Programme\Application\MonthClosings::currentMonth())],
            'shopCodes' => DiscountCode::query()->where('status', DiscountCodeStatus::SklepBezKonta)->orderBy('code')->pluck('code'),
            'canAssignCode' => AssignPartnerCode::partnerProblem($partner) === null,
            'activeCode' => $partner->activeCode(),
            'invitation' => $partner->invitationPending() && ! $partner->isLockedOut() ? PartnerInvitation::url($partner) : null,
            'tasks' => OfficeTask::query()
                ->where(static fn (Builder $q): Builder => $q
                    ->where(static fn (Builder $inner): Builder => $inner->where('subject_type', $partner->getMorphClass())->where('subject_id', $partner->getKey()))
                    ->when($codeIds !== [], static fn (Builder $inner): Builder => $inner->orWhere(
                        static fn (Builder $codes): Builder => $codes->where('subject_type', (new DiscountCode())->getMorphClass())->whereIn('subject_id', $codeIds),
                    )))
                ->with('doneBy')
                ->latest('id')
                ->get(),
        ]);
    }

    // POST /biuro/partnerzy/eksport: CSV z tymi samymi filtrami co lista.
    public function export(Request $request, AuditLog $auditLog): StreamedResponse
    {
        [$status, $search] = self::filters($request);
        $query = self::query($status, $search);
        $user = $request->user('office');
        assert($user instanceof OfficeUser);
        $auditLog->record($user, 'office.partners_exported', null, array_filter(['filtr' => $status, 'szukaj' => $search !== null, 'wiersze' => (clone $query)->count()]), $request->ip());

        $header = ['ID', 'Imię i nazwisko', 'E-mail', 'Telefon', 'Zawód', 'Link do profilu', 'Identyfikator', 'Kod zniżkowy', 'Stan kodu', 'Stan profilu', 'Wykluczenie',
            'Poziom', 'E-mail potwierdzony', 'Data rejestracji', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content'];

        return CsvDownload::make('partnerzy', (static function () use ($header, $query): \Generator {
            yield $header;
            foreach ($query->reorder()->lazyById(200) as $partner) {
                $code = self::currentCode($partner);
                yield [
                    $partner->getKey(), $partner->imie_nazwisko, $partner->email, $partner->telefon, $partner->zawod, $partner->profil_url,
                    $partner->identifier, $code?->code, $code?->status, $partner->profile_status, $partner->excluded ? 'tak' : 'nie',
                    $partner->level, $partner->email_verified_at?->timezone('Europe/Warsaw'), $partner->created_at?->timezone('Europe/Warsaw'),
                    $partner->utm_source, $partner->utm_medium, $partner->utm_campaign, $partner->utm_content,
                ];
            }
        })());
    }

    // Kod pokazywany przy Partnerze: działający, a bez niego najnowsza propozycja.
    public static function currentCode(Partner $partner): ?DiscountCode
    {
        $codes = $partner->relationLoaded('discountCodes') ? $partner->discountCodes : $partner->discountCodes()->get();

        return $codes->sortByDesc('id')->first(static fn (DiscountCode $code): bool => $code->status === DiscountCodeStatus::Aktywny)
            ?? $codes->sortByDesc('id')->first(static fn (DiscountCode $code): bool => in_array($code->status, [DiscountCodeStatus::Proponowany, DiscountCodeStatus::DoPoprawy], true))
            ?? $codes->sortByDesc('id')->first();
    }

    /** @return array{0: string|null, 1: string|null} */
    private static function filters(Request $request): array
    {
        $status = $request->input('status');
        $allowed = [...array_map(static fn (ProfileStatus $s): string => $s->value, ProfileStatus::cases()), self::FILTER_EXCLUDED];
        $status = is_string($status) && in_array($status, $allowed, true) ? $status : null;

        $search = $request->input('szukaj');
        $search = is_string($search) && trim($search) !== '' ? mb_substr(trim($search), 0, 100) : null;

        return [$status, $search];
    }

    /** @return Builder<Partner> */
    private static function query(?string $status, ?string $search): Builder
    {
        return Partner::query()
            ->with('discountCodes')
            ->when($status === self::FILTER_EXCLUDED, static fn (Builder $q): Builder => $q->where('excluded', true))
            ->when($status !== null && $status !== self::FILTER_EXCLUDED, static fn (Builder $q): Builder => $q->where('profile_status', $status))
            ->when($search !== null, static function (Builder $q) use ($search): Builder {
                $like = '%' . mb_strtolower($search) . '%';
                $code = mb_strtoupper($search);

                return $q->where(static fn (Builder $inner): Builder => $inner
                    ->whereRaw('LOWER(imie_nazwisko) LIKE ?', [$like])
                    ->orWhere('email', 'like', $like)
                    ->orWhere('identifier', $code)
                    ->orWhereHas('discountCodes', static fn (Builder $codes): Builder => $codes->where('code', $code)));
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }
}
