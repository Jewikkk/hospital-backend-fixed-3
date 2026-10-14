{{-- Standard list footer: "Showing X to Y of Z" plus square numbered page
     anchors with a filled primary for the current page — the same footer
     every other module list renders. Expects $paginator. Anchors (not JS
     buttons) so the search term and the other table's page survive the
     jump via withQueryString(). --}}
@php
    $rpCurrent = $paginator->currentPage();
    $rpLast = $paginator->lastPage();
    $rpNumbers = [];
    if ($rpLast <= 7) {
        $rpNumbers = range(1, max(1, $rpLast));
    } else {
        $rpNumbers = [1];
        $rpStart = max(2, $rpCurrent - 2);
        $rpEnd = min($rpLast - 1, $rpCurrent + 2);
        if ($rpStart > 2) {
            $rpNumbers[] = '...';
        }
        for ($rpI = $rpStart; $rpI <= $rpEnd; $rpI++) {
            $rpNumbers[] = $rpI;
        }
        if ($rpEnd < $rpLast - 1) {
            $rpNumbers[] = '...';
        }
        $rpNumbers[] = $rpLast;
    }
@endphp
<div class="rp-table-footer">
    <span class="showing">Showing {{ $paginator->firstItem() ?? 0 }} to {{ $paginator->lastItem() ?? 0 }} of {{ number_format($paginator->total()) }} results</span>
    <div class="rp-pagination">
        @if ($paginator->onFirstPage())
            <span class="page-btn disabled"><i class="fa-solid fa-chevron-left"></i></span>
        @else
            <a class="page-btn" href="{{ $paginator->previousPageUrl() }}"><i class="fa-solid fa-chevron-left"></i></a>
        @endif
        @foreach ($rpNumbers as $rpNumber)
            @if ($rpNumber === '...')
                <span class="ellipsis">&hellip;</span>
            @elseif ($rpNumber === $rpCurrent)
                <span class="page-btn active" aria-current="page">{{ $rpNumber }}</span>
            @else
                <a class="page-btn" href="{{ $paginator->url($rpNumber) }}">{{ $rpNumber }}</a>
            @endif
        @endforeach
        @if ($paginator->hasMorePages())
            <a class="page-btn" href="{{ $paginator->nextPageUrl() }}"><i class="fa-solid fa-chevron-right"></i></a>
        @else
            <span class="page-btn disabled"><i class="fa-solid fa-chevron-right"></i></span>
        @endif
    </div>
</div>
