{{-- Shared loading placeholder for every HTML page.
     Hidden by default; revealed by the inline head snippet and
     resources/js/page-loader.js while a full page is loading.
     Kept in the layouts so no individual page view needs editing. --}}
<div id="hims-page-skeleton" class="hims-skeleton" role="status" aria-live="polite" aria-label="Loading page" aria-hidden="true">

    <div class="hims-skel-head">
        <div class="hims-skel-line w-25"></div>
        <div class="hims-skel-line w-40"></div>
    </div>

    <div class="hims-skel-stats">
        @for ($i = 0; $i < 4; $i++)
            <div class="hims-skel-stat">
                <div class="hims-skel-icon"></div>
                <div class="hims-skel-line w-60"></div>
                <div class="hims-skel-line w-35"></div>
            </div>
        @endfor
    </div>

    <div class="hims-skel-cards">
        @for ($i = 0; $i < 2; $i++)
            <div class="hims-skel-panel">
                <div class="hims-skel-line w-40"></div>
                <div class="hims-skel-chart">
                    @for ($bar = 0; $bar < 9; $bar++)
                        <span class="hims-skel-bar" style="height: {{ 25 + (($bar * 37) % 70) }}%"></span>
                    @endfor
                </div>
            </div>
        @endfor
    </div>

    <div class="hims-skel-panel hims-skel-table">
        <div class="hims-skel-line w-20"></div>
        <div class="hims-skel-thead">
            <div class="hims-skel-line w-25"></div>
            <div class="hims-skel-line w-15"></div>
            <div class="hims-skel-line w-15"></div>
            <div class="hims-skel-line w-20"></div>
        </div>
        @for ($row = 0; $row < 6; $row++)
            <div class="hims-skel-trow">
                <div class="hims-skel-line w-35"></div>
                <div class="hims-skel-line w-15"></div>
                <div class="hims-skel-line w-20"></div>
                <div class="hims-skel-line w-15"></div>
            </div>
        @endfor
    </div>

    {{-- Compact variant used by the guest/auth layout. --}}
    <div class="hims-skel-login">
        <div class="hims-skel-icon"></div>
        <div class="hims-skel-line w-60"></div>
        <div class="hims-skel-box"></div>
        <div class="hims-skel-box"></div>
        <div class="hims-skel-box" style="width:60%"></div>
    </div>

    <span class="hims-skel-sr">Loading…</span>
</div>
