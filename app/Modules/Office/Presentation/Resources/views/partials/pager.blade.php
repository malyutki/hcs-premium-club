{{-- Poprzednia i następna strona listy: $paginator (LengthAwarePaginator). --}}
@if ($paginator->hasPages())
    <nav class="hc-office-pager" aria-label="{{ strtr($t['partnerzy']['strona'], ['{strona}' => $paginator->currentPage(), '{stron}' => $paginator->lastPage()]) }}">
        @if ($paginator->previousPageUrl())
            <a class="hc-link" href="{{ $paginator->previousPageUrl() }}" rel="prev">{{ $t['partnerzy']['poprzednia'] }}</a>
        @endif
        <span class="hc-small">{{ strtr($t['partnerzy']['strona'], ['{strona}' => $paginator->currentPage(), '{stron}' => $paginator->lastPage()]) }}</span>
        @if ($paginator->nextPageUrl())
            <a class="hc-link" href="{{ $paginator->nextPageUrl() }}" rel="next">{{ $t['partnerzy']['nastepna'] }}</a>
        @endif
    </nav>
@endif
