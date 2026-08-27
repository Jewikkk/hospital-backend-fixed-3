@php
    $currentPage = $users->currentPage();
    $lastPage = $users->lastPage();
    $pageNumbers = [];
    if ($lastPage <= 7) {
        $pageNumbers = range(1, $lastPage);
    } else {
        $pageNumbers = [1];
        $start = max(2, $currentPage - 2);
        $end = min($lastPage - 1, $currentPage + 2);
        if ($start > 2) {
            $pageNumbers[] = '...';
        }
        for ($i = $start; $i <= $end; $i++) {
            $pageNumbers[] = $i;
        }
        if ($end < $lastPage - 1) {
            $pageNumbers[] = '...';
        }
        $pageNumbers[] = $lastPage;
    }
@endphp

<span class="showing">Showing {{ $users->firstItem() ?? 0 }} to {{ $users->lastItem() ?? 0 }} of {{ number_format($users->total()) }} entries</span>
<div class="ur-pagination">
    <button type="button" class="page-btn {{ $users->onFirstPage() ? 'disabled' : '' }}" data-page="{{ $currentPage - 1 }}" {{ $users->onFirstPage() ? 'disabled' : '' }}><i class="fa-solid fa-chevron-left"></i></button>
    @foreach ($pageNumbers as $pageNumber)
        @if ($pageNumber === '...')
            <span class="ellipsis">&hellip;</span>
        @else
            <button type="button" class="page-btn {{ $pageNumber === $currentPage ? 'active' : '' }}" data-page="{{ $pageNumber }}">{{ $pageNumber }}</button>
        @endif
    @endforeach
    <button type="button" class="page-btn {{ $users->hasMorePages() ? '' : 'disabled' }}" data-page="{{ $currentPage + 1 }}" {{ $users->hasMorePages() ? '' : 'disabled' }}><i class="fa-solid fa-chevron-right"></i></button>
</div>
