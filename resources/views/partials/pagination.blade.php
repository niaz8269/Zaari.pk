@if ($paginator->hasPages())
<nav class="mt-14 flex items-center justify-center gap-1 text-sm" role="navigation" aria-label="Pagination">
    @if ($paginator->onFirstPage())
        <span class="px-3 py-2 text-mute/50">Prev</span>
    @else
        <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="px-3 py-2 hover:text-gold-deep">Prev</a>
    @endif
    @foreach ($elements as $element)
        @if (is_string($element))<span class="px-2 text-mute">{{ $element }}</span>@endif
        @if (is_array($element))
            @foreach ($element as $page => $url)
                @if ($page == $paginator->currentPage())
                    <span aria-current="page" class="bg-ink px-3.5 py-2 text-ivory">{{ $page }}</span>
                @else
                    <a href="{{ $url }}" class="px-3.5 py-2 hover:bg-beige">{{ $page }}</a>
                @endif
            @endforeach
        @endif
    @endforeach
    @if ($paginator->hasMorePages())
        <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="px-3 py-2 hover:text-gold-deep">Next</a>
    @else
        <span class="px-3 py-2 text-mute/50">Next</span>
    @endif
</nav>
@endif
