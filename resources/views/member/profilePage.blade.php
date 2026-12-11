@extends('layouts.profileBase')
@section('title', 'Family Home Feed — FamilyPlatform')
@section('data-page-id', 'profilePage')
@push('styles')
    @if(!empty($cover['url']))
    <link rel="preload" as="image" href="{{ optimiseLocalImageUrl((string) $cover['url'], 960) }}" fetchpriority="high">
    @endif
    <link rel="stylesheet" href="/public/css/profilepage.css?v={{ assetVersion('css/profilepage.css') }}">
    <link rel="preload" href="/public/css/reels.css?v={{ assetVersion('css/reels.css') }}" as="style" onload="this.onload=null;this.rel='stylesheet'">
    <noscript><link rel="stylesheet" href="/public/css/reels.css?v={{ assetVersion('css/reels.css') }}"></noscript>
@endpush
@section('content')


    {{-- @php

    $url = getenv("APP_URL");
    $url = $url;
    loggedDetection($url, $data['email']);


    @endphp --}}
    @php
        $guidedFirstRunActive = !empty($guidedFirstRun['active']);
        $guidedUnplacedCount = (int)($guidedFirstRun['unplacedCount'] ?? 0);
        $guidedHasOwnPosts = !empty($guidedFirstRun['hasOwnPosts']);
        $guidedTreeUrl = (string)($guidedFirstRun['treeUrl'] ?? '/organogram');
        $guidedUserId = (string)($guidedFirstRun['userId'] ?? ($_SESSION['id'] ?? ''));
        $guidedStepType = $guidedUnplacedCount > 0 ? 'place' : (!$guidedHasOwnPosts ? 'post' : 'invite');
    @endphp

    @if($guidedFirstRunActive)
    <section id="guidedFirstRunHero" class="container py-3 py-md-5 my-0 my-md-2" aria-label="Welcome to your private family sanctuary" style="max-width: 680px; padding-bottom: 5.5rem !important;">
        <div class="card border-0 shadow-lg rounded-4 overflow-hidden" style="background: var(--card-bg, #ffffff); border: 1px solid rgba(163, 22, 33, 0.14) !important;">
            <div class="p-3 p-md-5 text-center">
                <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-2 mb-md-3" style="width: 48px; height: 48px; background: rgba(163, 22, 33, 0.1); color: #a31621;">
                    <i class="bi bi-house-heart-fill fs-4" aria-hidden="true"></i>
                </div>
                <h1 class="fw-bold mb-2" style="font-size: clamp(1.3rem, 3vw, 1.9rem); color: var(--text-color, #0f172a); letter-spacing: -0.02em;">
                    Welcome to your private family sanctuary
                </h1>
                <p class="mb-3 mb-md-4 mx-auto" style="max-width: 500px; font-size: 0.96rem; line-height: 1.5; color: var(--text-muted, #475569);">
                    Keep your family tree, milestones, and everyday memories safe in one calm, private home.
                </p>

                <div class="p-3 p-md-4 rounded-4 text-start mb-3 mb-md-4" style="background: rgba(163, 22, 33, 0.04); border: 1px solid rgba(163, 22, 33, 0.16);">
                    <div class="text-uppercase fw-bold mb-1" style="font-size: 0.72rem; letter-spacing: 0.08em; color: #a31621;">
                        Your Next Step
                    </div>

                    @if($guidedStepType === 'place')
                        <h2 class="fw-bold mb-2" style="font-size: 1.15rem; color: var(--text-color, #0f172a);">
                            Place {{ $guidedUnplacedCount }} unplaced {{ $guidedUnplacedCount === 1 ? 'relative' : 'relatives' }} on your family tree
                        </h2>
                        <p class="mb-3" style="font-size: 0.92rem; color: var(--text-muted, #475569);">
                            Connect them to their parents or branch so everyone appears in the right place on your tree.
                        </p>
                        <a href="{{ $guidedTreeUrl }}" id="guidedFirstRunPrimaryBtn" class="btn btn-primary fw-bold rounded-pill px-4 d-inline-flex align-items-center justify-content-center gap-2" style="min-height: 46px; background-color: #a31621; border-color: #a31621; color: #ffffff; white-space: nowrap; flex-shrink: 0;">
                            <i class="bi bi-diagram-3-fill" aria-hidden="true"></i>
                            <span>Place {{ $guidedUnplacedCount }} {{ $guidedUnplacedCount === 1 ? 'Relative' : 'Relatives' }}</span>
                        </a>
                    @elseif($guidedStepType === 'post')
                        <h2 class="fw-bold mb-2" style="font-size: 1.15rem; color: var(--text-color, #0f172a);">
                            Share one first memory with your family
                        </h2>
                        <p class="mb-3" style="font-size: 0.92rem; color: var(--text-muted, #475569);">
                            You can preview your post, save a draft, and choose the exact family circle before sharing.
                        </p>
                        <button type="button" id="guidedFirstRunPrimaryBtn" class="btn btn-primary fw-bold rounded-pill px-4 d-inline-flex align-items-center justify-content-center gap-2" data-bs-toggle="modal" data-bs-target="#postModal" style="min-height: 46px; background-color: #a31621; border-color: #a31621; color: #ffffff; white-space: nowrap; flex-shrink: 0;">
                            <i class="bi bi-feather" aria-hidden="true"></i>
                            <span>Share One Memory</span>
                        </button>
                    @else
                        <h2 class="fw-bold mb-2" style="font-size: 1.15rem; color: var(--text-color, #0f172a);">
                            Invite one relative to your private circle
                        </h2>
                        <p class="mb-3" style="font-size: 0.92rem; color: var(--text-muted, #475569);">
                            Send a private invite link so a family member can join your tree and view milestones.
                        </p>
                        <button type="button" id="guidedFirstRunPrimaryBtn" class="btn btn-primary fw-bold rounded-pill px-4 d-inline-flex align-items-center justify-content-center gap-2" data-bs-toggle="modal" data-bs-target="#shareModal" style="min-height: 46px; background-color: #a31621; border-color: #a31621; color: #ffffff; white-space: nowrap; flex-shrink: 0;">
                            <i class="bi bi-person-plus-fill" aria-hidden="true"></i>
                            <span>Invite One Relative</span>
                        </button>
                    @endif
                </div>

                <div class="d-flex flex-wrap align-items-center justify-content-center gap-3">
                    <button type="button" id="guidedFirstRunDoneBtn" class="btn btn-outline-secondary rounded-pill px-3 fw-semibold" style="min-height: 44px; white-space: nowrap; flex-shrink: 0;">
                        I've done this — open full hub
                    </button>
                </div>
            </div>
        </div>
    </section>
    @endif

    <div id="profileDashboardShell" class="container-main {{ $guidedFirstRunActive ? 'd-none' : '' }}" @if($guidedFirstRunActive) hidden style="display: none !important; min-height: 100vh;" @else style="min-height: 100vh;" @endif>

        <!-- Mobile-first above-the-fold Post Composer (<992px) -->
        <div class="mobile-composer-slot d-lg-none w-100">
            @include('member.includes.postComposer', ['composerId' => 'openPostModalTriggerMobile'])
        </div>

        @includeIf('member.includes.leftColumn')

        @includeIf('member.includes.middleColumn')

        @includeIf('member.includes.rightColumn')

    </div>

@endsection

@section('modals')
    @includeIf('member.modals.post')
    @includeIf('member.modals.share')
    @includeIf('member.modals.createEvent')
    @includeIf('member.modals.shareModal2')
    @includeIf('member.modals.createReelModal')
    @includeIf('member.modals.lineageQuestModal')
    @includeIf('member.modals.familyFlyerModal')
    @includeIf('member.modals.timeCapsuleModal')
    @includeIf('member.modals.createAnnouncementModal')
    @includeIf('member.modals.upcomingEventsModal')
    @includeIf('member.modals.adulthoodCelebrationModal')
    @includeIf('member.modals.kinshipDetailsModal')
    @includeIf('member.modals.kinshipRadarSettingsModal')
    @includeIf('member.modals.thenNowComparisonModal')
@endsection

@push('scripts')
    <script nonce="{{ csp_nonce($nonce ?? null) }}">
        // Defensive frontend: Check authentication status silently if needed without page refresh
        document.addEventListener('visibilitychange', function() {
            if (document.visibilityState === 'visible') {
                // We can silently check session status via api without blocking the UI
                console.log('Page visible, auth checking delegated to API calls');
            }
        });

        document.addEventListener('DOMContentLoaded', () => {
            const fileInput = document.getElementById('img'); // Hidden file input
            const previewImg = document.getElementById('profilePreview'); // Current avatar image

            if (!fileInput || !previewImg) return; // Defensive check

            fileInput.addEventListener('change', function () {
                const file = this.files[0]; // Get the first selected file
                if (!file) return;

                const reader = new FileReader(); // Create a FileReader to read the image
                reader.onload = function (e) {
                    previewImg.src = e.target.result; // Update the image src with base64 data
                };
                reader.readAsDataURL(file); // Read the file as a data URL
            });
        });

        document.addEventListener('DOMContentLoaded', () => {
            try {
                const params = new URLSearchParams(window.location.search);
                if (params.get('compose') === 'photo') {
                    const postModalEl = document.getElementById('postModal');
                    if (postModalEl && window.bootstrap?.Modal) {
                        setTimeout(() => {
                            window.bootstrap.Modal.getOrCreateInstance(postModalEl).show();
                        }, 180);
                    }
                }
            } catch (_) {}
        });

        window.appUrl = "{{ $_ENV['MIX_APP_URL'] ?? getenv('MIX_APP_URL') ?: ($_ENV['APP_URL'] ?? getenv('APP_URL') ?: '') }}";
        window.__FP_PROFILE_TOUR_CONFIG__ = {
            dismissed: @json((bool)($profileTourDismissed ?? false)),
            isPendingApproval: @json((bool)($isPendingApproval ?? false))
        };
        window.__FP_GUIDED_FIRST_RUN__ = {
            active: @json(!empty($guidedFirstRun['active'])),
            userId: @json((string)($guidedFirstRun['userId'] ?? '')),
            stepType: @json($guidedStepType ?? 'post')
        };
        (function () {
            var cfg = window.__FP_GUIDED_FIRST_RUN__ || {};
            if (!cfg.active) return;
            var storageKey = 'fp_guided_first_run_done_v1_' + (cfg.userId || 'default');
            var hero = document.getElementById('guidedFirstRunHero');
            var shell = document.getElementById('profileDashboardShell');

            function revealDashboard(persist) {
                if (hero) {
                    hero.classList.add('d-none');
                    hero.hidden = true;
                }
                if (shell) {
                    shell.classList.remove('d-none');
                    shell.hidden = false;
                    shell.style.removeProperty('display');
                    shell.style.minHeight = '100vh';
                }
                if (persist && !(window.__FP_PROFILE_TOUR_CONFIG__ && window.__FP_PROFILE_TOUR_CONFIG__.dismissed)) {
                    if (window.profileSpotlightTour && typeof window.profileSpotlightTour.autoStartIfFirstVisit === 'function') {
                        window.profileSpotlightTour.autoStartIfFirstVisit(350);
                    } else if (typeof window.startProfileTour === 'function') {
                        setTimeout(function () { window.startProfileTour(0); }, 350);
                    }
                }
                try { localStorage.setItem(storageKey, '1'); } catch (_) {}
                if (persist) {
                    var csrfInput = document.querySelector('input[name="token"]') || document.querySelector('input[name="_token"]');
                    var csrf = csrfInput ? csrfInput.value : '';
                    fetch('/api/profile/tour-preference', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrf,
                            'X-XSRF-TOKEN': csrf
                        },
                        body: JSON.stringify({
                            tour_key: 'guided_first_run_v1',
                            dismissed: true,
                            token: csrf
                        })
                    }).catch(function () {});
                }
            }

            try {
                if (localStorage.getItem(storageKey) === '1') {
                    revealDashboard(false);
                    return;
                }
            } catch (_) {}

            document.addEventListener('DOMContentLoaded', function () {
                var doneBtn = document.getElementById('guidedFirstRunDoneBtn');
                if (doneBtn) {
                    doneBtn.addEventListener('click', function () {
                        revealDashboard(true);
                    });
                }
                var primaryBtn = document.getElementById('guidedFirstRunPrimaryBtn');
                if (primaryBtn && cfg.stepType === 'place') {
                    primaryBtn.addEventListener('click', function () {
                        try { localStorage.setItem(storageKey, '1'); } catch (_) {}
                    });
                }
                window.addEventListener('fp:post-published', function () {
                    revealDashboard(true);
                });
            });
        })();
        window.__FP_ARCADE_BADGES__ = @json($arcadeChampionsMap ?? []);
    </script>
    <script nonce="{{ csp_nonce($nonce ?? null) }}" src="/public/js/SovereignSpotlightTour.js?v={{ assetVersion('js/SovereignSpotlightTour.js') }}" defer></script>
    <script nonce="{{ csp_nonce($nonce ?? null) }}" src="/public/js/profileTour.js?v={{ assetVersion('js/profileTour.js') }}" defer></script>
    <script type="module" src="/public/js/feed-app.js?v={{ assetVersion('js/feed-app.js') }}" nonce="{{ csp_nonce($nonce ?? null) }}"></script>

@endpush

@push('pre_alpine_scripts')
    <script type="module" src="/public/js/profile-app.js?v={{ assetVersion('js/profile-app.js') }}" nonce="{{ csp_nonce($nonce ?? null) }}"></script>
@endpush