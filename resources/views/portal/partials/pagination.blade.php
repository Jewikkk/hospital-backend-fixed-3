{{-- Portal list footer: the system standard (10 per page, "Showing X to Y
     of Z", square numbered controls). Expects $paginator. --}}
<div class="portal-pagination">
    <span>Showing {{ $paginator->firstItem() ?? 0 }} to {{ $paginator->lastItem() ?? 0 }} of {{ number_format($paginator->total()) }} results</span>
    <div class="portal-pages">
        @if ($paginator->onFirstPage())
            <span class="disabled"><i class="fa-solid fa-chevron-left"></i></span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}"><i class="fa-solid fa-chevron-left"></i></a>
        @endif
        <span class="current" aria-current="page">{{ $paginator->currentPage() }}</span>
        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}"><i class="fa-solid fa-chevron-right"></i></a>
        @else
            <span class="disabled"><i class="fa-solid fa-chevron-right"></i></span>
        @endif
    </div>
</div>
