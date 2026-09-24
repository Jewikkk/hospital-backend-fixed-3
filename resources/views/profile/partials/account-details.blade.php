{{-- Read-only profile snapshot: role, department, status come from Admin. --}}
<div class="acct-card">
    <h2>Profile details</h2>
    <p class="acct-muted">Your identity in HIMS. Name and email are editable below; role, department, and status are managed by a System Administrator.</p>
    <div style="margin-top:8px;">
        <div class="acct-detail-row"><span class="acct-muted">Full name</span><strong>{{ $user->name }}</strong></div>
        <div class="acct-detail-row"><span class="acct-muted">Email</span><strong>{{ $user->email }}</strong></div>
        <div class="acct-detail-row"><span class="acct-muted">Employee ID</span><strong>{{ $user->emp_id ?? '—' }}</strong></div>
        <div class="acct-detail-row"><span class="acct-muted">Role</span><strong>{{ $user->role ?? '—' }}</strong></div>
        <div class="acct-detail-row"><span class="acct-muted">Department</span><strong>{{ $user->department ?? '—' }}</strong></div>
        <div class="acct-detail-row">
            <span class="acct-muted">Status</span>
            <span class="acct-badge{{ ($user->status ?? '') === 'Active' ? '' : ' warn' }}">{{ $user->status ?? '—' }}</span>
        </div>
        <div class="acct-detail-row">
            <span class="acct-muted">MFA</span>
            @if (! empty($enabled))
                <span class="acct-badge">Enabled ({{ ($user->mfa_method ?? '') === 'email' ? 'email codes' : 'authenticator app' }})</span>
            @else
                <span class="acct-badge warn">Not enrolled — <a href="{{ route('profile.edit', ['tab' => 'security']) }}">set up now</a></span>
            @endif
        </div>
        <div class="acct-detail-row"><span class="acct-muted">Email verified</span><strong>{{ $user->hasVerifiedEmail() ? 'Yes' : 'No' }}</strong></div>
    </div>
</div>
