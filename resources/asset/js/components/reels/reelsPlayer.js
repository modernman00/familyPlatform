import axios from 'axios';
import Swal from 'sweetalert2';
import { format } from 'timeago.js';
import { esc } from '../global';
import { FAMILY_GIFS, GIF_CATEGORIES } from '../profilePage/gifCatalog';
import { HEIRLOOM_REACTIONS, getHeirloomGlassSvg, triggerHeirloomBurst } from '../profilePage/heirloomGlassReactions';
import { compressVideoFile, shouldOptimiseVideoOnDevice } from '../helper/videoCompressor';
import { renderKinshipMentionsHtml } from '../../apps/feed/kinshipMentions';

const REEL_COMMENT_EMOJI_MAP = {
    love: '❤️',
    like: '👍',
    haha: '😂',
    shock: '😮',
    sad: '😢',
    celebrate: '✨'
};

const REEL_REACTION_LABELS = {
    love: 'Love',
    like: 'Like',
    likes: 'Like',
    haha: 'Haha',
    shock: 'Wow',
    wow: 'Wow',
    sad: 'Empathy',
    celebrate: 'Celebrate',
    bless: 'Celebrate',
    proud: 'Celebrate'
};

const REEL_REACTION_COLORS = {
    love: '#fb7185',
    like: '#fbbf24',
    likes: '#fbbf24',
    haha: '#fde047',
    shock: '#38bdf8',
    wow: '#38bdf8',
    sad: '#2dd4bf',
    celebrate: '#c084fc',
    bless: '#c084fc',
    proud: '#c084fc'
};

class FamilyReelsPlayer {
    constructor() {
        this.reels = [];
        this.allReels = [];
        this.activeFeedScope = 'family'; // 'family' | 'week' | 'mine'
        this.currentIndex = 0;
        this.isMuted = false;
        this.isLoading = false;
        this.isCommentsOpen = false;
        this.fitMode = 'auto'; // 'auto' | 'cinema' | 'cover'
        this.viewedReelIds = new Set();
        this.touchStartY = 0;
        this.touchEndY = 0;
        this.lastWheelTime = 0;

        this.viewport = document.getElementById('reelsViewport');
        this.container = document.getElementById('reelsTheaterContainer');
        this.currentUserId = this.container?.dataset?.currentUserId || '';
        this.commentsDrawer = document.getElementById('reelCommentsDrawer');
        this.closeCommentsBtn = document.getElementById('btnCloseReelComments');
        this.commentsList = document.getElementById('reelCommentsList');
        this.commentForm = document.getElementById('reelCommentForm');
        this.commentInput = document.getElementById('reelCommentInput');
        this.mentionDropdown = document.getElementById('reelMentionDropdown');
        this.mentionList = document.getElementById('reelMentionList');
        this.familyRoster = [];
        this.mentionMatches = [];
        this.mentionIndex = 0;
        this.kinshipHonorifics = 'on';
        this.kinshipDirectory = {};

        this.replyTarget = null;
        this.attachedGifUrl = null;
        this.selectedGifCat = 'all';

        this.gifPickerDrawer = document.getElementById('reelGifPickerDrawer');
        this.gifToggleBtn = document.getElementById('reelGifToggleBtn');
        this.closeGifPickerBtn = document.getElementById('closeReelGifPickerBtn');
        this.gifCategoriesContainer = document.getElementById('reelGifCategories');
        this.gifGridContainer = document.getElementById('reelGifGrid');
        this.commentAuxBar = document.getElementById('reelCommentAuxBar');
        this.replyBadge = document.getElementById('reelReplyBadge');
        this.replyTargetName = document.getElementById('reelReplyTargetName');
        this.cancelReplyBtn = document.getElementById('cancelReelReplyBtn');
        this.attachedGifContainer = document.getElementById('reelAttachedGifContainer');
        this.attachedGifImg = document.getElementById('reelAttachedGifImg');
        this.removeAttachedGifBtn = document.getElementById('removeReelAttachedGifBtn');
        this.commentSubmitBtn = document.getElementById('reelCommentSubmitBtn');
        this.commentSubmitIcon = document.getElementById('reelCommentSubmitIcon');
        this.commentSubmitSpinner = document.getElementById('reelCommentSubmitSpinner');

        if (this.viewport || this.container) {
            this.init();
        }

        this.initTrayCards();
        this.initCreateModal();
        this.initCommentControls();
    }

    /**
     * Render a video frame onto a 540x960 (9:16 HD) canvas WITHOUT stretching.
     * - 'cover': 9-argument drawImage center-crop (preserves 1:1 pixel aspect ratio).
     * - 'cinema': Blurred ambient 9:16 background + uncropped aspect-preserved foreground frame.
     */
    static renderVideoFrameToCanvas(videoEl, canvasEl, mode = 'auto') {
        if (!videoEl || !canvasEl) return null;
        const vw = videoEl.videoWidth || 0;
        const vh = videoEl.videoHeight || 0;
        if (vw <= 0 || vh <= 0) return null;

        const targetW = 540;
        const targetH = 960;
        canvasEl.width = targetW;
        canvasEl.height = targetH;

        const ctx = canvasEl.getContext('2d');
        if (!ctx) return null;

        const isLandscape = vw > vh;
        const effectiveMode = mode === 'auto' ? (isLandscape ? 'cinema' : 'cover') : mode;
        const targetRatio = targetW / targetH;
        const sourceRatio = vw / vh;

        // Helper for 9-arg center-crop draw
        const drawCenterCrop = () => {
            let sx = 0, sy = 0, sw = vw, sh = vh;
            if (sourceRatio > targetRatio) {
                sw = Math.round(vh * targetRatio);
                sx = Math.round((vw - sw) / 2);
            } else {
                sh = Math.round(vw / targetRatio);
                sy = Math.round((vh - sh) / 2);
            }
            ctx.drawImage(videoEl, sx, sy, sw, sh, 0, 0, targetW, targetH);
        };

        ctx.save();
        ctx.fillStyle = '#0f172a';
        ctx.fillRect(0, 0, targetW, targetH);

        if (effectiveMode === 'cinema' && isLandscape) {
            // 1. Blurred ambient backdrop pass (center-cropped so background has zero stretch)
            try {
                ctx.filter = 'blur(22px) brightness(0.48)';
            } catch (_) {
                // Ignore if browser lacks ctx.filter
            }
            drawCenterCrop();
            ctx.filter = 'none';

            // Darken backdrop slightly for contrast
            ctx.fillStyle = 'rgba(15, 23, 42, 0.42)';
            ctx.fillRect(0, 0, targetW, targetH);

            // 2. Crisp uncropped foreground pass (100% aspect-ratio preserved)
            const drawW = targetW;
            const drawH = Math.round(targetW * (vh / vw));
            const drawY = Math.round((targetH - drawH) / 2);

            ctx.shadowColor = 'rgba(0, 0, 0, 0.55)';
            ctx.shadowBlur = 24;
            ctx.drawImage(videoEl, 0, 0, vw, vh, 0, drawY, drawW, drawH);
            ctx.shadowBlur = 0;
        } else {
            // Portrait or explicit 9:16 Fill: true center-crop (never stretches!)
            drawCenterCrop();
        }

        ctx.restore();
        return {
            dataUrl: canvasEl.toDataURL('image/jpeg', 0.88),
            aspectRatio: isLandscape ? '16:9' : '9:16',
            isLandscape
        };
    }

    /**
     * Enhance the Horizontal Reels Tray on /profilePage:
     * 1. Category filter pills
     * 2. True-aspect live video frame rendering (fixes legacy stretched thumbnails immediately)
     * 3. Background self-healing of stretched/missing server thumbnails
     * 4. Hover / touch silent video preview
     */
    initTrayCards() {
        const tray = document.getElementById('familyReelsTray') || document.querySelector('.reels-tray-wrapper');
        if (!tray) return;

        // 1. Category Filter Pills
        const filterBtns = tray.querySelectorAll('[data-reel-filter]');
        const cards = tray.querySelectorAll('.reel-fb-card[data-reel-id]');
        filterBtns.forEach(btn => {
            btn.addEventListener('click', () => {
                filterBtns.forEach(b => {
                    b.classList.remove('active');
                    b.setAttribute('aria-selected', 'false');
                });
                btn.classList.add('active');
                btn.setAttribute('aria-selected', 'true');
                const selectedCat = (btn.getAttribute('data-reel-filter') || 'all').toLowerCase();
                cards.forEach(card => {
                    const cardCat = (card.getAttribute('data-reel-category') || '').toLowerCase();
                    if (selectedCat === 'all' || cardCat === selectedCat) {
                        card.classList.remove('d-none');
                    } else {
                        card.classList.add('d-none');
                    }
                });
            });
        });

        // 2. True-Aspect Video Cover & Auto-Healing
        cards.forEach(card => {
            const video = card.querySelector('.reel-fb-video-thumb');
            const thumbImg = card.querySelector('.reel-fb-thumb');
            const ambientBg = card.querySelector('.reel-fb-ambient-bg');
            if (!video) return;

            const onVideoReady = () => {
                const vw = video.videoWidth || 0;
                const vh = video.videoHeight || 0;
                if (vw <= 0 || vh <= 0) return;

                const isLandscape = vw > vh;
                if (isLandscape) {
                    card.classList.add('is-landscape');
                } else {
                    card.classList.remove('is-landscape');
                }

                // Reveal the true-aspect video element and hide the legacy stretched static <img>
                video.classList.add('ready');
                if (thumbImg) {
                    thumbImg.style.opacity = '0';
                }

                // Generate a clean aspect-preserved canvas snapshot for ambient backdrop & self-healing
                try {
                    const offCanvas = document.createElement('canvas');
                    const rendered = FamilyReelsPlayer.renderVideoFrameToCanvas(video, offCanvas, 'auto');
                    if (rendered && rendered.dataUrl) {
                        if (ambientBg) {
                            ambientBg.style.backgroundImage = `url('${rendered.dataUrl}')`;
                        }
                        if (thumbImg) {
                            thumbImg.src = rendered.dataUrl;
                        }

                        // Self-heal server thumbnail once per session if owner & legacy thumb was 9:16 on a landscape video
                        const reelId = card.getAttribute('data-reel-id');
                        const isOwner = card.getAttribute('data-is-owner') === '1';
                        const savedAspect = card.getAttribute('data-aspect') || '9:16';
                        const healKey = `reel_thumb_healed_${reelId}`;

                        if (reelId && isOwner && (isLandscape && savedAspect === '9:16') && !sessionStorage.getItem(healKey)) {
                            sessionStorage.setItem(healKey, '1');
                            axios.post('/api/reels/thumbnail', {
                                reel_id: Number(reelId),
                                thumbnail_data: rendered.dataUrl,
                                aspect_ratio: rendered.aspectRatio
                            }).catch(() => {});
                        }
                    }
                } catch (_) {
                    // Cross-origin videos may taint canvas; native <video> element still displays un-stretched!
                }
            };

            if (video.readyState >= 2) {
                onVideoReady();
            } else {
                video.addEventListener('loadeddata', onVideoReady, { once: true });
                video.addEventListener('loadedmetadata', () => {
                    if (video.currentTime === 0) {
                        try { video.currentTime = 0.8; } catch (_) {}
                    }
                }, { once: true });
            }

            // Silent Hover Preview (Desktop)
            card.addEventListener('mouseenter', () => {
                video.play().catch(() => {});
            });
            card.addEventListener('mouseleave', () => {
                video.pause();
            });
        });

        // 3. Always-On Video Preview (Facebook format on both Mobile & Desktop)
        // Autoplay silent video preview when card is scrolled into view; pause when out of view
        if ('IntersectionObserver' in window) {
            const previewObserver = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    const card = entry.target;
                    const video = card.querySelector('.reel-fb-video-thumb');
                    if (!video) return;

                    if (entry.isIntersecting && entry.intersectionRatio >= 0.5) {
                        video.play().catch(() => {});
                    } else if (!entry.isIntersecting || entry.intersectionRatio < 0.2) {
                        video.pause();
                    }
                });
            }, {
                root: null,
                threshold: [0.2, 0.5]
            });

            cards.forEach(card => {
                if (card.querySelector('.reel-fb-video-thumb')) {
                    previewObserver.observe(card);
                }
            });
        }
    }

    async init() {
        try {
            // Load initial reels from DOM data attribute or API
            const initialDataEl = document.getElementById('reelsInitialData');
            if (initialDataEl) {
                try {
                    this.reels = JSON.parse(initialDataEl.textContent || '[]');
                } catch (e) {
                    this.reels = [];
                }
            }
            const kinshipDataEl = document.getElementById('reelsKinshipData');
            if (kinshipDataEl) {
                try {
                    const parsedKin = JSON.parse(kinshipDataEl.textContent || '{}');
                    this.kinshipHonorifics = parsedKin?.honorifics || 'on';
                    this.kinshipDirectory = parsedKin?.directory && typeof parsedKin.directory === 'object'
                        ? parsedKin.directory
                        : {};
                } catch (_) {
                    this.kinshipHonorifics = 'on';
                    this.kinshipDirectory = {};
                }
            }

            if (!this.reels.length) {
                await this.fetchReels();
            }
            this.allReels = Array.isArray(this.reels) ? [...this.reels] : [];

            if (this.reels.length > 0) {
                const urlParams = new URLSearchParams(window.location.search);
                const targetId = urlParams.get('id');
                if (targetId) {
                    const targetIdx = this.reels.findIndex(r => r.id == targetId);
                    if (targetIdx !== -1) {
                        this.currentIndex = targetIdx;
                    }
                }
                this.renderCurrentReel();
            } else {
                this.renderEmptyState();
            }

            this.bindEvents();
        } catch (error) {
            console.error('[ReelsPlayer] Init failed:', error);
        }
    }

    setFeedScope(scope) {
        this.activeFeedScope = scope || 'family';
        const base = Array.isArray(this.allReels) && this.allReels.length ? this.allReels : this.reels;
        if (this.activeFeedScope === 'mine' && this.currentUserId) {
            const mine = base.filter(r => String(r.user_id || '') === String(this.currentUserId));
            this.reels = mine.length ? mine : base;
        } else if (this.activeFeedScope === 'week') {
            const weekAgo = Date.now() - 7 * 86400 * 1000;
            const recent = base.filter(r => {
                const ts = r.created_at ? new Date(r.created_at).getTime() : Date.now();
                return !isNaN(ts) && ts >= weekAgo;
            });
            this.reels = recent.length ? recent : base;
        } else {
            this.reels = [...base];
        }
        this.currentIndex = 0;
        this.renderCurrentReel();
    }

    async fetchReels() {
        try {
            const res = await axios.get('/api/reels/feed');
            if (res.data?.status === 'success') {
                this.reels = res.data.data || [];
            }
        } catch (error) {
            console.error('[ReelsPlayer] Failed to fetch reels:', error);
        }
    }

    bindEvents() {
        // Keyboard Controls
        window.addEventListener('keydown', (e) => {
            if (['input', 'textarea', 'select'].includes(document.activeElement?.tagName?.toLowerCase())) return;

            if (e.key === 'ArrowDown' || e.key === 'j') {
                e.preventDefault();
                this.nextReel();
            } else if (e.key === 'ArrowUp' || e.key === 'k') {
                e.preventDefault();
                this.prevReel();
            } else if (e.key === ' ' || e.code === 'Space') {
                e.preventDefault();
                this.togglePlayPause();
            } else if (e.key === 'm' || e.key === 'M') {
                this.toggleMute();
            } else if (e.key === 'l' || e.key === 'L') {
                this.spawnFloatingEmoji('❤️');
                this.toggleLike('like');
            } else if (e.key === 'f' || e.key === 'F') {
                this.toggleFitMode();
            }
        });

        // Touch Swipe & Mouse Wheel Gestures
        if (this.viewport) {
            this.viewport.addEventListener('touchstart', (e) => {
                this.touchStartY = e.changedTouches[0].screenY;
            }, { passive: true });

            this.viewport.addEventListener('touchend', (e) => {
                this.touchEndY = e.changedTouches[0].screenY;
                this.handleSwipe();
            }, { passive: true });

            this.viewport.addEventListener('wheel', (e) => {
                if (this.isCommentsOpen) return;
                const now = Date.now();
                if (now - this.lastWheelTime < 650) return;
                if (Math.abs(e.deltaY) > 35) {
                    this.lastWheelTime = now;
                    if (e.deltaY > 0) {
                        this.nextReel();
                    } else {
                        this.prevReel();
                    }
                }
            }, { passive: true });
        }
    }

    initCommentControls() {
        if (this.closeCommentsBtn) {
            this.closeCommentsBtn.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                this.toggleComments(false);
            });
        }

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && this.isCommentsOpen) {
                this.toggleComments(false);
            }
        });

        if (this.commentForm) {
            this.commentForm.addEventListener('submit', (e) => {
                e.preventDefault();
                this.submitComment();
            });
        }

        if (this.commentInput) {
            this.commentInput.addEventListener('input', () => this.handleReelMentionInput());
            this.commentInput.addEventListener('keydown', (e) => this.handleReelMentionKeydown(e));
        }

        if (this.gifToggleBtn && this.gifPickerDrawer) {
            this.gifToggleBtn.addEventListener('click', (e) => {
                e.preventDefault();
                this.toggleGifPicker();
            });
        }

        if (this.closeGifPickerBtn && this.gifPickerDrawer) {
            this.closeGifPickerBtn.addEventListener('click', (e) => {
                e.preventDefault();
                this.gifPickerDrawer.classList.add('d-none');
            });
        }

        if (this.cancelReplyBtn) {
            this.cancelReplyBtn.addEventListener('click', (e) => {
                e.preventDefault();
                this.cancelReply();
            });
        }

        if (this.removeAttachedGifBtn) {
            this.removeAttachedGifBtn.addEventListener('click', (e) => {
                e.preventDefault();
                this.removeAttachedGif();
            });
        }

        this.renderGifPicker();

        document.addEventListener('click', (e) => {
            if (this.mentionDropdown && !this.mentionDropdown.classList.contains('d-none')) {
                if (!this.mentionDropdown.contains(e.target) && e.target !== this.commentInput) {
                    this.closeReelMentionDropdown();
                }
            }
        });
    }

    async loadReelFamilyRoster() {
        if (this.familyRoster.length > 0) return;
        try {
            const res = await fetch('/allMembers/processApiData', {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin'
            });
            const json = await res.json();
            const members = json?.data || json?.message || [];
            if (Array.isArray(members)) {
                this.familyRoster = members.map(m => ({
                    id: String(m.id || ''),
                    firstName: String(m.firstName || '').trim(),
                    lastName: String(m.lastName || '').trim(),
                    img: m.img || ''
                }));
            }
        } catch (_) {}
    }

    async handleReelMentionInput() {
        if (!this.commentInput || !this.mentionDropdown || !this.mentionList) return;
        const text = this.commentInput.value || '';
        const cursorPos = this.commentInput.selectionEnd ?? text.length;
        const match = text.slice(0, cursorPos).match(/(?:^|\s)@([A-Za-z0-9_'\- ]{0,40})$/);
        if (!match) {
            this.closeReelMentionDropdown();
            return;
        }
        if (this.familyRoster.length === 0) {
            await this.loadReelFamilyRoster();
        }
        const latestText = this.commentInput.value || '';
        const latestPos = this.commentInput.selectionEnd ?? latestText.length;
        const latestMatch = latestText.slice(0, latestPos).match(/(?:^|\s)@([A-Za-z0-9_'\- ]{0,40})$/);
        if (!latestMatch) {
            this.closeReelMentionDropdown();
            return;
        }
        const query = (latestMatch[1] || '').trim().toLowerCase();
        const meId = String(this.currentUserId || '');
        const matches = this.familyRoster.filter(m => {
            if (!m.firstName && !m.lastName) return false;
            if (meId && String(m.id) === meId) return false;
            const full = `${m.firstName} ${m.lastName}`.toLowerCase();
            if (!query) return true;
            return full.includes(query) || m.firstName.toLowerCase().startsWith(query) || m.lastName.toLowerCase().startsWith(query);
        }).slice(0, 6);

        this.mentionMatches = matches;
        this.mentionIndex = 0;
        if (matches.length > 0) {
            this.renderReelMentionDropdown();
        } else {
            this.closeReelMentionDropdown();
        }
    }

    handleReelMentionKeydown(event) {
        if (!this.mentionDropdown || this.mentionDropdown.classList.contains('d-none') || !this.mentionMatches.length) return;
        const len = this.mentionMatches.length;
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            this.mentionIndex = (this.mentionIndex + 1) % len;
            this.renderReelMentionDropdown();
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            this.mentionIndex = (this.mentionIndex - 1 + len) % len;
            this.renderReelMentionDropdown();
        } else if (event.key === 'Enter' || event.key === 'Tab') {
            const chosen = this.mentionMatches[this.mentionIndex];
            if (chosen) {
                event.preventDefault();
                this.selectReelMention(chosen);
            }
        } else if (event.key === 'Escape') {
            this.closeReelMentionDropdown();
        }
    }

    renderReelMentionDropdown() {
        if (!this.mentionDropdown || !this.mentionList) return;
        this.mentionList.innerHTML = '';
        this.mentionMatches.forEach((m, idx) => {
            const isActive = idx === this.mentionIndex;
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = `mention-autocomplete__item d-flex align-items-center gap-2 w-100 text-start px-2 py-1.5 border-0 ${isActive ? 'mention-autocomplete__item--active' : ''}`;
            btn.style.cssText = `color: #f8fafc; min-height: 44px; ${isActive ? 'background: rgba(255,255,255,0.1);' : ''}`;
            btn.setAttribute('role', 'option');
            btn.setAttribute('aria-selected', isActive ? 'true' : 'false');
            const escHtml = (v) => String(v || '').replace(/[&<>"']/g, (c) => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
            }[c]));
            const rawImg = m.img ? ((m.img.startsWith('/') || m.img.startsWith('http')) ? m.img : `/resources/images/profile/${m.img}`) : '/resources/images/profile/avatarM.png';
            const img = escHtml(rawImg);
            const fullName = escHtml(`${m.firstName} ${m.lastName}`);
            btn.innerHTML = `
                <img src="${img}" alt="" class="rounded-circle flex-shrink-0" width="26" height="26" style="object-fit: cover;">
                <div class="flex-grow-1 min-w-0">
                    <span class="text-truncate d-block fw-semibold" style="font-size: 0.84rem; color: #f8fafc;">${fullName}</span>
                </div>
                <span class="badge rounded-pill flex-shrink-0" style="font-size: 0.68rem; background: #0f172a; color: #cbd5e1; border: 1px solid #334155;">Family</span>
            `;
            btn.addEventListener('mousedown', (ev) => ev.preventDefault());
            btn.addEventListener('click', (ev) => {
                ev.preventDefault();
                this.selectReelMention(m);
            });
            this.mentionList.appendChild(btn);
        });
        this.mentionDropdown.classList.remove('d-none');
    }

    selectReelMention(member) {
        if (!this.commentInput || !member) return;
        const text = this.commentInput.value || '';
        const cursorPos = typeof this.commentInput.selectionEnd === 'number' ? this.commentInput.selectionEnd : text.length;
        const before = text.slice(0, cursorPos);
        const after = text.slice(cursorPos);
        const replacedBefore = before.replace(/(?:^|\s)@([A-Za-z0-9_'\- ]*)$/, (m) => {
            const prefix = m.startsWith(' ') ? ' ' : '';
            return `${prefix}@${member.firstName} ${member.lastName} `;
        });
        const newCaret = replacedBefore.length;
        this.commentInput.value = replacedBefore + after;
        this.closeReelMentionDropdown();
        this.commentInput.focus();
        this.commentInput.setSelectionRange(newCaret, newCaret);
    }

    closeReelMentionDropdown() {
        if (this.mentionDropdown) {
            this.mentionDropdown.classList.add('d-none');
        }
        this.mentionMatches = [];
        this.mentionIndex = 0;
    }

    handleSwipe() {
        const deltaY = this.touchStartY - this.touchEndY;
        if (deltaY > 50) {
            this.nextReel(); // Swiped Up -> Next Reel
        } else if (deltaY < -50) {
            this.prevReel(); // Swiped Down -> Prev Reel
        }
    }

    nextReel() {
        if (this.currentIndex < this.reels.length - 1) {
            this.currentIndex++;
            this.renderCurrentReel();
        } else {
            this.showToast('You have reached the end of family reels!', 'info');
        }
    }

    prevReel() {
        if (this.currentIndex > 0) {
            this.currentIndex--;
            this.renderCurrentReel();
        }
    }

    isWeeklyCanvasReel(reel) {
        if (!reel) return false;
        const vUrl = String(reel.video_url || '').trim();
        if (vUrl.startsWith('/api/weekly-reel/canvas-player') || vUrl.startsWith('/api/reels/time-warp-player')) return true;
        if (reel.weekly_storyboard && Array.isArray(reel.weekly_storyboard.scenes) && reel.weekly_storyboard.scenes.length > 0) return true;
        return false;
    }

    getMediaEmbed(videoUrl, aspectRatio = '9:16', reel = null) {
        const initialFitClass = (aspectRatio === '16:9' || aspectRatio === 'cinema') ? 'fit-cinema' : '';

        if (this.isWeeklyCanvasReel(reel) || (videoUrl && (String(videoUrl).trim().startsWith('/api/weekly-reel/canvas-player') || String(videoUrl).trim().startsWith('/api/reels/time-warp-player')))) {
            const canvasW = initialFitClass ? 1280 : 720;
            const canvasH = initialFitClass ? 720 : 1280;
            return `
            <div class="reel-canvas-wrapper" id="reelCanvasWrapper">
                <canvas id="reelActiveCanvas" class="reel-video-element reel-weekly-canvas ${initialFitClass}" width="${canvasW}" height="${canvasH}"></canvas>
            </div>
            `;
        }

        if (!videoUrl) {
            return '<div class="d-flex align-items-center justify-content-center h-100 text-white-50 small">No video source</div>';
        }

        const trimmed = videoUrl.trim();

        // YouTube Matcher (watch?v=, youtu.be/, shorts/, embed/)
        const ytRegex = /(?:https?:\/\/)?(?:www\.)?(?:youtube\.com\/(?:[^\/\n\s]+\/\S+\/|(?:v|e(?:mbed)?|shorts|live)\/|\S*?[?&]v[=_]?)|youtu\.be\/)([a-zA-Z0-9_-]{11})/i;
        const ytMatch = trimmed.match(ytRegex);
        if (ytMatch && ytMatch[1]) {
            const videoId = ytMatch[1];
            return `
            <div class="reel-iframe-wrapper">
                <iframe 
                    id="reelActiveIframe"
                    class="reel-video-element"
                    src="https://www.youtube-nocookie.com/embed/${videoId}?autoplay=1&mute=${this.isMuted ? 1 : 0}&loop=1&playlist=${videoId}&controls=1&modestbranding=1&rel=0&playsinline=1&enablejsapi=1"
                    frameborder="0"
                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                    allowfullscreen>
                </iframe>
            </div>
            `;
        }

        // Vimeo Matcher
        const vimeoRegex = /(?:https?:\/\/)?(?:www\.)?(?:player\.)?vimeo\.com\/(?:channels\/(?:\w+\/)?|groups\/([^\/]*)\/videos\/|album\/(\d+)\/video\/|video\/|)(\d+)/i;
        const vimeoMatch = trimmed.match(vimeoRegex);
        if (vimeoMatch && (vimeoMatch[3] || vimeoMatch[2])) {
            const vId = vimeoMatch[3] || vimeoMatch[2];
            return `
            <div class="reel-iframe-wrapper">
                <iframe 
                    id="reelActiveIframe"
                    class="reel-video-element"
                    src="https://player.vimeo.com/video/${vId}?autoplay=1&muted=${this.isMuted ? 1 : 0}&loop=1&title=0&byline=0&portrait=0"
                    frameborder="0"
                    allow="autoplay; fullscreen; picture-in-picture"
                    allowfullscreen>
                </iframe>
            </div>
            `;
        }

        // TikTok Matcher
        const ttMatch = trimmed.match(/^https?:\/\/(?:www\.|m\.)?tiktok\.com\/(?:@[\w.-]+\/video\/|embed\/v2\/|v\/)(\d{8,25})/i);
        if (ttMatch && ttMatch[1]) {
            return `
            <div class="reel-iframe-wrapper">
                <iframe
                    id="reelActiveIframe"
                    class="reel-video-element"
                    src="https://www.tiktok.com/embed/v2/${ttMatch[1]}"
                    frameborder="0"
                    allow="autoplay; encrypted-media; picture-in-picture"
                    allowfullscreen>
                </iframe>
            </div>
            `;
        }

        // Facebook Video / Reel / Watch Matcher
        const fbRegex = /^https?:\/\/(?:www\.|m\.|web\.)?(?:facebook\.com\/(?:[^\/\n\s]+\/videos\/\d+|watch\/?\?v=\d+|reel\/\d+|share\/[vr]\/[^\s"'<>]+|video\.php\?v=\d+)|fb\.watch\/[^\s"'<>]+|fb\.com\/(?:watch|reel|[^\/\n\s]+\/videos)\/[^\s"'<>]+)/i;
        if (fbRegex.test(trimmed)) {
            return `
            <div class="reel-iframe-wrapper">
                <iframe
                    id="reelActiveIframe"
                    class="reel-video-element"
                    src="https://www.facebook.com/plugins/video.php?href=${encodeURIComponent(trimmed)}&show_text=false&autoplay=1"
                    frameborder="0"
                    allow="autoplay; clipboard-write; encrypted-media; picture-in-picture; web-share"
                    allowfullscreen>
                </iframe>
            </div>
            `;
        }

        // Google Drive Video Matcher
        const gdMatch = trimmed.match(/^https?:\/\/drive\.google\.com\/(?:file\/d\/([a-zA-Z0-9_-]{10,})|open\?id=([a-zA-Z0-9_-]{10,}))/i);
        if (gdMatch && (gdMatch[1] || gdMatch[2])) {
            const gdId = gdMatch[1] || gdMatch[2];
            return `
            <div class="reel-iframe-wrapper">
                <iframe
                    id="reelActiveIframe"
                    class="reel-video-element"
                    src="https://drive.google.com/file/d/${gdId}/preview"
                    frameborder="0"
                    allow="autoplay; fullscreen"
                    allowfullscreen>
                </iframe>
            </div>
            `;
        }

        // OneDrive Video / Embed Matcher
        if (/^https?:\/\/onedrive\.live\.com\/(?:embed|redir|\?)/i.test(trimmed)) {
            const odEmbed = /^https?:\/\/onedrive\.live\.com\/(?:redir|view\.aspx)?\?(.+)$/i.test(trimmed)
                ? `https://onedrive.live.com/embed?${trimmed.replace(/^https?:\/\/onedrive\.live\.com\/(?:redir|view\.aspx)?\?/i, '')}`
                : trimmed;
            return `
            <div class="reel-iframe-wrapper">
                <iframe
                    id="reelActiveIframe"
                    class="reel-video-element"
                    src="${esc(odEmbed)}"
                    frameborder="0"
                    allow="autoplay; fullscreen"
                    allowfullscreen>
                </iframe>
            </div>
            `;
        }

        const posterAttr = reel?.thumbnail_url ? `poster="${esc(String(reel.thumbnail_url))}"` : '';

        // Direct HTML5 Video File (MP4, WebM, MOV, server uploads) - no 'loop' attribute so 'ended' fires for continuous autoplay
        return `
        <video class="reel-video-element atg-4k-video-render ${initialFitClass}" id="reelActiveVideo" ${posterAttr} playsinline webkit-playsinline preload="auto" ${this.isMuted ? 'muted' : ''} autoplay>
            <source src="${esc(trimmed)}" type="video/mp4">
            <source src="${esc(trimmed)}" type="video/webm">
            Your browser does not support HTML5 video.
        </video>
        `;
    }

    stopWeeklyCanvasLoop() {
        if (this.weeklyCanvasRaf) {
            cancelAnimationFrame(this.weeklyCanvasRaf);
            this.weeklyCanvasRaf = null;
        }
    }

    startWeeklyCanvasPlayer(reel, segActiveIdx = 0) {
        this.stopWeeklyCanvasLoop();
        const canvas = document.getElementById('reelActiveCanvas');
        if (!canvas) return;

        const creatorName = `${reel.firstName || 'Family'} ${reel.lastName || ''}`.trim() || 'Family Member';
        const caption = String(reel.caption || 'Our Family Fun Facts').trim();
        const thumbUrl = String(reel.thumbnail_url || '').trim();
        const sb = (reel.weekly_storyboard && typeof reel.weekly_storyboard === 'object') ? reel.weekly_storyboard : {};
        let scenes = Array.isArray(sb.scenes) && sb.scenes.length > 0 ? sb.scenes : null;

        if (!scenes) {
            scenes = [
                {
                    type: 'fun_fact_intro',
                    duration: 5,
                    badge: 'WEEKLY FAMILY FUN FACTS',
                    title: caption || 'Our Family Week in Numbers',
                    stat_value: 1,
                    caption: 'Cherishing our favourite shared moments, laughter, and celebrations together.',
                    accent: '#38bdf8',
                },
                {
                    type: 'fun_fact_leaderboard',
                    duration: 6,
                    badge: 'FUN FACT #1  •  TOP STORYTELLER',
                    title: `${creatorName} led the family feed!`,
                    subtitle: 'Keeping our family circle connected across generations.',
                    leaderboard: [{ name: creatorName, posts: 1, likes: 1 }],
                    accent: '#0ea5e9',
                },
                ...(thumbUrl ? [{
                    type: 'milestone',
                    duration: 6,
                    author: creatorName,
                    title: caption || 'Family Milestone Highlight',
                    caption: 'Shared in our private family sanctuary.',
                    image_url: thumbUrl,
                    accent: '#f59e0b',
                }] : []),
                {
                    type: 'outro',
                    duration: 5,
                    badge: 'FAMILY SANCTUARY REELS',
                    title: 'One Family. Endless Love.',
                    subtitle: 'Curated privately for your family circle.',
                    accent: '#10b981',
                },
            ];
        }

        if (!this.weeklyImageCache) {
            this.weeklyImageCache = {};
        }

        // Lazy-load SovereignNleEngine from @modernman00/shared-js-lib for atmospheric overlays,
        // feathered lighting, procedural charts, vignette, and film grain post-processing.
        if (!this._weeklyNleEngine && !this._weeklyNleLoading) {
            this._weeklyNleLoading = true;
            import(/* webpackChunkName: 'SovereignNleEngine' */ '@modernman00/shared-js-lib/SovereignNleEngine')
                .then((mod) => {
                    const NleCtor = mod.default || mod.SovereignNleEngine || window.SovereignNleEngine;
                    if (typeof NleCtor === 'function') {
                        this._weeklyNleEngine = new NleCtor({ aspectRatio: '9:16' });
                    }
                })
                .catch(() => {})
                .finally(() => {
                    this._weeklyNleLoading = false;
                });
        }

        const safeMediaUrl = (u) => {
            if (!u || typeof u !== 'string') return '';
            const t = u.trim();
            if ((t.startsWith('/') && !t.startsWith('//')) || t.startsWith('https://') || t.startsWith('http://')) {
                return t;
            }
            return '';
        };

        const preloadUrl = (rawUrl) => {
            const url = safeMediaUrl(rawUrl);
            if (url && !this.weeklyImageCache[url]) {
                const img = new Image();
                img.crossOrigin = 'anonymous';
                img.src = url;
                this.weeklyImageCache[url] = img;
            }
        };

        if (thumbUrl) preloadUrl(thumbUrl);
        scenes.forEach(s => {
            preloadUrl(s.image_url);
            preloadUrl(s.before_url);
            preloadUrl(s.after_url);
        });

        let acc = 0;
        const timings = scenes.map((s, idx) => {
            const dur = Math.max(2500, Number(s.duration || 5) * 1000);
            const item = { idx, scene: s, start: acc, end: acc + dur, dur };
            acc += dur;
            return item;
        });
        const totalMs = Math.max(5000, acc);

        this.weeklyCanvasState = {
            elapsedMs: 0,
            totalMs,
            timings,
            isPlaying: true,
            lastFrameTs: null,
            autoAdvanced: false,
            segActiveIdx,
            thumbUrl,
        };

        const clamp01 = (v) => Math.max(0, Math.min(1, v));
        const easeOutCubic = (t) => 1 - Math.pow(1 - clamp01(t), 3);
        const springOut = (t) => {
            const x = clamp01(t);
            const c4 = (2 * Math.PI) / 3;
            return x === 0 ? 0 : x === 1 ? 1 : Math.pow(2, -10 * x) * Math.sin((x * 10 - 0.75) * c4) + 1;
        };

        const wrapLines = (ctx, text, maxW) => {
            const words = String(text || '').split(/\s+/);
            const lines = [];
            let cur = '';
            for (const word of words) {
                const test = cur ? `${cur} ${word}` : word;
                if (ctx.measureText(test).width > maxW && cur) {
                    lines.push(cur);
                    cur = word;
                } else {
                    cur = test;
                }
            }
            if (cur) lines.push(cur);
            return lines;
        };

        const renderFrame = (ms) => {
            const activeCanvas = document.getElementById('reelActiveCanvas');
            if (!activeCanvas) return;
            const ctx = activeCanvas.getContext('2d');
            if (!ctx) return;

            const isCinema = activeCanvas.classList.contains('fit-cinema');
            const targetW = isCinema ? 1280 : 720;
            const targetH = isCinema ? 720 : 1280;
            if (activeCanvas.width !== targetW || activeCanvas.height !== targetH) {
                activeCanvas.width = targetW;
                activeCanvas.height = targetH;
            }

            const w = activeCanvas.width;
            const h = activeCanvas.height;
            const isVertical = h > w;

            const current = timings.find(t => ms >= t.start && ms < t.end) || timings[timings.length - 1];
            if (!current) return;

            const s = current.scene;
            const localMs = ms - current.start;
            const accent = s.accent || '#38bdf8';

            // Rich deep navy/indigo stage backdrop
            const grad = ctx.createLinearGradient(0, 0, w, h);
            grad.addColorStop(0, '#0b1120');
            grad.addColorStop(0.55, '#17153b');
            grad.addColorStop(1, '#090d16');
            ctx.fillStyle = grad;
            ctx.fillRect(0, 0, w, h);

            const drift = Math.sin(ms * 0.0012) * 35;
            const g1 = ctx.createRadialGradient(w * 0.3 + drift, h * 0.28, 20, w * 0.3 + drift, h * 0.28, w * 0.6);
            g1.addColorStop(0, `${accent}42`);
            g1.addColorStop(1, 'transparent');
            ctx.fillStyle = g1;
            ctx.fillRect(0, 0, w, h);

            const nle = this._weeklyNleEngine;
            if (nle) {
                nle.renderAtmosphericOverlay(ctx, 'dust_motes', w, h, ms / 1000);
                nle._renderFeatheredLightGlow(ctx, 0, 0, w, h, 'amber', 0.28);
            }

            // Safe stage coordinates so top switcher, right action stack, and bottom caption card never obscure content
            const leftPad = isVertical ? 48 : 72;
            const rightReserve = isVertical ? 112 : 110;
            const topSafe = isVertical ? 150 : 76;
            const bottomReserve = isVertical ? 360 : 160;
            const stageW = w - leftPad - rightReserve;
            const stageCenterX = leftPad + stageW / 2;
            const stageCenterY = topSafe + (h - topSafe - bottomReserve) / 2;

            if (s.type === 'fun_fact_intro' || s.type === 'intro') {
                const pop = springOut(localMs / 850);
                const countTarget = Number(s.stat_value || 0);
                const countNow = Math.round(countTarget * easeOutCubic((localMs - 450) / 1200));
                ctx.save();
                ctx.translate(stageCenterX, stageCenterY);
                ctx.scale(0.88 + 0.12 * pop, 0.88 + 0.12 * pop);
                ctx.globalAlpha = clamp01(localMs / 350);
                ctx.textAlign = 'center';

                ctx.fillStyle = '#fcd34d';
                ctx.font = `700 ${isVertical ? 23 : 24}px system-ui, sans-serif`;
                ctx.fillText(s.badge || 'WEEKLY FAMILY FUN FACTS', 0, isVertical ? -195 : -130);

                ctx.fillStyle = '#ffffff';
                ctx.font = `800 ${isVertical ? 48 : 52}px system-ui, sans-serif`;
                const titleLines = wrapLines(ctx, s.title || 'Our Family Week in Numbers', stageW - 16);
                const titleLineH = isVertical ? 58 : 58;
                const titleStartY = isVertical ? -125 : -70;
                titleLines.slice(0, 3).forEach((ln, i) => ctx.fillText(ln, 0, titleStartY + i * titleLineH));

                if (countTarget > 0) {
                    ctx.fillStyle = '#38bdf8';
                    ctx.font = `800 ${isVertical ? 132 : 124}px system-ui, sans-serif`;
                    ctx.fillText(String(countNow), 0, isVertical ? 95 : 70);
                    ctx.fillStyle = '#e2e8f0';
                    ctx.font = `600 ${isVertical ? 28 : 28}px system-ui, sans-serif`;
                    const capLines = wrapLines(ctx, s.caption || '', stageW - 16);
                    capLines.slice(0, 3).forEach((ln, i) => ctx.fillText(ln, 0, (isVertical ? 160 : 125) + i * 38));
                } else {
                    ctx.fillStyle = '#cbd5e1';
                    ctx.font = `500 ${isVertical ? 30 : 30}px system-ui, sans-serif`;
                    const capLines = wrapLines(ctx, s.caption || s.subtitle || '', stageW - 16);
                    capLines.slice(0, 3).forEach((ln, i) => ctx.fillText(ln, 0, (isVertical ? 65 : 55) + i * 40));
                }
                ctx.restore();
            } else if (s.type === 'fun_fact_leaderboard') {
                ctx.save();
                ctx.globalAlpha = easeOutCubic(localMs / 500);
                ctx.textAlign = 'left';
                ctx.fillStyle = '#7dd3fc';
                ctx.font = `700 ${isVertical ? 23 : 24}px system-ui, sans-serif`;
                ctx.fillText(s.badge || 'FUN FACT #1', leftPad, topSafe + 24);

                ctx.fillStyle = '#ffffff';
                ctx.font = `800 ${isVertical ? 40 : 42}px system-ui, sans-serif`;
                const lines = wrapLines(ctx, s.title || '', stageW);
                const titleLineH = 50;
                lines.slice(0, 2).forEach((ln, i) => ctx.fillText(ln, leftPad, topSafe + 80 + i * titleLineH));

                ctx.fillStyle = '#cbd5e1';
                ctx.font = `400 ${isVertical ? 25 : 26}px system-ui, sans-serif`;
                const subLines = wrapLines(ctx, s.subtitle || '', stageW);
                const subStartY = topSafe + 80 + Math.min(2, lines.length) * titleLineH + 6;
                subLines.slice(0, 2).forEach((ln, i) => ctx.fillText(ln, leftPad, subStartY + i * 34));

                const lb = Array.isArray(s.leaderboard) ? s.leaderboard : [];
                const maxPosts = Math.max(1, ...lb.map(b => Number(b.posts || 1)));
                const subEndY = subStartY + Math.min(2, subLines.length) * 34;
                const startY = isVertical ? Math.max(topSafe + 230, subEndY + 42) : Math.max(topSafe + 170, subEndY + 26);
                const rowStep = isVertical ? 148 : 96;
                const barH = isVertical ? 58 : 48;
                const colors = ['#f59e0b', '#38bdf8', '#a78bfa'];
                lb.slice(0, 3).forEach((b, idx) => {
                    const y = startY + idx * rowStep;
                    const prog = springOut((localMs - 250 - idx * 160) / 800);
                    const barAreaW = isVertical ? stageW : (stageW - 260);
                    const barX = isVertical ? leftPad : (leftPad + 250);
                    const barY = isVertical ? (y + 30) : y;
                    const targetW = Math.max(48, (Number(b.posts || 0) / maxPosts) * barAreaW * prog);

                    ctx.fillStyle = '#f8fafc';
                    ctx.font = `600 ${isVertical ? 28 : 26}px system-ui, sans-serif`;
                    ctx.fillText(String(b.name || 'Member'), leftPad, y + (isVertical ? 14 : 34));

                    ctx.fillStyle = 'rgba(255,255,255,0.1)';
                    ctx.beginPath();
                    ctx.roundRect(barX, barY, barAreaW, barH, 12);
                    ctx.fill();

                    ctx.fillStyle = colors[idx % colors.length];
                    ctx.beginPath();
                    ctx.roundRect(barX, barY, targetW, barH, 12);
                    ctx.fill();

                    ctx.fillStyle = '#ffffff';
                    ctx.font = `700 ${isVertical ? 24 : 22}px system-ui, sans-serif`;
                    ctx.fillText(`${b.posts || 0} ${Number(b.posts) === 1 ? 'post' : 'posts'}`, barX + 16, barY + (isVertical ? 38 : 32));
                });
                ctx.restore();
            } else if (s.type === 'fun_fact_golden_hour') {
                ctx.save();
                ctx.globalAlpha = easeOutCubic(localMs / 500);
                ctx.textAlign = 'left';
                ctx.fillStyle = '#fcd34d';
                ctx.font = `700 ${isVertical ? 23 : 24}px system-ui, sans-serif`;
                ctx.fillText(s.badge || 'FUN FACT #2', leftPad, topSafe + 24);

                ctx.fillStyle = '#ffffff';
                ctx.font = `800 ${isVertical ? 40 : 42}px system-ui, sans-serif`;
                const lines = wrapLines(ctx, s.title || '', stageW);
                const titleLineH = 50;
                lines.slice(0, 2).forEach((ln, i) => ctx.fillText(ln, leftPad, topSafe + 80 + i * titleLineH));

                ctx.fillStyle = '#cbd5e1';
                ctx.font = `400 ${isVertical ? 25 : 26}px system-ui, sans-serif`;
                const subLines = wrapLines(ctx, s.subtitle || '', stageW);
                const subStartY = topSafe + 80 + Math.min(2, lines.length) * titleLineH + 6;
                subLines.slice(0, 2).forEach((ln, i) => ctx.fillText(ln, leftPad, subStartY + i * 34));

                const daily = s.daily_counts || { Mon: 1, Tue: 1, Wed: 2, Thu: 2, Fri: 3, Sat: 2, Sun: 4 };
                const keys = Object.keys(daily);
                const maxV = Math.max(1, ...Object.values(daily).map(Number));
                const baseY = h - bottomReserve - (isVertical ? 40 : 30);
                const maxH = isVertical ? 310 : 180;
                const colW = stageW / keys.length;
                const goldenShort = String(s.golden_day || 'Sunday').slice(0, 3);

                keys.forEach((day, idx) => {
                    const val = Number(daily[day] || 0);
                    const p = springOut((localMs - 220 - idx * 75) / 780);
                    const bh = Math.max(18, (val / maxV) * maxH * p);
                    const x = leftPad + idx * colW + 6;
                    const bw = Math.max(24, colW - 12);
                    const isPeak = day === goldenShort;

                    ctx.fillStyle = isPeak ? '#f59e0b' : 'rgba(148, 163, 184, 0.35)';
                    ctx.beginPath();
                    ctx.roundRect(x, baseY - bh, bw, bh, 10);
                    ctx.fill();

                    if (isPeak && p > 0.6) {
                        ctx.fillStyle = '#fcd34d';
                        ctx.font = `700 ${isVertical ? 19 : 20}px system-ui, sans-serif`;
                        ctx.textAlign = 'center';
                        ctx.fillText('★ PEAK', x + bw / 2, baseY - bh - 12);
                    }
                    ctx.fillStyle = isPeak ? '#ffffff' : '#94a3b8';
                    ctx.font = isPeak ? `700 ${isVertical ? 22 : 22}px system-ui, sans-serif` : `500 ${isVertical ? 20 : 20}px system-ui, sans-serif`;
                    ctx.textAlign = 'center';
                    ctx.fillText(day, x + bw / 2, baseY + 32);
                });
                ctx.restore();
            } else if (s.type === 'fun_fact_most_loved') {
                const cardPop = springOut((localMs - 180) / 780);
                ctx.save();
                ctx.globalAlpha = easeOutCubic(localMs / 500);
                ctx.textAlign = 'left';
                ctx.fillStyle = '#fda4af';
                ctx.font = `700 ${isVertical ? 23 : 24}px system-ui, sans-serif`;
                ctx.fillText(s.badge || 'FUN FACT #3', leftPad, topSafe + 24);

                ctx.fillStyle = '#ffffff';
                ctx.font = `800 ${isVertical ? 40 : 42}px system-ui, sans-serif`;
                const tLines = wrapLines(ctx, s.title || '', stageW);
                tLines.slice(0, 2).forEach((ln, i) => ctx.fillText(ln, leftPad, topSafe + 80 + i * 50));

                ctx.save();
                const cardCenterY = isVertical ? (topSafe + 420) : (stageCenterY + 55);
                ctx.translate(stageCenterX, cardCenterY);
                ctx.scale(0.92 + 0.08 * cardPop, 0.92 + 0.08 * cardPop);
                const cw = stageW;
                const ch = isVertical ? 380 : 240;
                ctx.fillStyle = 'rgba(255,255,255,0.09)';
                ctx.strokeStyle = 'rgba(255,255,255,0.24)';
                ctx.lineWidth = 2;
                ctx.beginPath();
                ctx.roundRect(-cw / 2, -ch / 2, cw, ch, 22);
                ctx.fill();
                ctx.stroke();

                ctx.fillStyle = '#fcd34d';
                ctx.font = `700 ${isVertical ? 20 : 20}px system-ui, sans-serif`;
                ctx.fillText(`MOST CELEBRATED POST  •  ${String(s.quote_author || 'Family').toUpperCase()}`, -cw / 2 + 28, -ch / 2 + 46);

                ctx.fillStyle = '#ffffff';
                ctx.font = `600 ${isVertical ? 30 : 30}px system-ui, sans-serif`;
                const qLines = wrapLines(ctx, `“${s.quote_text || ''}”`, cw - 56);
                const maxQuoteLines = isVertical ? 4 : 3;
                qLines.slice(0, maxQuoteLines).forEach((ln, i) => ctx.fillText(ln, -cw / 2 + 28, -ch / 2 + 100 + i * 42));

                ctx.fillStyle = '#fda4af';
                ctx.font = `700 ${isVertical ? 23 : 23}px system-ui, sans-serif`;
                ctx.fillText(`❤️ ${s.quote_likes || 0} reactions   •   💬 ${s.quote_comments || 0} replies`, -cw / 2 + 28, ch / 2 - 32);
                ctx.restore();
                ctx.restore();
            } else if (s.type === 'photo' || s.type === 'sanctuary' || s.type === 'milestone') {
                const url = safeMediaUrl(s.image_url) || safeMediaUrl(thumbUrl);
                const img = url ? this.weeklyImageCache[url] : null;
                const zoom = 1 + 0.08 * (localMs / current.dur);
                if (img && img.complete && img.naturalWidth > 0) {
                    const scale = Math.max(w / img.naturalWidth, h / img.naturalHeight) * zoom;
                    const dw = img.naturalWidth * scale;
                    const dh = img.naturalHeight * scale;
                    ctx.drawImage(img, (w - dw) / 2, (h - dh) / 2, dw, dh);
                }
                const shade = ctx.createLinearGradient(0, h * 0.35, 0, h);
                shade.addColorStop(0, 'rgba(0,0,0,0.12)');
                shade.addColorStop(1, 'rgba(0,0,0,0.88)');
                ctx.fillStyle = shade;
                ctx.fillRect(0, 0, w, h);

                ctx.save();
                ctx.globalAlpha = easeOutCubic(localMs / 500);
                ctx.textAlign = 'left';
                const textBaseY = h - bottomReserve - 36;
                if (s.author) {
                    ctx.fillStyle = '#fcd34d';
                    ctx.font = `700 ${isVertical ? 22 : 22}px system-ui, sans-serif`;
                    ctx.fillText(`SHARED BY ${String(s.author).toUpperCase()}`, leftPad, textBaseY - 90);
                }
                ctx.fillStyle = '#ffffff';
                ctx.font = `700 ${isVertical ? 34 : 34}px system-ui, sans-serif`;
                const cLines = wrapLines(ctx, s.caption || s.title || caption, stageW);
                cLines.slice(0, 2).forEach((ln, i) => ctx.fillText(ln, leftPad, textBaseY - 42 + i * 42));
                ctx.restore();
            } else if (s.type === 'time_warp_comparison') {
                const beforeUrl = safeMediaUrl(s.before_url) || safeMediaUrl(thumbUrl);
                const afterUrl = safeMediaUrl(s.after_url) || safeMediaUrl(thumbUrl);
                const bImg = beforeUrl ? this.weeklyImageCache[beforeUrl] : null;
                const aImg = afterUrl ? this.weeklyImageCache[afterUrl] : null;

                // Continuous 60fps Time-Warp oscillation (Then <-> Now) across a 3.6s cycle
                const cyclePeriod = 3600;
                const cyclePhase = (localMs % cyclePeriod) / cyclePeriod;
                // Smooth cosine wave: 0 (100% Then) -> 1 (100% Now) -> 0 (100% Then)
                const warpRatio = (1 - Math.cos(cyclePhase * 2 * Math.PI)) / 2;
                // Alternate between Split-Curtain Wipe (cycle 0) and Morph Cross-Dissolve (cycle 1)
                const cycleIndex = Math.floor(localMs / cyclePeriod);
                const isMorphPhase = (cycleIndex % 2 === 1);
                const kenBurnsZoom = 1 + 0.045 * Math.sin(localMs * 0.0012);

                const drawCoverImage = (imgObj, extraScale = 1) => {
                    if (!imgObj || !imgObj.complete || imgObj.naturalWidth <= 0) return false;
                    const scale = Math.max(w / imgObj.naturalWidth, h / imgObj.naturalHeight) * kenBurnsZoom * extraScale;
                    const dw = imgObj.naturalWidth * scale;
                    const dh = imgObj.naturalHeight * scale;
                    ctx.drawImage(imgObj, (w - dw) / 2, (h - dh) / 2, dw, dh);
                    return true;
                };

                // 1. Base Layer: "Now" photo
                drawCoverImage(aImg, isMorphPhase ? (1 + warpRatio * 0.035) : 1);

                // 2. Top Layer: "Then" photo (Split-Curtain Wipe OR Living Morph Dissolve)
                ctx.save();
                if (isMorphPhase) {
                    ctx.globalAlpha = Math.max(0, Math.min(1, 1 - warpRatio));
                    drawCoverImage(bImg, 1);
                } else {
                    const splitX = Math.round(w * (1 - warpRatio));
                    ctx.beginPath();
                    ctx.rect(0, 0, splitX, h);
                    ctx.clip();
                    drawCoverImage(bImg, 1);
                    ctx.restore();

                    // Luminous Golden Time-Warp Curtain Beam & Center Medallion
                    ctx.save();
                    const beamGrad = ctx.createLinearGradient(splitX - 18, 0, splitX + 18, 0);
                    beamGrad.addColorStop(0, 'rgba(251, 191, 36, 0)');
                    beamGrad.addColorStop(0.5, 'rgba(253, 224, 71, 0.92)');
                    beamGrad.addColorStop(1, 'rgba(251, 191, 36, 0)');
                    ctx.fillStyle = beamGrad;
                    ctx.fillRect(splitX - 18, 0, 36, h);

                    ctx.strokeStyle = '#ffffff';
                    ctx.lineWidth = 3;
                    ctx.beginPath();
                    ctx.moveTo(splitX, 0);
                    ctx.lineTo(splitX, h);
                    ctx.stroke();

                    // Handle Pill at stageCenterY
                    const handleY = stageCenterY;
                    ctx.fillStyle = 'rgba(15, 23, 42, 0.88)';
                    ctx.strokeStyle = '#fcd34d';
                    ctx.lineWidth = 2.5;
                    ctx.beginPath();
                    ctx.arc(splitX, handleY, 26, 0, Math.PI * 2);
                    ctx.fill();
                    ctx.stroke();

                    ctx.fillStyle = '#fcd34d';
                    ctx.font = '800 20px system-ui, sans-serif';
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'middle';
                    ctx.fillText('⇄', splitX, handleY);
                }
                ctx.restore();

                // 3. Top & Bottom Cinematic Legibility Gradients
                const topShade = ctx.createLinearGradient(0, 0, 0, topSafe + 110);
                topShade.addColorStop(0, 'rgba(9, 13, 22, 0.78)');
                topShade.addColorStop(1, 'rgba(9, 13, 22, 0)');
                ctx.fillStyle = topShade;
                ctx.fillRect(0, 0, w, topSafe + 110);

                const botShade = ctx.createLinearGradient(0, h * 0.55, 0, h);
                botShade.addColorStop(0, 'rgba(9, 13, 22, 0)');
                botShade.addColorStop(1, 'rgba(9, 13, 22, 0.88)');
                ctx.fillStyle = botShade;
                ctx.fillRect(0, h * 0.55, w, h * 0.45);

                // 4. "THEN" & "NOW" Glass Badges + Golden Time-Bridge Delta Pill
                ctx.save();
                const pillY = topSafe + 14;
                const bLabel = String(s.before_label || 'Then').slice(0, 22);
                const aLabel = String(s.after_label || 'Now').slice(0, 22);
                const deltaBadge = String(s.delta_badge || '⏳ TIME-WARP').slice(0, 28);

                ctx.font = `700 ${isVertical ? 20 : 19}px system-ui, sans-serif`;
                const bPad = 24;
                const bW = Math.max(92, ctx.measureText(bLabel).width + bPad * 2);
                const aW = Math.max(92, ctx.measureText(aLabel).width + bPad * 2);

                // Left "Then" Pill
                ctx.fillStyle = 'rgba(15, 23, 42, 0.82)';
                ctx.strokeStyle = 'rgba(255, 255, 255, 0.28)';
                ctx.lineWidth = 1.5;
                ctx.beginPath();
                ctx.roundRect(leftPad, pillY, bW, 42, 21);
                ctx.fill();
                ctx.stroke();
                ctx.fillStyle = '#ffffff';
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillText(bLabel, leftPad + bW / 2, pillY + 21);

                // Right "Now" Pill
                const rightEdge = w - rightReserve;
                ctx.fillStyle = 'rgba(163, 22, 33, 0.88)';
                ctx.strokeStyle = 'rgba(252, 231, 154, 0.45)';
                ctx.beginPath();
                ctx.roundRect(rightEdge - aW, pillY, aW, 42, 21);
                ctx.fill();
                ctx.stroke();
                ctx.fillStyle = '#ffffff';
                ctx.fillText(aLabel, rightEdge - aW / 2, pillY + 21);

                // Center Golden Time-Warp Delta Crown Pill
                const modeSub = isMorphPhase ? '✨ TIME-WARP MORPH' : '⏳ TIME-WARP WIPE';
                const crownText = `${deltaBadge}  •  ${modeSub}`;
                ctx.font = `800 ${isVertical ? 18 : 18}px system-ui, sans-serif`;
                const cW = Math.min(stageW, Math.max(210, ctx.measureText(crownText).width + 36));
                const cX = stageCenterX - cW / 2;
                const cY = pillY + 54;
                ctx.fillStyle = 'rgba(15, 23, 42, 0.86)';
                ctx.strokeStyle = 'rgba(252, 211, 77, 0.75)';
                ctx.lineWidth = 1.8;
                ctx.beginPath();
                ctx.roundRect(cX, cY, cW, 38, 19);
                ctx.fill();
                ctx.stroke();
                ctx.fillStyle = '#fde68a';
                ctx.fillText(crownText, stageCenterX, cY + 19);
                ctx.restore();
            } else {
                const pop = springOut(localMs / 800);
                ctx.save();
                ctx.translate(stageCenterX, stageCenterY);
                ctx.scale(0.9 + 0.1 * pop, 0.9 + 0.1 * pop);
                ctx.globalAlpha = clamp01(localMs / 400);
                ctx.textAlign = 'center';
                ctx.fillStyle = '#fcd34d';
                ctx.font = `700 ${isVertical ? 23 : 24}px system-ui, sans-serif`;
                ctx.fillText(s.badge || 'FAMILY CIRCLE HIGHLIGHTS', 0, -105);
                ctx.fillStyle = '#ffffff';
                ctx.font = `800 ${isVertical ? 48 : 50}px system-ui, sans-serif`;
                const oLines = wrapLines(ctx, s.title || 'One Family. Endless Love.', stageW);
                oLines.slice(0, 2).forEach((ln, i) => ctx.fillText(ln, 0, -35 + i * 58));
                ctx.fillStyle = '#cbd5e1';
                ctx.font = `400 ${isVertical ? 27 : 28}px system-ui, sans-serif`;
                const sLines = wrapLines(ctx, s.subtitle || '', stageW);
                sLines.slice(0, 2).forEach((ln, i) => ctx.fillText(ln, 0, (oLines.length > 1 ? 75 : 35) + i * 38));
                ctx.restore();
            }

            // SovereignNleEngine cinema post-processing (vignette + subtle film grain)
            if (nle) {
                nle._renderVignettePass(ctx, w, h, 0.28);
                nle._renderFilmGrainPass(ctx, 0, 0, w, h, 0.04, ms / 1000);
            }

            // Sync progress bars
            const pct = Math.min(100, Math.max(0, (ms / totalMs) * 100));
            const progressFill = document.getElementById('reelProgressFill');
            if (progressFill) progressFill.style.width = `${pct}%`;
            const activeSegment = document.getElementById(`segmentFill_${segActiveIdx}`);
            if (activeSegment) activeSegment.style.width = `${pct}%`;
        };

        this.renderWeeklyCanvasFrame = renderFrame;
        renderFrame(0);

        const step = (ts) => {
            const st = this.weeklyCanvasState;
            if (!st || !document.getElementById('reelActiveCanvas')) return;
            if (st.lastFrameTs === null) st.lastFrameTs = ts;
            const dt = Math.min(100, ts - st.lastFrameTs);
            st.lastFrameTs = ts;

            if (st.isPlaying) {
                st.elapsedMs += dt;
                if (st.elapsedMs >= st.totalMs) {
                    if (!st.autoAdvanced && this.currentIndex < this.reels.length - 1) {
                        st.autoAdvanced = true;
                        this.nextReel();
                        return;
                    }
                    st.elapsedMs = st.elapsedMs % st.totalMs;
                }
                renderFrame(st.elapsedMs);
            }
            this.weeklyCanvasRaf = requestAnimationFrame(step);
        };
        this.weeklyCanvasRaf = requestAnimationFrame(step);

        // Wire scrubber seek, tap navigation & double-tap heart on canvas
        const progressTrack = document.getElementById('reelProgressTrack');
        if (progressTrack) {
            progressTrack.addEventListener('click', (e) => {
                e.stopPropagation();
                if (!this.weeklyCanvasState) return;
                const rect = progressTrack.getBoundingClientRect();
                const ratio = Math.min(1, Math.max(0, (e.clientX - rect.left) / rect.width));
                this.weeklyCanvasState.elapsedMs = ratio * this.weeklyCanvasState.totalMs;
                renderFrame(this.weeklyCanvasState.elapsedMs);
            });
        }

        canvas.addEventListener('click', (e) => {
            const rect = canvas.getBoundingClientRect();
            const clickX = e.clientX - rect.left;
            const width = rect.width;
            const st = this.weeklyCanvasState;
            if (!st) return;

            if (clickX < width * 0.22) {
                const curIdx = st.timings.findIndex(t => st.elapsedMs >= t.start && st.elapsedMs < t.end);
                if (curIdx > 0) {
                    st.elapsedMs = st.timings[curIdx - 1].start + 10;
                    renderFrame(st.elapsedMs);
                } else {
                    this.prevReel();
                }
            } else if (clickX > width * 0.78) {
                const curIdx = st.timings.findIndex(t => st.elapsedMs >= t.start && st.elapsedMs < t.end);
                if (curIdx >= 0 && curIdx < st.timings.length - 1) {
                    st.elapsedMs = st.timings[curIdx + 1].start + 10;
                    renderFrame(st.elapsedMs);
                } else {
                    this.nextReel();
                }
            } else {
                this.togglePlayPause();
            }
        });

        canvas.addEventListener('dblclick', (e) => {
            if (this.viewport) {
                const rect = this.viewport.getBoundingClientRect();
                this.spawnDoubleTapHeart(e.clientX - rect.left, e.clientY - rect.top);
            } else {
                this.spawnFloatingEmoji('❤️');
            }
            this.toggleLike('like');
        });

        let lastTap = 0;
        canvas.addEventListener('touchend', (e) => {
            const currentTime = new Date().getTime();
            const tapLength = currentTime - lastTap;
            if (tapLength < 300 && tapLength > 0) {
                const touch = e.changedTouches && e.changedTouches[0];
                if (touch && this.viewport) {
                    const rect = this.viewport.getBoundingClientRect();
                    this.spawnDoubleTapHeart(touch.clientX - rect.left, touch.clientY - rect.top);
                } else {
                    this.spawnFloatingEmoji('❤️');
                }
                this.toggleLike('like');
                e.preventDefault();
            }
            lastTap = currentTime;
        });
    }

    renderCurrentReel() {
        this.stopWeeklyCanvasLoop();
        const reel = this.reels[this.currentIndex];
        if (!reel || !this.viewport) return;

        // Close comments drawer when switching
        if (this.isCommentsOpen) this.toggleComments(false);

        // Update URL query param silently so sharing/refreshing preserves active reel
        try {
            const url = new URL(window.location.href);
            url.searchParams.set('id', String(reel.id));
            window.history.replaceState({}, '', url.toString());
        } catch (_) {}

        // All reel.* string fields are user-authored — escape before innerHTML (SEC-2).
        const fullName = esc(`${reel.firstName || 'Family'} ${reel.lastName || 'Member'}`.trim());
        const rawAvatar = reel.profilePics ? (reel.profilePics.startsWith('/') ? reel.profilePics : `/resources/images/profile/${reel.profilePics}`) : '/resources/images/profile/avatarM.png';
        const avatarUrl = esc(rawAvatar);
        const rawThumb = reel.thumbnail_url ? String(reel.thumbnail_url) : rawAvatar;
        const ambientThumbUrl = esc(rawThumb);
        const userReaction = reel.user_reaction || '';
        const isLiked = !!userReaction;
        const normalizedReelReaction = (userReaction === 'bless' || userReaction === 'proud') ? 'celebrate' : userReaction;
        const activeLikeContent = isLiked
            ? `<span class="d-inline-flex align-items-center justify-content-center heirloom-active-icon">${getHeirloomGlassSvg(normalizedReelReaction, 26)}</span>`
            : '<i class="bi bi-heart"></i>';
        const reelPickerItems = ['love', 'like', 'haha', 'shock', 'sad', 'celebrate'].map(type => {
            const meta = HEIRLOOM_REACTIONS[type] || HEIRLOOM_REACTIONS.love;
            return `<button type="button" class="reel-reaction-emoji-btn heirloom-reaction-btn ${normalizedReelReaction === type ? 'active' : ''}" data-reaction="${type}" title="${esc(meta.label)}" aria-label="${esc(meta.label)}" style="--heirloom-glow:${meta.glow};">
                <span class="d-inline-flex align-items-center justify-content-center">${getHeirloomGlassSvg(type, 30)}</span>
                <span class="heirloom-tooltip-pill">${esc(meta.label)}</span>
            </button>`;
        }).join('');
        const categoryLabel = esc(reel.category ? `#${String(reel.category).replace(/_/g, ' ').toUpperCase()}` : '#FAMILY');
        const mediaHtml = this.getMediaEmbed(reel.video_url, reel.aspect_ratio || '9:16', reel);
        const isOwner = this.currentUserId && String(reel.user_id) === String(this.currentUserId);
        const totalReels = this.reels.length;

        // Author grouping for Instagram-style multi-segment progress & consecutive moments
        const currentAuthorId = String(reel.user_id || '');
        const authorReels = this.reels.filter(r => String(r.user_id || '') === currentAuthorId);
        const currentAuthorIndex = Math.max(0, authorReels.findIndex(r => String(r.id) === String(reel.id)));
        const authorReelsCount = authorReels.length;
        const posLabel = authorReelsCount > 1 
            ? `${currentAuthorIndex + 1} of ${authorReelsCount} moments`
            : `${this.currentIndex + 1} / ${totalReels}`;

        const segList = authorReelsCount > 1 ? authorReels : [reel];
        const segActiveIdx = authorReelsCount > 1 ? currentAuthorIndex : 0;
        const segmentsHtml = `
            <div class="reel-progress-segments-container" id="reelProgressSegments" aria-label="Moments progress">
                ${segList.map((_, idx) => {
                    let fillClass = '';
                    if (idx < segActiveIdx) fillClass = 'is-past';
                    else if (idx > segActiveIdx) fillClass = 'is-future';
                    return `
                    <div class="reel-progress-segment-track" data-segment-idx="${idx}">
                        <div class="reel-progress-segment-fill ${fillClass}" id="segmentFill_${idx}"></div>
                    </div>`;
                }).join('')}
            </div>`;

        const activeScope = this.activeFeedScope || 'family';
        const timeAgoStr = reel.created_at ? format(reel.created_at) : 'Recent';
        const relationSubtitle = esc(reel.relationship_label || 'Family relative');

        this.viewport.innerHTML = `
        <div class="reel-card-container" id="activeReelCard">
            <!-- Top Multi-Segment Progress Bars -->
            ${segmentsHtml}

            <!-- Ambient Blurred Backdrop for Cinema Mode (Landscape 16:9 Videos) -->
            <div class="reel-ambient-backdrop" id="reelAmbientBackdrop" style="background-image: url('${ambientThumbUrl}');"></div>

            <!-- Video / Iframe Embed Media -->
            ${mediaHtml}

            <!-- Gradient Overlay -->
            <div class="reel-overlay"></div>

            <!-- Center Feedback Icon -->
            <div class="reel-center-feedback" id="reelCenterFeedback">
                <i class="bi bi-play-fill"></i>
            </div>

            <!-- Manual Previous / Next Reel Navigation -->
            <div class="reel-nav-stack" role="group" aria-label="Reel navigation">
                <button type="button" class="reel-nav-btn" id="btnReelPrev" title="Previous reel (↑)" aria-label="Previous reel" ${this.currentIndex <= 0 ? 'disabled' : ''}>
                    <i class="bi bi-chevron-up"></i>
                </button>
                <button type="button" class="reel-nav-btn" id="btnReelNext" title="Next reel (↓)" aria-label="Next reel" ${this.currentIndex >= this.reels.length - 1 ? 'disabled' : ''}>
                    <i class="bi bi-chevron-down"></i>
                </button>
            </div>

            <!-- Top Header Controls (Artboard 8: Centered Feed Switcher + Mute Circle) -->
            <div class="reel-top-controls">
                <a href="/profilePage" class="reel-top-circle-btn d-none d-md-inline-flex" title="Back to Home">
                    <i class="bi bi-chevron-left"></i>
                </a>
                <span class="d-md-none" style="width: 40px;"></span>

                <div class="reel-feed-switcher-pill" id="reelsFeedSwitcher" role="tablist" aria-label="Reels feed filter">
                    <button type="button" class="reel-feed-switch-btn ${activeScope === 'family' ? 'active' : ''}" data-reel-scope="family" role="tab" aria-selected="${activeScope === 'family' ? 'true' : 'false'}">Family</button>
                    <button type="button" class="reel-feed-switch-btn ${activeScope === 'week' ? 'active' : ''}" data-reel-scope="week" role="tab" aria-selected="${activeScope === 'week' ? 'true' : 'false'}">This week</button>
                    <button type="button" class="reel-feed-switch-btn ${activeScope === 'mine' ? 'active' : ''}" data-reel-scope="mine" role="tab" aria-selected="${activeScope === 'mine' ? 'true' : 'false'}">Mine</button>
                </div>

                <div class="d-flex align-items-center gap-1">
                    <button type="button" class="reel-top-circle-btn" id="btnToggleMute" title="Mute / Unmute (M)">
                        <i class="bi ${this.isMuted ? 'bi-volume-mute' : 'bi-volume-up'}"></i>
                    </button>
                </div>
            </div>

            <!-- Floating Action Stack (Right Rail — Artboard 8: Crimson Heart, Comment, Lock Whisper, Share, More) -->
            <div class="reel-action-stack">
                <!-- Like & Celebratory Reaction Picker (Crimson Circle Button) -->
                <div class="d-flex flex-column align-items-center position-relative" id="reelReactionWrapper">
                    <div class="reel-reaction-picker heirloom-glass-dock" id="reelReactionPicker">
                        ${reelPickerItems}
                    </div>
                    <button class="reel-action-btn reel-action-btn--crimson ${isLiked ? 'liked' : ''}" id="btnReelLike" title="Tap to React • Hover or Hold for Living Heirloom Glass Reactions">
                        ${isLiked ? activeLikeContent : '<i class="bi bi-heart-fill"></i>'}
                    </button>
                    <span class="reel-action-count" id="reelLikeCount">${reel.likes_count || 0}</span>
                </div>

                <!-- Comment Drawer Button -->
                <div class="d-flex flex-column align-items-center">
                    <button class="reel-action-btn" id="btnReelComments" title="Family Comments">
                        <i class="bi bi-chat"></i>
                    </button>
                    <span class="reel-action-count" id="reelCommentCount">${reel.comments_count || 0}</span>
                </div>

                <!-- Private FamChat Button (Artboard 8: Lock icon + FamChat label) -->
                <div class="d-flex flex-column align-items-center">
                    <a href="/kin-whispers?recipient_id=${encodeURIComponent(String(reel.user_id || ''))}" class="reel-action-btn" id="btnReelWhisper" title="Send a private FamChat message to ${fullName}" style="text-decoration:none;">
                        <i class="bi bi-lock"></i>
                    </a>
                    <span class="reel-action-count">FamChat</span>
                </div>

                <!-- Share Link -->
                <div class="d-flex flex-column align-items-center">
                    <button class="reel-action-btn" id="btnReelShare" title="Share Reel">
                        <i class="bi bi-share"></i>
                    </button>
                    <span class="reel-action-count">Share</span>
                </div>

                <!-- Reel Views Counter (Always visible in action rail) -->
                <div class="d-flex flex-column align-items-center" title="Family views">
                    <span class="reel-action-btn d-inline-flex align-items-center justify-content-center" aria-hidden="true" style="pointer-events:none;">
                        <i class="bi bi-eye"></i>
                    </span>
                    <span class="reel-action-count" id="reelActionViewCount">${reel.views_count || 0}</span>
                </div>

                <!-- More Options Popover Trigger (...) -->
                <div class="d-flex flex-column align-items-center position-relative">
                    <button type="button" class="reel-action-btn" id="btnReelMore" title="More Reel Options (${posLabel})">
                        <i class="bi bi-three-dots"></i>
                    </button>
                    <div class="reel-more-popover d-none" id="reelMorePopover">
                        <button type="button" class="reel-more-item" id="btnToggleFitMode">
                            <i class="bi bi-aspect-ratio"></i> <span>Cinema / 9:16 Fit</span>
                        </button>
                        <a href="/organogram/${esc(String(reel.user_id || ''))}" class="reel-more-item" style="text-decoration:none;">
                            <i class="bi bi-diagram-3"></i> <span>Show in family tree</span>
                        </a>
                        <button type="button" class="reel-more-item" data-bs-toggle="modal" data-bs-target="#createReelModal">
                            <i class="bi bi-plus-circle"></i> <span>Create a reel</span>
                        </button>
                        ${isOwner ? `
                        <button type="button" class="reel-more-item text-danger" id="btnDeleteReel">
                            <i class="bi bi-trash3"></i> <span>Delete your reel</span>
                        </button>
                        ` : ''}
                    </div>
                </div>
            </div>

            <!-- Bottom-Left Translucent Caption Card (Artboard 8) -->
            <div class="reel-bottom-meta">
                ${reel.chrono_sync_cluster_id ? `
                <div class="reel-chrono-sync-badge-container mb-2">
                    <button type="button" class="btn btn-sm btn-dark bg-opacity-75 text-white border border-light border-opacity-25 rounded-pill px-2.5 py-1 d-inline-flex align-items-center gap-1.5 shadow-sm" id="btnToggleChronoSync" title="Switch Multi-Angle Family Perspectives">
                        <i class="bi bi-camera-reels"></i>
                        <span class="fw-bold text-truncate" style="max-width: 135px;">${esc(reel.chrono_sync_label || 'Perspective')}</span>
                        <span class="badge bg-light text-dark rounded-pill px-1.5" style="font-size: 0.65rem;">Multi-Angle</span>
                        <i class="bi bi-chevron-down ms-0.5" style="font-size: 0.65rem;"></i>
                    </button>
                    <div class="reel-chrono-sync-dropdown d-none position-absolute bottom-100 start-0 mb-1 p-2 shadow-lg" id="reelChronoSyncDropdown" style="min-width: 220px; z-index: 25;">
                        <div class="text-white-50 small fw-bold px-1 mb-1" style="font-size: 0.68rem; text-transform: uppercase;">
                            <i class="bi bi-camera-video me-1"></i> Family Event Angles
                        </div>
                        <div class="d-flex flex-column gap-1" id="reelChronoSyncList">
                            <div class="text-center py-2"><div class="spinner-border spinner-border-sm text-light" role="status"></div></div>
                        </div>
                    </div>
                </div>
                ` : ''}

                <div class="reel-caption-card">
                    <div class="reel-author-row">
                        <img src="${avatarUrl}" alt="${fullName}" class="reel-author-avatar" onerror="this.src='/resources/images/profile/avatarM.png'">
                        <div class="min-w-0">
                            <div class="reel-author-name text-truncate">${fullName}</div>
                            <div class="reel-author-sub">${relationSubtitle} · ${esc(timeAgoStr)}</div>
                        </div>
                    </div>

                    ${reel.caption ? `<div class="reel-caption-text">${this.formatReelRichText(reel.caption)}</div>` : ''}

                    <div class="d-flex align-items-center gap-1.5 flex-wrap mt-2">
                        <button type="button" class="reel-tag-pill btn-use-sound border-0"
                                data-sound-title="${esc(reel.music_title || 'Original Family Audio')}"
                                data-sound-url="${esc(reel.audio_url || reel.video_url || '')}"
                                data-creator-name="${fullName}"
                                title="Create a Reel using this soundtrack">
                            <i class="bi bi-music-note-beamed"></i>
                            <span class="text-truncate" style="max-width: 145px;">${esc(reel.music_title || `Original audio · ${reel.firstName || 'Family'}`)}</span>
                        </button>
                        <span class="reel-tag-pill">
                            <i class="bi bi-geo-alt"></i> ${categoryLabel.replace(/^#/, '')}
                        </span>
                        <span class="reel-tag-pill" id="reelViewsPill" title="Family views">
                            <i class="bi bi-eye me-1"></i><span id="reelViewCount">${reel.views_count || 0}</span> views
                        </span>
                    </div>
                </div>
            </div>

            <!-- Interactive Video Progress Scrubber -->
            <div class="reel-progress-track" id="reelProgressTrack" title="Click to seek">
                <div class="reel-progress-fill" id="reelProgressFill"></div>
            </div>
        </div>
        `;

        // Record view count once per session for this reel
        this.recordViewCount(reel.id);

        // Auxiliary Audio Engine for Dual-Track Soundtrack Playback
        if (!this.auxAudio) {
            this.auxAudio = document.createElement('audio');
            this.auxAudio.id = 'reelAuxAudio';
            this.auxAudio.preload = 'auto';
            document.body.appendChild(this.auxAudio);
        }

        const audioUrl = reel.audio_url || null;
        const videoVolumeRatio = (typeof reel.video_volume !== 'undefined' ? Number(reel.video_volume) : 100) / 100;
        const musicVolumeRatio = (typeof reel.music_volume !== 'undefined' ? Number(reel.music_volume) : 40) / 100;
        const audioStartOffset = parseFloat(reel.audio_start_sec) || 0.0;

        if (audioUrl) {
            this.auxAudio.src = audioUrl;
            this.auxAudio.muted = this.isMuted;
            this.auxAudio.volume = Math.max(0, Math.min(1, musicVolumeRatio));
            try {
                this.auxAudio.currentTime = audioStartOffset;
            } catch (_) {}
            if (!this.isMuted) {
                this.auxAudio.play().catch(() => {});
            }
        } else {
            this.auxAudio.pause();
            this.auxAudio.removeAttribute('src');
        }

        // Wire video play / pause, smart aspect detection & progress bar (or 60fps Weekly Fun Facts Canvas)
        const activeCanvas = document.getElementById('reelActiveCanvas');
        if (activeCanvas) {
            this.startWeeklyCanvasPlayer(reel, segActiveIdx);
        }

        const video = document.getElementById('reelActiveVideo');
        const progressTrack = document.getElementById('reelProgressTrack');
        const progressFill = document.getElementById('reelProgressFill');
        const ambientBackdrop = document.getElementById('reelAmbientBackdrop');

        if (video) {
            video.muted = this.isMuted;
            video.volume = Math.max(0, Math.min(1, videoVolumeRatio));

            video.addEventListener('play', () => {
                if (audioUrl && this.auxAudio) {
                    this.auxAudio.muted = this.isMuted;
                    this.auxAudio.play().catch(() => {});
                }
            });

            video.addEventListener('pause', () => {
                if (this.auxAudio) {
                    this.auxAudio.pause();
                }
            });

            video.addEventListener('seeking', () => {
                if (audioUrl && this.auxAudio) {
                    try {
                        this.auxAudio.currentTime = audioStartOffset + (video.currentTime % (this.auxAudio.duration || video.duration || 10));
                    } catch (_) {}
                }
            });

            video.addEventListener('ended', () => {
                if (audioUrl && this.auxAudio) {
                    try {
                        this.auxAudio.currentTime = audioStartOffset;
                        this.auxAudio.play().catch(() => {});
                    } catch (_) {}
                }
            });
            const detectAndApplyAspect = () => {
                const vw = video.videoWidth || 0;
                const vh = video.videoHeight || 0;
                if (vw <= 0 || vh <= 0) return;

                const isLandscape = vw > vh;
                if (this.fitMode === 'cinema' || (this.fitMode === 'auto' && isLandscape)) {
                    video.classList.add('fit-cinema');
                } else {
                    video.classList.remove('fit-cinema');
                }

                // Extract a clean un-stretched frame for the ambient backdrop and self-heal server thumb if needed
                try {
                    const offCanvas = document.createElement('canvas');
                    const rendered = FamilyReelsPlayer.renderVideoFrameToCanvas(video, offCanvas, 'auto');
                    if (rendered && rendered.dataUrl && ambientBackdrop) {
                        ambientBackdrop.style.backgroundImage = `url('${rendered.dataUrl}')`;
                        if (isOwner && isLandscape && (reel.aspect_ratio || '9:16') === '9:16') {
                            reel.aspect_ratio = '16:9';
                            axios.post('/api/reels/thumbnail', {
                                reel_id: Number(reel.id),
                                thumbnail_data: rendered.dataUrl,
                                aspect_ratio: '16:9'
                            }).catch(() => {});
                        }
                    }
                } catch (_) {}
            };

            if (video.readyState >= 1) {
                detectAndApplyAspect();
            } else {
                video.addEventListener('loadedmetadata', detectAndApplyAspect, { once: true });
                video.addEventListener('loadeddata', detectAndApplyAspect, { once: true });
            }

            video.play().catch(() => {
                this.isMuted = true;
                video.muted = true;
                video.play().catch(console.error);
            });

            // Progress Scrubber Update (Single + Multi-Segment Instagram Bars) & Continuous Autoplay Fallback
            let autoAdvanced = false;
            video.addEventListener('timeupdate', () => {
                if (video.duration > 0) {
                    const pct = Math.min(100, Math.max(0, (video.currentTime / video.duration) * 100));
                    if (progressFill) {
                        progressFill.style.width = `${pct}%`;
                    }
                    const activeSegment = document.getElementById(`segmentFill_${segActiveIdx}`);
                    if (activeSegment) {
                        activeSegment.style.width = `${pct}%`;
                    }

                    // Autoplay threshold fallback if 'ended' event is delayed by edge mobile decoders
                    if (!autoAdvanced && video.currentTime >= video.duration - 0.25 && video.duration > 1.5) {
                        autoAdvanced = true;
                        if (this.currentIndex < this.reels.length - 1) {
                            this.nextReel();
                        } else {
                            this.showToast('You have reached the end of family reels!', 'info');
                        }
                    }
                }
            });

            // Autoplay next reel till the end of the entire playlist when current reel finishes
            video.addEventListener('ended', () => {
                if (!autoAdvanced) {
                    autoAdvanced = true;
                    if (this.currentIndex < this.reels.length - 1) {
                        this.nextReel();
                    } else {
                        this.showToast('You have reached the end of family reels!', 'info');
                    }
                }
            });

            if (progressTrack) {
                progressTrack.addEventListener('click', (e) => {
                    e.stopPropagation();
                    if (!video.duration) return;
                    const rect = progressTrack.getBoundingClientRect();
                    const ratio = Math.min(1, Math.max(0, (e.clientX - rect.left) / rect.width));
                    video.currentTime = ratio * video.duration;
                });
            }

            // Tap navigation: Left 22% = Prev, Right 22% = Next, Center = Play/Pause
            video.addEventListener('click', (e) => {
                const rect = video.getBoundingClientRect();
                const clickX = e.clientX - rect.left;
                const width = rect.width;

                if (clickX < width * 0.22) {
                    this.prevReel();
                } else if (clickX > width * 0.78) {
                    this.nextReel();
                } else {
                    this.togglePlayPause();
                }
            });

            // Desktop double-click to heart with pop animation
            video.addEventListener('dblclick', (e) => {
                if (this.viewport) {
                    const rect = this.viewport.getBoundingClientRect();
                    this.spawnDoubleTapHeart(e.clientX - rect.left, e.clientY - rect.top);
                } else {
                    this.spawnFloatingEmoji('❤️');
                }
                this.toggleLike('like');
            });

            // Mobile double-tap to heart with emoji burst
            let lastTap = 0;
            video.addEventListener('touchend', (e) => {
                const currentTime = new Date().getTime();
                const tapLength = currentTime - lastTap;
                if (tapLength < 300 && tapLength > 0) {
                    const touch = e.changedTouches && e.changedTouches[0];
                    if (touch && this.viewport) {
                        const rect = this.viewport.getBoundingClientRect();
                        this.spawnDoubleTapHeart(touch.clientX - rect.left, touch.clientY - rect.top);
                    } else {
                        this.spawnFloatingEmoji('❤️');
                    }
                    this.toggleLike('like');
                    e.preventDefault();
                }
                lastTap = currentTime;
            });
        }

        // Multi-Angle Chrono-Sync Angle Switcher
        const btnToggleChrono = document.getElementById('btnToggleChronoSync');
        const chronoDropdown = document.getElementById('reelChronoSyncDropdown');
        const chronoList = document.getElementById('reelChronoSyncList');

        if (btnToggleChrono && chronoDropdown && chronoList && reel.chrono_sync_cluster_id) {
            btnToggleChrono.addEventListener('click', (e) => {
                e.stopPropagation();
                const isHidden = chronoDropdown.classList.contains('d-none');
                chronoDropdown.classList.toggle('d-none', !isHidden);
                if (isHidden) {
                    chronoList.innerHTML = '<div class="text-center py-2"><div class="spinner-border spinner-border-sm text-warning" role="status"></div></div>';
                    axios.get(`/api/reels/chrono-sync-angles?cluster_id=${encodeURIComponent(reel.chrono_sync_cluster_id)}&exclude_id=${reel.id}`)
                        .then(res => {
                            const angles = res.data?.data || [];
                            chronoList.innerHTML = '';

                            // Self (Active angle)
                            const selfItem = document.createElement('div');
                            selfItem.className = 'reel-chrono-sync-item active';
                            selfItem.innerHTML = `
                                <img src="${ambientThumbUrl}" class="reel-chrono-sync-thumb" alt="Thumb">
                                <div class="flex-grow-1 text-truncate">
                                    <div>${esc(reel.chrono_sync_label || 'Current Angle')} <span class="badge bg-warning text-dark ms-1" style="font-size:0.6rem;">Now Playing</span></div>
                                    <div class="text-white-50" style="font-size:0.68rem;">By ${fullName}</div>
                                </div>
                            `;
                            chronoList.appendChild(selfItem);

                            if (angles.length === 0) {
                                const emptyNote = document.createElement('div');
                                emptyNote.className = 'text-white-50 px-2 py-1 small';
                                emptyNote.style.fontSize = '0.72rem';
                                emptyNote.textContent = 'No other angles linked yet.';
                                chronoList.appendChild(emptyNote);
                            } else {
                                angles.forEach(ang => {
                                    const angItem = document.createElement('div');
                                    angItem.className = 'reel-chrono-sync-item';
                                    const angCreator = esc(`${ang.firstName || ''} ${ang.lastName || ''}`.trim() || 'Relative');
                                    const angThumb = ang.thumbnail_url ? esc(String(ang.thumbnail_url)) : avatarUrl;
                                    angItem.innerHTML = `
                                        <img src="${angThumb}" class="reel-chrono-sync-thumb" alt="Thumb">
                                        <div class="flex-grow-1 text-truncate">
                                            <div>${esc(ang.chrono_sync_label || 'Perspective')}</div>
                                            <div class="text-white-50" style="font-size:0.68rem;">By ${angCreator}</div>
                                        </div>
                                        <i class="bi bi-play-circle-fill text-warning ms-1"></i>
                                    `;
                                    angItem.addEventListener('click', (ev) => {
                                        ev.stopPropagation();
                                        this.switchAnglePerspective(ang);
                                    });
                                    chronoList.appendChild(angItem);
                                });
                            }
                        })
                        .catch(() => {
                            chronoList.innerHTML = '<div class="text-danger small px-2 py-1">Failed to load angles</div>';
                        });
                }
            });

            document.addEventListener('click', () => {
                chronoDropdown.classList.add('d-none');
            }, { once: false });
        }

        // Attach listeners for top & right action buttons
        document.getElementById('btnToggleFitMode')?.addEventListener('click', () => this.toggleFitMode());
        document.getElementById('btnToggleMute')?.addEventListener('click', () => this.toggleMute());
        document.getElementById('btnReelPrev')?.addEventListener('click', (e) => { e.stopPropagation(); this.prevReel(); });
        document.getElementById('btnReelNext')?.addEventListener('click', (e) => { e.stopPropagation(); this.nextReel(); });
        document.getElementById('btnDeleteReel')?.addEventListener('click', () => this.deleteCurrentReel());
        document.getElementById('btnPrevReel')?.addEventListener('click', () => this.prevReel());
        document.getElementById('btnNextReel')?.addEventListener('click', () => this.nextReel());

        // Top Feed Switcher (Family | This week | Mine)
        this.viewport.querySelectorAll('[data-reel-scope]').forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                const scope = btn.getAttribute('data-reel-scope') || 'family';
                this.setFeedScope(scope);
            });
        });

        // More (...) Popover Toggle — recess bottom caption card while open so menu items are never obscured
        const btnReelMore = document.getElementById('btnReelMore');
        const reelMorePopover = document.getElementById('reelMorePopover');
        const activeCardEl = document.getElementById('activeReelCard');
        const syncPopoverOpenState = () => {
            const isMoreVisible = reelMorePopover && !reelMorePopover.classList.contains('d-none');
            const isReactVisible = document.getElementById('reelReactionPicker')?.classList.contains('open');
            activeCardEl?.classList.toggle('reel-popover-open', Boolean(isMoreVisible || isReactVisible));
        };
        if (btnReelMore && reelMorePopover) {
            btnReelMore.addEventListener('click', (e) => {
                e.stopPropagation();
                reelMorePopover.classList.toggle('d-none');
                syncPopoverOpenState();
            });
            document.addEventListener('click', () => {
                reelMorePopover.classList.add('d-none');
                syncPopoverOpenState();
            }, { once: false });
        }

        // Use This Sound Click Handler (Viral Sound Creation)
        const useSoundBtn = document.querySelector('.btn-use-sound');
        if (useSoundBtn) {
            useSoundBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                const soundTitle = useSoundBtn.getAttribute('data-sound-title') || 'Original Family Audio';
                const soundUrl = useSoundBtn.getAttribute('data-sound-url') || '';
                const creatorName = useSoundBtn.getAttribute('data-creator-name') || 'Family';

                // Pre-populate creation modal
                const modal = document.getElementById('createReelModal');
                const titleInput = document.getElementById('reelMusicTitleInput');
                const audioUrlInput = document.getElementById('reelAudioUrlInput');
                const activeSoundLabel = document.getElementById('reelActiveSoundLabel');
                const dualControls = document.getElementById('reelDualTrackControls');

                let effectiveTitle = soundTitle;
                if (!reel.audio_url && soundTitle.includes('Original')) {
                    effectiveTitle = `Original Audio by ${creatorName}`;
                }

                if (titleInput) titleInput.value = effectiveTitle;
                if (audioUrlInput) audioUrlInput.value = soundUrl;
                if (activeSoundLabel) activeSoundLabel.textContent = `Using Sound: ${effectiveTitle}`;
                if (dualControls) dualControls.classList.remove('d-none');

                // Launch modal
                if (typeof bootstrap !== 'undefined' && modal) {
                    const bsModal = bootstrap.Modal.getInstance(modal) || new bootstrap.Modal(modal);
                    bsModal.show();
                } else if (modal) {
                    modal.classList.add('show');
                    modal.style.display = 'block';
                }

                this.showToast(`Soundtrack "${effectiveTitle}" loaded! Now choose your video.`, 'success');
            });
        }

        // Reaction button + picker hover/long-press
        const likeBtn = document.getElementById('btnReelLike');
        const reactionWrapper = document.getElementById('reelReactionWrapper');
        const reactionPicker = document.getElementById('reelReactionPicker');

        // Close the picker instantly (no waiting on the network) and cancel any pending auto-dismiss
        let pickerTimer = null;
        const closePicker = () => {
            clearTimeout(pickerTimer);
            reactionPicker?.classList.remove('open');
        };
        const openPicker = (autoCloseMs = 0) => {
            reactionPicker?.classList.add('open');
            clearTimeout(pickerTimer);
            if (autoCloseMs) pickerTimer = setTimeout(closePicker, autoCloseMs);
        };

        if (likeBtn) {
            let longPressTimer = null;
            let longPressed = false;

            likeBtn.addEventListener('click', (e) => {
                if (longPressed) { longPressed = false; return; }
                closePicker();
                const defaultReact = reel.user_reaction || 'love';
                this.spawnFloatingEmoji(defaultReact);
                triggerHeirloomBurst(defaultReact, e);
                this.toggleLike(defaultReact);
            });

            // Touch: hold to open the picker (auto-dismisses); tap reacts straight away
            likeBtn.addEventListener('touchstart', () => {
                longPressed = false;
                longPressTimer = setTimeout(() => { longPressed = true; openPicker(4000); }, 450);
            }, { passive: true });
            ['touchend', 'touchmove', 'touchcancel'].forEach(evt =>
                likeBtn.addEventListener(evt, () => clearTimeout(longPressTimer), { passive: true }));
        }
        if (reactionWrapper && reactionPicker) {
            // Mouse only: touch devices emulate mouseenter on tap and never fire mouseleave, leaving the picker stuck open
            reactionWrapper.addEventListener('pointerenter', (e) => { if (e.pointerType === 'mouse') openPicker(); });
            reactionWrapper.addEventListener('pointerleave', (e) => { if (e.pointerType === 'mouse') closePicker(); });
            reactionPicker.querySelectorAll('[data-reaction]').forEach(btn => {
                btn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    const rType = btn.getAttribute('data-reaction') || 'love';
                    closePicker();
                    this.spawnFloatingEmoji(rType);
                    triggerHeirloomBurst(rType, e);
                    this.toggleLike(rType);
                });
            });
        }

        document.getElementById('btnReelComments')?.addEventListener('click', () => this.toggleComments(true));
        document.getElementById('btnReelShare')?.addEventListener('click', () => this.shareReel(reel));

        // Speculative pre-buffering (<180ms TTFF for subsequent reels)
        this.prebufferNextReel();
    }

    /**
     * Switch seamlessly between multi-angle perspectives of the same family event.
     */
    switchAnglePerspective(angleData) {
        const video = document.getElementById('reelActiveVideo');
        const savedTime = video && video.currentTime ? video.currentTime : 0;
        const currentReel = this.reels[this.currentIndex];

        if (currentReel && angleData.video_url) {
            currentReel.video_url = angleData.video_url;
            currentReel.thumbnail_url = angleData.thumbnail_url;
            currentReel.chrono_sync_label = angleData.chrono_sync_label;

            if (video) {
                video.src = angleData.video_url;
                video.currentTime = savedTime;
                video.play().catch(() => {});
            }

            const btnLabel = document.querySelector('#btnToggleChronoSync span.fw-bold');
            if (btnLabel) {
                btnLabel.textContent = angleData.chrono_sync_label || 'Perspective';
            }

            document.getElementById('reelChronoSyncDropdown')?.classList.add('d-none');
            this.showToast(`Switched perspective to ${angleData.chrono_sync_label || 'Angle'}`);
        }
    }

    /**
     * Spawn an animated 3D Living Heirloom Glass heart burst on double-tap or double-click.
     */
    spawnDoubleTapHeart(x, y) {
        if (!this.viewport) return;
        const burst = document.createElement('div');
        burst.className = 'reel-doubletap-burst';
        burst.style.left = `${Math.round(x)}px`;
        burst.style.top = `${Math.round(y)}px`;
        burst.innerHTML = getHeirloomGlassSvg('love', 68);
        this.viewport.appendChild(burst);
        const vpRect = this.viewport.getBoundingClientRect();
        triggerHeirloomBurst('love', { clientX: vpRect.left + x, clientY: vpRect.top + y });
        setTimeout(() => burst.remove(), 900);
    }

    /**
     * Meta-grade Speculative Pre-buffer (<180ms TTFF): Preloads metadata and initial video
     * chunks for the next reel in line so next-swipe transitions are instant.
     */
    prebufferNextReel() {
        const nextReel = this.reels[this.currentIndex + 1];
        if (!nextReel || !nextReel.video_url) return;

        const isDirect = /\.(mp4|webm|mov|mkv|ogv)(\?.*)?$/i.test(nextReel.video_url) || nextReel.video_url.startsWith('/resources/videos/reels/');
        if (!isDirect) return;

        if (!this.prebufferVideo) {
            this.prebufferVideo = document.createElement('video');
            this.prebufferVideo.preload = 'auto';
            this.prebufferVideo.muted = true;
            this.prebufferVideo.playsInline = true;
            this.prebufferVideo.style.display = 'none';
            document.body.appendChild(this.prebufferVideo);
        }

        if (this.prebufferVideo.src !== nextReel.video_url) {
            this.prebufferVideo.src = nextReel.video_url;
            this.prebufferVideo.load();
        }
    }

    toggleFitMode() {
        const video = document.getElementById('reelActiveVideo') || document.getElementById('reelActiveCanvas');
        if (!video) return;
        const isCurrentlyCinema = video.classList.contains('fit-cinema');
        if (isCurrentlyCinema) {
            video.classList.remove('fit-cinema');
            this.fitMode = 'cover';
            this.showToast('Switched to 9:16 Full-Screen Fill', 'info');
        } else {
            video.classList.add('fit-cinema');
            this.fitMode = 'cinema';
            this.showToast('Switched to Uncropped Cinema Fit', 'info');
        }
        if (this.renderWeeklyCanvasFrame && this.weeklyCanvasState) {
            this.renderWeeklyCanvasFrame(this.weeklyCanvasState.elapsedMs);
        }
    }

    spawnFloatingEmoji(reactionType = 'love') {
        const card = document.getElementById('activeReelCard');
        if (!card) return;
        const el = document.createElement('div');
        el.className = 'reel-floating-emoji';
        const svg = getHeirloomGlassSvg(reactionType, 40);
        if (svg) {
            el.innerHTML = svg;
        } else {
            el.textContent = reactionType;
        }
        card.appendChild(el);
        setTimeout(() => el.remove(), 1150);
    }

    async recordViewCount(reelId) {
        if (!reelId || this.viewedReelIds.has(reelId)) return;
        this.viewedReelIds.add(reelId);
        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
                || document.querySelector('input[name="token"]')?.value
                || '';
            const headers = csrfToken ? { 'X-CSRF-TOKEN': csrfToken, 'X-XSRF-TOKEN': csrfToken } : {};
            const res = await axios.post('/api/reels/view', { reel_id: reelId }, { headers });
            if (res.data?.status === 'success' && typeof res.data.views_count === 'number') {
                const reel = this.reels.find(r => r.id == reelId);
                if (reel) reel.views_count = res.data.views_count;
                const viewEl = document.getElementById('reelViewCount');
                if (viewEl) viewEl.textContent = String(res.data.views_count);
                const actionViewEl = document.getElementById('reelActionViewCount');
                if (actionViewEl) actionViewEl.textContent = String(res.data.views_count);
            }
        } catch (_) {}
    }

    async deleteCurrentReel() {
        const reel = this.reels[this.currentIndex];
        if (!reel) return;

        if (typeof Swal !== 'undefined') {
            const confirm = await Swal.fire({
                icon: 'warning',
                title: 'Delete Family Reel?',
                text: 'This reel and its comments will be permanently removed.',
                showCancelButton: true,
                confirmButtonColor: '#ef4444',
                confirmButtonText: 'Yes, Delete'
            });
            if (!confirm.isConfirmed) return;
        }

        try {
            const res = await axios.post('/api/reels/delete', { reel_id: reel.id });
            if (res.data?.status === 'success') {
                this.reels.splice(this.currentIndex, 1);
                this.showToast('Reel deleted.', 'success');
                if (this.reels.length === 0) {
                    this.renderEmptyState();
                } else {
                    if (this.currentIndex >= this.reels.length) {
                        this.currentIndex = this.reels.length - 1;
                    }
                    this.renderCurrentReel();
                }
            }
        } catch (error) {
            this.showToast(error.response?.data?.message || 'Could not delete reel.', 'error');
        }
    }

    renderEmptyState() {
        if (!this.viewport) return;
        this.viewport.innerHTML = `
        <div class="d-flex flex-column align-items-center justify-content-center h-100 text-center p-4 text-white">
            <div class="mb-3 d-flex align-items-center justify-content-center rounded-circle" style="width: 72px; height: 72px; background: rgba(255,255,255,0.1); font-size: 2rem;">
                <i class="bi bi-camera-reels text-warning"></i>
            </div>
            <h4 class="fw-bold mb-2">No Family Reels Yet</h4>
            <p class="text-white-50 small mb-4" style="max-width: 280px;">
                Be the first to record a family milestone, memory, or oral history video!
            </p>
            <button type="button" class="btn btn-primary fw-bold px-4 py-2" data-bs-toggle="modal" data-bs-target="#createReelModal" style="border-radius: 9999px;">
                <i class="bi bi-plus-circle-fill me-1"></i> Record First Reel
            </button>
        </div>
        `;
    }

    togglePlayPause() {
        const video = document.getElementById('reelActiveVideo');
        const canvas = document.getElementById('reelActiveCanvas');
        const feedback = document.getElementById('reelCenterFeedback');

        if (canvas && this.weeklyCanvasState) {
            this.weeklyCanvasState.isPlaying = !this.weeklyCanvasState.isPlaying;
            if (this.weeklyCanvasState.isPlaying) {
                this.weeklyCanvasState.lastFrameTs = null;
                if (this.auxAudio && this.auxAudio.src && !this.isMuted) {
                    this.auxAudio.play().catch(() => {});
                }
                if (feedback) {
                    feedback.innerHTML = '<i class="bi bi-play-fill"></i>';
                    feedback.classList.add('show');
                    setTimeout(() => feedback.classList.remove('show'), 300);
                }
            } else {
                if (this.auxAudio) {
                    this.auxAudio.pause();
                }
                if (feedback) {
                    feedback.innerHTML = '<i class="bi bi-pause-fill"></i>';
                    feedback.classList.add('show');
                    setTimeout(() => feedback.classList.remove('show'), 300);
                }
            }
            return;
        }

        if (!video) return;

        if (video.paused) {
            video.play();
            if (this.auxAudio && this.auxAudio.src && !this.isMuted) {
                this.auxAudio.play().catch(() => {});
            }
            if (feedback) {
                feedback.innerHTML = '<i class="bi bi-play-fill"></i>';
                feedback.classList.add('show');
                setTimeout(() => feedback.classList.remove('show'), 300);
            }
        } else {
            video.pause();
            if (this.auxAudio) {
                this.auxAudio.pause();
            }
            if (feedback) {
                feedback.innerHTML = '<i class="bi bi-pause-fill"></i>';
                feedback.classList.add('show');
                setTimeout(() => feedback.classList.remove('show'), 300);
            }
        }
    }

    toggleMute() {
        this.isMuted = !this.isMuted;
        const video = document.getElementById('reelActiveVideo');
        const muteBtn = document.getElementById('btnToggleMute');
        const eq = document.querySelector('.reel-audio-eq');
        if (video) video.muted = this.isMuted;
        if (this.auxAudio) {
            this.auxAudio.muted = this.isMuted;
            if (!this.isMuted && video && !video.paused) {
                this.auxAudio.play().catch(() => {});
            }
        }
        if (muteBtn) {
            muteBtn.innerHTML = `<i class="bi ${this.isMuted ? 'bi-volume-mute-fill' : 'bi-volume-up-fill'}"></i>`;
        }
        if (eq) {
            eq.classList.toggle('playing', !this.isMuted);
        }
    }

    async toggleLike(reactionType = 'love') {
        const reel = this.reels[this.currentIndex];
        if (!reel) return;

        const likeBtn = document.getElementById('btnReelLike');
        const likeCount = document.getElementById('reelLikeCount');

        // Optimistic UI: show the reaction immediately, reconcile with the server response below
        const prev = { reaction: reel.user_reaction || '', html: likeBtn?.innerHTML, liked: likeBtn?.classList.contains('liked') };
        if (likeBtn) {
            if (prev.reaction === reactionType) {
                likeBtn.classList.remove('liked');
                likeBtn.innerHTML = '<i class="bi bi-heart"></i>';
            } else {
                const optimistic = (reactionType === 'bless' || reactionType === 'proud') ? 'celebrate' : reactionType;
                likeBtn.classList.add('liked');
                likeBtn.innerHTML = `<span class="d-inline-flex align-items-center justify-content-center heirloom-active-icon">${getHeirloomGlassSvg(optimistic, 26)}</span>`;
            }
        }

        try {
            const res = await axios.post('/api/reels/react', {
                reel_id: reel.id,
                reaction_type: reactionType
            });

            if (res.data?.status === 'success') {
                const count = res.data.count;
                reel.likes_count = count;
                reel.user_reaction = res.data.reaction;

                if (likeCount) likeCount.textContent = count;
                if (likeBtn) {
                    if (res.data.action === 'added' || res.data.action === 'updated') {
                        likeBtn.classList.add('liked');
                        const normReact = (res.data.reaction === 'bless' || res.data.reaction === 'proud') ? 'celebrate' : (res.data.reaction || 'love');
                        likeBtn.innerHTML = `<span class="d-inline-flex align-items-center justify-content-center heirloom-active-icon">${getHeirloomGlassSvg(normReact, 26)}</span>`;
                    } else {
                        likeBtn.classList.remove('liked');
                        likeBtn.innerHTML = '<i class="bi bi-heart"></i>';
                    }
                }
            }
        } catch (error) {
            console.error('[ReelsPlayer] Reaction error:', error);
            if (likeBtn) {
                likeBtn.innerHTML = prev.html;
                likeBtn.classList.toggle('liked', !!prev.liked);
            }
        }
    }

    async toggleComments(show = true) {
        this.isCommentsOpen = show;
        if (!this.commentsDrawer) return;

        if (show) {
            this.commentsDrawer.classList.add('open');
            await this.loadComments();
        } else {
            this.commentsDrawer.classList.remove('open');
        }
    }

    normalizeEmoji(str) {
        if (!str || typeof str !== 'string') return '';
        return str
            .replace(/\u2764(?!\uFE0F)/g, '\u2764\uFE0F')
            .replace(/\u2665(?!\uFE0F)/g, '\u2764\uFE0F')
            .replace(/(^|\s)<3(?=\s|$|[.,!?])/g, '$1❤️');
    }

    formatReelRichText(rawText) {
        if (!rawText || typeof rawText !== 'string') return '';
        const escaped = esc(rawText);
        return renderKinshipMentionsHtml(escaped, {
            enabled: String(this.kinshipHonorifics || 'on').toLowerCase() !== 'off',
            directory: this.kinshipDirectory || {},
            currentUserId: String(this.currentUserId || ''),
            isDark: true,
        });
    }

    async loadComments() {
        const reel = this.reels[this.currentIndex];
        if (!reel || !this.commentsList) return;

        this.commentsList.innerHTML = '<div class="text-center py-4 text-white-50"><span class="spinner-border spinner-border-sm me-2"></span>Loading comments...</div>';

        try {
            const res = await axios.get(`/api/reels/comments?reel_id=${reel.id}`);
            const comments = res.data?.data || [];

            if (!comments.length) {
                this.commentsList.innerHTML = '<div class="text-center py-4 text-white-50 small">No comments yet. Leave the first family note!</div>';
                return;
            }

            // Organize 1-level threads: parents and replies
            const topLevel = [];
            const replyMap = new Map();
            comments.forEach(c => {
                if (c.parent_comment_no) {
                    const pid = Number(c.parent_comment_no);
                    if (!replyMap.has(pid)) replyMap.set(pid, []);
                    replyMap.get(pid).push(c);
                } else {
                    topLevel.push(c);
                }
            });

            let html = '';
            topLevel.forEach(parent => {
                html += `<div class="reel-comment-thread mb-3" data-root-id="${parent.comment_id}">`;
                html += this.renderCommentItem(parent, false, reel);
                const replies = replyMap.get(Number(parent.comment_id)) || [];
                if (replies.length > 0) {
                    html += `<div class="reel-comment-reply-container">`;
                    replies.forEach(rep => {
                        html += this.renderCommentItem(rep, true, reel);
                    });
                    html += `</div>`;
                }
                html += `</div>`;
            });

            this.commentsList.innerHTML = html;
            this.bindCommentEvents(reel);
        } catch (error) {
            this.commentsList.innerHTML = '<div class="text-center py-4 text-danger small">Failed to load comments.</div>';
        }
    }

    renderCommentItem(c, isReply, reel) {
        const isAuthor = this.currentUserId && String(c.user_id) === String(this.currentUserId);
        const isReelOwner = this.currentUserId && String(reel.user_id) === String(this.currentUserId);
        const canDelete = isAuthor || isReelOwner;
        const deleteTitle = isAuthor ? 'Delete your comment' : 'Delete comment from your reel';
        const authorName = `${c.firstName || 'Family'} ${c.lastName || 'Member'}`.trim();
        const avatarUrl = c.profilePics ? (c.profilePics.startsWith('/') ? c.profilePics : `/resources/images/profile/${c.profilePics}`) : '/resources/images/profile/avatarM.png';

        // Top reactions preview (Living Heirloom Glass 3D)
        const reactions = c.reactions || {};
        const topReactions = Object.entries(reactions)
            .filter(([k, v]) => !['total', 'comment_id'].includes(k) && Number(v) > 0)
            .sort(([, a], [, b]) => Number(b) - Number(a))
            .slice(0, 3)
            .map(([k, v]) => ({
                svg: getHeirloomGlassSvg(k, 20),
                count: v
            }));

        const activeReaction = c.user_reaction || '';
        const likeLabel = activeReaction ? (REEL_REACTION_LABELS[activeReaction] || (activeReaction.charAt(0).toUpperCase() + activeReaction.slice(1))) : 'Like';
        const likeSvg = activeReaction ? getHeirloomGlassSvg(activeReaction, 22) : '';
        const likeColor = activeReaction ? (REEL_REACTION_COLORS[activeReaction] || '#38bdf8') : '';

        return `
        <div class="reel-comment-bubble" data-comment-id="${c.comment_id}">
            <img src="${esc(avatarUrl)}" class="reel-comment-avatar" alt="${esc(authorName)}" onerror="this.src='/resources/images/profile/avatarM.png'">
            <div class="reel-comment-content flex-grow-1">
                <div class="d-flex align-items-center justify-content-between gap-1">
                    <div class="reel-comment-user">${esc(authorName)}</div>
                    ${canDelete ? `
                    <button type="button" class="btn btn-link text-danger p-0 delete-reel-comment-btn" data-comment-id="${c.comment_id}" title="${esc(deleteTitle)}" style="font-size: 0.82rem; text-decoration: none; opacity: 0.75; min-width: 32px; min-height: 32px; display: inline-flex; align-items: center; justify-content: center;">
                        <i class="bi bi-trash3"></i>
                    </button>
                    ` : ''}
                </div>

                <div class="reel-comment-text-box" id="reelCommentTextBox_${c.comment_id}">
                    ${c.comment ? `<div class="reel-comment-text" style="font-variant-emoji: emoji;">${this.formatReelRichText(this.normalizeEmoji(c.comment))}</div>` : ''}
                    ${c.gif_url ? `<img src="${esc(c.gif_url)}" alt="GIF" loading="lazy" class="reel-comment-gif-img">` : ''}
                </div>

                ${topReactions.length > 0 ? `
                <div class="reel-comment-reaction-pill d-inline-flex align-items-center gap-1.5" data-comment-id="${c.comment_id}">
                    ${topReactions.map(r => `<span class="d-inline-flex align-items-center gap-1">${r.svg} <span style="color:#94a3b8; font-size:0.7rem;">${r.count}</span></span>`).join(' ')}
                </div>
                ` : ''}

                <div class="reel-comment-meta-bar position-relative">
                    <span class="reel-comment-time">${c.created_at ? format(c.created_at) : 'Just now'}${c.updated_at ? ' <span class="text-white-50">(edited)</span>' : ''}</span>
                    
                    <!-- Like Button & Living Heirloom Glass Reaction Bar -->
                    <div class="position-relative d-inline-block">
                        <button type="button" class="reel-comment-action-btn reel-comment-react-toggle d-inline-flex align-items-center gap-1 ${activeReaction ? 'fw-bold' : ''}" style="${likeColor ? `color:${likeColor};` : ''}" data-comment-id="${c.comment_id}" data-active-reaction="${esc(activeReaction)}">
                            ${likeSvg ? `<span class="d-inline-flex align-items-center justify-content-center">${likeSvg}</span>` : ''}<span>${esc(likeLabel)}</span>
                        </button>
                        <div class="reel-comment-reaction-picker heirloom-glass-dock d-none" id="reactionPicker_${c.comment_id}">
                            ${Object.keys(REEL_COMMENT_EMOJI_MAP).map(type => {
                                const meta = HEIRLOOM_REACTIONS[type] || HEIRLOOM_REACTIONS.love;
                                return `
                                <button type="button" class="reel-comment-reaction-emoji-btn heirloom-reaction-btn" data-comment-id="${c.comment_id}" data-reaction-type="${type}" title="${esc(meta.label)}" style="--heirloom-glow:${meta.glow}; min-width:44px; min-height:44px; padding:4px;">
                                    <span class="d-inline-flex align-items-center justify-content-center">${getHeirloomGlassSvg(type, 34)}</span>
                                </button>
                                `;
                            }).join('')}
                        </div>
                    </div>

                    <!-- Reply Button -->
                    <button type="button" class="reel-comment-action-btn reel-comment-reply-btn" data-comment-id="${c.comment_id}" data-author-name="${esc(authorName)}">
                        Reply
                    </button>

                    <!-- Edit Button (Author only) -->
                    ${isAuthor && c.comment ? `
                    <button type="button" class="reel-comment-action-btn reel-comment-edit-btn" data-comment-id="${c.comment_id}" data-current-text="${esc(c.comment)}">
                        Edit
                    </button>
                    ` : ''}
                </div>
            </div>
        </div>
        `;
    }

    bindCommentEvents(reel) {
        if (!this.commentsList) return;

        // 1. Delete comment
        this.commentsList.querySelectorAll('.delete-reel-comment-btn').forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                const commentId = btn.getAttribute('data-comment-id');
                if (commentId) {
                    this.deleteReelComment(commentId);
                }
            });
        });

        // 2. Reply to comment
        this.commentsList.querySelectorAll('.reel-comment-reply-btn').forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                const commentId = btn.getAttribute('data-comment-id');
                const authorName = btn.getAttribute('data-author-name') || 'Family Member';
                if (commentId) {
                    this.startReply(commentId, authorName);
                }
            });
        });

        // 3. Edit comment
        this.commentsList.querySelectorAll('.reel-comment-edit-btn').forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                const commentId = btn.getAttribute('data-comment-id');
                const currentText = btn.getAttribute('data-current-text') || '';
                if (commentId) {
                    this.startEdit(commentId, currentText);
                }
            });
        });

        // 4. Reaction toggle button (click toggles default 'like' or toggles picker)
        this.commentsList.querySelectorAll('.reel-comment-react-toggle').forEach(btn => {
            const commentId = btn.getAttribute('data-comment-id');
            const picker = document.getElementById(`reactionPicker_${commentId}`);

            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                const active = btn.getAttribute('data-active-reaction');
                if (!active) {
                    triggerHeirloomBurst('like', e);
                }
                // If already reacted, clicking the button toggles that same reaction off
                this.toggleCommentReaction(commentId, active || 'like');
            });

            // On mouseenter or long-press, show picker
            btn.addEventListener('mouseenter', () => {
                if (picker) picker.classList.remove('d-none');
            });

            const parentDiv = btn.parentElement;
            if (parentDiv) {
                parentDiv.addEventListener('mouseleave', () => {
                    if (picker) picker.classList.add('d-none');
                });
            }
        });

        // 5. Reaction emoji buttons inside picker
        this.commentsList.querySelectorAll('.reel-comment-reaction-emoji-btn').forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                const commentId = btn.getAttribute('data-comment-id');
                const reactionType = btn.getAttribute('data-reaction-type') || 'like';
                const picker = document.getElementById(`reactionPicker_${commentId}`);
                if (picker) picker.classList.add('d-none');
                triggerHeirloomBurst(reactionType, e);
                if (commentId) {
                    this.toggleCommentReaction(commentId, reactionType);
                }
            });
        });
    }

    startReply(commentId, authorName) {
        this.replyTarget = { id: Number(commentId), name: authorName };
        if (this.replyTargetName) this.replyTargetName.textContent = `Replying to ${authorName}`;
        if (this.replyBadge) this.replyBadge.classList.remove('d-none');
        if (this.commentAuxBar) this.commentAuxBar.classList.remove('d-none');
        if (this.commentInput) {
            this.commentInput.placeholder = `Reply to ${authorName}...`;
            this.commentInput.focus();
        }
    }

    cancelReply() {
        this.replyTarget = null;
        if (this.replyBadge) this.replyBadge.classList.add('d-none');
        if (!this.attachedGifUrl && this.commentAuxBar) {
            this.commentAuxBar.classList.add('d-none');
        }
        if (this.commentInput) {
            this.commentInput.placeholder = 'Add a family note...';
        }
    }

    startEdit(commentId, currentText) {
        const box = document.getElementById(`reelCommentTextBox_${commentId}`);
        if (!box) return;

        box.innerHTML = `
        <div class="reel-comment-edit-box">
            <input type="text" class="form-control form-control-sm rounded-pill bg-dark text-white border-secondary mb-1 reel-edit-input" value="${esc(currentText)}" style="font-size: 0.82rem; padding: 4px 12px;">
            <div class="d-flex gap-2 justify-content-end align-items-center">
                <button type="button" class="btn btn-primary btn-sm rounded-pill px-3 py-0 save-edit-btn" style="font-size: 0.75rem; min-height: 28px;">Save</button>
                <button type="button" class="btn btn-link btn-sm text-white-50 p-0 cancel-edit-btn" style="font-size: 0.75rem;">Cancel</button>
            </div>
        </div>
        `;

        const input = box.querySelector('.reel-edit-input');
        input?.focus();

        const saveBtn = box.querySelector('.save-edit-btn');
        const cancelBtn = box.querySelector('.cancel-edit-btn');

        saveBtn?.addEventListener('click', async () => {
            const newText = input?.value?.trim() || '';
            if (!newText) return;
            saveBtn.disabled = true;
            saveBtn.textContent = 'Saving...';
            await this.saveEdit(commentId, newText);
        });

        cancelBtn?.addEventListener('click', () => {
            this.loadComments();
        });
    }

    async saveEdit(commentId, newText) {
        try {
            const res = await axios.post('/api/reels/comment/update', {
                comment_id: Number(commentId),
                comment: newText
            });
            if (res.data?.status === 'success') {
                this.showToast('Comment updated.', 'success');
                await this.loadComments();
            }
        } catch (error) {
            this.showToast(error.response?.data?.message || 'Could not update comment.', 'error');
            await this.loadComments();
        }
    }

    async toggleCommentReaction(commentId, reactionType = 'like') {
        try {
            const res = await axios.post('/api/reels/comment/react', {
                comment_id: Number(commentId),
                reaction_type: reactionType
            });
            if (res.data?.status === 'success') {
                await this.loadComments();
            }
        } catch (error) {
            this.showToast(error.response?.data?.message || 'Could not react to comment.', 'error');
        }
    }

    renderGifPicker() {
        if (!this.gifCategoriesContainer || !this.gifGridContainer) return;

        // Render categories
        this.gifCategoriesContainer.innerHTML = GIF_CATEGORIES.map(cat => `
            <button type="button" class="btn btn-sm ${this.selectedGifCat === cat.key ? 'btn-primary' : 'btn-outline-secondary text-white-50'} rounded-pill py-0 px-2 fw-semibold reel-gif-cat-btn" data-cat="${cat.key}" style="font-size: 0.72rem; white-space: nowrap;">
                ${cat.label}
            </button>
        `).join('');

        this.gifCategoriesContainer.querySelectorAll('.reel-gif-cat-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                this.selectedGifCat = btn.getAttribute('data-cat') || 'all';
                this.renderGifPicker();
            });
        });

        // Render GIF grid
        const filtered = this.selectedGifCat === 'all'
            ? FAMILY_GIFS
            : FAMILY_GIFS.filter(g => g.cat === this.selectedGifCat);

        this.gifGridContainer.innerHTML = filtered.map(g => `
            <img src="${esc(g.url)}" alt="${esc(g.title)}" class="reel-gif-item" data-url="${esc(g.url)}" loading="lazy">
        `).join('');

        this.gifGridContainer.querySelectorAll('.reel-gif-item').forEach(img => {
            img.addEventListener('click', () => {
                const url = img.getAttribute('data-url');
                if (url) {
                    this.selectGif(url);
                }
            });
        });
    }

    toggleGifPicker() {
        if (!this.gifPickerDrawer) return;
        this.gifPickerDrawer.classList.toggle('d-none');
    }

    selectGif(url) {
        this.attachedGifUrl = url;
        if (this.attachedGifImg) this.attachedGifImg.src = url;
        if (this.attachedGifContainer) this.attachedGifContainer.classList.remove('d-none');
        if (this.commentAuxBar) this.commentAuxBar.classList.remove('d-none');
        if (this.gifPickerDrawer) this.gifPickerDrawer.classList.add('d-none');
        if (this.commentInput) this.commentInput.focus();
    }

    removeAttachedGif() {
        this.attachedGifUrl = null;
        if (this.attachedGifImg) this.attachedGifImg.src = '';
        if (this.attachedGifContainer) this.attachedGifContainer.classList.add('d-none');
        if (!this.replyTarget && this.commentAuxBar) {
            this.commentAuxBar.classList.add('d-none');
        }
    }

    async deleteReelComment(commentId) {
        const reel = this.reels[this.currentIndex];
        if (!reel || !commentId) return;

        if (typeof Swal !== 'undefined') {
            const confirm = await Swal.fire({
                icon: 'warning',
                title: 'Delete this comment?',
                text: 'This comment and any replies will be permanently removed.',
                showCancelButton: true,
                confirmButtonColor: '#ef4444',
                cancelButtonColor: '#64748b',
                confirmButtonText: 'Yes, Delete'
            });
            if (!confirm.isConfirmed) return;
        }

        try {
            const res = await axios.post('/api/reels/comment/delete', {
                comment_id: Number(commentId)
            });

            if (res.data?.status === 'success') {
                this.showToast('Comment deleted.', 'success');
                reel.comments_count = Math.max(0, (reel.comments_count || 1) - 1);
                const countBadge = document.getElementById('reelCommentCount');
                if (countBadge) countBadge.textContent = reel.comments_count;

                await this.loadComments();
            }
        } catch (error) {
            this.showToast(error.response?.data?.message || 'Could not delete comment.', 'error');
        }
    }

    async submitComment() {
        const reel = this.reels[this.currentIndex];
        if (!reel || !this.commentInput) return;

        const text = this.commentInput.value.trim();
        const gif = this.attachedGifUrl;
        if (!text && !gif) return;

        // Button spinner activation
        if (this.commentSubmitBtn) this.commentSubmitBtn.disabled = true;
        if (this.commentSubmitIcon) this.commentSubmitIcon.classList.add('d-none');
        if (this.commentSubmitSpinner) this.commentSubmitSpinner.classList.remove('d-none');

        try {
            const payload = {
                reel_id: reel.id,
                comment: text
            };
            if (this.replyTarget?.id) {
                payload.parent_comment_no = this.replyTarget.id;
            }
            if (gif) {
                payload.gif_url = gif;
            }

            const res = await axios.post('/api/reels/comment', payload);

            if (res.data?.status === 'success') {
                this.commentInput.value = '';
                this.cancelReply();
                this.removeAttachedGif();
                if (this.gifPickerDrawer) this.gifPickerDrawer.classList.add('d-none');

                reel.comments_count = (reel.comments_count || 0) + 1;
                const countBadge = document.getElementById('reelCommentCount');
                if (countBadge) countBadge.textContent = reel.comments_count;

                await this.loadComments();
            }
        } catch (error) {
            this.showToast(error.response?.data?.message || 'Could not post comment. Please retry.', 'error');
        } finally {
            if (this.commentSubmitBtn) this.commentSubmitBtn.disabled = false;
            if (this.commentSubmitIcon) this.commentSubmitIcon.classList.remove('d-none');
            if (this.commentSubmitSpinner) this.commentSubmitSpinner.classList.add('d-none');
        }
    }

    async shareReel(reel) {
        if (!reel) return;
        const creatorName = (reel.firstName ? `${reel.firstName} ${reel.lastName || ''}` : 'Family').trim();
        const shareUrl = `${window.location.origin}/reels?id=${reel.id}`;
        const shareTitle = `Family Reel by ${creatorName}`;
        const shareText = reel.caption ? `"${reel.caption}" - Watch on Family Platform` : `Watch this family memory by ${creatorName} on Family Platform`;

        // 1. Try Native Mobile / Desktop Web Share API
        if (typeof navigator.share === 'function') {
            try {
                await navigator.share({
                    title: shareTitle,
                    text: shareText,
                    url: shareUrl
                });
                return;
            } catch (err) {
                if (err && (err.name === 'AbortError' || err.name === 'NotAllowedError')) {
                    return;
                }
                console.warn('[ReelsPlayer] Web Share failed, falling back to clipboard:', err);
            }
        }

        // 2. Fallback to Clipboard Copy
        if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
            try {
                await navigator.clipboard.writeText(shareUrl);
                this.showToast('Private family link copied to clipboard!', 'success');
            } catch (err) {
                this.showToast(shareUrl, 'info');
            }
        } else {
            this.showToast(shareUrl, 'info');
        }
    }

    showToast(message, icon = 'info') {
        if (typeof Swal !== 'undefined') {
            const Toast = Swal.mixin({
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3000,
                timerProgressBar: true
            });
            Toast.fire({ icon, title: message });
        } else {
            (window.swalToast || alert)(message, icon);
        }
    }

    initCreateModal() {
        const fileInput = document.getElementById('reelVideoFileInput');
        const previewContainer = document.getElementById('reelVideoPreviewContainer');
        const previewVideo = document.getElementById('reelPreviewVideo');
        const previewAmbientBg = document.getElementById('reelPreviewAmbientBg');
        const coverCanvas = document.getElementById('reelCoverPreviewCanvas');
        const orientationBadge = document.getElementById('reelDetectedOrientationBadge');
        const btnCinema = document.getElementById('btnReelFrameCinema');
        const btnCover = document.getElementById('btnReelFrameCover');
        const scrubber = document.getElementById('reelCoverTimeScrubber');
        const scrubberLabel = document.getElementById('reelScrubberTimeLabel');
        const scrubberWrapper = document.getElementById('reelScrubberWrapper');
        const thumbInput = document.getElementById('reelThumbnailDataInput');
        const aspectInput = document.getElementById('reelAspectRatioInput');
        const urlInput = document.getElementById('reelVideoUrlInput');
        const uploadForm = document.getElementById('createReelForm');
        const submitBtn = document.getElementById('btnSubmitReel');
        const dropPrompt = document.getElementById('dropzonePrompt');
        const dropSelected = document.getElementById('dropzoneSelected');
        const dropFileName = document.getElementById('dropzoneFileName') || document.getElementById('dropFileName');
        const dropzone = document.getElementById('reelDropzone');
        const externalPreviewWrapper = document.getElementById('reelPreviewExternalWrapper');
        const externalImg = document.getElementById('reelPreviewExternalImg');
        const externalIcon = document.getElementById('reelPreviewExternalIcon');
        const externalLabel = document.getElementById('reelPreviewExternalLabel');

        if (!uploadForm) return;
        if (uploadForm.dataset.initialized === 'true') return;
        uploadForm.dataset.initialized = 'true';

        let selectedFramingMode = 'auto'; // 'cinema' | 'cover' | 'auto'

        const updateCoverPreview = () => {
            if (!previewVideo || !previewVideo.videoWidth) return;
            const canvasTarget = coverCanvas || document.createElement('canvas');
            const result = FamilyReelsPlayer.renderVideoFrameToCanvas(previewVideo, canvasTarget, selectedFramingMode);
            if (result) {
                if (thumbInput) thumbInput.value = result.dataUrl;
                if (aspectInput) {
                    const effectiveAspect = (selectedFramingMode === 'cover') ? '9:16' : result.aspectRatio;
                    aspectInput.value = effectiveAspect;
                }
                if (previewAmbientBg) {
                    previewAmbientBg.style.backgroundImage = `url('${result.dataUrl}')`;
                }
            }
        };

        const applyModalFramingButtons = (mode) => {
            selectedFramingMode = mode;
            if (btnCinema && btnCover) {
                btnCinema.classList.toggle('active', mode === 'cinema');
                btnCover.classList.toggle('active', mode === 'cover');
            }
            if (previewVideo) {
                previewVideo.style.objectFit = (mode === 'cinema') ? 'contain' : 'cover';
            }
            updateCoverPreview();
        };

        btnCinema?.addEventListener('click', () => applyModalFramingButtons('cinema'));
        btnCover?.addEventListener('click', () => applyModalFramingButtons('cover'));

        // Multi-Angle Chrono-Sync Linking in Modal
        const toggleMultiAngle = document.getElementById('toggleMultiAngleReel');
        const multiAngleContainer = document.getElementById('multiAngleFieldsContainer');
        const linkReelSelect = document.getElementById('linkReelIdSelect');

        if (toggleMultiAngle && multiAngleContainer) {
            toggleMultiAngle.addEventListener('change', () => {
                const isOpen = toggleMultiAngle.checked;
                multiAngleContainer.classList.toggle('d-none', !isOpen);
                if (isOpen && linkReelSelect && linkReelSelect.options.length <= 1) {
                    axios.get('/api/reels/recent-clusters').then(res => {
                        const reels = res.data?.data;
                        if (Array.isArray(reels)) {
                            reels.forEach(r => {
                                const opt = document.createElement('option');
                                opt.value = r.id;
                                const creator = `${r.firstName || ''} ${r.lastName || ''}`.trim() || 'Family';
                                const cap = r.caption ? ` - "${r.caption.slice(0, 30)}..."` : '';
                                opt.textContent = `🎬 ${creator}${cap}`;
                                linkReelSelect.appendChild(opt);
                            });
                        }
                    }).catch(() => {});
                }
            });
        }

        if (scrubber && previewVideo) {
            scrubber.addEventListener('input', () => {
                const targetTime = parseFloat(scrubber.value) || 0;
                if (scrubberLabel) scrubberLabel.textContent = `${targetTime.toFixed(1)}s`;
                previewVideo.pause();
                try {
                    previewVideo.currentTime = targetTime;
                } catch (_) {}
            });
            previewVideo.addEventListener('seeked', () => {
                updateCoverPreview();
            });
        }

        // Direct Video Loader (Local file Blob or Direct MP4/WebM URL)
        const loadDirectVideoIntoPreview = (srcUrl, displayName) => {
            if (!previewContainer || !previewVideo) return;

            // Make sure external overlay is hidden and native video is active
            if (externalPreviewWrapper) externalPreviewWrapper.classList.add('d-none');
            previewVideo.classList.remove('d-none');
            if (scrubberWrapper) scrubberWrapper.classList.remove('d-none');

            previewVideo.muted = true;
            previewVideo.defaultMuted = true;
            previewVideo.playsInline = true;

            const onMetadataLoaded = () => {
                const vw = previewVideo.videoWidth || 360;
                const vh = previewVideo.videoHeight || 640;
                const isLandscape = vw > vh;
                const dur = previewVideo.duration && isFinite(previewVideo.duration) ? previewVideo.duration : 10;
                const defaultSeek = Math.min(0.8, dur / 2);

                if (scrubber) {
                    scrubber.max = String(Math.max(1, dur).toFixed(1));
                    scrubber.value = String(defaultSeek.toFixed(1));
                }
                if (scrubberLabel) {
                    scrubberLabel.textContent = `${defaultSeek.toFixed(1)}s`;
                }
                if (orientationBadge) {
                    orientationBadge.textContent = isLandscape
                        ? `Landscape (${vw}×${vh}) • Cinema Fit`
                        : `Portrait (${vw}×${vh}) • 9:16 Fill`;
                }

                applyModalFramingButtons(isLandscape ? 'cinema' : 'cover');
                try {
                    previewVideo.currentTime = defaultSeek;
                } catch (_) {}
                updateCoverPreview();
            };

            const onDataLoaded = () => {
                updateCoverPreview();
                previewVideo.play().catch(() => {});
            };

            // Remove existing one-time listeners
            if (previewVideo._onMeta) previewVideo.removeEventListener('loadedmetadata', previewVideo._onMeta);
            if (previewVideo._onData) previewVideo.removeEventListener('loadeddata', previewVideo._onData);

            previewVideo._onMeta = onMetadataLoaded;
            previewVideo._onData = onDataLoaded;

            previewVideo.addEventListener('loadedmetadata', onMetadataLoaded, { once: true });
            previewVideo.addEventListener('loadeddata', onDataLoaded, { once: true });

            previewVideo.src = srcUrl;
            previewContainer.classList.remove('d-none');
            previewVideo.load();

            // Self-trigger if metadata or data is already available
            if (previewVideo.readyState >= 1) {
                onMetadataLoaded();
            }
            if (previewVideo.readyState >= 2) {
                onDataLoaded();
            }
        };

        // External Video Stream Display (YouTube, Vimeo)
        const displayExternalVideoPreview = (type, thumbUrl, label, rawUrl) => {
            if (!previewContainer) return;

            if (previewVideo) {
                previewVideo.pause();
                previewVideo.classList.add('d-none');
            }

            previewContainer.classList.remove('d-none');

            if (externalPreviewWrapper) externalPreviewWrapper.classList.remove('d-none');
            if (externalImg) externalImg.src = thumbUrl;
            if (externalIcon) {
                externalIcon.className = (type === 'youtube') ? 'bi bi-youtube text-danger fs-2' : 'bi bi-vimeo text-info fs-2';
            }
            if (externalLabel) externalLabel.textContent = label;
            if (orientationBadge) {
                orientationBadge.textContent = `${type === 'youtube' ? 'YouTube' : 'Vimeo'} Stream • Cinema Fit`;
            }
            if (previewAmbientBg) {
                previewAmbientBg.style.backgroundImage = `url('${thumbUrl}')`;
            }
            if (scrubberWrapper) {
                scrubberWrapper.classList.add('d-none');
            }

            // Draw poster frame to tray cover canvas
            const posterImg = new Image();
            posterImg.crossOrigin = 'anonymous';
            posterImg.onload = () => {
                if (coverCanvas) {
                    const ctx = coverCanvas.getContext('2d');
                    if (ctx) {
                        const targetW = 540;
                        const targetH = 960;
                        coverCanvas.width = targetW;
                        coverCanvas.height = targetH;
                        ctx.fillStyle = '#0f172a';
                        ctx.fillRect(0, 0, targetW, targetH);

                        const sourceRatio = (posterImg.width || targetW) / (posterImg.height || targetH);
                        const targetRatio = targetW / targetH;
                        let sx = 0, sy = 0, sw = posterImg.width, sh = posterImg.height;
                        if (sourceRatio > targetRatio) {
                            sw = Math.round(posterImg.height * targetRatio);
                            sx = Math.round((posterImg.width - sw) / 2);
                        } else {
                            sh = Math.round(posterImg.width / targetRatio);
                            sy = Math.round((posterImg.height - sh) / 2);
                        }
                        ctx.drawImage(posterImg, sx, sy, sw, sh, 0, 0, targetW, targetH);

                        try {
                            const dataUrl = coverCanvas.toDataURL('image/jpeg', 0.88);
                            if (thumbInput) thumbInput.value = dataUrl;
                        } catch (_) {
                            // If cross-origin restrictions apply, server-side VideoParser automatically resolves thumbnailUrl
                        }
                    }
                }
            };
            posterImg.src = thumbUrl;

            if (aspectInput) aspectInput.value = '16:9';
            applyModalFramingButtons('cinema');
        };

        // File Selection Handler
        const handleFileSelected = (file) => {
            if (!file) return;

            if (file.size > 1024 * 1024 * 1024) {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({ icon: 'warning', title: 'File Too Large', text: 'Video file size exceeds the 1GB limit.' });
                } else {
                    alert('Video file size exceeds 1GB limit.');
                }
                if (fileInput) fileInput.value = '';
                return;
            }

            // Clear URL input when a local file is picked
            if (urlInput) urlInput.value = '';

            if (dropPrompt && dropSelected && dropFileName) {
                dropPrompt.classList.add('d-none');
                dropSelected.classList.remove('d-none');
                dropFileName.textContent = `${file.name} (${(file.size / (1024 * 1024)).toFixed(1)} MB)`;
            }

            const fileObjUrl = URL.createObjectURL(file);
            loadDirectVideoIntoPreview(fileObjUrl, file.name);
        };

        if (fileInput) {
            fileInput.addEventListener('change', function () {
                handleFileSelected(this.files?.[0]);
            });
        }

        // Drag and Drop Zone Enhancements
        if (dropzone && fileInput) {
            ['dragenter', 'dragover'].forEach(eventName => {
                dropzone.addEventListener(eventName, (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    dropzone.style.borderColor = '#a31621';
                    dropzone.style.backgroundColor = '#fff5f5';
                });
            });

            ['dragleave', 'drop'].forEach(eventName => {
                dropzone.addEventListener(eventName, (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    dropzone.style.borderColor = '#cbd5e1';
                    dropzone.style.backgroundColor = '#f8fafc';
                });
            });

            dropzone.addEventListener('drop', (e) => {
                const files = e.dataTransfer?.files;
                if (files && files.length > 0) {
                    fileInput.files = files;
                    handleFileSelected(files[0]);
                }
            });
        }

        // Video URL Input Handler (Paste or Type URL)
        const handleUrlChanged = () => {
            if (!urlInput) return;
            const rawUrl = urlInput.value.trim();

            if (!rawUrl) {
                // If URL was cleared and no file is selected, hide preview
                if (!fileInput || !fileInput.files || !fileInput.files.length) {
                    if (previewVideo) {
                        previewVideo.pause();
                        previewVideo.removeAttribute('src');
                    }
                    if (previewContainer) previewContainer.classList.add('d-none');
                    if (dropPrompt && dropSelected) {
                        dropPrompt.classList.remove('d-none');
                        dropSelected.classList.add('d-none');
                    }
                }
                return;
            }

            // Clear local file input when URL is supplied
            if (fileInput) fileInput.value = '';
            if (dropPrompt && dropSelected && dropFileName) {
                dropPrompt.classList.add('d-none');
                dropSelected.classList.remove('d-none');
                dropFileName.textContent = `External Video URL Linked`;
            }

            // 1. YouTube Matcher
            const ytRegex = /(?:https?:\/\/)?(?:www\.)?(?:youtube\.com\/(?:[^\/\n\s]+\/\S+\/|(?:v|e(?:mbed)?|shorts|live)\/|\S*?[?&]v[=_]?)|youtu\.be\/)([a-zA-Z0-9_-]{11})/i;
            const ytMatch = rawUrl.match(ytRegex);
            if (ytMatch && ytMatch[1]) {
                const videoId = ytMatch[1];
                const thumbUrl = `https://i.ytimg.com/vi/${videoId}/hqdefault.jpg`;
                displayExternalVideoPreview('youtube', thumbUrl, 'YouTube Video Stream', rawUrl);
                return;
            }

            // 2. Vimeo Matcher
            const vimeoRegex = /(?:https?:\/\/)?(?:www\.)?(?:player\.)?vimeo\.com\/(?:channels\/(?:\w+\/)?|groups\/([^\/]*)\/videos\/|album\/(\d+)\/video\/|video\/|)(\d+)/i;
            const vimeoMatch = rawUrl.match(vimeoRegex);
            if (vimeoMatch && (vimeoMatch[3] || vimeoMatch[2] || vimeoMatch[1])) {
                const vimeoId = vimeoMatch[3] || vimeoMatch[2] || vimeoMatch[1];
                const thumbUrl = `https://vumbnail.com/${vimeoId}.jpg`;
                displayExternalVideoPreview('vimeo', thumbUrl, 'Vimeo Video Stream', rawUrl);
                return;
            }

            // 3. Direct Video Stream (.mp4, .webm, .mov, Cloudflare, S3, or generic video stream)
            loadDirectVideoIntoPreview(rawUrl, 'Direct Video Link');
        };

        if (urlInput) {
            let debounceTimer = null;
            const triggerUrlCheck = () => {
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(handleUrlChanged, 180);
            };

            urlInput.addEventListener('input', triggerUrlCheck);
            urlInput.addEventListener('change', triggerUrlCheck);
            urlInput.addEventListener('paste', () => setTimeout(handleUrlChanged, 50));
        }

        // Soundtrack Studio Controls & Dual-Track Audio Balance
        const btnToggleAudioDrawer = document.getElementById('btnToggleAudioDrawer');
        const btnToggleAudioDrawerText = document.getElementById('btnToggleAudioDrawerText');
        const audioDrawer = document.getElementById('reelAudioDrawer');
        const tabCurated = document.getElementById('tabCuratedAudio');
        const tabCustom = document.getElementById('tabCustomAudio');
        const curatedList = document.getElementById('curatedAudioList');
        const customPanel = document.getElementById('customAudioPanel');
        const customAudioInput = document.getElementById('reelCustomAudioInput');
        const customAudioPrompt = document.getElementById('customAudioPrompt');
        const customAudioSelected = document.getElementById('customAudioSelected');
        const customAudioFileName = document.getElementById('customAudioFileName');
        const btnResetAudio = document.getElementById('btnResetToOriginalAudio');
        const dualControls = document.getElementById('reelDualTrackControls');
        const audioUrlInput = document.getElementById('reelAudioUrlInput');
        const musicTitleInput = document.getElementById('reelMusicTitleInput');
        const activeSoundLabel = document.getElementById('reelActiveSoundLabel');
        const videoVolumeInput = document.getElementById('reelVideoVolumeInput');
        const musicVolumeInput = document.getElementById('reelMusicVolumeInput');
        const audioStartSecInput = document.getElementById('reelAudioStartSecInput');
        const sliderVideoVol = document.getElementById('sliderVideoVolume');
        const sliderMusicVol = document.getElementById('sliderMusicVolume');
        const sliderAudioStart = document.getElementById('sliderAudioStartSec');
        const labelVideoVol = document.getElementById('labelVideoVolume');
        const labelMusicVol = document.getElementById('labelMusicVolume');
        const labelAudioStart = document.getElementById('labelAudioStartSec');

        let modalAudioPreview = null;
        let activePlayingTrackBtn = null;

        const loadCuratedTracks = async () => {
            if (!curatedList || curatedList.dataset.loaded === 'true') return;
            try {
                const res = await axios.get('/api/reels/audio-library');
                const tracks = res.data?.data || [];
                curatedList.innerHTML = '';
                curatedList.dataset.loaded = 'true';

                if (!tracks.length) {
                    curatedList.innerHTML = '<div class="text-muted small p-2">No library tracks found.</div>';
                    return;
                }

                tracks.forEach(track => {
                    const card = document.createElement('div');
                    card.className = 'd-flex align-items-center justify-content-between p-2 rounded-3 border bg-white shadow-xs';
                    card.style.transition = 'all 0.15s ease';
                    card.innerHTML = `
                        <div class="d-flex align-items-center gap-2 overflow-hidden" style="max-width: 65%;">
                            <button type="button" class="btn btn-sm btn-light rounded-circle d-flex align-items-center justify-content-center text-primary btn-play-sample"
                                    data-url="${track.url}" style="width: 36px; height: 36px; flex-shrink: 0;" title="Preview sample">
                                <i class="bi bi-play-fill fs-5"></i>
                            </button>
                            <div class="overflow-hidden">
                                <div class="fw-semibold text-dark small text-truncate" title="${track.title}">${track.title}</div>
                                <div class="text-muted text-truncate" style="font-size: 0.68rem;">${track.genre} • ${track.duration}</div>
                            </div>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-2.5 py-1 fw-semibold btn-select-track"
                                data-url="${track.url}" data-title="${track.title}" style="font-size: 0.72rem; min-height: 44px; min-width: 44px; white-space: nowrap; flex-shrink: 0;">
                            <i class="bi bi-check2 me-0.5"></i> Select
                        </button>
                    `;

                    // Sample preview handler
                    const playBtn = card.querySelector('.btn-play-sample');
                    playBtn?.addEventListener('click', (e) => {
                        e.stopPropagation();
                        if (!modalAudioPreview) {
                            modalAudioPreview = new Audio();
                        }

                        if (modalAudioPreview.src.includes(track.url) && !modalAudioPreview.paused) {
                            modalAudioPreview.pause();
                            playBtn.innerHTML = '<i class="bi bi-play-fill fs-5"></i>';
                            activePlayingTrackBtn = null;
                        } else {
                            if (activePlayingTrackBtn) {
                                activePlayingTrackBtn.innerHTML = '<i class="bi bi-play-fill fs-5"></i>';
                            }
                            modalAudioPreview.src = track.url;
                            modalAudioPreview.currentTime = 0;
                            modalAudioPreview.play().catch(() => {});
                            playBtn.innerHTML = '<i class="bi bi-pause-fill fs-5"></i>';
                            activePlayingTrackBtn = playBtn;

                            modalAudioPreview.onended = () => {
                                playBtn.innerHTML = '<i class="bi bi-play-fill fs-5"></i>';
                                activePlayingTrackBtn = null;
                            };
                        }
                    });

                    // Select track handler
                    const selectBtn = card.querySelector('.btn-select-track');
                    selectBtn?.addEventListener('click', () => {
                        if (activePlayingTrackBtn) activePlayingTrackBtn.innerHTML = '<i class="bi bi-play-fill fs-5"></i>';

                        if (audioUrlInput) audioUrlInput.value = track.url;
                        if (musicTitleInput) musicTitleInput.value = track.title;
                        if (activeSoundLabel) activeSoundLabel.textContent = `Selected: ${track.title}`;
                        if (dualControls) dualControls.classList.remove('d-none');
                        if (customAudioInput) customAudioInput.value = '';
                        if (customAudioPrompt && customAudioSelected) {
                            customAudioPrompt.classList.remove('d-none');
                            customAudioSelected.classList.add('d-none');
                        }
                        if (audioDrawer) audioDrawer.classList.add('d-none');
                        if (btnToggleAudioDrawerText) btnToggleAudioDrawerText.textContent = 'Change Music';

                        // Initialize and play selected soundtrack in modal
                        if (!modalAudioPreview) {
                            modalAudioPreview = new Audio();
                            modalAudioPreview.addEventListener('ended', () => updatePreviewMixButton(false));
                            modalAudioPreview.addEventListener('pause', () => updatePreviewMixButton(false));
                            modalAudioPreview.addEventListener('play', () => updatePreviewMixButton(true));
                        }
                        modalAudioPreview.src = track.url;
                        modalAudioPreview.volume = (sliderMusicVol ? Number(sliderMusicVol.value) : 40) / 100;
                        const startOffset = sliderAudioStart ? (parseFloat(sliderAudioStart.value) || 0) : 0;
                        try { modalAudioPreview.currentTime = startOffset; } catch (_) {}
                        modalAudioPreview.play().then(() => {
                            updatePreviewMixButton(true);
                        }).catch(() => {});
                    });

                    curatedList.appendChild(card);
                });
            } catch (err) {
                curatedList.innerHTML = '<div class="text-danger small p-2">Failed to load audio library.</div>';
            }
        };

        btnToggleAudioDrawer?.addEventListener('click', () => {
            if (!audioDrawer) return;
            const isClosed = audioDrawer.classList.contains('d-none');
            audioDrawer.classList.toggle('d-none', !isClosed);
            if (isClosed) {
                loadCuratedTracks();
            }
        });

        tabCurated?.addEventListener('click', () => {
            tabCurated.classList.add('active', 'btn-primary');
            tabCurated.classList.remove('btn-outline-secondary');
            tabCustom?.classList.remove('active', 'btn-primary');
            tabCustom?.classList.add('btn-outline-secondary');
            curatedList?.classList.remove('d-none');
            customPanel?.classList.add('d-none');
            loadCuratedTracks();
        });

        tabCustom?.addEventListener('click', () => {
            tabCustom.classList.add('active', 'btn-primary');
            tabCustom.classList.remove('btn-outline-secondary');
            tabCurated?.classList.remove('active', 'btn-primary');
            tabCurated?.classList.add('btn-outline-secondary');
            curatedList?.classList.add('d-none');
            customPanel?.classList.remove('d-none');
        });

        const btnPreviewMix = document.getElementById('btnPreviewSoundtrackMix');
        const iconPreviewMix = document.getElementById('iconPreviewSoundtrackMix');
        const textPreviewMix = document.getElementById('textPreviewSoundtrackMix');

        const updatePreviewMixButton = (isPlaying) => {
            if (iconPreviewMix) {
                iconPreviewMix.className = isPlaying ? 'bi bi-pause-circle-fill text-danger' : 'bi bi-play-circle-fill';
            }
            if (textPreviewMix) {
                textPreviewMix.textContent = isPlaying ? 'Pause Music' : 'Preview Music';
            }
        };

        btnPreviewMix?.addEventListener('click', () => {
            if (!modalAudioPreview || !modalAudioPreview.src) {
                if (audioDrawer && audioDrawer.classList.contains('d-none')) {
                    audioDrawer.classList.remove('d-none');
                    loadCuratedTracks();
                }
                return;
            }
            if (modalAudioPreview.paused) {
                const startOffset = sliderAudioStart ? (parseFloat(sliderAudioStart.value) || 0) : 0;
                try { modalAudioPreview.currentTime = startOffset; } catch (_) {}
                modalAudioPreview.volume = (sliderMusicVol ? Number(sliderMusicVol.value) : 40) / 100;
                modalAudioPreview.play().then(() => {
                    updatePreviewMixButton(true);
                }).catch(() => {});
            } else {
                modalAudioPreview.pause();
                updatePreviewMixButton(false);
            }
        });

        if (previewVideo) {
            previewVideo.addEventListener('play', () => {
                if (modalAudioPreview && modalAudioPreview.src && (audioUrlInput?.value || (customAudioInput?.files && customAudioInput.files.length > 0))) {
                    const startOffset = sliderAudioStart ? (parseFloat(sliderAudioStart.value) || 0) : 0;
                    try {
                        modalAudioPreview.currentTime = startOffset + (previewVideo.currentTime % (modalAudioPreview.duration || 30));
                    } catch (_) {}
                    modalAudioPreview.volume = (sliderMusicVol ? Number(sliderMusicVol.value) : 40) / 100;
                    modalAudioPreview.play().then(() => updatePreviewMixButton(true)).catch(() => {});
                }
            });

            previewVideo.addEventListener('pause', () => {
                if (modalAudioPreview && !modalAudioPreview.paused) {
                    modalAudioPreview.pause();
                    updatePreviewMixButton(false);
                }
            });

            previewVideo.addEventListener('seeking', () => {
                if (modalAudioPreview && modalAudioPreview.src) {
                    const startOffset = sliderAudioStart ? (parseFloat(sliderAudioStart.value) || 0) : 0;
                    try {
                        modalAudioPreview.currentTime = startOffset + (previewVideo.currentTime % (modalAudioPreview.duration || 30));
                    } catch (_) {}
                }
            });
        }

        customAudioInput?.addEventListener('change', function () {
            const file = this.files?.[0];
            if (!file) return;

            if (file.size > 20 * 1024 * 1024) {
                alert('Audio file size exceeds 20MB limit.');
                this.value = '';
                return;
            }

            if (customAudioPrompt && customAudioSelected && customAudioFileName) {
                customAudioPrompt.classList.add('d-none');
                customAudioSelected.classList.remove('d-none');
                customAudioFileName.textContent = `${file.name} (${(file.size / (1024 * 1024)).toFixed(1)} MB)`;
            }

            const cleanName = file.name.replace(/\.[^/.]+$/, "");
            if (musicTitleInput) musicTitleInput.value = cleanName;
            if (audioUrlInput) audioUrlInput.value = ''; // Will upload via audio_file
            if (activeSoundLabel) activeSoundLabel.textContent = `Custom Audio: ${cleanName}`;
            if (dualControls) dualControls.classList.remove('d-none');
            if (audioDrawer) audioDrawer.classList.add('d-none');
            if (btnToggleAudioDrawerText) btnToggleAudioDrawerText.textContent = 'Change Music';

            try {
                if (!modalAudioPreview) {
                    modalAudioPreview = new Audio();
                    modalAudioPreview.addEventListener('ended', () => updatePreviewMixButton(false));
                    modalAudioPreview.addEventListener('pause', () => updatePreviewMixButton(false));
                    modalAudioPreview.addEventListener('play', () => updatePreviewMixButton(true));
                }
                modalAudioPreview.src = URL.createObjectURL(file);
                modalAudioPreview.volume = (sliderMusicVol ? Number(sliderMusicVol.value) : 40) / 100;
                modalAudioPreview.play().then(() => updatePreviewMixButton(true)).catch(() => {});
            } catch (_) {}
        });

        btnResetAudio?.addEventListener('click', () => {
            if (modalAudioPreview) {
                modalAudioPreview.pause();
                modalAudioPreview.removeAttribute('src');
            }
            updatePreviewMixButton(false);
            if (audioUrlInput) audioUrlInput.value = '';
            if (customAudioInput) customAudioInput.value = '';
            if (customAudioPrompt && customAudioSelected) {
                customAudioPrompt.classList.remove('d-none');
                customAudioSelected.classList.add('d-none');
            }
            if (musicTitleInput) musicTitleInput.value = 'Original Family Audio';
            if (activeSoundLabel) activeSoundLabel.textContent = 'Original Family Audio (Default)';
            if (dualControls) dualControls.classList.add('d-none');
            if (videoVolumeInput) videoVolumeInput.value = '100';
            if (musicVolumeInput) musicVolumeInput.value = '40';
            if (audioStartSecInput) audioStartSecInput.value = '0.0';
            if (sliderVideoVol) sliderVideoVol.value = '100';
            if (sliderMusicVol) sliderMusicVol.value = '40';
            if (sliderAudioStart) sliderAudioStart.value = '0.0';
            if (labelVideoVol) labelVideoVol.textContent = '100%';
            if (labelMusicVol) labelMusicVol.textContent = '40%';
            if (labelAudioStart) labelAudioStart.textContent = '0.0s';
            if (audioDrawer) audioDrawer.classList.add('d-none');
            if (btnToggleAudioDrawerText) btnToggleAudioDrawerText.textContent = 'Choose Music';
        });

        sliderVideoVol?.addEventListener('input', () => {
            const val = sliderVideoVol.value;
            if (labelVideoVol) labelVideoVol.textContent = `${val}%`;
            if (videoVolumeInput) videoVolumeInput.value = val;
            if (previewVideo) previewVideo.volume = Number(val) / 100;
        });

        sliderMusicVol?.addEventListener('input', () => {
            const val = sliderMusicVol.value;
            if (labelMusicVol) labelMusicVol.textContent = `${val}%`;
            if (musicVolumeInput) musicVolumeInput.value = val;
            if (modalAudioPreview) modalAudioPreview.volume = Number(val) / 100;
        });

        sliderAudioStart?.addEventListener('input', () => {
            const val = parseFloat(sliderAudioStart.value) || 0;
            if (labelAudioStart) labelAudioStart.textContent = `${val.toFixed(1)}s`;
            if (audioStartSecInput) audioStartSecInput.value = String(val.toFixed(1));
            if (modalAudioPreview) modalAudioPreview.currentTime = val;
        });

        // Clean up video & audio playback on modal hide
        const modalEl = document.getElementById('createReelModal');
        if (modalEl) {
            modalEl.addEventListener('hidden.bs.modal', () => {
                if (previewVideo) previewVideo.pause();
                if (modalAudioPreview) modalAudioPreview.pause();
            });
        }

        uploadForm.addEventListener('submit', async (e) => {
            e.preventDefault();

            const hasFile = fileInput && fileInput.files && fileInput.files.length > 0;
            const hasUrl = urlInput && urlInput.value.trim().length > 0;

            if (!hasFile && !hasUrl) {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'info',
                        title: 'Select a Video',
                        text: 'Please choose a video file or enter a video URL before publishing.',
                        confirmButtonColor: '#a31621'
                    });
                } else {
                    alert('Please choose a video file or enter a video URL before publishing.');
                }
                return;
            }

            // Ensure latest cover canvas frame is captured before creating FormData
            if (hasFile && previewVideo && previewVideo.videoWidth > 0) {
                updateCoverPreview();
            }

            const formData = new FormData(uploadForm);

            const progressWrapper = document.getElementById('reelUploadProgressWrapper');
            const progressBar = document.getElementById('reelUploadProgressBar');
            const statusText = document.getElementById('reelUploadStatusText');
            const percentText = document.getElementById('reelUploadPercentText');
            const sizeIndicator = document.getElementById('reelUploadSizeIndicator');
            const speedSubtext = document.getElementById('reelUploadSpeedSubtext');

            if (progressWrapper) {
                progressWrapper.classList.remove('d-none');
                if (progressBar) progressBar.style.width = '0%';
                if (percentText) percentText.textContent = '0%';
                if (statusText) statusText.innerHTML = '<i class="bi bi-cloud-arrow-up-fill text-primary"></i> Uploading video…';
                if (sizeIndicator) sizeIndicator.textContent = 'Preparing upload…';
                if (speedSubtext) speedSubtext.textContent = 'Please keep this window open';
            }

            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Publishing Reel...';
            }

            let uploadSucceeded = false;
            try {
                if (hasFile) {
                    const selectedFile = fileInput.files[0];
                    const detectedDur = (previewVideo && previewVideo.duration && isFinite(previewVideo.duration))
                        ? previewVideo.duration
                        : null;
                    // Fast path: files up to 40 MB skip the slow real-time re-encode unless they need trimming.
                    if (selectedFile && shouldOptimiseVideoOnDevice(selectedFile, { trimStart: 0, trimEnd: 90, originalDuration: detectedDur, fastPassBytes: 40 * 1024 * 1024 })) {
                        if (statusText) {
                            statusText.innerHTML = '<i class="bi bi-stars text-warning"></i> Optimising video for 4K clarity & fast upload…';
                        }
                        if (sizeIndicator) {
                            sizeIndicator.textContent = `Source ${(selectedFile.size / (1024 * 1024)).toFixed(1)} MB → Optimising…`;
                        }
                        const optResult = await compressVideoFile(selectedFile, {
                            trimStart: 0,
                            trimEnd: 90,
                            originalDuration: detectedDur,
                            onProgress: (pct) => {
                                const mappedPct = Math.min(40, Math.max(5, Math.round(pct * 0.4)));
                                if (progressBar) progressBar.style.width = `${mappedPct}%`;
                                if (percentText) percentText.textContent = `${mappedPct}%`;
                            }
                        });
                        if (optResult && optResult.compressed && optResult.file) {
                            formData.set('video_file', optResult.file, optResult.file.name || selectedFile.name || 'reel.mp4');
                        }
                    }
                }

                // Direct-to-R2 upload: send the video straight to storage, then post metadata only.
                // Any failure (R2 unconfigured, bucket CORS) silently falls back to the legacy server upload.
                const videoToSend = formData.get('video_file');
                if (hasFile && videoToSend instanceof File && videoToSend.size > 0) {
                    try {
                        const extGuess = (videoToSend.name.split('.').pop() || 'mp4').toLowerCase();
                        const ticketRes = await axios.get('/api/reels/presigned-url', { params: { ext: extGuess } });
                        const ticket = ticketRes.data?.ticket;
                        if (ticket?.upload_url && ticket?.public_url) {
                            if (statusText) statusText.innerHTML = '<i class="bi bi-cloud-arrow-up-fill text-primary"></i> Uploading video…';
                            await axios.put(ticket.upload_url, videoToSend, {
                                headers: { 'Content-Type': videoToSend.type || 'video/mp4' },
                                transformRequest: [(d) => d],
                                timeout: 300000,
                                onUploadProgress: (pe) => {
                                    if (!pe.total) return;
                                    const pct = Math.min(99, Math.round((pe.loaded * 100) / pe.total));
                                    if (progressBar) progressBar.style.width = `${pct}%`;
                                    if (percentText) percentText.textContent = `${pct}%`;
                                    if (sizeIndicator) sizeIndicator.textContent = `${(pe.loaded / 1048576).toFixed(1)} MB / ${(pe.total / 1048576).toFixed(1)} MB`;
                                }
                            });
                            formData.delete('video_file');
                            formData.set('video_url', ticket.public_url);
                        }
                    } catch (directErr) {
                        console.warn('[Reels] Direct upload unavailable, using server upload', directErr?.message);
                    }
                }

                const res = await axios.post('/api/reels/upload', formData, {
                    headers: { 'Content-Type': 'multipart/form-data' },
                    onUploadProgress: (progressEvent) => {
                        if (progressEvent.total) {
                            const percent = Math.min(100, Math.round((progressEvent.loaded * 100) / progressEvent.total));
                            if (progressBar) progressBar.style.width = `${percent}%`;
                            if (percentText) percentText.textContent = `${percent}%`;
                            const loadedMb = (progressEvent.loaded / (1024 * 1024)).toFixed(1);
                            const totalMb = (progressEvent.total / (1024 * 1024)).toFixed(1);
                            if (sizeIndicator) sizeIndicator.textContent = `${loadedMb} MB / ${totalMb} MB`;

                            if (percent < 100) {
                                if (statusText) statusText.innerHTML = '<i class="bi bi-cloud-arrow-up-fill text-primary"></i> Uploading video…';
                            } else {
                                if (statusText) statusText.innerHTML = '<span class="spinner-border spinner-border-sm text-primary me-1"></span> Processing & publishing reel…';
                                if (speedSubtext) speedSubtext.textContent = 'Finalising memory & notifying family…';
                            }
                        }
                    }
                });

                if (res.data?.status === 'success') {
                    uploadSucceeded = true;
                    if (progressBar) progressBar.style.width = '100%';
                    if (percentText) percentText.textContent = '100%';
                    if (statusText) statusText.innerHTML = '<i class="bi bi-check-circle-fill text-success"></i> Reel published!';
                    // Non-blocking toast: redirect immediately instead of waiting for a click.
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({ icon: 'success', title: 'Reel published! 🎉', toast: true, position: 'top', showConfirmButton: false, timer: 1500 });
                    }
                    window.location.href = `/reels?id=${res.data?.data?.id || ''}`;
                }
            } catch (error) {
                const errMsg = error.response?.data?.message || 'Failed to upload video reel.';
                if (typeof Swal !== 'undefined') {
                    Swal.fire({ icon: 'error', title: 'Upload Failed', text: errMsg });
                } else {
                    alert(errMsg);
                }
            } finally {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = '<i class="bi bi-camera-video-fill me-1"></i> Publish Reel';
                }
                if (progressWrapper && !uploadSucceeded) {
                    progressWrapper.classList.add('d-none');
                }
            }
        });
    }
}

function initFamilyReels() {
    if (!window.familyReelsPlayerInstance) {
        window.familyReelsPlayerInstance = new FamilyReelsPlayer();
    } else {
        window.familyReelsPlayerInstance.initCreateModal();
        window.familyReelsPlayerInstance.initTrayCards();
    }
    return window.familyReelsPlayerInstance;
}

window.initFamilyReels = initFamilyReels;

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initFamilyReels);
} else {
    initFamilyReels();
}

export default FamilyReelsPlayer;

