@php
if (defined('LIVING_PORTRAIT_STUDIO_MODAL_RENDERED')) {
    return;
}
define('LIVING_PORTRAIT_STUDIO_MODAL_RENDERED', true);
@endphp

<!-- Phase 3: Living Portrait Studio Modal -->
<div class="modal fade" id="livingPortraitStudioModal" tabindex="-1" aria-labelledby="lpModalTitle" aria-hidden="true" style="z-index: 1058;">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 22px; overflow: hidden; background: #0f172a; color: #f8fafc; border: 1px solid rgba(251, 191, 36, 0.28);">
            @include('csrf')
            <div class="modal-header border-0 px-4 pt-4 pb-2 d-flex align-items-center justify-content-between gap-2">
                <div class="min-w-0 flex-grow-1">
                    <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                        <span class="badge rounded-pill px-2.5 py-1" style="background: rgba(251, 191, 36, 0.18); color: #fde68a; border: 1px solid rgba(251, 191, 36, 0.45); font-size: 0.72rem; font-weight: 800; letter-spacing: 0.04em;">
                            LIVING PORTRAITS
                        </span>
                        <span id="lpStudioEnhancedBadge" class="badge rounded-pill d-none" style="background: rgba(16, 185, 129, 0.2); color: #6ee7b7; border: 1px solid rgba(16, 185, 129, 0.45); font-size: 0.72rem; font-weight: 800;">
                            ✨ Enhanced
                        </span>
                    </div>
                    <h5 class="modal-title fw-bold text-truncate mb-0" id="lpModalTitle" style="font-size: 1.2rem; color: #ffffff;">
                        <span id="lpMemberName">Living Portrait Studio</span>
                    </h5>
                </div>
                <button type="button" class="btn-close btn-close-white flex-shrink-0" data-bs-dismiss="modal" aria-label="Close Living Portrait Studio"
                        style="min-width: 44px; min-height: 44px; padding: 12px;"></button>
            </div>

            <div class="modal-body px-4 py-3">
                <!-- State 6: Skeleton Loader -->
                <div id="lpStudioSkeleton" class="py-4" aria-busy="true" aria-label="Loading Living Portrait Studio">
                    <div class="row g-4 align-items-center">
                        <div class="col-12 col-md-5 d-flex justify-content-center">
                            <div class="lp-skeleton-box rounded-circle" style="width: 220px; height: 220px;"></div>
                        </div>
                        <div class="col-12 col-md-7 d-flex flex-column gap-3">
                            <div class="lp-skeleton-box rounded-3" style="height: 74px;"></div>
                            <div class="lp-skeleton-box rounded-3" style="height: 48px;"></div>
                            <div class="lp-skeleton-box rounded-3" style="height: 54px;"></div>
                        </div>
                    </div>
                </div>

                <!-- State 5: Error / Offline State -->
                <div id="lpStudioError" class="d-none p-4 rounded-4 text-center" style="background: rgba(239, 68, 68, 0.12); border: 1px solid rgba(248, 113, 113, 0.4);">
                    <i class="bi bi-wifi-off fs-2 text-warning mb-2 d-block" aria-hidden="true"></i>
                    <p id="lpErrorMessage" class="mb-3 fw-semibold" style="color: #fecaca;">Unable to load Living Portrait settings.</p>
                    <button type="button" id="lpRetryFetchBtn" class="btn btn-outline-light rounded-pill px-4 fw-semibold" style="min-height: 44px; min-width: 44px; white-space: nowrap;">
                        <i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i> Try again
                    </button>
                </div>

                <!-- State 1–3: Loaded Studio Workspace -->
                <div id="lpStudioMain" class="d-none">
                    <!-- Reduced-Motion Notice -->
                    <div id="lpReducedMotionNotice" class="d-none alert mb-3 py-2 px-3 rounded-3" style="background: rgba(56, 189, 248, 0.14); border: 1px solid rgba(56, 189, 248, 0.35); color: #bae6fd; font-size: 0.84rem;">
                        <i class="bi bi-universal-access-circle me-1" aria-hidden="true"></i>
                        Reduced motion is enabled on your device — tree hover animations stay still while static expression framing remains available.
                    </div>

                    <!-- Consent Card -->
                    <div class="p-3 rounded-4 mb-3" style="background: rgba(255, 255, 255, 0.04); border: 1px solid rgba(148, 163, 184, 0.24);">
                        <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3">
                            <div class="min-w-0">
                                <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                                    <span class="fw-bold" style="color: #ffffff; font-size: 0.96rem;">Non-destructive AI portrait consent</span>
                                    <span id="lpConsentBadge" class="badge rounded-pill bg-secondary px-3 py-1">Not enabled</span>
                                </div>
                                <p id="lpConsentPolicyHint" class="mb-0" style="color: #cbd5e1; font-size: 0.84rem; line-height: 1.45;">
                                    Only you control how your photograph appears. Your original image is always preserved non-destructively.
                                </p>
                            </div>
                            <button type="button" id="lpConsentToggleBtn" class="btn btn-warning text-dark fw-bold px-4 rounded-pill flex-shrink-0"
                                    data-spin="true"
                                    style="min-height: 44px; min-width: 44px; white-space: nowrap;">
                                Enable Living Portrait
                            </button>
                        </div>
                    </div>

                    <!-- State 3: Empty / No Real Portrait Uploaded -->
                    <div id="lpNoRealPhotoNotice" class="d-none p-4 rounded-4 text-center" style="background: rgba(148, 163, 184, 0.1); border: 1px dashed rgba(148, 163, 184, 0.35);">
                        <i class="bi bi-person-bounding-box fs-2 text-warning mb-2 d-block" aria-hidden="true"></i>
                        <h6 class="fw-bold text-white mb-1">Add a photograph first</h6>
                        <p class="mb-0" style="color: #cbd5e1; font-size: 0.86rem;">
                            Living Portraits works with an uploaded family photograph. Upload a photo in Tree Studio first, then return here to enable expression presets.
                        </p>
                    </div>

                    <!-- Controls Workspace (shown only when consent granted + real portrait exists) -->
                    <div id="lpEditorControlsWrap" class="d-none">
                        <div class="row g-4 align-items-center">
                            <!-- Live Preview Canvas -->
                            <div class="col-12 col-md-5 text-center">
                                <div class="mx-auto position-relative d-flex align-items-center justify-content-center rounded-circle shadow"
                                     style="width: min(224px, 100%); aspect-ratio: 1 / 1; background: radial-gradient(circle, rgba(251,191,36,0.16), rgba(15,23,42,0.95)); border: 2px solid rgba(251, 191, 36, 0.55); overflow: hidden;">
                                    <canvas id="lpStudioCanvas" width="224" height="224" style="width: 100%; height: 100%; border-radius: 50%; display: block;"></canvas>
                                </div>
                                <div id="lpLandmarkStatus" class="mt-2 small fw-semibold" style="color: #93c5fd; font-size: 0.78rem;">
                                    Smart pixel framing
                                </div>
                            </div>

                            <!-- Presets & Neutral-to-Smile Slider -->
                            <div class="col-12 col-md-7 d-flex flex-column gap-3">
                                <div>
                                    <div class="small fw-bold text-uppercase mb-2" style="color: #cbd5e1; letter-spacing: 0.06em;">Expression preset</div>
                                    <div class="d-flex flex-wrap gap-2" role="group" aria-label="Portrait expression presets">
                                        <button type="button" data-lp-preset="original" class="btn btn-outline-light rounded-pill px-3 fw-semibold"
                                                style="min-height: 44px; min-width: 44px; white-space: nowrap; flex-shrink: 0;">
                                            Original photo
                                        </button>
                                        <button type="button" data-lp-preset="neutral" class="btn btn-outline-light rounded-pill px-3 fw-semibold"
                                                style="min-height: 44px; min-width: 44px; white-space: nowrap; flex-shrink: 0;">
                                            Calm neutral
                                        </button>
                                        <button type="button" data-lp-preset="smile" class="btn btn-warning text-dark rounded-pill px-3 fw-semibold"
                                                style="min-height: 44px; min-width: 44px; white-space: nowrap; flex-shrink: 0;">
                                            Warm smile
                                        </button>
                                    </div>
                                </div>

                                <div class="p-3 rounded-4" style="background: rgba(255, 255, 255, 0.04); border: 1px solid rgba(148, 163, 184, 0.2);">
                                    <label for="lpSmileSlider" class="form-label d-flex justify-content-between align-items-center fw-semibold mb-2" style="color: #f8fafc; font-size: 0.9rem;">
                                        <span>Neutral-to-Smile balance</span>
                                        <span class="small" style="color: #fde68a;">Neutral ↔ Warm smile</span>
                                    </label>
                                    <input type="range" id="lpSmileSlider" class="form-range lp-smile-range" min="0" max="100" step="1" value="72"
                                           aria-label="Adjust expression from neutral to warm smile">
                                </div>

                                <div class="d-flex flex-wrap gap-2">
                                    <button type="button" id="lpPreviewBlinkBtn" class="btn btn-outline-light rounded-pill px-3 fw-semibold"
                                            style="min-height: 44px; min-width: 44px; white-space: nowrap; flex-shrink: 0;">
                                        <i class="bi bi-eye me-1" aria-hidden="true"></i> Preview blink
                                    </button>
                                    <button type="button" id="lpRefineLandmarksBtn" class="btn btn-outline-info rounded-pill px-3 fw-semibold"
                                            style="min-height: 44px; min-width: 44px; white-space: nowrap; flex-shrink: 0;">
                                        <i class="bi bi-crosshair2 me-1" aria-hidden="true"></i> Refine facial points (HD)
                                    </button>
                                    <button type="button" id="lpCompareBeforeAfterBtn" class="btn btn-outline-warning rounded-pill px-3 fw-semibold"
                                            style="min-height: 44px; min-width: 44px; white-space: nowrap; flex-shrink: 0;">
                                        <i class="bi bi-layout-split me-1" aria-hidden="true"></i> Compare before &amp; after
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer border-0 px-4 pt-2 pb-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <button type="button" class="btn btn-outline-light rounded-pill px-4" data-bs-dismiss="modal"
                        style="min-height: 44px; min-width: 44px; white-space: nowrap; flex-shrink: 0;">
                    Close
                </button>
                <button type="button" id="lpSavePortraitBtn" class="btn btn-warning text-dark rounded-pill px-4 fw-bold"
                        data-spin="true"
                        style="min-height: 44px; min-width: 44px; white-space: nowrap; flex-shrink: 0;">
                    <i class="bi bi-check2-circle me-1" aria-hidden="true"></i> Save portrait settings
                </button>
            </div>
        </div>
    </div>
</div>
