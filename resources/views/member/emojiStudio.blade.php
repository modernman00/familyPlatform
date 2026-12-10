@extends('layouts.profileBase')

@section('title', 'LIVING AVATAR & EMOJI STUDIO')

@push('styles')
<link rel="stylesheet" href="/public/css/atg-emoji.css?v={{ time() }}">
<link rel="stylesheet" href="/public/css/studio-pip.css?v={{ assetVersion('css/studio-pip.css') }}">
<style>
#atgLivingMotionVideoBar select.form-select {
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
#atgLivingMotionVideoBar select.form-select::picker-icon {
    display: none !important;
}
#atgLivingMotionVideoBar input.form-control,
#atgLivingMotionVideoBar input.form-control::placeholder {
    text-transform: none !important;
}
#atgLivingVideoStatusMsg:not(:empty) {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 10px 12px;
    border-radius: 10px;
    border: 1px solid #f59e0b;
    background: #0f172a;
    color: #fef3c7 !important;
    font-weight: 600;
    scroll-margin-top: 90px;
}
#atgLivingVideoResultWrap {
    scroll-margin-top: 90px;
    scroll-margin-bottom: 110px;
    background: #020617;
    border: 1.5px solid #f59e0b;
    border-radius: 14px;
    padding: 10px;
}
#atgPhotoCompareStage {
    background: #141210;
    aspect-ratio: 8 / 9;
}
#atgPhotoCompareStage #atgPhotoLivingCanvas,
#atgPhotoCompareStage #atgPhotoBeforeCanvas {
    width: 100%;
    height: 100%;
    object-fit: contain;
    display: block;
}
.atg-group-action-bar[hidden] {
    display: none !important;
}
.atg-group-action-bar {
    padding: 10px 12px;
    border-radius: 14px;
    background: #fffbeb;
    border: 1px solid #fcd34d;
}
.atg-group-action-label {
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: #92400e;
}
.atg-group-action-pill {
    min-height: 44px;
    min-width: 44px;
    padding: 8px 14px;
    border-radius: 999px;
    border: 1.5px solid #cbd5e1;
    background: #ffffff;
    color: #0f172a;
    font-weight: 700;
    font-size: 13px;
    white-space: nowrap;
    flex-shrink: 0;
    cursor: pointer;
    transition: all 0.16s ease;
}
.atg-group-action-pill:hover {
    border-color: #d97706;
    background: #fef3c7;
}
.atg-group-action-pill.is-active {
    background: #b45309;
    border-color: #b45309;
    color: #ffffff;
}
body.dark-mode .atg-group-action-bar,
body.dark-theme .atg-group-action-bar,
[data-bs-theme="dark"] .atg-group-action-bar,
html.dark .atg-group-action-bar,
html.dark-mode .atg-group-action-bar {
    background: rgba(180, 83, 9, 0.16) !important;
    border-color: rgba(245, 158, 11, 0.4) !important;
}
body.dark-mode .atg-group-action-label,
body.dark-theme .atg-group-action-label,
[data-bs-theme="dark"] .atg-group-action-label,
html.dark .atg-group-action-label,
html.dark-mode .atg-group-action-label {
    color: #fde68a !important;
}
body.dark-mode .atg-group-action-pill,
body.dark-theme .atg-group-action-pill,
[data-bs-theme="dark"] .atg-group-action-pill,
html.dark .atg-group-action-pill,
html.dark-mode .atg-group-action-pill {
    background: #1e293b !important;
    border-color: rgba(255, 255, 255, 0.18) !important;
    color: #f8fafc !important;
}
body.dark-mode .atg-group-action-pill.is-active,
body.dark-theme .atg-group-action-pill.is-active,
[data-bs-theme="dark"] .atg-group-action-pill.is-active,
html.dark .atg-group-action-pill.is-active,
html.dark-mode .atg-group-action-pill.is-active {
    background: #d97706 !important;
    border-color: #f59e0b !important;
    color: #ffffff !important;
}
</style>
@endpush

@section('content')
<div class="atg-studio-wrapper" x-data="livingPhotoPip()" x-init="initLivingPhotoPip()">
    @include('csrf')
    @include('component.submitSpinner')
    @include('member.creativeStudioTabs', ['creativeTab' => 'avatar'])

    <!-- Header & Hero -->
    <div class="atg-studio-header">
        <span class="atg-studio-badge">ATG Sovereign R&amp;D Engine</span>
        <h1 class="atg-studio-title mt-2">
            <span>✨ Living Avatar &amp; Emoji Studio</span>
        </h1>
        <p class="atg-studio-subtitle">
            Build an avatar that truly looks like you — every complexion, hair texture, headwear and feature — then watch it follow your gaze, react to your taps and talk when you talk.
        </p>
    </div>

    <!-- Main Studio Grid -->
    <div class="atg-studio-grid">

        <!-- Left Column: Live Motion Stage -->
        <div class="atg-preview-stage">
            <div class="atg-stage-sticky">
                @if (!empty($hasProfilePhoto))
                    <div class="atg-look-switch" role="radiogroup" aria-label="Build my avatar from">
                        <button type="button" class="atg-look-btn" role="radio" data-look="photo" aria-checked="true">📸 My photo</button>
                        <button type="button" class="atg-look-btn" role="radio" data-look="avatar" aria-checked="false">🎨 Cartoon</button>
                    </div>
                @endif
                <div class="atg-canvas-viewport" id="atgAvatarViewport"
                     data-traits='@json($initialTraits)'
                     tabindex="0" role="button"
                     aria-label="Your live avatar. Tap to make it react; drag to rotate."
                     title="Tap to react · drag to rotate">
                    {!! $initialSvg !!}
                    @if (!empty($hasProfilePhoto))
                        {{-- ATG 60fps Living Canvas Stage (LivingHeirloomAnimator + Spring Physics + Particles) --}}
                        <canvas id="atgPhotoLivingStage" class="atg-photo-living-stage" width="512" height="512"
                                aria-label="Your animated living photo avatar" hidden></canvas>
                        {{-- Fallback SVG sticker if Canvas/JS is unavailable. --}}
                        <img id="atgPhotoStickerStage" class="atg-photo-sticker-stage" alt="Your photo avatar" hidden
                             data-base="/api/emoji/avatar-sticker/{{ rawurlencode((string)$stickerUserId) }}/"
                             data-photo-url="{{ $stickerPhotoUrl ?? '' }}"
                             data-face-known="{{ !empty($stickerFaceKnown) ? '1' : '0' }}"
                             src="data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==">
                    @endif
                    <div class="atg-react-layer" aria-hidden="true"></div>
                </div>

                <p class="atg-stage-hint" id="atgStageHint">
                    👀 It follows your cursor · tap it to react
                </p>

                <div class="atg-reaction-bar" role="group" aria-label="Avatar reactions">
                    <button type="button" class="atg-react-btn" data-reaction="hello" aria-label="Wave hello">👋</button>
                    <button type="button" class="atg-react-btn" data-reaction="laugh" aria-label="Laugh">😂</button>
                    <button type="button" class="atg-react-btn" data-reaction="wow" aria-label="Wow">😮</button>
                    <button type="button" class="atg-react-btn" data-reaction="love" aria-label="Love">❤️</button>
                    <button type="button" class="atg-react-btn" data-reaction="nod" aria-label="Nod yes">🙆</button>
                    <button type="button" class="atg-react-btn" data-reaction="dance" aria-label="Dance">💃</button>
                    <button type="button" class="atg-react-btn" data-reaction="point" aria-label="Point at you">🫵</button>
                    <button type="button" class="atg-react-btn" data-reaction="clap" aria-label="Clap">👏</button>
                </div>

                @if (!empty($hasProfilePhoto))
                    <div class="atg-photo-pills-row atg-photo-only" role="group" aria-label="Challenge frames">
                        <button type="button" class="atg-photo-pill" data-photo-frame="none" aria-pressed="true">Clean</button>
                        <button type="button" class="atg-photo-pill" data-photo-frame="birthday" aria-pressed="false">🥂 Birthday</button>
                        <button type="button" class="atg-photo-pill" data-photo-frame="sunday" aria-pressed="false">💃 Groove</button>
                        <button type="button" class="atg-photo-pill" data-photo-frame="proud" aria-pressed="false">👏 Proud</button>
                        <button type="button" class="atg-photo-pill" data-photo-frame="surprise" aria-pressed="false">😮 News</button>
                    </div>
                    <div class="atg-photo-pills-row atg-photo-only" role="group" aria-label="Aura packs">
                        <button type="button" class="atg-photo-pill" data-photo-pack="classic" aria-pressed="true">✨ Gold</button>
                        <button type="button" class="atg-photo-pill" data-photo-pack="royal_crown" aria-pressed="false" data-locked="true" title="Try 3 reactions or share to unlock">👑 Crown</button>
                        <button type="button" class="atg-photo-pill" data-photo-pack="fireworks" aria-pressed="false" data-locked="true" title="Try 5 reactions or download to unlock">🎆 Fireworks</button>
                        <button type="button" class="atg-photo-pill" data-photo-pack="kente_prism" aria-pressed="false" data-locked="true" title="Try all 8 reactions to unlock">🌈 Prism</button>
                    </div>
                @endif
            </div>

            <div class="atg-motion-controls">
                @if (!empty($hasProfilePhoto))
                    <button type="button" id="atgPhotoVoiceBtn" class="atg-motion-toggle atg-photo-only" aria-pressed="false">
                        <span class="atg-motion-icon">🎤</span>
                        <span><strong>Talk &amp; sing mode</strong><small>Real mouth &amp; jaw mesh moves to your voice · audio stays on your device</small></span>
                    </button>
                    <div class="atg-photo-pills-row atg-photo-only" role="group" aria-label="Synchronised duet mode">
                        <label class="atg-photo-pill" for="atgDuetPhotoInput" style="display:inline-flex;align-items:center;gap:6px;">
                            <span>🤝 Merge 2nd photo (Sync Duet)</span>
                            <input type="file" id="atgDuetPhotoInput" accept="image/png,image/jpeg,image/webp" hidden>
                        </label>
                        <button type="button" id="atgDuetClearBtn" class="atg-photo-pill" hidden>✕ Solo view</button>
                    </div>
                @endif
                <button type="button" id="atgTalkBtn" class="atg-motion-toggle atg-cartoon-only" aria-pressed="false">
                    <span class="atg-motion-icon">🎙️</span>
                    <span><strong>Talk mode</strong><small>Lip-syncs to your voice · audio never leaves your device</small></span>
                </button>
                <button type="button" id="atgSensorBtn" class="atg-motion-toggle atg-cartoon-only" aria-pressed="false" hidden>
                    <span class="atg-motion-icon">📱</span>
                    <span><strong>Tilt &amp; shake</strong><small>Tilt to steer its gaze · shake for a laugh</small></span>
                </button>
                <label class="atg-living-toggle atg-cartoon-only">
                    <input type="checkbox" id="atgAnimatedSave" checked>
                    <span><strong>Living profile photo</strong><small>Blinks &amp; breathes wherever your photo shows</small></span>
                </label>
            </div>

            <div class="atg-preview-actions">
                <button type="button" id="atgSaveAvatarBtn" class="atg-btn-primary btn-spin-on-click atg-cartoon-only" data-spin="true" aria-label="Set as Profile Picture">
                    <span>✨ Set as Profile Picture</span>
                </button>
                <button type="button" id="atgRandomAvatarBtn" class="atg-btn-secondary atg-cartoon-only">
                    <span>🎲 Surprise Me</span>
                </button>
                <a id="atgUseInPostBtn" class="atg-btn-secondary text-decoration-none" href="/member/profilePage?compose_sticker=hello"
                   title="Post your saved avatar doing the last reaction you tried">
                    <span>📣 Use in a post</span>
                </a>
                @if (!empty($hasProfilePhoto))
                    <div class="atg-photo-export-row atg-photo-only">
                        <button type="button" id="atgDownloadPhotoAnimBtn" class="atg-btn-primary btn-spin-on-click" data-spin="true"
                                title="Download your animated living avatar as a video">
                            <span>⬇️ Video MP4</span>
                        </button>
                        <button type="button" id="atgDownloadPhotoGifBtn" class="atg-btn-secondary btn-spin-on-click" data-spin="true"
                                title="Download a looping animated GIF for WhatsApp, Messages &amp; social">
                            <span>🎞️ Loop GIF</span>
                        </button>
                        <button type="button" id="atgSharePhotoAnimBtn" class="atg-btn-secondary btn-spin-on-click" data-spin="true"
                                title="Share your animated living avatar to WhatsApp, Messages or social media">
                            <span>📤 Share</span>
                        </button>
                    </div>
                    <div class="atg-photo-pills-row atg-photo-only">
                        <select id="atgPhotoAspectSelect" class="form-select form-select-sm" style="max-width: 210px; min-height: 44px;" aria-label="Export aspect ratio">
                            <option value="1:1" selected>1:1 Square</option>
                            <option value="9:16">9:16 Story / Reels</option>
                            <option value="16:9">16:9 Widescreen</option>
                            <option value="4:5">4:5 Portrait</option>
                            <option value="3:4">3:4 Classic</option>
                            <option value="2:3">2:3 Tall</option>
                            <option value="3:2">3:2 Photo</option>
                            <option value="4:3">4:3 Standard</option>
                            <option value="5:4">5:4 Print</option>
                            <option value="9:21">9:21 Ultra Tall</option>
                            <option value="21:9">21:9 Cinema</option>
                        </select>
                    </div>
                @endif
            </div>
            <p class="atg-stage-note atg-cartoon-only">Tap a reaction above, then <em>Use in a post</em> — your avatar joins the post as a Me-sticker. Your profile photo stays as it is.</p>
            <p class="atg-stage-note atg-photo-only">This is your real profile photo. Tap a reaction above, then <em>Use in a post</em>: exactly this goes into your post.</p>
            @if (!empty($hasSavedLook))
                <p class="atg-stage-note">Loaded your current studio look.</p>
            @endif
        </div>

        <!-- Right Column: Trait Customisation & Kinship Catalog -->
        <div class="atg-controls-card">

            @php $defaultPhotoTab = !empty($hasProfilePhoto); @endphp
            <!-- Navigation Tabs (3D Tactile Mode Switcher) -->
            <div class="atg-tabs" role="tablist" aria-label="Emoji Studio modes">
                <button type="button" class="atg-tab-btn {{ !$defaultPhotoTab ? 'active' : '' }}" role="tab" data-atg-tab="avatar-tab" onclick="switchAtgTab('avatar-tab', this)" aria-selected="{{ !$defaultPhotoTab ? 'true' : 'false' }}">
                    <span class="atg-tab-icon3d" aria-hidden="true">
                        <svg viewBox="0 0 40 40" width="34" height="34" fill="none">
                            <defs>
                                <radialGradient id="atgTabAvBg" cx="35%" cy="28%" r="72%">
                                    <stop offset="0%" stop-color="#fde68a"/>
                                    <stop offset="55%" stop-color="#f59e0b"/>
                                    <stop offset="100%" stop-color="#b45309"/>
                                </radialGradient>
                                <linearGradient id="atgTabAvSkin" x1="0%" y1="0%" x2="0%" y2="100%">
                                    <stop offset="0%" stop-color="#fff7ed"/>
                                    <stop offset="100%" stop-color="#fed7aa"/>
                                </linearGradient>
                            </defs>
                            <circle cx="20" cy="20" r="18" fill="url(#atgTabAvBg)"/>
                            <ellipse cx="14" cy="11" rx="6" ry="3" fill="rgba(255,255,255,0.45)" transform="rotate(-20 14 11)"/>
                            <circle cx="20" cy="15.5" r="5.5" fill="url(#atgTabAvSkin)"/>
                            <path d="M10.5 31c1.2-5 5-7.5 9.5-7.5s8.3 2.5 9.5 7.5" fill="url(#atgTabAvSkin)"/>
                        </svg>
                    </span>
                    <span class="atg-tab-copy">
                        <span class="atg-tab-title">Build 3D Avatar</span>
                        <span class="atg-tab-sub">Customise face &amp; outfit</span>
                    </span>
                </button>
                <button type="button" class="atg-tab-btn {{ $defaultPhotoTab ? 'active' : '' }}" role="tab" data-atg-tab="photo-avatar-tab" onclick="switchAtgTab('photo-avatar-tab', this)" aria-selected="{{ $defaultPhotoTab ? 'true' : 'false' }}">
                    <span class="atg-tab-icon3d" aria-hidden="true">
                        <svg viewBox="0 0 40 40" width="34" height="34" fill="none">
                            <defs>
                                <linearGradient id="atgTabPhCard" x1="0%" y1="0%" x2="100%" y2="100%">
                                    <stop offset="0%" stop-color="#38bdf8"/>
                                    <stop offset="55%" stop-color="#2563eb"/>
                                    <stop offset="100%" stop-color="#1e3a8a"/>
                                </linearGradient>
                                <radialGradient id="atgTabPhSpark" cx="35%" cy="35%" r="70%">
                                    <stop offset="0%" stop-color="#fef08a"/>
                                    <stop offset="100%" stop-color="#f59e0b"/>
                                </radialGradient>
                            </defs>
                            <rect x="6" y="7" width="24" height="26" rx="6" transform="rotate(-6 18 20)" fill="url(#atgTabPhCard)" stroke="rgba(255,255,255,0.65)" stroke-width="1.5"/>
                            <circle cx="17.5" cy="17" r="4" fill="#e0f2fe"/>
                            <path d="M10.5 27.5c1.3-3.5 3.8-5.2 7-5.2s5.7 1.7 7 5.2" fill="#bae6fd"/>
                            <path d="M31 6l1.7 4.3L37 12l-4.3 1.7L31 18l-1.7-4.3L25 12l4.3-1.7L31 6z" fill="url(#atgTabPhSpark)"/>
                        </svg>
                    </span>
                    <span class="atg-tab-copy">
                        <span class="atg-tab-title">Photo to Avatar</span>
                        <span class="atg-tab-sub">Turn your photo into AI art</span>
                    </span>
                </button>
                <button type="button" class="atg-tab-btn" role="tab" data-atg-tab="catalog-tab" onclick="switchAtgTab('catalog-tab', this)" aria-selected="false">
                    <span class="atg-tab-icon3d" aria-hidden="true">
                        <svg viewBox="0 0 40 40" width="34" height="34" fill="none">
                            <defs>
                                <radialGradient id="atgTabEmOrb" cx="32%" cy="28%" r="72%">
                                    <stop offset="0%" stop-color="#fef08a"/>
                                    <stop offset="55%" stop-color="#fbbf24"/>
                                    <stop offset="100%" stop-color="#d97706"/>
                                </radialGradient>
                            </defs>
                            <circle cx="20" cy="20" r="17" fill="url(#atgTabEmOrb)"/>
                            <ellipse cx="14" cy="11" rx="5.5" ry="2.6" fill="rgba(255,255,255,0.55)" transform="rotate(-22 14 11)"/>
                            <circle cx="14.5" cy="18" r="2" fill="#451a03"/>
                            <circle cx="25.5" cy="18" r="2" fill="#451a03"/>
                            <path d="M13.5 23.5c1.6 3.2 4.1 4.5 6.5 4.5s4.9-1.3 6.5-4.5" stroke="#451a03" stroke-width="2.2" stroke-linecap="round"/>
                            <circle cx="33" cy="9" r="3" fill="#f43f5e" stroke="#ffffff" stroke-width="1.2"/>
                        </svg>
                    </span>
                    <span class="atg-tab-copy">
                        <span class="atg-tab-title">Living Emojis</span>
                        <span class="atg-tab-sub">Animated stickers for posts</span>
                    </span>
                </button>
                <button type="button" class="atg-tab-btn" role="tab" data-atg-tab="restore-photo-tab" onclick="switchAtgTab('restore-photo-tab', this)" aria-selected="false">
                    <span class="atg-tab-icon3d" aria-hidden="true">
                        <svg viewBox="0 0 40 40" width="34" height="34" fill="none">
                            <defs>
                                <linearGradient id="atgTabRsCard" x1="0%" y1="0%" x2="100%" y2="100%">
                                    <stop offset="0%" stop-color="#fde68a"/>
                                    <stop offset="55%" stop-color="#d97706"/>
                                    <stop offset="100%" stop-color="#78350f"/>
                                </linearGradient>
                            </defs>
                            <rect x="6" y="7" width="24" height="26" rx="6" fill="url(#atgTabRsCard)" stroke="rgba(255,255,255,0.75)" stroke-width="1.5"/>
                            <line x1="18" y1="7" x2="18" y2="33" stroke="#ffffff" stroke-width="1.5" stroke-dasharray="2.2 1.8"/>
                            <circle cx="14" cy="18" r="3" fill="#e2e8f0"/>
                            <path d="M10 27.5c1-2.8 2.4-4 4-4v4H10z" fill="#cbd5e1"/>
                            <circle cx="22" cy="18" r="3" fill="#fef3c7"/>
                            <path d="M22 23.5c1.8 0 3.2 1.2 4.2 4H22v-4z" fill="#fde68a"/>
                            <path d="M32 6l1.5 3.8L37 11.2l-3.5 1.4L32 16.5l-1.5-3.9-3.5-1.4 3.5-1.4L32 6z" fill="#fef08a"/>
                        </svg>
                    </span>
                    <span class="atg-tab-copy">
                        <span class="atg-tab-title">Restore Old Photo</span>
                        <span class="atg-tab-sub">Repair, colourise &amp; animate</span>
                    </span>
                </button>
            </div>

            <!-- TAB 1: Avatar Customiser -->
            <div id="avatar-tab" class="atg-tab-content" @if($defaultPhotoTab) style="display: none;" @endif>
                @php $avatarOptions = \App\services\AtgAvatarRenderer::options(); @endphp

                <div class="atg-section-chips" role="tablist" aria-label="Customiser sections">
                    @foreach (\App\services\AtgAvatarRenderer::SECTIONS as $sectionKey => $section)
                        <button type="button" class="atg-section-chip {{ $loop->first ? 'active' : '' }}"
                                data-atg-section="{{ $sectionKey }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">
                            {{ $section['label'] }}
                        </button>
                    @endforeach
                </div>

                @foreach (\App\services\AtgAvatarRenderer::SECTIONS as $sectionKey => $section)
                    <div class="atg-section-panel" data-atg-panel="{{ $sectionKey }}" @if (!$loop->first) hidden @endif>
                        @foreach ($section['traits'] as $traitKey => $traitLabel)
                            <div class="atg-trait-section">
                                <div class="atg-trait-label">
                                    <span>{{ $traitLabel }}</span>
                                </div>
                                <div class="atg-swatches-grid">
                                    @foreach ($avatarOptions[$traitKey] as $optKey => $opt)
                                        @php $sw = \App\services\AtgAvatarRenderer::swatch($traitKey, $optKey); @endphp
                                        <button type="button"
                                                class="atg-trait-pill {{ ($initialTraits[$traitKey] ?? '') === $optKey ? 'active' : '' }}"
                                                data-trait-group="{{ $traitKey }}"
                                                data-trait-value="{{ $optKey }}"
                                                aria-pressed="{{ ($initialTraits[$traitKey] ?? '') === $optKey ? 'true' : 'false' }}">
                                            @if ($sw)
                                                <span class="atg-color-dot" style="background: {{ $sw }};"></span>
                                            @endif
                                            <span>{{ $opt['label'] }}</span>
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endforeach
            </div>

            <!-- TAB 2: Photo-to-Living Avatar (OpenArt-Grade Hybrid Transformation Studio) -->
            <div id="photo-avatar-tab" class="atg-tab-content" @if(!$defaultPhotoTab) style="display: none;" @endif>
                @php
                    $studioAvatarStyles = $avatarStyles ?? \App\services\AtgPhotoAvatarEngine::getStylesForUi();
                @endphp
                <div class="atg-photo-studio-card">
                    <div class="atg-p2a-header">
                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                            <span class="atg-p2a-eyebrow">ATG Photo-to-Avatar Engine</span>
                            <span class="atg-p2a-engine-pill" id="atgAvatarEngineBadge">⚡ Instant GPU Styliser Ready</span>
                        </div>
                        <h3 class="atg-p2a-title">Transform Your Photo into a Stylised Living Avatar</h3>
                        <p class="atg-p2a-subtitle">
                            Upload a portrait, snap a webcam photo, or use your profile picture to redraw it into an identity-preserving illustrated, anime, 3D or oil-painted avatar — drag the Before / After slider to compare, then bring it to life.
                        </p>
                    </div>

                    <div class="atg-p2a-grid">
                        <!-- Left Stage Column: Before/After Split Comparison + 2.5D Living Motion Canvas -->
                        <div class="atg-p2a-stage-col">
                            <div class="atg-p2a-stage-card" id="atgPhotoStageCard">
                                <div class="spip-stage-bar">
                                    <span class="small fw-semibold" style="color: var(--atg-p2a-muted, #64748b);">Live Portrait Stage</span>
                                    <button type="button" class="spip-trigger" @click="togglePipPopout()" :aria-pressed="pipForced && !pipMinimised" title="Pop out preview while editing">
                                        <i class="bi bi-pip" aria-hidden="true"></i>
                                        <span x-text="(pipForced && !pipMinimised) ? 'Docked' : 'Pop out'"></span>
                                    </button>
                                </div>
                                <!-- Interactive Before/After Split Stage wrapping #atgPhotoLivingCanvas -->
                                <div class="atg-compare-stage is-comparing" id="atgPhotoCompareStage" style="--atg-split: 50%;">
                                    <canvas id="atgPhotoLivingCanvas" width="960" height="1080"
                                            data-profile-photo="{{ $currentProfilePhotoUrl ?? '/resources/images/profile/avatarM.png' }}"
                                            class="atg-living-after-canvas"
                                            title="Stylised avatar preview"
                                            aria-label="Interactive stylised avatar preview"></canvas>

                                    <div class="atg-compare-before-layer" id="atgCompareBeforeLayer" aria-hidden="true">
                                        <canvas id="atgPhotoBeforeCanvas" width="960" height="1080" class="atg-before-raw-canvas"></canvas>
                                    </div>

                                    <span class="atg-compare-badge atg-compare-badge--before" id="atgCompareBadgeBefore">BEFORE</span>
                                    <span class="atg-compare-badge atg-compare-badge--after" id="atgCompareBadgeAfter">AFTER</span>

                                    <div class="atg-compare-divider" id="atgCompareDivider">
                                        <button type="button" id="atgCompareHandle" class="atg-compare-handle"
                                                role="slider" aria-label="Drag to compare original photo and stylised avatar"
                                                aria-valuemin="0" aria-valuemax="100" aria-valuenow="50">
                                            <span aria-hidden="true">↔</span>
                                        </button>
                                    </div>

                                    <div class="atg-p2a-loading-overlay" id="atgTransformLoadingOverlay" hidden>
                                        <div class="atg-p2a-loading-spinner" aria-hidden="true"></div>
                                        <div class="atg-p2a-loading-text" id="atgTransformLoadingText">Redrawing your portrait...</div>
                                    </div>

                                    <div id="atgPhotoReactLayer" class="atg-react-layer" aria-hidden="true" style="pointer-events: none;"></div>
                                </div>

                                <div class="atg-p2a-status-line" id="atgPhotoCanvasStatus">
                                    Drag the ↔ slider to compare Before &amp; After · or use Photo-to-Video below
                                </div>

                                <!-- Inline Webcam Snapshot Panel (Hidden until Camera is clicked) -->
                                <div class="atg-camera-panel" id="atgCameraCapturePanel" hidden>
                                    <video id="atgCameraVideo" class="atg-camera-video" autoplay playsinline muted></video>
                                    <div class="d-flex flex-wrap justify-content-center gap-2 mt-2">
                                        <button type="button" id="atgCaptureSnapBtn" class="atg-btn-primary">
                                            <span>📸 Capture Portrait</span>
                                        </button>
                                        <button type="button" id="atgCancelCameraBtn" class="atg-btn-secondary">
                                            <span>✕ Cancel</span>
                                        </button>
                                    </div>
                                </div>

                                <!-- Upload / Camera / Current Profile Photo Bar -->
                                <div class="atg-p2a-upload-bar">
                                    <label for="atgPhotoUploadInput" class="atg-btn-primary atg-p2a-upload-btn" style="cursor: pointer; margin: 0;">
                                        <span>📷 Choose Photo</span>
                                    </label>
                                    <input type="file" id="atgPhotoUploadInput" accept="image/png,image/jpeg,image/webp" class="d-none">
                                    <button type="button" id="atgOpenCameraBtn" class="atg-btn-secondary atg-p2a-upload-btn">
                                        <span>📸 Camera</span>
                                    </button>
                                    <button type="button" id="atgUseCurrentProfilePhotoBtn"
                                            data-profile-photo="{{ $currentProfilePhotoUrl ?? '/resources/images/profile/avatarM.png' }}"
                                            class="atg-btn-secondary atg-p2a-upload-btn">
                                        <span>🖼️ Use Profile Photo</span>
                                    </button>
                                </div>
                                <div class="atg-p2a-drop-hint">
                                    Or drag and drop a JPEG, PNG or WEBP portrait onto this card
                                </div>

                                <div class="atg-p2a-panel mt-3 text-start" id="atgLivingMotionVideoBar">
                                    <div class="atg-p2a-panel-title mb-2">✨ Photo-to-Video (Smile, Wave, Gesture or Own Voice)</div>
                                    <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
                                        <select id="atgLivingVideoPresetSelect" class="form-select" style="flex: 1 1 160px; min-height: 44px;" aria-label="Choose photo-to-video motion">
                                            <option value="warm_smile" selected>😊 Warm Smile</option>
                                            <option value="wave_gesture">👋 Wave &amp; Gesture</option>
                                            <option value="joyful_laugh">😂 Joyful Laugh</option>
                                            <option value="loving_blessing">🙏 Gentle Nod</option>
                                            <option value="talk_tribute">🗣️ Speak Tribute</option>
                                            <option value="group_warm_smiles">😊 Group: Warm Smiles</option>
                                            <option value="group_joyful_laugh">😂 Group: Joyful Laugh</option>
                                            <option value="group_loving_gaze">💛 Group: Loving Gaze</option>
                                            <option value="group_lean_celebrate">🥂 Group: Lean In &amp; Celebrate</option>
                                            <option value="group_celebration">👨‍👩‍👧‍👦 Group Photo Alive</option>
                                            <option value="warm_embrace">🤗 Warm Lean-In</option>
                                            <option value="celebrate_kiss">😘 Send Love / Celebrate</option>
                                            <option value="loving_gaze">💛 Loving Gaze</option>
                                            <option value="vintage_heirloom">🕰️ Vintage Portrait</option>
                                        </select>
                                        <button type="button" id="atgGenerateLivingVideoBtn" class="atg-btn-primary btn-spin-on-click" data-spin="true" aria-label="Generate Living Video" style="min-height: 44px; min-width: 44px; white-space: nowrap; flex-shrink: 0; padding: 8px 16px;">
                                            <span>🎬 Generate Living Video</span>
                                        </button>
                                        <button type="button" id="atgLivingWaStoryBtn" class="btn btn-sm fw-bold rounded-pill px-3 btn-spin-on-click" data-spin="true" aria-label="Generate 9:16 WhatsApp Story" style="min-height: 44px; min-width: 44px; background: #15803d; color: #ffffff; border: 0; white-space: nowrap; flex-shrink: 0;">
                                            <span>📲 9:16 WhatsApp Story</span>
                                        </button>
                                        <button type="button" id="atgOpenRestorePhotoBtn" class="btn btn-sm fw-bold rounded-pill px-3 d-inline-flex align-items-center gap-1" style="min-height: 44px; min-width: 44px; background: #78350f; color: #ffffff; border: 1px solid #f59e0b; white-space: nowrap; flex-shrink: 0;" title="De-glare, repair scratches &amp; colourise vintage family photos with Before/After slider">
                                            <span>🕰️ Restore Old Photo</span>
                                        </button>
                                    </div>
                                    <div id="atgGroupActionPills" class="atg-group-action-bar mb-2" hidden>
                                        <div class="atg-group-action-label mb-1">Group Action (All Faces Staggered)</div>
                                        <div class="d-flex flex-wrap gap-2" role="radiogroup" aria-label="Group Photo action presets">
                                            <button type="button" class="atg-group-action-pill is-active" data-atg-group-preset="group_warm_smiles" role="radio" aria-checked="true" aria-pressed="true">😊 Warm Smiles</button>
                                            <button type="button" class="atg-group-action-pill" data-atg-group-preset="group_joyful_laugh" role="radio" aria-checked="false" aria-pressed="false">😂 Joyful Laugh</button>
                                            <button type="button" class="atg-group-action-pill" data-atg-group-preset="group_loving_gaze" role="radio" aria-checked="false" aria-pressed="false">💛 Loving Gaze</button>
                                            <button type="button" class="atg-group-action-pill" data-atg-group-preset="group_lean_celebrate" role="radio" aria-checked="false" aria-pressed="false">🥂 Lean In &amp; Celebrate</button>
                                        </div>
                                    </div>
                                    <div id="atgLivingVideoStatusMsg" class="small my-2" role="status" aria-live="polite"></div>
                                    <div id="atgLivingVideoResultWrap" class="my-2" hidden>
                                        <div class="d-flex align-items-center justify-content-between mb-2">
                                            <span class="badge rounded-pill" style="background: #b45309; color: #ffffff; font-size: 0.75rem; padding: 6px 10px;">🎬 Your Living Video is Ready</span>
                                        </div>
                                        <div class="position-relative">
                                            <video id="atgLivingVideoPlayer" class="w-100 rounded-3" controls autoplay muted loop playsinline webkit-playsinline preload="auto" style="background:#0f172a; max-height: 420px;"></video>
                                            <button type="button" id="atgLivingVideoUnmuteBtn" hidden class="btn btn-sm fw-bold rounded-pill px-3 position-absolute bottom-0 end-0 m-2" style="min-height: 44px; min-width: 44px; background: #0f172a; color: #fde68a; border: 1px solid #f59e0b; z-index: 5; white-space: nowrap;">
                                                🔇 Tap for Sound
                                            </button>
                                        </div>
                                        <div class="d-flex flex-wrap gap-2 mt-2">
                                            <button type="button" id="atgLivingVideoShareBtn" class="btn fw-bold d-inline-flex align-items-center justify-content-center gap-2" style="min-height: 44px; min-width: 44px; background: #0284c7; color: #ffffff; border: 0; border-radius: 10px; padding: 8px 16px; white-space: nowrap; flex-shrink: 0;" aria-label="Share Living Motion video">
                                                <i class="bi bi-share-fill" aria-hidden="true"></i>
                                                <span>Share</span>
                                            </button>
                                            <button type="button" id="atgLivingVideoFeedBtn" class="btn btn-success fw-bold d-inline-flex align-items-center justify-content-center gap-2" data-spin="true" aria-label="Share Living Video to Feed" style="min-height: 44px; min-width: 44px; border-radius: 10px; padding: 8px 14px; white-space: nowrap; flex-shrink: 0;">
                                                <span>📣 Share to Feed</span>
                                            </button>
                                            <button type="button" id="atgSetLivingAvatarBtn" class="btn fw-bold d-inline-flex align-items-center justify-content-center gap-2" data-spin="true" aria-label="Set as Living Profile" style="min-height: 44px; min-width: 44px; background: #78350f; color: #ffffff; border: 1px solid #f59e0b; border-radius: 10px; padding: 8px 14px; white-space: nowrap; flex-shrink: 0;">
                                                <span>✨ Set as Living Profile</span>
                                            </button>
                                            <a id="atgLivingVideoDownloadLink" class="atg-btn-secondary flex-grow-1 text-decoration-none d-inline-flex align-items-center justify-content-center gap-2" download="living-motion-video.mp4" style="min-height: 44px; white-space: nowrap;">
                                                <i class="bi bi-download" aria-hidden="true"></i>
                                                <span>Download MP4</span>
                                            </a>
                                            <button type="button" id="atgLivingVideoCloseBtn" class="atg-btn-secondary" style="min-height: 44px; min-width: 44px; white-space: nowrap;">
                                                <span>Hide Player</span>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
                                        <button type="button" id="atgLivingRecordVoiceBtn" class="btn btn-sm fw-bold rounded-pill px-3" style="min-height: 44px; min-width: 44px; background: #be123c; color: #ffffff; border: 0; white-space: nowrap; flex-shrink: 0;">
                                            🎙️ Record My Voice
                                        </button>
                                        <label for="atgLivingAudioInput" class="btn btn-sm btn-outline-secondary rounded-pill px-3 mb-0 d-inline-flex align-items-center" style="min-height: 44px; min-width: 44px; white-space: nowrap; flex-shrink: 0; cursor: pointer;">
                                            <span>📁 Upload Voice</span>
                                            <input type="file" id="atgLivingAudioInput" accept="audio/wav,audio/mpeg,audio/mp3,audio/webm,audio/ogg,audio/mp4,.wav,.mp3,.m4a,.webm,.ogg" class="d-none">
                                        </label>
                                        <button type="button" id="atgLivingClearVoiceBtn" class="btn btn-sm btn-outline-secondary rounded-pill px-3" hidden style="min-height: 44px; min-width: 44px; white-space: nowrap; flex-shrink: 0;">
                                            ✕ Clear Voice
                                        </button>
                                        <span id="atgLivingVoiceName" class="small text-muted"></span>
                                    </div>
                                    <audio id="atgLivingVoicePreview" controls class="w-100 mb-2" hidden></audio>
                                    <input type="text" id="atgLivingTributeInput" class="form-control mb-2" maxlength="500"
                                        placeholder="Optional spoken message (AI voice)..."
                                        style="min-height: 44px;">
                                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                        <select id="atgLivingFormatSelect" class="form-select form-select-sm" aria-label="Video export format" style="min-height: 44px; flex: 1 1 155px;">
                                            <option value="portrait" selected>🖼️ Portrait (Feed)</option>
                                            <option value="story_9_16">📱 9:16 WhatsApp Story</option>
                                        </select>
                                        <select id="atgLivingMusicBedSelect" class="form-select form-select-sm" aria-label="Optional background ambient music" style="min-height: 44px; flex: 1 1 155px;">
                                            <option value="none" selected>🎵 No Music</option>
                                            <option value="warm_piano">🎹 Warm Piano</option>
                                            <option value="joyful_celebration">🎉 Joyful Celebration</option>
                                            <option value="nostalgic_acoustic">🎸 Nostalgic Acoustic</option>
                                        </select>
                                        <label class="btn btn-sm btn-outline-secondary rounded-pill px-3 mb-0 d-inline-flex align-items-center gap-2 fw-semibold" style="min-height: 44px; cursor: pointer; white-space: nowrap;">
                                            <input type="checkbox" id="atgLivingGroupCheck" style="width: 17px; height: 17px; accent-color: #b45309;">
                                            <span>👨‍👩‍👧‍👦 Group Photo</span>
                                        </label>
                                        <label class="btn btn-sm btn-outline-secondary rounded-pill px-3 mb-0 d-inline-flex align-items-center gap-2 fw-semibold" style="min-height: 44px; cursor: pointer; white-space: nowrap;">
                                            <input type="checkbox" id="atgLivingRestoreCheck" style="width: 17px; height: 17px; accent-color: #b45309;">
                                            <span>🕰️ Restore Old Photo</span>
                                        </label>
                                        <label class="btn btn-sm btn-outline-secondary rounded-pill px-3 mb-0 d-inline-flex align-items-center gap-2 fw-semibold" style="min-height: 44px; cursor: pointer; white-space: nowrap;">
                                            <input type="checkbox" id="atgLivingBurnCaptionsCheck" checked style="width: 17px; height: 17px; accent-color: #b45309;">
                                            <span>💬 Burn Captions</span>
                                        </label>
                                        <label class="btn btn-sm btn-outline-secondary rounded-pill px-3 mb-0 d-inline-flex align-items-center gap-2 fw-semibold" style="min-height: 44px; cursor: pointer; white-space: nowrap;">
                                            <input type="checkbox" id="atgLivingCinemaZoomCheck" checked style="width: 17px; height: 17px; accent-color: #b45309;">
                                            <span>🎥 Cinema Zoom</span>
                                        </label>
                                    </div>
                                </div>

                                <!-- Tier B: In-House Neural Talking Movie Generator (Kokoro TTS + LivePortrait/MuseTalk) -->
                                <div class="atg-p2a-panel mt-3 text-start" id="atgNeuralTalkingCard">
                                    <div class="atg-p2a-panel-title mb-2">🎬 HD Talking Movie (Neural AI)</div>
                                    <label for="atgTalkingScript" class="atg-p2a-field-label">Type what your avatar should say (optional if uploading audio):</label>
                                    <textarea id="atgTalkingScript" class="form-control mb-2" rows="2" maxlength="500"
                                              placeholder="Happy birthday! Wishing our whole family a wonderful celebration today!"></textarea>

                                    <div class="d-flex flex-wrap gap-2 mb-2">
                                        <select id="atgTalkingVoice" class="form-select" style="flex: 1 1 160px; min-height: 44px;" aria-label="Choose voice">
                                            @foreach (\App\services\TalkingAvatarNeuralService::VOICES as $vKey => $vLabel)
                                                <option value="{{ $vKey }}">{{ $vLabel }}</option>
                                            @endforeach
                                        </select>
                                        <select id="atgTalkingPreset" class="form-select" style="flex: 1 1 150px; min-height: 44px;" aria-label="Choose expression">
                                            @foreach (\App\services\TalkingAvatarNeuralService::EXPRESSIONS as $eKey => $eLabel)
                                                <option value="{{ $eKey }}">{{ $eLabel }}</option>
                                            @endforeach
                                        </select>
                                    </div>

                                    <div class="d-flex flex-wrap gap-2 mb-2 align-items-center">
                                        <label for="atgTalkingAudioInput" class="btn btn-sm btn-outline-secondary rounded-pill px-3 mb-0 d-inline-flex align-items-center" style="min-height: 44px; white-space: nowrap; flex-shrink: 0; cursor: pointer;">
                                            <span>📁 Upload voice memo</span>
                                            <input type="file" id="atgTalkingAudioInput" accept="audio/wav,audio/mpeg,audio/mp3,audio/webm,audio/ogg,audio/mp4" class="d-none">
                                        </label>
                                        <span id="atgTalkingAudioName" class="small text-muted"></span>
                                    </div>

                                    <button type="button" id="atgGenerateTalkingMovieBtn" class="atg-btn-primary w-100 btn-spin-on-click" data-spin="true" aria-label="Generate Talking Video" style="min-height: 44px; white-space: nowrap; font-size: 0.86rem; padding: 10px 12px;">
                                        <span>🎬 Generate Talking Video</span>
                                    </button>
                                    <div id="atgTalkingStatusMsg" class="small mt-2 text-muted" aria-live="polite"></div>

                                    <div id="atgTalkingVideoWrap" class="mt-2" hidden>
                                        <video id="atgTalkingResultVideo" class="w-100 rounded-3" controls playsinline></video>
                                        <a id="atgTalkingDownloadLink" class="atg-btn-secondary w-100 mt-2 text-decoration-none d-inline-flex align-items-center justify-content-center" download="talking-avatar.mp4" style="min-height: 44px; white-space: nowrap;">
                                            <span>⬇️ Download HD MP4</span>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Right Controls Column: Avatar Style Gallery, Neural AI HD Redraw, Fine-Tuning & Save -->
                        <div class="atg-p2a-controls-col">
                            <!-- 1. Avatar Art Style Picker -->
                            <div class="atg-p2a-panel">
                                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                                    <div class="atg-p2a-panel-title">1. Choose Avatar Art Style</div>
                                    <button type="button" class="atg-style-reset-chip" id="atgStyleOriginalBtn" data-avatar-style="original" aria-pressed="false">
                                        📷 Original Photo
                                    </button>
                                </div>
                                <div class="atg-style-grid" role="radiogroup" aria-label="Avatar transformation style">
                                    @foreach ($studioAvatarStyles as $idx => $st)
                                        <button type="button"
                                                class="atg-style-card {{ $idx === 0 ? 'active' : '' }}"
                                                data-avatar-style="{{ $st['key'] }}"
                                                aria-pressed="{{ $idx === 0 ? 'true' : 'false' }}"
                                                style="--style-accent: {{ $st['accent'] }};">
                                            <div class="atg-style-card-top">
                                                <span class="atg-style-icon" aria-hidden="true">{{ $st['icon'] }}</span>
                                                <span class="atg-style-badge">{{ $st['badge'] }}</span>
                                            </div>
                                            <div class="atg-style-name">{{ $st['label'] }}</div>
                                            <div class="atg-style-tagline">{{ $st['tagline'] }}</div>
                                        </button>
                                    @endforeach
                                </div>
                            </div>

                            <!-- 2 & 3 Inline Row: Synthesise/Fine-Tune + Apply/Publish/Export -->
                            <div class="atg-p2a-inline-row">
                            <!-- 2. Neural AI Deep Redraw & On-Device Fine-Tuning -->
                            <div class="atg-p2a-panel">
                                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                                    <div class="atg-p2a-panel-title">2. Synthesise &amp; Fine-Tune</div>
                                    <span class="atg-identity-badge" id="atgIdentityScoreBadge">Identity Lock: 98.4%</span>
                                </div>
                                <p class="atg-p2a-helper">
                                    Selecting a style above previews instantly on your device. For a deep studio illustration redraw that preserves your exact facial geometry, spectacles, hair and pose, run the Neural AI Studio pass:
                                </p>
                                <div class="d-grid gap-2">
                                    <button type="button" id="atgTransformAvatarBtn" class="atg-btn-primary atg-btn-neural btn-spin-on-click" data-spin="true" aria-label="Generate Neural AI Avatar (HD)">
                                        <span>✨ Generate Neural AI Avatar (HD)</span>
                                    </button>
                                </div>

                                <!-- Inline Fine-Tuning Sliders (Visible by default for direct access) -->
                                <div class="atg-finetune-accordion mt-3">
                                    <button type="button" id="atgToggleFineTuneBtn" class="atg-finetune-toggle" aria-expanded="true" aria-controls="atgFineTuneDrawer">
                                        <span>🎛️ Fine-Tune Stylisation &amp; Linework</span>
                                        <span class="atg-finetune-chevron" id="atgFineTuneChevron" aria-hidden="true">▴</span>
                                    </button>
                                    <div id="atgFineTuneDrawer" class="atg-finetune-drawer">
                                        <div class="atg-slider-row">
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <label for="atgStyleStrength" class="atg-slider-label">Stylisation Strength</label>
                                                <span class="atg-slider-val" id="atgStyleStrengthVal">78%</span>
                                            </div>
                                            <input type="range" id="atgStyleStrength" class="form-range" min="0.25" max="1.00" step="0.01" value="0.78">
                                        </div>
                                        <div class="atg-slider-row">
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <label for="atgStyleLineWeight" class="atg-slider-label">Ink Linework Crispness</label>
                                                <span class="atg-slider-val" id="atgStyleLineWeightVal">68%</span>
                                            </div>
                                            <input type="range" id="atgStyleLineWeight" class="form-range" min="0.00" max="1.00" step="0.01" value="0.68">
                                        </div>
                                        <div class="atg-slider-row">
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <label for="atgStyleDetailLock" class="atg-slider-label">Facial Detail Preservation</label>
                                                <span class="atg-slider-val" id="atgStyleDetailLockVal">80%</span>
                                            </div>
                                            <input type="range" id="atgStyleDetailLock" class="form-range" min="0.30" max="0.95" step="0.01" value="0.80">
                                        </div>
                                        <div class="text-end mt-2">
                                            <button type="button" id="atgResetStyleControlsBtn" class="atg-style-reset-chip">
                                                ↺ Reset to Balanced Defaults
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- 3. Save as Living Profile Picture, Post to Family Feed, Download HD PNG, or Sync Cartoon Palette -->
                            <div class="atg-p2a-panel">
                                <div class="atg-p2a-panel-title mb-2">3. Apply, Publish or Export Your Avatar</div>
                                <div class="d-grid gap-2" style="min-width: 0;">
                                    <button type="button" id="atgSaveLivingPortraitBtn" class="atg-btn-primary btn-spin-on-click w-100" data-spin="true" aria-label="Set as Profile Picture" style="min-height: 44px; min-width: 0; white-space: nowrap; flex-shrink: 0;">
                                        <span>✨ Set as Profile Picture</span>
                                    </button>
                                    <button type="button" id="atgPostLivingPortraitBtn" class="atg-btn-secondary btn-spin-on-click w-100" data-spin="true" aria-label="Post to Family Feed" style="min-height: 44px; min-width: 0; white-space: nowrap; flex-shrink: 0; font-weight: 700;">
                                        <span>📣 Post to Family Feed</span>
                                    </button>
                                    <div class="atg-p2a-secondary-actions" style="min-width: 0;">
                                        <button type="button" id="atgDownloadAvatarBtn" class="atg-btn-secondary w-100" style="min-height: 44px; min-width: 0; white-space: nowrap; flex-shrink: 0;">
                                            <span>⬇️ Download HD Avatar</span>
                                        </button>
                                        <button type="button" id="atgShareAvatarBtn" class="atg-btn-secondary w-100" style="min-height: 44px; min-width: 0; white-space: nowrap; flex-shrink: 0;">
                                            <span>📤 Share Branded Avatar</span>
                                        </button>
                                        <button type="button" id="atgSyncPhotoToAvatarBtn" class="atg-btn-secondary btn-spin-on-click w-100" data-spin="true" aria-label="Colour My 3D Cartoon" style="min-height: 44px; min-width: 0; white-space: nowrap; flex-shrink: 0;">
                                            <span>🎨 Colour My 3D Cartoon</span>
                                        </button>
                                    </div>
                                </div>
                                <div id="atgPhotoMatchSummary" class="atg-p2a-match-summary" style="display: none;"></div>
                            </div>
                            </div><!-- /.atg-p2a-inline-row -->
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB 3: Living Emojis Catalog -->
            <div id="catalog-tab" class="atg-tab-content" style="display: none;">
                <div class="atg-tone-bar" role="group" aria-label="Emoji skin tone">
                    <span class="atg-tone-label">Skin tone</span>
                    <button type="button" class="atg-tone-chip active" data-emoji-tone="" aria-pressed="true" aria-label="Classic" title="Classic">
                        <span class="atg-color-dot" style="background:#fbbf24"></span>
                    </button>
                    @foreach ($catalog['emoji_tones'] as $toneKey => $tone)
                        <button type="button" class="atg-tone-chip" data-emoji-tone="{{ $toneKey }}" aria-pressed="false" aria-label="{{ $tone['label'] }}" title="{{ $tone['label'] }}">
                            <span class="atg-color-dot" style="background: {{ $tone['base'] }};"></span>
                        </button>
                    @endforeach
                </div>
                <div class="atg-emoji-howto">
                    <strong>What do living emojis do?</strong>
                    <ol>
                        <li>They're animated family emojis — they wave, clap, point, beat and sparkle right inside posts and comments.</li>
                        <li>Tap one below to copy it, then paste it into a post or comment. Or pick it from <em>✨ 3D Family Emojis</em> in the post composer.</li>
                        <li>In the feed, anyone can tap it to open it in 3D / AR. Hands and people come in your chosen skin tone.</li>
                    </ol>
                </div>

                @foreach ($catalog['categories'] as $categoryName => $emojis)
                    <div class="atg-catalog-section">
                        <h3 class="atg-catalog-heading">
                            {{ $categoryName }}
                        </h3>
                        <div class="atg-catalog-grid">
                            @foreach ($emojis as $emoji)
                                <div class="atg-emoji-card {{ !empty($emoji['toneable']) ? 'is-toneable' : '' }}"
                                     data-emoji-id="{{ $emoji['id'] }}"
                                     data-emoji-base="{{ $emoji['id'] }}"
                                     data-emoji-title="{{ $emoji['title'] }}"
                                     data-toneable="{{ !empty($emoji['toneable']) ? '1' : '0' }}"
                                     role="button" tabindex="0"
                                     aria-label="{{ $emoji['title'] }} — tap to copy"
                                     title="Tap to copy :{{ $emoji['id'] }}:">
                                    <div class="atg-emoji-container">
                                        {!! $emoji['svg'] !!}
                                    </div>
                                    <div class="atg-emoji-card-title">{{ $emoji['title'] }}</div>
                                    <div class="atg-emoji-card-meaning">{{ $emoji['meaning'] }}</div>
                                    @if (!empty($emoji['toneable']))
                                        <span class="atg-tone-badge" aria-hidden="true">🎨</span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>

            <!-- TAB 4: Restore Old Photo (Heritage Archival Repair & Natural Colourisation) -->
            <div id="restore-photo-tab" class="atg-tab-content" style="display: none;">
                @include('components.heritage_restore_panel', [
                    'prefix' => 'atgRestore',
                    'context' => 'avatar',
                    'showHeaderClose' => false,
                ])
            </div>

        </div>
    </div>

    {{-- Floating PiP & Expandable Preview for Living Photo --}}
    @include('member.includes.studioPip', [
        'mode' => 'canvas',
        'title' => 'Preview',
        'blockedExpr' => '!livingPhotoTabActive',
        'hasVideoControls' => false,
    ])
</div>

<script src="/public/js/studio-pip.js?v={{ assetVersion('js/studio-pip.js') }}" nonce="{{ csp_nonce($nonce ?? null) }}"></script>
<script nonce="{{ csp_nonce($nonce ?? null) }}">
    function livingPhotoPip() {
        const base = window.FPStudioPip ? window.FPStudioPip.create({
            stageSelector: '#atgPhotoStageCard',
            canvasSelector: '#atgPhotoLivingCanvas',
            storageKey: 'fp_pip_living_photo_v2',
            defaultMinimised: true,
            fps: 12,
        }) : {
            stageVisible: true,
            pipForced: false,
            pipMinimised: true,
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
            livingPhotoTabActive: false,
            initLivingPhotoPip: function () {
                const self = this;
                if (typeof this.initPip === 'function') {
                    this.initPip();
                }
                const syncTab = function (tabId) {
                    self.livingPhotoTabActive = (tabId === 'photo-avatar-tab');
                    if (self.livingPhotoTabActive) {
                        self.stageVisible = true;
                    } else {
                        self.pipExpanded = false;
                    }
                };
                const activeTab = document.querySelector('.atg-tab-btn.active');
                syncTab(activeTab ? activeTab.getAttribute('data-atg-tab') : '');
                window.addEventListener('atg:tab-changed', function (e) {
                    syncTab(e && e.detail ? e.detail.tabId : '');
                });
            },
        });
    }

    function switchAtgTab(tabId, btn) {
        document.querySelectorAll('.atg-tab-btn').forEach(b => {
            b.classList.remove('active');
            b.setAttribute('aria-selected', 'false');
        });
        document.querySelectorAll('.atg-tab-content').forEach(c => c.style.display = 'none');
        if (btn) {
            btn.classList.add('active');
            btn.setAttribute('aria-selected', 'true');
        }
        const target = document.getElementById(tabId);
        if (target) target.style.display = 'block';
        window.dispatchEvent(new CustomEvent('atg:tab-changed', { detail: { tabId: tabId } }));
    }

    (function () {
        const params = new URLSearchParams(window.location.search || '');
        const tabParam = params.get('tab');
        const modeParam = params.get('mode');
        if (tabParam === 'restore-photo' || modeParam === 'restore' || modeParam === 'restore_photo') {
            const restoreTabBtn = document.querySelector('.atg-tab-btn[data-atg-tab="restore-photo-tab"]');
            switchAtgTab('restore-photo-tab', restoreTabBtn);
        } else if (tabParam === 'photo-avatar' || params.has('photo_url')) {
            const photoTabBtn = document.querySelector('.atg-tab-btn[data-atg-tab="photo-avatar-tab"]');
            switchAtgTab('photo-avatar-tab', photoTabBtn);
        }
    })();

    // RFC-0011: "Use in a post" follows the last reaction the member tried.
    document.querySelectorAll('.atg-react-btn[data-reaction]').forEach(b => b.addEventListener('click', () => {
        const link = document.getElementById('atgUseInPostBtn');
        if (link && /^[a-z]+$/.test(b.dataset.reaction)) {
            link.href = '/member/profilePage?compose_sticker=' + b.dataset.reaction;
        }
    }));

    // Photo avatar: ATG 60fps Living Canvas Stage (LivingHeirloomAnimator + spring physics + particles + video export/share),
    // with graceful fallback to the SVG Me-sticker if Canvas is unavailable.
    (function () {
        const img = document.getElementById('atgPhotoStickerStage');
        const canvas = document.getElementById('atgPhotoLivingStage');
        const viewport = document.getElementById('atgAvatarViewport');
        const btns = document.querySelectorAll('.atg-look-btn');
        if (!img || !viewport || !btns.length) return;
        const order = ['hello', 'laugh', 'wow', 'love', 'nod', 'dance', 'point', 'clap'];
        let current = 'hello';
        let bust = '';
        let livingStage = null;
        let livingReady = false;

        const show = (reaction, playSound) => {
            if (order.indexOf(reaction) === -1) return;
            current = reaction;
            syncLink();
            if (livingReady && livingStage) {
                img.hidden = true;
                livingStage.start();
                livingStage.triggerReaction(reaction, { playSound: Boolean(playSound) });
            } else {
                img.src = img.dataset.base + reaction + '?look=photo' + bust;
                img.alt = 'Your photo avatar: ' + reaction;
            }
        };

        const initLivingStage = async () => {
            if (!canvas || !img.dataset.photoUrl || typeof window.AtgLivingPhotoAvatarStage !== 'function') return;
            const syncPacksUi = (stageInst) => {
                document.querySelectorAll('.atg-photo-pill[data-photo-pack]').forEach(btn => {
                    const key = btn.dataset.photoPack;
                    const unlocked = stageInst.isPackUnlocked(key);
                    btn.dataset.locked = unlocked ? 'false' : 'true';
                    btn.setAttribute('aria-pressed', String(stageInst.currentPack === key));
                });
            };
            const stageInstance = new window.AtgLivingPhotoAvatarStage({
                canvas: canvas,
                viewport: viewport,
                photoUrl: img.dataset.photoUrl,
                senderName: @json(trim((string)($userData['firstname'] ?? ''))),
                onPackUnlocked: (pack) => {
                    syncPacksUi(stageInstance);
                    if (window.swalToast) window.swalToast('Unlocked ' + pack.icon + ' ' + pack.label + ' aura!', 'success');
                },
                onVoiceStateChange: (active) => {
                    const vBtn = document.getElementById('atgPhotoVoiceBtn');
                    if (vBtn) vBtn.setAttribute('aria-pressed', String(Boolean(active)));
                },
                onDuetStateChange: (active) => {
                    const clearBtn = document.getElementById('atgDuetClearBtn');
                    if (clearBtn) clearBtn.hidden = !active;
                },
            });
            const ok = await stageInstance.init();
            if (!ok) return;
            livingStage = stageInstance;
            livingReady = true;
            syncPacksUi(livingStage);
            if (window.atgStickerLook === 'photo') {
                img.hidden = true;
                livingStage.start();
                livingStage.triggerReaction(current, { playSound: false });
            }
        };

        document.querySelectorAll('.atg-photo-pill[data-photo-frame]').forEach(btn => {
            btn.addEventListener('click', () => {
                if (!livingStage) return;
                livingStage.setFrame(btn.dataset.photoFrame);
                document.querySelectorAll('.atg-photo-pill[data-photo-frame]').forEach(b => b.setAttribute('aria-pressed', String(b === btn)));
            });
        });

        document.querySelectorAll('.atg-photo-pill[data-photo-pack]').forEach(btn => {
            btn.addEventListener('click', () => {
                if (!livingStage) return;
                const key = btn.dataset.photoPack;
                if (!livingStage.setPack(key)) {
                    if (window.swalToast) window.swalToast(btn.getAttribute('title') || 'Keep reacting to unlock this aura pack!', 'info');
                    return;
                }
                document.querySelectorAll('.atg-photo-pill[data-photo-pack]').forEach(b => b.setAttribute('aria-pressed', String(b === btn)));
                livingStage.triggerReaction(current, { playSound: true });
            });
        });

        const voiceBtn = document.getElementById('atgPhotoVoiceBtn');
        if (voiceBtn) {
            voiceBtn.addEventListener('click', async () => {
                if (!livingStage || !livingReady) return;
                try {
                    await livingStage.toggleVoiceReactive();
                } catch (err) {
                    if (window.Swal) {
                        window.Swal.fire({ icon: 'warning', title: 'Microphone unavailable', text: String(err && err.message || err) });
                    }
                }
            });
        }

        const duetInput = document.getElementById('atgDuetPhotoInput');
        const duetClearBtn = document.getElementById('atgDuetClearBtn');
        if (duetInput) {
            duetInput.addEventListener('change', (e) => {
                const file = e.target && e.target.files && e.target.files[0];
                if (file && livingStage) livingStage.loadDuetFile(file);
            });
        }
        if (duetClearBtn) {
            duetClearBtn.addEventListener('click', () => {
                if (livingStage) livingStage.clearDuet();
                if (duetInput) duetInput.value = '';
            });
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initLivingStage, { once: true });
        } else {
            initLivingStage();
        }

        // Find the face once per photo (MediaPipe BlazeFace, runs on this device only) and
        // store its position so every sticker zooms in on it. Never blocks the studio.
        let faceTried = false;
        const MP = 'https://cdn.jsdelivr.net/npm/@mediapipe/tasks-vision@0.10.14';
        const MODEL = 'https://storage.googleapis.com/mediapipe-models/face_detector/blaze_face_short_range/float16/1/blaze_face_short_range.tflite';
        const largest = (res) => (res && res.detections || [])
            .map(d => d.boundingBox).filter(Boolean)
            .sort((a, b) => b.width * b.height - a.width * a.height)[0] || null;
        const findFace = async () => {
            if (faceTried || img.dataset.faceKnown === '1' || !img.dataset.photoUrl) return;
            faceTried = true;
            try {
                const photo = new Image();
                photo.decoding = 'async';
                photo.src = img.dataset.photoUrl;
                await photo.decode();
                const W = photo.naturalWidth, H = photo.naturalHeight;
                const vision = await import(MP + '/vision_bundle.mjs');
                const fileset = await vision.FilesetResolver.forVisionTasks(MP + '/wasm');
                const detector = await vision.FaceDetector.createFromOptions(fileset, {
                    baseOptions: { modelAssetPath: MODEL, delegate: 'CPU' }, runningMode: 'IMAGE', minDetectionConfidence: 0.5
                });
                // Pass 1: whole photo (selfies, head-and-shoulders).
                let box = largest(detector.detect(photo));
                let fx = 0, fy = 0, fw = W, fh = H;
                if (!box) {
                    // Pass 2: small faces in full-length photos: zoom into the top-centre area.
                    fw = Math.round(W * 0.6); fh = Math.round(Math.min(H, fw * 1.2));
                    fx = Math.round((W - fw) / 2); fy = 0;
                    const c = document.createElement('canvas');
                    const k = Math.min(1, 1024 / Math.max(fw, fh));
                    c.width = Math.round(fw * k); c.height = Math.round(fh * k);
                    c.getContext('2d').drawImage(photo, fx, fy, fw, fh, 0, 0, c.width, c.height);
                    const b2 = largest(detector.detect(c));
                    if (b2) box = { originX: b2.originX / k, originY: b2.originY / k, width: b2.width / k, height: b2.height / k };
                }
                detector.close();
                if (!box) return;
                const payload = {
                    x: Math.max(0, (fx + box.originX) / W),
                    y: Math.max(0, (fy + box.originY) / H),
                    w: Math.min(1, box.width / W),
                    h: Math.min(1, box.height / H)
                };
                payload.w = Math.min(payload.w, 1 - payload.x);
                payload.h = Math.min(payload.h, 1 - payload.y);
                const token = document.querySelector('input[name="token"]')?.value ||
                    document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const r = await fetch('/api/emoji/me-stickers/face', {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({ box: payload, token: token, csrf_token: token })
                }).then(res => res.json());
                if (r && r.success) {
                    img.dataset.faceKnown = '1';
                    bust = '&f=' + encodeURIComponent(r.version || Date.now());
                    if (livingStage) livingStage.applyFaceBox(payload);
                    if (window.atgStickerLook === 'photo') show(current, false);
                }
            } catch (err) {
                console.info('[Me-sticker] face zoom skipped:', err && err.message ? err.message : err);
            }
        };
        const stage = viewport.closest('.atg-preview-stage');
        const link = document.getElementById('atgUseInPostBtn');
        const syncLink = () => { if (link) link.href = '/member/profilePage?compose_sticker=' + current; };
        const setLook = (look) => {
            window.atgStickerLook = look;
            const photo = look === 'photo';
            viewport.classList.toggle('atg-photo-look', photo);
            if (stage) stage.classList.toggle('atg-photo-mode', photo);
            if (photo) {
                if (livingReady && livingStage) {
                    img.hidden = true;
                    livingStage.start();
                } else {
                    img.hidden = false;
                }
                show(current, false);
                findFace();
            } else {
                img.hidden = true;
                if (livingStage) livingStage.stop();
            }
            btns.forEach(b => b.setAttribute('aria-checked', String(b.dataset.look === look)));
            try { localStorage.setItem('atgStickerLook', look); } catch (e) { /* private mode */ }
        };
        btns.forEach(b => b.addEventListener('click', () => setLook(b.dataset.look)));
        // Anything that edits the cartoon shows the cartoon, so changes are never invisible.
        document.querySelectorAll('#avatar-tab, #atgSyncPhotoToAvatarBtn').forEach(el =>
            el.addEventListener('click', (e) => {
                if (window.atgStickerLook === 'photo' && (el.id === 'atgSyncPhotoToAvatarBtn' || e.target.closest('.atg-trait-pill'))) {
                    setLook('avatar');
                }
            }));
        document.querySelectorAll('.atg-react-btn[data-reaction]').forEach(b =>
            b.addEventListener('click', () => { if (window.atgStickerLook === 'photo') show(b.dataset.reaction, true); }));
        viewport.addEventListener('click', () => {
            if (window.atgStickerLook === 'photo' && !livingReady) {
                show(order[(order.indexOf(current) + 1) % order.length], true);
            }
        });
        viewport.addEventListener('keydown', (e) => {
            if (window.atgStickerLook === 'photo' && (e.key === 'Enter' || e.key === ' ')) {
                e.preventDefault();
                show(order[(order.indexOf(current) + 1) % order.length], true);
            }
        });

        // Full-animation Download & Share via SovereignVideoStudioClient + ShareManager
        const runExport = async (btn, mode) => {
            if (!btn || btn.dataset.busy === '1') return;
            if (!livingStage || !livingReady) {
                if (window.Swal) {
                    window.Swal.fire({ icon: 'info', title: 'Preparing your living photo', text: 'Please wait a moment for your portrait to finish loading.' });
                }
                return;
            }
            btn.dataset.busy = '1';
            if (window.ScoreTenantSpinner) window.ScoreTenantSpinner.start(btn);
            btn.disabled = true;
            try {
                if (mode === 'download') {
                    await livingStage.downloadAnimatedVideo();
                    if (window.swalToast) window.swalToast('Animated avatar video downloaded!', 'success');
                } else if (mode === 'gif') {
                    await livingStage.downloadAnimatedGif();
                    if (window.swalToast) window.swalToast('Looping GIF downloaded!', 'success');
                } else {
                    await livingStage.shareAnimatedVideo();
                }
            } catch (err) {
                if (window.Swal) {
                    window.Swal.fire({ icon: 'error', title: 'Could not export animation', text: String(err && err.message || err) });
                }
            } finally {
                btn.dataset.busy = '';
                btn.disabled = false;
                if (window.ScoreTenantSpinner) window.ScoreTenantSpinner.stop(btn);
            }
        };

        const dlBtn = document.getElementById('atgDownloadPhotoAnimBtn');
        const gifBtn = document.getElementById('atgDownloadPhotoGifBtn');
        const shBtn = document.getElementById('atgSharePhotoAnimBtn');
        const aspectSel = document.getElementById('atgPhotoAspectSelect');
        if (dlBtn) dlBtn.addEventListener('click', () => runExport(dlBtn, 'download'));
        if (gifBtn) gifBtn.addEventListener('click', () => runExport(gifBtn, 'gif'));
        if (shBtn) shBtn.addEventListener('click', () => runExport(shBtn, 'share'));
        if (aspectSel) {
            aspectSel.addEventListener('change', () => {
                if (livingStage) livingStage.setAspectRatio(aspectSel.value);
            });
        }

        let saved = null;
        try { saved = localStorage.getItem('atgStickerLook'); } catch (e) { /* private mode */ }
        setLook(saved === 'avatar' ? 'avatar' : 'photo');
    })();

    // "Use in a post" stickers the look on screen right now — saved as the Me-sticker
    // avatar only, so a member's real profile photo is never replaced.
    (function () {
        const link = document.getElementById('atgUseInPostBtn');
        if (!link) return;
        link.addEventListener('click', function (e) {
            const engine = window.AtgEmojiEngine;
            if (!engine || !engine.state || link.dataset.busy === '1') return;
            e.preventDefault();
            link.dataset.busy = '1';
            link.setAttribute('aria-busy', 'true');
            const token = document.querySelector('input[name="token"]')?.value ||
                document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const go = () => { window.location.href = link.href; };
            const source = window.atgStickerLook === 'photo' ? 'photo' : 'avatar';
            fetch('/api/emoji/me-stickers/look', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify(Object.assign({}, engine.state, { token: token, csrf_token: token, source: source }))
            }).then(r => r.json()).then(d => {
                if (d && d.success) { go(); return; }
                throw new Error((d && d.error) || 'save failed');
            }).catch(err => {
                link.dataset.busy = '';
                link.removeAttribute('aria-busy');
                if (window.Swal) {
                    window.Swal.fire({ icon: 'error', title: 'Could not prepare your sticker', text: String(err && err.message || err) });
                }
            });
        });
    })();
</script>
<script type="module" nonce="{{ csp_nonce($nonce ?? null) }}" src="/public/js/atg-living-photo-avatar.js?v={{ assetVersion('js/atg-living-photo-avatar.js') }}"></script>
<script nonce="{{ csp_nonce($nonce ?? null) }}" src="/public/js/atg-avatar-styliser.js?v={{ assetVersion('js/atg-avatar-styliser.js') }}" defer></script>
<script src="/public/js/atg-living-motion-engine.js?v={{ assetVersion('js/atg-living-motion-engine.js') }}" nonce="{{ csp_nonce($nonce ?? null) }}" defer></script>
<script src="/public/js/heritage-restore-onnx.js?v={{ assetVersion('js/heritage-restore-onnx.js') }}" nonce="{{ csp_nonce($nonce ?? null) }}"></script>
<script src="/public/js/heritage-restore-widget.js?v={{ assetVersion('js/heritage-restore-widget.js') }}" nonce="{{ csp_nonce($nonce ?? null) }}"></script>
<script nonce="{{ csp_nonce($nonce ?? null) }}">
    // Tier B: Neural Talking Movie Generator (Kokoro TTS + LivePortrait/MuseTalk sidecar)
    (function () {
        const btn = document.getElementById('atgGenerateTalkingMovieBtn');
        const scriptEl = document.getElementById('atgTalkingScript');
        const voiceEl = document.getElementById('atgTalkingVoice');
        const presetEl = document.getElementById('atgTalkingPreset');
        const audioInput = document.getElementById('atgTalkingAudioInput');
        const audioNameEl = document.getElementById('atgTalkingAudioName');
        const statusEl = document.getElementById('atgTalkingStatusMsg');
        const videoWrap = document.getElementById('atgTalkingVideoWrap');
        const videoEl = document.getElementById('atgTalkingResultVideo');
        const dlLink = document.getElementById('atgTalkingDownloadLink');
        if (!btn) return;

        let audioDataUrl = '';
        if (audioInput) {
            audioInput.addEventListener('change', () => {
                const file = audioInput.files && audioInput.files[0];
                if (!file) { audioDataUrl = ''; if (audioNameEl) audioNameEl.textContent = ''; return; }
                if (audioNameEl) audioNameEl.textContent = file.name;
                const reader = new FileReader();
                reader.onload = () => { audioDataUrl = typeof reader.result === 'string' ? reader.result : ''; };
                reader.readAsDataURL(file);
            });
        }

        const showResultVideo = (url) => {
            if (!videoWrap || !videoEl || !dlLink) return;
            videoEl.src = url;
            dlLink.href = url;
            videoWrap.hidden = false;
        };

        const renderBrowserTalkingFallback = (canvas, preset, uploadedAudioUrl) => {
            return new Promise((resolve, reject) => {
                if (typeof canvas.captureStream !== 'function' || typeof MediaRecorder === 'undefined') {
                    reject(new Error('Your browser does not support canvas video recording.'));
                    return;
                }
                const engine = window.AtgEmojiEngine;
                const actionMap = { natural: 'laugh', smile: 'smile', laugh: 'laugh', wink: 'wink', sing: 'dance' };
                const mappedAction = actionMap[preset] || 'smile';
                if (engine && typeof engine.playPhotoReaction === 'function') {
                    engine.playPhotoReaction(mappedAction);
                    if (engine.motion) {
                        engine.motion.talking = true;
                        engine.motion.talkLevel = 0.65;
                    }
                }

                const stream = canvas.captureStream(30);
                let audioEl = null;
                let audioCtx = null;
                if (uploadedAudioUrl) {
                    try {
                        audioEl = new Audio(uploadedAudioUrl);
                        const AudioCtx = window.AudioContext || window.webkitAudioContext;
                        audioCtx = new AudioCtx();
                        const src = audioCtx.createMediaElementSource(audioEl);
                        const dest = audioCtx.createMediaStreamDestination();
                        src.connect(dest);
                        src.connect(audioCtx.destination);
                        dest.stream.getAudioTracks().forEach(t => stream.addTrack(t));
                        audioEl.play().catch(() => {});
                    } catch (_) { /* video-only fallback */ }
                }

                const mimes = ['video/mp4;codecs=avc1', 'video/webm;codecs=vp9', 'video/webm'];
                const mime = mimes.find(m => MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(m)) || 'video/webm';
                const chunks = [];
                let recorder;
                try {
                    recorder = new MediaRecorder(stream, { mimeType: mime, videoBitsPerSecond: 6000000 });
                } catch (_) {
                    recorder = new MediaRecorder(stream);
                }
                recorder.ondataavailable = (e) => { if (e.data && e.data.size > 0) chunks.push(e.data); };
                recorder.onstop = () => {
                    if (engine && engine.motion) {
                        engine.motion.talking = false;
                        engine.motion.talkLevel = 0;
                    }
                    if (audioEl) { audioEl.pause(); audioEl.src = ''; }
                    if (audioCtx && typeof audioCtx.close === 'function') audioCtx.close().catch(() => {});
                    resolve(URL.createObjectURL(new Blob(chunks, { type: mime })));
                };
                recorder.onerror = (err) => reject(err);
                recorder.start(100);
                setTimeout(() => { if (recorder.state === 'recording') recorder.stop(); }, 3200);
            });
        };

        const pollStatus = async (jobId) => {
            for (let i = 0; i < 40; i++) {
                await new Promise(r => setTimeout(r, 1500));
                const res = await fetch('/api/emoji/talking-avatar/status/' + encodeURIComponent(jobId), {
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' }
                }).then(r => r.json());
                const data = res && res.data ? res.data : res;
                if (data && data.status === 'completed' && data.video_url) {
                    showResultVideo(data.video_url);
                    if (statusEl) statusEl.textContent = '✅ Your HD neural talking video is ready!';
                    return;
                }
                if (data && data.status === 'failed') {
                    throw new Error(data.error || 'Neural render failed.');
                }
            }
            throw new Error('Render timed out waiting for GPU worker.');
        };

        btn.addEventListener('click', async () => {
            if (btn.dataset.busy === '1') return;
            const canvas = document.getElementById('atgPhotoLivingCanvas');
            if (!canvas) return;
            const scriptText = scriptEl ? scriptEl.value.trim() : '';
            if (!scriptText && !audioDataUrl) {
                if (window.swalToast) window.swalToast('Type a script or upload a voice memo first.', 'info');
                return;
            }
            btn.dataset.busy = '1';
            if (window.ScoreTenantSpinner) window.ScoreTenantSpinner.start(btn);
            btn.disabled = true;
            if (statusEl) statusEl.textContent = 'Submitting portrait to ATG Neural GPU worker…';

            try {
                const token = document.querySelector('input[name="token"]')?.value ||
                    document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const res = await fetch('/api/emoji/talking-avatar/render', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({
                        token: token,
                        csrf_token: token,
                        image_data_url: canvas.toDataURL('image/png'),
                        script_text: scriptText,
                        audio_data_url: audioDataUrl,
                        voice_id: voiceEl ? voiceEl.value : 'bf_emma',
                        expression_preset: presetEl ? presetEl.value : 'natural',
                    })
                }).then(r => r.json());

                const payload = res && res.data ? res.data : res;
                if (!res || res.success === false) {
                    throw new Error((res && res.message) || (res && res.error) || 'Could not queue render.');
                }
                if (payload.video_url) {
                    showResultVideo(payload.video_url);
                    if (statusEl) statusEl.textContent = payload.message || 'Ready!';
                } else if (payload.sidecar_online && payload.job_id) {
                    if (statusEl) statusEl.textContent = payload.message || 'Rendering on GPU…';
                    await pollStatus(payload.job_id);
                } else {
                    if (statusEl) statusEl.textContent = 'GPU worker offline — rendering locally with ATG Mesh Puppet…';
                    const localUrl = await renderBrowserTalkingFallback(canvas, presetEl ? presetEl.value : 'natural', audioDataUrl);
                    showResultVideo(localUrl);
                    if (statusEl) statusEl.textContent = '✅ Your animated talking video is ready (local ATG engine)!';
                }
            } catch (err) {
                if (statusEl) statusEl.textContent = String(err && err.message || err);
                if (window.Swal) window.Swal.fire({ icon: 'error', title: 'Talking movie error', text: String(err && err.message || err) });
            } finally {
                btn.dataset.busy = '';
                btn.disabled = false;
                if (window.ScoreTenantSpinner) window.ScoreTenantSpinner.stop(btn);
            }
        });
    })();

    (() => {
        const genBtn = document.getElementById('atgGenerateLivingVideoBtn');
        const waStoryBtn = document.getElementById('atgLivingWaStoryBtn');
        const presetSel = document.getElementById('atgLivingVideoPresetSelect');
        const groupPillsWrap = document.getElementById('atgGroupActionPills');
        const groupPillBtns = groupPillsWrap ? Array.from(groupPillsWrap.querySelectorAll('[data-atg-group-preset]')) : [];
        const formatSel = document.getElementById('atgLivingFormatSelect');
        const groupChk = document.getElementById('atgLivingGroupCheck');
        const recVoiceBtn = document.getElementById('atgLivingRecordVoiceBtn');
        const audioUploadEl = document.getElementById('atgLivingAudioInput');
        const clearVoiceBtn = document.getElementById('atgLivingClearVoiceBtn');
        const voiceNameEl = document.getElementById('atgLivingVoiceName');
        const voicePreviewEl = document.getElementById('atgLivingVoicePreview');
        const tributeInputEl = document.getElementById('atgLivingTributeInput');
        const musicBedSel = document.getElementById('atgLivingMusicBedSelect');
        const restoreChk = document.getElementById('atgLivingRestoreCheck');
        const burnCaptionsChk = document.getElementById('atgLivingBurnCaptionsCheck');
        const cinemaZoomChk = document.getElementById('atgLivingCinemaZoomCheck');
        const statusEl = document.getElementById('atgLivingVideoStatusMsg');
        const wrapEl = document.getElementById('atgLivingVideoResultWrap');
        const videoEl = document.getElementById('atgLivingVideoPlayer');
        const unmuteBtn = document.getElementById('atgLivingVideoUnmuteBtn');
        const dlLink = document.getElementById('atgLivingVideoDownloadLink');
        const shareVideoBtn = document.getElementById('atgLivingVideoShareBtn');
        const feedPostBtn = document.getElementById('atgLivingVideoFeedBtn');
        const setProfileBtn = document.getElementById('atgSetLivingAvatarBtn');
        const closeBtn = document.getElementById('atgLivingVideoCloseBtn');
        if (!genBtn) return;

        if (unmuteBtn && videoEl) {
            unmuteBtn.addEventListener('click', () => {
                videoEl.muted = false;
                videoEl.play().catch(() => {});
                unmuteBtn.hidden = true;
            });
        }

        let ownVoiceBase64 = '';
        let mediaRec = null;
        let recChunks = [];
        let recTimer = null;
        let recSec = 0;

        const setOwnVoice = (label, blobOrFile) => {
            const reader = new FileReader();
            reader.onload = () => { ownVoiceBase64 = String(reader.result || ''); };
            reader.readAsDataURL(blobOrFile);
            if (voicePreviewEl) {
                voicePreviewEl.src = URL.createObjectURL(blobOrFile);
                voicePreviewEl.hidden = false;
            }
            if (voiceNameEl) voiceNameEl.textContent = '🎙️ ' + label;
            if (clearVoiceBtn) clearVoiceBtn.hidden = false;
            if (presetSel) presetSel.value = 'talk_tribute';
        };

        const clearOwnVoice = () => {
            ownVoiceBase64 = '';
            if (audioUploadEl) audioUploadEl.value = '';
            if (voiceNameEl) voiceNameEl.textContent = '';
            if (clearVoiceBtn) clearVoiceBtn.hidden = true;
            if (voicePreviewEl) {
                voicePreviewEl.pause();
                voicePreviewEl.removeAttribute('src');
                voicePreviewEl.hidden = true;
            }
        };

        if (clearVoiceBtn) clearVoiceBtn.addEventListener('click', clearOwnVoice);

        if (audioUploadEl) {
            audioUploadEl.addEventListener('change', (e) => {
                const file = e.target.files && e.target.files[0];
                if (file) setOwnVoice(file.name, file);
            });
        }

        if (recVoiceBtn && navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
            recVoiceBtn.addEventListener('click', () => {
                if (mediaRec && mediaRec.state === 'recording') {
                    mediaRec.stop();
                    return;
                }
                navigator.mediaDevices.getUserMedia({ audio: true }).then((stream) => {
                    recChunks = [];
                    recSec = 0;
                    const candidates = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg'];
                    const mime = (typeof MediaRecorder !== 'undefined' && typeof MediaRecorder.isTypeSupported === 'function')
                        ? (candidates.find(m => MediaRecorder.isTypeSupported(m)) || '')
                        : '';
                    mediaRec = mime ? new MediaRecorder(stream, { mimeType: mime }) : new MediaRecorder(stream);
                    mediaRec.ondataavailable = (ev) => { if (ev.data && ev.data.size > 0) recChunks.push(ev.data); };
                    mediaRec.onstop = () => {
                        if (recTimer) { clearInterval(recTimer); recTimer = null; }
                        recVoiceBtn.textContent = '🎙️ Record My Voice';
                        stream.getTracks().forEach(t => t.stop());
                        const finalMime = (mediaRec && mediaRec.mimeType) || mime || 'audio/webm';
                        const blob = new Blob(recChunks, { type: finalMime });
                        setOwnVoice('Recorded voice (' + Math.max(1, recSec) + 's)', blob);
                    };
                    mediaRec.start(250);
                    recVoiceBtn.textContent = '⏹️ Stop (0:00 / 0:30)';
                    recTimer = setInterval(() => {
                        recSec++;
                        const s = recSec < 10 ? ('0' + recSec) : String(recSec);
                        recVoiceBtn.textContent = '⏹️ Stop (0:' + s + ' / 0:30)';
                        if (recSec >= 30 && mediaRec && mediaRec.state === 'recording') mediaRec.stop();
                    }, 1000);
                }).catch(() => {
                    if (window.swalToast) window.swalToast('Microphone permission is required to record your own voice.', 'error');
                });
            });
        }

        if (closeBtn && wrapEl && videoEl) {
            closeBtn.addEventListener('click', () => {
                videoEl.pause();
                wrapEl.hidden = true;
            });
        }

        const parseSafeJsonResponse = async (r, fallbackErr) => {
            const txt = await r.text();
            let body = {};
            if (txt) {
                try { body = JSON.parse(txt); } catch (_) { body = {}; }
            }
            if (!r.ok) {
                const msg = (body && (body.error || body.message))
                    || (r.status === 413 ? 'Selected photo is too large. Please try a smaller photo.' : (fallbackErr + ' (HTTP ' + r.status + ').'));
                const err = new Error(msg);
                err.status = r.status;
                throw err;
            }
            return body;
        };

        const pollJob = async (jobId) => {
            let transientErrors = 0;
            for (let i = 0; i < 60; i++) {
                await new Promise(r => setTimeout(r, 1500));
                let data;
                try {
                    const resp = await fetch('/api/heirloom/video-status/' + encodeURIComponent(jobId), {
                        credentials: 'same-origin',
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    data = await parseSafeJsonResponse(resp, 'Status check failed');
                    transientErrors = 0;
                } catch (err) {
                    transientErrors += 1;
                    if (transientErrors <= 3 && !(err && err.status >= 400 && err.status < 500)) {
                        continue;
                    }
                    throw err;
                }
                if (data && data.progress_label && data.status === 'processing') {
                    const pct = typeof data.progress_percent === 'number' ? (' (' + data.progress_percent + '%)') : '';
                    setStudioStatus(data.progress_label + pct, true);
                }
                if (data && data.status === 'completed') return data;
                if (data && data.status === 'failed') throw new Error(data.error || 'Living video generation failed.');
            }
            throw new Error('Timed out waiting for Living Motion video.');
        };

        let lastGeneratedUrl = '';
        let lastGeneratedPosterUrl = '';
        let lastGeneratedPreset = 'warm_smile';
        let lastGeneratedFormat = 'portrait';
        let lastGeneratedFingerprint = '';
        let rawUploadedPhotoDataUrl = '';
        let cachedUploadedFaceBoxes = [];
        let cachedUploadedFaceBoxesSource = '';
        let uploadReadPromise = null;

        const STUDIO_GROUP_ACTION_PRESETS = [
            'group_warm_smiles',
            'group_joyful_laugh',
            'group_loving_gaze',
            'group_lean_celebrate'
        ];
        const isStudioGroupPreset = (val) => {
            const key = String(val || '');
            return STUDIO_GROUP_ACTION_PRESETS.includes(key)
                || key === 'group_celebration'
                || key === 'group_photo'
                || key.indexOf('group_') === 0;
        };

        const syncStudioGroupPillActive = (activeVal) => {
            const chosen = STUDIO_GROUP_ACTION_PRESETS.includes(activeVal) ? activeVal : 'group_warm_smiles';
            groupPillBtns.forEach((btn) => {
                const isMatch = btn.getAttribute('data-atg-group-preset') === chosen;
                btn.classList.toggle('is-active', isMatch);
                btn.setAttribute('aria-pressed', isMatch ? 'true' : 'false');
                btn.setAttribute('aria-checked', isMatch ? 'true' : 'false');
            });
        };

        const syncStudioGroupActionUi = (isGroupMode, preferredPreset) => {
            const on = Boolean(isGroupMode);
            if (groupChk && groupChk.checked !== on) {
                groupChk.checked = on;
            }
            if (groupPillsWrap) {
                groupPillsWrap.hidden = !on;
            }
            if (on) {
                const currentVal = presetSel ? presetSel.value : '';
                const target = (preferredPreset && STUDIO_GROUP_ACTION_PRESETS.includes(preferredPreset))
                    ? preferredPreset
                    : (STUDIO_GROUP_ACTION_PRESETS.includes(currentVal) ? currentVal : 'group_warm_smiles');
                if (presetSel) {
                    const hasOpt = Array.from(presetSel.options || []).some(o => o.value === target);
                    if (hasOpt) presetSel.value = target;
                }
                syncStudioGroupPillActive(target);
            } else if (presetSel && isStudioGroupPreset(presetSel.value)) {
                presetSel.value = 'warm_smile';
            }
        };

        const photoUploadInput = document.getElementById('atgPhotoUploadInput');
        if (photoUploadInput) {
            photoUploadInput.addEventListener('change', () => {
                const file = photoUploadInput.files && photoUploadInput.files[0];
                if (!file) return;
                rawUploadedPhotoDataUrl = '';
                cachedUploadedFaceBoxes = [];
                cachedUploadedFaceBoxesSource = '';
                syncStudioGroupActionUi(false);
                uploadReadPromise = new Promise((resolve) => {
                    const fr = new FileReader();
                    fr.onerror = () => resolve();
                    fr.onload = () => {
                        const dataUrl = typeof fr.result === 'string' ? fr.result : '';
                        if (!dataUrl) {
                            resolve();
                            return;
                        }
                        const isHeic = /\.(heic|heif)$/i.test(file.name || '') || /heic|heif/i.test(file.type || '');
                        if (isHeic) {
                            rawUploadedPhotoDataUrl = dataUrl;
                            resolve();
                            return;
                        }
                        const img = new Image();
                        img.onerror = () => {
                            rawUploadedPhotoDataUrl = dataUrl;
                            resolve();
                        };
                        img.onload = () => {
                            try {
                                const sw = img.naturalWidth || 768;
                                const sh = img.naturalHeight || 576;
                                const aspect = sw / Math.max(1, sh);
                                const c = document.createElement('canvas');
                                if (aspect >= 1.0) {
                                    c.width = 768;
                                    c.height = Math.max(320, Math.min(768, Math.round((768 / aspect) / 16) * 16));
                                } else {
                                    c.height = 640;
                                    c.width = Math.max(320, Math.min(768, Math.round((640 * aspect) / 16) * 16));
                                }
                                const cctx = c.getContext('2d');
                                if (cctx) {
                                    cctx.drawImage(img, 0, 0, c.width, c.height);
                                    rawUploadedPhotoDataUrl = c.toDataURL('image/jpeg', 0.92);
                                }
                            } catch (_) {
                                rawUploadedPhotoDataUrl = dataUrl;
                            }
                            resolve();
                            if (rawUploadedPhotoDataUrl) {
                                resolveStudioFaceBoxes(rawUploadedPhotoDataUrl).then((boxes) => {
                                    cachedUploadedFaceBoxes = sanitiseStudioFaceBoxes(boxes);
                                    cachedUploadedFaceBoxesSource = rawUploadedPhotoDataUrl;
                                    if (cachedUploadedFaceBoxes.length >= 2) {
                                        syncStudioGroupActionUi(true, 'group_warm_smiles');
                                    } else if (cachedUploadedFaceBoxes.length === 1) {
                                        syncStudioGroupActionUi(false);
                                    }
                                }).catch(() => {});
                            }
                        };
                        img.src = dataUrl;
                    };
                    fr.readAsDataURL(file);
                });
            });
        }

        const useProfilePhotoBtn = document.getElementById('atgUseCurrentProfilePhotoBtn');
        if (useProfilePhotoBtn) {
            useProfilePhotoBtn.addEventListener('click', () => {
                rawUploadedPhotoDataUrl = '';
                cachedUploadedFaceBoxes = [];
                cachedUploadedFaceBoxesSource = '';
                syncStudioGroupActionUi(false);
            });
        }

        groupPillBtns.forEach((btn) => {
            btn.addEventListener('click', () => {
                const chosen = btn.getAttribute('data-atg-group-preset') || 'group_warm_smiles';
                syncStudioGroupActionUi(true, chosen);
            });
        });

        if (groupChk) {
            groupChk.addEventListener('change', () => {
                syncStudioGroupActionUi(Boolean(groupChk.checked));
            });
        }

        if (presetSel) {
            presetSel.addEventListener('change', () => {
                const val = presetSel.value || '';
                if (STUDIO_GROUP_ACTION_PRESETS.includes(val)) {
                    syncStudioGroupActionUi(true, val);
                } else if (val === 'group_celebration' || val === 'group_photo') {
                    syncStudioGroupActionUi(true, 'group_warm_smiles');
                } else if (val === 'warm_lean_in' || val === 'warm_embrace') {
                    if (groupChk) groupChk.checked = true;
                    if (groupPillsWrap) groupPillsWrap.hidden = false;
                }
            });
        }

        const sanitiseStudioFaceBoxes = (boxes) => {
            if (!Array.isArray(boxes)) return [];
            const clean = [];
            for (let i = 0; i < boxes.length && clean.length < 10; i++) {
                const b = boxes[i];
                if (!b || typeof b !== 'object') continue;
                let x = Number(b.x);
                let y = Number(b.y);
                let w = Number(b.w !== undefined ? b.w : b.width);
                let h = Number(b.h !== undefined ? b.h : b.height);
                if (!isFinite(x) || !isFinite(y) || !isFinite(w) || !isFinite(h)) continue;
                if (w <= 0.01 || h <= 0.01) continue;
                x = Math.max(0, Math.min(0.98, x));
                y = Math.max(0, Math.min(0.98, y));
                w = Math.max(0.02, Math.min(1 - x, w));
                h = Math.max(0.02, Math.min(1 - y, h));
                const rw = Number(w.toFixed(4));
                const rh = Number(h.toFixed(4));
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
        };

        const resolveStudioFaceBoxes = async (src) => {
            const Engine = window.AtgLivingMotionEngine;
            if (!Engine || typeof Engine.detectFaceBoxesFromImage !== 'function' || !src) {
                return [];
            }
            try {
                const detected = await Promise.race([
                    Engine.detectFaceBoxesFromImage(src, 10),
                    new Promise((resolve) => setTimeout(() => resolve([]), 4000))
                ]);
                return sanitiseStudioFaceBoxes(detected);
            } catch (_) {
                return [];
            }
        };

        window.addEventListener('atg:studio-photo-loaded', () => {
            const stageCanvas = document.getElementById('atgPhotoBeforeCanvas') || document.getElementById('atgPhotoLivingCanvas');
            const detectTarget = rawUploadedPhotoDataUrl || stageCanvas;
            if (!detectTarget) return;
            resolveStudioFaceBoxes(detectTarget).then((boxes) => {
                if (Array.isArray(boxes) && boxes.length >= 2) {
                    syncStudioGroupActionUi(true, 'group_warm_smiles');
                } else if (Array.isArray(boxes) && boxes.length === 1 && !rawUploadedPhotoDataUrl) {
                    syncStudioGroupActionUi(false);
                }
            }).catch(() => {});
        });

        const computeStudioFingerprint = (chosenFormat) => {
            const preset = presetSel ? presetSel.value : 'warm_smile';
            const isGroup = Boolean((groupChk && groupChk.checked) || isStudioGroupPreset(preset));
            return [
                isGroup && rawUploadedPhotoDataUrl ? ('raw:' + rawUploadedPhotoDataUrl.length) : 'stage',
                preset,
                isGroup ? 'g1' : 'g0',
                chosenFormat,
                tributeInputEl ? tributeInputEl.value.trim() : '',
                String(ownVoiceBase64.length),
                musicBedSel ? musicBedSel.value : 'none',
                restoreChk && restoreChk.checked ? 'r1' : 'r0',
                !burnCaptionsChk || burnCaptionsChk.checked ? 'b1' : 'b0',
                !cinemaZoomChk || cinemaZoomChk.checked ? 'c1' : 'c0'
            ].join('|');
        };

        const setStudioStatus = (text, spinning) => {
            if (!statusEl) return;
            statusEl.textContent = '';
            if (!text) return;
            if (spinning) {
                const sp = document.createElement('span');
                sp.className = 'st-spinner-border';
                sp.style.width = '1em';
                sp.style.height = '1em';
                sp.setAttribute('aria-hidden', 'true');
                statusEl.appendChild(sp);
            }
            const span = document.createElement('span');
            span.textContent = text;
            statusEl.appendChild(span);
        };

        const shareStudioVideoUrl = async (url, filename, caption) => {
            if (!url) return;
            if (window.AtgLivingMotionShare && typeof window.AtgLivingMotionShare.shareVideoFile === 'function') {
                await window.AtgLivingMotionShare.shareVideoFile(url, {
                    filename: filename,
                    title: 'Living Motion Video — myfamilyplatform.com',
                    caption: caption
                });
                return;
            }
            const dlHref = url.indexOf('blob:') === 0
                ? url
                : '/api/heirloom/download-video?url=' + encodeURIComponent(url) + '&filename=' + encodeURIComponent(filename);
            const a = document.createElement('a');
            a.href = dlHref;
            a.download = filename;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            if (window.swalToast) window.swalToast('Living Motion MP4 downloaded — ready to share!', 'success');
        };

        const runStudioGeneration = async (overrideFormat, overrideOptions) => {
            if (genBtn.dataset.busy === '1') return null;
            const canvas = document.getElementById('atgPhotoLivingCanvas');
            if (!canvas) return null;

            const genOpts = overrideOptions || {};
            const origGenHtml = genBtn.innerHTML;
            const origWaHtml = waStoryBtn ? waStoryBtn.innerHTML : '';
            const chosenFormat = overrideFormat || (formatSel ? formatSel.value : 'portrait');
            const preset = presetSel ? presetSel.value : 'warm_smile';
            const isMultiFacePreset = isStudioGroupPreset(preset)
                || preset === 'warm_lean_in'
                || preset === 'warm_embrace';
            const isGroup = Boolean((groupChk && groupChk.checked) || isMultiFacePreset);
            const reqFp = computeStudioFingerprint(chosenFormat);

            genBtn.dataset.busy = '1';
            genBtn.disabled = true;
            genBtn.setAttribute('aria-busy', 'true');
            if (overrideFormat === 'story_9_16' && waStoryBtn) {
                waStoryBtn.disabled = true;
                waStoryBtn.setAttribute('aria-busy', 'true');
                waStoryBtn.innerHTML = '<span class="st-spinner-border me-2" role="status" aria-hidden="true"></span><span>Building 9:16 Story…</span>';
            } else {
                genBtn.innerHTML = '<span class="st-spinner-border me-2" role="status" aria-hidden="true"></span><span>Generating video…</span>';
                if (waStoryBtn) waStoryBtn.disabled = true;
            }

            setStudioStatus(
                chosenFormat === 'story_9_16'
                    ? 'Compiling 9:16 WhatsApp Story MP4 (usually 10–25s)…'
                    : (isGroup ? 'Animating subtle group micro-expressions & camera push-in (10–25s)…' : 'Generating neural motion frames & MP4 video (10–25s)…'),
                true
            );
            if (statusEl && typeof statusEl.scrollIntoView === 'function') {
                statusEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }

            try {
                if (uploadReadPromise) {
                    try { await uploadReadPromise; } catch (_) {}
                }
                const token = document.querySelector('input[name="token"]')?.value ||
                    document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const beforeCanvas = document.getElementById('atgPhotoBeforeCanvas');
                const safeCanvasToDataUrl = (el) => {
                    if (!el || typeof el.toDataURL !== 'function') return '';
                    try { return el.toDataURL('image/jpeg', 0.92); } catch (_) { return ''; }
                };
                const detectTarget = genOpts.imageSource
                    || rawUploadedPhotoDataUrl
                    || beforeCanvas
                    || canvas;
                const preSuppliedBoxes = Array.isArray(genOpts.faceBoxes) ? sanitiseStudioFaceBoxes(genOpts.faceBoxes) : [];
                let detectedFaceBoxes = preSuppliedBoxes;
                if (detectedFaceBoxes.length === 0) {
                    if (rawUploadedPhotoDataUrl && cachedUploadedFaceBoxesSource === rawUploadedPhotoDataUrl && cachedUploadedFaceBoxes.length > 0) {
                        detectedFaceBoxes = cachedUploadedFaceBoxes;
                    } else {
                        detectedFaceBoxes = await resolveStudioFaceBoxes(detectTarget);
                    }
                }
                const effectiveGroup = Boolean(isGroup || detectedFaceBoxes.length >= 2);
                const effectivePreset = (effectiveGroup && !isStudioGroupPreset(preset) && preset !== 'warm_lean_in' && preset !== 'warm_embrace')
                    ? 'group_warm_smiles'
                    : preset;
                const imageSourcePayload = genOpts.imageSource
                    || ((effectiveGroup && rawUploadedPhotoDataUrl) ? rawUploadedPhotoDataUrl : '')
                    || safeCanvasToDataUrl(canvas)
                    || rawUploadedPhotoDataUrl
                    || safeCanvasToDataUrl(beforeCanvas)
                    || (canvas.dataset && canvas.dataset.profilePhoto ? canvas.dataset.profilePhoto : '');
                if (!imageSourcePayload) {
                    throw new Error('Please upload or choose a portrait photo first.');
                }
                const payloadFaceBoxes = detectedFaceBoxes;
                const payload = {
                    token: token,
                    csrf_token: token,
                    image_source: imageSourcePayload,
                    motion_preset: effectivePreset,
                    group_photo: effectiveGroup,
                    face_boxes: payloadFaceBoxes,
                    detected_faces_json: JSON.stringify(payloadFaceBoxes.map((b) => ({ x: b.x, y: b.y, width: b.w, height: b.h }))),
                    output_format: chosenFormat,
                    tribute_text: tributeInputEl ? tributeInputEl.value.trim() : '',
                    audio_base64: ownVoiceBase64,
                    music_bed: musicBedSel ? musicBedSel.value : 'none',
                    restore_vintage: Boolean(restoreChk && restoreChk.checked),
                    burn_captions: !burnCaptionsChk || Boolean(burnCaptionsChk.checked),
                    cinematic_polish: !cinemaZoomChk || Boolean(cinemaZoomChk.checked)
                };

                const resp = await fetch('/api/heirloom/generate-video', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify(payload)
                });
                let res = await parseSafeJsonResponse(resp, 'Unable to generate Living Motion video');

                if (!res || res.success === false) {
                    throw new Error((res && (res.error || res.message)) || 'Unable to generate Living Motion video.');
                }
                if (res.status === 'processing' && res.job_id) {
                    setStudioStatus('Rendering HD video with FFmpeg… almost ready!', true);
                    res = await pollJob(res.job_id);
                }

                if (res.video_url && videoEl && wrapEl) {
                    const dlName = 'living-motion-' + (chosenFormat === 'story_9_16' ? 'story-9x16-' : '') + preset + '.mp4';
                    const hasAudio = Boolean(res.audio_url || res.has_audio);
                    lastGeneratedUrl = res.video_url;
                    lastGeneratedPosterUrl = res.poster_url || '';
                    lastGeneratedPreset = preset;
                    lastGeneratedFormat = res.output_format || chosenFormat;
                    lastGeneratedFingerprint = reqFp;
                    videoEl.src = res.video_url;
                    if (res.poster_url) videoEl.poster = res.poster_url;
                    wrapEl.hidden = false;
                    if (unmuteBtn) unmuteBtn.hidden = true;
                    if (dlLink) {
                        dlLink.href = (window.AtgLivingMotionShare && typeof window.AtgLivingMotionShare.buildDownloadUrl === 'function')
                            ? window.AtgLivingMotionShare.buildDownloadUrl(res.video_url, dlName, false)
                            : ('/api/heirloom/download-video?url=' + encodeURIComponent(res.video_url) + '&filename=' + encodeURIComponent(dlName));
                        dlLink.download = dlName;
                    }
                    if (window.AtgLivingMotionShare && typeof window.AtgLivingMotionShare.prefetchVideoFile === 'function') {
                        window.AtgLivingMotionShare.prefetchVideoFile(res.video_url, dlName).catch(() => {});
                    }
                    if (window.AtgLivingMotionShare && typeof window.AtgLivingMotionShare.autoplayVideo === 'function') {
                        window.AtgLivingMotionShare.autoplayVideo(videoEl, hasAudio, (mutedFallback) => {
                            if (unmuteBtn) unmuteBtn.hidden = !mutedFallback;
                        });
                    } else {
                        videoEl.loop = !hasAudio;
                        videoEl.muted = !hasAudio;
                        videoEl.playsInline = true;
                        videoEl.play().catch(() => {
                            videoEl.muted = true;
                            if (unmuteBtn && hasAudio) unmuteBtn.hidden = false;
                            videoEl.play().catch(() => {});
                        });
                    }
                    const fastNote = res.keyframes_reused ? ' ⚡ Fast re-take (reused facial frames)' : '';
                    setStudioStatus('✅ Photo-to-video ready (' + (res.provider_label || 'ATG Neural Motion') + ')' + fastNote + '!', false);
                    if (typeof wrapEl.scrollIntoView === 'function') {
                        wrapEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }
                    if (window.swalToast) window.swalToast('Your Living Motion video is ready!', 'success');
                    return res;
                } else if (Array.isArray(res.keyframes) && res.keyframes.length > 0 && typeof window.AtgLivingMotionEngine === 'function') {
                    const tempCanvas = document.createElement('canvas');
                    tempCanvas.width = 512;
                    tempCanvas.height = 576;
                    const morph = new window.AtgLivingMotionEngine(tempCanvas);
                    await morph.loadKeyframeSequence(res.keyframes);
                    morph.setEmotionMode(preset);
                    if (res.viseme_timeline && typeof morph.setVisemeTimeline === 'function') {
                        morph.setVisemeTimeline(res.viseme_timeline);
                    }
                    morph.start();
                    const recorded = await morph.recordVideoBlob(4200, null);
                    morph.stop();
                    const blobUrl = URL.createObjectURL(recorded.blob);
                    lastGeneratedUrl = blobUrl;
                    lastGeneratedFormat = chosenFormat;
                    if (videoEl && wrapEl) {
                        videoEl.src = blobUrl;
                        videoEl.loop = true;
                        wrapEl.hidden = false;
                        if (dlLink) {
                            dlLink.href = blobUrl;
                            dlLink.download = 'living-motion-' + preset + '.' + recorded.extension;
                        }
                        videoEl.play().catch(() => {});
                        if (typeof wrapEl.scrollIntoView === 'function') {
                            wrapEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        }
                    }
                    setStudioStatus('✅ Photo-to-video ready (WebGL2 Delaunay Morph)!', false);
                    if (window.swalToast) window.swalToast('Your Living Motion video is ready!', 'success');
                    return { video_url: blobUrl, output_format: chosenFormat };
                } else {
                    throw new Error('No playable video frames were returned.');
                }
            } catch (err) {
                const msg = String((err && err.message) || err);
                setStudioStatus('⚠️ ' + msg, false);
                if (window.swalToast) window.swalToast(msg, 'error');
                return null;
            } finally {
                genBtn.dataset.busy = '';
                genBtn.disabled = false;
                genBtn.removeAttribute('aria-busy');
                genBtn.innerHTML = origGenHtml;
                if (waStoryBtn) {
                    waStoryBtn.disabled = false;
                    waStoryBtn.removeAttribute('aria-busy');
                    if (overrideFormat === 'story_9_16' && origWaHtml) {
                        waStoryBtn.innerHTML = origWaHtml;
                    }
                }
            }
        };

        genBtn.addEventListener('click', () => {
            runStudioGeneration();
        });

        if (shareVideoBtn) {
            shareVideoBtn.addEventListener('click', () => {
                if (!lastGeneratedUrl) return;
                const preset = presetSel ? presetSel.value : 'warm_smile';
                const cap = (tributeInputEl && tributeInputEl.value.trim()) || 'myfamilyplatform.com';
                const fname = 'living-motion-' + (lastGeneratedFormat === 'story_9_16' ? 'story-9x16-' : '') + preset + '.mp4';
                shareStudioVideoUrl(lastGeneratedUrl, fname, cap);
            });
        }

        if (feedPostBtn) {
            feedPostBtn.addEventListener('click', async () => {
                if (!lastGeneratedUrl || feedPostBtn.disabled) return;
                const origHtml = feedPostBtn.innerHTML;
                feedPostBtn.innerHTML = '<span class="st-spinner-border me-2" role="status" aria-hidden="true"></span><span>Sharing to Feed…</span>';
                feedPostBtn.disabled = true;
                try {
                    const token = document.querySelector('input[name="token"]')?.value ||
                        document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                    const typedTribute = tributeInputEl ? tributeInputEl.value.trim() : '';
                    const caption = typedTribute
                        ? '🎬 "' + typedTribute + '" — myfamilyplatform.com ✨'
                        : '🎬 Living Motion portrait — myfamilyplatform.com ✨';
                    const out = await fetch('/api/heirloom/publish-to-feed', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
                        body: JSON.stringify({
                            token: token,
                            csrf_token: token,
                            video_url: lastGeneratedUrl,
                            caption: caption,
                            mode_label: 'Living Motion Video'
                        })
                    }).then(r => r.json());
                    if (!out || out.success === false) {
                        throw new Error((out && (out.error || out.message)) || 'Unable to post Living Motion video to feed.');
                    }
                    setStudioStatus('✅ Posted to your Family Feed!', false);
                    if (window.swalToast) window.swalToast('Living Motion video posted to your Family Feed!', 'success');
                } catch (err) {
                    if (window.swalToast) window.swalToast(String((err && err.message) || err), 'error');
                } finally {
                    feedPostBtn.disabled = false;
                    feedPostBtn.innerHTML = origHtml;
                }
            });
        }

        if (setProfileBtn) {
            setProfileBtn.addEventListener('click', async () => {
                if (!lastGeneratedUrl || setProfileBtn.disabled) return;
                const origHtml = setProfileBtn.innerHTML;
                setProfileBtn.innerHTML = '<span class="st-spinner-border me-2" role="status" aria-hidden="true"></span><span>Saving Profile…</span>';
                setProfileBtn.disabled = true;
                try {
                    const token = document.querySelector('input[name="token"]')?.value ||
                        document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                    const out = await fetch('/api/heirloom/set-profile-video', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
                        body: JSON.stringify({
                            token: token,
                            csrf_token: token,
                            video_url: lastGeneratedUrl,
                            poster_url: lastGeneratedPosterUrl,
                            motion_preset: lastGeneratedPreset
                        })
                    }).then(r => r.json());
                    if (!out || out.success === false) {
                        throw new Error((out && (out.error || out.message)) || 'Unable to save Living Motion profile picture.');
                    }
                    setStudioStatus('✅ Set as your Living Motion Profile Picture! Open Profile or Feed to see it live.', false);
                    if (window.swalToast) window.swalToast('Living Motion Profile Picture is now live on your profile and feed posts!', 'success');
                } catch (err) {
                    if (window.swalToast) window.swalToast(String((err && err.message) || err), 'error');
                } finally {
                    setProfileBtn.disabled = false;
                    setProfileBtn.innerHTML = origHtml;
                }
            });
        }

        if (waStoryBtn) {
            waStoryBtn.addEventListener('click', async () => {
                if (waStoryBtn.dataset.busy === '1' || genBtn.dataset.busy === '1') return;
                waStoryBtn.dataset.busy = '1';
                if (formatSel) formatSel.value = 'story_9_16';
                try {
                    const wantedFp = computeStudioFingerprint('story_9_16');
                    const res = (lastGeneratedUrl && lastGeneratedFormat === 'story_9_16' && lastGeneratedFingerprint === wantedFp)
                        ? { video_url: lastGeneratedUrl }
                        : await runStudioGeneration('story_9_16');
                    const url = (res && res.video_url) || lastGeneratedUrl;
                    if (url) {
                        const preset = presetSel ? presetSel.value : 'warm_smile';
                        const cap = (tributeInputEl && tributeInputEl.value.trim()) || 'myfamilyplatform.com';
                        await shareStudioVideoUrl(url, 'family-story-9x16-' + preset + '.mp4', cap);
                    }
                } finally {
                    waStoryBtn.dataset.busy = '';
                }
            });
        }

        window.__atgRunLivingMotionFromRestored = async function (opts) {
            const cfg = opts || {};
            if (!cfg.restoredUrl) return;
            rawUploadedPhotoDataUrl = cfg.restoredUrl;
            const restoreUrlParam = cfg.restoredUrl;
            cachedUploadedFaceBoxes = sanitiseStudioFaceBoxes(cfg.faceBoxes);
            cachedUploadedFaceBoxesSource = restoreUrlParam;
            if (window.AtgEmojiEngine && typeof window.AtgEmojiEngine.loadPhotoFromUrl === 'function') {
                window.AtgEmojiEngine.loadPhotoFromUrl(restoreUrlParam, false);
            }
            const photoTabBtn = document.querySelector('.atg-tab-btn[data-atg-tab="photo-avatar-tab"]');
            switchAtgTab('photo-avatar-tab', photoTabBtn);

            const faceCount = parseInt(cfg.faceCount || 0, 10) || (Array.isArray(cfg.faceBoxes) ? cfg.faceBoxes.length : 1);
            const recPreset = cfg.recommendedPreset || 'vintage_heirloom';
            const targetPreset = faceCount >= 2
                ? (STUDIO_GROUP_ACTION_PRESETS.includes(recPreset) ? recPreset : 'group_warm_smiles')
                : recPreset;
            if (faceCount >= 2) {
                syncStudioGroupActionUi(true, targetPreset);
            } else {
                syncStudioGroupActionUi(false);
                if (presetSel) {
                    const hasOpt = Array.from(presetSel.options || []).some(o => o.value === targetPreset);
                    presetSel.value = hasOpt ? targetPreset : 'vintage_heirloom';
                }
            }
            if (restoreChk) {
                restoreChk.checked = false;
            }
            setStudioStatus('Restored portrait loaded — bringing it to life with Living Motion…', true);
            await runStudioGeneration(null, {
                imageSource: restoreUrlParam,
                faceBoxes: Array.isArray(cfg.faceBoxes) ? cfg.faceBoxes : []
            });
        };

        const openRestoreBtn = document.getElementById('atgOpenRestorePhotoBtn');
        const atgRestoreCtrl = (window.HeritageRestoreWidget && typeof window.HeritageRestoreWidget.mount === 'function')
            ? window.HeritageRestoreWidget.mount({
                prefix: 'atgRestore',
                hasContextImage: function () {
                    return Boolean(rawUploadedPhotoDataUrl || document.getElementById('atgPhotoLivingCanvas'));
                },
                getContextImageSource: function () {
                    if (rawUploadedPhotoDataUrl) {
                        return { source: rawUploadedPhotoDataUrl, label: 'Current Studio Portrait' };
                    }
                    const canvas = document.getElementById('atgPhotoLivingCanvas');
                    if (canvas) {
                        try {
                            return { source: canvas.toDataURL('image/jpeg', 0.92), label: 'Current Studio Portrait' };
                        } catch (_) {}
                        if (canvas.dataset && canvas.dataset.profilePhoto) {
                            return { source: canvas.dataset.profilePhoto, label: 'Profile Photo' };
                        }
                    }
                    return null;
                },
                onUseAsAvatar: function (restoredUrl, restoredResult) {
                    rawUploadedPhotoDataUrl = restoredUrl;
                    const photoTabBtn = document.querySelector('.atg-tab-btn[data-atg-tab="photo-avatar-tab"]');
                    switchAtgTab('photo-avatar-tab', photoTabBtn);
                    const restoredFaceCount = parseInt((restoredResult && restoredResult.face_count) || 0, 10)
                        || (restoredResult && Array.isArray(restoredResult.face_boxes) ? restoredResult.face_boxes.length : 0);
                    if (restoredFaceCount >= 2) {
                        syncStudioGroupActionUi(true, 'group_warm_smiles');
                    } else if (restoredFaceCount === 1) {
                        syncStudioGroupActionUi(false);
                    }
                    if (window.AtgEmojiEngine && typeof window.AtgEmojiEngine.loadPhotoFromUrl === 'function') {
                        window.AtgEmojiEngine.loadPhotoFromUrl(restoredUrl, true);
                    }
                    const stageCard = document.getElementById('atgPhotoStageCard');
                    if (stageCard && typeof stageCard.scrollIntoView === 'function') {
                        try { stageCard.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); } catch (_) {}
                    }
                    if (window.swalToast) window.swalToast('Restored portrait loaded into Avatar Studio!', 'success');
                },
                onMakeItMove: function (payload) {
                    return window.__atgRunLivingMotionFromRestored(payload);
                }
            })
            : null;

        if (openRestoreBtn) {
            openRestoreBtn.addEventListener('click', function () {
                const restoreTabBtn = document.querySelector('.atg-tab-btn[data-atg-tab="restore-photo-tab"]');
                switchAtgTab('restore-photo-tab', restoreTabBtn);
                if (atgRestoreCtrl && typeof atgRestoreCtrl.refreshContextButton === 'function') {
                    atgRestoreCtrl.refreshContextButton();
                }
            });
        }
    })();
</script>
@endsection
