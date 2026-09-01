<span class="showing" id="al-showing-text">
    Showing {{ $logs->firstItem() ?? 0 }} to {{ $logs->lastItem() ?? 0 }} of {{ number_format($logs->total()) }} entries
</span>
<div class="al-pagination" role="navigation" aria-label="Activity logs pagination">
    @if ($logs->onFirstPage())
        <button disabled aria-label="Previous page" title="Previous page"><i class="fa-solid fa-chevron-left"></i></button>
    @else
        <button data-page="{{ $logs->currentPage() - 1 }}" aria-label="Previous page" title="Go to page {{ $logs->currentPage() - 1 }}"><i class="fa-solid fa-chevron-left"></i></button>
    @endif

    @php
        $current = $logs->currentPage();
        $last = $logs->lastPage();
        $start = max(1, $current - 2);
        $end = min($last, $current + 2);
    @endphp

    @if ($start > 1)
        <button data-page="1" aria-label="Go to page 1">1</button>
        @if ($start > 2)
            <span class="ellipsis" aria-hidden="true">&hellip;</span>
        @endif
    @endif

    @foreach ($logs->getUrlRange($start, $end) as $page => $url)
        <button data-page="{{ $page }}" class="{{ $page == $current ? 'active' : '' }}" aria-label="Go to page {{ $page }}" aria-current="{{ $page == $current ? 'page' : 'false' }}">{{ $page }}</button>
    @endforeach

    @if ($end < $last)
        @if ($end < $last - 1)
            <span class="ellipsis" aria-hidden="true">&hellip;</span>
        @endif
        <button data-page="{{ $last }}" aria-label="Go to page {{ $last }}">{{ number_format($last) }}</button>
    @endif

    @if ($logs->hasMorePages())
        <button data-page="{{ $current + 1 }}" aria-label="Next page" title="Go to page {{ $current + 1 }}"><i class="fa-solid fa-chevron-right"></i></button>
    @else
        <button disabled aria-label="Next page" title="Next page"><i class="fa-solid fa-chevron-right"></i></button>
    @endif
</div>
