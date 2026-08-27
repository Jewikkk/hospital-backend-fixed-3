<span class="showing">
    Showing {{ $logs->firstItem() ?? 0 }} to {{ $logs->lastItem() ?? 0 }} of {{ number_format($logs->total()) }} entries
</span>
<div class="al-pagination">
    @if ($logs->onFirstPage())
        <button disabled><i class="fa-solid fa-chevron-left"></i></button>
    @else
        <button data-page="{{ $logs->currentPage() - 1 }}"><i class="fa-solid fa-chevron-left"></i></button>
    @endif

    @foreach ($logs->getUrlRange(max(1, $logs->currentPage() - 2), min($logs->lastPage(), $logs->currentPage() + 2)) as $page => $url)
        <button data-page="{{ $page }}" class="{{ $page == $logs->currentPage() ? 'active' : '' }}">{{ $page }}</button>
    @endforeach

    @if ($logs->currentPage() + 2 < $logs->lastPage())
        <span class="ellipsis">&hellip;</span>
        <button data-page="{{ $logs->lastPage() }}">{{ number_format($logs->lastPage()) }}</button>
    @endif

    @if ($logs->hasMorePages())
        <button data-page="{{ $logs->currentPage() + 1 }}"><i class="fa-solid fa-chevron-right"></i></button>
    @else
        <button disabled><i class="fa-solid fa-chevron-right"></i></button>
    @endif
</div>
