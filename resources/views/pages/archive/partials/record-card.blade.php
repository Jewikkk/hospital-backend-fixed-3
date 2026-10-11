{{-- One archived record: title, reference, reason, actor, timestamp, event
     history, and the module's own restore workflow (reason required;
     invoices keep step-up verification). Expects $record (card array)
     and $moduleKey. --}}
@php
    $moduleSlug = ['emrs' => 'emr', 'bdms' => 'billing', 'hics' => 'claims', 'hads' => 'analytics', 'sas' => 'admin'][$moduleKey] ?? '';
    $canRestore = auth()->check() && auth()->user()->canEditModule($moduleSlug);
    $modalId = 'ac-restore-'.$moduleKey.'-'.$record['id'];
    $isSysAdmin = auth()->check() && auth()->user()->role === 'System Administrator';
@endphp
<div class="ac-card">
    <div class="ac-card-top">
        <div>
            <h5>{{ $record['kind'] }}</h5>
            <p class="ac-card-title">{{ $record['title'] }}</p>
            <p class="ac-card-ref">{{ $record['ref'] }} · {{ strtoupper($moduleKey) }}</p>
        </div>
        <span class="status draft">Archived</span>
    </div>
    <p class="ac-card-reason">Reason: {{ $record['archive_reason'] ?: '—' }}</p>
    <p class="ac-card-meta">
        Archived: {{ $record['archived_at']?->format('Y-m-d') ?? '—' }}
        @if ($record['archived_by']) · by {{ $record['archived_by'] }}@endif
        @if ($record['status']) · {{ $record['status'] }}@endif
    </p>
    @if (! empty($record['history']))
        <details class="ac-history">
            <summary>View Details ({{ count($record['history']) }} {{ \Illuminate\Support\Str::plural('event', count($record['history'])) }})</summary>
            <ul>
                @foreach ($record['history'] as $event)
                    <li>
                        <strong>{{ ucfirst(str_replace('_', ' ', $event->action)) }}</strong>
                        @if ($event->reason) — {{ $event->reason }}@endif
                        <br><small>{{ $event->actor_name ?? 'System' }} · {{ $event->created_at?->format('M d, Y h:i A') }}</small>
                    </li>
                @endforeach
            </ul>
        </details>
    @endif
    <div class="ac-card-actions">
        @if ($canRestore)
            <button type="button" class="btn-outline-pill btn-sm" data-bs-toggle="modal" data-bs-target="#{{ $modalId }}">
                <i class="fa-solid fa-rotate-left"></i> Restore Workflow
            </button>
        @else
            <span class="text-muted">View only</span>
        @endif
        @if ($isSysAdmin && in_array($moduleKey, ['hads', 'sas'], true))
            <button type="button" class="btn-outline-pill btn-sm ac-danger" data-bs-toggle="modal" data-bs-target="#ac-delete-{{ $moduleKey }}-{{ $record['id'] }}">
                <i class="fa-solid fa-trash"></i>
            </button>
        @endif
    </div>
</div>

@if ($canRestore)
    <div class="modal fade" id="{{ $modalId }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form action="{{ $record['restore_route'] }}" method="POST">
                    @include('partials.idem-key')
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">Restore {{ $record['kind'] }} {{ $record['title'] }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        @if (($record['restore_modal'] ?? 'reason') === 'stepup')
                            <p>
                                This returns the record to its module
                                @if (! empty($record['is_draft'])) as a draft (no money moves)
                                @else and back into the billing ledger ({{ $record['title'] }})@endif.
                                @if (empty($record['is_draft'])) The original reversal payment is kept as financial history. @endif
                            </p>
                            @include('pages.billing.partials.stepup-fields', ['stepUpAction' => 'restoring '.$record['title'], 'stepUpId' => 'ac-'.$moduleKey.'-'.$record['id']])
                        @else
                            <p>This returns the record to its module. A reason is required and recorded in the audit log.</p>
                            <div class="mb-3">
                                <label class="form-label">Reason <span class="text-danger">*</span></label>
                                <textarea name="reason" class="form-control" rows="3" maxlength="500" required placeholder="Why is this record being restored?"></textarea>
                            </div>
                        @endif
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" data-no-global-action>Restore</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endif

@if ($isSysAdmin && in_array($moduleKey, ['hads', 'sas'], true))
    <div class="modal fade" id="ac-delete-{{ $moduleKey }}-{{ $record['id'] }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form action="{{ $moduleKey === 'hads' ? route('analytics.reports.schedule.force-delete', $record['id']) : route('admin.users.force-delete', $record['id']) }}" method="POST">
                    @csrf
                    @method('DELETE')
                    <div class="modal-header">
                        <h5 class="modal-title">Permanently delete {{ $record['title'] }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="text-danger"><i class="fa-solid fa-triangle-exclamation"></i> This cannot be undone. Medical and financial records are never permanently deleted.</p>
                        <div class="mb-3">
                            <label class="form-label">Your password <span class="text-danger">*</span></label>
                            <input type="password" name="password" class="form-control" autocomplete="current-password" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Reason <span class="text-danger">*</span></label>
                            <textarea name="reason" class="form-control" rows="3" maxlength="500" required></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger" data-no-global-action>Permanently delete</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endif
