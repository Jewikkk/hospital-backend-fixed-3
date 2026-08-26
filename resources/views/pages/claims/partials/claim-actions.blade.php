{{-- Row workflow actions for a claim; expects $claim --}}
@canEdit('claims')
    @if (!in_array($claim->status, ['Approved', 'Rejected']))
        <form method="POST" action="{{ route('claims.approve', $claim) }}" data-confirm="Approve claim {{ $claim->claim_no }}?">
            @csrf
            <input type="hidden" name="amount_approved" value="{{ $claim->amount_claimed }}">
            <button type="submit" class="claim-action approve" title="Approve"><i class="fa-solid fa-check"></i></button>
        </form>
        <button type="button" class="claim-action reject" title="Reject"
            data-bs-toggle="modal" data-bs-target="#rejectClaimModal"
            data-reject-url="{{ route('claims.reject', $claim) }}"
            data-claim-no="{{ $claim->claim_no }}">
            <i class="fa-solid fa-xmark"></i>
        </button>
        <form method="POST" action="{{ route('claims.return', $claim) }}" data-confirm="Return claim {{ $claim->claim_no }} for additional requirements?">
            @csrf
            <button type="submit" class="claim-action return" title="Return for requirements"><i class="fa-solid fa-rotate-left"></i></button>
        </form>
    @elseif ($claim->status === 'Rejected')
        <form method="POST" action="{{ route('claims.return', $claim) }}" data-confirm="Re-open claim {{ $claim->claim_no }} and return it for additional requirements?">
            @csrf
            <button type="submit" class="claim-action return" title="Return for requirements"><i class="fa-solid fa-rotate-left"></i></button>
        </form>
    @endif
@endcanEdit
