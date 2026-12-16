@if ($items->previousPageUrl() || $items->nextPageUrl())
    <nav class="head-actions admin-pages" aria-label="Stránky seznamu">
        @if ($items->previousPageUrl())
            <a href="{{ $items->previousPageUrl() }}">Předchozí</a>
        @endif
        <span>Strana {{ $items->currentPage() }}</span>
        @if ($items->nextPageUrl())
            <a href="{{ $items->nextPageUrl() }}">Další</a>
        @endif
    </nav>
@endif
