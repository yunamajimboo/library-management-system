@if ($paginator->hasPages() || $paginator->total() > 0)
<div class="pagination">
    <small>Showing {{ $paginator->firstItem() ?? 0 }}–{{ $paginator->lastItem() ?? 0 }} of {{ number_format($paginator->total()) }}</small>
    @if ($paginator->hasPages())
    <div class="pages">
        @if ($paginator->onFirstPage())<span class="p disabled">‹</span>@else<a href="{{ $paginator->previousPageUrl() }}">‹</a>@endif
        @foreach ($elements as $element)
            @if (is_string($element))<span class="p disabled">{{ $element }}</span>@endif
            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())<span class="p current">{{ $page }}</span>@else<a href="{{ $url }}">{{ $page }}</a>@endif
                @endforeach
            @endif
        @endforeach
        @if ($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}">›</a>@else<span class="p disabled">›</span>@endif
    </div>
    @endif
</div>
@endif
