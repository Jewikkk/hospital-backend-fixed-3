{{-- Per-user appearance: overrides System Settings globals for this account only. --}}
@php($appearance = $appearance ?? \App\Services\UserAppearanceSettings::for($user ?? auth()->user()))
<div class="acct-card">
    <h2>Appearance</h2>
    <p class="acct-muted">Personalize how HIMS looks for <strong>your account only</strong>. Empty = follow System Settings. Changes apply instantly after save.</p>

    <form method="POST" action="{{ route('profile.appearance.update', ['tab' => 'appearance']) }}" class="acct-form">
        @csrf
        @method('patch')

        <label for="theme_pref">Theme</label>
        <select id="theme_pref" name="theme_pref">
            <option value="">System default ({{ \App\Services\AppearanceSettings::theme() }})</option>
            @foreach (\App\Services\UserAppearanceSettings::THEMES as $opt)
                <option value="{{ $opt }}" @selected(($user->theme_pref ?? null) === $opt)>{{ $opt }}</option>
            @endforeach
        </select>

        <label for="accent_pref">Accent color</label>
        <select id="accent_pref" name="accent_pref">
            <option value="">System default ({{ \App\Services\AppearanceSettings::accent() }})</option>
            @foreach (\App\Services\AppearanceSettings::ACCENTS as $hex)
                <option value="{{ $hex }}" @selected(strtoupper((string) ($user->accent_pref ?? '')) === $hex)>{{ $hex }}</option>
            @endforeach
        </select>

        <label for="font_pref">Font size</label>
        <select id="font_pref" name="font_pref">
            <option value="">System default ({{ \App\Services\AppearanceSettings::get('font_size', 'Default') }})</option>
            @foreach (\App\Services\UserAppearanceSettings::FONTS as $opt)
                <option value="{{ $opt }}" @selected(($user->font_pref ?? null) === $opt)>{{ $opt }}</option>
            @endforeach
        </select>

        <label for="density_pref">Table density</label>
        <select id="density_pref" name="density_pref">
            <option value="">System default ({{ \App\Services\AppearanceSettings::get('table_density', 'Comfortable') }})</option>
            @foreach (\App\Services\UserAppearanceSettings::DENSITIES as $opt)
                <option value="{{ $opt }}" @selected(($user->density_pref ?? null) === $opt)>{{ $opt }}</option>
            @endforeach
        </select>

        <label for="sidebar_pref">Sidebar</label>
        <select id="sidebar_pref" name="sidebar_pref">
            <option value="">System default ({{ \App\Services\AppearanceSettings::get('sidebar_style', 'Expanded') }})</option>
            @foreach (\App\Services\UserAppearanceSettings::SIDEBARS as $opt)
                <option value="{{ $opt }}" @selected(($user->sidebar_pref ?? null) === $opt)>{{ $opt }}</option>
            @endforeach
        </select>

        <div class="acct-actions">
            <button type="submit" class="btn-ss-primary" style="padding:8px 16px;border-radius:8px;border:none;cursor:pointer;">Save appearance</button>
        </div>
    </form>

    <form method="POST" action="{{ route('profile.appearance.update', ['tab' => 'appearance']) }}" style="margin-top:8px;">
        @csrf
        @method('patch')
        <input type="hidden" name="reset" value="1">
        <button type="submit" class="btn-ss-outline" style="padding:8px 16px;border-radius:8px;cursor:pointer;">Reset to system defaults</button>
    </form>

    <p class="acct-muted" style="margin-top:10px;">Preview: theme <strong>{{ $appearance['theme'] }}</strong> · accent <strong>{{ $appearance['accent'] }}</strong> · font <strong>{{ $appearance['font'] }}</strong> · density <strong>{{ $appearance['density'] }}</strong> · sidebar <strong>{{ $appearance['sidebar'] }}</strong>.</p>
</div>
