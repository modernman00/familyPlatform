@php
if (defined('LIVING_MOTION_PHOTO_MODAL_RENDERED')) {
    return;
}
define('LIVING_MOTION_PHOTO_MODAL_RENDERED', true);
@endphp

<style nonce="{{ csp_nonce($nonce ?? null) }}">
.lm-photo-modal .modal-dialog {
    max-width: min(880px, 96vw);
    width: min(880px, 96vw);
    height: min(92dvh, 920px);
    margin: 4dvh auto;
}
.lm-photo-modal .modal-content {
    height: 100%;
    border-radius: 22px;
    border: 1px solid #e2e8f0;
    background: #ffffff;
    color: #0f172a;
    overflow: hidden;
    display: flex;
    flex-direction: column;
}
.lm-photo-modal .modal-header {
    flex: 0 0 auto;
    padding: 10px 18px !important;
}
#livingMotionPhotoModal .modal-content .modal-body {
    flex: 1 1 auto !important;
    min-height: 0 !important;
    padding: 0 !important;
    display: flex !important;
    flex-direction: column !important;
    overflow: hidden !important;
}
.lm-photo-modal-stage {
    position: relative;
    flex: 0 0 60%;
    height: 60%;
    width: 100%;
    max-width: none;
    margin: 0;
    border-radius: 0;
    overflow: hidden;
    background: #090d16;
    border: 0;
    border-bottom: 1px solid rgba(148, 163, 184, 0.28);
    display: flex;
    align-items: center;
    justify-content: center;
}
.lm-photo-modal-controls {
    flex: 1 1 40%;
    height: 40%;
    width: 100%;
    min-height: 0;
    overflow-y: auto;
    -webkit-overflow-scrolling: touch;
    padding: 12px 18px 16px;
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.lm-modal-section-label {
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: #334155 !important;
}
.lm-photo-modal-status {
    font-size: 12.5px;
    font-weight: 600;
    color: #475569;
    margin: 0;
}
.lm-photo-modal-overlay {
    position: absolute;
    inset: 0;
    background: rgba(15, 23, 42, 0.84);
    color: #ffffff;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 10px;
    padding: 18px;
    text-align: center;
    z-index: 5;
}
.lm-modal-preset-pill {
    min-height: 44px;
    min-width: 44px;
    padding: 8px 14px;
    border-radius: 999px;
    border: 1.5px solid #cbd5e1;
    background: #f8fafc;
    color: #0f172a;
    font-weight: 700;
    font-size: 13px;
    white-space: nowrap;
    flex-shrink: 0;
    cursor: pointer;
    transition: all 0.16s ease;
}
.lm-modal-preset-pill.is-active {
    background: #b45309;
    border-color: #b45309;
    color: #ffffff;
}
.lm-modal-voice-panel {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 12px;
}
.lm-photo-modal #lmModalTributeInput,
.lm-photo-modal #lmModalMusicBedSelect,
.lm-photo-modal #lmModalFormatSelect {
    text-transform: none !important;
    min-height: 44px !important;
    height: 44px !important;
    line-height: 1.25 !important;
    font-size: 13.5px !important;
}
.lm-photo-modal #lmModalTributeInput::placeholder {
    text-transform: none !important;
    opacity: 0.78 !important;
}
.lm-photo-modal #lmModalMusicBedSelect,
.lm-photo-modal #lmModalFormatSelect {
    -webkit-appearance: none !important;
    -moz-appearance: none !important;
    appearance: none !important;
    text-overflow: ellipsis;
    padding: 6px 34px 6px 12px !important;
    background-position: right 10px center !important;
    background-repeat: no-repeat !important;
    white-space: nowrap !important;
}
.lm-photo-modal #lmModalMusicBedSelect::picker-icon,
.lm-photo-modal #lmModalFormatSelect::picker-icon {
    display: none !important;
}
#livingMotionPhotoModal #lmModalGenerateBtn:not(.d-none),
#livingMotionPhotoModal #lmModalWaStoryBtn:not(.d-none),
#livingMotionPhotoModal #lmModalNativeShareBtn:not(.d-none),
#livingMotionPhotoModal #lmModalShareFeedBtn:not(.d-none),
#livingMotionPhotoModal #lmModalSetProfileVideoBtn:not(.d-none),
#livingMotionPhotoModal #lmModalDownloadBtn:not(.d-none) {
    min-height: 46px !important;
    height: auto !important;
    padding: 10px 20px !important;
    line-height: 1.25 !important;
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
}
@media (max-width: 575.98px) {
    .lm-photo-modal .modal-dialog {
        width: 100vw;
        max-width: 100vw;
        height: 100dvh;
        margin: 0;
    }
    .lm-photo-modal .modal-content {
        border-radius: 0;
        border: 0;
    }
}
body.dark-mode .lm-photo-modal .modal-content,
body.dark-theme .lm-photo-modal .modal-content,
[data-bs-theme="dark"] .lm-photo-modal .modal-content,
html.dark .lm-photo-modal .modal-content,
html.dark-mode .lm-photo-modal .modal-content {
    background: #141418 !important;
    border-color: rgba(255, 255, 255, 0.14) !important;
    color: #f8fafc !important;
}
body.dark-mode .lm-photo-modal .btn-close,
body.dark-theme .lm-photo-modal .btn-close,
[data-bs-theme="dark"] .lm-photo-modal .btn-close,
html.dark .lm-photo-modal .btn-close,
html.dark-mode .lm-photo-modal .btn-close {
    filter: invert(1) grayscale(100%) brightness(200%);
}
body.dark-mode .lm-modal-section-label,
body.dark-theme .lm-modal-section-label,
[data-bs-theme="dark"] .lm-modal-section-label,
html.dark .lm-modal-section-label,
html.dark-mode .lm-modal-section-label {
    color: #fde68a !important;
}
body.dark-mode .lm-photo-modal-status,
body.dark-theme .lm-photo-modal-status,
[data-bs-theme="dark"] .lm-photo-modal-status,
html.dark .lm-photo-modal-status,
html.dark-mode .lm-photo-modal-status {
    color: #cbd5e1 !important;
}
body.dark-mode .lm-modal-preset-pill,
body.dark-theme .lm-modal-preset-pill,
[data-bs-theme="dark"] .lm-modal-preset-pill,
html.dark .lm-modal-preset-pill,
html.dark-mode .lm-modal-preset-pill {
    background: #1e293b;
    border-color: rgba(255, 255, 255, 0.16);
    color: #f8fafc;
}
body.dark-mode .lm-modal-preset-pill.is-active,
body.dark-theme .lm-modal-preset-pill.is-active,
[data-bs-theme="dark"] .lm-modal-preset-pill.is-active,
html.dark .lm-modal-preset-pill.is-active,
html.dark-mode .lm-modal-preset-pill.is-active {
    background: #d97706;
    border-color: #f59e0b;
    color: #ffffff;
}
body.dark-mode .lm-modal-voice-panel,
body.dark-theme .lm-modal-voice-panel,
[data-bs-theme="dark"] .lm-modal-voice-panel,
html.dark .lm-modal-voice-panel,
html.dark-mode .lm-modal-voice-panel {
    background: #1e293b;
    border-color: rgba(255, 255, 255, 0.12);
    color: #f8fafc;
}
body.dark-mode .lm-photo-modal #lmModalTributeInput,
body.dark-theme .lm-photo-modal #lmModalTributeInput,
[data-bs-theme="dark"] .lm-photo-modal #lmModalTributeInput,
html.dark .lm-photo-modal #lmModalTributeInput,
html.dark-mode .lm-photo-modal #lmModalTributeInput,
body.dark-mode .lm-photo-modal #lmModalMusicBedSelect,
body.dark-theme .lm-photo-modal #lmModalMusicBedSelect,
[data-bs-theme="dark"] .lm-photo-modal #lmModalMusicBedSelect,
html.dark .lm-photo-modal #lmModalMusicBedSelect,
html.dark-mode .lm-photo-modal #lmModalMusicBedSelect,
body.dark-mode .lm-photo-modal #lmModalFormatSelect,
body.dark-theme .lm-photo-modal #lmModalFormatSelect,
[data-bs-theme="dark"] .lm-photo-modal #lmModalFormatSelect,
html.dark .lm-photo-modal #lmModalFormatSelect,
html.dark-mode .lm-photo-modal #lmModalFormatSelect {
    background-color: #0f172a !important;
    color: #f8fafc !important;
    border-color: rgba(255, 255, 255, 0.22) !important;
}
</style>

<div class="modal fade lm-photo-modal" id="livingMotionPhotoModal" tabindex="-1" aria-labelledby="lmPhotoModalTitle" aria-hidden="true" style="z-index: 2100;">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow-lg">
            @include('csrf')
            <div class="modal-header border-bottom d-flex align-items-center justify-content-between gap-2">
                <div class="min-w-0 d-flex align-items-center gap-2 flex-wrap">
                    <span class="badge rounded-pill" style="background:#fef3c7; color:#92400e; font-size:11px; font-weight:800;">
                        🎬 LIVING MOTION
                    </span>
                    <h5 class="modal-title fw-bold mb-0 text-truncate" id="lmPhotoModalTitle" style="font-size: 1rem;">
                        Animate Gallery Photo
                    </h5>
                </div>
                <button type="button" class="btn-close flex-shrink-0" data-bs-dismiss="modal" aria-label="Close Living Motion modal" style="min-width:44px; min-height:44px;"></button>
            </div>

            <div class="modal-body">
                <!-- Top 60%: Full-Width Hero Image / Video Stage -->
                <div class="lm-photo-modal-stage">
                    <img id="lmModalSourceImg" src="" alt="Selected photo preview" style="width:100%; height:100%; object-fit:contain; display:block; background:#090d16;">
                    <video id="lmModalVideoPlayer" class="d-none w-100 h-100" controls autoplay muted loop playsinline webkit-playsinline preload="auto" style="object-fit:contain; display:block; background:#090d16;"></video>
                    <button type="button" id="lmModalUnmuteBtn" class="btn btn-sm fw-bold rounded-pill px-3 position-absolute bottom-0 end-0 m-2 d-none" style="min-height:44px; min-width:44px; background:#0f172a; color:#fde68a; border:1px solid #f59e0b; z-index:4; white-space:nowrap;">
                        🔇 Tap for Sound
                    </button>
                    <div id="lmModalGeneratingOverlay" class="lm-photo-modal-overlay d-none" role="status" aria-live="polite">
                        <div class="spinner-border text-warning" role="status" aria-hidden="true"></div>
                        <div id="lmModalOverlayTitle" class="fw-bold" style="font-size:14px;">Generating Living Video…</div>
                        <div id="lmModalOverlaySub" style="font-size:12px; color:#cbd5e1;">Creating natural motion frames &amp; audio</div>
                        <div style="width:82%; max-width:240px;">
                            <div style="height:8px; width:100%; background:rgba(255,255,255,0.18); border-radius:999px; overflow:hidden;">
                                <div id="lmModalProgressBarFill" style="height:100%; width:10%; background:linear-gradient(90deg,#f59e0b,#fbbf24); border-radius:999px; transition:width 0.35s ease;"></div>
                            </div>
                            <div id="lmModalProgressPct" style="font-size:11px; font-weight:700; color:#fde68a; margin-top:4px;">10%</div>
                        </div>
                    </div>
                </div>

                <!-- Bottom 40%: Full-Width Scrollable Action & Studio Controls -->
                <div class="lm-photo-modal-controls">
                    <div id="lmModalStatusText" class="lm-photo-modal-status" aria-live="polite">
                        Choose an action below to generate an MP4 clip.
                    </div>

                    <div>
                        <div id="lmModalActionSectionLabel" class="lm-modal-section-label mb-1">1. Choose Action (Smile, Talk or Gesture)</div>
                        <div class="d-flex flex-wrap gap-2" id="lmModalPresetGroup" role="radiogroup" aria-label="Gallery Living Motion presets">
                            <button type="button" class="lm-modal-preset-pill is-active" data-lm-preset="warm_smile" role="radio" aria-checked="true" aria-pressed="true">😊 Warm Smile</button>
                            <button type="button" class="lm-modal-preset-pill" data-lm-preset="wave_gesture" role="radio" aria-checked="false" aria-pressed="false">👋 Wave &amp; Gesture</button>
                            <button type="button" class="lm-modal-preset-pill" data-lm-preset="joyful_laugh" role="radio" aria-checked="false" aria-pressed="false">😂 Joyful Laugh</button>
                            <button type="button" class="lm-modal-preset-pill" data-lm-preset="loving_blessing" role="radio" aria-checked="false" aria-pressed="false">🙏 Gentle Nod</button>
                            <button type="button" class="lm-modal-preset-pill" data-lm-preset="talk_tribute" role="radio" aria-checked="false" aria-pressed="false">🗣️ Speak Tribute</button>
                            <button type="button" class="lm-modal-preset-pill" data-lm-preset="group_celebration" role="radio" aria-checked="false" aria-pressed="false">👨‍👩‍👧‍👦 Group Photo</button>
                            <button type="button" class="lm-modal-preset-pill" data-lm-preset="warm_embrace" role="radio" aria-checked="false" aria-pressed="false">🤗 Warm Lean-In</button>
                            <button type="button" class="lm-modal-preset-pill" data-lm-preset="celebrate_kiss" role="radio" aria-checked="false" aria-pressed="false">😘 Send Love / Celebrate</button>
                            <button type="button" class="lm-modal-preset-pill" data-lm-preset="loving_gaze" role="radio" aria-checked="false" aria-pressed="false">💛 Loving Gaze</button>
                            <button type="button" class="lm-modal-preset-pill" data-lm-preset="vintage_heirloom" role="radio" aria-checked="false" aria-pressed="false">🕰️ Vintage Portrait</button>
                        </div>
                        <div class="d-flex flex-wrap gap-2 d-none" id="lmModalGroupPresetGroup" role="radiogroup" aria-label="Group Photo action presets">
                            <button type="button" class="lm-modal-preset-pill is-active" data-lm-preset="group_warm_smiles" role="radio" aria-checked="true" aria-pressed="true">😊 Warm Smiles</button>
                            <button type="button" class="lm-modal-preset-pill" data-lm-preset="group_joyful_laugh" role="radio" aria-checked="false" aria-pressed="false">😂 Joyful Laugh</button>
                            <button type="button" class="lm-modal-preset-pill" data-lm-preset="group_loving_gaze" role="radio" aria-checked="false" aria-pressed="false">💛 Loving Gaze</button>
                            <button type="button" class="lm-modal-preset-pill" data-lm-preset="group_lean_celebrate" role="radio" aria-checked="false" aria-pressed="false">🥂 Lean In &amp; Celebrate</button>
                        </div>
                    </div>

                    <div class="lm-modal-voice-panel d-flex flex-column gap-2">
                        <div class="lm-modal-section-label">2. Own Voice, Music &amp; Tribute Message</div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <button type="button" id="lmModalRecordVoiceBtn" class="btn btn-sm fw-bold rounded-pill px-3"
                                    style="min-height:44px; min-width:44px; background:#be123c; color:#ffffff; border:0; white-space:nowrap; flex-shrink:0;">
                                🎙️ Record My Voice
                            </button>
                            <label for="lmModalAudioInput" class="btn btn-sm btn-outline-secondary rounded-pill px-3 mb-0 d-inline-flex align-items-center fw-semibold"
                                   style="min-height:44px; min-width:44px; white-space:nowrap; flex-shrink:0; cursor:pointer;">
                                <span>📁 Upload Voice</span>
                                <input type="file" id="lmModalAudioInput" accept="audio/wav,audio/mpeg,audio/mp3,audio/webm,audio/ogg,audio/mp4,.wav,.mp3,.m4a,.webm,.ogg" class="d-none">
                            </label>
                            <button type="button" id="lmModalClearVoiceBtn" class="btn btn-sm btn-outline-danger rounded-pill px-3 fw-semibold d-none"
                                    style="min-height:44px; min-width:44px; white-space:nowrap; flex-shrink:0;">
                                ✕ Remove Voice
                            </button>
                        </div>
                        <div id="lmModalVoiceName" class="small fw-semibold d-none d-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill"
                             style="background:#ecfdf5; color:#047857; border:1px solid #a7f3d0; width:fit-content;"></div>
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <span id="lmModalRecCountdown" class="badge rounded-pill d-none" style="background:#be123c; color:#ffffff; font-size:12px; padding:6px 12px;"></span>
                            <canvas id="lmModalMicMeter" width="220" height="30" class="d-none rounded-pill"
                                    style="background:#0f172a; border:1px solid rgba(190,18,60,0.45); max-width:100%;"></canvas>
                        </div>
                        <audio id="lmModalVoicePreview" controls class="w-100 d-none"></audio>

                        <input type="text" id="lmModalTributeInput" class="form-control" maxlength="500"
                               style="min-height:44px;"
                               placeholder="Optional tribute message (AI voice or captions)"
                               aria-label="Optional spoken tribute message">

                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <select id="lmModalFormatSelect" class="form-select form-select-sm" aria-label="Video export format" style="min-height:44px; flex:1 1 155px;">
                                <option value="portrait" selected>🖼️ Portrait (Feed)</option>
                                <option value="story_9_16">📱 9:16 WhatsApp Story</option>
                            </select>
                            <select id="lmModalMusicBedSelect" class="form-select form-select-sm" aria-label="Optional background ambient music" style="min-height:44px; flex:1 1 150px;">
                                <option value="none" selected>🎵 No Music</option>
                                <option value="warm_piano">🎹 Warm Piano</option>
                                <option value="joyful_celebration">🎉 Joyful Celebration</option>
                                <option value="nostalgic_acoustic">🎸 Nostalgic Acoustic</option>
                            </select>
                            <label class="btn btn-sm btn-outline-secondary rounded-pill px-3 mb-0 d-inline-flex align-items-center gap-2 fw-semibold" style="min-height:44px; cursor:pointer; white-space:nowrap;">
                                <input type="checkbox" id="lmModalGroupCheck" style="width:17px; height:17px; accent-color:#b45309;">
                                <span>👨‍👩‍👧‍👦 Group Photo</span>
                            </label>
                            <label class="btn btn-sm btn-outline-secondary rounded-pill px-3 mb-0 d-inline-flex align-items-center gap-2 fw-semibold" style="min-height:44px; cursor:pointer; white-space:nowrap;">
                                <input type="checkbox" id="lmModalRestoreCheck" style="width:17px; height:17px; accent-color:#b45309;">
                                <span>🕰️ Restore Old Photo</span>
                            </label>
                            <label class="btn btn-sm btn-outline-secondary rounded-pill px-3 mb-0 d-inline-flex align-items-center gap-2 fw-semibold" style="min-height:44px; cursor:pointer; white-space:nowrap;">
                                <input type="checkbox" id="lmModalBurnCaptionsCheck" checked style="width:17px; height:17px; accent-color:#b45309;">
                                <span>💬 Burn Captions</span>
                            </label>
                            <label class="btn btn-sm btn-outline-secondary rounded-pill px-3 mb-0 d-inline-flex align-items-center gap-2 fw-semibold" style="min-height:44px; cursor:pointer; white-space:nowrap;">
                                <input type="checkbox" id="lmModalCinemaZoomCheck" checked style="width:17px; height:17px; accent-color:#b45309;">
                                <span>🎥 Cinema Zoom</span>
                            </label>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-1">
                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" id="lmModalGenerateBtn" class="btn fw-bold rounded-pill px-4" data-spin="true" aria-label="Generate Living Video"
                                    style="min-height:46px; min-width:44px; background:linear-gradient(135deg,#b45309,#d97706); color:#ffffff; border:0; white-space:nowrap; flex-shrink:0;">
                                <span>🎬 Generate Living Video</span>
                            </button>
                            <button type="button" id="lmModalWaStoryBtn" class="btn fw-bold rounded-pill px-4" data-spin="true" aria-label="Generate 9:16 WhatsApp Story"
                                    style="min-height:46px; min-width:44px; background:#15803d; color:#ffffff; border:0; white-space:nowrap; flex-shrink:0;"
                                    title="Generate &amp; share a 9:16 WhatsApp Story MP4">
                                <span>📲 9:16 WhatsApp Story</span>
                            </button>
                            <button type="button" id="lmModalNativeShareBtn" class="btn fw-bold rounded-pill px-4 d-none d-inline-flex align-items-center gap-2"
                                    style="min-height:46px; min-width:44px; background:#0284c7; color:#ffffff; border:0; white-space:nowrap; flex-shrink:0;"
                                    aria-label="Share Living Motion video">
                                <i class="bi bi-share-fill" aria-hidden="true"></i>
                                <span>Share</span>
                            </button>
                            <button type="button" id="lmModalShareFeedBtn" class="btn btn-success fw-bold rounded-pill px-4 d-none" data-spin="true" aria-label="Share to Feed"
                                    style="min-height:46px; min-width:44px; white-space:nowrap; flex-shrink:0;">
                                <span>📣 Share to Feed</span>
                            </button>
                            <button type="button" id="lmModalSetProfileVideoBtn" class="btn fw-bold rounded-pill px-4 d-none" data-spin="true" aria-label="Use as Profile Picture"
                                    style="min-height:46px; min-width:44px; background:#0f172a; color:#fde68a; border:1px solid #f59e0b; white-space:nowrap; flex-shrink:0;">
                                <span>✨ Use as Profile Picture</span>
                            </button>
                            <a id="lmModalDownloadBtn" href="#" download="living-motion-gallery.mp4"
                               class="btn btn-outline-secondary fw-semibold rounded-pill px-4 d-none d-inline-flex align-items-center"
                               style="min-height:46px; min-width:44px; white-space:nowrap; flex-shrink:0;">
                                <span>⬇️ Download MP4</span>
                            </a>
                            <a href="/family/living-heirloom?mode=memory_reel"
                               class="btn btn-outline-secondary fw-semibold rounded-pill px-3 d-inline-flex align-items-center"
                               style="min-height:44px; min-width:44px; white-space:nowrap; flex-shrink:0;"
                               title="Stitch 2 to 5 family gallery photos into a cohesive Memory Reel">
                                <span>🎞️ Memory Reel (2–5 Photos)</span>
                            </a>
                        </div>
                        <button type="button" class="btn btn-outline-secondary rounded-pill px-4 fw-semibold" data-bs-dismiss="modal"
                                style="min-height:44px; min-width:44px; white-space:nowrap; flex-shrink:0;">
                            Close
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script nonce="{{ csp_nonce($nonce ?? null) }}">
(function () {
    var modalEl = document.getElementById('livingMotionPhotoModal');
    if (!modalEl) return;

    var modalTitleEl = document.getElementById('lmPhotoModalTitle');
    var stageWrapEl = modalEl.querySelector('.lm-photo-modal-stage');
    var sourceImg = document.getElementById('lmModalSourceImg');
    var videoPlayer = document.getElementById('lmModalVideoPlayer');
    var unmuteBtn = document.getElementById('lmModalUnmuteBtn');
    var overlayEl = document.getElementById('lmModalGeneratingOverlay');
    var overlayTitleEl = document.getElementById('lmModalOverlayTitle');
    var overlaySubEl = document.getElementById('lmModalOverlaySub');
    var progressBarFill = document.getElementById('lmModalProgressBarFill');
    var progressPctEl = document.getElementById('lmModalProgressPct');
    var statusText = document.getElementById('lmModalStatusText');
    var actionSectionLabel = document.getElementById('lmModalActionSectionLabel');
    var soloPresetGroup = document.getElementById('lmModalPresetGroup');
    var groupPresetGroup = document.getElementById('lmModalGroupPresetGroup');
    var presetBtns = modalEl.querySelectorAll('[data-lm-preset]');
    var recordBtn = document.getElementById('lmModalRecordVoiceBtn');
    var audioInput = document.getElementById('lmModalAudioInput');
    var clearVoiceBtn = document.getElementById('lmModalClearVoiceBtn');
    var voiceNameEl = document.getElementById('lmModalVoiceName');
    var recCountdownEl = document.getElementById('lmModalRecCountdown');
    var micMeterCanvas = document.getElementById('lmModalMicMeter');
    var voicePreviewEl = document.getElementById('lmModalVoicePreview');
    var tributeInput = document.getElementById('lmModalTributeInput');
    var formatSelect = document.getElementById('lmModalFormatSelect');
    var musicBedSelect = document.getElementById('lmModalMusicBedSelect');
    var groupCheck = document.getElementById('lmModalGroupCheck');
    var restoreCheck = document.getElementById('lmModalRestoreCheck');
    var burnCaptionsCheck = document.getElementById('lmModalBurnCaptionsCheck');
    var cinemaZoomCheck = document.getElementById('lmModalCinemaZoomCheck');
    var generateBtn = document.getElementById('lmModalGenerateBtn');
    var waStoryBtn = document.getElementById('lmModalWaStoryBtn');
    var nativeShareBtn = document.getElementById('lmModalNativeShareBtn');
    var shareFeedBtn = document.getElementById('lmModalShareFeedBtn');
    var setProfileVideoBtn = document.getElementById('lmModalSetProfileVideoBtn');
    var downloadBtn = document.getElementById('lmModalDownloadBtn');

    var activePhotoUrl = '';
    var activeCaption = '';
    var canSetProfileVideo = false;
    var activePreset = 'warm_smile';
    var activeVideoResult = null;
    var activeVideoFingerprint = '';
    var cachedModalShareFile = null;
    var ownVoiceBase64 = '';
    var voiceObjectUrl = '';
    var mediaRec = null;
    var mediaStream = null;
    var recTimer = null;
    var recSec = 0;
    var recChunks = [];
    var isGenerating = false;
    var isRequestingMic = false;
    var recCountdownTimer = null;
    var micMeterRaf = null;
    var micMeterCtx = null;
    var micMeterSrc = null;
    var recToken = 0;
    var activeGenSeq = 0;
    var activePhotoLoadSeq = 0;
    var activePollTimer = null;
    var activeAbortCtrl = null;

    var GROUP_ACTION_PRESETS = [
        'group_warm_smiles',
        'group_joyful_laugh',
        'group_loving_gaze',
        'group_lean_celebrate'
    ];

    function isDedicatedGroupPreset(preset) {
        return GROUP_ACTION_PRESETS.indexOf(String(preset || '')) !== -1;
    }

    function isGroupPresetKey(preset) {
        var key = String(preset || '');
        return isDedicatedGroupPreset(key) || key === 'group_celebration' || key.indexOf('group_') === 0;
    }

    function getCsrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        if (meta && meta.getAttribute('content')) return meta.getAttribute('content');
        var inp = modalEl.querySelector('input[name="token"]');
        return inp ? inp.value : '';
    }

    function applyPresetButtonHighlight(preset) {
        presetBtns.forEach(function (btn) {
            var isMatch = btn.getAttribute('data-lm-preset') === preset;
            btn.classList.toggle('is-active', isMatch);
            btn.setAttribute('aria-pressed', isMatch ? 'true' : 'false');
            btn.setAttribute('aria-checked', isMatch ? 'true' : 'false');
        });
    }

    function syncGroupActionUi(isGroupMode) {
        var on = Boolean(isGroupMode);
        if (groupCheck && groupCheck.checked !== on) {
            groupCheck.checked = on;
        }
        if (groupPresetGroup) {
            groupPresetGroup.classList.toggle('d-none', !on);
        }
        if (soloPresetGroup) {
            soloPresetGroup.classList.toggle('d-none', on);
        }
        if (actionSectionLabel) {
            actionSectionLabel.textContent = on
                ? '1. Choose Group Action (All Faces Staggered)'
                : '1. Choose Action (Smile, Talk or Gesture)';
        }
        if (on) {
            if (!isDedicatedGroupPreset(activePreset)) {
                activePreset = 'group_warm_smiles';
            }
            applyPresetButtonHighlight(activePreset);
        } else {
            if (isGroupPresetKey(activePreset)) {
                activePreset = 'warm_smile';
            }
            applyPresetButtonHighlight(activePreset);
        }
    }

    function selectPreset(preset) {
        var chosen = preset || 'warm_smile';
        if (chosen === 'group_celebration') {
            activePreset = 'group_warm_smiles';
            syncGroupActionUi(true);
            return;
        }
        activePreset = chosen;
        applyPresetButtonHighlight(activePreset);
        if (isDedicatedGroupPreset(activePreset)) {
            syncGroupActionUi(true);
        }
    }

    function cancelPendingGeneration() {
        activeGenSeq += 1;
        isGenerating = false;
        if (activePollTimer) {
            clearTimeout(activePollTimer);
            activePollTimer = null;
        }
        if (activeAbortCtrl) {
            try { activeAbortCtrl.abort(); } catch (_) {}
            activeAbortCtrl = null;
        }
        if (generateBtn) {
            generateBtn.disabled = false;
            if (window.ScoreTenantSpinner) window.ScoreTenantSpinner.stop(generateBtn);
        }
        if (waStoryBtn) {
            waStoryBtn.disabled = false;
            if (window.ScoreTenantSpinner) window.ScoreTenantSpinner.stop(waStoryBtn);
        }
        if (overlayEl) overlayEl.classList.add('d-none');
    }

    function stopMicMeter() {
        if (recCountdownTimer) {
            clearInterval(recCountdownTimer);
            recCountdownTimer = null;
        }
        if (micMeterRaf) {
            cancelAnimationFrame(micMeterRaf);
            micMeterRaf = null;
        }
        if (micMeterSrc) {
            try { micMeterSrc.disconnect(); } catch (_) {}
            micMeterSrc = null;
        }
        if (micMeterCtx && typeof micMeterCtx.close === 'function') {
            try { micMeterCtx.close(); } catch (_) {}
            micMeterCtx = null;
        }
        if (recCountdownEl) recCountdownEl.classList.add('d-none');
        if (micMeterCanvas) micMeterCanvas.classList.add('d-none');
    }

    function startMicMeter(stream) {
        stopMicMeter();
        if (!micMeterCanvas || !stream) return;
        micMeterCanvas.classList.remove('d-none');
        var AC = window.AudioContext || window.webkitAudioContext;
        if (!AC) return;
        try {
            micMeterCtx = new AC();
            var analyser = micMeterCtx.createAnalyser();
            analyser.fftSize = 64;
            analyser.smoothingTimeConstant = 0.65;
            micMeterSrc = micMeterCtx.createMediaStreamSource(stream);
            micMeterSrc.connect(analyser);
            var bins = new Uint8Array(analyser.frequencyBinCount);
            var ctx2d = micMeterCanvas.getContext('2d');
            var bars = 24;
            var w = micMeterCanvas.width;
            var h = micMeterCanvas.height;
            var step = w / bars;

            var draw = function () {
                if (!mediaRec || mediaRec.state !== 'recording') return;
                analyser.getByteFrequencyData(bins);
                ctx2d.fillStyle = '#0f172a';
                ctx2d.fillRect(0, 0, w, h);
                for (var b = 0; b < bars; b++) {
                    var v = (bins[Math.min(bins.length - 1, b)] || 0) / 255;
                    var bh = Math.max(4, Math.round(v * (h - 6)));
                    ctx2d.fillStyle = v > 0.7 ? '#f59e0b' : '#fb7185';
                    ctx2d.fillRect(Math.round(b * step + 2), Math.round((h - bh) / 2), Math.max(3, Math.floor(step - 4)), bh);
                }
                micMeterRaf = requestAnimationFrame(draw);
            };
            micMeterRaf = requestAnimationFrame(draw);
        } catch (_) {}
    }

    function stopRecordingOnly(discard) {
        if (discard !== false) {
            recToken += 1;
        }
        isRequestingMic = false;
        stopMicMeter();
        if (recTimer) {
            clearInterval(recTimer);
            recTimer = null;
        }
        var currentRec = mediaRec;
        if (currentRec) {
            currentRec._lmDiscarded = (discard !== false);
            if (currentRec.state === 'recording') {
                try { currentRec.stop(); } catch (_) {}
            }
        }
        if (mediaStream) {
            try {
                mediaStream.getTracks().forEach(function (t) { t.stop(); });
            } catch (_) {}
            mediaStream = null;
        }
        mediaRec = null;
        if (recordBtn) recordBtn.textContent = ownVoiceBase64 ? '🎙️ Re-Record Voice' : '🎙️ Record My Voice';
    }

    function stopPlaybackOnly() {
        if (videoPlayer) {
            try { videoPlayer.pause(); } catch (_) {}
        }
        if (voicePreviewEl) {
            try { voicePreviewEl.pause(); } catch (_) {}
        }
    }

    function clearOwnVoice() {
        stopRecordingOnly(true);
        ownVoiceBase64 = '';
        if (audioInput) audioInput.value = '';
        if (voiceObjectUrl && voiceObjectUrl.indexOf('blob:') === 0) {
            try { URL.revokeObjectURL(voiceObjectUrl); } catch (_) {}
        }
        voiceObjectUrl = '';
        if (voicePreviewEl) {
            voicePreviewEl.pause();
            voicePreviewEl.removeAttribute('src');
            voicePreviewEl.classList.add('d-none');
        }
        if (voiceNameEl) {
            voiceNameEl.textContent = '';
            voiceNameEl.classList.add('d-none');
        }
        if (clearVoiceBtn) clearVoiceBtn.classList.add('d-none');
    }

    function assignOwnVoice(label, blobOrFile) {
        if (!blobOrFile) return;
        var reader = new FileReader();
        reader.onload = function () {
            ownVoiceBase64 = String(reader.result || '');
        };
        reader.readAsDataURL(blobOrFile);

        if (voiceObjectUrl && voiceObjectUrl.indexOf('blob:') === 0) {
            try { URL.revokeObjectURL(voiceObjectUrl); } catch (_) {}
        }
        voiceObjectUrl = typeof URL.createObjectURL === 'function' ? URL.createObjectURL(blobOrFile) : '';
        if (voicePreviewEl && voiceObjectUrl) {
            voicePreviewEl.src = voiceObjectUrl;
            voicePreviewEl.classList.remove('d-none');
        }
        if (voiceNameEl) {
            voiceNameEl.textContent = '🎙️ ' + label + ' • ✨ Studio Polished';
            voiceNameEl.classList.remove('d-none');
        }
        if (recordBtn) recordBtn.textContent = '🎙️ Re-Record Voice';
        if (clearVoiceBtn) clearVoiceBtn.classList.remove('d-none');
        if (!(groupCheck && groupCheck.checked)) {
            selectPreset('talk_tribute');
        }
    }

    function detectModalGroupFaces(loadSeq, photoSrc) {
        if (!photoSrc || !window.AtgLivingMotionEngine || typeof window.AtgLivingMotionEngine.detectFaceBoxesFromImage !== 'function') {
            return;
        }
        var runDetect = function () {
            if (loadSeq !== activePhotoLoadSeq) return;
            var target = (sourceImg && sourceImg.complete && sourceImg.naturalWidth > 0) ? sourceImg : photoSrc;
            Promise.race([
                window.AtgLivingMotionEngine.detectFaceBoxesFromImage(target, 10),
                new Promise(function (resolve) { setTimeout(function () { resolve([]); }, 4000); })
            ]).then(function (boxes) {
                if (loadSeq !== activePhotoLoadSeq) return;
                if (Array.isArray(boxes) && boxes.length >= 2) {
                    syncGroupActionUi(true);
                }
            }).catch(function () {});
        };
        if (sourceImg && sourceImg.complete && sourceImg.naturalWidth > 0) {
            runDetect();
        } else if (sourceImg) {
            sourceImg.addEventListener('load', function onImgLoaded() {
                sourceImg.removeEventListener('load', onImgLoaded);
                runDetect();
            });
        } else {
            runDetect();
        }
    }

    function resetStageForNewPhoto(photoUrl, caption, opts) {
        activePhotoLoadSeq += 1;
        var myLoadSeq = activePhotoLoadSeq;
        cancelPendingGeneration();
        stopPlaybackOnly();
        clearOwnVoice();
        activePhotoUrl = photoUrl || '';
        activeCaption = caption || '';
        canSetProfileVideo = Boolean(opts && opts.canSetProfileVideo);
        if (modalTitleEl) {
            modalTitleEl.textContent = (opts && opts.title) ? opts.title : 'Animate Gallery Photo';
        }
        activeVideoResult = null;
        activeVideoFingerprint = '';
        cachedModalShareFile = null;
        if (unmuteBtn) unmuteBtn.classList.add('d-none');
        activePreset = 'warm_smile';
        syncGroupActionUi(false);
        if (formatSelect) formatSelect.value = 'portrait';
        if (tributeInput) tributeInput.value = '';
        if (sourceImg) {
            sourceImg.src = activePhotoUrl;
            sourceImg.classList.remove('d-none');
        }
        if (videoPlayer) {
            videoPlayer.removeAttribute('src');
            videoPlayer.loop = false;
            videoPlayer.classList.add('d-none');
        }
        if (overlayEl) overlayEl.classList.add('d-none');
        if (nativeShareBtn) nativeShareBtn.classList.add('d-none');
        if (shareFeedBtn) shareFeedBtn.classList.add('d-none');
        if (setProfileVideoBtn) setProfileVideoBtn.classList.add('d-none');
        if (downloadBtn) {
            downloadBtn.classList.add('d-none');
            downloadBtn.setAttribute('href', '#');
        }
        if (statusText) statusText.textContent = 'Choose an action below to generate an MP4 clip.';
        detectModalGroupFaces(myLoadSeq, activePhotoUrl);
    }

    function getNormalisedPayload(isGroup) {
        try {
            if (sourceImg && sourceImg.complete && sourceImg.naturalWidth > 0) {
                var sw = sourceImg.naturalWidth;
                var sh = sourceImg.naturalHeight;
                var c = document.createElement('canvas');
                if (isGroup) {
                    var aspect = sw / sh;
                    if (aspect >= 1.0) {
                        c.width = 768;
                        c.height = Math.max(320, Math.min(768, Math.round((768 / aspect) / 16) * 16));
                    } else {
                        c.height = 640;
                        c.width = Math.max(320, Math.min(768, Math.round((640 * aspect) / 16) * 16));
                    }
                } else {
                    c.width = 512;
                    c.height = 576;
                }
                var ctx = c.getContext('2d');
                if (ctx) {
                    var scale = Math.max(c.width / sw, c.height / sh);
                    var dw = sw * scale;
                    var dh = sh * scale;
                    var dx = (c.width - dw) / 2;
                    var dy = Math.max(c.height - dh, Math.min(0, (c.height - dh) * 0.2));
                    ctx.drawImage(sourceImg, dx, dy, dw, dh);
                    return c.toDataURL('image/jpeg', 0.92);
                }
            }
        } catch (_) {}
        return activePhotoUrl;
    }

    function updateModalProgressUi(percent, label) {
        var pct = Math.max(0, Math.min(100, parseInt(percent || 0, 10) || 0));
        if (progressBarFill) progressBarFill.style.width = pct + '%';
        if (progressPctEl) progressPctEl.textContent = pct + '%';
        if (label && overlayTitleEl) overlayTitleEl.textContent = label;
    }

    function parseSafeJsonResponse(r, fallbackErr) {
        return r.text().then(function (txt) {
            var body = {};
            if (txt) {
                try { body = JSON.parse(txt); } catch (_) { body = {}; }
            }
            if (!r.ok) {
                var msg = (body && (body.error || body.message))
                    || (r.status === 413 ? 'Selected photo is too large. Please try a smaller photo.' : (fallbackErr + ' (HTTP ' + r.status + ').'));
                var err = new Error(msg);
                err.status = r.status;
                throw err;
            }
            return body;
        });
    }

    function pollJob(jobId, seq, signal) {
        var tries = 0;
        var transientErrors = 0;
        return new Promise(function (resolve, reject) {
            function tick() {
                activePollTimer = null;
                if (seq !== activeGenSeq || (signal && signal.aborted)) {
                    resolve(null);
                    return;
                }
                tries += 1;
                fetch('/api/heirloom/video-status/' + encodeURIComponent(jobId), {
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    signal: signal
                })
                .then(function (r) { return parseSafeJsonResponse(r, 'Status check failed'); })
                .then(function (res) {
                    transientErrors = 0;
                    if (seq !== activeGenSeq || (signal && signal.aborted)) {
                        resolve(null);
                        return;
                    }
                    if (res && typeof res.progress_percent === 'number') {
                        updateModalProgressUi(res.progress_percent, res.progress_label || 'Generating Living Video…');
                    }
                    if (res && res.status === 'completed') {
                        updateModalProgressUi(100, res.progress_label || 'Ready!');
                        resolve(res);
                        return;
                    }
                    if (res && res.status === 'failed') {
                        reject(new Error(res.error || 'Video generation failed.'));
                        return;
                    }
                    if (tries >= 60) {
                        reject(new Error('Timed out waiting for Living Motion video.'));
                        return;
                    }
                    activePollTimer = setTimeout(tick, 1500);
                })
                .catch(function (err) {
                    if (signal && signal.aborted) {
                        resolve(null);
                        return;
                    }
                    transientErrors += 1;
                    if (transientErrors <= 3 && tries < 60 && !(err && err.status >= 400 && err.status < 500)) {
                        activePollTimer = setTimeout(tick, 1800);
                        return;
                    }
                    reject(err);
                });
            }
            activePollTimer = setTimeout(tick, 1500);
        });
    }

    presetBtns.forEach(function (btn) {
        btn.addEventListener('click', function () {
            selectPreset(btn.getAttribute('data-lm-preset') || 'warm_smile');
        });
    });

    if (groupCheck) {
        groupCheck.addEventListener('change', function () {
            syncGroupActionUi(Boolean(groupCheck.checked));
        });
    }

    if (clearVoiceBtn) clearVoiceBtn.addEventListener('click', clearOwnVoice);

    if (audioInput) {
        audioInput.addEventListener('change', function (e) {
            var file = e.target && e.target.files && e.target.files[0];
            if (file) assignOwnVoice(file.name, file);
        });
    }

    if (recordBtn) {
        recordBtn.addEventListener('click', function () {
            if (recCountdownTimer) {
                stopRecordingOnly(true);
                return;
            }
            if (mediaRec && mediaRec.state === 'recording') {
                mediaRec._lmDiscarded = false;
                try { mediaRec.stop(); } catch (_) {}
                return;
            }
            if (isRequestingMic) return;
            if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function' || typeof MediaRecorder === 'undefined') {
                if (window.swalToast) window.swalToast('Microphone recording is unavailable in this browser.', 'error');
                return;
            }
            isRequestingMic = true;
            var myToken = ++recToken;
            navigator.mediaDevices.getUserMedia({
                audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true, channelCount: 1 }
            }).then(function (stream) {
                isRequestingMic = false;
                if (myToken !== recToken || !modalEl.classList.contains('show')) {
                    try { stream.getTracks().forEach(function (t) { t.stop(); }); } catch (_) {}
                    return;
                }
                mediaStream = stream;
                var startCapture = function () {
                    if (myToken !== recToken || !modalEl.classList.contains('show')) {
                        try { stream.getTracks().forEach(function (t) { t.stop(); }); } catch (_) {}
                        return;
                    }
                    if (recCountdownEl) recCountdownEl.classList.add('d-none');
                    recChunks = [];
                    recSec = 0;
                    var candidates = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg'];
                    var mime = typeof MediaRecorder.isTypeSupported === 'function'
                        ? (candidates.find(function (m) { return MediaRecorder.isTypeSupported(m); }) || '')
                        : '';
                    var localRec = mime ? new MediaRecorder(stream, { mimeType: mime }) : new MediaRecorder(stream);
                    localRec._lmDiscarded = false;
                    mediaRec = localRec;
                    localRec.ondataavailable = function (ev) {
                        if (ev.data && ev.data.size > 0) recChunks.push(ev.data);
                    };
                    localRec.onstop = function () {
                        stopMicMeter();
                        var capturedMime = localRec.mimeType || mime || 'audio/webm';
                        if (recTimer) {
                            clearInterval(recTimer);
                            recTimer = null;
                        }
                        if (mediaStream) {
                            try { mediaStream.getTracks().forEach(function (t) { t.stop(); }); } catch (_) {}
                            mediaStream = null;
                        }
                        mediaRec = null;
                        var durSec = Math.max(1, recSec);
                        if (localRec._lmDiscarded || myToken !== recToken) {
                            recChunks = [];
                            if (recordBtn) recordBtn.textContent = ownVoiceBase64 ? '🎙️ Re-Record Voice' : '🎙️ Record My Voice';
                            return;
                        }
                        var blob = new Blob(recChunks, { type: capturedMime });
                        recChunks = [];
                        if (blob.size > 0) assignOwnVoice('Recorded voice • ' + durSec + 's', blob);
                    };
                    localRec.start(250);
                    startMicMeter(stream);
                    recordBtn.textContent = '⏹️ Stop (0:00 / 0:30)';
                    recTimer = setInterval(function () {
                        recSec += 1;
                        var secTxt = recSec < 10 ? ('0' + recSec) : String(recSec);
                        recordBtn.textContent = '⏹️ Stop (0:' + secTxt + ' / 0:30)';
                        if (recSec >= 30 && mediaRec && mediaRec.state === 'recording') {
                            mediaRec._lmDiscarded = false;
                            try { mediaRec.stop(); } catch (_) {}
                        }
                    }, 1000);
                };

                var countLeft = 3;
                if (recCountdownEl) {
                    recCountdownEl.textContent = 'Get ready: ' + countLeft + '…';
                    recCountdownEl.classList.remove('d-none');
                }
                recordBtn.textContent = '⏳ Starting (' + countLeft + ')… (Cancel)';
                recCountdownTimer = setInterval(function () {
                    countLeft -= 1;
                    if (myToken !== recToken || !modalEl.classList.contains('show')) {
                        stopRecordingOnly(true);
                        return;
                    }
                    if (countLeft <= 0) {
                        clearInterval(recCountdownTimer);
                        recCountdownTimer = null;
                        startCapture();
                    } else {
                        if (recCountdownEl) recCountdownEl.textContent = 'Get ready: ' + countLeft + '…';
                        recordBtn.textContent = '⏳ Starting (' + countLeft + ')… (Cancel)';
                    }
                }, 380);
            }).catch(function () {
                isRequestingMic = false;
                stopMicMeter();
                if (window.swalToast) window.swalToast('Microphone permission is required to record your voice.', 'error');
            });
        });
    }

    function computeModalFingerprint(chosenFormat) {
        var isGroup = Boolean((groupCheck && groupCheck.checked) || isGroupPresetKey(activePreset));
        return [
            activePhotoUrl,
            activePreset,
            isGroup ? 'g1' : 'g0',
            chosenFormat,
            tributeInput ? tributeInput.value.trim() : '',
            String(ownVoiceBase64.length),
            musicBedSelect ? musicBedSelect.value : 'none',
            restoreCheck && restoreCheck.checked ? 'r1' : 'r0',
            !burnCaptionsCheck || burnCaptionsCheck.checked ? 'b1' : 'b0',
            !cinemaZoomCheck || cinemaZoomCheck.checked ? 'c1' : 'c0'
        ].join('|');
    }

    function runModalGeneration(overrideFormat) {
        if (isGenerating || !activePhotoUrl) return Promise.resolve(null);
        cancelPendingGeneration();
        var mySeq = activeGenSeq;
        var ctrl = typeof AbortController !== 'undefined' ? new AbortController() : null;
        activeAbortCtrl = ctrl;
        isGenerating = true;
        if (generateBtn) {
            generateBtn.disabled = true;
            if (window.ScoreTenantSpinner) window.ScoreTenantSpinner.start(generateBtn);
        }
        if (waStoryBtn) waStoryBtn.disabled = true;
        updateModalProgressUi(10, 'Generating Living Video…');
        if (overlaySubEl) {
            overlaySubEl.textContent = 'Creating natural motion frames & studio audio';
        }
        stopPlaybackOnly();
        var chosenFormat = overrideFormat || (formatSelect ? formatSelect.value : 'portrait');
        var isGroup = Boolean((groupCheck && groupCheck.checked) || isGroupPresetKey(activePreset));
        var reqFingerprint = computeModalFingerprint(chosenFormat);
        if (overlayEl) overlayEl.classList.remove('d-none');
        if (stageWrapEl && typeof stageWrapEl.scrollIntoView === 'function') {
            try {
                stageWrapEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            } catch (_) {
                stageWrapEl.scrollIntoView(true);
            }
        }
        if (statusText) {
            statusText.textContent = chosenFormat === 'story_9_16'
                ? 'Compiling 9:16 WhatsApp Story MP4…'
                : (isGroup ? 'Animating subtle group micro-expressions & camera push-in…' : 'Generating neural motion frames & MP4 video…');
        }

        var token = getCsrfToken();
        var modalFaceBoxPromise = window.AtgLivingMotionEngine
            && typeof window.AtgLivingMotionEngine.detectFaceBoxesFromImage === 'function'
            ? Promise.race([
                window.AtgLivingMotionEngine.detectFaceBoxesFromImage(sourceImg && sourceImg.src ? sourceImg : activePhotoUrl, 10),
                new Promise(function (resolve) { setTimeout(function () { resolve([]); }, 4000); })
            ]).catch(function () { return []; })
            : Promise.resolve([]);

        return modalFaceBoxPromise.then(function (faceBoxes) {
            var cleanModalFaces = Array.isArray(faceBoxes) ? faceBoxes : [];
            var detectedFacesJson = (window.AtgLivingMotionEngine && typeof window.AtgLivingMotionEngine.formatDetectedFacesJson === 'function')
                ? window.AtgLivingMotionEngine.formatDetectedFacesJson(cleanModalFaces)
                : JSON.stringify(cleanModalFaces.map(function (b) {
                    return {
                        x: Number(b.x || 0),
                        y: Number(b.y || 0),
                        width: Number(b.width !== undefined ? b.width : (b.w || 0)),
                        height: Number(b.height !== undefined ? b.height : (b.h || 0))
                    };
                }));
            return fetch('/api/heirloom/generate-video', {
                method: 'POST',
                credentials: 'same-origin',
                signal: ctrl ? ctrl.signal : undefined,
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': token,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    token: token,
                    csrf_token: token,
                    image_source: getNormalisedPayload(isGroup),
                    motion_preset: activePreset,
                    group_photo: isGroup,
                    face_boxes: cleanModalFaces,
                    detected_faces_json: detectedFacesJson,
                    output_format: chosenFormat,
                    tribute_text: tributeInput ? tributeInput.value.trim() : '',
                    audio_base64: ownVoiceBase64,
                    music_bed: musicBedSelect ? musicBedSelect.value : 'none',
                    restore_vintage: Boolean(restoreCheck && restoreCheck.checked),
                    burn_captions: !burnCaptionsCheck || Boolean(burnCaptionsCheck.checked),
                    cinematic_polish: !cinemaZoomCheck || Boolean(cinemaZoomCheck.checked)
                })
            });
        })
        .then(function (r) { return parseSafeJsonResponse(r, 'Unable to generate Living Motion video'); })
        .then(function (res) {
            if (mySeq !== activeGenSeq || (ctrl && ctrl.signal.aborted)) return null;
            if (!res || res.success === false) {
                throw new Error((res && (res.error || res.message)) || 'Unable to generate Living Motion video.');
            }
            if (res.status === 'processing' && res.job_id) {
                return pollJob(res.job_id, mySeq, ctrl ? ctrl.signal : undefined);
            }
            return res;
        })
        .then(function (res) {
            if (!res || mySeq !== activeGenSeq || (ctrl && ctrl.signal.aborted) || !modalEl.classList.contains('show')) {
                return null;
            }
            if (!res.video_url) {
                throw new Error('Video generation returned no playable MP4.');
            }
            activeVideoResult = res;
            activeVideoFingerprint = reqFingerprint;
            if (sourceImg) sourceImg.classList.add('d-none');
            if (videoPlayer) {
                var modalHasAudio = Boolean(res.audio_url || res.has_audio);
                if (unmuteBtn) unmuteBtn.classList.add('d-none');
                videoPlayer.src = res.video_url;
                if (res.poster_url) videoPlayer.poster = res.poster_url;
                videoPlayer.classList.remove('d-none');
                if (window.AtgLivingMotionShare && typeof window.AtgLivingMotionShare.autoplayVideo === 'function') {
                    window.AtgLivingMotionShare.autoplayVideo(videoPlayer, modalHasAudio, function (mutedFallback) {
                        if (unmuteBtn) unmuteBtn.classList.toggle('d-none', !mutedFallback);
                    });
                } else {
                    videoPlayer.loop = !modalHasAudio;
                    videoPlayer.muted = !modalHasAudio;
                    videoPlayer.playsInline = true;
                    videoPlayer.play().catch(function () {
                        videoPlayer.muted = true;
                        if (unmuteBtn && modalHasAudio) unmuteBtn.classList.remove('d-none');
                        videoPlayer.play().catch(function () {});
                    });
                }
            }
            var dlName = 'living-motion-' + (chosenFormat === 'story_9_16' ? 'story-9x16-' : '') + activePreset + '.mp4';
            var dlProxyUrl = (window.AtgLivingMotionShare && typeof window.AtgLivingMotionShare.buildDownloadUrl === 'function')
                ? window.AtgLivingMotionShare.buildDownloadUrl(res.video_url, dlName, false)
                : ('/api/heirloom/download-video?url=' + encodeURIComponent(res.video_url) + '&filename=' + encodeURIComponent(dlName));
            if (downloadBtn) {
                downloadBtn.href = dlProxyUrl;
                downloadBtn.download = dlName;
                downloadBtn.classList.remove('d-none');
            }
            cachedModalShareFile = null;
            if (window.AtgLivingMotionShare && typeof window.AtgLivingMotionShare.prefetchVideoFile === 'function') {
                window.AtgLivingMotionShare.prefetchVideoFile(res.video_url, dlName).then(function (f) {
                    cachedModalShareFile = f;
                }).catch(function () {});
            } else {
                var inlineProxy = '/api/heirloom/download-video?url=' + encodeURIComponent(res.video_url) + '&filename=' + encodeURIComponent(dlName) + '&inline=1';
                fetch(inlineProxy, { credentials: 'same-origin' }).then(function (r) { return r.ok ? r.blob() : null; }).then(function (b) {
                    if (b) cachedModalShareFile = new File([b], dlName, { type: 'video/mp4' });
                }).catch(function () {});
            }
            if (nativeShareBtn) nativeShareBtn.classList.remove('d-none');
            if (shareFeedBtn) shareFeedBtn.classList.remove('d-none');
            if (setProfileVideoBtn && canSetProfileVideo) setProfileVideoBtn.classList.remove('d-none');
            if (statusText) {
                var fastNote = res.keyframes_reused ? ' ⚡ Fast re-take (reused facial frames)' : '';
                statusText.textContent = '✅ Living Motion video ready (' + (res.provider_label || 'ATG Neural Motion') + ')' + fastNote + '!';
            }
            return res;
        })
        .catch(function (err) {
            if (mySeq !== activeGenSeq || (err && err.name === 'AbortError')) return null;
            var msg = (err && err.message) || 'Could not generate Living Motion video.';
            if (statusText) statusText.textContent = msg;
            if (window.swalToast) window.swalToast(msg, 'error');
            return null;
        })
        .finally(function () {
            if (mySeq !== activeGenSeq) return;
            isGenerating = false;
            if (generateBtn) {
                generateBtn.disabled = false;
                if (window.ScoreTenantSpinner) window.ScoreTenantSpinner.stop(generateBtn);
            }
            if (waStoryBtn) waStoryBtn.disabled = false;
            if (overlayEl) overlayEl.classList.add('d-none');
        });
    }

    function shareOrDownloadStoryFile(videoUrl, filename, caption) {
        var dlFallback = function (blobOrUrl) {
            var href = typeof blobOrUrl === 'string'
                ? ('/api/heirloom/download-video?url=' + encodeURIComponent(blobOrUrl) + '&filename=' + encodeURIComponent(filename))
                : URL.createObjectURL(blobOrUrl);
            var a = document.createElement('a');
            a.href = href;
            a.download = filename;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            if (typeof blobOrUrl !== 'string') {
                setTimeout(function () { URL.revokeObjectURL(href); }, 4000);
            }
            if (window.swalToast) {
                window.swalToast('9:16 WhatsApp Story MP4 downloaded — open WhatsApp Status or Chat and attach the saved video.', 'success');
            }
        };
        var inlineProxy = '/api/heirloom/download-video?url=' + encodeURIComponent(videoUrl) + '&filename=' + encodeURIComponent(filename) + '&inline=1';
        return fetch(inlineProxy, { credentials: 'same-origin' })
            .then(function (r) { return r.blob(); })
            .then(function (blob) {
                var f = new File([blob], filename, { type: 'video/mp4' });
                if (navigator.share && navigator.canShare && navigator.canShare({ files: [f] })) {
                    return navigator.share({ files: [f], title: 'Family Living Motion Story', text: caption }).catch(function (err) {
                        if (!err || err.name !== 'AbortError') dlFallback(blob);
                    });
                }
                dlFallback(blob);
            })
            .catch(function () { dlFallback(videoUrl); });
    }

    if (generateBtn) {
        generateBtn.addEventListener('click', function () {
            runModalGeneration();
        });
    }

    if (waStoryBtn) {
        waStoryBtn.addEventListener('click', function () {
            if (!activePhotoUrl || isGenerating) return;
            waStoryBtn.disabled = true;
            if (window.ScoreTenantSpinner) window.ScoreTenantSpinner.start(waStoryBtn);
            if (formatSelect) formatSelect.value = 'story_9_16';
            var wantedFp = computeModalFingerprint('story_9_16');
            var promise = (activeVideoResult && activeVideoResult.video_url && activeVideoResult.output_format === 'story_9_16' && activeVideoFingerprint === wantedFp)
                ? Promise.resolve(activeVideoResult)
                : runModalGeneration('story_9_16');
            promise.then(function (res) {
                if (!res || !res.video_url) return;
                var cap = (tributeInput && tributeInput.value.trim()) || activeCaption || 'Family Living Motion Story';
                return shareOrDownloadStoryFile(res.video_url, 'family-story-9x16-' + activePreset + '.mp4', cap);
            }).finally(function () {
                waStoryBtn.disabled = false;
                if (window.ScoreTenantSpinner) window.ScoreTenantSpinner.stop(waStoryBtn);
            });
        });
    }

    if (unmuteBtn && videoPlayer) {
        unmuteBtn.addEventListener('click', function () {
            videoPlayer.muted = false;
            videoPlayer.play().catch(function () {});
            unmuteBtn.classList.add('d-none');
        });
    }

    if (nativeShareBtn) {
        nativeShareBtn.addEventListener('click', function () {
            if (!activeVideoResult || !activeVideoResult.video_url) return;
            var cap = (tributeInput && tributeInput.value.trim()) || activeCaption || 'myfamilyplatform.com';
            var fmtPrefix = (activeVideoResult.output_format === 'story_9_16') ? 'story-9x16-' : '';
            var fname = 'living-motion-' + fmtPrefix + activePreset + '.mp4';
            if (cachedModalShareFile && navigator.share && navigator.canShare && navigator.canShare({ files: [cachedModalShareFile] })) {
                navigator.share({ files: [cachedModalShareFile], title: 'Family Living Motion Video', text: cap }).catch(function (err) {
                    if (!err || err.name !== 'AbortError') shareOrDownloadStoryFile(activeVideoResult.video_url, fname, cap);
                });
                return;
            }
            if (window.AtgLivingMotionShare && typeof window.AtgLivingMotionShare.shareVideoFile === 'function') {
                window.AtgLivingMotionShare.shareVideoFile(activeVideoResult.video_url, {
                    filename: fname,
                    title: 'Family Living Motion Video',
                    caption: cap
                });
                return;
            }
            shareOrDownloadStoryFile(activeVideoResult.video_url, fname, cap);
        });
    }

    if (shareFeedBtn) {
        shareFeedBtn.addEventListener('click', function () {
            if (!activeVideoResult || !activeVideoResult.video_url) return;
            shareFeedBtn.disabled = true;
            if (window.ScoreTenantSpinner) window.ScoreTenantSpinner.start(shareFeedBtn);

            var token = getCsrfToken();
            var typedTribute = tributeInput ? tributeInput.value.trim() : '';
            var caption = typedTribute
                ? '🎬 "' + typedTribute + '" — Living Motion Gallery Video ✨'
                : (activeCaption
                    ? '🎬 Living Motion: ' + activeCaption + ' (' + (activeVideoResult.label || 'Warm Smile') + ') ✨'
                    : '🎬 Shared a Living Motion gallery video (' + (activeVideoResult.label || 'Warm Smile') + ') ✨');

            fetch('/api/heirloom/publish-to-feed', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': token,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    token: token,
                    csrf_token: token,
                    video_url: activeVideoResult.video_url,
                    caption: caption,
                    mode_label: activeVideoResult.label || 'Living Motion Video'
                })
            })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res || res.success === false) {
                    throw new Error((res && (res.error || res.message)) || 'Unable to post video to feed.');
                }
                if (window.swalToast) window.swalToast('Living Motion video posted to your Family Feed!', 'success');
                if (statusText) statusText.textContent = '✅ Posted to your Family Feed!';
            })
            .catch(function (err) {
                var msg = (err && err.message) || 'Could not post video to feed.';
                if (window.swalToast) window.swalToast(msg, 'error');
            })
            .finally(function () {
                shareFeedBtn.disabled = false;
                if (window.ScoreTenantSpinner) window.ScoreTenantSpinner.stop(shareFeedBtn);
            });
        });
    }

    function applyLivingAvatarVideoToDom(videoUrl, posterUrl) {
        if (!videoUrl) return;
        var pairs = [
            { vidId: 'leftColProfileLivingVideo', imgId: 'leftColProfileAvatar', border: '4px solid #f59e0b' },
            { vidId: 'seeProfileLivingVideo', imgSelector: '.profile-avatar-wrapper img.profile-avatar', border: '3px solid #f59e0b' }
        ];
        pairs.forEach(function (cfg) {
            var existingVid = document.getElementById(cfg.vidId);
            var imgEl = cfg.imgId ? document.getElementById(cfg.imgId) : document.querySelector(cfg.imgSelector);
            if (!existingVid && imgEl && imgEl.parentElement) {
                var v = document.createElement('video');
                v.id = cfg.vidId;
                v.className = imgEl.className;
                v.autoplay = true;
                v.muted = true;
                v.loop = true;
                v.playsInline = true;
                v.setAttribute('playsinline', '');
                v.setAttribute('webkit-playsinline', '');
                v.setAttribute('preload', 'auto');
                v.style.cssText = 'object-fit: cover; background: #0f172a; border: ' + cfg.border + '; display: block;';
                if (imgEl.id === 'leftColProfileAvatar') {
                    v.style.width = '105px';
                    v.style.height = '105px';
                    v.style.borderRadius = '50%';
                    v.style.margin = '0 auto';
                }
                imgEl.parentElement.insertBefore(v, imgEl);
                existingVid = v;
            }
            if (existingVid) {
                existingVid.src = videoUrl;
                if (posterUrl) existingVid.poster = posterUrl;
                existingVid.style.display = 'block';
                if (typeof existingVid.play === 'function') existingVid.play().catch(function () {});
            }
            if (imgEl) imgEl.style.display = 'none';
        });
    }

    if (setProfileVideoBtn) {
        setProfileVideoBtn.addEventListener('click', function () {
            if (!activeVideoResult || !activeVideoResult.video_url) return;
            setProfileVideoBtn.disabled = true;
            if (window.ScoreTenantSpinner) window.ScoreTenantSpinner.start(setProfileVideoBtn);

            var token = getCsrfToken();
            fetch('/api/heirloom/set-profile-video', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': token,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    token: token,
                    csrf_token: token,
                    video_url: activeVideoResult.video_url,
                    poster_url: activeVideoResult.poster_url || '',
                    motion_preset: activePreset
                })
            })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res || res.success === false) {
                    throw new Error((res && (res.error || res.message)) || 'Unable to set Living Profile Picture.');
                }
                applyLivingAvatarVideoToDom(res.living_avatar_url || activeVideoResult.video_url, res.poster_url || activeVideoResult.poster_url || '');
                if (window.swalToast) window.swalToast('Your Living Motion profile picture is now live!', 'success');
                if (statusText) statusText.textContent = '✅ Saved as your Living Profile Picture!';
            })
            .catch(function (err) {
                var msg = (err && err.message) || 'Could not update your Living Profile Picture.';
                if (window.swalToast) window.swalToast(msg, 'error');
            })
            .finally(function () {
                setProfileVideoBtn.disabled = false;
                if (window.ScoreTenantSpinner) window.ScoreTenantSpinner.stop(setProfileVideoBtn);
            });
        });
    }

    modalEl.addEventListener('hidden.bs.modal', function () {
        cancelPendingGeneration();
        stopPlaybackOnly();
        stopRecordingOnly(true);
    });

    window.openLivingMotionPhotoModal = function (photoUrl, caption, opts) {
        resetStageForNewPhoto(photoUrl, caption, opts);
        if (window.bootstrap && window.bootstrap.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    };
})();
</script>
