@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Stránkování" class="flex flex-wrap items-center justify-between gap-4">
        <p class="text-sm text-muted">
            @if ($paginator->firstItem())
                {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} z {{ $paginator->total() }}
            @else
                {{ $paginator->count() }} z {{ $paginator->total() }}
            @endif
        </p>
        <div class="flex flex-wrap gap-1.5">
            @if ($paginator->onFirstPage())
                <span class="px-page off" aria-disabled="true" aria-label="Předchozí">&lt;</span>
            @else
                <a class="px-page" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Předchozí">&lt;</a>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="px-page off" aria-hidden="true">…</span>
                @endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span class="px-page on" aria-current="page">{{ $page }}</span>
                        @else
                            <a class="px-page" href="{{ $url }}" aria-label="Stránka {{ $page }}">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a class="px-page" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Další">&gt;</a>
            @else
                <span class="px-page off" aria-disabled="true" aria-label="Další">&gt;</span>
            @endif
        </div>
    </nav>
@endif
