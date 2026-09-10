<div class="table-responsive">
    <table class="cdoc-table">
        <thead>
            <tr>
                <th>Preview</th>
                <th>Document Name</th>
                <th>Document Type</th>
                <th>Linked To</th>
                <th>Claim No.</th>
                <th>Patient Name</th>
                <th>Insurance Provider</th>
                <th>Uploaded By</th>
                <th>Date Uploaded</th>
                <th>Status</th>
                <th>Size</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>

            @forelse ($documents as $document)
                <tr>
                    <td><span class="cdoc-doc-thumb"><i class="fa-regular fa-file-pdf"></i></span></td>
                    <td><span class="cdoc-doc-name">{{ $document->document_name }}</span></td>
                    <td><span class="cdoc-type-tag">{{ $document->document_type }}</span></td>
                    <td>{{ $document->linked_to }}</td>
                    <td><a href="{{ route('claims.show', $document->claim) }}" class="cdoc-claim-link">{{ $document->claim->claim_no ?? '-' }}</a></td>
                    <td>{{ $document->claim?->patient?->full_name ?? '-' }}</td>
                    <td>{{ $document->claim?->insurance_provider ?? '-' }}</td>
                    <td>{{ $document->uploaded_by }}</td>
                    <td>{{ $document->date_uploaded->format('M d, Y') }}</td>
                    <td><span class="cdoc-verify-status {{ $statusClass($document->status) }}">{{ $document->status }}</span>@if(\App\Services\MaintenanceSettings::autoFlagExpiring() && \App\Services\MaintenanceSettings::isRetentionExpired($document->date_uploaded))<br><span class="cdoc-verify-status unverified" title="Past the {{ \App\Services\MaintenanceSettings::documentRetentionYears() }}-year retention period">Retention expired</span>@elseif(\App\Services\MaintenanceSettings::autoFlagExpiring() && \App\Services\MaintenanceSettings::isExpiringSoon($document->date_uploaded))<br><span class="cdoc-verify-status pending" title="Expires {{ \App\Services\MaintenanceSettings::retentionExpiresAt($document->date_uploaded)->format('M d, Y') }}">Expiring soon</span>@endif</td>
                    <td>{{ $document->size }}</td>
                    <td>
                        <div class="cdoc-row-actions">
                            <button title="View"><i class="fa-regular fa-eye"></i></button>
                            @if ($document->file_path)
                                <a href="{{ route('claims.documents.download', $document) }}" title="Download"><i class="fa-solid fa-download"></i></a>
                            @else
                                <button title="No file attached" disabled><i class="fa-solid fa-download"></i></button>
                            @endif
                            @canEdit('claims')
                                @if ($document->status !== 'Verified')
                                    <form method="POST" action="{{ route('claims.documents.verify', $document) }}" style="display:inline;">
                                        @csrf
                                        <input type="hidden" name="status" value="Verified">
                                        <button title="Mark verified"><i class="fa-solid fa-check"></i></button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('claims.documents.verify', $document) }}" style="display:inline;">
                                        @csrf
                                        <input type="hidden" name="status" value="Pending">
                                        <button title="Send back to pending"><i class="fa-solid fa-rotate-left"></i></button>
                                    </form>
                                @endif
                            @endcanEdit
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="12" class="text-center">No documents found.</td>
                </tr>
            @endforelse

        </tbody>
    </table>
</div>
