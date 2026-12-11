/**
 * profileTour.js
 *
 * Interactive Profile Page Tour for FamilyPlatform (/profilePage).
 * Showcases all profile functionalities and uses using SovereignSpotlightTour.js.
 *
 * Features:
 * - Close for now (× / Esc / backdrop) without permanent dismissal
 * - Permanent dismissal ("Don't show again" or Finish) synced to localStorage + /api/profile/tour-preference
 * - Always-available relaunch via any [data-profile-tour-trigger] button or window.startProfileTour()
 * - Strict British English copy
 */
(function (root, factory) {
    if (typeof define === 'function' && define.amd) {
        define([], factory);
    } else if (typeof module === 'object' && module.exports) {
        module.exports = factory();
    } else {
        root.ProfileTourManager = factory();
    }
}(typeof self !== 'undefined' ? self : this, function () {
    'use strict';

    const STORAGE_KEY = 'fp_profile_tour_dismissed_v2';
    const SESSION_KEY = 'fp_profile_tour_closed_session_v2';
    const TOUR_KEY = 'profile_page_v2';

    function buildProfileTourSteps() {
        let quickActionsWasOpen = null;

        return [
            {
                id: 'profile-welcome',
                category: 'Welcome',
                target: null,
                placement: 'center',
                icon: '🏡',
                title: 'Welcome to Your Family Sanctuary',
                description: 'Your Profile Page is your personal command centre on FamilyPlatform. Take a quick guided tour to discover every tool, shortcut, and family space available here.',
                uses: [
                    'Personalise your identity, cover photo, and 3D living avatar',
                    'Share moments, Reels, polls, and Then & Now comparisons',
                    'Access your Family Tree, FamilyChat, Events, and Heritage Rituals'
                ],
                tip: 'You can close this tour anytime, dismiss it permanently, or reopen it whenever you like from the Profile Tour button.'
            },
            {
                id: 'cover-and-avatar',
                category: 'Identity',
                target: '#profileCoverPhoto',
                icon: '🖼️',
                title: 'Cover Photo & Living Avatar',
                description: 'Customise how your family sees you at a glance with a personal cover banner and profile portrait.',
                uses: [
                    'Tap the cover banner to upload, reposition, or remove your cover photo',
                    'Click your profile photo to enlarge it or swap it via the camera button',
                    'Tap the avatar studio icon to craft your 3D Living Avatar'
                ],
                tip: 'Use "Reposition" in the cover menu to centre faces or landmarks perfectly.'
            },
            {
                id: 'family-codes',
                category: 'Lineage',
                target: '#leftColumnDualFamilyCodes',
                optional: true,
                icon: '🌳',
                title: 'Married & Birth Family Codes',
                description: 'Your unique Family Code(s) link you to your household and birth/maiden lineages across generations.',
                uses: [
                    'Click any Family Code pill (M - or B -) to open its interactive Family Tree',
                    'Share your code when inviting parents, siblings, or cousins to connect',
                    'Manage or link dual lineages anytime in Family Code Management'
                ]
            },
            {
                id: 'family-chat',
                category: 'Messaging',
                target: '#leftColumnKinWhispersPortal',
                optional: true,
                icon: '💬',
                title: 'FamilyChat & Voice Dedications',
                description: 'Step into private, family-only conversations with artifact reflections and 60-second voice dedications.',
                uses: [
                    'Send direct or group messages to verified relatives',
                    'Record heartfelt 60-second audio dedications for milestones',
                    'Spot unread message badges right on your profile portal'
                ]
            },
            {
                id: 'quick-actions',
                category: 'Shortcuts',
                target: '#profileQuickActions, #profileQuickActionsToggle',
                optional: true,
                icon: '⚡',
                title: 'Quick Actions Command Hub',
                description: 'Everything you need is one tap away—from Creative Studios and Family Commitments to Kinship tools.',
                uses: [
                    'Creative Studio: design reunion flyers, festive cards, and 4K family films',
                    'Kinship Calculator & Family Tree: explore exact relationship degrees',
                    'Family Journal, Commitments, RoundTable & Photo Gallery'
                ],
                beforeShow: function () {
                    const panel = document.getElementById('profileQuickActions');
                    const toggle = document.getElementById('profileQuickActionsToggle');
                    if (panel && !panel.classList.contains('is-open') && window.innerWidth < 1200) {
                        quickActionsWasOpen = false;
                        panel.classList.add('is-open');
                        if (toggle) toggle.setAttribute('aria-expanded', 'true');
                    } else {
                        quickActionsWasOpen = null;
                    }
                },
                afterLeave: function () {
                    if (quickActionsWasOpen === false) {
                        const panel = document.getElementById('profileQuickActions');
                        const toggle = document.getElementById('profileQuickActionsToggle');
                        if (panel) panel.classList.remove('is-open');
                        if (toggle) toggle.setAttribute('aria-expanded', 'false');
                        quickActionsWasOpen = null;
                    }
                }
            },
            {
                id: 'post-composer',
                category: 'Sharing',
                target: '#openPostModalTrigger, #openPostModalTriggerMobile',
                optional: true,
                icon: '✍️',
                title: 'Share a Moment (Post Composer)',
                description: 'Publish family updates, milestone photos, videos, polls, and announcements directly to your family stream.',
                uses: [
                    'Target posts to All Family, Birth Family, or Married Family',
                    'Create Then & Now comparisons or interactive family polls',
                    'Attach photos, videos, or rich links with automatic previews'
                ]
            },
            {
                id: 'reels-tray',
                category: 'Video',
                target: '#familyReelsTray',
                optional: true,
                icon: '🎬',
                title: 'Family Reels & Stories',
                description: 'Watch short-form video moments from relatives or publish your own vertical or widescreen family Reels.',
                uses: [
                    'Filter Reels by Milestones, Reunions, Stories, Birthdays, and Holidays',
                    'Tap Create Reel to upload a clip or craft one in Creative Studio',
                    'Tap Watch All to open the full-screen Family Reels cinema'
                ]
            },
            {
                id: 'family-feed',
                category: 'Stream',
                target: '#postIt, .feed-posts-container',
                optional: true,
                icon: '📰',
                title: 'Family Feed & Instant Translation',
                description: 'Stay connected with every family story, react with living emojis, comment, and translate posts seamlessly.',
                uses: [
                    'Filter memories by #hashtag or view posts Tagged With You',
                    'Translate posts into English, French, Spanish, Yorùbá, German, and more',
                    'Save, share, or reflect on family moments in FamilyChat'
                ]
            },
            {
                id: 'upcoming-events',
                category: 'Calendar',
                target: '#upcomingEventsSection',
                optional: true,
                icon: '📅',
                title: 'Upcoming Events & Party Studio',
                description: 'Track birthdays, anniversaries, and reunions automatically adjusted to your local timezone.',
                uses: [
                    'Create new family events or view the full calendar via See All',
                    'Enable interactive RSVPs and digital celebration cards via PartyPlatform',
                    'Never miss a milestone with automated countdown badges'
                ]
            },
            {
                id: 'heritage-widgets',
                category: 'Heritage',
                target: '#thenNowSection, #memoriesWidgetDesktop, #familyHeritageSection',
                optional: true,
                icon: '⏳',
                title: 'Then & Now, Memories & Rituals',
                description: 'Preserve your family legacy with side-by-side throwback comparisons, milestone reminders, and weekly rituals.',
                uses: [
                    'Then & Now: compare cherished photos across the years',
                    'Sunday Trivia, Lineage Quests, and Digital Time Capsules',
                    'Two Truths & a Lie: playful heritage games with relatives'
                ]
            },
            {
                id: 'family-network',
                category: 'Network',
                target: '#familyNetworkCard',
                optional: true,
                icon: '👥',
                title: 'Connected Family Network',
                description: 'See your growing family circle at a glance and browse every connected member profile.',
                uses: [
                    'Tap any member avatar to visit their profile and shared memories',
                    'Open View Directory to search and connect with relatives',
                    'Send friend or family invites in seconds'
                ]
            },
            {
                id: 'search-and-alerts',
                category: 'Navigation',
                target: '#omniSearchTriggerBtn, .btn-mobile-omni-trigger, #notificationBtn',
                optional: true,
                icon: '🔍',
                title: 'Omni-Search (⌘K) & Notifications',
                description: 'Find anyone or any memory instantly and keep up with real-time family activity.',
                uses: [
                    'Press ⌘K (or tap the search icon) to search people, posts, and events',
                    'Check the Notifications bell for comments, tags, and tree requests',
                    'Need this tour again? Tap the Profile Tour button anytime!'
                ],
                tip: 'Press Finish below to complete the tour, or tap "Don\'t show again" at any time.'
            }
        ];
    }

    function getCsrfToken() {
        const meta = document.querySelector('meta[name="csrf-token"]') || document.querySelector('meta[name="token"]');
        if (meta && meta.getAttribute('content')) {
            return meta.getAttribute('content');
        }
        const input = document.querySelector('input[name="token"]') || document.querySelector('input[name="_token"]');
        if (input && input.value) {
            return input.value;
        }
        if (typeof document.cookie === 'string') {
            const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
            if (match && match[1]) {
                try {
                    return decodeURIComponent(match[1]);
                } catch (_) {
                    return match[1];
                }
            }
        }
        return '';
    }

    function showToast(title, icon) {
        if (typeof window === 'undefined') return;
        if (typeof window.$toast === 'function') {
            window.$toast(title, icon || 'success');
            return;
        }
        if (window.Swal && typeof window.Swal.fire === 'function') {
            window.Swal.fire({
                toast: true,
                position: 'top-end',
                icon: icon || 'success',
                title: title,
                showConfirmButton: false,
                timer: 3200
            });
        }
    }

    function persistServerPreference(dismissed) {
        if (typeof fetch !== 'function') return Promise.resolve();
        const csrfToken = getCsrfToken();

        return fetch('/api/profile/tour-preference', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-XSRF-TOKEN': csrfToken
            },
            body: JSON.stringify({
                tour_key: TOUR_KEY,
                dismissed: Boolean(dismissed),
                token: csrfToken
            })
        }).catch(function () {
            // Non-blocking: localStorage remains authoritative fallback
        });
    }

    function createProfileTour(config) {
        const cfg = config || (typeof window !== 'undefined' ? window.__FP_PROFILE_TOUR_CONFIG__ : null) || {};
        const TourCls = (typeof window !== 'undefined' && window.SovereignSpotlightTour)
            || (typeof require === 'function' ? require('./SovereignSpotlightTour') : null);

        if (!TourCls) return null;

        return new TourCls({
            steps: buildProfileTourSteps(),
            storageKey: STORAGE_KEY,
            sessionStorageKey: SESSION_KEY,
            permanentOnClose: false,
            showPermanentDismiss: true,
            serverDismissed: Boolean(cfg.dismissed),
            relaunchHint: 'Reopen anytime via Profile Tour',
            onPermanentDismiss: function () {
                persistServerPreference(true);
                showToast('Tour dismissed. You can reopen it anytime from the Profile Tour button.', 'info');
            },
            onComplete: function () {
                persistServerPreference(true);
                showToast('Profile tour complete! Reopen it anytime via the Profile Tour button.', 'success');
            }
        });
    }

    function init() {
        if (typeof document === 'undefined') return null;
        const cfg = (typeof window !== 'undefined' ? window.__FP_PROFILE_TOUR_CONFIG__ : null) || {};
        const tour = createProfileTour(cfg);
        if (!tour) return null;

        window.profileSpotlightTour = tour;
        window.startProfileTour = function (startIndex) {
            tour.start(startIndex || 0);
        };

        document.addEventListener('click', function (e) {
            const trigger = e.target && e.target.closest ? e.target.closest('[data-profile-tour-trigger]') : null;
            if (!trigger) return;
            e.preventDefault();
            tour.start(0);
        });

        // Auto-start on first visit (unless permanently dismissed, closed in this session,
        // pending approval, or the guided first-run hero is currently visible).
        const guidedHero = document.getElementById('guidedFirstRunHero');
        const guidedHeroVisible = Boolean(
            guidedHero &&
            !guidedHero.classList.contains('d-none') &&
            !guidedHero.hidden &&
            guidedHero.offsetParent !== null
        );
        if (!cfg.isPendingApproval && !guidedHeroVisible) {
            tour.autoStartIfFirstVisit(800);
        }
        return tour;
    }

    if (typeof document !== 'undefined') {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', init);
        } else {
            init();
        }
    }

    return {
        STORAGE_KEY: STORAGE_KEY,
        SESSION_KEY: SESSION_KEY,
        TOUR_KEY: TOUR_KEY,
        buildProfileTourSteps: buildProfileTourSteps,
        createProfileTour: createProfileTour,
        persistServerPreference: persistServerPreference,
        init: init
    };
}));
