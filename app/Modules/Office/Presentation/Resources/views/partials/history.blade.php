{{-- Wpisy dziennika: $entries; opcjonalnie $officeNames, $partnerLabels (etykiety kont), $showSubject. --}}
@php
    $d = $t['dziennik'];
    $officeNames = $officeNames ?? [];
    $partnerLabels = $partnerLabels ?? [];
    $who = static function ($entry) use ($d, $officeNames, $partnerLabels): string {
        $type = $d['typy'][$entry->actor_type] ?? (string) $entry->actor_type;
        $name = match ($entry->actor_type) {
            'office_user' => $officeNames[$entry->actor_id] ?? null,
            'partner' => $partnerLabels[$entry->actor_id] ?? null,
            default => null,
        };

        return trim($type . ($name !== null ? ': ' . $name : ($entry->actor_id !== null ? ' #' . $entry->actor_id : '')));
    };
@endphp
<div class="hc-office-scroll">
    <table class="hc-office-table">
        <thead>
            <tr>
                <th scope="col">{{ $d['kolumny']['kiedy'] }}</th>
                <th scope="col">{{ $d['kolumny']['kto'] }}</th>
                <th scope="col">{{ $d['kolumny']['co'] }}</th>
                @if ($showSubject ?? false)
                    <th scope="col">{{ $d['kolumny']['czego'] }}</th>
                @endif
                <th scope="col">{{ $d['kolumny']['zmiany'] }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($entries as $entry)
                <tr>
                    <td class="hc-office-nowrap">{{ $entry->created_at?->timezone('Europe/Warsaw')->format('d.m.Y H:i:s') }}</td>
                    <td>{{ $who($entry) }}</td>
                    <td>{{ $d['akcje'][$entry->action] ?? $entry->action }}</td>
                    @if ($showSubject ?? false)
                        <td>
                            @if ($entry->subject_type !== null)
                                {{ $d['typy'][$entry->subject_type] ?? $entry->subject_type }}
                                @if ($entry->subject_type === 'partner' && $entry->subject_id !== null)
                                    <a class="hc-link" href="/biuro/partnerzy/{{ $entry->subject_id }}">{{ $partnerLabels[$entry->subject_id] ?? '#' . $entry->subject_id }}</a>
                                @elseif ($entry->subject_id !== null)
                                    #{{ $entry->subject_id }}
                                @endif
                            @endif
                        </td>
                    @endif
                    <td>
                        @if ($entry->changes !== null)
                            <code class="hc-office-json">{{ json_encode(\App\Modules\Partners\Domain\Partner::withCurrentIdentifiers($entry->changes), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</code>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
