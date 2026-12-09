@php
    $p = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($prefix ?? 'hrw')) ?: 'hrw';
    $ctx = in_array(($context ?? 'composer'), ['composer', 'avatar'], true) ? $context : 'composer';
    $showClose = !empty($showHeaderClose);
@endphp

@if (empty($GLOBALS['__hrw_styles_emitted']))
@php $GLOBALS['__hrw_styles_emitted'] = true; @endphp
<style nonce="{{ csp_nonce($nonce ?? null) }}">
.hrw-root {
    max-width: 100%;
    overflow-x: clip;
}
.hrw-drawer-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 12px;
    padding-bottom: 10px;
    border-bottom: 1px solid #e2e8f0;
}
.hrw-drawer-title {
    margin: 0;
    font-size: 1rem;
    font-weight: 800;
    color: #0f172a;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}
.hrw-close-btn {
    min-width: 44px;
    min-height: 44px;
    border-radius: 999px;
}
.hrw-panel {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 16px;
}
.hrw-panel-label {
    font-size: 13.5px;
    font-weight: 800;
    color: #0f172a;
}
.hrw-hint {
    font-size: 12.5px;
    color: #475569;
    line-height: 1.45;
}
.hrw-badge {
    font-size: 12px;
    font-weight: 700;
    color: #334155;
    background: #e2e8f0;
    padding: 5px 12px;
    border-radius: 999px;
    max-width: 100%;
}
.hrw-toggle-card {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 10px 12px;
    border-radius: 12px;
    background: #ffffff;
    border: 1px solid #cbd5e1;
}
.hrw-switch-input {
    -webkit-appearance: none;
    -moz-appearance: none;
    appearance: none;
    position: relative;
    width: 56px;
    height: 44px;
    min-width: 44px;
    min-height: 44px;
    margin: 0;
    padding: 0;
    border: 0;
    background: transparent;
    cursor: pointer;
    flex-shrink: 0;
}
.hrw-switch-input::before {
    content: "";
    position: absolute;
    top: 8px;
    left: 3px;
    width: 50px;
    height: 28px;
    border-radius: 999px;
    background: #64748b;
    transition: background-color 0.18s ease;
}
.hrw-switch-input::after {
    content: "";
    position: absolute;
    top: 11px;
    left: 6px;
    width: 22px;
    height: 22px;
    border-radius: 999px;
    background: #ffffff;
    box-shadow: 0 2px 5px rgba(15, 23, 42, 0.3);
    transition: transform 0.18s ease;
}
.hrw-switch-input:checked::before {
    background: #b45309;
}
.hrw-switch-input:checked::after {
    transform: translateX(22px);
}
.hrw-switch-input:focus-visible {
    outline: 2px solid #d97706;
    outline-offset: 2px;
    border-radius: 10px;
}
.hrw-pill {
    min-height: 44px;
    min-width: 44px;
    padding: 8px 14px;
    border-radius: 999px;
    border: 1px solid #cbd5e1;
    background: #ffffff;
    color: #0f172a;
    font-size: 13px;
    font-weight: 700;
    white-space: nowrap;
    flex-shrink: 0;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    transition: all 0.15s ease;
}
.hrw-pill:hover {
    border-color: #d97706;
    background: #fffbeb;
}
.hrw-pill.is-active {
    background: #0f172a;
    border-color: #0f172a;
    color: #ffffff;
}
.hrw-progress-track {
    width: 100%;
    height: 10px;
    border-radius: 999px;
    background: #e2e8f0;
    overflow: hidden;
}
.hrw-progress-fill {
    height: 100%;
    width: 0%;
    background: linear-gradient(90deg, #d97706, #f59e0b);
    border-radius: 999px;
    transition: width 0.3s ease;
}
.hrw-error-box {
    background: #fef2f2;
    border: 1px solid #fecaca;
    color: #991b1b;
    font-size: 13px;
    font-weight: 600;
    line-height: 1.45;
}
.hrw-compare-stage {
    position: relative;
    width: 100%;
    max-width: 100%;
    margin-inline: auto;
    min-height: 210px;
    max-height: min(68vh, 560px);
    border-radius: 16px;
    overflow: hidden;
    background: #0f172a;
    border: 1px solid rgba(217, 119, 6, 0.45);
    box-shadow: 0 10px 24px rgba(15, 23, 42, 0.18);
    user-select: none;
    -webkit-user-select: none;
    touch-action: pan-y;
}
.hrw-compare-img {
    width: 100%;
    height: 100%;
    display: block;
    object-fit: contain;
    pointer-events: none;
    user-select: none;
    -webkit-user-drag: none;
}
.hrw-compare-stage.is-matched-cover .hrw-compare-img {
    object-fit: contain;
}
.hrw-compare-before-clip {
    position: absolute;
    inset: 0;
    z-index: 2;
    clip-path: inset(0 calc(100% - var(--hrw-compare-pct, 50%)) 0 0);
    pointer-events: none;
}
.hrw-compare-divider {
    position: absolute;
    top: 0;
    bottom: 0;
    left: var(--hrw-compare-pct, 50%);
    width: 2px;
    transform: translateX(-50%);
    background: #ffffff;
    box-shadow: 0 0 0 1px rgba(15, 23, 42, 0.55), 0 0 12px rgba(15, 23, 42, 0.65);
    pointer-events: none;
    z-index: 3;
}
.hrw-compare-handle {
    position: absolute;
    top: 50%;
    left: var(--hrw-compare-pct, 50%);
    transform: translate(-50%, -50%);
    min-width: 44px;
    min-height: 44px;
    width: 48px;
    height: 48px;
    padding: 0;
    border-radius: 999px;
    border: 2px solid #d97706;
    background: #ffffff;
    color: #0f172a;
    font-weight: 800;
    font-size: 17px;
    line-height: 1;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 4px 16px rgba(15, 23, 42, 0.45);
    cursor: ew-resize;
    touch-action: none;
    z-index: 4;
}
.hrw-compare-handle:focus-visible {
    outline: 3px solid #fbbf24;
    outline-offset: 2px;
}
.hrw-compare-badge {
    position: absolute;
    top: 10px;
    z-index: 5;
    padding: 4px 10px;
    border-radius: 999px;
    background: rgba(15, 23, 42, 0.88);
    color: #ffffff;
    border: 1px solid rgba(255, 255, 255, 0.28);
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 0.03em;
    pointer-events: none;
}
.hrw-compare-badge--before {
    left: 10px;
}
.hrw-compare-badge--after {
    right: 10px;
}
.hrw-compare-range {
    width: 100%;
    min-height: 44px;
    min-width: 44px;
    accent-color: #d97706;
    cursor: ew-resize;
    display: block;
}
.hrw-cta-row {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: center;
    margin-top: 12px;
}
.hrw-cta-amber,
.hrw-cta-primary,
.hrw-cta-green {
    min-height: 46px;
    min-width: 44px;
    max-width: 100%;
    padding: 10px 18px;
    border: 0;
    border-radius: 12px;
    color: #ffffff;
    font-weight: 800;
    font-size: 13.5px;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    white-space: nowrap;
    flex-shrink: 0;
}
.hrw-cta-amber {
    background: linear-gradient(135deg, #d97706, #b45309);
}
.hrw-cta-primary {
    background: linear-gradient(135deg, #b8202c, #8a1019);
}
.hrw-cta-green {
    background: linear-gradient(135deg, #059669, #047857);
}
.hrw-cta-amber:disabled,
.hrw-cta-primary:disabled,
.hrw-cta-green:disabled {
    opacity: 0.65;
    cursor: not-allowed;
}
.hrw-status-ok {
    color: #047857;
}
.hrw-video-wrap {
    margin-top: 14px;
    padding: 12px;
    border-radius: 14px;
    background: #0f172a;
    border: 1.5px solid #f59e0b;
    color: #f8fafc;
}
.hrw-root select.form-select {
    -webkit-appearance: none !important;
    -moz-appearance: none !important;
    appearance: none !important;
    color: #0f172a;
    min-height: 46px !important;
    height: 46px !important;
    line-height: 1.25 !important;
    white-space: nowrap !important;
    text-overflow: ellipsis;
    padding-top: 6px !important;
    padding-bottom: 6px !important;
    padding-right: 2.25rem !important;
}
.hrw-root select.form-select::picker-icon {
    display: none !important;
}
@media (max-width: 480px) {
    .hrw-cta-amber,
    .hrw-cta-primary,
    .hrw-cta-green {
        padding: 10px 12px;
        font-size: 12.5px;
    }
    .hrw-pill {
        padding: 8px 11px;
        font-size: 12.5px;
    }
}

body.dark-mode .hrw-drawer-title,
body.dark-theme .hrw-drawer-title,
[data-bs-theme="dark"] .hrw-drawer-title,
html.dark .hrw-drawer-title,
html.dark-mode .hrw-drawer-title,
body.dark-mode .hrw-panel-label,
body.dark-theme .hrw-panel-label,
[data-bs-theme="dark"] .hrw-panel-label,
html.dark .hrw-panel-label,
html.dark-mode .hrw-panel-label {
    color: #f8fafc !important;
}
body.dark-mode .hrw-drawer-header,
body.dark-theme .hrw-drawer-header,
[data-bs-theme="dark"] .hrw-drawer-header,
html.dark .hrw-drawer-header,
html.dark-mode .hrw-drawer-header {
    border-bottom-color: rgba(255, 255, 255, 0.12) !important;
}
body.dark-mode .hrw-panel,
body.dark-theme .hrw-panel,
[data-bs-theme="dark"] .hrw-panel,
html.dark .hrw-panel,
html.dark-mode .hrw-panel {
    background: #1a2030 !important;
    border-color: rgba(255, 255, 255, 0.14) !important;
    color: #f8fafc !important;
}
body.dark-mode .hrw-hint,
body.dark-theme .hrw-hint,
[data-bs-theme="dark"] .hrw-hint,
html.dark .hrw-hint,
html.dark-mode .hrw-hint {
    color: #cbd5e1 !important;
}
body.dark-mode .hrw-badge,
body.dark-theme .hrw-badge,
[data-bs-theme="dark"] .hrw-badge,
html.dark .hrw-badge,
html.dark-mode .hrw-badge {
    background: #1e293b !important;
    color: #e2e8f0 !important;
    border: 1px solid rgba(255, 255, 255, 0.14);
}
body.dark-mode .hrw-toggle-card,
body.dark-theme .hrw-toggle-card,
[data-bs-theme="dark"] .hrw-toggle-card,
html.dark .hrw-toggle-card,
html.dark-mode .hrw-toggle-card {
    background: #111827 !important;
    border-color: rgba(255, 255, 255, 0.18) !important;
    color: #f8fafc !important;
}
body.dark-mode .hrw-pill,
body.dark-theme .hrw-pill,
[data-bs-theme="dark"] .hrw-pill,
html.dark .hrw-pill,
html.dark-mode .hrw-pill {
    background: #232c40 !important;
    border-color: rgba(255, 255, 255, 0.2) !important;
    color: #f8fafc !important;
}
body.dark-mode .hrw-pill.is-active,
body.dark-theme .hrw-pill.is-active,
[data-bs-theme="dark"] .hrw-pill.is-active,
html.dark .hrw-pill.is-active,
html.dark-mode .hrw-pill.is-active {
    background: #d97706 !important;
    border-color: #f59e0b !important;
    color: #ffffff !important;
}
body.dark-mode .hrw-progress-track,
body.dark-theme .hrw-progress-track,
[data-bs-theme="dark"] .hrw-progress-track,
html.dark .hrw-progress-track,
html.dark-mode .hrw-progress-track {
    background: rgba(255, 255, 255, 0.16) !important;
}
body.dark-mode .hrw-error-box,
body.dark-theme .hrw-error-box,
[data-bs-theme="dark"] .hrw-error-box,
html.dark .hrw-error-box,
html.dark-mode .hrw-error-box {
    background: rgba(153, 27, 27, 0.35) !important;
    border-color: rgba(248, 113, 113, 0.5) !important;
    color: #fecaca !important;
}
body.dark-mode .hrw-status-ok,
body.dark-theme .hrw-status-ok,
[data-bs-theme="dark"] .hrw-status-ok,
html.dark .hrw-status-ok,
html.dark-mode .hrw-status-ok {
    color: #34d399 !important;
}
body.dark-mode .hrw-root select.form-select,
body.dark-theme .hrw-root select.form-select,
[data-bs-theme="dark"] .hrw-root select.form-select,
html.dark .hrw-root select.form-select,
html.dark-mode .hrw-root select.form-select {
    background-color: #0f172a !important;
    color: #f8fafc !important;
    border-color: rgba(255, 255, 255, 0.2) !important;
}
</style>
@endif

<div id="{{ $p }}Root" class="hrw-root" data-hrw-prefix="{{ $p }}" data-hrw-context="{{ $ctx }}">
    @if ($showClose)
        <div class="hrw-drawer-header">
            <h6 class="hrw-drawer-title">
                <span aria-hidden="true">🕰️</span>
                <span>Restore Old Photo</span>
            </h6>
            <button type="button" id="{{ $p }}CloseBtn" class="btn-close hrw-close-btn" aria-label="Close Restore Old Photo"></button>
        </div>
    @endif

    <div class="hrw-panel mb-3">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
            <span class="hrw-panel-label">1. Restore &amp; Colourise a Vintage Photo</span>
            <span id="{{ $p }}SourceBadge" class="hrw-badge text-truncate">Choose a photo below</span>
        </div>
        <p class="hrw-hint mt-0 mb-2">
            Automatically trims snapshot borders, softens flash glare, removes scratches, creases and stains, and restores lifelike detail while preserving authentic facial likeness.
        </p>

        <label for="{{ $p }}FileInput" class="form-label small fw-semibold hrw-panel-label mb-1">Upload old photo (JPEG, PNG, WebP or HEIC)</label>
        <input type="file" id="{{ $p }}FileInput" accept="image/jpeg,image/png,image/webp,image/heic,image/heif,.heic,.heif" class="form-control mb-2" style="min-height:44px;" aria-label="Upload old photo to restore">

        <div class="d-flex flex-wrap gap-2 mb-2">
            <button type="button" id="{{ $p }}UseContextPhotoBtn" class="hrw-pill d-none">
                <span>{{ $ctx === 'avatar' ? '🖼️ Use Current Studio Photo' : '📷 Use Attached Post Photo' }}</span>
            </button>
        </div>

        <div class="hrw-toggle-card mb-2">
            <label for="{{ $p }}ColourToggle" class="mb-0" style="cursor:pointer; flex:1 1 auto; min-width:0;">
                <div class="fw-bold hrw-panel-label">🎨 Restore Natural Colour</div>
                <div class="small hrw-hint mt-0">Restores lifelike skin tones &amp; fabrics — switch off to Keep Classic B&amp;W.</div>
            </label>
            <input type="checkbox" id="{{ $p }}ColourToggle" class="hrw-switch-input" role="switch" checked aria-checked="true" aria-label="Restore Natural Colour (off keeps Classic Black and White)">
        </div>

        <div class="d-flex flex-wrap gap-2 mb-3" role="group" aria-label="Colourisation mode">
            <button type="button" id="{{ $p }}ColourOnBtn" class="hrw-pill is-active" aria-pressed="true">
                <span>🎨 Restore Natural Colour</span>
            </button>
            <button type="button" id="{{ $p }}ColourOffBtn" class="hrw-pill" aria-pressed="false">
                <span>🖤 Keep Classic B&amp;W</span>
            </button>
        </div>

        <div class="hrw-toggle-card mb-3">
            <label for="{{ $p }}AutoFrameToggle" class="mb-0" style="cursor:pointer; flex:1 1 auto; min-width:0;">
                <div class="fw-bold hrw-panel-label">🖼️ Auto-Frame &amp; De-Glare</div>
                <div class="small hrw-hint mt-0">Trims table or picture-frame borders and softens flash glare on printed photos.</div>
            </label>
            <input type="checkbox" id="{{ $p }}AutoFrameToggle" class="hrw-switch-input" role="switch" checked aria-checked="true" aria-label="Auto-frame and de-glare printed photo snapshots">
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
            <button type="button" id="{{ $p }}RunBtn" data-spin="true" aria-label="Restore Photo" class="hrw-cta-amber">
                <span>✨ Restore Photo</span>
            </button>
        </div>

        <div id="{{ $p }}ProgressWrap" class="d-none mt-3" role="status" aria-live="polite">
            <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                <span id="{{ $p }}ProgressLabel" class="small fw-bold hrw-panel-label">Removing scratches &amp; restoring clarity…</span>
                <span id="{{ $p }}ProgressPct" class="small fw-bold" style="color:#b45309;">15%</span>
            </div>
            <div class="hrw-progress-track">
                <div id="{{ $p }}ProgressFill" class="hrw-progress-fill" style="width:15%;"></div>
            </div>
        </div>

        <div id="{{ $p }}ErrorBox" class="d-none mt-3 p-3 rounded-3 hrw-error-box" role="alert"></div>
    </div>

    <div id="{{ $p }}CompareWrap" class="d-none hrw-panel mb-2">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
            <span class="hrw-panel-label">2. Inspect Before &amp; After</span>
            <span id="{{ $p }}MetaBadge" class="hrw-badge">Restored • Ready</span>
        </div>

        <div id="{{ $p }}CompareStage" class="hrw-compare-stage" style="--hrw-compare-pct: 50%;">
            <img id="{{ $p }}AfterImg" class="hrw-compare-img" src="data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==" alt="Restored family photo (After)">
            <div class="hrw-compare-before-clip">
                <img id="{{ $p }}BeforeImg" class="hrw-compare-img" src="data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==" alt="Original family photo (Before)">
            </div>
            <span class="hrw-compare-badge hrw-compare-badge--before">Before</span>
            <span class="hrw-compare-badge hrw-compare-badge--after">After</span>
            <div class="hrw-compare-divider" aria-hidden="true"></div>
            <button type="button" id="{{ $p }}CompareHandle" class="hrw-compare-handle"
                    role="slider"
                    aria-label="Drag to compare Before and After restored photo"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    aria-valuenow="50">
                <span aria-hidden="true">↔</span>
            </button>
        </div>

        <div class="mt-2">
            <input type="range" id="{{ $p }}CompareRange" class="hrw-compare-range" min="0" max="100" value="50" step="1" aria-label="Before and After comparison slider">
            <div class="d-flex align-items-center justify-content-between small hrw-hint mt-0">
                <span>Before (0%)</span>
                <span id="{{ $p }}ComparePct" class="fw-bold hrw-panel-label">50%</span>
                <span>After (100%)</span>
            </div>
        </div>

        <div class="hrw-cta-row">
            @if ($ctx === 'composer')
                <button type="button" id="{{ $p }}UseInPostBtn" data-spin="true" aria-label="Use Restored Photo in Post" class="hrw-cta-primary">
                    <span>📎 Use Restored Photo in Post</span>
                </button>
                <select id="{{ $p }}MotionPresetSelect" class="form-select" style="min-height:46px; max-width:240px; flex:1 1 180px;" aria-label="Choose Living Motion animation preset">
                    <option value="vintage_heirloom" selected>🕰️ Vintage Portrait</option>
                    <option value="loving_gaze">💛 Loving Gaze</option>
                    <option value="warm_smile">😊 Warm Smile</option>
                    <option value="group_warm_smiles">😊 Group: Warm Smiles</option>
                    <option value="group_joyful_laugh">😂 Group: Joyful Laugh</option>
                    <option value="group_loving_gaze">💛 Group: Loving Gaze</option>
                    <option value="group_lean_celebrate">🥂 Group: Lean In &amp; Celebrate</option>
                    <option value="group_celebration">👨‍👩‍👧‍👦 Group Photo Alive</option>
                    <option value="wave_gesture">👋 Wave &amp; Gesture</option>
                </select>
                <button type="button" id="{{ $p }}MakeItMoveBtn" data-spin="true" aria-label="Now Make It Move" class="hrw-cta-amber">
                    <span>🎬 Now Make It Move</span>
                </button>
                <button type="button" id="{{ $p }}SaveGalleryBtn" data-spin="true" aria-label="Save to Gallery" class="hrw-cta-green">
                    <span>🏛️ Save to Gallery</span>
                </button>
            @else
                <button type="button" id="{{ $p }}MakeItMoveBtn" data-spin="true" aria-label="Now Make It Move" class="hrw-cta-amber">
                    <span>🎬 Now Make It Move</span>
                </button>
                <button type="button" id="{{ $p }}UseAsAvatarBtn" aria-label="Use as Avatar Portrait" class="hrw-cta-primary">
                    <span>✨ Use as Avatar Portrait</span>
                </button>
                <button type="button" id="{{ $p }}SaveGalleryBtn" data-spin="true" aria-label="Save Restored Photo to Gallery" class="hrw-cta-green">
                    <span>🏛️ Save Restored Photo to Gallery</span>
                </button>
            @endif
        </div>

        @if ($ctx === 'composer')
            <div id="{{ $p }}VideoResultWrap" class="d-none hrw-video-wrap">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                    <span class="badge rounded-pill" style="background:#b45309; color:#ffffff; font-size:0.75rem; padding:6px 10px;">🎬 Your Living Motion Video is Ready</span>
                </div>
                <video id="{{ $p }}VideoPlayer" class="w-100 rounded-3" controls autoplay muted loop playsinline webkit-playsinline preload="auto" style="background:#020617; max-height:320px;"></video>
                <div class="d-flex flex-wrap gap-2 mt-2">
                    <button type="button" id="{{ $p }}AttachVideoBtn" class="hrw-cta-primary">
                        <span>🎬 Attach Video to Post</span>
                    </button>
                    <a id="{{ $p }}VideoDownloadLink" class="hrw-pill text-decoration-none" download="living-motion-restored.mp4">
                        <span>⬇️ Download MP4</span>
                    </a>
                </div>
            </div>
        @endif

        <div id="{{ $p }}StatusMsg" class="d-none small fw-bold mt-2 hrw-status-ok" role="status" aria-live="polite"></div>
    </div>
</div>
