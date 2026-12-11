import axios from 'axios';
import { createHybridRealtimeClient } from './sovereignRealtimeBridge';
import { format } from 'timeago.js';
import Swal from 'sweetalert2';
import { parseVideoUrl, formatVideoDescriptor, extractVideoFromText, extractVideosFromText, cleanPostMessage } from './videoParser';
import { getCsrfToken } from '../global';
import { getPostImageUrl, getProfileImageUrl, getPostImageVariantUrl, isGifMedia } from '../helper/imageUrls';
if (typeof window !== 'undefined') {
    window.isGifMedia = isGifMedia;
    window.getPostImageUrl = getPostImageUrl;
}
import { FAMILY_GIFS, GIF_CATEGORIES, isAllowedGifUrl } from './gifCatalog';
import { getPreferredSkinTone, setPreferredSkinTone, SKIN_TONES } from '../emojiPicker';
import { HEIRLOOM_REACTIONS, getHeirloomGlassSvg, triggerHeirloomBurst } from './heirloomGlassReactions';
import { feedStageAndPolls } from './feed/feedStageAndPolls';
import { feedReactionsAndTouch } from './feed/feedReactionsAndTouch';
import { feedPostNormalizer } from './feed/feedPostNormalizer';
import { renderKinshipMentionsHtml } from '../../apps/feed/kinshipMentions';

export function profileFeed(opts = {}) {
    return {
        posts: [],
        feedPageSize: 10,
        feedHasMore: false,
        isLoadingMore: false,
        _serverLoaded: 0,
        _fetchSeq: 0,
        _handledDeepLink: '',
        _pendingLivePosts: [],
        isLoading: true,
        errorMessage: '',
        lightboxOpen: false,
        lightboxImages: [],
        lightboxIndex: 0,
        lightboxLoading: false,
        lightboxError: false,
        lightboxPost: null,
        mediaReactionTrayOpen: false,
        mediaCommentDrawerOpen: false,
        mediaCommentInput: '',
        mediaCommentSubmitting: false,
        mediaReactionsMap: (() => {
            try {
                return JSON.parse(localStorage.getItem('fp_media_reactions_v1') || '{}') || {};
            } catch (e) {
                return {};
            }
        })(),
        videoModalOpen: false,
        videoModalVideos: [],
        videoModalIndex: 0,
        videoModalMuted: false,
        videoModalPlaying: true,
        videoModalProgress: 0,
        videoModalCurrentTime: '0:00',
        videoModalDuration: '0:00',
        videoModalRemainingTime: '-0:00',
        videoModalSpeed: 1,
        videoModalHasFrame: false,
        videoModalIsPortrait: true,
        videoModalPost: null,
        videoModalFullscreen: false,
        sharePortalOpen: false,
        sharePortalPost: null,
        sharePortalUrl: '',
        sharePortalTitle: '',
        sharePortalText: '',
        sharePortalWaText: '',
        sharePortalImg: '',
        sharePortalCopied: false,
        touchStartX: 0,
        touchStartY: 0,
        heartBursts: {},
        lastTapTime: {},
        tapTimeout: null,
        lightboxDragY: 0,
        lightboxDragging: false,
        currentUserId: opts.userId || localStorage.getItem('requesterId') || '',
        currentFamCode: opts.famCode || localStorage.getItem('requesterFamCode') || '',
        commentInputs: {},
        activeCommentForms: {},
        activeReactions: {},
        activeReactionBars: {},
        activeCommentReactionBars: {},
        commentEmojiOpen: {},
        commentEmojiTab: 'standard',
        commentGifOpen: {},
        commentGifs: {},
        commentFiles: {},
        commentGifCategory: 'all',
        gifCategories: GIF_CATEGORIES,
        familyRoster: Array.isArray(opts.familyRoster) ? opts.familyRoster : [],
        mentionOpen: {},
        mentionMatches: {},
        mentionIndex: {},
        threadExpanded: {},
        pusher: null,
        editingCommentNo: null,
        // postNo -> { comment_no, fullName } of the comment being replied to
        replyingTo: {},
        editCommentText: '',
        activeStreamFilter: 'all',
        activeHashtagFilter: null,
        trendingHashtags: [],
        isHashtagFilterActive: false,
        votingPolls: {},
        votingTwoTruths: {},
        viewedPostNos: new Set(),
        viewedCommentNos: new Set(),
        _postObserver: null,
        _commentObserver: null,
        isViewersModalOpen: false,
        viewersLoading: false,
        viewersList: [],
        viewersType: 'post',
        viewersTargetNo: null,
        viewersCount: 0,
        viewersSearchQuery: '',
        activeSpotlightPostNo: null,
        playingVoicePostNo: null,
        activeAudioInstance: null,
        convertingStagePosts: {},
        stagePickerOpen: {},
        textStageCatalog: [
            {
                slug: 'starlight_bokeh',
                shortLabel: 'Starlight',
                label: '✨ Starlight Bokeh',
                badge: null,
                category: 'scenic',
                icon: 'bi-stars',
                accent: '#38bdf8',
                swatch: 'radial-gradient(circle at 30% 30%, #38bdf8 0%, #0369a1 45%, #020817 100%)',
            },
            {
                slug: 'golden_ember',
                shortLabel: 'Fireflies',
                label: '🔥 Golden Fireflies',
                badge: null,
                category: 'scenic',
                icon: 'bi-fire',
                accent: '#fbbf24',
                swatch: 'radial-gradient(circle at 30% 30%, #fbbf24 0%, #b45309 48%, #140802 100%)',
            },
            {
                slug: 'sunset_horizon',
                shortLabel: 'Sunset',
                label: '🌅 Sunset Horizon',
                badge: null,
                category: 'scenic',
                icon: 'bi-sunrise-fill',
                accent: '#f472b6',
                swatch: 'linear-gradient(135deg, #312e81 0%, #be185d 52%, #c2410c 100%)',
            },
            {
                slug: 'emerald_canopy',
                shortLabel: 'Forest',
                label: '🌿 Enchanted Forest',
                badge: null,
                category: 'scenic',
                icon: 'bi-tree-fill',
                accent: '#34d399',
                swatch: 'radial-gradient(circle at 32% 28%, #34d399 0%, #047857 48%, #021810 100%)',
            },
            {
                slug: 'ocean_biolum',
                shortLabel: 'Deep Ocean',
                label: '🌊 Deep Ocean',
                badge: null,
                category: 'scenic',
                icon: 'bi-water',
                accent: '#22d3ee',
                swatch: 'radial-gradient(circle at 32% 30%, #22d3ee 0%, #0e7490 48%, #020c1b 100%)',
            },
            {
                slug: 'rose_stardust',
                shortLabel: 'Rose Velvet',
                label: '🌸 Rose Velvet',
                badge: null,
                category: 'scenic',
                icon: 'bi-flower1',
                accent: '#f9a8d4',
                swatch: 'radial-gradient(circle at 30% 28%, #f472b6 0%, #9d174d 48%, #230514 100%)',
            },
            {
                slug: 'northern_sky',
                shortLabel: 'Aurora Sky',
                label: '🌌 Aurora Sky',
                badge: null,
                category: 'scenic',
                icon: 'bi-moon-stars-fill',
                accent: '#34d399',
                swatch: 'linear-gradient(135deg, #020617 0%, #059669 50%, #6366f1 100%)',
            },
            {
                slug: 'royal_parchment',
                shortLabel: 'Royal Noir',
                label: '👑 Royal Noir',
                badge: null,
                category: 'scenic',
                icon: 'bi-gem',
                accent: '#fbbf24',
                swatch: 'linear-gradient(135deg, #09090b 0%, #292524 60%, #d97706 100%)',
            },
            {
                slug: 'xmas_snowfall',
                shortLabel: 'Snowfall',
                label: '❄️ Festive Snowfall',
                badge: null,
                category: 'scenic',
                icon: 'bi-snow',
                accent: '#bae6fd',
                swatch: 'radial-gradient(circle at 30% 28%, #e0f2fe 0%, #0284c7 45%, #06283d 100%)',
            },
            {
                slug: 'xmas_hearth',
                shortLabel: 'Cosy Hearth',
                label: '🎄 Cosy Hearth',
                badge: null,
                category: 'scenic',
                icon: 'bi-fire',
                accent: '#fbbf24',
                swatch: 'radial-gradient(circle at 30% 30%, #fbbf24 0%, #b91c1c 48%, #3b0712 100%)',
            },
            {
                slug: 'xmas_lights',
                shortLabel: 'Fairy Lights',
                label: '✨ Fairy Lights',
                badge: null,
                category: 'scenic',
                icon: 'bi-stars',
                accent: '#fde047',
                swatch: 'linear-gradient(135deg, #064e3b 0%, #b91c1c 50%, #f59e0b 100%)',
            },
            {
                slug: 'xmas_winter_gold',
                shortLabel: 'Winter Gold',
                label: '🌟 Winter Gold',
                badge: null,
                category: 'scenic',
                icon: 'bi-sparkles',
                accent: '#fef08a',
                swatch: 'radial-gradient(circle at 30% 28%, #fef08a 0%, #ca8a04 45%, #052e16 100%)',
            },
            {
                slug: 'solar_galaxy',
                shortLabel: 'Solar Galaxy',
                label: '🪐 Solar Galaxy',
                badge: null,
                category: 'scenic',
                icon: 'bi-globe2',
                accent: '#fbbf24',
                swatch: 'radial-gradient(circle at 35% 35%, #fde047 0%, #ea580c 26%, #4338ca 62%, #02030d 100%)',
            },
            {
                slug: 'andromeda_nebula',
                shortLabel: 'Andromeda',
                label: '🌌 Andromeda Nebula',
                badge: null,
                category: 'scenic',
                icon: 'bi-stars',
                accent: '#e879f9',
                swatch: 'radial-gradient(circle at 35% 35%, #f0abfc 0%, #9333ea 35%, #1e1b4b 72%, #050214 100%)',
            },
            {
                slug: 'binary_eclipse',
                shortLabel: 'Binary Eclipse',
                label: '🌒 Binary Eclipse',
                badge: null,
                category: 'scenic',
                icon: 'bi-brightness-high-fill',
                accent: '#38bdf8',
                swatch: 'radial-gradient(circle at 30% 35%, #fde047 0%, #f97316 28%, #0284c7 58%, #030712 100%)',
            },
            {
                slug: 'supernova_crown',
                shortLabel: 'Supernova',
                label: '💫 Supernova Crown',
                badge: null,
                category: 'scenic',
                icon: 'bi-sun-fill',
                accent: '#34d399',
                swatch: 'radial-gradient(circle at 38% 35%, #fef08a 0%, #10b981 32%, #0f172a 68%, #020617 100%)',
            },
            {
                slug: 'cosmic_rings',
                shortLabel: 'Cosmic Rings',
                label: '☄️ Cosmic Rings',
                badge: null,
                category: 'scenic',
                icon: 'bi-disc-fill',
                accent: '#fb7185',
                swatch: 'radial-gradient(circle at 35% 35%, #fed7aa 0%, #e11d48 34%, #312e81 68%, #030312 100%)',
            },
            {
                slug: 'ocean_waves',
                shortLabel: 'Ocean Waves',
                label: '🌊 Ocean Waves',
                badge: null,
                category: 'scenic',
                icon: 'bi-water',
                accent: '#38bdf8',
                swatch: 'linear-gradient(180deg, #0c4a6e 0%, #0284c7 45%, #0369a1 72%, #082f49 100%)',
            },
            {
                slug: 'moving_sunset',
                shortLabel: 'Golden Sunset',
                label: '🌇 Golden Sunset',
                badge: null,
                category: 'scenic',
                icon: 'bi-sunset-fill',
                accent: '#fb923c',
                swatch: 'linear-gradient(180deg, #311042 0%, #be185d 45%, #f97316 78%, #1e1b4b 100%)',
            },
            {
                slug: 'family_gathering',
                shortLabel: 'Family Fireside',
                label: '🫂 Family Fireside',
                badge: null,
                category: 'scenic',
                icon: 'bi-people-fill',
                accent: '#fbbf24',
                swatch: 'radial-gradient(circle at 50% 72%, #fbbf24 0%, #b45309 36%, #451a03 72%, #1c0a00 100%)',
            },
            {
                slug: 'dynasty_holo',
                shortLabel: 'Dynasty Tree',
                label: '🌳 Dynasty Tree',
                badge: '🌳 DYNASTY LINEAGE CALL',
                category: 'stage',
                icon: 'bi-diagram-3-fill',
                accent: '#34d399',
                swatch: 'linear-gradient(135deg, #065f46 0%, #10b981 100%)',
            },
            {
                slug: 'cyber_glass',
                shortLabel: '3D Holo',
                label: '🔮 3D Holo Glass',
                badge: '🔮 3D HOLOGRAM STAGE',
                category: 'stage',
                icon: 'bi-layers-half',
                accent: '#38bdf8',
                swatch: 'linear-gradient(135deg, #0ea5e9 0%, #6366f1 100%)',
            },
            {
                slug: 'alert_pulse',
                shortLabel: 'Alert Trigger',
                label: '🚨 Alert Trigger',
                badge: '🚨 FAMILY ALERT TRIGGER',
                category: 'stage',
                icon: 'bi-broadcast-pin',
                accent: '#fce79a',
                swatch: 'linear-gradient(135deg, #991b1b 0%, #e11d48 100%)',
            },
            {
                slug: 'grand_announcement',
                shortLabel: 'Announcement',
                label: '📣 Announcement',
                badge: '📣 OFFICIAL BROADCAST',
                category: 'stage',
                icon: 'bi-megaphone-fill',
                accent: '#fbbf24',
                swatch: 'linear-gradient(135deg, #b45309 0%, #f59e0b 100%)',
            },
            {
                slug: 'aurora_prism',
                shortLabel: 'Aurora Prism',
                label: '💎 Aurora Prism',
                badge: '🌌 FUTURISTIC PRISM',
                category: 'stage',
                icon: 'bi-stars',
                accent: '#e879f9',
                swatch: 'linear-gradient(135deg, #7c3aed 0%, #ec4899 100%)',
            },
            {
                slug: 'heirloom_velvet',
                shortLabel: 'Royal Velvet',
                label: '🏛️ Royal Velvet',
                badge: '🏛️ HEIRLOOM DECREE',
                category: 'stage',
                icon: 'bi-award-fill',
                accent: '#fde68a',
                swatch: 'linear-gradient(135deg, #4c0519 0%, #9f1239 100%)',
            },
        ],
        csrfOptions: {
            xsrfCookieName: 'XSRF-TOKEN',
            xsrfHeaderName: 'X-XSRF-TOKEN',
        },

        ...feedStageAndPolls,
        ...feedReactionsAndTouch,
        ...feedPostNormalizer,

        // Race-conscious diversity state & curated comment palette
        commentSkinTone: getPreferredSkinTone(),
        skinTones: SKIN_TONES,

        setCommentSkinTone(tone) {
            this.commentSkinTone = tone;
            setPreferredSkinTone(tone);
        },

        commentEmojiItems: [
            { base: '👍', skins: ['👍', '👍🏻', '👍🏼', '👍🏽', '👍🏾', '👍🏿'] },
            { base: '👋', skins: ['👋', '👋🏻', '👋🏼', '👋🏽', '👋🏾', '👋🏿'] },
            { base: '👏', skins: ['👏', '👏🏻', '👏🏼', '👏🏽', '👏🏾', '👏🏿'] },
            { base: '🙏', skins: ['🙏', '🙏🏻', '🙏🏼', '🙏🏽', '🙏🏾', '🙏🏿'] },
            { base: '🙌', skins: ['🙌', '🙌🏻', '🙌🏼', '🙌🏽', '🙌🏾', '🙌🏿'] },
            { base: '💪', skins: ['💪', '💪🏻', '💪🏼', '💪🏽', '💪🏾', '💪🏿'] },
            { base: '🤝', skins: ['🤝', '🤝🏻', '🤝🏼', '🤝🏽', '🤝🏾', '🤝🏿'] },
            { base: '🫶', skins: ['🫶', '🫶🏻', '🫶🏼', '🫶🏽', '🫶🏾', '🫶🏿'] },
            { base: '✌️', skins: ['✌️', '✌🏻', '✌🏼', '✌🏽', '✌🏾', '✌🏿'] },
            '🫡',
            '❤️', '💖', '🥰', '😍', '😂', '🤣',
            '😊', '🥹', '🥳', '😎', '🤗', '😮',
            '😢', '😭', '🔥', '💯', '🎉', '✨',
            '🎂', '🎈', '🥂', '💐', '🌟', '👑',
            '🍰', '☕', '🍕', '🏡', '🌸', '🍀',
            '🤔', '😅', '😡', '👀', '🏆', '🎁',
        ],

        get commentEmojiPalette() {
            const tone = this.commentSkinTone || 0;
            return this.commentEmojiItems.map(item => {
                if (typeof item === 'string') return item;
                return (item.skins && item.skins[tone]) ? item.skins[tone] : item.base;
            });
        },

        commentEmojiMap: {
            like:      '👍',
            likes:     '👍',
            love:      '❤️',
            haha:      '😄',
            wow:       '😮',
            shock:     '😮',
            sad:       '😢',
            angry:     '😠',
            celebrate: '✨',
        },

        async init() {
            if (typeof window !== 'undefined') {
                window.__getHeirloomGlassSvg = getHeirloomGlassSvg;
                window.__HEIRLOOM_REACTIONS = HEIRLOOM_REACTIONS;
                window.__openSharePortal = (post) => this.openSharePortal(post);
            }

            // Register listeners before awaiting the initial fetch - a post created (or a
            // Pusher event received) while that first fetch is still in flight must not be
            // silently dropped because nothing was listening for it yet.
            this.initPusher();
            this.initEventListeners();
            this.loadFamilyRoster();
            await this.fetchPosts();
            await this.loadTrendingHashtags();
            this.scrollToHashPost();
            this.observePostViews();
            this.observeCommentViews();
            this.observeFeedVideos();

            // Set up MutationObserver on feed container so newly added posts or infinite scroll batches
            // automatically have their video autoplay and view observers attached
            if (typeof MutationObserver !== 'undefined') {
                const postContainer = document.getElementById('postIt');
                if (postContainer) {
                    this._feedMutationObserver = new MutationObserver(() => {
                        this.observeFeedVideos();
                        this.observePostViews();
                        this.observeCommentViews();
                    });
                    this._feedMutationObserver.observe(postContainer, { childList: true, subtree: true });
                }
            }

            // Expose globally for dynamic injections
            window.observeFeedVideos = () => this.observeFeedVideos();

            // Expose filter helper globally for post pills
            window.filterByFamilyHashtag = (tag) => {
                this.filterByHashtag(tag);
            };

            // Deep-link listener for in-page hash changes
            window.addEventListener('hashchange', () => this.scrollToHashPost(true));
        },

        // Jump to (and briefly highlight) the post or comment referenced by a #postNNN / #commentNNN link
        // or ?post_no=NNN&comment_no=NNN query params (notifications, email, push). Posts and comments render
        // asynchronously, so browser native hash scroll never finds the element in time.
        // `force` is true for an explicit navigation (notification click); background feed refreshes
        // only handle a given deep link once so they never yank the user back to it.
        scrollToHashPost(force = false) {
            let postNo = 0;
            let commentNo = 0;

            const rawHash = (window.location.hash || '').replace(/^[#?]+/, '');
            const hashMatch = rawHash.match(/^(post|comment)-?(\d+)$/i);
            if (hashMatch) {
                if (hashMatch[1].toLowerCase() === 'comment') commentNo = parseInt(hashMatch[2], 10);
                else postNo = parseInt(hashMatch[2], 10);
            }

            if (window.location.search) {
                try {
                    const params = new URLSearchParams(window.location.search);
                    const qComment = params.get('comment_no') || params.get('comment');
                    const qPost = params.get('post_no') || params.get('post');
                    if (!commentNo && qComment && /^\d+$/.test(qComment)) commentNo = parseInt(qComment, 10);
                    if (!postNo && qPost && /^\d+$/.test(qPost)) postNo = parseInt(qPost, 10);
                } catch (e) {
                    console.warn('[Feed] Search param parse error:', e);
                }
            }

            if (!postNo && !commentNo) return;

            const key = `${postNo}:${commentNo}:${window.location.search}${window.location.hash}`;
            if (!force && this._handledDeepLink === key) return;
            this._handledDeepLink = key;

            const findPostLocal = () => (Array.isArray(this.posts) ? this.posts : []).find(p =>
                (postNo && parseInt(p?.post_no, 10) === postNo)
                || (commentNo && Array.isArray(p?.comments) && p.comments.some(c => parseInt(c?.comment_no, 10) === commentNo))
            );

            const expandThread = () => {
                if (!commentNo) return;
                const owner = findPostLocal();
                const found = owner?.comments?.find(c => parseInt(c.comment_no, 10) === commentNo);
                if (found) {
                    const rootNo = found.parent_comment_no ? String(found.parent_comment_no) : String(found.comment_no);
                    this.threadExpanded[rootNo] = true;
                }
            };

            const highlight = (el, cls) => {
                el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                el.classList.add(cls);
                setTimeout(() => el.classList.remove(cls), 2500);
            };

            const locate = () => {
                if (commentNo) {
                    const c = document.getElementById('comment' + commentNo)
                        || document.querySelector(`[data-comment-no="${commentNo}"]`);
                    if (c) return { el: c, cls: 'highlighted-comment' };
                }
                if (postNo) {
                    const p = document.getElementById('post' + postNo)
                        || document.querySelector(`[data-post-no="${postNo}"]`);
                    if (p) return { el: p, cls: 'highlighted-post' };
                }
                return null;
            };

            // Poll until the target renders. A comment target waits for the comment itself, and only
            // falls back to its parent post if the comment never shows (e.g. it was deleted).
            const poll = (maxAttempts, onTimeout) => {
                let attempts = 0;
                const interval = setInterval(() => {
                    attempts++;
                    expandThread();
                    const hit = locate();
                    const commentPending = commentNo && hit && hit.cls === 'highlighted-post' && attempts < maxAttempts;
                    if (hit && !commentPending) {
                        clearInterval(interval);
                        highlight(hit.el, hit.cls);
                    } else if (attempts >= maxAttempts) {
                        clearInterval(interval);
                        if (onTimeout) onTimeout();
                    }
                }, 100);
            };

            // 5. The post is not in the loaded feed batch (older or tagged post): fetch it, then retry.
            const fetchMissingPost = () => {
                if (findPostLocal() || !postNo) return;
                axios.get(`/api/posts/${postNo}`).then(res => {
                    if (res?.data?.status === 'success' && res?.data?.data) {
                        const postData = this.normalizePost(res.data.data);
                        if (!this.posts.some(p => parseInt(p?.post_no, 10) === postNo)) {
                            this.posts.unshift(postData);
                        }
                        poll(30);
                    }
                }).catch(() => {});
            };

            expandThread();
            poll(30, fetchMissingPost);
        },

        async fetchPosts(options = {}) {
            const filter = options.filter || (this.activeStreamFilter === 'tagged' ? 'tagged' : '');
            const seq = ++this._fetchSeq;
            this.isLoading = this.posts.length === 0;
            this.errorMessage = '';

            // 1. Instant offline cache hydration (only if on default 'all' stream)
            if (!filter && window.offlineSync && typeof window.offlineSync.getCachedFeed === 'function') {
                try {
                    const cachedPosts = await window.offlineSync.getCachedFeed();
                    if (seq !== this._fetchSeq) return;
                    if (Array.isArray(cachedPosts) && cachedPosts.length > 0 && this.posts.length === 0) {
                        // Only hydrate the first page from cache; the rest streams in on scroll.
                        this.posts = cachedPosts.slice(0, this.feedPageSize).map(p => this.normalizePost(p));
                        this.isLoading = false;
                    }
                } catch (cacheErr) {
                    console.warn('[Feed] Offline cache read:', cacheErr);
                }
            }

            // 2. Fetch fresh updates from server
            try {
                // Refreshes keep the depth already scrolled (min one page, max 50) so the list doesn't collapse.
                const depth = Math.min(50, Math.max(this.feedPageSize, this._serverLoaded || 0));
                const params = new URLSearchParams({ limit: String(depth), offset: '0' });
                if (filter) params.set('filter', filter);
                const response = await axios.get(`/post/getAllPostCommentByFamCode?${params.toString()}`);
                if (seq !== this._fetchSeq) return;
                const rawPosts = response?.data?.message?.message;
                
                if (Array.isArray(rawPosts)) {
                    this._serverLoaded = rawPosts.length;
                    this.feedHasMore = !!response?.data?.message?.pagination?.has_more;
                    const now = Date.now();
                    const serverPosts = rawPosts.map(p => this.normalizePost(p));
                    const serverIds = new Set(serverPosts.map(p => String(p.post_no)));
                    const stillPending = [];
                    const missingLive = [];
                    for (const entry of (this._pendingLivePosts || [])) {
                        if (!entry || !entry.post || (now - entry.ts) > 30000) continue;
                        const idKey = String(entry.post.post_no);
                        if (serverIds.has(idKey)) {
                            // Server snapshot caught up; keep comparison metadata if server copy lacks it yet.
                            if (entry.post.comparison) {
                                const srv = serverPosts.find(p => String(p.post_no) === idKey);
                                if (srv && !srv.comparison) srv.comparison = entry.post.comparison;
                            }
                            continue;
                        }
                        stillPending.push(entry);
                        if (!filter) missingLive.push(entry.post);
                    }
                    this._pendingLivePosts = stillPending;
                    this.posts = missingLive.length > 0 ? [...missingLive, ...serverPosts] : serverPosts;
                    // Update offline store in background if main stream
                    if (!filter && window.offlineSync && typeof window.offlineSync.cacheFeed === 'function') {
                        window.offlineSync.cacheFeed(rawPosts).catch(() => {});
                    }
                    this.scrollToHashPost();
                    this.observePostViews();
                    this.observeCommentViews();
                    this.observeFeedVideos();
                } else if (this.posts.length === 0) {
                    this.posts = [];
                }
            } catch (err) {
                console.error('Failed to load posts from network:', err);
                if (this.posts.length === 0) {
                    this.errorMessage = 'Unable to load family posts. Please check your network connection.';
                }
            } finally {
                this.isLoading = false;
            }
        },

        async loadMorePosts() {
            if (this.isLoadingMore || !this.feedHasMore || this.isLoading || this.posts.length === 0) return;
            this.isLoadingMore = true;
            try {
                const filter = this.activeStreamFilter === 'tagged' ? 'tagged' : '';
                const params = new URLSearchParams({ limit: String(this.feedPageSize), offset: String(this._serverLoaded) });
                if (filter) params.set('filter', filter);
                const response = await axios.get(`/post/getAllPostCommentByFamCode?${params.toString()}`);
                const raw = response?.data?.message?.message;
                if (Array.isArray(raw)) {
                    const seen = new Set(this.posts.map(p => String(p.post_no)));
                    const fresh = raw.filter(p => !seen.has(String(p.post_no))).map(p => this.normalizePost(p));
                    this.posts = this.posts.concat(fresh);
                    this._serverLoaded += raw.length;
                    this.feedHasMore = raw.length > 0 && !!response?.data?.message?.pagination?.has_more;
                    this.$nextTick(() => {
                        this.observePostViews();
                        this.observeCommentViews();
                        this.observeFeedVideos();
                    });
                } else {
                    this.feedHasMore = false;
                }
            } catch (err) {
                console.warn('[Feed] Load more failed:', err);
            } finally {
                this.isLoadingMore = false;
            }
        },

        async setStreamFilter(filterType) {
            this.activeStreamFilter = filterType;
            this._serverLoaded = 0;
            this.feedHasMore = false;
            this.isLoading = true;
            await this.fetchPosts({ filter: filterType === 'tagged' ? 'tagged' : '' });
        },


        observePostViews() {
            if (typeof IntersectionObserver === 'undefined') return;
            if (!this._postObserver) {
                this._postObserver = new IntersectionObserver((entries) => {
                    entries.forEach(entry => {
                        if (entry.isIntersecting) {
                            const postNo = parseInt(entry.target.getAttribute('data-post-no') || '0', 10);
                            if (postNo > 0) {
                                this.recordPostView(postNo);
                                this._postObserver.unobserve(entry.target);
                            }
                        }
                    });
                }, { threshold: 0.4 });
            }
            setTimeout(() => {
                const postEls = document.querySelectorAll('.feed-post-card[data-post-no]');
                postEls.forEach(el => {
                    const pNo = parseInt(el.getAttribute('data-post-no') || '0', 10);
                    if (pNo > 0 && !this.viewedPostNos.has(pNo)) {
                        this._postObserver.observe(el);
                    }
                });
            }, 300);
        },

        async recordPostView(postNo) {
            if (!postNo || this.viewedPostNos.has(postNo)) return;
            this.viewedPostNos.add(postNo);
            try {
                const csrfToken = getCsrfToken();
                const headers = { 'Content-Type': 'application/json' };
                if (csrfToken) {
                    headers['X-CSRF-TOKEN'] = csrfToken;
                    headers['X-XSRF-TOKEN'] = csrfToken;
                }
                const res = await axios.post('/api/posts/view', { post_no: postNo }, { headers });
                if (res.data?.status === 'success' && typeof res.data.views_count === 'number') {
                    const post = this.posts.find(p => p.post_no === postNo);
                    if (post) {
                        post.views_count = res.data.views_count;
                    }
                }
            } catch (err) {
                // Silently ignore view counter increments
            }
        },

        observeCommentViews() {
            if (typeof IntersectionObserver === 'undefined') return;
            if (!this.viewedCommentNos) {
                this.viewedCommentNos = new Set();
            }
            if (!this._commentObserver) {
                this._commentObserver = new IntersectionObserver((entries) => {
                    entries.forEach(entry => {
                        if (entry.isIntersecting) {
                            const cNo = parseInt(entry.target.getAttribute('data-comment-no') || '0', 10);
                            if (cNo > 0) {
                                this.recordCommentView(cNo);
                                this._commentObserver.unobserve(entry.target);
                            }
                        }
                    });
                }, { threshold: 0.3 });
            }
            setTimeout(() => {
                const commentEls = document.querySelectorAll('.feed-comment-item[data-comment-no]');
                commentEls.forEach(el => {
                    const cNo = parseInt(el.getAttribute('data-comment-no') || '0', 10);
                    if (cNo > 0 && !this.viewedCommentNos.has(cNo)) {
                        this._commentObserver.observe(el);
                    }
                });
            }, 300);
        },

        async recordCommentView(commentNo) {
            if (!commentNo || this.viewedCommentNos.has(commentNo)) return;
            this.viewedCommentNos.add(commentNo);
            try {
                const csrfToken = getCsrfToken();
                const headers = { 'Content-Type': 'application/json' };
                if (csrfToken) {
                    headers['X-CSRF-TOKEN'] = csrfToken;
                    headers['X-XSRF-TOKEN'] = csrfToken;
                }
                const res = await axios.post('/api/comments/view', { comment_no: commentNo }, { headers });
                if (res.data?.status === 'success' && typeof res.data.views_count === 'number') {
                    for (const post of this.posts) {
                        if (Array.isArray(post.comments)) {
                            const c = post.comments.find(item => item.comment_no === commentNo);
                            if (c) {
                                c.views_count = res.data.views_count;
                                break;
                            }
                        }
                    }
                }
            } catch (err) {
                // Silently ignore view counter increments
            }
        },

        observeFeedVideos() {
            if (typeof IntersectionObserver === 'undefined') return;

            if (!this._feedVideoObserver) {
                this._activePlayingFeedVideo = null;

                this._feedVideoObserver = new IntersectionObserver((entries) => {
                    entries.forEach(entry => {
                        const video = entry.target;
                        if (!video || !(video instanceof HTMLVideoElement)) return;

                        if (entry.isIntersecting && entry.intersectionRatio >= 0.45) {
                            // Autoplay video when in view during scrolling
                            if (!video._userManuallyPaused) {
                                if (this._activePlayingFeedVideo && this._activePlayingFeedVideo !== video && !this._activePlayingFeedVideo.paused) {
                                    this._activePlayingFeedVideo._autoPlaying = false;
                                    this._activePlayingFeedVideo.pause();
                                }
                                this._activePlayingFeedVideo = video;

                                video.muted = true;
                                video.defaultMuted = true;
                                video.setAttribute('muted', '');
                                video.playsInline = true;
                                video.setAttribute('playsinline', '');
                                video.setAttribute('webkit-playsinline', '');
                                video._autoPlaying = true;
                                const playPromise = video.play();
                                if (playPromise !== undefined) {
                                    playPromise.catch(() => {
                                        video._autoPlaying = false;
                                        if (!video.muted) {
                                            video.muted = true;
                                            video.defaultMuted = true;
                                            video.setAttribute('muted', '');
                                            video.play().catch(() => {});
                                        }
                                    });
                                }
                            }
                        } else if (!entry.isIntersecting || entry.intersectionRatio < 0.2) {
                            // Stop playing video when scrolled out of view
                            if (!video.paused) {
                                video._autoPlaying = false;
                                video.pause();
                            }
                            if (this._activePlayingFeedVideo === video) {
                                this._activePlayingFeedVideo = null;
                            }
                            // Reset user pause lock when scrolled completely away so it can autoplay next time
                            video._userManuallyPaused = false;
                        }
                    });
                }, {
                    threshold: [0.0, 0.2, 0.45, 0.75]
                });
            }

            if (!this._feedMultiVideoObserver) {
                this._feedMultiVideoObserver = new IntersectionObserver((entries) => {
                    entries.forEach(entry => {
                        const container = entry.target;
                        if (!container) return;

                        if (entry.isIntersecting && entry.intersectionRatio >= 0.35) {
                            // Container in view: autoplay the currently visible card in the horizontal track
                            const track = container.querySelector('.multi-video-scroll-track');
                            if (!track) return;
                            const cards = Array.from(track.querySelectorAll('.multi-video-card'));
                            if (!cards.length) return;
                            const maxScroll = Math.max(0, track.scrollWidth - track.clientWidth);
                            let activeCard = cards[0];
                            if (maxScroll > 0 && track.scrollLeft >= maxScroll - 16) {
                                activeCard = cards[cards.length - 1];
                            } else {
                                let minDiff = Infinity;
                                cards.forEach(c => {
                                    const diff = Math.abs(track.scrollLeft - c.offsetLeft);
                                    if (diff < minDiff) {
                                        minDiff = diff;
                                        activeCard = c;
                                    }
                                });
                            }
                            const targetVideo = activeCard ? activeCard.querySelector('video') : null;
                            if (targetVideo && !targetVideo._userManuallyPaused) {
                                cards.forEach(c => {
                                    const v = c.querySelector('video');
                                    if (v && v !== targetVideo && !v.paused) v.pause();
                                });
                                if (this._activePlayingFeedVideo && this._activePlayingFeedVideo !== targetVideo && !this._activePlayingFeedVideo.paused) {
                                    this._activePlayingFeedVideo.pause();
                                }
                                this._activePlayingFeedVideo = targetVideo;
                                targetVideo.muted = true;
                                targetVideo._autoPlaying = true;
                                const safeFeedPlay = () => {
                                    if (this._activePlayingFeedVideo !== targetVideo || targetVideo._userManuallyPaused) return;
                                    targetVideo.play().catch(() => {
                                        if (targetVideo.paused) {
                                            targetVideo.dispatchEvent(new CustomEvent('buffering-clear'));
                                        }
                                    });
                                };
                                if (targetVideo.readyState >= 2) {
                                    safeFeedPlay();
                                } else {
                                    if (targetVideo.preload !== 'auto') {
                                        targetVideo.preload = 'auto';
                                    }
                                    if (!targetVideo._awaitingFeedMultiPlay) {
                                        targetVideo._awaitingFeedMultiPlay = true;
                                        const onReady = () => {
                                            targetVideo._awaitingFeedMultiPlay = false;
                                            targetVideo.removeEventListener('loadeddata', onReady);
                                            targetVideo.removeEventListener('canplay', onReady);
                                            targetVideo.removeEventListener('error', onFail);
                                            safeFeedPlay();
                                        };
                                        const onFail = () => {
                                            targetVideo._awaitingFeedMultiPlay = false;
                                            targetVideo.removeEventListener('loadeddata', onReady);
                                            targetVideo.removeEventListener('canplay', onReady);
                                            targetVideo.removeEventListener('error', onFail);
                                            targetVideo.dispatchEvent(new CustomEvent('buffering-clear'));
                                        };
                                        targetVideo.addEventListener('loadeddata', onReady, { once: true });
                                        targetVideo.addEventListener('canplay', onReady, { once: true });
                                        targetVideo.addEventListener('error', onFail, { once: true });
                                    }
                                }
                            }
                        } else if (!entry.isIntersecting || entry.intersectionRatio < 0.15) {
                            // Scrolled away: pause all videos in this multi-video container
                            const track = container.querySelector('.multi-video-scroll-track');
                            if (track) {
                                track.querySelectorAll('video').forEach(v => {
                                    if (!v.paused) {
                                        v._autoPlaying = false;
                                        v.pause();
                                    }
                                    v._userManuallyPaused = false;
                                });
                            }
                        }
                    });
                }, {
                    threshold: [0.0, 0.15, 0.35, 0.7]
                });
            }

            if (!this._feedVideoPreloadObserver) {
                this._feedVideoPreloadObserver = new IntersectionObserver((entries) => {
                    entries.forEach(entry => {
                        if (!entry.isIntersecting) return;
                        const el = entry.target;
                        const videos = (el instanceof HTMLVideoElement)
                            ? [el]
                            : Array.from(el.querySelectorAll('video'));
                        videos.forEach(v => {
                            if (v && v.preload !== 'auto') {
                                v.preload = 'auto';
                            }
                        });
                        this._feedVideoPreloadObserver.unobserve(el);
                    });
                }, {
                    rootMargin: '450px 0px'
                });
            }

            setTimeout(() => {
                // If master __FPFeedVideoCoordinator is active on the page, delegate feed video evaluation
                // to it to prevent competing observer thrashing and duplicate play/pause races.
                if (window.__FPFeedVideoCoordinator && typeof window.__FPFeedVideoCoordinator.scheduleEvaluate === 'function') {
                    const videoEls = document.querySelectorAll('video.feed-post-video');
                    videoEls.forEach(video => {
                        video.playsInline = true;
                        video.setAttribute('playsinline', '');
                        video.setAttribute('webkit-playsinline', '');
                    });
                    window.__FPFeedVideoCoordinator.scheduleEvaluate();
                    return;
                }

                // Observe multi-video containers for sequential autoplay & pre-buffering
                const multiContainers = document.querySelectorAll('.multi-video-horizontal-container');
                multiContainers.forEach(mc => {
                    if (!mc.dataset.multiFeedObserved) {
                        mc.dataset.multiFeedObserved = 'true';
                        this._feedMultiVideoObserver.observe(mc);
                        this._feedVideoPreloadObserver.observe(mc);
                    }
                });

                // Observe single videos (excluding those inside multi-video cards)
                const videoEls = document.querySelectorAll('video.feed-post-video:not(.multi-video-card video), .video-embed-container:not(.multi-video-horizontal-container) video');
                videoEls.forEach(video => {
                    if (!video.dataset.feedObserved) {
                        video.dataset.feedObserved = 'true';
                        video.playsInline = true;
                        video.setAttribute('playsinline', '');
                        video.setAttribute('webkit-playsinline', '');

                        this._feedVideoPreloadObserver.observe(video);
                        this._feedVideoObserver.observe(video);
                    }
                });
            }, 120);
        },

        async openPostViewersModal(post) {
            if (!post || !post.post_no) return;
            this.viewersType = 'post';
            this.viewersTargetNo = post.post_no;
            this.viewersCount = post.views_count || 0;
            this.viewersList = [];
            this.viewersSearchQuery = '';
            this.viewersLoading = true;
            this.isViewersModalOpen = true;

            try {
                const res = await axios.get(`/api/posts/${post.post_no}/viewers`);
                if (res.data?.status === 'success') {
                    this.viewersList = Array.isArray(res.data.viewers) ? res.data.viewers : [];
                    this.viewersCount = typeof res.data.views_count === 'number' ? res.data.views_count : this.viewersList.length;
                }
            } catch (err) {
                console.error('[openPostViewersModal] Failed to fetch viewers:', err);
            } finally {
                this.viewersLoading = false;
            }
        },

        async openCommentViewersModal(comment) {
            if (!comment || !comment.comment_no) return;
            this.viewersType = 'comment';
            this.viewersTargetNo = comment.comment_no;
            this.viewersCount = comment.views_count || 0;
            this.viewersList = [];
            this.viewersSearchQuery = '';
            this.viewersLoading = true;
            this.isViewersModalOpen = true;

            try {
                const res = await axios.get(`/api/comments/${comment.comment_no}/viewers`);
                if (res.data?.status === 'success') {
                    this.viewersList = Array.isArray(res.data.viewers) ? res.data.viewers : [];
                    this.viewersCount = typeof res.data.views_count === 'number' ? res.data.views_count : this.viewersList.length;
                }
            } catch (err) {
                console.error('[openCommentViewersModal] Failed to fetch viewers:', err);
            } finally {
                this.viewersLoading = false;
            }
        },

        closeViewersModal() {
            this.isViewersModalOpen = false;
            this.viewersList = [];
            this.viewersSearchQuery = '';
        },

        getFilteredViewers() {
            if (!this.viewersSearchQuery || !this.viewersSearchQuery.trim()) {
                return this.viewersList;
            }
            const q = this.viewersSearchQuery.toLowerCase().trim();
            return this.viewersList.filter(v => {
                const fullName = `${v.firstName || ''} ${v.lastName || ''}`.toLowerCase();
                return fullName.includes(q);
            });
        },

        getViewerAvatar(viewer) {
            const img = viewer?.profile_img || viewer?.img;
            if (!img) return '/public/avatar/avatarM.png';
            if (img.startsWith('/') || img.startsWith('http')) return img;
            return `/resources/images/profile/${img}`;
        },

        formatViewerTime(dateStr) {
            if (!dateStr) return 'Recently';
            try {
                const d = new Date(dateStr.replace(/-/g, '/'));
                if (isNaN(d.getTime())) return 'Recently';
                return format(d);
            } catch (e) {
                return 'Recently';
            }
        },

        async loadFamilyRoster() {
            if (this.familyRoster && this.familyRoster.length > 0) return;
            try {
                const res = await axios.get('/allMembers/processApiData');
                const members = res?.data?.data || res?.data?.message || [];
                if (Array.isArray(members)) {
                    this.familyRoster = members.map(m => ({
                        id: String(m.id || ''),
                        firstName: String(m.firstName || '').trim(),
                        lastName: String(m.lastName || '').trim(),
                        img: m.img || ''
                    }));
                }
            } catch (err) {
                // Non-blocking
            }
        },

        renderHashtags(message, arEmoji = null) {
            message = message || '';
            // Attached 3D emoji sits inline at the end of the caption, like a typed emoji.
            if (arEmoji && /^[a-z0-9_]+_3d$/i.test(arEmoji) && !message.includes(':' + arEmoji + ':')) {
                message = (message.trim() ? message.replace(/\s+$/, '') + ' ' : '') + ':' + arEmoji + ':';
            }
            if (!message) return '';
            let safeText = this.escapeHtml(message);
            // A caption made only of living emojis renders them sticker-sized so they stand out.
            const stickerRe = /:(?:[a-z0-9_]+_3d|me_[a-z]+@[A-Za-z0-9_-]{1,64}):/gi;
            const emojiOnly = /:(?:[a-z0-9_]+_3d|me_[a-z]+@[A-Za-z0-9_-]{1,64}):/i.test(message) && message.replace(stickerRe, '').trim() === '';
            const liveEmojiClass = emojiOnly ? 'atg-emoji-container atg-live-emoji atg-live-emoji--jumbo' : 'atg-emoji-container atg-live-emoji';

            // Render 3D family emojis (:family_roots_3d:, :family_clap_dark_3d:, etc.).
            // Any :<id>_3d: token is accepted only if it is a known catalog id (incl. tone variants),
            // so new catalog emojis render automatically without touching this regex.
            // Me-stickers (RFC-0011): :me_<reaction>@<userId>: → the author's avatar doing that reaction.
            // The server strips tokens naming anyone but the author, and serves the image only to family.
            const stickerClass = emojiOnly ? 'atg-me-sticker atg-me-sticker--jumbo' : 'atg-me-sticker';
            safeText = safeText.replace(/:me_(hello|laugh|wow|love|nod|dance|point|clap)@([A-Za-z0-9_-]{1,64}):/g, (match, reaction, uid) => {
                return `<span class="${stickerClass}" role="button" tabindex="0" data-testid="me-sticker" onclick="event.stopPropagation(); window.AtgEmojiEngine && window.AtgEmojiEngine.tapSticker(this, '${reaction}')" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}"><img src="/api/emoji/avatar-sticker/${uid}/${reaction}?v=live2" loading="lazy" width="64" height="64" alt="Avatar sticker: ${reaction}" title="Tap to replay" onerror="this.closest('.atg-me-sticker').remove()"></span>`;
            });

            const knownIds = this.livingEmojiIdSet();
            safeText = safeText.replace(/:([a-z0-9_]+_3d):/gi, (match, rawId) => {
                const emojiId = rawId.toLowerCase();
                if (knownIds && !knownIds.has(emojiId)) return match;
                return `<span class="${liveEmojiClass}" role="button" tabindex="0" onclick="event.stopPropagation(); window.AtgEmojiEngine && window.AtgEmojiEngine.tapLive(this, '${emojiId}')" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}"><img src="/public/img/emoji/${emojiId}.svg?v=20261107a" onerror="this.src='/img/emoji/${emojiId}.svg?v=20261107a'" class="atg-3d-emoji" loading="lazy" width="26" height="26" alt="${emojiId}" title="Tap to play · tap again for 3D / AR"></span>`;
            });

            // Linkify URLs (including scheme-less www. and common-TLD domains) into secure clickable links
            safeText = safeText.replace(/(https?:\/\/[^\s<>"'`]+)|(?:(^|[\s(\[{"']))((?:www\.[a-z0-9-]+(?:\.[a-z0-9-]+)+|[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9-]{1,63})*\.(?:com|org|net|io|app|dev|co\.uk|org\.uk|uk|edu|gov|ai|me|info|biz|tv|co))(?:\/[^\s<>"'`]*)?)(?![a-z0-9@._-])/gi, (match, fullUrl, prefix, bareDomain) => {
                if (fullUrl) {
                    const cleanHref = fullUrl.replace(/[.,;:!?)]+$/, '');
                    return `<a href="${cleanHref}" target="_blank" rel="noopener noreferrer" class="text-primary fw-medium text-decoration-underline" style="word-break: break-all;" onclick="event.stopPropagation();">${cleanHref}</a>`;
                }
                const cleanLabel = (bareDomain || '').replace(/[.,;:!?)]+$/, '');
                const cleanHref = `https://${cleanLabel}`;
                return `${prefix || ''}<a href="${cleanHref}" target="_blank" rel="noopener noreferrer" class="text-primary fw-medium text-decoration-underline" style="word-break: break-all;" onclick="event.stopPropagation();">${cleanLabel}</a>`;
            });

            // Highlight @First Last mentions as viewer-relative kinship chips
            if (!this._parsedFeedBootstrap && typeof document !== 'undefined') {
                const bootEl = document.getElementById('feedBootstrapData') || document.getElementById('feed-bootstrap-json');
                if (bootEl) {
                    try {
                        this._parsedFeedBootstrap = JSON.parse(bootEl.textContent || '{}');
                    } catch (_) {
                        this._parsedFeedBootstrap = {};
                    }
                } else {
                    this._parsedFeedBootstrap = {};
                }
            }
            const boot = this._parsedFeedBootstrap || {};
            safeText = renderKinshipMentionsHtml(safeText, {
                enabled: String(boot.kinshipHonorifics || 'on').toLowerCase() !== 'off',
                directory: boot.mentionDirectory || null,
                currentUserId: String(this.currentUserId || boot.userId || ''),
            });

            // Hashtag pills (require word boundary/whitespace or start, never preceded by & or inside an entity, must start with a letter)
            return safeText.replace(/(?<![&\w])#([a-zA-Z][a-zA-Z0-9_]{1,39})(?!;)/gu, (match, tag) => {
                const cleanTag = tag.toLowerCase();
                return `<span class="badge family-tag-pill" role="button" tabindex="0" onclick="window.filterByFamilyHashtag('${cleanTag}')" title="Filter family memories by #${cleanTag}"><i class="bi bi-hash me-0.5"></i>${tag}</span>`;
            });
        },

        renderCommentText(comment) {
            return this.renderHashtags(comment);
        },

        async lazyFetchLinkPreview(post, url) {
            if (!post || !url) return;
            return this.lazyFetchAllLinkPreviews(post, [url]);
        },

        async lazyFetchAllLinkPreviews(post, urls) {
            if (!post || !Array.isArray(urls) || urls.length === 0) return;
            try {
                const results = await Promise.all(
                    urls.slice(0, 6).map(u =>
                        axios.get(`/api/link-preview?url=${encodeURIComponent(u)}`)
                            .then(res => (res?.data?.status === 'success' && res?.data?.data) ? { url: u, data: res.data.data } : null)
                            .catch(() => null)
                    )
                );
                const valid = results.filter(Boolean);
                if (valid.length === 0) return;

                const target = this.posts?.find(p => p?.post_no === post.post_no) || post;
                if (!target.link_preview) {
                    target.link_preview = valid[0].data;
                }

                const mergedImages = Array.isArray(target.images) ? [...target.images] : [];
                const mergedVideos = Array.isArray(target.videos) ? [...target.videos] : [];

                valid.forEach(({ url, data: d }) => {
                    if (Array.isArray(d.album_images) && d.album_images.length > 0) {
                        d.album_images.forEach(img => {
                            if (img && !mergedImages.includes(img) && mergedImages.length < 6) {
                                mergedImages.push(img);
                            }
                        });
                    } else if (
                        (d.is_photo_link || d.is_google_photo)
                        && (d.photo_url || d.image)
                        && !d.is_video
                        && (!d.album_videos || d.album_videos.length === 0)
                    ) {
                        const photoAsset = d.photo_url || d.image;
                        if (photoAsset && !mergedImages.includes(photoAsset) && mergedImages.length < 6) {
                            mergedImages.push(photoAsset);
                        }
                    }

                    if (Array.isArray(d.album_videos) && d.album_videos.length > 0) {
                        d.album_videos.forEach((vUrl, vIdx) => {
                            if (mergedVideos.length >= 6) return;
                            const proxiedUrl = Array.isArray(d.proxied_album_videos) && d.proxied_album_videos[vIdx]
                                ? d.proxied_album_videos[vIdx]
                                : vUrl;
                            const desc = formatVideoDescriptor({
                                originalUrl: vUrl,
                                embedUrl: proxiedUrl,
                                thumbnailUrl: vUrl.includes('googleusercontent.com')
                                    ? vUrl.replace(/=.*$/i, '=s1600-no')
                                    : null,
                            });
                            if (!desc) return;
                            const isDup = mergedVideos.some(ev => ev && (ev.originalUrl === desc.originalUrl || ev.embedUrl === desc.embedUrl));
                            if (!isDup) mergedVideos.push(desc);
                        });
                    } else if (d.is_video && (d.video_url || d.url)) {
                        const rawVidUrl = d.video_url || d.url;
                        const proxiedUrl = d.proxied_video_url || rawVidUrl;
                        const desc = formatVideoDescriptor({
                            originalUrl: rawVidUrl,
                            embedUrl: proxiedUrl,
                            thumbnailUrl: d.image || d.photo_url || null,
                        });
                        if (desc && mergedVideos.length < 6) {
                            const isDup = mergedVideos.some(ev => ev && (ev.originalUrl === desc.originalUrl || ev.embedUrl === desc.embedUrl));
                            if (!isDup) mergedVideos.push(desc);
                        }
                    }

                    if (d.is_photo_link || d.is_google_photo || d.album_images?.length || d.album_videos?.length || d.is_video) {
                        const origUrl = d.original_url || url || '';
                        const canonUrl = d.url || '';
                        let cleanText = target.displayMessage || target.postMessage || '';
                        if (origUrl) cleanText = cleanText.split(origUrl).join('');
                        if (canonUrl) cleanText = cleanText.split(canonUrl).join('');
                        cleanText = cleanText.replace(/https?:\/\/(?:photos\.app\.goo\.gl|photos\.google\.com)\/[^\s<>"']+/gi, '');
                        target.displayMessage = this.normalizeEmojiText(cleanText.trim());
                    }
                });

                if (mergedVideos.length > 0) {
                    target.videos = mergedVideos;
                    target.video = mergedVideos[0];
                    this.$nextTick(() => this.observeFeedVideos());
                }
                if (mergedImages.length > 0 && mergedVideos.length === 0) {
                    target.images = mergedImages;
                }
                target.displayMessage = this.getMediaCaption(target);
            } catch (_) {
                // Silently ignore if unresolvable
            }
        },

        async loadTrendingHashtags() {
            try {
                const res = await axios.get('/api/hashtags/trending?limit=10');
                if (res?.data?.status === 'success' && Array.isArray(res.data.tags)) {
                    this.trendingHashtags = res.data.tags;
                }
            } catch (e) {
                console.warn('[Feed] Trending hashtags load failed:', e);
            }
        },

        async filterByHashtag(tag) {
            if (!tag) return;
            const cleanTag = tag.toLowerCase().replace(/^#/, '');
            this.isLoading = true;
            this.activeHashtagFilter = cleanTag;
            this.isHashtagFilterActive = true;

            try {
                const res = await axios.get(`/api/hashtags/stream?tag=${encodeURIComponent(cleanTag)}`);
                const streamData = res?.data?.data;
                if (streamData && Array.isArray(streamData.items)) {
                    this.posts = streamData.items.map(p => this.normalizePost(p));
                } else {
                    this.posts = [];
                }
            } catch (err) {
                console.error('[Feed] Failed to filter by hashtag:', err);
                Swal.fire({
                    icon: 'error',
                    title: 'Memory Stream Error',
                    text: 'Could not load memories for this hashtag.',
                    confirmButtonColor: '#a31621'
                });
            } finally {
                this.isLoading = false;
                const feedElem = document.getElementById('postIt');
                if (feedElem) {
                    feedElem.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            }
        },

        async clearHashtagFilter() {
            this.activeHashtagFilter = null;
            this.isHashtagFilterActive = false;
            await this.fetchPosts();
            await this.loadTrendingHashtags();
        },

        toggleCommentForm(postNo) {
            this.activeCommentForms[postNo] = !this.activeCommentForms[postNo];
            if (this.activeCommentForms[postNo]) {
                setTimeout(() => this.observeCommentViews(), 200);
            }
        },

        // ── Threaded replies (one level: a reply to a reply hangs under the top-level comment) ──

        /**
         * Top-level comments in feed order, each followed by its replies.
         * If a root comment has > 2 replies and the thread is not expanded, only the first 2
         * replies are shown, followed by an interactive expansion toggle.
         */
        threadedComments(post) {
            const all = Array.isArray(post?.comments) ? post.comments : [];
            const known = new Set(all.map(c => String(c?.comment_no)));
            const repliesOf = {};
            const roots = [];
            for (const c of all) {
                const parent = c?.parent_comment_no ? String(c.parent_comment_no) : '';
                if (parent && known.has(parent)) {
                    (repliesOf[parent] = repliesOf[parent] || []).push(c);
                } else {
                    roots.push(c);
                }
            }

            const result = [];
            for (const root of roots) {
                result.push(root);
                const rootNo = String(root.comment_no);
                const replies = repliesOf[rootNo] || [];
                if (replies.length <= 2 || this.threadExpanded[rootNo]) {
                    result.push(...replies);
                } else {
                    result.push(...replies.slice(0, 2));
                }
            }
            return result;
        },

        getThreadRoot(post, comment) {
            if (!comment) return null;
            const parent = comment.parent_comment_no ? String(comment.parent_comment_no) : '';
            if (!parent) return comment;
            const all = Array.isArray(post?.comments) ? post.comments : [];
            return all.find(c => String(c?.comment_no) === parent) || comment;
        },

        getRepliesForRoot(post, rootComment) {
            const rootNo = String(rootComment?.comment_no || '');
            if (!rootNo) return [];
            const all = Array.isArray(post?.comments) ? post.comments : [];
            return all.filter(c => String(c?.parent_comment_no || '') === rootNo);
        },

        getTotalReplyCount(post, rootComment) {
            return this.getRepliesForRoot(post, rootComment).length;
        },

        getHiddenReplyCount(post, rootComment) {
            const rootNo = String(rootComment?.comment_no || '');
            if (!rootNo || this.threadExpanded[rootNo]) return 0;
            const total = this.getTotalReplyCount(post, rootComment);
            return total > 2 ? total - 2 : 0;
        },

        toggleThread(rootCommentNo) {
            const key = String(rootCommentNo);
            this.threadExpanded[key] = !this.threadExpanded[key];
            if (this.threadExpanded[key]) {
                setTimeout(() => this.observeCommentViews(), 200);
            }
        },

        isLastVisibleInThread(post, comment) {
            if (!comment) return false;
            const root = this.getThreadRoot(post, comment);
            if (!root) return false;
            const rootNo = String(root.comment_no);
            const replies = this.getRepliesForRoot(post, root);
            if (replies.length === 0) {
                return String(comment.comment_no) === rootNo;
            }
            const isExp = !!this.threadExpanded[rootNo];
            const visibleReplies = (replies.length <= 2 || isExp) ? replies : replies.slice(0, 2);
            const lastItem = visibleReplies[visibleReplies.length - 1];
            return String(comment.comment_no) === String(lastItem?.comment_no);
        },

        isReply(post, comment) {
            const parent = comment?.parent_comment_no;
            return !!parent && (post?.comments || []).some(c => String(c?.comment_no) === String(parent));
        },

        startReply(post, comment) {
            const postNo = post?.post_no;
            if (!postNo || !comment?.comment_no) return;
            this.replyingTo[postNo] = { comment_no: comment.comment_no, fullName: comment.fullName || 'Family Member' };
            this.activeCommentForms[postNo] = true;
            const root = this.getThreadRoot(post, comment);
            if (root?.comment_no) {
                this.threadExpanded[String(root.comment_no)] = true;
            }
            // Pre-fill an @mention of the person being answered (server resolves it to a notification).
            if (!(this.commentInputs[postNo] || '').trim() && String(comment.id) !== String(this.currentUserId)) {
                this.commentInputs[postNo] = `@${comment.fullName} `;
            }
            this.$nextTick(() => {
                const el = document.querySelector(`input[data-comment-input="${postNo}"]`);
                if (el) {
                    el.focus();
                    el.setSelectionRange(el.value.length, el.value.length);
                }
            });
        },

        cancelReply(postNo) {
            this.replyingTo[postNo] = null;
        },

        async handleCommentInput(postNo, event) {
            const input = event.target;
            const text = input.value || '';
            const cursorPos = input.selectionEnd ?? text.length;
            const textBeforeCursor = text.slice(0, cursorPos);

            const match = textBeforeCursor.match(/(?:^|\s)@([A-Za-z0-9_'\- ]{0,40})$/);
            if (!match) {
                this.mentionOpen[postNo] = false;
                this.mentionMatches[postNo] = [];
                return;
            }

            if (!this.familyRoster || this.familyRoster.length === 0) {
                await this.loadFamilyRoster();
                const latestText = input.value || '';
                const latestPos = input.selectionEnd ?? latestText.length;
                const latestMatch = latestText.slice(0, latestPos).match(/(?:^|\s)@([A-Za-z0-9_'\- ]{0,40})$/);
                if (!latestMatch) {
                    this.mentionOpen[postNo] = false;
                    this.mentionMatches[postNo] = [];
                    return;
                }
            }

            const activeText = (input.value || '').slice(0, input.selectionEnd ?? (input.value || '').length);
            const activeMatch = activeText.match(/(?:^|\s)@([A-Za-z0-9_'\- ]{0,40})$/);
            if (!activeMatch) {
                this.mentionOpen[postNo] = false;
                this.mentionMatches[postNo] = [];
                return;
            }

            const query = (activeMatch[1] || '').trim().toLowerCase();
            const currentUserId = String(this.currentUserId || '');

            const matches = (this.familyRoster || []).filter(m => {
                const first = (m.firstName || '').trim();
                const last = (m.lastName || '').trim();
                if (!first && !last) return false;
                if (String(m.id) === currentUserId) return false;
                const full = `${first} ${last}`.toLowerCase();
                if (!query) return true;
                return full.includes(query) || first.toLowerCase().startsWith(query) || last.toLowerCase().startsWith(query);
            }).slice(0, 6);

            this.mentionMatches[postNo] = matches;
            this.mentionIndex[postNo] = 0;
            this.mentionOpen[postNo] = matches.length > 0;
        },

        handleCommentKeydown(postNo, event) {
            if (!this.mentionOpen[postNo] || !(this.mentionMatches[postNo] || []).length) return;

            const matches = this.mentionMatches[postNo];
            let idx = this.mentionIndex[postNo] || 0;

            if (event.key === 'ArrowDown') {
                event.preventDefault();
                this.mentionIndex[postNo] = (idx + 1) % matches.length;
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                this.mentionIndex[postNo] = (idx - 1 + matches.length) % matches.length;
            } else if (event.key === 'Enter' || event.key === 'Tab') {
                if (matches[idx]) {
                    event.preventDefault();
                    this.selectMention(postNo, matches[idx]);
                }
            } else if (event.key === 'Escape') {
                this.mentionOpen[postNo] = false;
            }
        },

        selectMention(postNo, member) {
            if (!member) return;
            const el = document.querySelector(`input[data-comment-input="${postNo}"]`);
            const text = this.commentInputs[postNo] || '';
            const cursorPos = el && typeof el.selectionEnd === 'number' ? el.selectionEnd : text.length;
            const before = text.slice(0, cursorPos);
            const after = text.slice(cursorPos);

            let newCaret = cursorPos;
            const replacedBefore = before.replace(/(?:^|\s)@([A-Za-z0-9_'\- ]*)$/, (match) => {
                const prefix = match.startsWith(' ') ? ' ' : '';
                return `${prefix}@${member.firstName} ${member.lastName} `;
            });
            newCaret = replacedBefore.length;

            this.commentInputs[postNo] = replacedBefore + after;
            this.mentionOpen[postNo] = false;
            this.mentionMatches[postNo] = [];

            this.$nextTick(() => {
                const target = document.querySelector(`input[data-comment-input="${postNo}"]`);
                if (target) {
                    target.focus();
                    target.setSelectionRange(newCaret, newCaret);
                }
            });
        },

        async submitComment(postNo, ev = null) {
            const typedText = (this.commentInputs[postNo] || '').trim();
            const stickerToken = this.commentStickers[postNo]?.token || '';
            const commentText = [typedText, stickerToken].filter(Boolean).join(' ');
            const rawGif = this.commentGifs[postNo] || '';
            const attachedFile = this.commentFiles ? this.commentFiles[postNo] : null;
            const isBlob = typeof rawGif === 'string' && rawGif.startsWith('blob:');
            const gifUrl = (!isBlob && isAllowedGifUrl(rawGif)) ? rawGif : '';
            if (!commentText && !gifUrl && !attachedFile) return;

            const formData = new FormData();
            formData.append('post_no', postNo);
            formData.append('comment', commentText);
            if (attachedFile) {
                formData.append('comment_media', attachedFile);
            } else if (gifUrl) {
                formData.append('gif_url', gifUrl);
            }
            const replyTo = this.replyingTo[postNo]?.comment_no;
            if (replyTo) formData.append('parent_comment_no', String(replyTo));

            // Optimistic UI: insert comment immediately so the user sees 0ms latency
            const post = this.posts.find(p => String(p.post_no) === String(postNo));
            const tempCommentNo = `temp_${Date.now()}_${Math.random().toString(36).slice(2, 6)}`;
            const optimisticMediaUrl = isBlob ? rawGif : gifUrl;
            const optimisticIsVideo = attachedFile && typeof attachedFile.type === 'string' && attachedFile.type.startsWith('video/');

            if (post) {
                if (!Array.isArray(post.comments)) {
                    post.comments = [];
                }
                const optimisticComment = this.normalizeComment({
                    comment_no: tempCommentNo,
                    post_no: postNo,
                    parent_comment_no: replyTo || null,
                    id: this.currentUserId,
                    fullName: window.currentUserFullName || 'You',
                    profileImg: window.currentUserProfileImg || '',
                    comment: commentText,
                    gif_url: optimisticMediaUrl,
                    _isVideoMedia: optimisticIsVideo,
                    _optimistic: true,
                    post_time: Date.now().toString(),
                    comment_time: Date.now().toString(),
                    date_created: new Date().toISOString(),
                    reactions: {},
                    user_reaction: null
                });
                post.comments.push(optimisticComment);

                if (replyTo) {
                    const root = this.getThreadRoot(post, { comment_no: replyTo, parent_comment_no: replyTo });
                    if (root?.comment_no) {
                        this.threadExpanded[String(root.comment_no)] = true;
                    }
                }
            }

            // Reset composer immediately so the user can type a follow-up without waiting
            this.commentInputs[postNo] = '';
            this.clearCommentSticker(postNo);
            if (this.commentGifs) this.commentGifs[postNo] = '';
            if (this.commentFiles) this.commentFiles[postNo] = null;
            this.commentGifOpen[postNo] = false;
            this.mentionOpen[postNo] = false;
            this.mentionMatches[postNo] = [];
            this.cancelReply(postNo);

            try {
                const response = await axios.post('/postCommentProfile', formData, {
                    headers: { 'Content-Type': 'multipart/form-data' }
                });

                if (response?.data?.status === 'success' || response?.status === 200) {
                    const respData = response?.data?.message;
                    const commentNo = (respData && typeof respData === 'object' && respData.comment_no)
                        ? respData.comment_no
                        : (typeof respData === 'number' || (typeof respData === 'string' && /^\d+$/.test(respData)))
                            ? parseInt(respData, 10)
                            : Date.now();

                    if (post && Array.isArray(post.comments)) {
                        const confirmedComment = this.normalizeComment({
                            comment_no: commentNo,
                            post_no: postNo,
                            parent_comment_no: (respData && typeof respData === 'object' && respData.parent_comment_no) || replyTo || null,
                            id: this.currentUserId,
                            fullName: (respData && typeof respData === 'object' && respData.fullName) || 'You',
                            profileImg: (respData && typeof respData === 'object' && respData.profileImg) || '',
                            comment: commentText,
                            gif_url: (respData && typeof respData === 'object' && respData.gif_url) || (isBlob ? '' : gifUrl),
                            post_time: (respData && typeof respData === 'object' && respData.post_time) || Date.now().toString(),
                            comment_time: (respData && typeof respData === 'object' && respData.comment_time) || Date.now().toString(),
                            date_created: (respData && typeof respData === 'object' && respData.date_created) || new Date().toISOString(),
                            reactions: {},
                            user_reaction: null
                        });
                        // Remove any duplicate pushed by realtime socket before or during HTTP completion
                        post.comments = post.comments.filter(c =>
                            String(c.comment_no) !== String(tempCommentNo) &&
                            String(c.comment_no) !== String(commentNo)
                        );
                        post.comments.push(confirmedComment);
                    }
                    if (isBlob) {
                        try { URL.revokeObjectURL(rawGif); } catch (_) {}
                    }
                }
            } catch (err) {
                console.error('Failed to submit comment:', err);
                if (post && Array.isArray(post.comments)) {
                    post.comments = post.comments.filter(c => String(c.comment_no) !== String(tempCommentNo));
                }
                this.commentInputs[postNo] = typedText;
                Swal.fire({
                    icon: 'error',
                    title: 'Submission Failed',
                    text: err?.response?.data?.message || 'Failed to submit comment.',
                    confirmButtonColor: '#a31621'
                });
            } finally {
                // The global submit spinner locks the send button for 15s unless told otherwise,
                // which would block an immediate follow-up reply.
                const spinner = window.FamilyPlatformSpinner;
                if (ev?.target && spinner?.findSubmitButton) {
                    spinner.stop(spinner.findSubmitButton(ev.target, ev.submitter));
                }
            }
        },

        // ── Post edit/delete (author only) ──────────────────────────────────

        isOwnPost(post) {
            return String(post?.id) === String(this.currentUserId);
        },

        isCurrentUser(userId) {
            return String(userId) === String(this.currentUserId || '');
        },

        isUserTaggedInPost(post) {
            if (!post || !Array.isArray(post.post_tags) || !this.currentUserId) return false;
            return post.post_tags.some(t => String(t.user_id) === String(this.currentUserId));
        },

        getSortedTagsForViewer(post) {
            if (!post || !Array.isArray(post.post_tags)) return [];
            const uid = String(this.currentUserId || '');
            const hasViewer = post.post_tags.some(t => String(t.user_id) === uid);
            if (!hasViewer) return post.post_tags;
            return [...post.post_tags].sort((a, b) => {
                if (String(a.user_id) === uid) return -1;
                if (String(b.user_id) === uid) return 1;
                return 0;
            });
        },

        get taggedPostsCount() {
            if (!Array.isArray(this.posts)) return 0;
            return this.posts.filter(p => this.isUserTaggedInPost(p)).length;
        },

        async untagSelfFromPost(post) {
            if (!post || !post.post_no || !this.currentUserId) return;
            const confirm = await Swal.fire({
                title: 'Remove Tag?',
                text: 'Do you want to remove your tag from this family post?',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#a31621',
                cancelButtonColor: '#64748b',
                confirmButtonText: 'Yes, Remove Tag'
            });
            if (!confirm.isConfirmed) return;

            try {
                await axios.delete(`/api/posts/${post.post_no}/tags/${this.currentUserId}`, this.csrfOptions);
                post.post_tags = (post.post_tags || []).filter(t => String(t.user_id) !== String(this.currentUserId));
                Swal.fire({
                    toast: true,
                    position: 'top-end',
                    icon: 'success',
                    title: 'Tag removed from post',
                    showConfirmButton: false,
                    timer: 2500
                });
            } catch (err) {
                console.error('Failed to remove tag:', err);
                Swal.fire({
                    icon: 'error',
                    title: 'Action Failed',
                    text: 'Unable to remove tag. Please try again.',
                    confirmButtonColor: '#a31621'
                });
            }
        },

        // Opens the existing "Create Post" modal in edit mode: prefills the text,
        // stamps a hidden post_no the modal's own submit handler (allEvents.js)
        // checks to decide between POST (create) and PUT (update).
        editPost(post) {
            const postNoInput = document.getElementById('editPostNo');
            const textarea = document.getElementById('postMessage');
            const notice = document.getElementById('editPostNotice');
            if (!postNoInput || !textarea) return;

            const currentStyle = post?.post_style || this.extractPostStyle(post?.postMessage, post?.post_style) || '';
            const styleInput = document.getElementById('composerPostStyleInput');
            if (styleInput) {
                styleInput.value = currentStyle;
            }
            if (typeof window.__setComposerTextStage === 'function') {
                window.__setComposerTextStage(currentStyle);
            }

            postNoInput.value = post.post_no;
            textarea.value = this.stripStyleToken(this.decodeHtml(post.postMessage || ''))
                .replace(/(?:\/resources\/videos\/posts\/|\/public\/uploads\/)[^\s"'<>]+/gi, '')
                .replace(/\bpost_vid_[a-zA-Z0-9_\-.]+\.(?:mp4|webm|ogg|mov|m4v|m3u8)(?:\?[^\s"'<>#]*)?(?:#t=[0-9.,]+)?(?=\s|$)/gi, '')
                .replace(/\n{3,}/g, '\n\n')
                .trim();
            if (notice) notice.classList.remove('d-none');

            const modalTitle = document.getElementById('postModalLabel');
            if (modalTitle) modalTitle.textContent = 'Edit Post';

            const modalEl = document.getElementById('postModal');
            const instance = window.bootstrap?.Modal?.getOrCreateInstance(modalEl);
            instance?.show();
        },

        // Reposts a post to the family feed, with an optional reflection.
        async repostPost(post) {
            if (!this.canSharePost(post)) {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        toast: true,
                        position: 'top-end',
                        icon: 'warning',
                        title: 'The author has turned off sharing for this post.',
                        showConfirmButton: false,
                        timer: 2500
                    });
                }
                return;
            }
            const own = this.isOwnPost(post);
            const result = await Swal.fire({
                title: own ? 'Repost this memory?' : `Share ${post.fullName || 'this'} post to family feed?`,
                text: own
                    ? 'It will appear again at the top of your family feed.'
                    : `It will appear in the family feed and ${post.fullName || 'the author'} will receive a Web Push notification.`,
                input: 'textarea',
                inputPlaceholder: 'Add your thoughts or reflection (optional)',
                showCancelButton: true,
                confirmButtonColor: '#a31621',
                confirmButtonText: own ? 'Repost' : 'Share to Feed',
                showLoaderOnConfirm: true,
                allowOutsideClick: () => !Swal.isLoading(),
                preConfirm: async (note) => {
                    try {
                        const res = await axios.post(
                            `/post/${post.post_no}/repost`,
                            { reflection_message: (note || '').trim() },
                            this.csrfOptions
                        );
                        return res.data;
                    } catch (err) {
                        Swal.showValidationMessage(err?.response?.data?.message || 'Unable to repost. Please try again.');
                        return false;
                    }
                }
            });
            if (!result.isConfirmed || !result.value) return;
            Swal.fire({
                icon: 'success',
                title: own ? 'Reposted' : 'Shared to family feed',
                timer: 1500,
                showConfirmButton: false
            });
        },

        canSharePost(post) {
            if (!post) return false;
            if (this.isOwnPost(post)) return true;
            if (post.is_official || post.id === 'FAMILY_PLATFORM_OFFICIAL' || post.is_historian || post.id === 'FAMILY_HISTORIAN') {
                return true;
            }
            return !(post.allow_sharing === false || post.allow_sharing === 0 || post.allow_sharing === '0');
        },

        async togglePostAllowSharing(post) {
            if (!post || !this.isOwnPost(post)) return;
            const currentAllow = !(post.allow_sharing === false || post.allow_sharing === 0 || post.allow_sharing === '0');
            const nextAllow = !currentAllow;
            post.allow_sharing = nextAllow;
            try {
                await axios.put(
                    `/post/${post.post_no}`,
                    { allow_sharing: nextAllow },
                    this.csrfOptions
                );
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        toast: true,
                        position: 'top-end',
                        icon: 'success',
                        title: nextAllow
                            ? 'Family members can share this post (you will be notified)'
                            : 'Sharing locked — only you can share this post',
                        showConfirmButton: false,
                        timer: 2500
                    });
                }
            } catch (err) {
                post.allow_sharing = currentAllow;
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        toast: true,
                        position: 'top-end',
                        icon: 'error',
                        title: err?.response?.data?.message || 'Could not update sharing setting.',
                        showConfirmButton: false,
                        timer: 2500
                    });
                }
            }
        },

        async deletePost(postNo) {
            const result = await Swal.fire({
                title: 'Delete this post?',
                text: 'This cannot be undone.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#a31621',
                confirmButtonText: 'Yes, delete it!'
            });
            if (!result.isConfirmed) return;

            try {
                await axios.delete(`/post/${postNo}`, this.csrfOptions);
                this.posts = this.posts.filter(p => String(p.post_no) !== String(postNo));
            } catch (err) {
                console.error('Failed to delete post:', err);
                Swal.fire({
                    icon: 'error',
                    title: 'Delete Failed',
                    text: err?.response?.data?.message || 'Failed to delete post.',
                    confirmButtonColor: '#a31621'
                });
            }
        },

        async restrictPostAuthor(post) {
            const targetId = String(post?.id || '').trim();
            if (!targetId || targetId === 'FAM_PLATFORM_OFFICIAL' || this.isOwnPost(post)) {
                return;
            }
            const rawName = String(post?.fullName || 'this family member').trim();
            const safeName = rawName.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c] || c));

            const confirm = await Swal.fire({
                title: `Restrict ${rawName}?`,
                html: `<p class="text-muted small mb-0 text-start"><strong>${safeName}</strong> will not be notified. They will no longer see your future posts, comments, video reels, events, family journals, announcements, time capsules, or receive notifications and emails from you. You can customise or remove this anytime in <strong>Privacy Settings</strong>.</p>`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#a31621',
                confirmButtonText: 'Restrict Silently',
                cancelButtonText: 'Cancel',
                showLoaderOnConfirm: true,
                allowOutsideClick: () => !Swal.isLoading(),
                preConfirm: async () => {
                    try {
                        const res = await axios.post('/api/privacy/restrictions/update', {
                            restricted_user_id: targetId,
                            restrict_posts: true,
                            restrict_comments: true,
                            restrict_reels: true,
                            restrict_events: true,
                            restrict_journals: true,
                            restrict_announcements: true,
                            restrict_capsules: true,
                            restrict_profile: false
                        }, this.csrfOptions);
                        return res.data;
                    } catch (err) {
                        Swal.showValidationMessage(err?.response?.data?.message || 'Unable to save member restriction.');
                        return false;
                    }
                }
            });

            if (!confirm.isConfirmed || !confirm.value) {
                return;
            }

            Swal.fire({
                icon: 'success',
                title: 'Restriction Saved',
                html: `<p class="small text-muted mb-2">${safeName} can no longer see your restricted updates.</p><a href="/accountSetting#v-pills-privacy" class="btn btn-sm btn-outline-secondary rounded-pill px-3" style="min-height: 44px; display: inline-flex; align-items: center;">Manage in Privacy Settings</a>`,
                confirmButtonColor: '#a31621',
                confirmButtonText: 'Done'
            });
        },

        async openReportModal(targetType, targetId) {
            const isComment = targetType === 'comment';
            const htmlContent = `
                <div class="text-start" style="font-size: 0.92rem;">
                    <p class="text-muted mb-3">Please select the reason for flagging this ${isComment ? 'comment' : 'post'}. Our super admin moderation team reviews all flagged items.</p>
                    <div class="mb-3">
                        <label for="swal-report-reason" class="form-label fw-semibold">Reason for Report <span class="text-danger">*</span></label>
                        <select id="swal-report-reason" class="form-select" style="min-height: 44px; font-size: 0.95rem;">
                            <option value="hate_speech">Hate speech or abusive slurs</option>
                            <option value="harassment">Harassment, bullying, or threats</option>
                            <option value="inappropriate">Inappropriate or offensive content</option>
                            <option value="spam">Spam or misleading information</option>
                            <option value="other">Other violation of family values</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label for="swal-report-details" class="form-label fw-semibold">Additional Details (Optional)</label>
                        <textarea id="swal-report-details" class="form-control" rows="3" maxlength="500" placeholder="Provide extra context to help our administrators investigate..."></textarea>
                    </div>
                </div>
            `;

            const result = await Swal.fire({
                title: isComment ? 'Flag Comment' : 'Report Post',
                html: htmlContent,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc2626',
                cancelButtonColor: '#64748b',
                confirmButtonText: 'Submit Report',
                cancelButtonText: 'Cancel',
                showLoaderOnConfirm: true,
                allowOutsideClick: () => !Swal.isLoading(),
                preConfirm: async () => {
                    const reason = document.getElementById('swal-report-reason')?.value || 'hate_speech';
                    const details = document.getElementById('swal-report-details')?.value || '';
                    const token = getCsrfToken();

                    try {
                        const res = await axios.post(
                            '/member/content/report',
                            {
                                target_type: targetType,
                                target_id: targetId,
                                reason: reason,
                                details: details
                            },
                            {
                                headers: {
                                    ...(token ? { 'X-CSRF-TOKEN': token, 'X-XSRF-TOKEN': token } : {})
                                }
                            }
                        );
                        return res.data;
                    } catch (err) {
                        const msg = err?.response?.data?.error || err?.response?.data?.message || 'Unable to submit report. Please try again.';
                        Swal.showValidationMessage(msg);
                        return false;
                    }
                }
            });

            if (!result.isConfirmed || !result.value) return;

            Swal.fire({
                icon: 'success',
                title: 'Report Submitted',
                text: result.value.message || 'Thank you for helping keep our family community safe. Administrators have been notified.',
                confirmButtonColor: '#059669'
            });
        },

        // ── Comment edit/delete (comment author or post author) ─────────────

        canEditComment(comment) {
            return String(comment?.id) === String(this.currentUserId);
        },

        canModerateComment(post, comment) {
            return this.canEditComment(comment) || String(post?.id) === String(this.currentUserId);
        },

        startEditComment(comment) {
            this.editingCommentNo = comment.comment_no;
            this.editCommentText = this.decodeHtml(comment.comment || '');
        },

        cancelEditComment() {
            this.editingCommentNo = null;
            this.editCommentText = '';
        },

        async saveCommentEdit(commentNo) {
            const text = (this.editCommentText || '').trim();
            if (!text) return;
            const normalizedText = this.normalizeEmojiText(text);

            try {
                await axios.put(`/comment/${commentNo}`, { comment: normalizedText }, this.csrfOptions);
                for (const post of this.posts) {
                    const comment = post.comments.find(c => String(c.comment_no) === String(commentNo));
                    if (comment) {
                        comment.comment = normalizedText;
                        break;
                    }
                }
                this.cancelEditComment();
            } catch (err) {
                console.error('Failed to update comment:', err);
                Swal.fire({
                    icon: 'error',
                    title: 'Update Failed',
                    text: err?.response?.data?.message || 'Failed to update comment.',
                    confirmButtonColor: '#a31621'
                });
            }
        },

        async deleteComment(postNo, commentNo) {
            const result = await Swal.fire({
                title: 'Delete this comment?',
                text: 'This cannot be undone.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#a31621',
                confirmButtonText: 'Yes, delete it!'
            });
            if (!result.isConfirmed) return;

            try {
                await axios.delete(`/comment/${commentNo}`, this.csrfOptions);
                const post = this.posts.find(p => String(p.post_no) === String(postNo));
                if (post) {
                    post.comments = post.comments.filter(c => String(c.comment_no) !== String(commentNo) && String(c.parent_comment_no || '') !== String(commentNo));
                }
            } catch (err) {
                console.error('Failed to delete comment:', err);
                Swal.fire({
                    icon: 'error',
                    title: 'Delete Failed',
                    text: err?.response?.data?.message || 'Failed to delete comment.',
                    confirmButtonColor: '#a31621'
                });
            }
        },

        async likePost(postNo) {
            const post = this.posts.find(p => p.post_no === postNo);
            if (!post) return;

            post.isLiked = !post.isLiked;
            post.post_likes += post.isLiked ? 1 : -1;

            try {
                await axios.put('/profileCard/postLikes?postNo=' + postNo);
            } catch (err) {
                console.error('Failed to like post:', err);
                // revert on error
                post.isLiked = !post.isLiked;
                post.post_likes += post.isLiked ? 1 : -1;
            }
        },

        // ── Post-level: toggle the floating emoji reaction bar ─────────────

        // ── Comment emoji picker for text input ─────────────────────────────
        toggleCommentEmoji(postNo) {
            this.commentGifOpen[postNo] = false;
            this.commentEmojiOpen[postNo] = !this.commentEmojiOpen[postNo];
        },

        // ── Comment GIF picker (same curated catalog as the post composer) ──
        toggleCommentGif(postNo) {
            this.commentEmojiOpen[postNo] = false;
            this.commentGifOpen[postNo] = !this.commentGifOpen[postNo];
        },

        filteredCommentGifs() {
            return FAMILY_GIFS.filter(g => this.commentGifCategory === 'all' || g.cat === this.commentGifCategory);
        },

        selectCommentGif(postNo, url) {
            if (!isAllowedGifUrl(url)) return;
            this.commentGifs[postNo] = url;
            this.commentGifOpen[postNo] = false;
        },

        clearCommentGif(postNo) {
            const current = this.commentGifs[postNo];
            if (current && typeof current === 'string' && current.startsWith('blob:')) {
                try { URL.revokeObjectURL(current); } catch (_) {}
            }
            this.commentGifs[postNo] = '';
            if (this.commentFiles) {
                this.commentFiles[postNo] = null;
            }
        },

        attachCommentMedia(postNo, ev) {
            const file = ev?.target?.files?.[0];
            if (!file) return;
            const isImg = file.type.startsWith('image/');
            const isVid = file.type.startsWith('video/');
            if (!isImg && !isVid) return;
            if (!this.commentFiles) this.commentFiles = {};
            this.commentFiles[postNo] = file;
            const objectUrl = URL.createObjectURL(file);
            this.commentGifs[postNo] = objectUrl;
            this.commentGifOpen[postNo] = false;
            if (ev?.target) ev.target.value = '';
        },

        isCommentVideoMedia(urlOrComment, postNo = null) {
            if (!urlOrComment) return false;
            if (typeof urlOrComment === 'object') {
                if (urlOrComment._isVideoMedia) return true;
                const u = String(urlOrComment.gif_url || '');
                return /\.(mp4|webm|mov|m4v)(\?|$)/i.test(u) || u.startsWith('/resources/videos/');
            }
            const u = String(urlOrComment);
            if (postNo !== null && this.commentFiles?.[postNo]?.type?.startsWith('video/')) {
                return true;
            }
            return /\.(mp4|webm|mov|m4v)(\?|$)/i.test(u) || u.startsWith('/resources/videos/');
        },

        handleCommentPaste(postNo, ev) {
            const clipboard = ev.clipboardData || window.clipboardData;
            if (!clipboard) return;

            // 1. Binary image / video / sticker / GIF from mobile keyboard (Gboard, iOS, Memoji)
            const items = clipboard.items;
            if (items && items.length) {
                for (let i = 0; i < items.length; i++) {
                    const item = items[i];
                    if (item.kind === 'file' && (item.type.startsWith('image/') || item.type.startsWith('video/'))) {
                        const blob = item.getAsFile();
                        if (blob) {
                            ev.preventDefault();
                            const ext = item.type.split('/')[1] || (item.type.startsWith('video/') ? 'mp4' : 'png');
                            const file = new File([blob], `media_${Date.now()}.${ext}`, { type: item.type });
                            if (!this.commentFiles) this.commentFiles = {};
                            this.commentFiles[postNo] = file;
                            const objectUrl = URL.createObjectURL(blob);
                            this.commentGifs[postNo] = objectUrl;
                            this.commentGifOpen[postNo] = false;
                            return;
                        }
                    }
                }
            }

            // 2. GIF / image URL pasted as plain text
            const text = clipboard.getData('text/plain');
            if (text && isAllowedGifUrl(text.trim())) {
                const url = text.trim();
                if (/\.(gif|webp)(\?|$)/i.test(url) || /giphy\.com|tenor\.com/.test(url)) {
                    ev.preventDefault();
                    this.commentGifs[postNo] = url;
                    this.commentGifOpen[postNo] = false;
                }
            }
        },

        insertEmojiIntoComment(postNo, emoji) {
            const current = this.commentInputs[postNo] || '';
            this.commentInputs[postNo] = current + emoji;
        },

        // ── Living (3D) emojis: catalog from window.ATG_LIVING_EMOJIS (profileBase) ──
        livingEmojiIdSet() {
            if (this._livingIdSet) return this._livingIdSet;
            const cfg = window.ATG_LIVING_EMOJIS;
            if (!cfg || !Array.isArray(cfg.catalog)) return null; // unknown: accept any well-formed token
            const set = new Set();
            const toneable = new Set(cfg.toneable || []);
            cfg.catalog.forEach(e => {
                set.add(e.id);
                if (toneable.has(e.id)) {
                    (cfg.tones || []).forEach(t => set.add(e.id.replace(/_3d$/, `_${t}_3d`)));
                }
            });
            this._livingIdSet = set;
            return set;
        },

        get commentLivingPalette() {
            const cfg = window.ATG_LIVING_EMOJIS;
            if (!cfg || !Array.isArray(cfg.catalog)) return [];
            // SKIN_TONES index 1..5 maps onto the living emoji tone keys in order.
            const toneKey = (cfg.tones || [])[(this.commentSkinTone || 0) - 1] || null;
            const toneable = new Set(cfg.toneable || []);
            return cfg.catalog.map(e => ({
                id: (toneKey && toneable.has(e.id)) ? e.id.replace(/_3d$/, `_${toneKey}_3d`) : e.id,
                title: e.title,
            }));
        },

        // ── Me-stickers in comments (RFC-0011) ──
        meStickers: null,        // null = not loaded; { available, stickers[] } once fetched
        meStickersError: false,

        openMeStickerTab() {
            this.commentEmojiTab = 'me';
            if (this.meStickers || !window.AtgEmojiEngine || !window.AtgEmojiEngine.getMeStickers) return;
            this.meStickersError = false;
            window.AtgEmojiEngine.getMeStickers()
                .then(d => { this.meStickers = d || { available: false }; })
                .catch(() => { this.meStickersError = true; });
        },

        // A chosen sticker shows as a preview chip in the comment field (like a GIF), never
        // as its raw `:me_…@id:` token; the token is appended to the text on submit.
        commentStickers: {},

        insertMeStickerIntoComment(postNo, token, url = '', label = '') {
            if (!/^:me_[a-z]+@[A-Za-z0-9_-]{1,64}:$/.test(token)) return;
            this.commentStickers[postNo] = { token, url: String(url || ''), label: String(label || '') };
            this.commentEmojiOpen[postNo] = false;
        },

        clearCommentSticker(postNo) {
            delete this.commentStickers[postNo];
        },

        insertLivingEmojiIntoComment(postNo, emojiId) {
            if (!/^[a-z0-9_]+_3d$/.test(emojiId)) return;
            const current = this.commentInputs[postNo] || '';
            const sep = current && !/\s$/.test(current) ? ' ' : '';
            this.commentInputs[postNo] = `${current}${sep}:${emojiId}: `;
            this.commentEmojiOpen[postNo] = false;
        },

        // ── React to a comment with an emoji ───────────────────────────────
        async reactToComment(postNo, commentNo, reactionType, ev = null) {
            const post = this.posts.find(p => String(p.post_no) === String(postNo));
            if (!post) return;
            const comment = post.comments.find(c => String(c.comment_no) === String(commentNo));
            if (!comment) return;

            // Normalize type
            let cleanType = String(reactionType || 'like').toLowerCase();
            if (cleanType === 'likes') cleanType = 'like';
            if (cleanType === 'shock') cleanType = 'wow';

            // Optimistic UI — update local state immediately
            const prevReactions = { ...(comment.reactions || {}) };
            const prevTotal = Number(comment.totalReactions || 0);

            const currentReaction = comment.userReaction === 'shock' ? 'wow' : (comment.userReaction === 'likes' ? 'like' : comment.userReaction);
            const isSame = currentReaction === cleanType;
            const wasReaction = comment.userReaction;

            const targetKey = cleanType === 'like' ? 'likes' : cleanType;
            const wasKey = (currentReaction === 'like' || currentReaction === 'likes') ? 'likes' : currentReaction;

            const nextReactions = { ...(comment.reactions || {}) };
            if (isSame) {
                // Toggle off
                nextReactions[targetKey] = Math.max(0, Number(nextReactions[targetKey] || 1) - 1);
                comment.totalReactions = Math.max(0, prevTotal - 1);
                comment.userReaction = null;
            } else {
                // Remove old reaction from counts if switching
                if (currentReaction && wasKey && Number(nextReactions[wasKey]) > 0) {
                    nextReactions[wasKey] = Math.max(0, Number(nextReactions[wasKey]) - 1);
                    comment.totalReactions = Math.max(0, prevTotal - 1);
                }
                nextReactions[targetKey] = Number(nextReactions[targetKey] || 0) + 1;
                comment.totalReactions = Number(comment.totalReactions || 0) + 1;
                comment.userReaction = cleanType;
                triggerHeirloomBurst(cleanType, ev || (typeof window !== 'undefined' ? window.event : null));
            }
            comment.reactions = nextReactions;

            // Hide the reaction bar after clicking
            this.activeCommentReactionBars[commentNo] = false;

            try {
                const token = getCsrfToken();
                const formData = new FormData();
                formData.append('comment_no', commentNo);
                formData.append('reaction', cleanType);
                if (token) {
                    formData.append('token', token);
                }

                const res = await axios.post('/api/reactions/add', formData, {
                    headers: {
                        ...(token ? { 'X-XSRF-TOKEN': token, 'X-CSRF-TOKEN': token } : {}),
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });

                // Sync server counts if returned
                const serverCounts = res?.data?.message?.counts?.counts || res?.data?.message?.counts;
                if (serverCounts && typeof serverCounts === 'object') {
                    comment.reactions = { ...serverCounts };
                    comment.totalReactions = Number(serverCounts?.totalReactions ?? comment.totalReactions);
                }
                const serverAction = res?.data?.message?.action;
                if (serverAction === 'removed') {
                    comment.userReaction = null;
                } else if (serverAction === 'added' || serverAction === 'updated') {
                    comment.userReaction = cleanType;
                }
            } catch (err) {
                // Revert optimistic update on failure
                comment.reactions = prevReactions;
                comment.totalReactions = prevTotal;
                comment.userReaction = wasReaction;
                console.error('Comment reaction failed:', err);
            }
        },

        // ── Get top 3 comment reactions for display ─────────────────────────
        getTopCommentReactions(reactions) {
            if (!reactions || typeof reactions !== 'object') return [];
            const map = this.commentEmojiMap;
            return Object.entries(reactions)
                .filter(([k, v]) => !['comment_no', 'total', 'totalReactions'].includes(k) && Number(v) > 0 && !(k === 'like' && reactions.likes !== undefined))
                .sort(([, a], [, b]) => Number(b) - Number(a))
                .slice(0, 3)
                .map(([label, count]) => ({
                    label: label,
                    type: label,
                    emoji: map[label] ?? '👍',
                    count: Number(count)
                }));
        },

        // ── React to a post with an emoji (post-level reactions) ────────────
        async reactToPost(postNo, reactionType, ev = null) {
            const post = this.posts.find(p => String(p.post_no) === String(postNo));
            if (!post) return;

            // Marcus Adversarial Hardening: 300ms rapid-tap debounce per post
            const now = Date.now();
            this._postReactDebounce = this._postReactDebounce || {};
            if (now - (this._postReactDebounce[postNo] || 0) < 300) {
                return;
            }
            this._postReactDebounce[postNo] = now;
            if (typeof window.triggerHaptic === 'function') window.triggerHaptic('impact');

            const previousReaction = post.user_reaction;
            post.user_reaction = (post.user_reaction === reactionType) ? null : reactionType;

            if (post.user_reaction) {
                triggerHeirloomBurst(post.user_reaction, ev || (typeof window !== 'undefined' ? window.event : null));
            }

            // Optimistic like counter bump
            if (previousReaction === null) post.post_likes += 1;
            else if (post.user_reaction === null) post.post_likes = Math.max(0, post.post_likes - 1);

            // Close the reaction bar
            this.activeReactionBars[postNo] = false;

            try {
                const formData = new FormData();
                formData.append('post_no', postNo);
                formData.append('reaction', reactionType);
                await axios.put('/profileCard/postLikes?postNo=' + encodeURIComponent(postNo) + '&reaction=' + encodeURIComponent(reactionType));
            } catch (err) {
                console.error('Failed to record post reaction:', err);
                post.user_reaction = previousReaction;
                // Revert like counter
                if (previousReaction === null) post.post_likes = Math.max(0, post.post_likes - 1);
                else if (post.user_reaction === null) post.post_likes += 1;
            }
        },


        isOptionVoted(post, optionId) {
            if (!post?.poll?.user_voted_option_id) return false;
            const list = Array.isArray(post.poll.user_voted_option_id)
                ? post.poll.user_voted_option_id
                : [post.poll.user_voted_option_id];
            return list.some(v => String(v) === String(optionId));
        },

        isVotingPoll(postNo) {
            return !!this.votingPolls[postNo];
        },

        async votePoll(postNo, optionId) {
            const post = this.posts.find(p => String(p.post_no) === String(postNo));
            if (!post?.poll || !Array.isArray(post.poll.options)) return;
            if (this.votingPolls[postNo]) return;

            this.votingPolls[postNo] = true;

            // Snapshot for rollback
            const snapshot = JSON.parse(JSON.stringify(post.poll));

            // ── Optimistic update ──────────────────────────────────────────
            const voted = Array.isArray(post.poll.user_voted_option_id)
                ? [...post.poll.user_voted_option_id]
                : (post.poll.user_voted_option_id ? [post.poll.user_voted_option_id] : []);
            const already = voted.some(v => String(v) === String(optionId));

            post.poll.options = post.poll.options.map(opt => {
                if (String(opt.option_id) === String(optionId)) {
                    const count = Number(opt.vote_count || 0) + (already ? -1 : 1);
                    return { ...opt, vote_count: Math.max(0, count) };
                }
                return { ...opt };
            });

            post.poll.user_voted_option_id = already
                ? voted.filter(v => String(v) !== String(optionId))
                : [...voted, optionId];

            const total = post.poll.options.reduce((sum, o) => sum + Number(o.vote_count || 0), 0);
            post.poll.total_votes = total;
            post.poll.options = post.poll.options.map(o => ({
                ...o,
                percentage: total > 0 ? Math.round((Number(o.vote_count || 0) / total) * 100) : 0,
            }));

            // ── Persist ────────────────────────────────────────────────────
            try {
                const token = getCsrfToken();
                const formData = new FormData();
                formData.append('post_no', postNo);
                formData.append('option_id', optionId);
                if (token) {
                    formData.append('token', token);
                }

                const response = await axios.post('/api/poll/vote', formData, {
                    headers: {
                        ...(token ? { 'X-XSRF-TOKEN': token } : {}),
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });

                // Prefer authoritative server state when returned
                if (response?.data?.poll) {
                    post.poll = response.data.poll;
                } else if (response?.data?.status !== 'success') {
                    throw new Error(response?.data?.message || 'Vote was not recorded');
                }
            } catch (err) {
                console.error('Failed to vote on poll:', err);
                post.poll = snapshot; // rollback
            } finally {
                this.votingPolls[postNo] = false;
            }
        },

        // ── Two Truths & a Lie (play directly from the feed) ──────────────
        isVotingTwoTruths(postNo) {
            return !!this.votingTwoTruths[postNo];
        },

        async voteTwoTruths(post, guess) {
            const game = post?.two_truths;
            if (!game || game.has_voted || game.is_author || game.status !== 'active') return;
            if (this.votingTwoTruths[post.post_no]) return;

            this.votingTwoTruths[post.post_no] = true;
            const snapshot = JSON.parse(JSON.stringify(game));
            // Optimistic lock-in so the tap feels instant
            game.has_voted = true;
            game.user_vote = { guessed_lie_index: guess };

            try {
                const token = getCsrfToken();
                const response = await axios.post('/api/games/two-truths/vote', {
                    game_id: game.id,
                    guess,
                    token,
                    _token: token,
                }, {
                    headers: {
                        ...(token ? { 'X-CSRF-TOKEN': token, 'X-XSRF-TOKEN': token } : {}),
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                const data = response?.data || {};
                if (data.status !== 'success') {
                    throw new Error(data.message || 'Guess was not recorded');
                }
                game.total_votes = data.total_votes ?? (Number(game.total_votes || 0) + 1);
                game.vote_percentages = data.vote_percentages || null;
                game.vote_counts = data.vote_counts || null;
                game.just_voted = true;
                this.pulseHaptic?.();
            } catch (err) {
                const msg = err?.response?.data?.message || err.message || 'Could not record your guess.';
                Object.keys(game).forEach(k => delete game[k]);
                Object.assign(game, snapshot);
                game.error_message = msg;
                console.error('Failed to vote on Two Truths:', err);
            } finally {
                this.votingTwoTruths[post.post_no] = false;
            }
        },

        twoTruthsPercent(game, idx) {
            return Number(game?.vote_percentages?.[idx] ?? 0);
        },

        async syncKinshipBannerRequests() {
            const container = document.getElementById('kinshipRequest');
            const approverId = container?.dataset?.approverId
                || this.currentUserId
                || document.querySelector('meta[name="user-id"]')?.getAttribute('content')
                || localStorage.getItem('requesterId')
                || '';
            if (!container || !approverId) return;

            try {
                const response = await axios.get(`/getFriendRequestById?id=${encodeURIComponent(approverId)}`, {
                    timeout: 8000
                });
                const requests = response?.data?.message;
                if (!Array.isArray(requests) || requests.length === 0) return;

                container.classList.add('mb-4');
                const encApprover = encodeURIComponent(approverId);

                requests.forEach((req) => {
                    const reqId = String(req?.id ?? req?.requesterId ?? '').trim();
                    if (!reqId || document.getElementById(`kinshipRequest-${reqId}`)) return;

                    const firstName = String(req?.firstName ?? req?.requesterFirstName ?? 'Family Member').trim();
                    const lastName = String(req?.lastName ?? req?.requesterLastName ?? '').trim();
                    const fullName = `${firstName} ${lastName}`.trim() || 'Family Member';
                    const famCode = String(req?.famCode ?? req?.requesterFamCode ?? '');
                    const relLabel = String(req?.relationship_full_label || req?.relationship_role || 'Connected Kin');
                    const relNote = String(req?.relationship_note || '').trim();
                    const rawImg = String(req?.img ?? req?.profilePics ?? 'avatarM.png');
                    const reqImg = rawImg
                        ? (rawImg.startsWith('/') ? rawImg : `/resources/images/profile/${rawImg}`)
                        : '/resources/images/profile/avatarM.png';

                    const encReqId = encodeURIComponent(reqId);
                    const encFamCode = encodeURIComponent(famCode || 'none');
                    const acceptUrl = `/member/request/${encReqId}/${encApprover}/50/${encFamCode}/pp`;
                    const declineUrl = `/member/request/${encReqId}/${encApprover}/10/${encFamCode}/pp`;

                    const card = document.createElement('div');
                    card.className = 'card border-0 shadow-sm kinship-request-card surface-light';
                    card.setAttribute('data-surface', 'light');
                    card.id = `kinshipRequest-${reqId}`;
                    card.style.cssText = 'border-radius: 16px; background: linear-gradient(135deg, #f0fdf4 0%, #ecfdf5 100%); border-left: 5px solid #059669 !important; color: #0f172a;';

                    const body = document.createElement('div');
                    body.className = 'card-body p-4 d-flex align-items-center justify-content-between flex-wrap gap-3';

                    const left = document.createElement('div');
                    left.className = 'd-flex align-items-center gap-3';

                    const avatar = document.createElement('img');
                    avatar.src = reqImg;
                    avatar.alt = fullName;
                    avatar.className = 'rounded-circle shadow-sm flex-shrink-0';
                    avatar.style.cssText = 'width: 52px; height: 52px; object-fit: cover;';

                    const textWrap = document.createElement('div');

                    const headingRow = document.createElement('div');
                    headingRow.className = 'd-flex align-items-center gap-2 flex-wrap mb-1';

                    const heading = document.createElement('h3');
                    heading.className = 'fw-bold mb-0';
                    heading.style.cssText = 'font-size: 1.05rem; color: #0f172a !important;';
                    heading.appendChild(document.createTextNode('🤝 '));

                    const strongName = document.createElement('strong');
                    strongName.style.cssText = 'color: #0f172a !important;';
                    strongName.textContent = fullName;
                    heading.appendChild(strongName);

                    const midSpan = document.createElement('span');
                    midSpan.style.cssText = 'color: #0f172a !important;';
                    midSpan.textContent = ' wants to connect as ';
                    heading.appendChild(midSpan);

                    const badgeOuter = document.createElement('span');
                    badgeOuter.className = 'badge rounded-pill bg-white border px-2.5 py-1';
                    badgeOuter.style.cssText = 'font-size: 0.8rem; border-color: #a7f3d0 !important; background-color: #ffffff !important; color: #065f46 !important;';
                    const badgeInner = document.createElement('span');
                    badgeInner.className = 'fw-bold';
                    badgeInner.style.cssText = 'color: #047857 !important;';
                    badgeInner.textContent = relLabel;
                    badgeOuter.appendChild(badgeInner);
                    heading.appendChild(badgeOuter);

                    headingRow.appendChild(heading);
                    textWrap.appendChild(headingRow);

                    if (relNote) {
                        const noteEl = document.createElement('p');
                        noteEl.className = 'mb-1 fst-italic';
                        noteEl.style.cssText = 'font-size: 0.88rem; line-height: 1.4; color: #334155 !important;';
                        noteEl.textContent = `“${relNote}”`;
                        textWrap.appendChild(noteEl);
                    }

                    const shieldRow = document.createElement('div');
                    shieldRow.className = 'small';
                    shieldRow.style.cssText = 'font-size: 0.78rem; color: #475569 !important;';
                    const shieldIcon = document.createElement('i');
                    shieldIcon.className = 'bi bi-shield-check text-success me-1';
                    shieldRow.appendChild(shieldIcon);
                    shieldRow.appendChild(document.createTextNode(' Connected Kin: Your family tree, private posts, email and phone number stay protected.'));
                    textWrap.appendChild(shieldRow);

                    left.appendChild(avatar);
                    left.appendChild(textWrap);

                    const actions = document.createElement('div');
                    actions.className = 'd-flex align-items-center gap-2';

                    const acceptLink = document.createElement('a');
                    acceptLink.href = acceptUrl;
                    acceptLink.className = 'btn btn-sm btn-success text-white rounded-pill px-3 py-2 fw-semibold d-inline-flex align-items-center justify-content-center text-nowrap';
                    acceptLink.style.cssText = 'min-height: 44px; text-decoration: none; white-space: nowrap; flex-shrink: 0;';
                    acceptLink.title = 'Accept as Connected Kin';
                    const checkIcon = document.createElement('i');
                    checkIcon.className = 'bi bi-check-lg me-1';
                    acceptLink.appendChild(checkIcon);
                    acceptLink.appendChild(document.createTextNode(' Accept Kinship'));

                    const declineLink = document.createElement('a');
                    declineLink.href = declineUrl;
                    declineLink.className = 'btn btn-sm btn-outline-danger rounded-pill px-3 py-2 fw-semibold d-inline-flex align-items-center justify-content-center text-nowrap';
                    declineLink.style.cssText = 'min-height: 44px; text-decoration: none; white-space: nowrap; flex-shrink: 0;';
                    declineLink.title = 'Decline';
                    const xIcon = document.createElement('i');
                    xIcon.className = 'bi bi-x-lg me-1';
                    declineLink.appendChild(xIcon);
                    declineLink.appendChild(document.createTextNode(' Decline'));

                    actions.appendChild(acceptLink);
                    actions.appendChild(declineLink);

                    body.appendChild(left);
                    body.appendChild(actions);
                    card.appendChild(body);
                    container.prepend(card);
                });
            } catch (err) {
                console.warn('[feedComponent] syncKinshipBannerRequests warning:', err);
            }
        },

        initEventListeners() {
            window.addEventListener('kin-request:received', () => {
                this.syncKinshipBannerRequests();
            });

            // Fired by the navbar when a notification points at an item on the page the user is already on
            // (pushState does not emit hashchange, so the feed has to be told explicitly).
            window.addEventListener('feed:scroll-to-target', () => this.scrollToHashPost(true));

            window.addEventListener('open-share-portal', (event) => {
                if (event?.detail) {
                    this.openSharePortal(event.detail);
                }
            });

            window.addEventListener('post-created', (event) => {
                const newPostData = event?.detail;
                if (newPostData && typeof newPostData === 'object') {
                    // Reset active stream filters so the user immediately sees their newly posted post
                    if (this.activeStreamFilter && this.activeStreamFilter !== 'all') {
                        this.activeStreamFilter = 'all';
                    }
                    if (this.activeHashtag) {
                        this.activeHashtag = '';
                    }

                    const normalized = this.normalizePost(newPostData);
                    if (normalized.post_no) {
                        this._pendingLivePosts = [
                            { post: normalized, ts: Date.now() },
                            ...(this._pendingLivePosts || []).filter(e => String(e?.post?.post_no) !== String(normalized.post_no))
                        ].slice(0, 20);
                    }
                    const existing = this.posts.find(p => String(p.post_no) === String(normalized.post_no));
                    if (!existing) {
                        this.posts.unshift(normalized);
                        this.observeFeedVideos();
                    } else if (normalized.comparison && !existing.comparison) {
                        // The realtime broadcast can land first, without the Then & Now pair.
                        existing.comparison = normalized.comparison;
                    }

                    // Smoothly scroll and navigate directly to the newly posted post in the feed
                    const postNo = normalized.post_no;
                    if (postNo) {
                        this.$nextTick(() => {
                            let attempts = 0;
                            const interval = setInterval(() => {
                                attempts++;
                                const target = document.getElementById('post' + postNo);
                                if (target) {
                                    clearInterval(interval);
                                    target.scrollIntoView({ behavior: 'smooth', block: 'center' });
                                    target.classList.add('highlighted-post');
                                    setTimeout(() => target.classList.remove('highlighted-post'), 2500);
                                } else if (attempts >= 25) {
                                    clearInterval(interval);
                                    window.scrollTo({ top: 0, behavior: 'smooth' });
                                }
                            }, 50);
                        });
                    }
                } else {
                    this.fetchPosts().then(() => {
                        this.scrollToHashPost();
                    });
                }
            });

            // Dispatched by allEvents.js after a successful post edit (the acting
            // user's own tab — other tabs get it via the update-post Pusher bind).
            window.addEventListener('post-updated', (event) => {
                const { postNo, postMessage, post_style, link_preview } = event?.detail || {};
                const post = this.posts.find(p => String(p.post_no) === String(postNo));
                if (post) {
                    const effectiveStyle = post_style !== undefined
                        ? this.extractPostStyle(postMessage, post_style === 'none' ? null : post_style)
                        : this.extractPostStyle(postMessage, post.post_style);
                    post.post_style = effectiveStyle;
                    const stripped = this.stripStyleToken(postMessage ?? post.postMessage ?? '');
                    post.postMessage = effectiveStyle ? `[style:${effectiveStyle}] ${stripped}` : stripped;
                    post.videos = extractVideosFromText(post.postMessage || '', 3);
                    post.video = post.videos.length > 0 ? post.videos[0] : null;
                    post.displayMessage = this.normalizeEmojiText(cleanPostMessage(post.postMessage || '', post.videos));
                    this.observeFeedVideos();
                    if (link_preview !== undefined) {
                        post.link_preview = link_preview;
                    } else if (post.postMessage && !post.video) {
                        const urlMatch = post.postMessage.match(/(https?:\/\/[^\s<>"'`]+)|(?:^|[\s(\[{"'])(www\.[a-z0-9-]+(?:\.[a-z0-9-]+)+(?:\/[^\s<>"'`]*)?)|(?:^|[\s(\[{"'])([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9-]{1,63})*\.(?:com|org|net|io|app|dev|co\.uk|org\.uk|uk|edu|gov|ai|me|info|biz|tv|co)(?:\/[^\s<>"'`]*)?)(?![a-z0-9@._-])/i);
                        const extracted = urlMatch ? (urlMatch[1] || `https://${urlMatch[2] || urlMatch[3]}`) : '';
                        if (extracted && extracted !== 'https://') {
                            this.lazyFetchLinkPreview(post, extracted.replace(/[.,;:!?)]+$/, ''));
                        }
                    }
                }
            });
        },

        triggerHeartBurst(post, idx = 0) {
            if (!post || !post.post_no) return;
            const key = `${post.post_no}_${idx}`;
            this.heartBursts = { ...this.heartBursts, [key]: true };

            // Trigger generational celebration haptic vibration (Instagram / World-Class standard)
            if (typeof window.triggerHaptic === 'function') {
                window.triggerHaptic('impact');
            } else if (typeof navigator !== 'undefined' && typeof navigator.vibrate === 'function') {
                try {
                    navigator.vibrate([20, 40, 20]);
                } catch (_) {}
            }

            // Automatically like with 'love' reaction if not already reacted
            if (!post.user_reaction) {
                this.onPostLikeClick(post.post_no, 'love');
            }

            setTimeout(() => {
                const updated = { ...this.heartBursts };
                delete updated[key];
                this.heartBursts = updated;
            }, 900);
        },

        handleImageTap(post, images, idx = 0, event) {
            const now = Date.now();
            const postKey = String(post?.post_no || '0');
            const lastTap = this.lastTapTime[postKey] || 0;
            const timeDiff = now - lastTap;

            if (timeDiff > 0 && timeDiff < 320) {
                // Double tap confirmed! Cancel pending single tap lightbox open
                if (this.tapTimeout) {
                    clearTimeout(this.tapTimeout);
                    this.tapTimeout = null;
                }
                this.lastTapTime[postKey] = 0;
                this.triggerHeartBurst(post, idx);
            } else {
                // First tap: buffer slightly to distinguish between single tap & double tap
                this.lastTapTime[postKey] = now;
                if (this.tapTimeout) clearTimeout(this.tapTimeout);
                this.tapTimeout = setTimeout(() => {
                    this.openLightbox(images, idx, post);
                    this.tapTimeout = null;
                }, 260);
            }
        },

        toggleLineageSpotlight(post) {
            if (!post || !post.post_no) return;
            this.activeSpotlightPostNo = (this.activeSpotlightPostNo === post.post_no) ? null : post.post_no;
        },

        togglePlayVoiceCapsule(post) {
            if (!post || !post.post_no) return;
            const url = post.voice_capsule_url || post.voice_url;
            if (!url) return;

            if (this.playingVoicePostNo === post.post_no) {
                if (this.activeAudioInstance) {
                    this.activeAudioInstance.pause();
                    this.activeAudioInstance = null;
                }
                this.playingVoicePostNo = null;
            } else {
                if (this.activeAudioInstance) {
                    this.activeAudioInstance.pause();
                    this.activeAudioInstance = null;
                }
                const audio = new Audio(url);
                audio.onended = () => {
                    this.playingVoicePostNo = null;
                    this.activeAudioInstance = null;
                };
                audio.onerror = () => {
                    this.playingVoicePostNo = null;
                    this.activeAudioInstance = null;
                };
                audio.play().then(() => {
                    this.playingVoicePostNo = post.post_no;
                    this.activeAudioInstance = audio;
                }).catch((e) => {
                    console.warn('[VoiceCapsule] playback failed:', e);
                    this.playingVoicePostNo = null;
                    this.activeAudioInstance = null;
                });
            }
        },

        openLightbox(images, index = 0, postObj = null) {
            let imgList = [];
            if (Array.isArray(images)) {
                imgList = Array.from(images).filter(img => img && typeof img === 'string');
            } else if (typeof images === 'string' && images.trim()) {
                imgList = images.split(',').map(s => s.trim()).filter(Boolean);
            } else if (images && typeof images === 'object') {
                imgList = Object.values(images).filter(img => img && typeof img === 'string');
            }

            if (imgList.length === 0) return;

            const safeIndex = (index >= 0 && index < imgList.length) ? index : 0;
            this.lightboxImages = imgList;
            this.lightboxIndex = safeIndex;
            this.lightboxLoading = true;
            this.lightboxError = false;
            this.lightboxDragY = 0;
            this.lightboxDragging = false;
            this.lightboxPost = postObj || null;
            this.mediaReactionTrayOpen = false;
            this.mediaCommentDrawerOpen = false;
            this.mediaCommentInput = '';
            this.lightboxOpen = true;
            document.body.style.overflow = 'hidden'; // Prevent background scrolling
        },

        closeLightbox() {
            this.lightboxOpen = false;
            this.lightboxImages = [];
            this.lightboxIndex = 0;
            this.lightboxLoading = false;
            this.lightboxError = false;
            this.lightboxDragY = 0;
            this.lightboxDragging = false;
            this.lightboxPost = null;
            this.mediaReactionTrayOpen = false;
            this.mediaCommentDrawerOpen = false;
            this.mediaCommentInput = '';
            document.body.style.overflow = ''; // Restore background scrolling
        },

        getMediaItemKey(post, mediaType, idx) {
            if (!post || !post.post_no) return '';
            return `${post.post_no}_${mediaType}_${idx || 0}`;
        },

        getMediaReaction(post, mediaType, idx) {
            if (!post || !post.post_no) return null;
            const key = this.getMediaItemKey(post, mediaType, idx);
            if (key && this.mediaReactionsMap && this.mediaReactionsMap[key]) {
                return this.mediaReactionsMap[key];
            }
            return post.user_reaction || null;
        },

        reactToMediaItem(post, mediaType, idx, reactionType, ev = null) {
            if (!post || !post.post_no) return;
            const key = this.getMediaItemKey(post, mediaType, idx);
            const current = this.mediaReactionsMap[key] || null;
            const nextReaction = (current === reactionType) ? null : reactionType;
            this.mediaReactionsMap = {
                ...this.mediaReactionsMap,
                [key]: nextReaction
            };
            try {
                localStorage.setItem('fp_media_reactions_v1', JSON.stringify(this.mediaReactionsMap));
            } catch (e) {}
            this.mediaReactionTrayOpen = false;
            this.reactToPost(post.post_no, reactionType, ev);
        },

        insertEmojiIntoMediaComment(emoji) {
            this.mediaCommentInput = (this.mediaCommentInput || '') + emoji;
        },

        async submitMediaComment(post, mediaType, idx, total) {
            if (!post || !post.post_no || this.mediaCommentSubmitting) return;
            const text = (this.mediaCommentInput || '').trim();
            if (!text) return;

            this.mediaCommentSubmitting = true;
            try {
                const label = (total > 1)
                    ? `[${mediaType === 'video' ? 'Video' : 'Photo'} ${(idx || 0) + 1}] `
                    : '';
                this.commentInputs[post.post_no] = label + text;
                await this.submitComment(post.post_no);
                this.mediaCommentInput = '';
            } finally {
                this.mediaCommentSubmitting = false;
            }
        },

        toggleMediaBookmark(post) {
            if (!post || !post.post_no) return;
            if (typeof window.__saveMemory === 'function') {
                window.__saveMemory(post.post_no);
            } else {
                post._saved = !post._saved;
            }
        },

        formatExternalAuthorName(post) {
            if (!post) return 'A relative';
            const preference = String(post.external_share_name || '').toLowerCase();
            const handle = String(post.app_handle || post.handle || '').replace(/^@+/, '').trim();
            if (preference === 'anonymous') {
                return 'A family member';
            }
            if (preference === 'handle' && handle) {
                return `@${handle}`;
            }
            const f = (post.firstName || '').trim();
            const l = (post.lastName || '').trim();
            const cleanFirst = f ? f.charAt(0).toUpperCase() + f.slice(1).toLowerCase() : '';
            const cleanLast = l ? l.charAt(0).toUpperCase() + l.slice(1).toLowerCase() : '';

            if (preference === 'first_only' && cleanFirst) {
                return cleanFirst;
            }
            if (preference === 'full_name' && (cleanFirst || cleanLast)) {
                return `${cleanFirst} ${cleanLast}`.trim();
            }
            if (cleanFirst && cleanLast) {
                return `${cleanFirst} ${cleanLast.charAt(0)}.`;
            }
            if (cleanFirst) {
                return cleanFirst;
            }
            const full = (post.fullName || '').trim();
            if (!full || full.toLowerCase() === 'family member' || full.toLowerCase() === 'a relative') {
                return handle ? `@${handle}` : 'A family member';
            }
            const parts = full.split(/\s+/);
            if (parts.length > 1) {
                const first = parts[0].charAt(0).toUpperCase() + parts[0].slice(1).toLowerCase();
                const initial = parts[parts.length - 1].charAt(0).toUpperCase();
                return `${first} ${initial}.`;
            }
            return parts[0].charAt(0).toUpperCase() + parts[0].slice(1).toLowerCase();
        },

        getCleanShareText(post) {
            if (!post) return 'Check out this memory on FamilyPlatform';
            const author = this.formatExternalAuthorName(post);
            let raw = (post.displayMessage || post.postMessage || '').trim();

            // Strip style tokens
            raw = raw.replace(/\[style:[a-z0-9_]+\]\s*/gi, '');

            // Strip file paths, video paths, resource URLs, and internal filenames
            raw = raw.replace(/(?:https?:\/\/[^\s]+|\/resources\/(?:videos|images|profile)\/[^\s]+|post_vid_[^\s]+|[a-f0-9_]+_Sho_[^\s]+|\.(?:webm|mp4|mov|jpg|jpeg|png|gif|webp|avif)(?:#[^\s]*)?)/gi, '').trim();

            // If genuine user text exists
            if (raw.length > 0) {
                const stripped = raw.replace(/^["'“]|["'”]$/g, '').trim();
                return `“${stripped}” — ${author} on FamilyPlatform`;
            }

            // Media-specific clean human descriptions
            const hasVideo = !!(post.video 
                || (Array.isArray(post.videos) && post.videos.length > 0) 
                || (typeof post.postMessage === 'string' && (post.postMessage.includes('/resources/videos/') || post.postMessage.includes('.webm') || post.postMessage.includes('.mp4'))));

            if (hasVideo) {
                return `Watch ${author}’s video on FamilyPlatform`;
            }

            if (Array.isArray(post.images) && post.images.length > 0) {
                return `View ${author}’s photo on FamilyPlatform`;
            }

            if (post.voice_capsule_url) {
                return `Listen to ${author}’s voice capsule on FamilyPlatform`;
            }

            return `${author} shared a post on FamilyPlatform`;
        },

        openSharePortal(post) {
            if (!post || !post.post_no) return;

            // Check Author Share Permission Gate
            if (!this.canSharePost(post)) {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        toast: true,
                        position: 'top-end',
                        icon: 'warning',
                        title: 'The author has turned off sharing for this post.',
                        showConfirmButton: false,
                        timer: 2500
                    });
                }
                return;
            }

            this.sharePortalPost = post;
            this.sharePortalUrl = `${window.location.origin}/post/${encodeURIComponent(post.post_no)}`;

            const hasVideo = !!(post.video 
                || (Array.isArray(post.videos) && post.videos.length > 0) 
                || (typeof post.postMessage === 'string' && (post.postMessage.includes('/resources/videos/') || post.postMessage.includes('.webm') || post.postMessage.includes('.mp4'))));

            const author = this.formatExternalAuthorName(post);
            if (hasVideo) {
                this.sharePortalTitle = `${author}'s Video`;
            } else if (Array.isArray(post.images) && post.images.length > 0) {
                this.sharePortalTitle = `${author}'s Photo`;
            } else {
                this.sharePortalTitle = `${author}'s Post`;
            }

            this.sharePortalText = this.getCleanShareText(post);
            this.sharePortalWaText = this.getWhatsAppShareText(post);

            // Resolve preview image
            if (Array.isArray(post.images) && post.images.length > 0 && post.images[0]) {
                const img = post.images[0];
                this.sharePortalImg = (img.startsWith('http') || img.startsWith('/')) 
                    ? img 
                    : `/resources/images/post/${img}`;
            } else if (post.profileImg) {
                const pImg = post.profileImg;
                this.sharePortalImg = (pImg.startsWith('http') || pImg.startsWith('/'))
                    ? pImg
                    : `/resources/images/profile/${pImg}`;
            } else {
                this.sharePortalImg = '/resources/images/profile/avatarM.png';
            }

            this.sharePortalCopied = false;
            this.sharePortalOpen = true;
        },

        closeSharePortal() {
            this.sharePortalOpen = false;
            this.sharePortalPost = null;
        },

        // Notify the original author (Web Push + in-app) only when a real share action happens,
        // never merely because the portal was opened. Server dedupes within 60s and skips self.
        notifyAuthorOfShare(channel = 'link') {
            const post = this.sharePortalPost;
            if (!post || !post.post_no || this.isOwnPost(post)) return;
            axios.post(`/api/posts/${encodeURIComponent(post.post_no)}/share`, { channel }, this.csrfOptions).catch(() => {});
        },

        sharePortalViaSystem() {
            if (!this.sharePortalPost) return;
            this.notifyAuthorOfShare('system');
            if (navigator.share) {
                navigator.share({
                    title: this.sharePortalTitle,
                    text: this.sharePortalText,
                    url: this.sharePortalUrl
                }).catch((err) => {
                    if (err && err.name !== 'AbortError') {
                        this.copySharePortalLink();
                    }
                });
            } else {
                this.copySharePortalLink();
            }
        },

        copySharePortalLink() {
            if (!this.sharePortalUrl) return;
            this.notifyAuthorOfShare('copy');
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(this.sharePortalUrl).then(() => {
                    this.sharePortalCopied = true;
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            toast: true,
                            position: 'top-end',
                            icon: 'success',
                            title: 'Post link copied to clipboard!',
                            showConfirmButton: false,
                            timer: 2000
                        });
                    }
                    setTimeout(() => {
                        this.sharePortalCopied = false;
                    }, 2500);
                }).catch(() => {
                    window.prompt('Copy this share link:', this.sharePortalUrl);
                });
            } else {
                window.prompt('Copy this share link:', this.sharePortalUrl);
            }
        },

        // WhatsApp-native message: short teaser with *bold*/_italic_; the link goes last so WhatsApp
        // renders the designed preview card (/post/{n}/card.jpg) instead of repeating the whole post.
        getWhatsAppShareText(post) {
            const author = this.formatExternalAuthorName(post);
            let raw = ((post && (post.displayMessage || post.postMessage)) || '').trim();
            raw = raw.replace(/\[style:[a-z0-9_]+\]\s*/gi, '')
                .replace(/(?:https?:\/\/[^\s]+|\/resources\/(?:videos|images|profile)\/[^\s]+|post_vid_[^\s]+|[a-f0-9_]+_Sho_[^\s]+|\.(?:webm|mp4|mov|jpg|jpeg|png|gif|webp|avif)(?:#[^\s]*)?)/gi, '')
                .replace(/\s+/g, ' ').trim();
            const hasVideo = !!(post && (post.video || (Array.isArray(post.videos) && post.videos.length)));
            const hasPhoto = !!(post && Array.isArray(post.images) && post.images.length);
            const hasComparison = !!(post && post.comparison && post.comparison.before_img && post.comparison.after_img);
            let kind = ['💬', 'an update'];
            if (hasComparison) {
                const bLbl = String(post.comparison.before_label || 'Then').trim() || 'Then';
                const aLbl = String(post.comparison.after_label || 'Now').trim() || 'Now';
                kind = ['⏳', `a *Then & Now* comparison (${bLbl} → ${aLbl})`];
            } else if (hasVideo) {
                kind = ['🎬', 'a video'];
            } else if (hasPhoto) {
                kind = ['📸', 'a photo'];
            } else if (post && post.voice_capsule_url) {
                kind = ['🎙️', 'a voice note'];
            }
            const lines = [`${kind[0]} *${author}* shared ${kind[1]}`];
            if (raw) {
                const teaser = raw.length > 120 ? raw.slice(0, 117).replace(/\s+\S*$/, '') + '…' : raw;
                lines.push('', `_“${teaser.replace(/[_*]/g, '')}”_`);
            }
            lines.push('', 'Tap to see it in our private family hub 👇', this.sharePortalUrl);
            return lines.join('\n');
        },

        getSharePortalWhatsappUrl() {
            const text = encodeURIComponent(this.sharePortalWaText || `${this.sharePortalText}\n\n${this.sharePortalUrl}`);
            return `https://api.whatsapp.com/send?text=${text}`;
        },

        getSharePortalXUrl() {
            const text = encodeURIComponent(this.sharePortalText);
            const url = encodeURIComponent(this.sharePortalUrl);
            return `https://twitter.com/intent/tweet?text=${text}&url=${url}`;
        },

        getSharePortalLinkedinUrl() {
            const url = encodeURIComponent(this.sharePortalUrl);
            return `https://www.linkedin.com/sharing/share-offsite/?url=${url}`;
        },

        getSharePortalFacebookUrl() {
            const url = encodeURIComponent(this.sharePortalUrl);
            return `https://www.facebook.com/sharer/sharer.php?u=${url}`;
        },

        getSharePortalTelegramUrl() {
            const url = encodeURIComponent(this.sharePortalUrl);
            const text = encodeURIComponent(this.sharePortalText);
            return `https://t.me/share/url?url=${url}&text=${text}`;
        },

        sharePost(post) {
            this.openSharePortal(post);
        },

        shareMediaItem(post, mediaType, idx) {
            this.openSharePortal(post);
        },

        openVideoModal(videos, index = 0, initialMuted = false, postObj = null) {
            let list = [];
            if (Array.isArray(videos)) {
                list = videos.filter(v => v && (v.embedUrl || typeof v === 'string'));
            } else if (videos && typeof videos === 'object') {
                list = [videos];
            } else if (typeof videos === 'string') {
                list = [{ type: 'direct', embedUrl: videos, originalUrl: videos }];
            }

            if (list.length === 0) return;

            // Pause any background feed videos before launching full-screen mode
            document.querySelectorAll('video').forEach(v => {
                if (v.id !== 'fullVideoModalPlayer' && !v.paused) {
                    try { v.pause(); } catch (e) {}
                }
            });

            // Normalize entries
            list = list.map(v => formatVideoDescriptor(v)).filter(Boolean);

            const safeIndex = (index >= 0 && index < list.length) ? index : 0;
            this.videoModalVideos = list;
            this.videoModalIndex = safeIndex;
            this.videoModalMuted = !!initialMuted;
            this.videoModalPlaying = true;
            this.videoModalProgress = 0;
            this.videoModalCurrentTime = '0:00';
            this.videoModalDuration = '0:00';
            this.videoModalRemainingTime = '-0:00';
            this.videoModalSpeed = 1;
            this.videoModalHasFrame = false;
            this.videoModalIsPortrait = true;
            this.videoModalPost = postObj || null;
            this.mediaReactionTrayOpen = false;
            this.mediaCommentDrawerOpen = false;
            this.mediaCommentInput = '';
            this.videoModalOpen = true;
            document.body.style.overflow = 'hidden';

            this.$nextTick(() => {
                this.syncVideoModalPlayback();
                setTimeout(() => {
                    if (this.videoModalOpen) this.syncVideoModalPlayback();
                }, 60);
            });
        },

        closeVideoModal() {
            this.pauseVideoModalPlayback();
            this.videoModalOpen = false;
            this.videoModalVideos = [];
            this.videoModalIndex = 0;
            this.videoModalPlaying = false;
            this.videoModalHasFrame = false;
            this.videoModalPost = null;
            this.mediaReactionTrayOpen = false;
            this.mediaCommentDrawerOpen = false;
            this.mediaCommentInput = '';
            document.body.style.overflow = '';
            if (document.fullscreenElement || document.webkitFullscreenElement) {
                try {
                    if (document.exitFullscreen) document.exitFullscreen();
                    else if (document.webkitExitFullscreen) document.webkitExitFullscreen();
                } catch (e) {}
            }
        },

        getVideoModalElement() {
            const direct = document.getElementById('fullVideoModalPlayer');
            if (direct) return direct;
            const container = document.getElementById('fullVideoModalStage');
            return container ? container.querySelector('video') : null;
        },

        getVideoModalTrimBounds(vEl) {
            const activeVid = this.videoModalVideos ? this.videoModalVideos[this.videoModalIndex] : null;
            const maxCap = this.videoModalIsPortrait ? 90 : 300;
            const rawStart = (activeVid && typeof activeVid.trimStart === 'number' && activeVid.trimStart > 0) ? activeVid.trimStart : 0;
            const rawEnd = (activeVid && typeof activeVid.trimEnd === 'number' && activeVid.trimEnd > rawStart) ? activeVid.trimEnd : (rawStart + maxCap);
            const rawDur = (vEl && vEl.duration && !isNaN(vEl.duration) && vEl.duration > 0) ? vEl.duration : rawEnd;
            const end = Math.min(rawDur, rawEnd, rawStart + maxCap);
            const clipDur = Math.max(0.1, end - rawStart);
            return { start: rawStart, end, clipDur };
        },

        onVideoModalMetadata(vEl) {
            if (!vEl) return;
            if (vEl.videoWidth && vEl.videoHeight) {
                this.videoModalIsPortrait = (vEl.videoHeight >= vEl.videoWidth * 0.95);
            }
            if (vEl.duration && !isNaN(vEl.duration)) {
                const { start, clipDur } = this.getVideoModalTrimBounds(vEl);
                this.videoModalDuration = this.formatVideoTime(clipDur);
                const relCur = Math.max(0, Math.min(clipDur, (vEl.currentTime || start) - start));
                const rem = Math.max(0, clipDur - relCur);
                this.videoModalRemainingTime = '-' + this.formatVideoTime(rem);
            }
        },

        syncVideoModalPlayback() {
            const vEl = this.getVideoModalElement();
            if (!vEl) return;

            vEl.muted = this.videoModalMuted;
            vEl.playbackRate = this.videoModalSpeed || 1;
            const activeVid = this.videoModalVideos[this.videoModalIndex];
            if (vEl.paused) {
                if (activeVid && typeof activeVid.trimStart === 'number' && activeVid.trimStart > 0 && vEl.currentTime < activeVid.trimStart) {
                    try { vEl.currentTime = activeVid.trimStart; } catch (e) {}
                }
                const attemptPlay = () => {
                    const playPromise = vEl.play();
                    if (playPromise !== undefined) {
                        playPromise.then(() => {
                            this.videoModalPlaying = true;
                            this.videoModalHasFrame = true;
                        }).catch(() => {
                            // Browser blocked unmuted playback -> fallback to muted autoplay immediately
                            vEl.muted = true;
                            this.videoModalMuted = true;
                            vEl.play().then(() => {
                                this.videoModalPlaying = true;
                                this.videoModalHasFrame = true;
                            }).catch(() => {
                                this.videoModalPlaying = false;
                            });
                        });
                    }
                };
                if (vEl.readyState >= 2) {
                    attemptPlay();
                } else {
                    vEl.addEventListener('loadeddata', () => attemptPlay(), { once: true });
                    attemptPlay();
                }
            }
        },

        pauseVideoModalPlayback() {
            const vEl = this.getVideoModalElement();
            if (vEl) {
                try { vEl.pause(); } catch (e) {}
            }
        },

        nextVideoModal() {
            if (this.videoModalVideos.length > 1) {
                this.pauseVideoModalPlayback();
                this.videoModalHasFrame = false;
                this.videoModalIndex = (this.videoModalIndex + 1) % this.videoModalVideos.length;
                this.videoModalProgress = 0;
                this.$nextTick(() => {
                    this.syncVideoModalPlayback();
                });
            }
        },

        prevVideoModal() {
            if (this.videoModalVideos.length > 1) {
                this.pauseVideoModalPlayback();
                this.videoModalHasFrame = false;
                this.videoModalIndex = (this.videoModalIndex - 1 + this.videoModalVideos.length) % this.videoModalVideos.length;
                this.videoModalProgress = 0;
                this.$nextTick(() => {
                    this.syncVideoModalPlayback();
                });
            }
        },

        toggleVideoModalPlay() {
            const vEl = this.getVideoModalElement();
            if (vEl) {
                if (vEl.paused) {
                    vEl.play().then(() => {
                        this.videoModalPlaying = true;
                        this.videoModalHasFrame = true;
                    }).catch(() => {});
                } else {
                    vEl.pause();
                    this.videoModalPlaying = false;
                }
            }
        },

        toggleVideoModalMute() {
            const vEl = this.getVideoModalElement();
            if (vEl) {
                vEl.muted = !vEl.muted;
                this.videoModalMuted = vEl.muted;
            } else {
                this.videoModalMuted = !this.videoModalMuted;
            }
        },

        toggleVideoModalSpeed() {
            const speeds = [1, 1.25, 1.5, 2];
            const idx = speeds.indexOf(this.videoModalSpeed);
            this.videoModalSpeed = speeds[(idx + 1) % speeds.length];
            const vEl = this.getVideoModalElement();
            if (vEl) {
                vEl.playbackRate = this.videoModalSpeed;
            }
        },

        seekVideoModal(event) {
            const track = event.currentTarget;
            const vEl = this.getVideoModalElement();
            if (!track || !vEl || !vEl.duration) return;
            const { start, clipDur } = this.getVideoModalTrimBounds(vEl);
            const rect = track.getBoundingClientRect();
            const clickX = Math.max(0, Math.min(event.clientX - rect.left, rect.width));
            const ratio = clickX / rect.width;
            vEl.currentTime = start + (ratio * clipDur);
        },

        onVideoModalTimeUpdate(vEl) {
            if (!vEl || !vEl.duration) return;
            const { start, end, clipDur } = this.getVideoModalTrimBounds(vEl);
            if (vEl.currentTime >= end) {
                this.onVideoModalEnded();
                return;
            }
            const relCur = Math.max(0, Math.min(clipDur, vEl.currentTime - start));
            this.videoModalProgress = Math.min(100, Math.max(0, (relCur / clipDur) * 100));
            this.videoModalCurrentTime = this.formatVideoTime(relCur);
            this.videoModalDuration = this.formatVideoTime(clipDur);
            const remaining = Math.max(0, clipDur - relCur);
            this.videoModalRemainingTime = '-' + this.formatVideoTime(remaining);
        },

        onVideoModalEnded() {
            if (this.videoModalVideos && this.videoModalVideos.length > 1) {
                if (this.videoModalIndex < this.videoModalVideos.length - 1) {
                    this.nextVideoModal();
                } else {
                    // Loop back to the first video
                    this.pauseVideoModalPlayback();
                    this.videoModalHasFrame = false;
                    this.videoModalIndex = 0;
                    this.videoModalProgress = 0;
                    this.$nextTick(() => {
                        this.syncVideoModalPlayback();
                    });
                }
            } else {
                // Single video: loop playback
                const vEl = this.getVideoModalElement();
                if (vEl) {
                    const activeVid = this.videoModalVideos[this.videoModalIndex];
                    vEl.currentTime = (activeVid && typeof activeVid.trimStart === 'number') ? activeVid.trimStart : 0;
                    vEl.play().catch(() => {});
                }
            }
        },

        formatVideoTime(seconds) {
            if (isNaN(seconds) || seconds < 0) return '0:00';
            const m = Math.floor(seconds / 60);
            const s = Math.floor(seconds % 60);
            return `${m}:${s < 10 ? '0' : ''}${s}`;
        },

        toggleNativeFullscreen() {
            const el = document.getElementById('fullVideoModalRoot') || document.documentElement;
            const vEl = this.getVideoModalElement();
            if (!document.fullscreenElement && !document.webkitFullscreenElement) {
                if (el.requestFullscreen) {
                    el.requestFullscreen().catch(() => {});
                    this.videoModalFullscreen = true;
                } else if (el.webkitRequestFullscreen) {
                    el.webkitRequestFullscreen();
                    this.videoModalFullscreen = true;
                } else if (vEl && vEl.webkitEnterFullscreen) {
                    vEl.webkitEnterFullscreen();
                    this.videoModalFullscreen = true;
                }
            } else {
                if (document.exitFullscreen) {
                    document.exitFullscreen().catch(() => {});
                } else if (document.webkitExitFullscreen) {
                    document.webkitExitFullscreen();
                }
                this.videoModalFullscreen = false;
            }
        },

        nextLightboxImage() {
            if (this.lightboxImages.length > 1) {
                this.lightboxLoading = true;
                this.lightboxError = false;
                this.lightboxIndex = (this.lightboxIndex + 1) % this.lightboxImages.length;
            }
        },

        prevLightboxImage() {
            if (this.lightboxImages.length > 1) {
                this.lightboxLoading = true;
                this.lightboxError = false;
                this.lightboxIndex = (this.lightboxIndex - 1 + this.lightboxImages.length) % this.lightboxImages.length;
            }
        },

        onLightboxTouchStart(e) {
            if (e.touches && e.touches.length === 1) {
                this.touchStartX = e.touches[0].clientX;
                this.touchStartY = e.touches[0].clientY;
                this.lightboxDragY = 0;
                this.lightboxDragging = false;
            }
        },

        onLightboxTouchMove(e) {
            if (!this.touchStartY || !e.touches || e.touches.length === 0) return;
            const diffX = e.touches[0].clientX - this.touchStartX;
            const diffY = e.touches[0].clientY - this.touchStartY;

            // When vertical swipe movement is initiated
            if (Math.abs(diffY) > Math.abs(diffX) && Math.abs(diffY) > 8) {
                this.lightboxDragging = true;
                this.lightboxDragY = diffY;
                if (e.cancelable) e.preventDefault();
            }
        },

        onLightboxTouchEnd(e) {
            if (!this.touchStartX || !e.changedTouches || e.changedTouches.length === 0) {
                this.resetLightboxDrag();
                return;
            }
            const diffX = e.changedTouches[0].clientX - this.touchStartX;
            const diffY = e.changedTouches[0].clientY - this.touchStartY;
            this.touchStartX = 0;
            this.touchStartY = 0;

            // Vertical drag-to-dismiss threshold (≥ 80px dismisses lightbox with native velocity feel)
            if (this.lightboxDragging && Math.abs(diffY) >= 80) {
                this.closeLightbox();
                return;
            }

            // Snap back smoothly if below threshold
            this.resetLightboxDrag();

            // Horizontal swipe (> 50px threshold for photo gallery cycling)
            if (!this.lightboxDragging && Math.abs(diffX) > Math.abs(diffY) && Math.abs(diffX) > 50) {
                if (diffX < 0) {
                    this.nextLightboxImage();
                } else {
                    this.prevLightboxImage();
                }
            }
        },

        onLightboxTouchCancel() {
            this.resetLightboxDrag();
        },

        resetLightboxDrag() {
            this.lightboxDragging = false;
            this.lightboxDragY = 0;
        },

        getLightboxOverlayStyle() {
            if (!this.lightboxDragging || this.lightboxDragY === 0) return '';
            const progress = Math.min(Math.abs(this.lightboxDragY) / 260, 0.75);
            const alpha = Math.max(0.18, 0.94 * (1 - progress));
            const blurPx = Math.max(2, Math.round(14 * (1 - progress)));
            return `background-color: rgba(0, 0, 0, ${alpha}) !important; backdrop-filter: blur(${blurPx}px) !important;`;
        },

        getLightboxImageStyle() {
            if (!this.lightboxDragging || this.lightboxDragY === 0) return '';
            const scale = Math.max(0.72, 1 - Math.abs(this.lightboxDragY) / 850);
            return `transform: translateY(${this.lightboxDragY}px) scale(${scale}); transition: none;`;
        },

        initPusher() {
            try {
                const key = document.querySelector('meta[name="pusher-key"]')?.getAttribute('content')
                    || (typeof window !== 'undefined' && window.PUSHER_APP_KEY)
                    || process.env.MIX_PUSHER_APP_KEY;
                const cluster = document.querySelector('meta[name="pusher-cluster"]')?.getAttribute('content')
                    || (typeof window !== 'undefined' && window.PUSHER_APP_CLUSTER)
                    || process.env.MIX_PUSHER_APP_CLUSTER
                    || 'eu';
                const famCode = (this.currentFamCode || '').replace(/[^A-Za-z0-9_-]/g, '');
                if (!famCode) {
                    return;
                }

                // One private, per-family channel with automatic failover to SovereignBroadcaster SSE
                // if Pusher fails or exhausts its daily message quota.
                this.pusher = createHybridRealtimeClient({
                    key,
                    cluster,
                    getCsrfToken,
                });

                const channel = this.pusher.subscribe(`private-family-${famCode}`);

                const handleIncomingNewPost = (raw) => {
                    const data = Array.isArray(raw) ? raw : (Array.isArray(raw?.posts) ? raw.posts : null);
                    if (Array.isArray(data)) {
                        let needsRefetch = false;
                        data.forEach(item => {
                            // Game state is viewer-specific (has_voted / is_author), so
                            // re-hydrate from the server instead of trusting the broadcast.
                            if (String(item?.postMessage || '').includes('Two Truths & a Lie')) {
                                needsRefetch = true;
                                return;
                            }
                            if (!this.posts.some(p => String(p.post_no) === String(item?.post_no))) {
                                const normalized = this.normalizePost(item);
                                if (normalized.post_no) {
                                    this._pendingLivePosts = [
                                        { post: normalized, ts: Date.now() },
                                        ...(this._pendingLivePosts || []).filter(e => String(e?.post?.post_no) !== String(normalized.post_no))
                                    ].slice(0, 20);
                                }
                                this.posts.unshift(normalized);
                            }
                        });
                        this.observeFeedVideos();
                        if (needsRefetch) this.fetchPosts();
                    }
                };

                const handleIncomingNewComment = (data) => {
                    if (Array.isArray(data)) {
                        data.forEach(item => {
                            const post = this.posts.find(p => String(p.post_no) === String(item?.post_no));
                            if (post && !post.comments.some(c => String(c.comment_no) === String(item?.comment_no))) {
                                post.comments.push(this.normalizeComment(item));
                            }
                        });
                    }
                };

                // Real-time notifications: subscribe to user-specific private channel & family channel
                const rawUserId = this.currentUserId
                    || document.querySelector('meta[name="user-id"]')?.getAttribute('content')
                    || localStorage.getItem('requesterId')
                    || '';
                const userSlug = String(rawUserId).replace(/[^A-Za-z0-9_-]/g, '');
                if (userSlug) {
                    try {
                        const userChannel = this.pusher.subscribe(`private-user-${userSlug}`);
                        userChannel.bind('new-notification', (data) => {
                            window.dispatchEvent(new CustomEvent('pwa:notification-received', { detail: data }));
                            if (data?.notification_type === 'Connected Kin Request') {
                                window.dispatchEvent(new CustomEvent('kin-request:received', { detail: data }));
                            }
                        });
                        userChannel.bind('notification-synced', (data) => {
                            if (data?.action === 'MARK_ALL_READ' || data?.unread_count === 0) {
                                sessionStorage.setItem('notificationCount', '0');
                                if (typeof window.updateNotificationBadge === 'function') {
                                    window.updateNotificationBadge(0);
                                }
                            }
                        });
                        userChannel.bind('new-request', (data) => {
                            window.dispatchEvent(new CustomEvent('kin-request:received', { detail: data }));
                        });
                        userChannel.bind('new-post', handleIncomingNewPost);
                        userChannel.bind('new-comment', handleIncomingNewComment);
                    } catch (e) {
                        console.warn('[feedComponent] userChannel subscribe error:', e);
                    }
                }

                channel.bind('new-notification', (data) => {
                    window.dispatchEvent(new CustomEvent('pwa:notification-received', { detail: data }));
                });

                channel.bind('new-post', handleIncomingNewPost);

                channel.bind('two-truths-voted', (data) => {
                    const post = this.posts.find(p => p.two_truths && p.two_truths.id === data?.game_id);
                    if (post) {
                        post.two_truths.total_votes = data.total_votes;
                        if (post.two_truths.has_voted || post.two_truths.is_author) {
                            post.two_truths.vote_percentages = data.vote_percentages || post.two_truths.vote_percentages;
                        }
                    }
                });

                channel.bind('new-comment', handleIncomingNewComment);

                // Edit/delete broadcasts (PostMessage::deletePost/updatePost/
                // updateComment/deleteComment) send a single flat object, not an
                // array like new-post/new-comment do.
                channel.bind('delete-post', (data) => {
                    this.posts = this.posts.filter(p => String(p.post_no) !== String(data?.postNo));
                });
                channel.bind('update-post', (data) => {
                    const post = this.posts.find(p => String(p.post_no) === String(data?.postNo));
                    if (post) {
                        post.postMessage = this.decodeHtml(data?.postMessage ?? post.postMessage);
                        post.post_style = this.extractPostStyle(post.postMessage, data?.post_style);
                        post.displayMessage = this.normalizeEmojiText(cleanPostMessage(post.postMessage || '', extractVideoFromText(post.postMessage)));
                        post.video = extractVideoFromText(post.postMessage);
                        if (data?.link_preview !== undefined) {
                            post.link_preview = data.link_preview;
                        } else if (post.postMessage && !post.video) {
                            const urlMatch = post.postMessage.match(/(https?:\/\/[^\s<>"'`]+)|(?:^|[\s(\[{"'])(www\.[a-z0-9-]+(?:\.[a-z0-9-]+)+(?:\/[^\s<>"'`]*)?)|(?:^|[\s(\[{"'])([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9-]{1,63})*\.(?:com|org|net|io|app|dev|co\.uk|org\.uk|uk|edu|gov|ai|me|info|biz|tv|co)(?:\/[^\s<>"'`]*)?)(?![a-z0-9@._-])/i);
                            const extracted = urlMatch ? (urlMatch[1] || `https://${urlMatch[2] || urlMatch[3]}`) : '';
                            if (extracted && extracted !== 'https://') {
                                this.lazyFetchLinkPreview(post, extracted.replace(/[.,;:!?)]+$/, ''));
                            }
                        }
                    }
                });

                channel.bind('delete-comment', (data) => {
                    const post = this.posts.find(p => String(p.post_no) === String(data?.postNo));
                    if (post) {
                        post.comments = post.comments.filter(c => String(c.comment_no) !== String(data?.commentNo) && String(c.parent_comment_no || '') !== String(data?.commentNo));
                    }
                });
                channel.bind('update-comment', (data) => {
                    const post = this.posts.find(p => String(p.post_no) === String(data?.postNo));
                    const comment = post?.comments.find(c => String(c.comment_no) === String(data?.commentNo));
                    if (comment) comment.comment = data?.comment ?? comment.comment;
                });

                channel.bind('comment-reaction', (data) => {
                    if (!data) return;
                    const postNo = data.postNo ?? data.post_no;
                    const commentNo = data.commentNo ?? data.comment_no;
                    if (!commentNo) return;

                    let post = postNo ? this.posts.find(p => String(p.post_no) === String(postNo)) : null;
                    if (!post) {
                        post = this.posts.find(p => Array.isArray(p.comments) && p.comments.some(c => String(c.comment_no) === String(commentNo)));
                    }
                    if (post && Array.isArray(post.comments)) {
                        const comment = post.comments.find(c => String(c.comment_no) === String(commentNo));
                        if (comment) {
                            if (data.reactions && typeof data.reactions === 'object') {
                                comment.reactions = { ...data.reactions };
                            }
                            if (data.totalReactions !== undefined) {
                                comment.totalReactions = parseInt(data.totalReactions, 10);
                            }
                            // Cross-tab / cross-device sync if triggered by current user
                            if (data.userId && String(data.userId) === String(this.currentUserId)) {
                                if (data.action === 'removed') {
                                    comment.userReaction = null;
                                } else if (data.reactionType) {
                                    comment.userReaction = data.reactionType;
                                }
                            }
                        }
                    }
                });

                channel.bind('like-event', (data) => {
                    if (Array.isArray(data)) {
                        data.forEach(item => {
                            const postNo = item?.post_no ?? (item?.likeHtmlId ? String(item.likeHtmlId).replace('likeCounter', '') : null);
                            const post = this.posts.find(p => String(p.post_no) === String(postNo));
                            if (post && item?.likeCounter !== undefined) {
                                post.post_likes = parseInt(item.likeCounter, 10);
                            }
                        });
                    }
                });
            } catch (e) {
                console.warn('Pusher initialization skipped:', e);
            }
        }
    };
}

if (typeof window !== 'undefined') {
    window.getMediaCaption = function(post) {
        if (!post) return '';
        let text = (post.displayMessage !== undefined && post.displayMessage !== null)
            ? String(post.displayMessage)
            : String(post.postMessage || '');

        if (!text.trim()) return '';

        text = text.replace(/\[style:[a-z0-9_]+\]\s*/gi, '');
        text = text.replace(/https?:\/\/(?:photos\.app\.goo\.gl|photos\.google\.com)\/[^\s<>"']+/gi, '');
        text = text.replace(/https?:\/\/(?:www\.)?(?:icloud\.com\/photos|i\.imgur\.com|imgur\.com|ibb\.co|postimg\.cc)\/[^\s<>"']+/gi, '');
        text = text.replace(/https?:\/\/[^\s<>"']+\.(?:jpe?g|png|webp|avif|gif)(?:\?[^\s<>"']*)?/gi, '');
        text = text.replace(/(?:https?:\/\/)?(?:www\.)?(?:youtube\.com\/(?:[^\/\n\s]+\/\S+\/|(?:v|e(?:mbed)?|shorts|live)\/|\S*?[?&]v[=_]?)|youtu\.be\/)[a-zA-Z0-9_-]{11}/gi, '');
        text = text.replace(/(?:https?:\/\/)?(?:player\.)?vimeo\.com\/(?:channels\/(?:\w+\/)?|groups\/[^\/]*\/videos\/|album\/\d+\/video\/|video\/|)\d+(?:$|\/|\?)/gi, '');
        text = text.replace(/(?:https?:\/\/)?(?:iframe\.videodelivery\.net|watch\.cloudflarestream\.com|customer-[a-zA-Z0-9_-]+\.cloudflarestream\.com)\/[a-zA-Z0-9]{32}/gi, '');
        text = text.replace(/(?:https?:\/\/[^\s"'<>]+|\/resources\/(?:videos|images)\/[^\s"'<>]+)\.(?:mp4|webm|ogg|mov)(?:\?[^\s"'<>#]*)?(?:#t=[0-9.]+(?:,[0-9.]+)?)?/gi, '');

        if (post.link_preview) {
            const stripUrl = (u) => {
                if (!u || typeof u !== 'string') return;
                text = text.split(u).join('');
                const trimmed = u.replace(/\/+$/, '');
                if (trimmed && trimmed !== u) text = text.split(trimmed).join('');
                const withSlash = (trimmed || u) + '/';
                if (withSlash !== u) text = text.split(withSlash).join('');
            };
            stripUrl(post.link_preview.original_url);
            stripUrl(post.link_preview.url);
        }
        if (post.video && post.video.originalUrl) {
            text = text.split(post.video.originalUrl).join('');
        }
        if (Array.isArray(post.videos)) {
            post.videos.forEach(v => {
                if (v && v.originalUrl) text = text.split(v.originalUrl).join('');
            });
        }

        return text.trim();
    };
}
