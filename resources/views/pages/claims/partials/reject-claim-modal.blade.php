{{-- Reject Claim modal (one per page); buttons in claim-actions partial set the form target --}}
@canEdit('claims')
    <div class="modal fade" id="rejectClaimModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="" id="rejectClaimForm">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Reject Claim</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p style="margin-bottom:12px;">You are rejecting claim <strong id="rejectClaimNo">&mdash;</strong>.</p>
                    <label style="font-size:13px;font-weight:600;display:block;margin-bottom:6px;">Rejection Reason <span style="color:var(--danger-red);">*</span></label>
                    <textarea name="rejection_reason" required maxlength="255" rows="3"
                        style="width:100%;border:1px solid var(--border-input);background:var(--bg-soft,#F7FAF9);border-radius:10px;padding:10px 12px;font-size:14px;"
                        placeholder="e.g. Missing documents, coding error..."></textarea>
                    <label style="font-size:13px;font-weight:600;display:block;margin:12px 0 6px;">Rejected Amount (&#8369;)</label>
                    <input type="number" name="amount_rejected" step="0.01" min="0"
                        style="width:100%;border:1px solid var(--border-input);background:var(--bg-soft,#F7FAF9);border-radius:10px;padding:10px 12px;font-size:14px;"
                        placeholder="Defaults to the full claimed amount if left empty">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Reject Claim</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endcanEdit
