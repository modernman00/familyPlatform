{{-- Living Heirloom Photo-to-Video, WebGL2 478-Point Delaunay Morph & Voice Lip-Sync Studio --}}
{{-- Engineered by the Advanced Technology Group (ATG) --}}
@push('styles')
<link rel="stylesheet" href="/public/css/studio-pip.css?v={{ assetVersion('css/studio-pip.css') }}">
@endpush
@php
    $presetsList = $motionPresets ?? \App\services\LivingMotionVideoService::getPresetsForUi();
    $voicesMap = $ttsVoices ?? \App\services\LivingMotionVideoService::TTS_VOICES;
    $capsInfo = $livingMotionCaps ?? ['label' => 'ATG Neural Photo-to-Video', 'ffmpeg_available' => false];
    $reelGalleryPhotos = $galleryPhotos ?? [];
@endphp
<style nonce="{{ csp_nonce($nonce ?? null) }}">
.lh-card {
    background: var(--card, #ffffff);
    border: 1px solid var(--border, #e2e8f0);
    border-radius: 20px;
    max-width: 100%;
    overflow-x: clip;
}
.lh-state-badge {
    font-size: 12px;
    font-weight: 700;
    color: #334155;
    background: #f1f5f9;
    padding: 5px 12px;
    border-radius: 999px;
}
.lh-title {
    color: #0f172a;
    font-size: 1.35rem;
    font-weight: 800;
    margin: 0 0 6px 0;
}
.lh-subtitle {
    color: #475569;
    font-size: 14px;
    margin: 0 0 18px 0;
    line-height: 1.5;
}
.lh-hint {
    font-size: 12px;
    color: #475569;
    margin-top: 8px;
}
.lh-panel {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
}
.lh-panel-label {
    font-size: 13px;
    color: #0f172a;
}
.lh-preset-pill {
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
    transition: all 0.16s ease;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.lh-preset-pill:hover {
    border-color: #d97706;
    background: #fffbeb;
}
.lh-preset-pill.is-active {
    background: #0f172a;
    color: #ffffff;
    border-color: #0f172a;
}
.lh-stage-shell {
    position: relative;
    display: inline-block;
    width: 300px;
    max-width: 100%;
    border-radius: 18px;
    overflow: hidden;
    background: #0f172a;
    border: 1px solid rgba(217, 119, 6, 0.35);
    box-shadow: 0 10px 28px rgba(15, 23, 42, 0.18);
}
.lh-generating-overlay {
    position: absolute;
    inset: 0;
    z-index: 6;
    background: rgba(15, 23, 42, 0.86);
    color: #ffffff;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 10px;
    padding: 18px;
    text-align: center;
    backdrop-filter: blur(4px);
}
.lh-stage-mode-btn {
    min-height: 44px;
    min-width: 44px;
    padding: 6px 12px;
    border-radius: 999px;
    border: 1px solid #cbd5e1;
    background: #ffffff;
    color: #0f172a;
    font-size: 12.5px;
    font-weight: 700;
    white-space: nowrap;
    flex-shrink: 0;
}
.lh-stage-mode-btn.is-active {
    background: #b45309;
    border-color: #b45309;
    color: #ffffff;
}
.lh-btn-secondary {
    min-height: 44px;
    min-width: 44px;
    background: #ffffff;
    border: 1px solid #cbd5e1;
    border-radius: 10px;
    color: #1e293b;
    white-space: nowrap;
    flex-shrink: 0;
}
.lh-btn-export {
    min-height: 46px;
    min-width: 44px;
    padding: 0 16px;
    background: #ffffff;
    border: 1px solid #cbd5e1;
    border-radius: 12px;
    color: #0f172a;
    font-weight: 700;
    font-size: 13px;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    white-space: nowrap;
    flex-shrink: 0;
}
.lh-btn-dark {
    min-height: 44px;
    min-width: 44px;
    background: #0f172a;
    color: #ffffff;
    border: 0;
    border-radius: 10px;
    white-space: nowrap;
    flex-shrink: 0;
}
.lh-action-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 16px;
    padding-top: 14px;
    border-top: 1px solid #e2e8f0;
}
.lh-action-bar button {
    min-height: 46px !important;
    min-width: 44px;
    padding: 10px 18px !important;
    line-height: 1.25;
}
.lh-card select.form-select {
    -webkit-appearance: none !important;
    -moz-appearance: none !important;
    appearance: none !important;
    min-height: 44px !important;
    height: 44px !important;
    line-height: 1.25 !important;
    white-space: nowrap !important;
    text-overflow: ellipsis;
    padding-top: 6px !important;
    padding-bottom: 6px !important;
    padding-right: 2.25rem !important;
}
.lh-card select.form-select::picker-icon {
    display: none !important;
}
.lh-card input.form-control,
.lh-card input.form-control::placeholder {
    text-transform: none !important;
}

body.dark-mode .lh-card,
body.dark-theme .lh-card,
[data-bs-theme="dark"] .lh-card,
html.dark .lh-card,
html.dark-mode .lh-card {
    background: #141418 !important;
    border-color: rgba(255, 255, 255, 0.12) !important;
    color: #f8fafc !important;
}
body.dark-mode .lh-state-badge,
body.dark-theme .lh-state-badge,
[data-bs-theme="dark"] .lh-state-badge,
html.dark .lh-state-badge,
html.dark-mode .lh-state-badge {
    background: #1e293b !important;
    color: #e2e8f0 !important;
    border: 1px solid rgba(255, 255, 255, 0.14);
}
body.dark-mode .lh-title,
body.dark-mode .lh-panel-label,
body.dark-theme .lh-title,
body.dark-theme .lh-panel-label,
[data-bs-theme="dark"] .lh-title,
[data-bs-theme="dark"] .lh-panel-label,
html.dark .lh-title,
html.dark .lh-panel-label,
html.dark-mode .lh-title,
html.dark-mode .lh-panel-label {
    color: #f8fafc !important;
}
body.dark-mode .lh-subtitle,
body.dark-mode .lh-hint,
body.dark-theme .lh-subtitle,
body.dark-theme .lh-hint,
[data-bs-theme="dark"] .lh-subtitle,
[data-bs-theme="dark"] .lh-hint,
html.dark .lh-subtitle,
html.dark .lh-hint,
html.dark-mode .lh-subtitle,
html.dark-mode .lh-hint {
    color: #cbd5e1 !important;
}
body.dark-mode .lh-panel,
body.dark-theme .lh-panel,
[data-bs-theme="dark"] .lh-panel,
html.dark .lh-panel,
html.dark-mode .lh-panel {
    background: #1a2030 !important;
    border-color: rgba(255, 255, 255, 0.12) !important;
    color: #f8fafc !important;
}
body.dark-mode .lh-preset-pill,
body.dark-mode .lh-stage-mode-btn,
body.dark-mode .lh-btn-secondary,
body.dark-mode .lh-btn-export,
body.dark-theme .lh-preset-pill,
body.dark-theme .lh-stage-mode-btn,
body.dark-theme .lh-btn-secondary,
body.dark-theme .lh-btn-export,
[data-bs-theme="dark"] .lh-preset-pill,
[data-bs-theme="dark"] .lh-stage-mode-btn,
[data-bs-theme="dark"] .lh-btn-secondary,
[data-bs-theme="dark"] .lh-btn-export,
html.dark .lh-preset-pill,
html.dark .lh-stage-mode-btn,
html.dark .lh-btn-secondary,
html.dark .lh-btn-export,
html.dark-mode .lh-preset-pill,
html.dark-mode .lh-stage-mode-btn,
html.dark-mode .lh-btn-secondary,
html.dark-mode .lh-btn-export {
    background: #232c40 !important;
    border-color: rgba(255, 255, 255, 0.2) !important;
    color: #f8fafc !important;
}
body.dark-mode .lh-preset-pill.is-active,
body.dark-theme .lh-preset-pill.is-active,
[data-bs-theme="dark"] .lh-preset-pill.is-active,
html.dark .lh-preset-pill.is-active,
html.dark-mode .lh-preset-pill.is-active {
    background: #d97706 !important;
    border-color: #f59e0b !important;
    color: #ffffff !important;
}
body.dark-mode .lh-btn-dark,
body.dark-theme .lh-btn-dark,
[data-bs-theme="dark"] .lh-btn-dark,
html.dark .lh-btn-dark,
html.dark-mode .lh-btn-dark {
    background: #2563eb !important;
    color: #ffffff !important;
}
.lh-animator-pill {
    color: #92400e;
    background: rgba(245, 158, 11, 0.16);
    border: 1px solid rgba(217, 119, 6, 0.35);
}
body.dark-mode .lh-animator-pill,
body.dark-theme .lh-animator-pill,
[data-bs-theme="dark"] .lh-animator-pill,
html.dark .lh-animator-pill,
html.dark-mode .lh-animator-pill {
    color: #fde68a;
    background: rgba(245, 158, 11, 0.2);
    border-color: rgba(251, 191, 36, 0.45);
}
body.dark-mode .lh-action-bar,
body.dark-theme .lh-action-bar,
[data-bs-theme="dark"] .lh-action-bar,
html.dark .lh-action-bar,
html.dark-mode .lh-action-bar {
    border-top-color: rgba(255, 255, 255, 0.1) !important;
}
.lh-reel-filmstrip {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    padding: 10px;
    min-height: 92px;
    border-radius: 14px;
    background: #ffffff;
    border: 1px dashed #cbd5e1;
    align-items: center;
}
.lh-reel-selected-card {
    position: relative;
    width: 162px;
    border-radius: 12px;
    overflow: hidden;
    border: 2px solid #d97706;
    background: #0f172a;
    color: #ffffff;
    cursor: grab;
    flex-shrink: 0;
}
.lh-reel-selected-card.is-dragging {
    opacity: 0.55;
}
.lh-reel-selected-card img {
    width: 100%;
    height: 92px;
    object-fit: cover;
    display: block;
}
.lh-reel-order-badge {
    position: absolute;
    top: 6px;
    left: 6px;
    width: 24px;
    height: 24px;
    border-radius: 999px;
    background: #d97706;
    color: #ffffff;
    font-size: 12px;
    font-weight: 800;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
.lh-reel-card-actions {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 6px;
    background: #0f172a;
}
.lh-reel-mini-btn {
    min-width: 44px;
    min-height: 44px;
    flex: 1 1 0;
    border: 1px solid rgba(255, 255, 255, 0.22);
    border-radius: 8px;
    background: #1e293b;
    color: #f8fafc;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
    padding: 0 4px;
}
.lh-reel-mini-btn:hover {
    background: #334155;
}
.lh-reel-mini-btn.is-remove {
    background: #9f1239;
    border-color: rgba(251, 113, 133, 0.4);
}
.lh-reel-gallery-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(84px, 1fr));
    gap: 8px;
    max-height: 220px;
    overflow-y: auto;
    padding: 4px 2px;
}
.lh-reel-gallery-tile {
    position: relative;
    padding: 0;
    border-radius: 12px;
    overflow: hidden;
    border: 2px solid #cbd5e1;
    background: #0f172a;
    min-height: 84px;
    min-width: 44px;
    cursor: pointer;
    text-align: left;
    transition: border-color 0.15s ease, transform 0.12s ease;
}
.lh-reel-gallery-tile:hover {
    border-color: #d97706;
}
.lh-reel-gallery-tile.is-selected {
    border-color: #d97706;
    box-shadow: 0 0 0 2px rgba(217, 119, 6, 0.35);
}
.lh-reel-gallery-tile img {
    width: 100%;
    height: 76px;
    object-fit: cover;
    display: block;
}
.lh-reel-gallery-label {
    font-size: 10.5px;
    font-weight: 600;
    color: #f8fafc;
    background: rgba(15, 23, 42, 0.88);
    padding: 3px 5px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
body.dark-mode .lh-reel-filmstrip,
body.dark-theme .lh-reel-filmstrip,
[data-bs-theme="dark"] .lh-reel-filmstrip,
html.dark .lh-reel-filmstrip,
html.dark-mode .lh-reel-filmstrip {
    background: #111827 !important;
    border-color: rgba(255, 255, 255, 0.2) !important;
}
body.dark-mode .lh-reel-gallery-tile,
body.dark-theme .lh-reel-gallery-tile,
[data-bs-theme="dark"] .lh-reel-gallery-tile,
html.dark .lh-reel-gallery-tile,
html.dark-mode .lh-reel-gallery-tile {
    border-color: rgba(255, 255, 255, 0.18);
}
@media (max-width: 767.98px) {
    #lhMemoryReelControlsWrap,
    #lhRestoreControlsWrap {
        padding-bottom: calc(96px + env(safe-area-inset-bottom, 0px));
    }
}
/* Heritage Photo Restore & Before/After Comparison Slider */
#lhRestoreControlsWrap {
    max-width: 100%;
}
.lh-restore-toggle-card {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 10px 12px;
    border-radius: 12px;
    background: #ffffff;
    border: 1px solid #cbd5e1;
}
.lh-restore-switch-input {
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
.lh-restore-switch-input::before {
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
.lh-restore-switch-input::after {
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
.lh-restore-switch-input:checked::before {
    background: #b45309;
}
.lh-restore-switch-input:checked::after {
    transform: translateX(22px);
}
.lh-restore-switch-input:focus-visible {
    outline: 2px solid #d97706;
    outline-offset: 2px;
    border-radius: 10px;
}
.lh-restore-progress-track {
    width: 100%;
    height: 10px;
    border-radius: 999px;
    background: #e2e8f0;
    overflow: hidden;
}
.lh-restore-progress-fill {
    height: 100%;
    width: 0%;
    background: linear-gradient(90deg, #d97706, #f59e0b);
    border-radius: 999px;
    transition: width 0.3s ease;
}
.lh-restore-error {
    background: #fef2f2;
    border: 1px solid #fecaca;
    color: #991b1b;
    font-size: 13px;
    font-weight: 600;
    line-height: 1.45;
}
.lh-compare-stage {
    position: relative;
    width: 100%;
    max-width: 100%;
    margin-inline: auto;
    min-height: 220px;
    max-height: min(68vh, 560px);
    border-radius: 16px;
    overflow: hidden;
    background: #0f172a;
    border: 1px solid rgba(217, 119, 6, 0.45);
    box-shadow: 0 10px 26px rgba(15, 23, 42, 0.2);
    user-select: none;
    -webkit-user-select: none;
    touch-action: pan-y;
}
.lh-compare-img {
    width: 100%;
    height: 100%;
    display: block;
    object-fit: contain;
    pointer-events: none;
    user-select: none;
    -webkit-user-drag: none;
}
.lh-compare-stage.is-matched-cover .lh-compare-img {
    object-fit: contain;
}
.lh-compare-after-clip {
    position: absolute;
    inset: 0;
    z-index: 2;
    clip-path: inset(0 calc(100% - var(--lh-compare-pct, 50%)) 0 0);
    pointer-events: none;
}
.lh-compare-divider {
    position: absolute;
    top: 0;
    bottom: 0;
    left: var(--lh-compare-pct, 50%);
    width: 2px;
    transform: translateX(-50%);
    background: #ffffff;
    box-shadow: 0 0 0 1px rgba(15, 23, 42, 0.55), 0 0 12px rgba(15, 23, 42, 0.65);
    pointer-events: none;
    z-index: 3;
}
.lh-compare-handle {
    position: absolute;
    top: 50%;
    left: var(--lh-compare-pct, 50%);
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
.lh-compare-handle:focus-visible {
    outline: 3px solid #fbbf24;
    outline-offset: 2px;
}
.lh-compare-badge {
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
.lh-compare-badge--before {
    left: 10px;
}
.lh-compare-badge--after {
    right: 10px;
}
.lh-compare-range {
    width: 100%;
    min-height: 44px;
    min-width: 44px;
    accent-color: #d97706;
    cursor: ew-resize;
    display: block;
}
.lh-restore-cta-row {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 12px;
}
.lh-restore-cta-primary {
    min-height: 48px;
    min-width: 44px;
    max-width: 100%;
    padding: 10px 20px;
    background: linear-gradient(135deg, #d97706, #b45309);
    border: 0;
    border-radius: 12px;
    color: #ffffff;
    font-weight: 800;
    font-size: 14px;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    white-space: nowrap;
    flex-shrink: 0;
}
.lh-restore-cta-save {
    min-height: 48px;
    min-width: 44px;
    max-width: 100%;
    padding: 10px 18px;
    background: linear-gradient(135deg, #059669, #047857);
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
@media (max-width: 480px) {
    .lh-restore-cta-primary,
    .lh-restore-cta-save {
        padding: 10px 12px;
        font-size: 12.5px;
    }
}
.lh-restore-status-msg {
    color: #047857;
}
body.dark-mode .lh-restore-status-msg,
body.dark-theme .lh-restore-status-msg,
[data-bs-theme="dark"] .lh-restore-status-msg,
html.dark .lh-restore-status-msg,
html.dark-mode .lh-restore-status-msg {
    color: #34d399 !important;
}
body.dark-mode .lh-restore-toggle-card,
body.dark-theme .lh-restore-toggle-card,
[data-bs-theme="dark"] .lh-restore-toggle-card,
html.dark .lh-restore-toggle-card,
html.dark-mode .lh-restore-toggle-card {
    background: #111827 !important;
    border-color: rgba(255, 255, 255, 0.18) !important;
    color: #f8fafc !important;
}
body.dark-mode .lh-restore-progress-track,
body.dark-theme .lh-restore-progress-track,
[data-bs-theme="dark"] .lh-restore-progress-track,
html.dark .lh-restore-progress-track,
html.dark-mode .lh-restore-progress-track {
    background: rgba(255, 255, 255, 0.16) !important;
}
body.dark-mode .lh-restore-error,
body.dark-theme .lh-restore-error,
[data-bs-theme="dark"] .lh-restore-error,
html.dark .lh-restore-error,
html.dark-mode .lh-restore-error {
    background: rgba(153, 27, 27, 0.3) !important;
    border-color: rgba(248, 113, 113, 0.45) !important;
    color: #fecaca !important;
}
</style>

<div class="card p-4 p-md-5 mb-4 shadow-sm lh-card" x-data="livingHeirloomPip()" x-init="initHeirloomPip()">
    <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px; margin-bottom:12px;">
        <span class="lh-animator-pill" style="font-size:11px; font-weight:800; letter-spacing:1px; text-transform:uppercase; padding:4px 12px; border-radius:999px;">
            🎬 Living Motion Photo-to-Video Engine
        </span>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span id="heirloomStateBadge" class="lh-state-badge">
                Ready for Photo-to-Video
            </span>
            <button type="button" class="spip-trigger" x-show="!isRestoreMode" @click="togglePipPopout()" :aria-pressed="pipForced && !pipMinimised" title="Pop out preview while editing">
                <i class="bi bi-pip" aria-hidden="true"></i>
                <span x-text="(pipForced && !pipMinimised) ? 'Docked' : 'Pop out'"></span>
            </button>
        </div>
    </div>

    <h2 class="lh-title">
        Turn Any Family Portrait into a Real Living Video
    </h2>
    <p class="lh-subtitle">
        Make loved ones and cherished ancestors genuinely <strong>smile, speak a tribute, wave, laugh, or nod</strong> with identity-locked neural video frames, MediaPipe 478-point Delaunay face morphing, and real voice lip-sync — or stitch <strong>2–5 photos</strong> into a warm <strong>Memory Reel</strong>.
    </p>

    <div class="d-flex flex-wrap gap-2 mb-3" role="tablist" aria-label="Living Motion studio mode">
        <button type="button" id="lhModeSingleBtn" class="lh-preset-pill is-active" data-studio-mode="single" role="tab" aria-selected="true" aria-pressed="true">
            <span>📸 Single Photo</span>
        </button>
        <button type="button" id="lhModeReelBtn" class="lh-preset-pill" data-studio-mode="memory_reel" role="tab" aria-selected="false" aria-pressed="false">
            <span>🎞️ Memory Reel (2–5 Photos)</span>
        </button>
        <button type="button" id="lhModeRestoreBtn" class="lh-preset-pill" data-studio-mode="restore" role="tab" aria-selected="false" aria-pressed="false">
            <span>🕰️ Restore Old Photo</span>
        </button>
    </div>

    <div class="row g-4 align-items-start">
        <!-- Left: Photo-to-Video Stage -->
        <div class="col-md-5 text-center">
            <div id="heirloomStageWrap" class="lh-stage-shell">
                <video id="heirloomVideoPlayer" class="d-none w-100" controls autoplay muted loop playsinline webkit-playsinline preload="auto" style="display:block; aspect-ratio:8/9; object-fit:cover; background:#0f172a;"></video>
                <canvas id="heirloomCanvas" width="512" height="576" style="width:100%; height:auto; display:block; aspect-ratio:8/9; background:#1e1b18; touch-action:none;"></canvas>

                <div id="heirloomGeneratingOverlay" class="lh-generating-overlay d-none" role="status" aria-live="polite">
                    <div class="spinner-border text-warning" role="status" aria-hidden="true"></div>
                    <div id="heirloomProgressLabel" style="font-weight:800; font-size:14px;">Analysing portrait…</div>
                    <div id="heirloomProgressSub" style="font-size:12px; color:#cbd5e1;">Generating expression &amp; gesture keyframes</div>
                    <div id="heirloomProgressBarWrap" style="width:82%; max-width:240px;">
                        <div style="height:8px; width:100%; background:rgba(255,255,255,0.18); border-radius:999px; overflow:hidden;">
                            <div id="heirloomProgressBarFill" style="height:100%; width:10%; background:linear-gradient(90deg,#f59e0b,#fbbf24); border-radius:999px; transition:width 0.35s ease;"></div>
                        </div>
                        <div id="heirloomProgressPct" style="font-size:11px; font-weight:700; color:#fde68a; margin-top:4px;">10%</div>
                    </div>
                </div>

                <div id="heirloomCaptionOverlay" class="d-none" style="position:absolute; left:12px; right:12px; bottom:14px; z-index:4; pointer-events:none; background:rgba(15,23,42,0.86); color:#ffffff; padding:8px 12px; border-radius:10px; font-size:12.5px; font-weight:600; line-height:1.35;"></div>
            </div>

            <div id="heirloomStageSwitch" class="d-none justify-content-center gap-2 mt-2" role="group" aria-label="Stage view mode">
                <button type="button" id="lhShowMp4Btn" class="lh-stage-mode-btn is-active">🎬 MP4 Video</button>
                <button type="button" id="lhShowMorphBtn" class="lh-stage-mode-btn">✨ Interactive Morph</button>
            </div>

            <div id="heirloomProviderInfo" class="lh-hint">
                Engine: {{ e($capsInfo['label'] ?? 'ATG Neural Photo-to-Video') }}
            </div>

            <audio id="heirloomVoiceAudio" class="w-100 mt-2 d-none" crossorigin="anonymous" controls></audio>
        </div>

        <!-- Right: Controls -->
        <div class="col-md-7">
            <div id="lhSingleControlsWrap">
            <!-- 1. Portrait Source -->
            <div class="p-3 rounded-4 mb-3 lh-panel">
                <label for="heirloomUploadInput" class="form-label fw-bold lh-panel-label">1. Choose Portrait Photo</label>
                <input type="file" id="heirloomUploadInput" accept="image/jpeg,image/png,image/webp" class="form-control mb-2" style="min-height:44px;">

                @if(!empty($treeInventory['photographed']))
                <select id="heirloomTreePortraitSelect" class="form-select mb-2" style="min-height:44px; max-width:100%; overflow:hidden; text-overflow:ellipsis;" aria-label="Choose Family Tree Portrait">
                    <option value="">Select from Family Tree…</option>
                    @foreach($treeInventory['photographed'] as $pm)
                        <option value="{{ $pm['photo_url'] }}">{{ $pm['full_name'] }}</option>
                    @endforeach
                </select>
                @endif

                <button type="button" id="loadSampleAncestorBtn" class="btn btn-sm fw-bold lh-btn-secondary">
                    Reset Sample Portrait 👵
                </button>
            </div>

            <!-- 2. Motion & Gesture Action -->
            <div class="p-3 rounded-4 mb-3 lh-panel">
                <span class="form-label d-block fw-bold lh-panel-label mb-2">2. Choose Video Action (Smile, Talk or Gesture)</span>
                <div class="d-flex flex-wrap gap-2 mb-2" id="heirloomMotionPresetGroup" role="radiogroup" aria-label="Photo-to-video motion presets">
                    @foreach($presetsList as $idx => $preset)
                        <button type="button"
                            class="lh-preset-pill {{ $idx === 0 ? 'is-active' : '' }}"
                            data-motion-preset="{{ $preset['key'] }}"
                            title="{{ $preset['tagline'] }}"
                            aria-pressed="{{ $idx === 0 ? 'true' : 'false' }}">
                            <span aria-hidden="true">{{ $preset['icon'] }}</span>
                            <span>{{ $preset['label'] }}</span>
                        </button>
                    @endforeach
                </div>
                <label for="heirloomCustomPromptInput" class="form-label small lh-hint mb-1">Optional custom motion direction (max 160 characters)</label>
                <input type="text" id="heirloomCustomPromptInput" class="form-control" maxlength="160"
                    placeholder="e.g. Smile warmly, wave gently with right hand, and nod"
                    style="min-height:44px;">
            </div>
            </div>

            <!-- Memory Reel (2-5 Photos) Controls -->
            <div id="lhMemoryReelControlsWrap" class="d-none">
                <div class="p-3 rounded-4 mb-3 lh-panel">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                        <span class="form-label fw-bold lh-panel-label mb-0">1. Select &amp; Reorder 2–5 Family Photos</span>
                        <div class="d-flex align-items-center gap-2">
                            <span id="lhReelCountBadge" class="lh-state-badge">0 / 5 selected</span>
                            <button type="button" id="lhReelClearBtn" class="btn btn-sm fw-bold lh-btn-secondary" style="min-height:44px;">
                                Clear All
                            </button>
                        </div>
                    </div>

                    <div id="lhReelSelectedList" class="lh-reel-filmstrip mb-2" aria-label="Selected Memory Reel photos in playback order">
                        <span class="small lh-hint m-0">Pick 2 to 5 family photos below or upload from your device. Drag or tap ◀ / ▶ to reorder.</span>
                    </div>

                    <label for="lhReelUploadInput" class="form-label small fw-semibold lh-panel-label mb-1">Upload photos from device (JPEG, PNG or WebP)</label>
                    <input type="file" id="lhReelUploadInput" accept="image/jpeg,image/png,image/webp" multiple class="form-control mb-3" style="min-height:44px;">

                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-1">
                        <span class="small fw-semibold lh-panel-label">Or tap photos from your Family Gallery &amp; Tree</span>
                        <span class="small lh-hint m-0">Smooth crossfades &bull; 12–20s H.264 MP4</span>
                    </div>
                    <div id="lhReelGalleryGrid" class="lh-reel-gallery-grid" aria-label="Family gallery photo picker"></div>
                </div>
            </div>

            <!-- Restore Old Photo (Two-Step Heritage Archival Repair & Natural Colourisation) -->
            <div id="lhRestoreControlsWrap" class="d-none">
                <div class="p-3 rounded-4 mb-3 lh-panel">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                        <span class="form-label fw-bold lh-panel-label mb-0">1. Restore &amp; Colourise a Vintage Family Photo</span>
                        <span id="lhRestoreSourceBadge" class="lh-state-badge text-truncate" style="max-width: 220px;">Using current portrait</span>
                    </div>
                    <p class="lh-hint mt-0 mb-2">
                        Automatically trims snapshot borders, softens glass glare, removes scratches, creases and stains, and restores lifelike detail while preserving authentic facial likeness.
                    </p>

                    <label for="lhRestoreUploadInput" class="form-label small fw-semibold lh-panel-label mb-1">Upload old photo (JPEG, PNG, WebP or HEIC) — or use loaded portrait</label>
                    <input type="file" id="lhRestoreUploadInput" accept="image/jpeg,image/png,image/webp,image/heic,image/heif,.heic,.heif" class="form-control mb-2" style="min-height:44px;">

                    @if(!empty($treeInventory['photographed']))
                    <select id="lhRestoreTreeSelect" class="form-select mb-3" style="min-height:44px; max-width:100%; overflow:hidden; text-overflow:ellipsis;" aria-label="Choose Family Tree Portrait to restore">
                        <option value="">Select from Family Tree…</option>
                        @foreach($treeInventory['photographed'] as $pm)
                            <option value="{{ $pm['photo_url'] }}">{{ $pm['full_name'] }}</option>
                        @endforeach
                    </select>
                    @endif

                    <!-- Colourisation Toggle: Restore Natural Colour (default ON) vs Keep Classic B&W -->
                    <div class="lh-restore-toggle-card mb-2">
                        <label for="lhRestoreColourToggle" class="mb-0" style="cursor:pointer; flex:1 1 auto; min-width:0;">
                            <div id="lhRestoreColourTitle" class="fw-bold lh-panel-label">🎨 Restore Natural Colour</div>
                            <div id="lhRestoreColourSub" class="small lh-hint mt-0">Restores lifelike skin tones &amp; fabrics — switch off to Keep Classic B&amp;W.</div>
                        </label>
                        <input type="checkbox" id="lhRestoreColourToggle" class="lh-restore-switch-input" role="switch" checked aria-checked="true" aria-label="Restore Natural Colour (off keeps Classic Black and White)">
                    </div>

                    <div class="d-flex flex-wrap gap-2 mb-3" role="group" aria-label="Colourisation mode">
                        <button type="button" id="lhRestoreColourOnBtn" class="lh-preset-pill is-active" aria-pressed="true">
                            <span>🎨 Restore Natural Colour</span>
                        </button>
                        <button type="button" id="lhRestoreColourOffBtn" class="lh-preset-pill" aria-pressed="false">
                            <span>🖤 Keep Classic B&amp;W</span>
                        </button>
                    </div>

                    <!-- Auto-Frame & De-Glare Switch -->
                    <div class="lh-restore-toggle-card mb-3">
                        <label for="lhRestoreAutoFrameToggle" class="mb-0" style="cursor:pointer; flex:1 1 auto; min-width:0;">
                            <div class="fw-bold lh-panel-label">🖼️ Auto-Frame &amp; De-Glare</div>
                            <div class="small lh-hint mt-0">Trims table or picture-frame borders and softens flash glare on printed photos.</div>
                        </label>
                        <input type="checkbox" id="lhRestoreAutoFrameToggle" class="lh-restore-switch-input" role="switch" checked aria-checked="true" aria-label="Auto-frame and de-glare printed photo snapshots">
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <button type="button" id="lhRestoreRunBtn" data-spin="true" class="lh-restore-cta-primary">
                            <span>✨ Restore Photo</span>
                        </button>
                    </div>

                    <!-- Async Progress Bar -->
                    <div id="lhRestoreProgressWrap" class="d-none mt-3" role="status" aria-live="polite">
                        <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                            <span id="lhRestoreProgressLabel" class="small fw-bold lh-panel-label">Removing scratches &amp; restoring clarity…</span>
                            <span id="lhRestoreProgressPct" class="small fw-bold" style="color:#b45309;">15%</span>
                        </div>
                        <div class="lh-restore-progress-track">
                            <div id="lhRestoreProgressFill" class="lh-restore-progress-fill" style="width:15%;"></div>
                        </div>
                    </div>

                    <!-- Polite Quota (429) & Error Box -->
                    <div id="lhRestoreErrorBox" class="d-none mt-3 p-3 rounded-3 lh-restore-error" role="alert"></div>
                </div>

                <!-- Step 2: Interactive Before / After Comparison Slider & Action CTAs -->
                <div id="lhCompareSliderWrap" class="d-none p-3 rounded-4 mb-3 lh-panel">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                        <span class="form-label fw-bold lh-panel-label mb-0">2. Inspect Before &amp; After</span>
                        <span id="lhRestoreMetaBadge" class="lh-state-badge">Restored • Ready</span>
                    </div>

                    <div id="lhCompareStage" class="lh-compare-stage" style="--lh-compare-pct: 50%;">
                        <img id="lhCompareBeforeImg" class="lh-compare-img" src="data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==" alt="Original family photo (Before)">
                        <div id="lhCompareAfterClip" class="lh-compare-after-clip">
                            <img id="lhCompareAfterImg" class="lh-compare-img" src="data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==" alt="Restored family photo (After)">
                        </div>
                        <span id="lhCompareLabelBefore" class="lh-compare-badge lh-compare-badge--before">After</span>
                        <span id="lhCompareLabelAfter" class="lh-compare-badge lh-compare-badge--after">Before</span>
                        <div id="lhCompareDivider" class="lh-compare-divider" aria-hidden="true"></div>
                        <button type="button" id="lhCompareHandle" class="lh-compare-handle"
                                role="slider"
                                aria-label="Drag to compare Original and Restored photo"
                                aria-valuemin="0"
                                aria-valuemax="100"
                                aria-valuenow="50">
                            <span aria-hidden="true">↔</span>
                        </button>
                    </div>

                    <div class="mt-2">
                        <input type="range" id="lhCompareRange" class="lh-compare-range" min="0" max="100" value="50" step="1" aria-label="Before and After comparison slider">
                        <div class="d-flex align-items-center justify-content-between small lh-hint mt-0">
                            <span>Original (0%)</span>
                            <span id="lhComparePctReadout" class="fw-bold lh-panel-label">50%</span>
                            <span>Restored (100%)</span>
                        </div>
                    </div>

                    <div class="lh-restore-cta-row">
                        <button type="button" id="lhNowMakeItMoveBtn" class="lh-restore-cta-primary">
                            <span>🎬 Now Make It Move</span>
                        </button>
                        <button type="button" id="lhSaveRestoredBtn" data-spin="true" class="lh-restore-cta-save">
                            <span>🏛️ Save Restored Photo to Gallery</span>
                        </button>
                    </div>

                    <div id="lhRestoreStatusMsg" class="d-none small fw-bold mt-2 lh-restore-status-msg" role="status" aria-live="polite"></div>
                </div>
            </div>

            <!-- 3. Voice & Speech (Own Voice or AI Voice) -->
            <div id="lhVoiceAndOptionsPanel" class="p-3 rounded-4 mb-3 lh-panel">
                <label for="heirloomTributeInput" class="form-label fw-bold lh-panel-label">3. Make Portrait Talk (Use Your Own Voice or AI Voice)</label>
                <div class="d-flex flex-wrap gap-2 mb-2 align-items-center">
                    <input type="file" id="heirloomAudioUpload" accept="audio/wav,audio/mpeg,audio/mp3,audio/webm,audio/ogg,audio/mp4,.wav,.mp3,.m4a,.webm,.ogg" class="form-control" style="min-height:44px; flex:1 1 200px;" aria-label="Upload your own voice note">
                    <button type="button" id="recordVoiceBtn" class="btn fw-bold"
                        style="min-height:44px; min-width:44px; background:#be123c; color:#ffffff; border:0; border-radius:10px; white-space:nowrap; flex-shrink:0;">
                        🎙️ Record My Voice
                    </button>
                </div>
                <div class="d-flex align-items-center gap-2 flex-wrap mb-2">
                    <span id="heirloomRecCountdown" class="badge rounded-pill d-none" style="background:#be123c; color:#ffffff; font-size:12px; padding:6px 12px;"></span>
                    <canvas id="heirloomMicMeter" width="220" height="30" class="d-none rounded-pill" style="background:#0f172a; border:1px solid rgba(190,18,60,0.45); max-width:100%;"></canvas>
                </div>
                <div id="ownVoiceStatusRow" class="d-none align-items-center justify-content-between flex-wrap gap-2 p-2 mb-2 rounded-3" style="background:rgba(16,185,129,0.12); border:1px solid rgba(16,185,129,0.35);">
                    <span id="ownVoiceStatusLabel" class="small fw-bold" style="color:#047857;">🎙️ Using your own voice • ✨ Studio Polished</span>
                    <button type="button" id="clearVoiceBtn" class="btn btn-sm lh-btn-secondary fw-bold" style="min-height:44px; min-width:44px; white-space:nowrap; flex-shrink:0;">
                        ✕ Remove Voice
                    </button>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <input type="text" id="heirloomTributeInput" class="form-control" maxlength="500"
                        placeholder="Optional spoken tribute (AI voice)..."
                        style="min-height:44px; flex:1 1 200px;">
                    <select id="heirloomVoiceSelect" class="form-select" aria-label="Choose natural AI voice" style="min-height:44px; flex:0 1 175px;">
                        @foreach($voicesMap as $vKey => $vLabel)
                            <option value="{{ $vKey }}">{{ $vLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <!-- 4. Format, Group Photo, Music Bed & Vintage Restoration -->
                <div class="d-flex flex-wrap align-items-center gap-2 mt-2 pt-2" style="border-top: 1px dashed rgba(148,163,184,0.35);">
                    <select id="heirloomOutputFormatSelect" class="form-select form-select-sm" aria-label="Video export format" style="min-height:44px; flex:1 1 170px;">
                        <option value="portrait" selected>🖼️ Portrait (Feed)</option>
                        <option value="story_9_16">📱 9:16 WhatsApp Story</option>
                    </select>
                    <select id="heirloomMusicBedSelect" class="form-select form-select-sm" aria-label="Optional background ambient music" style="min-height:44px; flex:1 1 170px;">
                        <option value="none" selected>🎵 No Music</option>
                        <option value="warm_piano">🎹 Warm Piano</option>
                        <option value="joyful_celebration">🎉 Joyful Celebration</option>
                        <option value="nostalgic_acoustic">🎸 Nostalgic Acoustic</option>
                    </select>
                    <label id="lhGroupToggleLabel" class="btn btn-sm lh-btn-secondary d-inline-flex align-items-center gap-2 px-3 mb-0" style="min-height:44px; cursor:pointer;" title="Preserves wide framing and applies subtle micro-expressions &amp; slow push-in for every person in the photo">
                        <input type="checkbox" id="heirloomGroupPhotoCheck" style="width:18px; height:18px; accent-color:#b45309;">
                        <span>👨‍👩‍👧‍👦 Group Photo</span>
                    </label>
                    <label id="lhRestoreToggleLabel" class="btn btn-sm lh-btn-secondary d-inline-flex align-items-center gap-2 px-3 mb-0" style="min-height:44px; cursor:pointer;">
                        <input type="checkbox" id="heirloomRestoreCheck" style="width:18px; height:18px; accent-color:#b45309;">
                        <span>🕰️ Restore Old Photo</span>
                    </label>
                    <label class="btn btn-sm lh-btn-secondary d-inline-flex align-items-center gap-2 px-3 mb-0" style="min-height:44px; cursor:pointer;">
                        <input type="checkbox" id="heirloomBurnCaptionsCheck" checked style="width:18px; height:18px; accent-color:#b45309;">
                        <span>💬 Burn Captions</span>
                    </label>
                    <label id="lhCinemaToggleLabel" class="btn btn-sm lh-btn-secondary d-inline-flex align-items-center gap-2 px-3 mb-0" style="min-height:44px; cursor:pointer;">
                        <input type="checkbox" id="heirloomCinemaZoomCheck" checked style="width:18px; height:18px; accent-color:#b45309;">
                        <span>🎥 Cinema Zoom</span>
                    </label>
                </div>
            </div>
        </div>
    </div>

    <!-- Primary Action Bar -->
    <div id="lhPrimaryActionBar" class="lh-action-bar">
        <div style="display:flex; flex-wrap:wrap; gap:8px;">
            <button type="button" id="generateLivingVideoBtn" data-spin="true"
                style="min-height:46px; min-width:44px; padding:0 22px; background:linear-gradient(135deg,#d97706,#b45309); border:0; border-radius:12px; color:#ffffff; font-weight:800; font-size:14px; cursor:pointer; display:inline-flex; align-items:center; gap:8px; white-space:nowrap; flex-shrink:0;">
                <span>Generate Living Video</span>
                <span aria-hidden="true">🎬</span>
            </button>
            <button type="button" id="startHeirloomAnimBtn" class="lh-btn-secondary px-3 fw-bold" style="display:inline-flex; align-items:center; gap:6px;">
                <span>Play Morph</span>
                <span aria-hidden="true">✨</span>
            </button>
            <button type="button" id="exportHeirloomClipBtn" data-spin="true" class="lh-btn-export">
                <span>Download Video ⬇️</span>
            </button>
            <button type="button" id="exportWhatsAppStoryBtn" data-spin="true"
                style="min-height:46px; min-width:44px; padding:0 16px; background:linear-gradient(135deg,#15803d,#16a34a); border:0; border-radius:12px; color:#ffffff; font-weight:800; font-size:13px; cursor:pointer; display:inline-flex; align-items:center; gap:6px; white-space:nowrap; flex-shrink:0;"
                title="Export or share a vertical 9:16 WhatsApp Story MP4 (H.264 Main L3.1)">
                <span>📲 9:16 WhatsApp Story</span>
            </button>
            <button type="button" id="saveHeirloomBtn" data-spin="true"
                style="min-height:46px; min-width:44px; padding:0 16px; background:linear-gradient(135deg,#059669,#10b981); border:0; border-radius:12px; color:#ffffff; font-weight:800; font-size:13px; cursor:pointer; display:inline-flex; align-items:center; gap:6px; white-space:nowrap; flex-shrink:0;">
                <span>Save Video to Vault 🏛️</span>
            </button>
            <button type="button" id="postHeirloomFeedBtn" data-spin="true"
                style="min-height:46px; min-width:44px; padding:0 16px; background:linear-gradient(135deg,#a31621,#be123c); border:0; border-radius:12px; color:#ffffff; font-weight:800; font-size:13px; cursor:pointer; display:inline-flex; align-items:center; gap:6px; white-space:nowrap; flex-shrink:0;">
                <span>Post Video to Feed 📣</span>
            </button>
        </div>
        <div id="heirloomFeedback" style="font-size:13px; color:#047857; font-weight:700; display:none;">
            Saved to Family Vault!
        </div>
    </div>

    {{-- Floating PiP & Expandable Preview for Living Heirloom --}}
    @include('member.includes.studioPip', [
        'mode' => 'canvas',
        'title' => 'Living heirloom preview',
        'blockedExpr' => '!heirloomMotionTabActive || isRestoreMode || (isMemoryReelMode && _isMobileViewport())',
        'hasVideoControls' => false,
    ])
</div>

<script src="/public/js/studio-pip.js?v={{ assetVersion('js/studio-pip.js') }}" nonce="{{ csp_nonce($nonce ?? null) }}"></script>
<script src="/public/js/atg-living-motion-engine.js?v={{ assetVersion('js/atg-living-motion-engine.js') }}" nonce="{{ csp_nonce($nonce ?? null) }}"></script>
<script src="/public/js/heirloom-animator.js?v={{ assetVersion('js/heirloom-animator.js') }}" nonce="{{ csp_nonce($nonce ?? null) }}"></script>
<script nonce="{{ csp_nonce($nonce ?? null) }}">
function livingHeirloomPip() {
    var base = window.FPStudioPip ? window.FPStudioPip.create({
        stageSelector: '#heirloomStageWrap',
        canvasSelector: '#heirloomCanvas',
        storageKey: 'fp_pip_living_heirloom',
        fps: 12,
    }) : {
        stageVisible: true,
        pipForced: false,
        pipMinimised: false,
        pipExpanded: false,
        pipBottom: false,
        initPip: function () {},
        isPipDockVisible: function () { return false; },
        isPipPillVisible: function () { return false; },
        togglePipPopout: function () {},
        minimisePip: function () {},
        restorePip: function () {},
        expandPip: function () {},
        closeExpandedPip: function () {},
        toggleCorner: function () {},
    };

    return Object.assign({}, base, {
        heirloomMotionTabActive: true,
        isMemoryReelMode: false,
        isRestoreMode: false,
        _isMobileViewport: function () {
            if (window.matchMedia) {
                return window.matchMedia('(max-width: 767.98px)').matches;
            }
            return window.innerWidth < 768;
        },
        collapsePipAllViewports: function () {
            this.pipMinimised = true;
            this.pipForced = false;
            this.pipExpanded = false;
        },
        collapseMobilePip: function () {
            if (!this._isMobileViewport()) return;
            this.collapsePipAllViewports();
        },
        initHeirloomPip: function () {
            var self = this;
            if (typeof this.initPip === 'function') {
                this.initPip();
            }
            var panel = document.getElementById('tabPanelMotion');
            self.heirloomMotionTabActive = !panel || !panel.classList.contains('d-none');
            window.addEventListener('heirloom:tab-changed', function (e) {
                var key = e && e.detail ? e.detail.tabKey : 'motion';
                self.heirloomMotionTabActive = (key === 'motion');
                if (!self.heirloomMotionTabActive) {
                    self.pipExpanded = false;
                }
            });

            var reelWrap = document.getElementById('lhMemoryReelControlsWrap');
            var restoreWrap = document.getElementById('lhRestoreControlsWrap');
            self.isMemoryReelMode = Boolean(reelWrap && !reelWrap.classList.contains('d-none'));
            self.isRestoreMode = Boolean(restoreWrap && !restoreWrap.classList.contains('d-none'));
            if (self.isRestoreMode) {
                self.collapsePipAllViewports();
            } else if (self.isMemoryReelMode) {
                self.collapseMobilePip();
            }

            window.addEventListener('heirloom:studio-mode-changed', function (e) {
                var mode = e && e.detail ? e.detail.mode : 'single';
                self.isMemoryReelMode = (mode === 'memory_reel');
                self.isRestoreMode = (mode === 'restore');
                if (self.isRestoreMode) {
                    self.collapsePipAllViewports();
                } else if (self.isMemoryReelMode) {
                    self.collapseMobilePip();
                }
            });

            if ('IntersectionObserver' in window) {
                if (reelWrap) {
                    var reelObs = new IntersectionObserver(function (entries) {
                        if (entries[0] && entries[0].isIntersecting && !reelWrap.classList.contains('d-none')) {
                            self.collapseMobilePip();
                        }
                    }, { threshold: 0.08 });
                    reelObs.observe(reelWrap);
                }
                if (restoreWrap) {
                    var restoreObs = new IntersectionObserver(function (entries) {
                        if (entries[0] && entries[0].isIntersecting && !restoreWrap.classList.contains('d-none')) {
                            self.collapsePipAllViewports();
                        }
                    }, { threshold: 0.08 });
                    restoreObs.observe(restoreWrap);
                }
            }

            window.addEventListener('resize', function () {
                if (self.isRestoreMode) {
                    self.collapsePipAllViewports();
                } else if (self.isMemoryReelMode) {
                    self.collapseMobilePip();
                }
            });
        },
    });
}
</script>
<script nonce="{{ csp_nonce($nonce ?? null) }}">
document.addEventListener('DOMContentLoaded', function() {
    var csrfToken = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var stageWrap = document.getElementById('heirloomStageWrap');
    var canvas = document.getElementById('heirloomCanvas');
    var videoPlayer = document.getElementById('heirloomVideoPlayer');
    var stageSwitch = document.getElementById('heirloomStageSwitch');
    var showMp4Btn = document.getElementById('lhShowMp4Btn');
    var showMorphBtn = document.getElementById('lhShowMorphBtn');
    var overlayEl = document.getElementById('heirloomGeneratingOverlay');
    var progressLabel = document.getElementById('heirloomProgressLabel');
    var progressSub = document.getElementById('heirloomProgressSub');
    var progressBarFill = document.getElementById('heirloomProgressBarFill');
    var progressPctEl = document.getElementById('heirloomProgressPct');
    var providerInfo = document.getElementById('heirloomProviderInfo');

    var generateBtn = document.getElementById('generateLivingVideoBtn');
    var startBtn = document.getElementById('startHeirloomAnimBtn');
    var sampleBtn = document.getElementById('loadSampleAncestorBtn');
    var saveBtn = document.getElementById('saveHeirloomBtn');
    var postFeedBtn = document.getElementById('postHeirloomFeedBtn');
    var exportBtn = document.getElementById('exportHeirloomClipBtn');
    var waStoryBtn = document.getElementById('exportWhatsAppStoryBtn');
    var uploadInput = document.getElementById('heirloomUploadInput');
    var treeSelect = document.getElementById('heirloomTreePortraitSelect');
    var audioUpload = document.getElementById('heirloomAudioUpload');
    var audioEl = document.getElementById('heirloomVoiceAudio');
    var recordBtn = document.getElementById('recordVoiceBtn');
    var tributeInput = document.getElementById('heirloomTributeInput');
    var voiceSelect = document.getElementById('heirloomVoiceSelect');
    var outputFormatSelect = document.getElementById('heirloomOutputFormatSelect');
    var musicBedSelect = document.getElementById('heirloomMusicBedSelect');
    var groupPhotoCheck = document.getElementById('heirloomGroupPhotoCheck');
    var restoreCheck = document.getElementById('heirloomRestoreCheck');
    var burnCaptionsCheck = document.getElementById('heirloomBurnCaptionsCheck');
    var cinemaZoomCheck = document.getElementById('heirloomCinemaZoomCheck');
    var customPromptInput = document.getElementById('heirloomCustomPromptInput');
    var captionOverlay = document.getElementById('heirloomCaptionOverlay');
    var badge = document.getElementById('heirloomStateBadge');
    var feedback = document.getElementById('heirloomFeedback');
    var presetButtons = document.querySelectorAll('[data-motion-preset]');

    function readAndDownscalePhotoFile(file, maxEdge, onDone, onErr) {
        var limitEdge = Number(maxEdge) > 0 ? Number(maxEdge) : 2048;
        function readRaw() {
            var reader = new FileReader();
            reader.onload = function() {
                if (typeof reader.result === 'string' && reader.result.indexOf('data:image/') === 0) {
                    onDone(reader.result);
                } else if (typeof onErr === 'function') {
                    onErr();
                }
            };
            reader.onerror = function() {
                if (typeof onErr === 'function') onErr();
            };
            reader.readAsDataURL(file);
        }
        var name = String((file && file.name) || '');
        var type = String((file && file.type) || '');
        if (/\.(heic|heif)$/i.test(name) || /heic|heif/i.test(type) || typeof URL === 'undefined' || typeof URL.createObjectURL !== 'function') {
            readRaw();
            return;
        }
        var objectUrl = '';
        try {
            objectUrl = URL.createObjectURL(file);
        } catch (_) {
            readRaw();
            return;
        }
        var img = new Image();
        img.onload = function() {
            try { URL.revokeObjectURL(objectUrl); } catch (_) {}
            var w = img.naturalWidth || 0;
            var h = img.naturalHeight || 0;
            var longEdge = Math.max(w, h);
            if (!(w > 0 && h > 0 && (longEdge > limitEdge || (file && file.size > 2000000)))) {
                readRaw();
                return;
            }
            var scale = longEdge > limitEdge ? (limitEdge / longEdge) : 1;
            var outW = Math.max(16, Math.round(w * scale));
            var outH = Math.max(16, Math.round(h * scale));
            try {
                var c = document.createElement('canvas');
                c.width = outW;
                c.height = outH;
                var cctx = c.getContext('2d');
                if (!cctx) {
                    readRaw();
                    return;
                }
                cctx.drawImage(img, 0, 0, outW, outH);
                var dataUrl = c.toDataURL('image/jpeg', 0.92);
                if (typeof dataUrl === 'string' && dataUrl.indexOf('data:image/') === 0) {
                    onDone(dataUrl);
                } else {
                    readRaw();
                }
            } catch (_) {
                readRaw();
            }
        };
        img.onerror = function() {
            try { URL.revokeObjectURL(objectUrl); } catch (_) {}
            readRaw();
        };
        img.src = objectUrl;
    }

    var activePortraitLabel = 'Family Portrait';
    var activePortraitSource = '';
    var activeMotionPreset = 'warm_smile';
    var activeStudioMode = 'single';
    var activeVideoUrl = '';
    var activeVideoFormat = 'portrait';
    var activeVideoFingerprint = '';
    var activeAudioBase64 = '';
    var activeKeyframes = [];
    var activeTributeCaption = '';
    var animator = null;
    var progressTimer = null;
    var isGeneratingVideo = false;

    var modeSingleBtn = document.getElementById('lhModeSingleBtn');
    var modeReelBtn = document.getElementById('lhModeReelBtn');
    var modeRestoreBtn = document.getElementById('lhModeRestoreBtn');
    var singleControlsWrap = document.getElementById('lhSingleControlsWrap');
    var reelControlsWrap = document.getElementById('lhMemoryReelControlsWrap');
    var restoreControlsWrap = document.getElementById('lhRestoreControlsWrap');
    var voiceAndOptionsPanel = document.getElementById('lhVoiceAndOptionsPanel');
    var primaryActionBar = document.getElementById('lhPrimaryActionBar');
    var groupToggleLabel = document.getElementById('lhGroupToggleLabel');
    var restoreToggleLabel = document.getElementById('lhRestoreToggleLabel');
    var cinemaToggleLabel = document.getElementById('lhCinemaToggleLabel');
    var reelSelectedList = document.getElementById('lhReelSelectedList');
    var reelCountBadge = document.getElementById('lhReelCountBadge');
    var reelClearBtn = document.getElementById('lhReelClearBtn');
    var reelUploadInput = document.getElementById('lhReelUploadInput');
    var reelGalleryGrid = document.getElementById('lhReelGalleryGrid');
    var REEL_GALLERY_PHOTOS = @json($reelGalleryPhotos);
    var selectedReelPhotos = [];
    var draggedReelIdx = -1;

    // Track 2: Restore Old Photo & Interactive Before/After Comparison DOM refs
    var restoreSourceBadge = document.getElementById('lhRestoreSourceBadge');
    var restoreUploadInput = document.getElementById('lhRestoreUploadInput');
    var restoreTreeSelect = document.getElementById('lhRestoreTreeSelect');
    var restoreColourToggle = document.getElementById('lhRestoreColourToggle');
    var restoreColourTitle = document.getElementById('lhRestoreColourTitle');
    var restoreColourSub = document.getElementById('lhRestoreColourSub');
    var restoreColourOnBtn = document.getElementById('lhRestoreColourOnBtn');
    var restoreColourOffBtn = document.getElementById('lhRestoreColourOffBtn');
    var restoreAutoFrameToggle = document.getElementById('lhRestoreAutoFrameToggle');
    var restoreRunBtn = document.getElementById('lhRestoreRunBtn');
    var restoreProgressWrap = document.getElementById('lhRestoreProgressWrap');
    var restoreProgressLabel = document.getElementById('lhRestoreProgressLabel');
    var restoreProgressPct = document.getElementById('lhRestoreProgressPct');
    var restoreProgressFill = document.getElementById('lhRestoreProgressFill');
    var restoreErrorBox = document.getElementById('lhRestoreErrorBox');
    var compareSliderWrap = document.getElementById('lhCompareSliderWrap');
    var compareStage = document.getElementById('lhCompareStage');
    var compareBeforeImg = document.getElementById('lhCompareBeforeImg');
    var compareAfterImg = document.getElementById('lhCompareAfterImg');
    var compareHandle = document.getElementById('lhCompareHandle');
    var compareRange = document.getElementById('lhCompareRange');
    var comparePctReadout = document.getElementById('lhComparePctReadout');
    var restoreMetaBadge = document.getElementById('lhRestoreMetaBadge');
    var saveRestoredBtn = document.getElementById('lhSaveRestoredBtn');
    var nowMakeItMoveBtn = document.getElementById('lhNowMakeItMoveBtn');
    var restoreStatusMsg = document.getElementById('lhRestoreStatusMsg');

    var restoreUploadedDataUrl = '';
    var restoreSourceUrl = '';
    var restoreReadPromise = null;
    var uploadReadPromise = null;
    var reelReadPromise = null;
    var portraitLoadPromise = Promise.resolve();
    var animatorLoadedSource = '';
    var isRestoringPhoto = false;
    var isSavingRestored = false;
    var restoreProgressTimer = null;
    var activeRestoredResult = null;
    var activeRestoredFaceBoxes = [];
    var activeRestoredFaceBoxesSource = '';

    if (!canvas || (typeof AtgLivingHeirloomMotionStage === 'undefined' && typeof AtgLivingMotionEngine === 'undefined')) return;

    animator = typeof AtgLivingHeirloomMotionStage !== 'undefined'
        ? new AtgLivingHeirloomMotionStage(canvas)
        : new AtgLivingMotionEngine(canvas);
    animator.setEmotionMode(activeMotionPreset);

    function showAlert(msg, type) {
        if (typeof window.swalToast === 'function') {
            window.swalToast(msg, type || 'info');
        } else if (typeof Swal !== 'undefined') {
            Swal.fire({ icon: type === 'error' ? 'error' : 'info', title: 'Living Motion', text: msg });
        } else {
            alert(msg);
        }
    }

    function scrollToHeirloomStage() {
        if (!stageWrap || typeof stageWrap.scrollIntoView !== 'function') return;
        try {
            stageWrap.scrollIntoView({ behavior: 'smooth', block: 'center' });
        } catch (_) {
            stageWrap.scrollIntoView(true);
        }
    }

    function setStageView(mode) {
        var useMp4 = mode === 'mp4' && Boolean(activeVideoUrl);
        if (videoPlayer) {
            videoPlayer.classList.toggle('d-none', !useMp4);
            if (!useMp4 && !videoPlayer.paused) {
                videoPlayer.pause();
            }
        }
        canvas.classList.toggle('d-none', useMp4);
        if (showMp4Btn) showMp4Btn.classList.toggle('is-active', useMp4);
        if (showMorphBtn) showMorphBtn.classList.toggle('is-active', !useMp4);
        if (captionOverlay) {
            var showDomCaption = !useMp4 && Boolean(activeTributeCaption);
            captionOverlay.classList.toggle('d-none', !showDomCaption);
        }
        if (useMp4) {
            if (audioEl && !audioEl.paused) {
                audioEl.pause();
            }
            if (videoPlayer && typeof videoPlayer.play === 'function') {
                videoPlayer.play().catch(function() {});
            }
        }
    }

    function updateCardProgressUi(percent, label, sub) {
        var pct = Math.max(0, Math.min(100, parseInt(percent || 0, 10) || 0));
        if (progressBarFill) progressBarFill.style.width = pct + '%';
        if (progressPctEl) progressPctEl.textContent = pct + '%';
        if (label && progressLabel) progressLabel.textContent = label;
        if (sub && progressSub) progressSub.textContent = sub;
    }

    function setGeneratingState(busy, label, sub) {
        if (progressTimer) {
            clearInterval(progressTimer);
            progressTimer = null;
        }
        isGeneratingVideo = Boolean(busy);
        if (overlayEl) {
            overlayEl.classList.toggle('d-none', !busy);
        }
        if (generateBtn) {
            generateBtn.disabled = busy;
            if (busy) generateBtn.setAttribute('aria-busy', 'true');
            else generateBtn.removeAttribute('aria-busy');
            if (window.ScoreTenantSpinner) {
                if (busy) window.ScoreTenantSpinner.start(generateBtn);
                else window.ScoreTenantSpinner.stop(generateBtn);
            }
        }
        if (waStoryBtn) {
            waStoryBtn.disabled = Boolean(busy);
        }
        if (busy) {
            updateCardProgressUi(10, label || 'Analysing portrait…', sub || 'Generating sequential facial expressions');
            var stages = [
                [22, 'Preparing frames…', 'Validating high-resolution portrait assets'],
                [48, 'Generating motion & audio…', 'Building neural keyframes & studio audio'],
                [76, 'Compiling H.264 MP4…', 'Applying smooth crossfades & final mux']
            ];
            var step = 0;
            progressTimer = setInterval(function() {
                var item = stages[Math.min(step, stages.length - 1)];
                updateCardProgressUi(item[0], item[1], item[2]);
                if (step < stages.length - 1) step++;
            }, 3400);
        }
    }

    function resetGeneratedOutput() {
        activeVideoUrl = '';
        activeVideoFingerprint = '';
        activeKeyframes = [];
        activeTributeCaption = '';
        if (captionOverlay) captionOverlay.classList.add('d-none');
        if (animator && typeof animator.setVisemeTimeline === 'function') {
            animator.setVisemeTimeline(null);
        }
        if (!activeAudioBase64) {
            if (audioEl) {
                audioEl.pause();
                audioEl.removeAttribute('src');
                audioEl.classList.add('d-none');
            }
            if (animator && typeof animator.detachAudioElement === 'function') {
                animator.detachAudioElement();
            }
        }
        if (videoPlayer) {
            videoPlayer.pause();
            videoPlayer.removeAttribute('src');
            videoPlayer.classList.add('d-none');
        }
        if (stageSwitch) stageSwitch.classList.add('d-none');
        canvas.classList.remove('d-none');
    }

    function syncRestoreSourceBadge() {
        if (restoreSourceBadge) {
            restoreSourceBadge.textContent = activePortraitLabel ? ('Photo: ' + activePortraitLabel) : 'Using current portrait';
            restoreSourceBadge.title = restoreSourceBadge.textContent;
        }
    }

    function resetSinglePhotoGroupState() {
        if (groupPhotoCheck) {
            groupPhotoCheck.checked = false;
        }
        if (animator && typeof animator.setGroupMode === 'function') {
            animator.setGroupMode(false);
        }
        if (activeMotionPreset === 'group_celebration' || activeMotionPreset.indexOf('group_') === 0) {
            selectMotionPreset('warm_smile');
        }
    }

    function loadSourceIntoAnimator(src, label) {
        var cleanSrc = typeof src === 'string' ? src.trim() : '';
        if (!cleanSrc) return Promise.resolve();
        if (!/^(?:https?:|data:|blob:|\/)/i.test(cleanSrc)) {
            cleanSrc = '/' + cleanSrc;
        }
        activePortraitSource = cleanSrc;
        animatorLoadedSource = '';
        if (label) activePortraitLabel = label.trim();
        syncRestoreSourceBadge();
        resetGeneratedOutput();
        if (badge) badge.textContent = 'Loading ' + activePortraitLabel + '…';
        portraitLoadPromise = animator.loadImage(cleanSrc).then(function() {
            animatorLoadedSource = cleanSrc;
            if (badge) badge.textContent = activePortraitLabel + ' Ready';
        }).catch(function() {
            animatorLoadedSource = '';
            if (badge) badge.textContent = 'Unable to load portrait';
        });
        return portraitLoadPromise;
    }

    window.__heirloomLoadExternalPortrait = function(src, label) {
        loadSourceIntoAnimator(src, label);
    };

    var initSample = function() {
        var temp = document.createElement('canvas');
        temp.width = 512;
        temp.height = 576;
        var tCtx = temp.getContext('2d');
        var grad = tCtx.createLinearGradient(0, 0, 512, 576);
        grad.addColorStop(0, '#332920');
        grad.addColorStop(1, '#1a140f');
        tCtx.fillStyle = grad;
        tCtx.fillRect(0, 0, 512, 576);

        // Warm portrait placeholder silhouette prompting user to upload or select a relative
        tCtx.fillStyle = 'rgba(245, 158, 11, 0.14)';
        tCtx.beginPath();
        tCtx.arc(256, 220, 82, 0, Math.PI * 2);
        tCtx.fill();
        tCtx.beginPath();
        tCtx.ellipse(256, 445, 145, 115, 0, 0, Math.PI * 2);
        tCtx.fill();

        tCtx.fillStyle = '#fde68a';
        tCtx.font = '700 20px system-ui, -apple-system, sans-serif';
        tCtx.textAlign = 'center';
        tCtx.fillText('Upload or Select a Family Portrait', 256, 520);

        loadSourceIntoAnimator(temp.toDataURL('image/jpeg', 0.92), 'Sample Portrait');
    };

    // Prefer first real photographed relative from Family Tree if available
    if (treeSelect && treeSelect.options && treeSelect.options.length > 1) {
        treeSelect.selectedIndex = 1;
        loadSourceIntoAnimator(treeSelect.value, treeSelect.options[1].textContent || 'Family Relative');
    } else {
        initSample();
    }

    if (sampleBtn) sampleBtn.addEventListener('click', initSample);

    function mapRecommendedPresetKey(presetKey) {
        var clean = String(presetKey || '').trim().toLowerCase();
        if (clean === 'group_photo') return 'group_celebration';
        if (clean === 'warm_lean_in') return 'warm_embrace';
        if (clean === 'vintage_portrait') return 'vintage_heirloom';
        return clean || 'warm_smile';
    }

    function selectMotionPreset(presetKey) {
        var mapped = mapRecommendedPresetKey(presetKey);
        var hasMatchingBtn = false;
        presetButtons.forEach(function(other) {
            if (other.getAttribute('data-motion-preset') === mapped) {
                hasMatchingBtn = true;
            }
        });
        if (!hasMatchingBtn && mapped === 'vintage_heirloom') {
            mapped = 'loving_gaze';
        }
        activeMotionPreset = mapped || 'warm_smile';
        presetButtons.forEach(function(other) {
            var active = other.getAttribute('data-motion-preset') === activeMotionPreset;
            other.classList.toggle('is-active', active);
            other.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        if (activeMotionPreset === 'group_celebration' && groupPhotoCheck) {
            var wasGroup = Boolean(groupPhotoCheck.checked);
            groupPhotoCheck.checked = true;
            if (animator && typeof animator.setGroupMode === 'function') animator.setGroupMode(true);
            if (!wasGroup && activePortraitSource) {
                animator.loadImage(activePortraitSource).catch(function() {});
            }
        }
        animator.setEmotionMode(activeMotionPreset);
    }

    if (groupPhotoCheck) {
        groupPhotoCheck.addEventListener('change', function() {
            if (animator && typeof animator.setGroupMode === 'function') {
                animator.setGroupMode(Boolean(groupPhotoCheck.checked));
            }
            if (activePortraitSource) {
                animator.loadImage(activePortraitSource).catch(function() {});
            }
        });
    }

    presetButtons.forEach(function(btn) {
        btn.addEventListener('click', function() {
            selectMotionPreset(btn.getAttribute('data-motion-preset') || 'warm_smile');
        });
    });

    if (showMp4Btn) showMp4Btn.addEventListener('click', function() { setStageView('mp4'); });
    if (showMorphBtn) showMorphBtn.addEventListener('click', function() {
        setStageView('morph');
        if (!animator.isRunning) {
            animator.start();
            if (startBtn) startBtn.querySelector('span').textContent = 'Pause Morph';
        }
        if (audioEl && audioEl.getAttribute('src') && !audioEl.classList.contains('d-none')) {
            if (animator.engine && animator.engine.audioCtx && animator.engine.audioCtx.state === 'suspended') {
                animator.engine.audioCtx.resume().catch(function() {});
            }
            if (audioEl.ended) {
                audioEl.currentTime = 0;
            }
            if (audioEl.paused) {
                audioEl.play().catch(function() {});
            }
        }
    });

    if (uploadInput) {
        uploadInput.addEventListener('change', function(e) {
            if (e.target.files && e.target.files[0]) {
                var f = e.target.files[0];
                uploadReadPromise = new Promise(function(resolve) {
                    readAndDownscalePhotoFile(f, 2048, function(dataUrl) {
                        restoreUploadedDataUrl = '';
                        restoreSourceUrl = '';
                        activeRestoredFaceBoxes = [];
                        activeRestoredFaceBoxesSource = '';
                        resetSinglePhotoGroupState();
                        loadSourceIntoAnimator(dataUrl, f.name);
                        resolve();
                    }, function() {
                        showAlert('Could not read the selected image file.', 'error');
                        resolve();
                    });
                });
            }
        });
    }

    if (treeSelect) {
        treeSelect.addEventListener('change', function() {
            if (treeSelect.value) {
                var opt = treeSelect.selectedOptions[0];
                restoreUploadedDataUrl = '';
                restoreSourceUrl = treeSelect.value;
                activeRestoredFaceBoxes = [];
                activeRestoredFaceBoxesSource = '';
                resetSinglePhotoGroupState();
                loadSourceIntoAnimator(treeSelect.value, opt ? opt.textContent : 'Family Relative');
            }
        });
    }

    function readBlobAsDataUrl(blob, cb) {
        var r = new FileReader();
        r.onload = function() { cb(String(r.result || '')); };
        r.readAsDataURL(blob);
    }

    var ownVoiceRow = document.getElementById('ownVoiceStatusRow');
    var ownVoiceLabel = document.getElementById('ownVoiceStatusLabel');
    var clearVoiceBtn = document.getElementById('clearVoiceBtn');
    var recCountdownBadge = document.getElementById('heirloomRecCountdown');
    var micMeterCanvas = document.getElementById('heirloomMicMeter');

    function setOwnVoiceState(labelText, objectUrl) {
        if (ownVoiceRow) {
            ownVoiceRow.classList.remove('d-none');
            ownVoiceRow.classList.add('d-flex');
        }
        if (ownVoiceLabel) {
            ownVoiceLabel.textContent = '🎙️ Using your own voice: ' + labelText + ' • ✨ Studio Polished';
        }
        if (recordBtn && (!mediaRecorder || mediaRecorder.state !== 'recording')) {
            recordBtn.textContent = '🎙️ Re-Record Voice';
        }
        if (audioEl && objectUrl) {
            if (typeof animator.setVisemeTimeline === 'function') {
                animator.setVisemeTimeline(null);
            }
            audioEl.src = objectUrl;
            audioEl.classList.remove('d-none');
            animator.attachAudioElement(audioEl);
        }
        selectMotionPreset('talk_tribute');
        if (badge) badge.textContent = 'Own voice attached (Studio Polished) — ready to generate';
    }

    function stopCardMicMeter() {
        if (recCountdownTimerId) { clearInterval(recCountdownTimerId); recCountdownTimerId = null; }
        if (cardMeterRaf) { cancelAnimationFrame(cardMeterRaf); cardMeterRaf = null; }
        if (cardMeterSrc) { try { cardMeterSrc.disconnect(); } catch (_) {} cardMeterSrc = null; }
        if (cardMeterCtx && typeof cardMeterCtx.close === 'function') {
            try { cardMeterCtx.close(); } catch (_) {}
            cardMeterCtx = null;
        }
        if (recCountdownBadge) recCountdownBadge.classList.add('d-none');
        if (micMeterCanvas) micMeterCanvas.classList.add('d-none');
    }

    function clearOwnVoiceState() {
        stopCardMicMeter();
        activeAudioBase64 = '';
        if (audioUpload) audioUpload.value = '';
        if (recordBtn && (!mediaRecorder || mediaRecorder.state !== 'recording')) {
            recordBtn.textContent = '🎙️ Record My Voice';
        }
        if (ownVoiceRow) {
            ownVoiceRow.classList.add('d-none');
            ownVoiceRow.classList.remove('d-flex');
        }
        if (audioEl) {
            audioEl.pause();
            audioEl.removeAttribute('src');
            audioEl.classList.add('d-none');
        }
        if (typeof animator.detachAudioElement === 'function') {
            animator.detachAudioElement();
        } else if (typeof animator.setVisemeTimeline === 'function') {
            animator.setVisemeTimeline(null);
        }
        if (badge) badge.textContent = 'Voice removed';
    }

    if (clearVoiceBtn) {
        clearVoiceBtn.addEventListener('click', clearOwnVoiceState);
    }

    if (audioUpload && audioEl) {
        audioUpload.addEventListener('change', function(e) {
            if (e.target.files && e.target.files[0]) {
                var file = e.target.files[0];
                readBlobAsDataUrl(file, function(dataUrl) { activeAudioBase64 = dataUrl; });
                setOwnVoiceState(file.name, URL.createObjectURL(file));
            }
        });
    }

    // Live Microphone Voice Recording (cross-browser MIME + 3-2-1 countdown + VU meter + 30s timer)
    var mediaRecorder = null;
    var recChunks = [];
    var recTimerId = null;
    var recCountdownTimerId = null;
    var recSeconds = 0;
    var cardMeterRaf = null;
    var cardMeterCtx = null;
    var cardMeterSrc = null;

    function startCardMicMeter(stream) {
        stopCardMicMeter();
        if (!micMeterCanvas || !stream) return;
        micMeterCanvas.classList.remove('d-none');
        var AC = window.AudioContext || window.webkitAudioContext;
        if (!AC) return;
        try {
            cardMeterCtx = new AC();
            var analyser = cardMeterCtx.createAnalyser();
            analyser.fftSize = 64;
            analyser.smoothingTimeConstant = 0.65;
            cardMeterSrc = cardMeterCtx.createMediaStreamSource(stream);
            cardMeterSrc.connect(analyser);
            var bins = new Uint8Array(analyser.frequencyBinCount);
            var ctx2d = micMeterCanvas.getContext('2d');
            var bars = 24;
            var w = micMeterCanvas.width;
            var h = micMeterCanvas.height;
            var step = w / bars;

            var draw = function() {
                if (!mediaRecorder || mediaRecorder.state !== 'recording') return;
                analyser.getByteFrequencyData(bins);
                ctx2d.fillStyle = '#0f172a';
                ctx2d.fillRect(0, 0, w, h);
                for (var b = 0; b < bars; b++) {
                    var v = (bins[Math.min(bins.length - 1, b)] || 0) / 255;
                    var bh = Math.max(4, Math.round(v * (h - 6)));
                    ctx2d.fillStyle = v > 0.7 ? '#f59e0b' : '#fb7185';
                    ctx2d.fillRect(Math.round(b * step + 2), Math.round((h - bh) / 2), Math.max(3, Math.floor(step - 4)), bh);
                }
                cardMeterRaf = requestAnimationFrame(draw);
            };
            cardMeterRaf = requestAnimationFrame(draw);
        } catch (_) {}
    }

    function pickAudioRecMime() {
        if (typeof MediaRecorder === 'undefined' || typeof MediaRecorder.isTypeSupported !== 'function') return '';
        var mimes = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg;codecs=opus', 'audio/ogg'];
        for (var i = 0; i < mimes.length; i++) {
            if (MediaRecorder.isTypeSupported(mimes[i])) return mimes[i];
        }
        return '';
    }

    if (recordBtn && navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
        recordBtn.addEventListener('click', function() {
            if (recCountdownTimerId) {
                stopCardMicMeter();
                recordBtn.textContent = activeAudioBase64 ? '🎙️ Re-Record Voice' : '🎙️ Record My Voice';
                return;
            }
            if (mediaRecorder && mediaRecorder.state === 'recording') {
                mediaRecorder.stop();
                return;
            }
            navigator.mediaDevices.getUserMedia({
                audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true, channelCount: 1 }
            }).then(function(stream) {
                var startRec = function() {
                    if (recCountdownBadge) recCountdownBadge.classList.add('d-none');
                    recChunks = [];
                    recSeconds = 0;
                    var recMime = pickAudioRecMime();
                    mediaRecorder = recMime ? new MediaRecorder(stream, { mimeType: recMime }) : new MediaRecorder(stream);
                    mediaRecorder.ondataavailable = function(e) { if (e.data && e.data.size > 0) recChunks.push(e.data); };
                    mediaRecorder.onstop = function() {
                        stopCardMicMeter();
                        if (recTimerId) { clearInterval(recTimerId); recTimerId = null; }
                        recordBtn.textContent = '🎙️ Re-Record Voice';
                        stream.getTracks().forEach(function(t) { t.stop(); });
                        var finalMime = (mediaRecorder && mediaRecorder.mimeType) || recMime || 'audio/webm';
                        var blob = new Blob(recChunks, { type: finalMime });
                        readBlobAsDataUrl(blob, function(dataUrl) { activeAudioBase64 = dataUrl; });
                        setOwnVoiceState('Recorded voice • ' + Math.max(1, recSeconds) + 's', URL.createObjectURL(blob));
                    };
                    mediaRecorder.start(250);
                    startCardMicMeter(stream);
                    recordBtn.textContent = '⏹️ Stop (0:00 / 0:30)';
                    recTimerId = setInterval(function() {
                        recSeconds++;
                        var secStr = recSeconds < 10 ? ('0' + recSeconds) : String(recSeconds);
                        recordBtn.textContent = '⏹️ Stop (0:' + secStr + ' / 0:30)';
                        if (recSeconds >= 30 && mediaRecorder && mediaRecorder.state === 'recording') {
                            mediaRecorder.stop();
                        }
                    }, 1000);
                };

                var left = 3;
                if (recCountdownBadge) {
                    recCountdownBadge.textContent = 'Get ready: ' + left + '…';
                    recCountdownBadge.classList.remove('d-none');
                }
                recordBtn.textContent = '⏳ Starting (' + left + ')…';
                recCountdownTimerId = setInterval(function() {
                    left -= 1;
                    if (left <= 0) {
                        clearInterval(recCountdownTimerId);
                        recCountdownTimerId = null;
                        startRec();
                    } else {
                        if (recCountdownBadge) recCountdownBadge.textContent = 'Get ready: ' + left + '…';
                        recordBtn.textContent = '⏳ Starting (' + left + ')…';
                    }
                }, 380);
            }).catch(function() {
                stopCardMicMeter();
                showAlert('Microphone permission is required to record your own voice.', 'error');
            });
        });
    }

    function applyGeneratedResult(res) {
        if (!res || res.success === false) {
            throw new Error((res && (res.error || res.message)) || 'Unable to generate Living Motion video.');
        }

        if (badge) badge.textContent = (res.label || 'Living Video') + ' Ready';
        if (providerInfo && res.provider_label) {
            var suffix = res.cached ? ' (Cached)' : (res.keyframes_reused ? ' ⚡ Fast Voice Re-Take' : '');
            providerInfo.textContent = 'Engine: ' + res.provider_label + suffix;
        }

        var tributeText = tributeInput ? tributeInput.value.trim() : '';
        activeTributeCaption = tributeText;
        if (captionOverlay) {
            captionOverlay.textContent = tributeText ? ('"' + tributeText + '"') : '';
            if (!tributeText) {
                captionOverlay.classList.add('d-none');
            }
        }

        activeKeyframes = Array.isArray(res.keyframes) ? res.keyframes : [];
        activeVideoUrl = res.video_url || '';
        activeVideoFormat = res.output_format || (outputFormatSelect ? outputFormatSelect.value : 'portrait');
        if (videoPlayer) {
            if (activeVideoFormat === 'story_9_16') {
                videoPlayer.style.aspectRatio = '9 / 16';
            } else if (res.width && res.height) {
                videoPlayer.style.aspectRatio = res.width + ' / ' + res.height;
            } else {
                videoPlayer.style.aspectRatio = res.group_photo ? '16 / 9' : '8 / 9';
            }
            videoPlayer.style.objectFit = activeVideoFormat === 'story_9_16' || res.group_photo ? 'contain' : 'cover';
        }

        if (typeof animator.setVisemeTimeline === 'function') {
            animator.setVisemeTimeline(res.viseme_timeline || null);
        }
        if (res.audio_url && audioEl) {
            audioEl.src = res.audio_url;
            audioEl.classList.remove('d-none');
            animator.attachAudioElement(audioEl);
        } else {
            if (audioEl) {
                audioEl.pause();
                audioEl.removeAttribute('src');
                audioEl.classList.add('d-none');
            }
            if (typeof animator.detachAudioElement === 'function') {
                animator.detachAudioElement();
            }
        }

        var loadMorphPromise = activeKeyframes.length > 0
            ? animator.loadKeyframeSequence(activeKeyframes).then(function() {
                animator.setEmotionMode(activeMotionPreset);
                animator.start();
                if (startBtn) startBtn.querySelector('span').textContent = 'Pause Morph';
                if (res.audio_url && audioEl && !activeVideoUrl) {
                    audioEl.play().catch(function() {});
                } else if (activeMotionPreset === 'talk_tribute' && !res.audio_url) {
                    animator.startTributeSpeech(5000);
                }
            })
            : Promise.resolve();

        return loadMorphPromise.then(function() {
            if (activeVideoUrl && videoPlayer) {
                var cardHasAudio = Boolean(res.audio_url || res.has_audio);
                var cardDlName = 'living-motion-' + activeMotionPreset + '.mp4';
                videoPlayer.src = activeVideoUrl;
                if (res.poster_url) videoPlayer.poster = res.poster_url;
                if (window.AtgLivingMotionShare && typeof window.AtgLivingMotionShare.autoplayVideo === 'function') {
                    window.AtgLivingMotionShare.autoplayVideo(videoPlayer, cardHasAudio);
                    window.AtgLivingMotionShare.prefetchVideoFile(activeVideoUrl, cardDlName).catch(function() {});
                } else {
                    videoPlayer.loop = !cardHasAudio;
                    videoPlayer.muted = true;
                    videoPlayer.playsInline = true;
                    videoPlayer.play().catch(function() {});
                }
                if (stageSwitch) {
                    stageSwitch.classList.remove('d-none');
                    stageSwitch.classList.add('d-flex');
                }
                setStageView('mp4');
            } else {
                if (stageSwitch) {
                    stageSwitch.classList.add('d-none');
                    stageSwitch.classList.remove('d-flex');
                }
                setStageView('morph');
            }
            scrollToHeirloomStage();
        });
    }

    function parseCardSafeJson(r, fallbackMsg) {
        return r.text().then(function(txt) {
            var body = {};
            if (txt) {
                try { body = JSON.parse(txt); } catch (_) { body = {}; }
            }
            if (!r.ok) {
                var msg = (body && (body.error || body.message))
                    || (r.status === 413 ? 'Selected photo is too large. Please try a smaller photo.' : ((fallbackMsg || 'Request failed') + ' (HTTP ' + r.status + ').'));
                var err = new Error(msg);
                err.status = r.status;
                err.body = body;
                throw err;
            }
            return body;
        });
    }

    function pollVideoStatus(jobId) {
        var attempts = 0;
        var maxAttempts = 60;
        var transientErrors = 0;
        return new Promise(function(resolve, reject) {
            function check() {
                attempts++;
                fetch('/api/heirloom/video-status/' + encodeURIComponent(jobId), {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                })
                .then(function(r) { return parseCardSafeJson(r, 'Video status check failed'); })
                .then(function(data) {
                    transientErrors = 0;
                    if (data && typeof data.progress_percent === 'number') {
                        if (progressTimer) { clearInterval(progressTimer); progressTimer = null; }
                        updateCardProgressUi(data.progress_percent, data.progress_label || 'Rendering video…', null);
                    }
                    if (data && data.status === 'completed') {
                        updateCardProgressUi(100, data.progress_label || 'Ready!', null);
                        resolve(data);
                    } else if (data && data.status === 'failed') {
                        reject(new Error(data.error || 'Video generation failed.'));
                    } else if (attempts >= maxAttempts) {
                        reject(new Error('Video generation is taking longer than expected. Please try again.'));
                    } else {
                        setTimeout(check, 1500);
                    }
                })
                .catch(function(err) {
                    transientErrors++;
                    if (transientErrors <= 3 && attempts < maxAttempts && !(err && err.status >= 400 && err.status < 500)) {
                        setTimeout(check, 1800);
                        return;
                    }
                    reject(err);
                });
            }
            setTimeout(check, 1500);
        });
    }

    function getNormalisedPortraitPayload() {
        try {
            var frames = animator && animator.engine && animator.engine.frames ? animator.engine.frames : [];
            if (frames.length > 0 && frames[0].img && typeof frames[0].img.toDataURL === 'function' && (!activePortraitSource || animatorLoadedSource === activePortraitSource)) {
                return frames[0].img.toDataURL('image/jpeg', 0.93);
            }
            if (canvas && typeof canvas.toDataURL === 'function' && (!activePortraitSource || animatorLoadedSource === activePortraitSource)) {
                return canvas.toDataURL('image/jpeg', 0.93);
            }
        } catch (e) {
            // Tainted canvas fallback: send validated activePortraitSource URL directly
        }
        return activePortraitSource || '';
    }

    function computeHeirloomFingerprint(chosenFormat) {
        if (activeStudioMode === 'memory_reel') {
            var reelSig = selectedReelPhotos.map(function(p) {
                return (p.src || '').slice(0, 60) + ':' + (p.src || '').length;
            }).join(',');
            return [
                'memory_reel',
                reelSig,
                chosenFormat,
                tributeInput ? tributeInput.value.trim() : '',
                voiceSelect ? voiceSelect.value : 'Kore',
                String(activeAudioBase64.length),
                musicBedSelect ? musicBedSelect.value : 'none',
                !burnCaptionsCheck || burnCaptionsCheck.checked ? 'b1' : 'b0'
            ].join('|');
        }
        var isGroup = Boolean((groupPhotoCheck && groupPhotoCheck.checked) || activeMotionPreset === 'group_celebration');
        return [
            activePortraitSource.slice(0, 80) + ':' + activePortraitSource.length,
            activeMotionPreset,
            isGroup ? 'g1' : 'g0',
            chosenFormat,
            customPromptInput ? customPromptInput.value.trim() : '',
            tributeInput ? tributeInput.value.trim() : '',
            voiceSelect ? voiceSelect.value : 'Kore',
            String(activeAudioBase64.length),
            musicBedSelect ? musicBedSelect.value : 'none',
            restoreCheck && restoreCheck.checked ? 'r1' : 'r0',
            !burnCaptionsCheck || burnCaptionsCheck.checked ? 'b1' : 'b0',
            !cinemaZoomCheck || cinemaZoomCheck.checked ? 'c1' : 'c0'
        ].join('|');
    }

    function renderReelSelectedList() {
        if (reelCountBadge) {
            reelCountBadge.textContent = selectedReelPhotos.length + ' / 5 selected';
        }
        if (!reelSelectedList) return;
        reelSelectedList.innerHTML = '';
        if (selectedReelPhotos.length === 0) {
            var emptyHint = document.createElement('span');
            emptyHint.className = 'small lh-hint m-0';
            emptyHint.textContent = 'Pick 2 to 5 family photos below or upload from your device. Drag or tap ◀ / ▶ to reorder.';
            reelSelectedList.appendChild(emptyHint);
            return;
        }
        selectedReelPhotos.forEach(function(item, idx) {
            var card = document.createElement('div');
            card.className = 'lh-reel-selected-card';
            card.setAttribute('draggable', 'true');

            card.addEventListener('dragstart', function(ev) {
                draggedReelIdx = idx;
                card.classList.add('is-dragging');
                if (ev.dataTransfer) ev.dataTransfer.effectAllowed = 'move';
            });
            card.addEventListener('dragend', function() {
                draggedReelIdx = -1;
                card.classList.remove('is-dragging');
            });
            card.addEventListener('dragover', function(ev) {
                ev.preventDefault();
                if (ev.dataTransfer) ev.dataTransfer.dropEffect = 'move';
            });
            card.addEventListener('drop', function(ev) {
                ev.preventDefault();
                if (draggedReelIdx >= 0 && draggedReelIdx !== idx && selectedReelPhotos[draggedReelIdx]) {
                    var moved = selectedReelPhotos.splice(draggedReelIdx, 1)[0];
                    selectedReelPhotos.splice(idx, 0, moved);
                    draggedReelIdx = -1;
                    syncReelPreviewAndControls();
                }
            });

            var img = document.createElement('img');
            img.src = item.src;
            img.alt = item.label || ('Reel photo ' + (idx + 1));
            card.appendChild(img);

            var badgeNum = document.createElement('span');
            badgeNum.className = 'lh-reel-order-badge';
            badgeNum.textContent = String(idx + 1);
            card.appendChild(badgeNum);

            var actions = document.createElement('div');
            actions.className = 'lh-reel-card-actions';

            var leftBtn = document.createElement('button');
            leftBtn.type = 'button';
            leftBtn.className = 'lh-reel-mini-btn';
            leftBtn.textContent = '◀';
            leftBtn.title = 'Move photo earlier';
            leftBtn.setAttribute('aria-label', 'Move photo ' + (idx + 1) + ' left');
            leftBtn.disabled = idx === 0;
            leftBtn.addEventListener('click', function() {
                if (idx > 0) {
                    var tmp = selectedReelPhotos[idx - 1];
                    selectedReelPhotos[idx - 1] = selectedReelPhotos[idx];
                    selectedReelPhotos[idx] = tmp;
                    syncReelPreviewAndControls();
                }
            });

            var rightBtn = document.createElement('button');
            rightBtn.type = 'button';
            rightBtn.className = 'lh-reel-mini-btn';
            rightBtn.textContent = '▶';
            rightBtn.title = 'Move photo later';
            rightBtn.setAttribute('aria-label', 'Move photo ' + (idx + 1) + ' right');
            rightBtn.disabled = idx === selectedReelPhotos.length - 1;
            rightBtn.addEventListener('click', function() {
                if (idx < selectedReelPhotos.length - 1) {
                    var tmp = selectedReelPhotos[idx + 1];
                    selectedReelPhotos[idx + 1] = selectedReelPhotos[idx];
                    selectedReelPhotos[idx] = tmp;
                    syncReelPreviewAndControls();
                }
            });

            var remBtn = document.createElement('button');
            remBtn.type = 'button';
            remBtn.className = 'lh-reel-mini-btn is-remove';
            remBtn.textContent = '✕';
            remBtn.title = 'Remove photo';
            remBtn.setAttribute('aria-label', 'Remove photo ' + (idx + 1));
            remBtn.addEventListener('click', function() {
                selectedReelPhotos.splice(idx, 1);
                syncReelPreviewAndControls();
            });

            actions.appendChild(leftBtn);
            actions.appendChild(rightBtn);
            actions.appendChild(remBtn);
            card.appendChild(actions);
            reelSelectedList.appendChild(card);
        });
    }

    function renderReelGalleryGrid() {
        if (!reelGalleryGrid) return;
        reelGalleryGrid.innerHTML = '';
        if (!Array.isArray(REEL_GALLERY_PHOTOS) || REEL_GALLERY_PHOTOS.length === 0) {
            var emptyMsg = document.createElement('div');
            emptyMsg.className = 'small lh-hint p-2';
            emptyMsg.style.gridColumn = '1 / -1';
            emptyMsg.textContent = 'No saved family gallery photos yet — upload 2 to 5 photos above to build a Memory Reel.';
            reelGalleryGrid.appendChild(emptyMsg);
            return;
        }
        REEL_GALLERY_PHOTOS.forEach(function(gp) {
            if (!gp || !gp.url) return;
            var selIdx = selectedReelPhotos.findIndex(function(s) { return s.src === gp.url; });
            var isSelected = selIdx !== -1;

            var tile = document.createElement('button');
            tile.type = 'button';
            tile.className = 'lh-reel-gallery-tile' + (isSelected ? ' is-selected' : '');
            tile.setAttribute('aria-pressed', isSelected ? 'true' : 'false');
            tile.title = gp.label || 'Family Photo';

            var thumb = document.createElement('img');
            thumb.src = gp.url;
            thumb.alt = gp.label || 'Family gallery photo';
            thumb.loading = 'lazy';
            tile.appendChild(thumb);

            if (isSelected) {
                var numBadge = document.createElement('span');
                numBadge.className = 'lh-reel-order-badge';
                numBadge.textContent = String(selIdx + 1);
                tile.appendChild(numBadge);
            }

            var lbl = document.createElement('div');
            lbl.className = 'lh-reel-gallery-label';
            lbl.textContent = gp.label || 'Family Photo';
            tile.appendChild(lbl);

            tile.addEventListener('click', function() {
                var foundAt = selectedReelPhotos.findIndex(function(s) { return s.src === gp.url; });
                if (foundAt !== -1) {
                    selectedReelPhotos.splice(foundAt, 1);
                    syncReelPreviewAndControls();
                    return;
                }
                if (selectedReelPhotos.length >= 5) {
                    showAlert('You can include up to 5 photos per Memory Reel.', 'info');
                    return;
                }
                selectedReelPhotos.push({ src: gp.url, label: gp.label || 'Family Photo' });
                syncReelPreviewAndControls();
            });
            reelGalleryGrid.appendChild(tile);
        });
    }

    function syncReelPreviewAndControls() {
        renderReelSelectedList();
        renderReelGalleryGrid();
        activeVideoFingerprint = '';
        if (selectedReelPhotos.length > 0 && activeStudioMode === 'memory_reel') {
            loadSourceIntoAnimator(selectedReelPhotos[0].src, 'Memory Reel (' + selectedReelPhotos.length + ' Photos)');
        } else if (activeStudioMode === 'memory_reel' && badge) {
            badge.textContent = 'Select 2–5 photos for Memory Reel';
        }
    }

    function setStudioMode(mode, opts) {
        var options = opts || {};
        if (mode === 'memory_reel') {
            activeStudioMode = 'memory_reel';
        } else if (mode === 'restore') {
            activeStudioMode = 'restore';
        } else {
            activeStudioMode = 'single';
        }
        var isReel = activeStudioMode === 'memory_reel';
        var isRestore = activeStudioMode === 'restore';
        var isSingle = activeStudioMode === 'single';

        if (modeSingleBtn) {
            modeSingleBtn.classList.toggle('is-active', isSingle);
            modeSingleBtn.setAttribute('aria-pressed', isSingle ? 'true' : 'false');
            modeSingleBtn.setAttribute('aria-selected', isSingle ? 'true' : 'false');
        }
        if (modeReelBtn) {
            modeReelBtn.classList.toggle('is-active', isReel);
            modeReelBtn.setAttribute('aria-pressed', isReel ? 'true' : 'false');
            modeReelBtn.setAttribute('aria-selected', isReel ? 'true' : 'false');
        }
        if (modeRestoreBtn) {
            modeRestoreBtn.classList.toggle('is-active', isRestore);
            modeRestoreBtn.setAttribute('aria-pressed', isRestore ? 'true' : 'false');
            modeRestoreBtn.setAttribute('aria-selected', isRestore ? 'true' : 'false');
        }

        if (singleControlsWrap) singleControlsWrap.classList.toggle('d-none', !isSingle);
        if (reelControlsWrap) reelControlsWrap.classList.toggle('d-none', !isReel);
        if (restoreControlsWrap) restoreControlsWrap.classList.toggle('d-none', !isRestore);
        if (voiceAndOptionsPanel) voiceAndOptionsPanel.classList.toggle('d-none', isRestore);
        if (primaryActionBar) primaryActionBar.classList.toggle('d-none', isRestore);

        if (groupToggleLabel) groupToggleLabel.classList.toggle('d-none', !isSingle);
        if (restoreToggleLabel) restoreToggleLabel.classList.toggle('d-none', !isSingle);
        if (cinemaToggleLabel) cinemaToggleLabel.classList.toggle('d-none', !isSingle);
        if (startBtn) startBtn.classList.toggle('d-none', !isSingle);
        if (generateBtn) {
            var spans = generateBtn.querySelectorAll('span');
            if (spans[0]) spans[0].textContent = isReel ? 'Generate Memory Reel' : 'Generate Living Video';
            if (spans[1]) spans[1].textContent = isReel ? '🎞️' : '🎬';
        }

        if (!options.skipReset) {
            resetGeneratedOutput();
        }
        if (isReel) {
            renderReelSelectedList();
            renderReelGalleryGrid();
            if (selectedReelPhotos.length > 0) {
                loadSourceIntoAnimator(selectedReelPhotos[0].src, 'Memory Reel (' + selectedReelPhotos.length + ' Photos)');
            } else if (badge) {
                badge.textContent = 'Select 2–5 photos for Memory Reel';
            }
        } else if (isRestore) {
            syncRestoreSourceBadge();
            if (badge) {
                badge.textContent = activeRestoredResult ? 'Restored Photo Ready' : 'Restore Old Photo';
            }
        } else {
            if (!options.skipReload && activePortraitSource) {
                loadSourceIntoAnimator(activePortraitSource, activePortraitLabel || 'Family Portrait');
            }
        }
        window.dispatchEvent(new CustomEvent('heirloom:studio-mode-changed', { detail: { mode: activeStudioMode } }));
    }

    if (modeSingleBtn) modeSingleBtn.addEventListener('click', function() { setStudioMode('single'); });
    if (modeReelBtn) modeReelBtn.addEventListener('click', function() { setStudioMode('memory_reel'); });
    if (modeRestoreBtn) modeRestoreBtn.addEventListener('click', function() { setStudioMode('restore'); });

    // ── Track 2: Restore Old Photo, Colourise & Interactive Before/After Slider ──
    function syncRestoreColourUi() {
        var isColour = !restoreColourToggle || Boolean(restoreColourToggle.checked);
        if (restoreColourToggle) {
            restoreColourToggle.setAttribute('aria-checked', isColour ? 'true' : 'false');
        }
        if (restoreColourOnBtn) {
            restoreColourOnBtn.classList.toggle('is-active', isColour);
            restoreColourOnBtn.setAttribute('aria-pressed', isColour ? 'true' : 'false');
        }
        if (restoreColourOffBtn) {
            restoreColourOffBtn.classList.toggle('is-active', !isColour);
            restoreColourOffBtn.setAttribute('aria-pressed', !isColour ? 'true' : 'false');
        }
        if (restoreColourTitle) {
            restoreColourTitle.textContent = isColour ? '🎨 Restore Natural Colour' : '🖤 Keep Classic B&W';
        }
        if (restoreColourSub) {
            restoreColourSub.textContent = isColour
                ? 'Restores lifelike skin tones & fabrics — switch off to Keep Classic B&W.'
                : 'Preserves true neutral archival black-and-white tones with scratches & stains removed.';
        }
    }

    if (restoreColourToggle) {
        restoreColourToggle.addEventListener('change', syncRestoreColourUi);
    }
    if (restoreColourOnBtn) {
        restoreColourOnBtn.addEventListener('click', function() {
            if (restoreColourToggle) restoreColourToggle.checked = true;
            syncRestoreColourUi();
        });
    }
    if (restoreColourOffBtn) {
        restoreColourOffBtn.addEventListener('click', function() {
            if (restoreColourToggle) restoreColourToggle.checked = false;
            syncRestoreColourUi();
        });
    }
    if (restoreAutoFrameToggle) {
        restoreAutoFrameToggle.addEventListener('change', function() {
            restoreAutoFrameToggle.setAttribute('aria-checked', restoreAutoFrameToggle.checked ? 'true' : 'false');
        });
    }
    syncRestoreColourUi();

    function showRestoreError(msg) {
        if (!restoreErrorBox) return;
        if (!msg) {
            restoreErrorBox.textContent = '';
            restoreErrorBox.classList.add('d-none');
            return;
        }
        restoreErrorBox.textContent = msg;
        restoreErrorBox.classList.remove('d-none');
    }

    function showRestoreStatus(msg, isError) {
        if (!restoreStatusMsg) return;
        if (!msg) {
            restoreStatusMsg.textContent = '';
            restoreStatusMsg.classList.add('d-none');
            return;
        }
        restoreStatusMsg.style.color = isError ? '#b91c1c' : '#047857';
        restoreStatusMsg.textContent = msg;
        restoreStatusMsg.classList.remove('d-none');
    }

    function updateRestoreProgressUi(pct, label) {
        var clamped = Math.max(0, Math.min(100, parseInt(pct || 0, 10) || 0));
        if (restoreProgressFill) restoreProgressFill.style.width = clamped + '%';
        if (restoreProgressPct) restoreProgressPct.textContent = clamped + '%';
        if (label && restoreProgressLabel) restoreProgressLabel.textContent = label;
    }

    function setRestoringBusy(busy, initialLabel) {
        if (restoreProgressTimer) {
            clearInterval(restoreProgressTimer);
            restoreProgressTimer = null;
        }
        isRestoringPhoto = Boolean(busy);
        if (restoreRunBtn) {
            restoreRunBtn.disabled = isRestoringPhoto;
            if (isRestoringPhoto) restoreRunBtn.setAttribute('aria-busy', 'true');
            else restoreRunBtn.removeAttribute('aria-busy');
            if (window.ScoreTenantSpinner) {
                if (isRestoringPhoto) window.ScoreTenantSpinner.start(restoreRunBtn);
                else window.ScoreTenantSpinner.stop(restoreRunBtn);
            }
        }
        if (restoreProgressWrap) {
            restoreProgressWrap.classList.toggle('d-none', !isRestoringPhoto);
        }
        if (isRestoringPhoto) {
            updateRestoreProgressUi(14, initialLabel || 'Inspecting photo & framing borders…');
            var rStages = [
                [34, 'Removing scratches, creases & stains…'],
                [62, restoreColourToggle && !restoreColourToggle.checked ? 'Balancing archival monochrome contrast…' : 'Restoring natural skin tones & colours…'],
                [84, 'Finalising high-resolution restored portrait…']
            ];
            var rIdx = 0;
            restoreProgressTimer = setInterval(function() {
                var st = rStages[Math.min(rIdx, rStages.length - 1)];
                updateRestoreProgressUi(st[0], st[1]);
                if (rIdx < rStages.length - 1) rIdx++;
            }, 2200);
        }
    }

    function setCompareSplit(pct) {
        var clamped = Math.max(0, Math.min(100, Number(pct)));
        if (!isFinite(clamped)) clamped = 50;
        var rounded = Math.round(clamped);
        if (compareStage) {
            compareStage.style.setProperty('--lh-compare-pct', clamped.toFixed(2) + '%');
        }
        if (compareRange && String(compareRange.value) !== String(rounded)) {
            compareRange.value = String(rounded);
        }
        if (compareHandle) {
            compareHandle.setAttribute('aria-valuenow', String(rounded));
        }
        if (comparePctReadout) {
            comparePctReadout.textContent = rounded + '%';
        }
    }

    function updateCompareFromClientX(clientX) {
        if (!compareStage) return;
        var rect = compareStage.getBoundingClientRect();
        if (!rect || rect.width <= 0) return;
        var pct = ((clientX - rect.left) / rect.width) * 100;
        setCompareSplit(pct);
    }

    if (compareRange) {
        compareRange.addEventListener('input', function() {
            setCompareSplit(compareRange.value);
        });
        compareRange.addEventListener('change', function() {
            setCompareSplit(compareRange.value);
        });
    }

    if (compareStage && compareHandle) {
        var isDraggingCompare = false;
        var onDragStart = function(clientX) {
            isDraggingCompare = true;
            updateCompareFromClientX(clientX);
        };
        var onDragMove = function(clientX) {
            if (!isDraggingCompare) return;
            updateCompareFromClientX(clientX);
        };
        var onDragEnd = function() {
            isDraggingCompare = false;
        };

        if (window.PointerEvent) {
            var bindPointerStart = function(ev) {
                if (ev.button !== undefined && ev.button !== 0 && ev.pointerType === 'mouse') return;
                ev.preventDefault();
                onDragStart(ev.clientX);
                if (typeof compareHandle.setPointerCapture === 'function' && ev.pointerId !== undefined) {
                    try { compareHandle.setPointerCapture(ev.pointerId); } catch (_) {}
                }
            };
            compareHandle.addEventListener('pointerdown', bindPointerStart);
            compareStage.addEventListener('pointerdown', bindPointerStart);
            window.addEventListener('pointermove', function(ev) {
                if (!isDraggingCompare) return;
                onDragMove(ev.clientX);
            });
            window.addEventListener('pointerup', onDragEnd);
            window.addEventListener('pointercancel', onDragEnd);
        } else {
            var bindMouseStart = function(ev) {
                ev.preventDefault();
                onDragStart(ev.clientX);
            };
            compareHandle.addEventListener('mousedown', bindMouseStart);
            compareStage.addEventListener('mousedown', bindMouseStart);
            window.addEventListener('mousemove', function(ev) { onDragMove(ev.clientX); });
            window.addEventListener('mouseup', onDragEnd);

            var bindTouchStart = function(ev) {
                if (ev.touches && ev.touches[0]) {
                    onDragStart(ev.touches[0].clientX);
                }
            };
            compareHandle.addEventListener('touchstart', bindTouchStart, { passive: true });
            compareStage.addEventListener('touchstart', bindTouchStart, { passive: true });
            window.addEventListener('touchmove', function(ev) {
                if (isDraggingCompare && ev.touches && ev.touches[0]) {
                    onDragMove(ev.touches[0].clientX);
                }
            }, { passive: true });
            window.addEventListener('touchend', onDragEnd);
        }

        compareHandle.addEventListener('keydown', function(ev) {
            var cur = compareRange ? Number(compareRange.value) : 50;
            var step = ev.shiftKey ? 1 : 5;
            if (ev.key === 'ArrowLeft') {
                ev.preventDefault();
                setCompareSplit(cur - step);
            } else if (ev.key === 'ArrowRight') {
                ev.preventDefault();
                setCompareSplit(cur + step);
            } else if (ev.key === 'PageDown') {
                ev.preventDefault();
                setCompareSplit(cur - 10);
            } else if (ev.key === 'PageUp') {
                ev.preventDefault();
                setCompareSplit(cur + 10);
            } else if (ev.key === 'Home') {
                ev.preventDefault();
                setCompareSplit(0);
            } else if (ev.key === 'End') {
                ev.preventDefault();
                setCompareSplit(100);
            }
        });
    }

    if (restoreUploadInput) {
        restoreUploadInput.addEventListener('change', function(e) {
            if (e.target.files && e.target.files[0]) {
                var f = e.target.files[0];
                restoreSourceUrl = '';
                restoreReadPromise = new Promise(function(resolve) {
                    readAndDownscalePhotoFile(f, 2048, function(dataUrl) {
                        restoreUploadedDataUrl = dataUrl;
                        activePortraitLabel = f.name || 'Vintage Family Photo';
                        activeRestoredResult = null;
                        activeRestoredFaceBoxes = [];
                        activeRestoredFaceBoxesSource = '';
                        resetSinglePhotoGroupState();
                        showRestoreError('');
                        showRestoreStatus('');
                        if (compareSliderWrap) compareSliderWrap.classList.add('d-none');
                        syncRestoreSourceBadge();
                        if (restoreUploadedDataUrl && !/\.heic$|\.heif$/i.test(f.name || '')) {
                            loadSourceIntoAnimator(restoreUploadedDataUrl, activePortraitLabel);
                        } else {
                            activePortraitSource = restoreUploadedDataUrl;
                            animatorLoadedSource = '';
                            if (badge) badge.textContent = activePortraitLabel + ' Ready to Restore';
                        }
                        resolve();
                    }, function() {
                        showRestoreError('Could not read the selected image file. Please try a JPEG, PNG, WebP, or HEIC photo.');
                        resolve();
                    });
                });
            }
        });
    }

    if (restoreTreeSelect) {
        restoreTreeSelect.addEventListener('change', function() {
            if (restoreTreeSelect.value) {
                var opt = restoreTreeSelect.selectedOptions[0];
                restoreUploadedDataUrl = '';
                restoreSourceUrl = restoreTreeSelect.value;
                activeRestoredResult = null;
                activeRestoredFaceBoxes = [];
                activeRestoredFaceBoxesSource = '';
                resetSinglePhotoGroupState();
                showRestoreError('');
                showRestoreStatus('');
                if (compareSliderWrap) compareSliderWrap.classList.add('d-none');
                loadSourceIntoAnimator(restoreTreeSelect.value, opt ? opt.textContent : 'Family Relative');
            }
        });
    }

    function pollRestoreStatus(jobId) {
        var attempts = 0;
        var maxAttempts = 60;
        var transientErrors = 0;
        return new Promise(function(resolve, reject) {
            function check() {
                attempts++;
                fetch('/api/heirloom/restore-status/' + encodeURIComponent(jobId), {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                })
                .then(function(r) { return parseCardSafeJson(r, 'Restoration status check failed'); })
                .then(function(data) {
                    transientErrors = 0;
                    if (data && typeof data.progress_percent === 'number') {
                        if (restoreProgressTimer) { clearInterval(restoreProgressTimer); restoreProgressTimer = null; }
                        updateRestoreProgressUi(data.progress_percent, data.progress_label || 'Restoring photo…');
                    }
                    if (data && data.status === 'completed') {
                        updateRestoreProgressUi(100, data.progress_label || 'Restored!');
                        resolve(data);
                    } else if (data && data.status === 'failed') {
                        reject(new Error(data.error || 'Photo restoration failed.'));
                    } else if (attempts >= maxAttempts) {
                        reject(new Error('Photo restoration is taking longer than expected. Please try again.'));
                    } else {
                        setTimeout(check, 1500);
                    }
                })
                .catch(function(err) {
                    transientErrors++;
                    if (transientErrors <= 3 && attempts < maxAttempts && !(err && err.status >= 400 && err.status < 500)) {
                        setTimeout(check, 1800);
                        return;
                    }
                    reject(err);
                });
            }
            setTimeout(check, 1500);
        });
    }

    function rasteriseSourceToJpegAsync(srcCandidate) {
        if (!srcCandidate) return Promise.resolve('');
        if (/^data:image\/(?:heic|heif)/i.test(srcCandidate)) {
            return Promise.resolve(srcCandidate);
        }
        var needsRaster = /\.svg(\?|$)/i.test(srcCandidate) || /^blob:/i.test(srcCandidate);
        if (!needsRaster) return Promise.resolve(srcCandidate);

        var waitLoad = (animatorLoadedSource === srcCandidate) ? Promise.resolve() : portraitLoadPromise;
        return waitLoad.then(function() {
            if (animatorLoadedSource === srcCandidate) {
                var fromStage = getNormalisedPortraitPayload();
                if (fromStage && fromStage.indexOf('data:image/') === 0 && !/\.svg(\?|$)/i.test(fromStage)) {
                    return fromStage;
                }
            }
            return new Promise(function(resolve, reject) {
                var im = new Image();
                im.crossOrigin = 'anonymous';
                im.onload = function() {
                    try {
                        var sw = im.naturalWidth || 512;
                        var sh = im.naturalHeight || 576;
                        var aspect = sw / Math.max(1, sh);
                        var w = aspect >= 1 ? 768 : Math.max(320, Math.round(640 * aspect));
                        var h = aspect >= 1 ? Math.max(320, Math.round(768 / aspect)) : 640;
                        var c = document.createElement('canvas');
                        c.width = w;
                        c.height = h;
                        var ctx = c.getContext('2d');
                        if (!ctx) {
                            reject(new Error('Could not prepare portrait canvas.'));
                            return;
                        }
                        ctx.fillStyle = '#1e1b18';
                        ctx.fillRect(0, 0, w, h);
                        ctx.drawImage(im, 0, 0, w, h);
                        resolve(c.toDataURL('image/jpeg', 0.93));
                    } catch (_) {
                        reject(new Error('Could not prepare selected portrait for restoration.'));
                    }
                };
                im.onerror = function() {
                    reject(new Error('Could not load selected portrait image.'));
                };
                im.src = srcCandidate;
            });
        });
    }

    function resolveRestoreImageSourceAsync() {
        var waitRead = restoreReadPromise ? restoreReadPromise.catch(function() {}) : Promise.resolve();
        return waitRead.then(function() {
            if (restoreUploadedDataUrl) return restoreUploadedDataUrl;
            var candidate = restoreSourceUrl || activePortraitSource || '';
            if (!candidate) return '';
            if (/^data:image\//i.test(candidate)) return candidate;
            return rasteriseSourceToJpegAsync(candidate);
        });
    }

    if (restoreRunBtn) {
        restoreRunBtn.addEventListener('click', function() {
            if (isRestoringPhoto) return;
            var wantColourise = !restoreColourToggle || Boolean(restoreColourToggle.checked);
            var wantAutoFrame = !restoreAutoFrameToggle || Boolean(restoreAutoFrameToggle.checked);
            showRestoreError('');
            showRestoreStatus('');
            setRestoringBusy(true, 'Analysing photo & framing borders…');

            resolveRestoreImageSourceAsync().then(function(imgSrc) {
                if (!imgSrc) {
                    throw new Error('Please upload or choose a family photo to restore first.');
                }
                return resolveGroupFaceBoxes(true, imgSrc).then(function(detectedBoxes) {
                    return fetch('/api/heirloom/restore-photo', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: JSON.stringify({
                            token: csrfToken,
                            csrf_token: csrfToken,
                            image_source: imgSrc,
                            colourise: wantColourise,
                            auto_frame: wantAutoFrame,
                            face_boxes: Array.isArray(detectedBoxes) ? detectedBoxes : [],
                            detected_faces_json: serialiseDetectedFacesJson(detectedBoxes)
                        })
                    }).then(function(r) {
                        return r.text().then(function(txt) {
                            var body = {};
                            if (txt) {
                                try { body = JSON.parse(txt); } catch (_) { body = {}; }
                            }
                            if (r.status === 429 || (body && body.quota_exceeded)) {
                                var qMsg = (body && (body.error || body.message))
                                    || 'You have reached today’s photo restoration limit. Please try again tomorrow.';
                                if (body && typeof body.daily_used === 'number' && typeof body.daily_limit === 'number' && qMsg.indexOf(String(body.daily_limit)) === -1) {
                                    qMsg += ' (' + body.daily_used + ' / ' + body.daily_limit + ' used today)';
                                }
                                var qErr = new Error(qMsg);
                                qErr.isQuota = true;
                                throw qErr;
                            }
                            if (!r.ok) {
                                throw new Error((body && (body.error || body.message)) || (r.status === 413 ? 'Selected photo is too large. Please try a smaller photo.' : ('Restoration failed (HTTP ' + r.status + ').')));
                            }
                            return { res: body, fallbackOriginal: imgSrc };
                        });
                    });
                });
            })
            .then(function(wrap) {
                var res = wrap.res;
                if (!res || res.success === false) {
                    throw new Error((res && (res.error || res.message)) || 'Could not restore this photo.');
                }
                if (typeof res.progress_percent === 'number') {
                    if (restoreProgressTimer) { clearInterval(restoreProgressTimer); restoreProgressTimer = null; }
                    updateRestoreProgressUi(res.progress_percent, res.progress_label || 'Restoring photo…');
                }
                if (res.status === 'processing' && res.job_id) {
                    return pollRestoreStatus(res.job_id).then(function(done) {
                        return { finalRes: done, fallbackOriginal: wrap.fallbackOriginal };
                    });
                }
                return { finalRes: res, fallbackOriginal: wrap.fallbackOriginal };
            })
            .then(function(out) {
                var finalRes = out.finalRes;
                if (!finalRes || !finalRes.restored_url) {
                    throw new Error('Restored image URL was missing from the server response.');
                }
                updateRestoreProgressUi(100, 'Photo restored!');
                activeRestoredResult = finalRes;
                activeRestoredFaceBoxes = sanitiseClientFaceBoxes(finalRes.face_boxes);
                activeRestoredFaceBoxesSource = finalRes.restored_url;

                var beforeUrl = finalRes.original_url || out.fallbackOriginal;
                var afterUrl = finalRes.restored_url;
                if (compareBeforeImg) compareBeforeImg.src = beforeUrl;
                if (compareAfterImg) compareAfterImg.src = afterUrl;
                if (compareStage) {
                    var rw = parseInt(finalRes.width || 0, 10) || 0;
                    var rh = parseInt(finalRes.height || 0, 10) || 0;
                    var ratio = (rw > 0 && rh > 0)
                        ? Math.max(0.42, Math.min(2.25, rw / rh))
                        : (4 / 3);
                    compareStage.style.aspectRatio = ratio.toFixed(4);
                    compareStage.style.maxWidth = 'min(100%, calc(min(68vh, 560px) * ' + ratio.toFixed(4) + '))';
                    compareStage.classList.remove('is-matched-cover');
                }
                setCompareSplit(50);

                var faceCount = parseInt(finalRes.face_count || 0, 10) || (activeRestoredFaceBoxes.length || 1);
                var modeLabel = finalRes.colourise === false ? 'Classic B&W' : 'Natural Colour';
                var tierStr = String(finalRes.tier || '');
                var engineUsed = String(finalRes.engine_used || '');
                var tierLabel = (engineUsed === 'gemini_restore' || tierStr === 'neural_gemini' || tierStr === 'neural_gemini_chroma_locked')
                    ? 'Gemini AI'
                    : 'In-House Sovereign';
                if (restoreMetaBadge) {
                    restoreMetaBadge.textContent = modeLabel + ' • ' + faceCount + (faceCount === 1 ? ' face' : ' faces') + ' • ' + tierLabel;
                }
                if (compareSliderWrap) {
                    compareSliderWrap.classList.remove('d-none');
                }
                if (badge) badge.textContent = 'Restored Photo Ready';
                loadSourceIntoAnimator(afterUrl, (activePortraitLabel || 'Family Portrait').replace(/\s*\(Restored\)$/i, '') + ' (Restored)');
                if (finalRes.quota_fallback) {
                    showRestoreStatus('✅ Restored using free Studio Polish (daily AI quota reached — border trimmed & exposure balanced). Drag the slider to compare!', false);
                } else {
                    showRestoreStatus('✅ Restored! Drag the slider from 0% to 100% to compare Original & Restored.', false);
                }
                if (compareSliderWrap && typeof compareSliderWrap.scrollIntoView === 'function') {
                    try { compareSliderWrap.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); } catch (_) {}
                }
            })
            .catch(function(err) {
                var msg = (err && err.message) || 'Could not restore this photo. Please try again.';
                showRestoreError(msg);
                showAlert(msg, 'error');
            })
            .finally(function() {
                setRestoringBusy(false);
            });
        });
    }

    if (saveRestoredBtn) {
        saveRestoredBtn.addEventListener('click', function() {
            if (isSavingRestored) return;
            if (!activeRestoredResult || !activeRestoredResult.restored_url) {
                showRestoreError('Please restore a photo first before saving to your gallery.');
                return;
            }
            isSavingRestored = true;
            saveRestoredBtn.disabled = true;
            saveRestoredBtn.setAttribute('aria-busy', 'true');
            if (window.ScoreTenantSpinner) window.ScoreTenantSpinner.start(saveRestoredBtn);
            showRestoreError('');

            var cleanTitle = (activePortraitLabel || 'Restored Heritage Portrait').replace(/\s*\(Restored\)$/i, '');
            var isColour = activeRestoredResult.colourise !== false;

            fetch('/api/heirloom/save-restored-gallery', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    token: csrfToken,
                    csrf_token: csrfToken,
                    restored_url: activeRestoredResult.restored_url,
                    title: cleanTitle + ' (Restored)',
                    era_year: isColour ? 'Restored & Colourised' : 'Restored Classic B&W',
                    story_note: 'Archival heritage photo restored in Heritage & Portrait Studio.'
                })
            })
            .then(function(r) {
                return r.json().catch(function() { return {}; }).then(function(body) {
                    if (!r.ok || !body || body.success === false) {
                        throw new Error((body && (body.error || body.message)) || ('Could not save restored photo (HTTP ' + r.status + ').'));
                    }
                    return body;
                });
            })
            .then(function(res) {
                var savedUrl = res.saved_url || activeRestoredResult.restored_url;
                var msg = res.message || 'Restored photo saved permanently to your Family Gallery!';
                showRestoreStatus('✅ ' + msg, false);
                showAlert(msg, 'success');
                if (Array.isArray(REEL_GALLERY_PHOTOS) && savedUrl) {
                    var exists = REEL_GALLERY_PHOTOS.some(function(p) { return p && p.url === savedUrl; });
                    if (!exists) {
                        REEL_GALLERY_PHOTOS.unshift({ url: savedUrl, label: cleanTitle + ' (Restored)' });
                    }
                }
            })
            .catch(function(err) {
                var msg = (err && err.message) || 'Could not save restored photo to gallery.';
                showRestoreError(msg);
                showAlert(msg, 'error');
            })
            .finally(function() {
                isSavingRestored = false;
                saveRestoredBtn.disabled = false;
                saveRestoredBtn.removeAttribute('aria-busy');
                if (window.ScoreTenantSpinner) window.ScoreTenantSpinner.stop(saveRestoredBtn);
            });
        });
    }

    if (nowMakeItMoveBtn) {
        nowMakeItMoveBtn.addEventListener('click', function() {
            if (isGeneratingVideo || nowMakeItMoveBtn.disabled) return;
            if (!activeRestoredResult || !activeRestoredResult.restored_url) {
                showRestoreError('Please restore a photo first before animating it.');
                return;
            }
            var restoredUrl = activeRestoredResult.restored_url;
            var faceCount = parseInt(activeRestoredResult.face_count || 0, 10) || activeRestoredFaceBoxes.length || 1;
            var targetPreset = faceCount >= 2
                ? 'group_celebration'
                : mapRecommendedPresetKey(activeRestoredResult.recommended_preset || 'vintage_heirloom');
            var cleanLabel = (activePortraitLabel || 'Restored Heritage Portrait').replace(/\s*\(Restored\)$/i, '') + ' (Restored)';

            activePortraitSource = restoredUrl;
            activePortraitLabel = cleanLabel;
            restoreUploadedDataUrl = '';
            activeRestoredFaceBoxes = sanitiseClientFaceBoxes(activeRestoredResult.face_boxes);
            activeRestoredFaceBoxesSource = restoredUrl;

            if (restoreCheck) restoreCheck.checked = false;
            if (groupPhotoCheck) {
                var useGroup = faceCount >= 2 || targetPreset === 'group_celebration';
                groupPhotoCheck.checked = useGroup;
                if (animator && typeof animator.setGroupMode === 'function') {
                    animator.setGroupMode(useGroup);
                }
            }

            setStudioMode('single', { skipReload: true, skipReset: true });
            selectMotionPreset(targetPreset);
            loadSourceIntoAnimator(restoredUrl, cleanLabel);

            nowMakeItMoveBtn.disabled = true;
            if (badge) badge.textContent = 'Restored PNG loaded — detecting faces & generating Living Motion…';
            resolveGroupFaceBoxes(true, restoredUrl).then(function(freshBoxes) {
                if (Array.isArray(freshBoxes) && freshBoxes.length > 0) {
                    activeRestoredFaceBoxes = sanitiseClientFaceBoxes(freshBoxes);
                    activeRestoredFaceBoxesSource = restoredUrl;
                    if (activeRestoredFaceBoxes.length >= 2 && groupPhotoCheck) {
                        groupPhotoCheck.checked = true;
                        if (animator && typeof animator.setGroupMode === 'function') {
                            animator.setGroupMode(true);
                        }
                        selectMotionPreset('group_celebration');
                    }
                }
                return requestLivingVideoGeneration();
            }).finally(function() {
                nowMakeItMoveBtn.disabled = false;
            });
        });
    }
    if (reelClearBtn) {
        reelClearBtn.addEventListener('click', function() {
            selectedReelPhotos = [];
            if (reelUploadInput) reelUploadInput.value = '';
            syncReelPreviewAndControls();
        });
    }
    if (reelUploadInput) {
        reelUploadInput.addEventListener('change', function(e) {
            var files = e.target && e.target.files ? Array.prototype.slice.call(e.target.files) : [];
            if (!files.length) return;
            var remaining = 5 - selectedReelPhotos.length;
            if (remaining <= 0) {
                showAlert('Memory Reel supports up to 5 photos. Remove a photo first to add another.', 'info');
                return;
            }
            var toRead = files.slice(0, remaining);
            if (files.length > remaining) {
                showAlert('Added the first ' + remaining + ' photo(s) up to the 5-photo Memory Reel limit.', 'info');
            }
            var pending = toRead.length;
            reelReadPromise = new Promise(function(resolve) {
                toRead.forEach(function(file) {
                    readAndDownscalePhotoFile(file, 1600, function(dataUrl) {
                        if (selectedReelPhotos.length < 5) {
                            selectedReelPhotos.push({ src: dataUrl, label: file.name || 'Uploaded Photo' });
                        }
                        pending--;
                        if (pending <= 0) {
                            syncReelPreviewAndControls();
                            resolve();
                        }
                    }, function() {
                        pending--;
                        if (pending <= 0) {
                            syncReelPreviewAndControls();
                            resolve();
                        }
                    });
                });
            });
        });
    }
    if (!Array.isArray(REEL_GALLERY_PHOTOS) || REEL_GALLERY_PHOTOS.length === 0) {
        fetch('/api/heirloom/gallery-photos', { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data && data.success && Array.isArray(data.photos)) {
                    REEL_GALLERY_PHOTOS = data.photos;
                    renderReelGalleryGrid();
                }
            })
            .catch(function() {});
    }
    try {
        var qsMode = new URLSearchParams(window.location.search).get('mode');
        if (qsMode === 'memory_reel') {
            setStudioMode('memory_reel');
        } else if (qsMode === 'restore' || qsMode === 'restore_photo') {
            setStudioMode('restore');
        }
    } catch (_) {}

    function sanitiseClientFaceBoxes(boxes) {
        if (!Array.isArray(boxes)) return [];
        var clean = [];
        for (var i = 0; i < boxes.length && clean.length < 10; i++) {
            var b = boxes[i];
            if (!b || typeof b !== 'object') continue;
            var x = Number(b.x);
            var y = Number(b.y);
            var w = Number(b.w !== undefined ? b.w : b.width);
            var h = Number(b.h !== undefined ? b.h : b.height);
            if (!isFinite(x) || !isFinite(y) || !isFinite(w) || !isFinite(h)) continue;
            if (w <= 0.01 || h <= 0.01) continue;
            x = Math.max(0, Math.min(0.98, x));
            y = Math.max(0, Math.min(0.98, y));
            w = Math.max(0.02, Math.min(1 - x, w));
            h = Math.max(0.02, Math.min(1 - y, h));
            var rw = Number(w.toFixed(4));
            var rh = Number(h.toFixed(4));
            clean.push({
                x: Number(x.toFixed(4)),
                y: Number(y.toFixed(4)),
                w: rw,
                h: rh,
                width: rw,
                height: rh
            });
        }
        return clean;
    }

    function serialiseDetectedFacesJson(boxes) {
        var clean = sanitiseClientFaceBoxes(boxes);
        if (!clean.length) return '[]';
        var Engine = window.AtgLivingMotionEngine;
        if (Engine && typeof Engine.formatDetectedFacesJson === 'function') {
            return Engine.formatDetectedFacesJson(clean);
        }
        return JSON.stringify(clean.map(function(b) {
            return { x: b.x, y: b.y, width: b.w, height: b.h };
        }));
    }

    function resolveGroupFaceBoxes(isGroup, src) {
        if (src && activeRestoredFaceBoxesSource === src && activeRestoredFaceBoxes.length >= (isGroup ? 2 : 1)) {
            return Promise.resolve(sanitiseClientFaceBoxes(activeRestoredFaceBoxes));
        }
        var cachedBoxes = (src && animatorLoadedSource === src && animator && typeof animator.getDetectedFaceBoxes === 'function')
            ? sanitiseClientFaceBoxes(animator.getDetectedFaceBoxes())
            : [];
        if (cachedBoxes.length >= (isGroup ? 2 : 1)) {
            return Promise.resolve(cachedBoxes);
        }
        var Engine = window.AtgLivingMotionEngine;
        if (!Engine || typeof Engine.detectFaceBoxesFromImage !== 'function' || !src) {
            return Promise.resolve(cachedBoxes);
        }
        return Promise.race([
            Engine.detectFaceBoxesFromImage(src, 10).then(function(detected) {
                var clean = sanitiseClientFaceBoxes(detected);
                return clean.length > 0 ? clean : cachedBoxes;
            }),
            new Promise(function(resolve) { setTimeout(function() { resolve(cachedBoxes); }, 4000); })
        ]).catch(function() { return cachedBoxes; });
    }

    function requestLivingVideoGeneration(overrideFormat) {
        if (isGeneratingVideo) {
            return Promise.resolve(null);
        }
        var chosenFormat = overrideFormat || (outputFormatSelect ? outputFormatSelect.value : 'portrait');
        var reqFingerprint = computeHeirloomFingerprint(chosenFormat);

        if (activeStudioMode === 'memory_reel') {
            var waitReel = reelReadPromise ? reelReadPromise.catch(function() {}) : Promise.resolve();
            return waitReel.then(function() {
                if (selectedReelPhotos.length < 2 || selectedReelPhotos.length > 5) {
                    showAlert('Please choose between 2 and 5 photos to generate a Memory Reel.', 'info');
                    return null;
                }
                var reelSources = selectedReelPhotos.map(function(p) { return p.src; });
                setGeneratingState(true, 'Queued Memory Reel…', chosenFormat === 'story_9_16' ? 'Compiling 9:16 WhatsApp Memory Reel MP4' : 'Creating smooth Ken Burns & crossfade Memory Reel');
                scrollToHeirloomStage();

                return fetch('/api/heirloom/generate-reel', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({
                        token: csrfToken,
                        csrf_token: csrfToken,
                        mode: 'memory_reel',
                        image_sources: reelSources,
                        output_format: chosenFormat,
                        tribute_text: tributeInput ? tributeInput.value.trim() : '',
                        voice_name: voiceSelect ? voiceSelect.value : 'Kore',
                        audio_base64: activeAudioBase64,
                        music_bed: musicBedSelect ? musicBedSelect.value : 'none',
                        burn_captions: !burnCaptionsCheck || Boolean(burnCaptionsCheck.checked)
                    })
                })
                .then(function(r) { return parseCardSafeJson(r, 'Unable to generate Memory Reel'); })
                .then(function(res) {
                    if (!res || res.success === false) {
                        throw new Error((res && (res.error || res.message)) || 'Unable to generate Memory Reel.');
                    }
                    if (typeof res.progress_percent === 'number') {
                        if (progressTimer) { clearInterval(progressTimer); progressTimer = null; }
                        updateCardProgressUi(res.progress_percent, res.progress_label || 'Queued Memory Reel…', null);
                    }
                    if (res.status === 'processing' && res.job_id) {
                        return pollVideoStatus(res.job_id);
                    }
                    return res;
                })
                .then(function(finalRes) {
                    return applyGeneratedResult(finalRes).then(function() {
                        activeVideoFingerprint = reqFingerprint;
                        setGeneratingState(false);
                        return finalRes;
                    });
                })
                .catch(function(err) {
                    setGeneratingState(false);
                    if (badge) badge.textContent = 'Generation error';
                    showAlert((err && err.message) || 'Could not generate Memory Reel.', 'error');
                    return null;
                });
            });
        }

        var isMultiFacePreset = activeMotionPreset === 'group_celebration'
            || activeMotionPreset === 'group_photo'
            || activeMotionPreset === 'warm_lean_in'
            || activeMotionPreset === 'warm_embrace';
        var isGroup = Boolean((groupPhotoCheck && groupPhotoCheck.checked) || isMultiFacePreset);
        var waitUpload = uploadReadPromise ? uploadReadPromise.catch(function() {}) : Promise.resolve();

        return waitUpload.then(function() {
            var isHeicSrc = /^data:image\/(?:heic|heif)/i.test(activePortraitSource || '');
            var needsSvgRaster = !activePortraitSource
                || /\.svg(\?|$)/i.test(activePortraitSource)
                || /^blob:/i.test(activePortraitSource);
            var resolveSourcePromise;
            if (isHeicSrc) {
                resolveSourcePromise = Promise.resolve(activePortraitSource);
            } else if (needsSvgRaster) {
                resolveSourcePromise = rasteriseSourceToJpegAsync(activePortraitSource);
            } else if (/^data:image\//i.test(activePortraitSource)) {
                resolveSourcePromise = Promise.resolve(activePortraitSource);
            } else {
                resolveSourcePromise = Promise.resolve(activePortraitSource);
            }

            return resolveSourcePromise.then(function(src) {
                if (!src) {
                    showAlert('Please upload or choose a portrait first.', 'info');
                    return null;
                }
                var stageSub = chosenFormat === 'story_9_16'
                    ? 'Compiling 9:16 WhatsApp Story MP4 (H.264 Main L3.1)'
                    : (isGroup ? 'Animating every person cleanly & keeping background steady' : ('Generating neural ' + activeMotionPreset.replace('_', ' ') + ' frames'));
                setGeneratingState(true, 'Analysing photo…', stageSub);
                scrollToHeirloomStage();

                return resolveGroupFaceBoxes(true, src).then(function(faceBoxes) {
                    var cleanBoxes = sanitiseClientFaceBoxes(faceBoxes);
                    var effectiveGroup = Boolean(isGroup || cleanBoxes.length >= 2);
                    var finalImageSrc = src;
                    if (!effectiveGroup && !isHeicSrc && /^data:image\//i.test(src) && src.length > 1500000) {
                        finalImageSrc = getNormalisedPortraitPayload() || src;
                    }
                    var payloadFaceBoxes = cleanBoxes;
                    return fetch('/api/heirloom/generate-video', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: JSON.stringify({
                            token: csrfToken,
                            csrf_token: csrfToken,
                            image_source: finalImageSrc,
                            motion_preset: activeMotionPreset,
                            group_photo: effectiveGroup,
                            face_boxes: payloadFaceBoxes,
                            detected_faces_json: serialiseDetectedFacesJson(payloadFaceBoxes),
                            output_format: chosenFormat,
                            custom_prompt: customPromptInput ? customPromptInput.value.trim() : '',
                            tribute_text: tributeInput ? tributeInput.value.trim() : '',
                            voice_name: voiceSelect ? voiceSelect.value : 'Kore',
                            audio_base64: activeAudioBase64,
                            music_bed: musicBedSelect ? musicBedSelect.value : 'none',
                            restore_vintage: Boolean(restoreCheck && restoreCheck.checked),
                            burn_captions: !burnCaptionsCheck || Boolean(burnCaptionsCheck.checked),
                            cinematic_polish: !cinemaZoomCheck || Boolean(cinemaZoomCheck.checked)
                        })
                    });
                })
                .then(function(r) { return parseCardSafeJson(r, 'Unable to generate Living Motion video'); })
                .then(function(res) {
                    if (!res || res.success === false) {
                        throw new Error((res && (res.error || res.message)) || 'Unable to generate Living Motion video.');
                    }
                    if (typeof res.progress_percent === 'number') {
                        if (progressTimer) { clearInterval(progressTimer); progressTimer = null; }
                        updateCardProgressUi(res.progress_percent, res.progress_label || 'Queued Living Motion render…', null);
                    }
                    if (res.status === 'processing' && res.job_id) {
                        return pollVideoStatus(res.job_id);
                    }
                    return res;
                })
                .then(function(finalRes) {
                    return applyGeneratedResult(finalRes).then(function() {
                        activeVideoFingerprint = reqFingerprint;
                        setGeneratingState(false);
                        return finalRes;
                    });
                })
                .catch(function(err) {
                    setGeneratingState(false);
                    if (badge) badge.textContent = 'Generation error';
                    showAlert((err && err.message) || 'Could not generate Living Motion video.', 'error');
                    return null;
                });
            });
        });
    }

    if (generateBtn) {
        generateBtn.addEventListener('click', function() {
            requestLivingVideoGeneration();
        });
    }

    if (waStoryBtn) {
        waStoryBtn.addEventListener('click', function() {
            if (isGeneratingVideo) return;
            waStoryBtn.disabled = true;
            if (window.ScoreTenantSpinner) window.ScoreTenantSpinner.start(waStoryBtn);
            if (outputFormatSelect) outputFormatSelect.value = 'story_9_16';
            var wantedFp = computeHeirloomFingerprint('story_9_16');
            var readyPromise = (activeVideoUrl && activeVideoFormat === 'story_9_16' && activeVideoFingerprint === wantedFp)
                ? Promise.resolve({ video_url: activeVideoUrl })
                : requestLivingVideoGeneration('story_9_16');
            readyPromise.then(function(res) {
                var url = (res && res.video_url) || activeVideoUrl;
                if (!url) return;
                var tribute = tributeInput ? tributeInput.value.trim() : '';
                if (window.AtgLivingMotionShare && typeof window.AtgLivingMotionShare.shareWhatsAppStory === 'function') {
                    return window.AtgLivingMotionShare.shareWhatsAppStory(url, {
                        filename: 'family-living-story-9x16-' + activeMotionPreset + '.mp4',
                        title: activePortraitLabel + ' — Living Story',
                        caption: tribute || ('Living Motion family story: ' + activePortraitLabel),
                        notify: showAlert
                    });
                }
            }).finally(function() {
                waStoryBtn.disabled = false;
                if (window.ScoreTenantSpinner) window.ScoreTenantSpinner.stop(waStoryBtn);
            });
        });
    }

    if (startBtn) {
        startBtn.addEventListener('click', function() {
            setStageView('morph');
            if (!animator.isRunning) {
                animator.start();
                startBtn.querySelector('span').textContent = 'Pause Morph';
                if (badge) badge.textContent = 'Interactive Morph Active';
                if (audioEl && audioEl.getAttribute('src') && !audioEl.classList.contains('d-none')) {
                    if (animator.engine && animator.engine.audioCtx && animator.engine.audioCtx.state === 'suspended') {
                        animator.engine.audioCtx.resume().catch(function() {});
                    }
                    if (audioEl.ended) audioEl.currentTime = 0;
                    if (audioEl.paused) audioEl.play().catch(function() {});
                }
            } else {
                animator.stop();
                if (audioEl && !audioEl.paused) audioEl.pause();
                startBtn.querySelector('span').textContent = 'Play Morph';
                if (badge) badge.textContent = 'Paused';
            }
        });
    }

    if (exportBtn) {
        exportBtn.addEventListener('click', function() {
            if (activeVideoUrl) {
                var cardFname = 'living-motion-' + activeMotionPreset + '.mp4';
                if (window.AtgLivingMotionShare && typeof window.AtgLivingMotionShare.downloadVideo === 'function') {
                    window.AtgLivingMotionShare.downloadVideo(activeVideoUrl, cardFname, showAlert);
                } else {
                    var dl = document.createElement('a');
                    dl.href = '/api/heirloom/download-video?url=' + encodeURIComponent(activeVideoUrl) + '&filename=' + encodeURIComponent(cardFname);
                    dl.download = cardFname;
                    dl.click();
                }
                return;
            }
            exportBtn.disabled = true;
            animator.exportVideoClip(4200, audioEl && !audioEl.classList.contains('d-none') ? audioEl : null)
                .then(function(blob) {
                    exportBtn.disabled = false;
                    var url = URL.createObjectURL(blob);
                    var a = document.createElement('a');
                    a.href = url;
                    a.download = 'living-motion-' + activeMotionPreset + (blob.type.indexOf('mp4') !== -1 ? '.mp4' : '.webm');
                    a.click();
                    setTimeout(function() { URL.revokeObjectURL(url); }, 3000);
                })
                .catch(function(err) {
                    exportBtn.disabled = false;
                    showAlert((err && err.message) || 'Unable to export video clip.', 'error');
                });
        });
    }

    if (saveBtn) {
        saveBtn.addEventListener('click', function() {
            saveBtn.disabled = true;
            saveBtn.style.opacity = '0.7';

            var saveImgUrl = activeKeyframes[0] || (activeStudioMode === 'memory_reel' && selectedReelPhotos[0] ? selectedReelPhotos[0].src : '') || getNormalisedPortraitPayload();
            var savePreset = activeStudioMode === 'memory_reel' ? 'memory_reel' : activeMotionPreset;

            fetch('/api/heirloom/save-portrait', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    token: csrfToken,
                    ancestor_name: activePortraitLabel,
                    era_year: activeStudioMode === 'memory_reel' ? 'Memory Reel' : 'Living Motion',
                    image_url: saveImgUrl,
                    video_url: activeVideoUrl || '',
                    motion_preset: savePreset,
                    story_note: activeStudioMode === 'memory_reel'
                        ? ('Multi-photo Memory Reel (' + selectedReelPhotos.length + ' photos) generated in Heritage & Portrait Studio.')
                        : ('Living Motion photo-to-video (' + activeMotionPreset.replace('_', ' ') + ') generated in Heritage & Portrait Studio.')
                })
            })
            .then(function(res) { return res.json(); })
            .then(function(data) {
                saveBtn.disabled = false;
                saveBtn.style.opacity = '1';
                if (data && data.success && feedback) {
                    feedback.style.display = 'block';
                    setTimeout(function() { feedback.style.display = 'none'; }, 3500);
                } else if (data && data.error) {
                    showAlert(data.error, 'error');
                }
            })
            .catch(function() {
                saveBtn.disabled = false;
                saveBtn.style.opacity = '1';
            });
        });
    }

    if (postFeedBtn) {
        postFeedBtn.addEventListener('click', function() {
            postFeedBtn.disabled = true;
            var imgSrc = activeKeyframes[0] || (activeStudioMode === 'memory_reel' && selectedReelPhotos[0] ? selectedReelPhotos[0].src : '') || getNormalisedPortraitPayload();
            var tribute = tributeInput && tributeInput.value.trim() ? (' — "' + tributeInput.value.trim() + '"') : '';
            var feedTitle = activeStudioMode === 'memory_reel' ? '🎞️ Memory Reel: ' : '🎬 Living Motion Video: ';
            var caption = feedTitle + activePortraitLabel + tribute;

            if (activeVideoUrl) {
                window.publishHeirloomToFeed(imgSrc, caption, activeStudioMode === 'memory_reel' ? 'Memory Reel' : 'Living Motion', postFeedBtn, activeVideoUrl);
                return;
            }

            // No server MP4 (e.g., FFmpeg-less host): record WebGL2 morph clip and upload to /api/video/upload-file first
            animator.exportVideoClip(4200, audioEl && !audioEl.classList.contains('d-none') ? audioEl : null)
                .then(function(blob) {
                    var ext = blob.type.indexOf('mp4') !== -1 ? 'mp4' : 'webm';
                    var fd = new FormData();
                    fd.append('video_file', new File([blob], 'living-motion.' + ext, { type: blob.type || 'video/webm' }));
                    fd.append('trim_start', '0');
                    fd.append('trim_end', '4.2');
                    fd.append('client_duration', '4.2');
                    if (csrfToken) {
                        fd.append('token', csrfToken);
                        fd.append('csrf_token', csrfToken);
                    }
                    return fetch('/api/video/upload-file', {
                        method: 'POST',
                        credentials: 'same-origin',
                        body: fd
                    }).then(function(r) { return r.json(); });
                })
                .then(function(uploadRes) {
                    var uploadedUrl = (uploadRes && (uploadRes.streamUrl || uploadRes.rawUrl)) || '';
                    if (!uploadedUrl) {
                        throw new Error((uploadRes && uploadRes.error) || 'Could not upload animated video.');
                    }
                    window.publishHeirloomToFeed(imgSrc, caption, 'Living Motion', postFeedBtn, uploadedUrl);
                })
                .catch(function(err) {
                    postFeedBtn.disabled = false;
                    showAlert((err && err.message) || 'Unable to post Living Motion video to feed.', 'error');
                });
        });
    }
});
</script>
