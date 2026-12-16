{{-- Previous / next links for a simplePaginate() list. Used by $items->links('partials.pager'). --}}
@if ($paginator->hasPages())
    <nav class="pager" aria-label="Stránky">
        @if ($paginator->onFirstPage())
            <span class="pager-link" aria-disabled="true">‹ Novější</span>
        @else
            <a class="pager-link" href="{{ $paginator->previousPageUrl() }}" rel="prev">‹ Novější</a>
        @endif
        <span class="pager-page">Strana {{ $paginator->currentPage() }}</span>
        @if ($paginator->hasMorePages())
            <a class="pager-link" href="{{ $paginator->nextPageUrl() }}" rel="next">Starší ›</a>
        @else
            <span class="pager-link" aria-disabled="true">Starší ›</span>
        @endif
    </nav>
@endif
