@php
    $hasPendingReel = !empty($pendingWeeklyReel);
    $reel = $pendingWeeklyReel ?? null;
    $storyboard = $reel['storyboard'] ?? [];
    $scenes = $storyboard['scenes'] ?? [];
    $audioUrl = $reel['audio_url'] ?? '/public/audio/reels/library/acoustic_warmth.wav';
    $musicTitle = $reel['music_title'] ?? 'Acoustic Warmth (Family Highlights)';
    $reelId = $reel['id'] ?? 0;
    $reelTitle = $reel['title'] ?? 'Our Family Fun Facts';
    $duration = $reel['duration_seconds'] ?? 35;
    $scenesJson = json_encode($scenes, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?: '[]';
@endphp

@if($hasPendingReel)

<div id="weeklyReelApprovalCard"
     x-data="weeklyReelPlayer({{ (int)$reelId }}, {{ $scenesJson }}, '{{ addslashes((string)$audioUrl) }}')"
     x-show="visible"
     x-cloak
     class="card mb-4 shadow-sm border-0 weekly-reel-card">

    <!-- Header Banner -->
    <div class="px-3 px-md-4 pt-3 pb-2 d-flex align-items-center justify-content-between flex-wrap gap-2 border-bottom weekly-reel-header">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="badge rounded-pill px-3 py-2 text-white fw-bold"
                  style="background: linear-gradient(135deg, #b8202c 0%, #8b131d 100%); font-size: 0.75rem; letter-spacing: 0.04em; white-space: nowrap; flex-shrink: 0;">
                <i class="bi bi-stars me-1" aria-hidden="true"></i> WEEKLY FUN FACTS ({{ (int)$duration }}s)
            </span>
            <span class="text-muted small fw-medium">60fps Motion Presentation</span>
        </div>

        <!-- Aspect Ratio Switcher (16:9 & 9:16) + Refresh + Dismiss -->
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <div class="btn-group" role="group" aria-label="Presentation aspect ratio">
                <button type="button"
                        @click="setAspectRatio('16:9')"
                        :class="aspectRatio === '16:9' ? 'btn btn-sm btn-primary fw-bold' : 'btn btn-sm btn-outline-secondary fw-medium'"
                        style="min-height: 44px; min-width: 44px; white-space: nowrap; flex-shrink: 0;">
                    16:9
                </button>
                <button type="button"
                        @click="setAspectRatio('9:16')"
                        :class="aspectRatio === '9:16' ? 'btn btn-sm btn-primary fw-bold' : 'btn btn-sm btn-outline-secondary fw-medium'"
                        style="min-height: 44px; min-width: 44px; white-space: nowrap; flex-shrink: 0;">
                    9:16
                </button>
            </div>

            <button type="button"
                    @click="regenerateReel($event)"
                    data-spin="true"
                    class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1"
                    title="Refresh weekly fun facts"
                    style="min-height: 44px; min-width: 44px; white-space: nowrap; flex-shrink: 0;">
                <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
                <span class="d-none d-sm-inline">Refresh</span>
            </button>

            <button type="button"
                    @click="dismissReel()"
                    class="btn btn-sm btn-link text-muted p-1 d-inline-flex align-items-center justify-content-center"
                    title="Dismiss for this week"
                    aria-label="Dismiss weekly fun facts"
                    style="min-width: 44px; min-height: 44px; text-decoration: none; flex-shrink: 0;">
                <i class="bi bi-x-lg" aria-hidden="true"></i>
            </button>
        </div>
    </div>

    <!-- 60fps Canvas Motion Stage -->
    <div class="weekly-reel-stage-wrap">
        <div class="weekly-reel-canvas-frame" :class="aspectRatio === '9:16' ? 'ratio-9-16' : 'ratio-16-9'">
            <canvas x-ref="motionCanvas" class="w-100 h-100 d-block"></canvas>

            <!-- Audio Track (Optional Background Music) -->
            <audio x-ref="audioTrack" preload="none" loop>
                <source :src="audioUrl" type="audio/wav">
                <source :src="audioUrl" type="audio/mpeg">
            </audio>
        </div>
    </div>

    <!-- Transport & Scene Scrubber -->
    <div class="px-3 px-md-4 py-2 bg-dark text-white d-flex align-items-center justify-content-between flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2">
            <button type="button"
                    @click="prevScene()"
                    class="btn btn-sm btn-outline-light rounded-circle d-inline-flex align-items-center justify-content-center"
                    style="min-width: 44px; min-height: 44px; flex-shrink: 0;"
                    aria-label="Previous scene">
                <i class="bi bi-chevron-left" aria-hidden="true"></i>
            </button>
            <button type="button"
                    @click="togglePlay()"
                    class="btn btn-sm btn-light text-dark rounded-circle fw-bold d-inline-flex align-items-center justify-content-center"
                    style="min-width: 44px; min-height: 44px; flex-shrink: 0;"
                    aria-label="Play or pause presentation">
                <i :class="isPlaying ? 'bi bi-pause-fill' : 'bi bi-play-fill'" aria-hidden="true"></i>
            </button>
            <button type="button"
                    @click="nextScene()"
                    class="btn btn-sm btn-outline-light rounded-circle d-inline-flex align-items-center justify-content-center"
                    style="min-width: 44px; min-height: 44px; flex-shrink: 0;"
                    aria-label="Next scene">
                <i class="bi bi-chevron-right" aria-hidden="true"></i>
            </button>
            <span class="small font-monospace text-white-50 ms-1" x-text="timecodeLabel">00.0s</span>
        </div>

        <div class="d-flex align-items-center gap-2 flex-wrap">
            <button type="button"
                    @click="toggleSfx()"
                    class="btn btn-sm btn-outline-light rounded-pill px-3 d-inline-flex align-items-center gap-1"
                    style="min-height: 44px; white-space: nowrap; flex-shrink: 0;"
                    :aria-label="(sfxEnabled ? 'SFX On' : 'SFX Off') + ' — Toggle motion sound effects'"
                    aria-label="SFX Off — Toggle motion sound effects">
                <i :class="sfxEnabled ? 'bi bi-volume-up-fill' : 'bi bi-volume-mute-fill'" aria-hidden="true"></i>
                <span x-text="sfxEnabled ? 'SFX On' : 'SFX Off'">SFX Off</span>
            </button>
            <button type="button"
                    @click="exportVideo($event)"
                    data-spin="true"
                    class="btn btn-sm btn-outline-info rounded-pill px-3 d-inline-flex align-items-center gap-1"
                    style="min-height: 44px; white-space: nowrap; flex-shrink: 0;"
                    title="Render and download video clip">
                <i class="bi bi-download" aria-hidden="true"></i>
                <span x-text="isExporting ? 'Rendering…' : 'Save Video'">Save Video</span>
            </button>
        </div>
    </div>

    <!-- Action Confirmation & Approval Bar -->
    <div class="p-3 px-md-4 weekly-reel-footer border-top d-flex align-items-center justify-content-between flex-wrap gap-3">
        <div class="pe-2" style="max-width: 520px;">
            <div class="fw-bold weekly-reel-title-text text-dark" style="font-size: 0.95rem;">
                <i class="bi bi-heart-fill text-danger me-1" aria-hidden="true"></i> {{ $reelTitle }}
            </div>
            <div class="text-muted small">
                Private until you approve. Share this <span x-text="aspectRatio">16:9</span> fun-facts presentation to your family feed &amp; Reels tray.
            </div>
        </div>

        <div class="d-flex align-items-center gap-2 flex-wrap">
            <button type="button"
                    @click="dismissReel()"
                    class="btn btn-outline-secondary px-3"
                    style="min-height: 44px; border-radius: 12px; font-weight: 500; white-space: nowrap; flex-shrink: 0;">
                Not This Week
            </button>

            <button type="button"
                    @click="approveReel($event)"
                    class="btn btn-success px-4 text-white fw-bold btn-spin-on-click d-inline-flex align-items-center gap-2"
                    data-spin="true"
                    style="min-height: 44px; border-radius: 12px; background: #16a34a; border-color: #16a34a; white-space: nowrap; flex-shrink: 0;">
                <i class="bi bi-check-lg" aria-hidden="true"></i>
                <span>Approve &amp; Share</span>
            </button>
        </div>
    </div>
</div>

@else
<div id="weeklyFunFactsLauncherCard"
     x-data="{
        generating: false,
        async generateNow(event) {
            if (this.generating) return;
            const btn = event?.currentTarget || event?.target;
            this.generating = true;
            if (window.ScoreTenantSpinner) window.ScoreTenantSpinner.start(btn);
            const csrfToken = document.querySelector('meta[name=\'csrf-token\']')?.getAttribute('content') ||
                              document.querySelector('input[name=\'token\']')?.value || '';
            try {
                const res = await fetch('/api/weekly-reel/generate', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                    body: JSON.stringify({ token: csrfToken })
                });
                const data = await res.json();
                if (data && data.success) {
                    if (data.post_no && Number(data.post_no) > 0) {
                        window.location.href = '/profilePage?post_no=' + Number(data.post_no) + '#post' + Number(data.post_no);
                    } else {
                        window.location.reload();
                    }
                    return;
                }
                alert(data?.error || 'Could not generate weekly fun facts right now.');
            } catch (e) {
                alert('A network error occurred. Please try again.');
            } finally {
                this.generating = false;
                if (window.ScoreTenantSpinner) window.ScoreTenantSpinner.stop(btn);
            }
        }
     }"
     class="card mb-4 shadow-sm border-0"
     style="border-radius: 18px; background: var(--card-bg, #ffffff); border: 1px solid var(--border-color, #e2e8f0) !important;">
    <div class="card-body p-3 px-md-4 d-flex align-items-center justify-content-between flex-wrap gap-3">
        <div class="d-flex align-items-center gap-3">
            <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0"
                 style="width: 44px; height: 44px; background: rgba(184, 32, 44, 0.12); color: #b8202c;">
                <i class="bi bi-stars fs-5" aria-hidden="true"></i>
            </div>
            <div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="fw-bold" style="color: var(--text-color, #0f172a); font-size: 0.95rem;">
                        Our Family Week in Numbers — Weekly Fun Facts
                    </span>
                    <span class="badge rounded-pill px-2 py-1 text-white fw-bold"
                          style="background: linear-gradient(135deg, #b8202c 0%, #8b131d 100%); font-size: 0.68rem; letter-spacing: 0.04em;">
                        60FPS MOTION REEL
                    </span>
                </div>
                <div class="text-muted small">
                    Curate a fresh 60fps weekly fun-facts presentation (Top Storyteller, Golden Hour &amp; Most-Loved Moments).
                </div>
            </div>
        </div>
        <button type="button"
                @click="generateNow($event)"
                data-spin="true"
                class="btn btn-sm text-white fw-bold rounded-pill px-3 py-2 d-inline-flex align-items-center gap-2 shadow-xs"
                style="background: linear-gradient(135deg, #b8202c 0%, #8b131d 100%); min-height: 44px; min-width: 44px; white-space: nowrap; flex-shrink: 0;">
            <i class="bi bi-magic" aria-hidden="true"></i>
            <span x-text="generating ? 'Curating Fun Facts…' : 'Curate Weekly Fun Facts'">Curate Weekly Fun Facts</span>
        </button>
    </div>
</div>
@endif
