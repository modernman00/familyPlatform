import { getProfileWidgetsSummary, observeWidgetVisible } from './widgetsSummaryClient';

(function () {
    var root = document.getElementById('thenNowSection');
    if (!root) return;
    var list = root.querySelector('.then-now-timeline__list');
    var emptyEl = document.getElementById('thenNowEmptyState');
    var img = function (name) { return '/resources/images/post/' + encodeURIComponent(name || ''); };
    var imgVariant = function (name, ext) {
        var base = img(name);
        return base.replace(/\.(jpe?g|png|webp|avif)$/i, '.' + ext);
    };
    var fig = function (name, label, alt) {
        var f = document.createElement('figure');
        f.className = 'then-now-timeline__fig';
        var imgWrapper = document.createElement('div');
        imgWrapper.className = 'then-now-timeline__img-wrap vse-skeleton-surface';
        var pic = document.createElement('picture');
        pic.style.display = 'contents';
        var srcAvif = document.createElement('source');
        srcAvif.srcset = imgVariant(name, 'avif');
        srcAvif.type = 'image/avif';
        var srcWebp = document.createElement('source');
        srcWebp.srcset = imgVariant(name, 'webp');
        srcWebp.type = 'image/webp';
        var i = document.createElement('img');
        i.src = img(name); i.alt = alt; i.width = 120; i.height = 120; i.loading = 'lazy'; i.decoding = 'async';
        // Perf: stop the infinite shimmer once the image has settled (it previously ran forever).
        i.onload = function () { imgWrapper.classList.remove('vse-skeleton-surface'); };
        i.onerror = function () { imgWrapper.classList.remove('vse-skeleton-surface'); f.style.visibility = 'hidden'; };
        pic.appendChild(srcAvif);
        pic.appendChild(srcWebp);
        pic.appendChild(i);
        imgWrapper.appendChild(pic);
        var c = document.createElement('figcaption');
        c.textContent = label;
        f.appendChild(imgWrapper); f.appendChild(c);
        return f;
    };
    var loadThenNowTimeline = function () {
        fetch('/api/members/' + encodeURIComponent(root.getAttribute('data-member-id') || '') + '/then-now', { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (body) {
                var items = (body && body.data && Array.isArray(body.data.items)) ? body.data.items : [];
                if (!items.length) {
                    if (emptyEl) emptyEl.classList.remove('d-none');
                    root.classList.remove('d-none');
                    return;
                }
                items.forEach(function (it, idx) {
                    var beforeLbl = it.before_label || 'Then';
                    var afterLbl = it.after_label || 'Now';
                    var card = document.createElement('div');
                    card.className = 'then-now-timeline__pair position-relative';
                    card.setAttribute('role', 'button');
                    card.setAttribute('tabindex', '0');
                    card.setAttribute('aria-label', beforeLbl + ' ' + afterLbl + ' Expand — View Then & Now comparison');
                    card.title = 'Click to expand comparison';

                    card.appendChild(fig(it.before_img, beforeLbl, 'Then photo'));
                    card.appendChild(fig(it.after_img, afterLbl, 'Now photo'));

                    // Visual tap-to-expand badge overlay
                    var pill = document.createElement('div');
                    pill.className = 'then-now-timeline__expand-pill';
                    pill.innerHTML = '<span class="badge rounded-pill bg-dark bg-opacity-75 text-white shadow-sm d-inline-flex align-items-center gap-1" style="font-size: 0.72rem; padding: 4px 10px;"><i class="bi bi-arrows-angle-expand"></i> Expand</span>';
                    card.appendChild(pill);

                    card.addEventListener('click', function () {
                        if (typeof window.triggerHaptic === 'function') window.triggerHaptic('selection');
                        if (window.__expandThenNowTimeline) {
                            window.__expandThenNowTimeline(items, idx);
                        }
                    });

                    card.addEventListener('keydown', function (e) {
                        if (e.key === 'Enter' || e.key === ' ') {
                            e.preventDefault();
                            if (typeof window.triggerHaptic === 'function') window.triggerHaptic('selection');
                            if (window.__expandThenNowTimeline) {
                                window.__expandThenNowTimeline(items, idx);
                            }
                        }
                    });

                    list.appendChild(card);
                });
                root.classList.remove('d-none');
            })
            .catch(function () {
                if (emptyEl) emptyEl.classList.remove('d-none');
                root.classList.remove('d-none');
            });
    };

    observeWidgetVisible(root, loadThenNowTimeline);
})();

(function() {
    function loadSideWidgetHeritage() {
        const applyQuests = (data) => {
                if (data && data.stats) {
                    const score = data.stats.completeness_percentage || 0;
                    const badge = document.getElementById('sideWidgetScoreBadge');
                    const bar = document.getElementById('sideWidgetProgressBar');
                    if (badge) badge.textContent = score + '%';
                    if (bar) bar.style.width = score + '%';
                }
        };
        getProfileWidgetsSummary().then(summary => {
            if (summary && summary.lineage_quests) {
                applyQuests(summary.lineage_quests);
                return;
            }
            fetch('/api/lineage/quests')
                .then(res => res.json())
                .then(res => { if (res && res.status === 'success') applyQuests(res.data); })
                .catch(() => {});
        });

    }

    const initHeritage = () => {
        const el = document.getElementById('familyHeritageSection');
        if (el) observeWidgetVisible(el, loadSideWidgetHeritage);
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initHeritage);
    } else {
        initHeritage();
    }
})();

if (typeof window.onboardingChecklist !== 'function') {
    window.onboardingChecklist = function() {
        return {
            visible: false,
            isPreview: false,
            state: {
                completed: false,
                progress_percentage: 0,
                completed_count: 0,
                total_steps: 3,
                steps: {},
                invite_data: {}
            },

            isDone() {
                if (this.isPreview) return false;
                const total = this.state.total_steps || 3;
                return Boolean(this.state.completed || (typeof this.state.completed_count === 'number' && this.state.completed_count >= total));
            },

            async initState() {
                const urlParams = new URLSearchParams(window.location.search);
                if (urlParams.has('onboarding') && urlParams.get('onboarding') === 'reset') {
                    try {
                        localStorage.removeItem('fp_onboarding_dismissed');
                        sessionStorage.removeItem('fp_onboarding_minimized');
                        sessionStorage.removeItem('fp_onboarding_completed');
                    } catch (e) {}
                }

                if (urlParams.has('onboarding') && urlParams.get('onboarding') === 'preview') {
                    this.isPreview = true;
                }

                if (!this.isPreview && sessionStorage.getItem('fp_onboarding_completed') === 'true') {
                    this.visible = false;
                    return;
                }

                if (!this.isPreview && sessionStorage.getItem('fp_onboarding_minimized') === 'true') {
                    this.visible = false;
                    return;
                }

                try {
                    const summary = await getProfileWidgetsSummary();
                    let onboardingData = summary && summary.onboarding ? summary.onboarding : null;
                    if (!onboardingData) {
                        const response = await fetch('/api/onboarding/state', {
                            headers: { 'Accept': 'application/json' }
                        });
                        if (response.ok) {
                            const res = await response.json();
                            if (res.status === 'success' && res.data) {
                                onboardingData = res.data;
                            }
                        }
                    }
                    if (onboardingData) {
                        {
                            this.state = onboardingData;
                            if (this.isPreview) {
                                this.state.completed = false;
                                this.visible = true;
                                return;
                            }

                            if (this.isDone()) {
                                this.visible = false;
                                try {
                                    sessionStorage.setItem('fp_onboarding_completed', 'true');
                                } catch (e) {}
                            } else {
                                this.visible = true;
                            }
                        }
                    }
                } catch (e) {
                    console.warn('[Onboarding] Failed to load state:', e);
                }
            },

            async markStep(stepKey) {
                try {
                    const csrfToken = document.querySelector('meta[name="token"]')?.getAttribute('content') 
                                   || document.querySelector('input[name="token"]')?.value || '';
                    
                    const formData = new FormData();
                    formData.append('token', csrfToken);
                    formData.append('step', stepKey);

                    await fetch('/api/onboarding/step', {
                        method: 'POST',
                        body: formData,
                        headers: { 'Accept': 'application/json' }
                    });

                    if (this.state.steps && this.state.steps[stepKey]) {
                        this.state.steps[stepKey].done = true;
                        let count = 0;
                        for (const k in this.state.steps) {
                            if (this.state.steps[k]?.done) count++;
                        }
                        this.state.completed_count = count;
                        const total = this.state.total_steps || 3;
                        this.state.progress_percentage = Math.round((count / total) * 100);

                        if (count >= total) {
                            this.state.completed = true;
                            // Allow user to briefly register 3/3 completion, then completely disappear
                            setTimeout(() => {
                                this.visible = false;
                                try {
                                    sessionStorage.setItem('fp_onboarding_completed', 'true');
                                } catch (e) {}
                            }, 1000);
                        }
                    }
                } catch (err) {
                    console.error('[Onboarding] Error marking step:', err);
                }
            },

            openInviteModal() {
                this.markStep('invite_family');
                const modalEl = document.getElementById('inviteFamilyModal');
                if (modalEl && window.bootstrap?.Modal) {
                    const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
                    modal.show();
                }
            },

            async shareInvite() {
                const invite = this.state.invite_data;
                if (!invite) return;

                await this.markStep('invite_family');

                if (navigator.share) {
                    try {
                        await navigator.share({
                            title: `Join our ${invite.surname || 'Family'} Dynasty on FamilyPlatform`,
                            text: invite.invite_text,
                            url: invite.invite_url
                        });
                        return;
                    } catch (e) {
                        // User cancelled or unsupported, fallback to WhatsApp
                    }
                }

                // Fallback: Open WhatsApp directly
                window.open(invite.whatsapp_url, '_blank', 'noopener,noreferrer');
            },

            dismiss() {
                this.visible = false;
                try {
                    sessionStorage.setItem('fp_onboarding_minimized', 'true');
                } catch (e) {}
            }
        };
    };
}

if (typeof window.discoveryJourneyWidget !== 'function') {
    window.discoveryJourneyWidget = function() {
        return {
            visible: false,
            inWindow: false,
            showAllStudiosModal: false,
            completedCount: 0,
            totalMilestones: 15,
            progressPercentage: 0,
            accountAgeDays: 0,
            currentMilestone: {},
            milestones: [],

            async initDiscoveryState() {
                try {
                    if (localStorage.getItem('fp_discovery_dismissed') === 'true' || sessionStorage.getItem('fp_discovery_dismissed') === 'true') {
                        this.visible = false;
                        this.inWindow = false;
                        return;
                    }

                    const summary = await getProfileWidgetsSummary();
                    let d = summary && summary.discovery ? summary.discovery : null;
                    if (!d) {
                        const response = await fetch('/api/discovery/journey', {
                            headers: { 'Accept': 'application/json' }
                        });
                        if (response.ok) {
                            const res = await response.json();
                            if (res.status === 'success' && res.data) {
                                d = res.data;
                            }
                        }
                    }
                    if (d) {
                        {
                            this.accountAgeDays = d.account_age_days || 0;
                            this.inWindow = Boolean(d.is_in_discovery_window);
                            this.completedCount = d.completed_count || 0;
                            this.totalMilestones = d.total_milestones || 15;
                            this.progressPercentage = d.progress_percentage || 0;
                            this.currentMilestone = d.current_milestone || {};
                            this.milestones = d.milestones || [];

                            // Strictly visible ONLY if within 60-day window and not all milestones completed
                            if (this.inWindow && this.completedCount < this.totalMilestones) {
                                this.visible = true;
                            } else {
                                this.visible = false;
                            }
                        }
                    }
                } catch (e) {
                    console.warn('[DiscoveryJourney] Error loading state:', e);
                }
            },

            async launchStudio(milestone) {
                if (!milestone || !milestone.key) return;

                try {
                    const csrfToken = document.querySelector('meta[name="token"]')?.getAttribute('content') 
                                   || document.querySelector('input[name="token"]')?.value || '';
                    
                    const formData = new FormData();
                    formData.append('token', csrfToken);
                    formData.append('feature_key', milestone.key);

                    // Fire and forget fast-forward logging
                    fetch('/api/discovery/fast-forward', {
                        method: 'POST',
                        body: formData,
                        headers: { 'Accept': 'application/json' }
                    }).catch(() => {});
                } catch (err) {}
            },

            closeStudiosModal() {
                this.showAllStudiosModal = false;
            },

            dismissWidget() {
                this.visible = false;
                this.inWindow = false;
                try {
                    localStorage.setItem('fp_discovery_dismissed', 'true');
                    sessionStorage.setItem('fp_discovery_dismissed', 'true');
                } catch (e) {}
            }
        };
    };
}

if (typeof window.memoriesMilestonesWidget !== 'function') {
    window.memoriesMilestonesWidget = function(widgetId) {
        return {
            widgetId: widgetId || 'memoriesWidgetDesktop',
            loading: true,
            loaded: false,
            memories: [],
            milestones: [],

            initWidget() {
                if (this.$el) {
                    observeWidgetVisible(this.$el, () => this.loadData());
                } else {
                    this.loadData();
                }
            },

            tiltCard(event) {
                if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
                const el = event.currentTarget;
                if (!el) return;
                const rect = el.getBoundingClientRect();
                const relX = ((event.clientX - rect.left) / Math.max(rect.width, 1)) * 2 - 1;
                const relY = ((event.clientY - rect.top) / Math.max(rect.height, 1)) * 2 - 1;
                const rotX = (-relY * 4.2).toFixed(2);
                const rotY = (relX * 4.2).toFixed(2);
                el.style.transform = `rotateX(${rotX}deg) rotateY(${rotY}deg) translateZ(2px)`;
            },

            resetTilt(event) {
                const el = event.currentTarget;
                if (el) {
                    el.style.transform = '';
                }
            },

            formatMemoryMessage(raw) {
                const text = String(raw || '')
                    .replace(/\[style:[a-z0-9_]+\]\s*/gi, '')
                    .replace(/(?:\/resources\/(?:videos|images|audio|profile)|\/public\/uploads)\/[^\s"'<>]+/gi, '')
                    .replace(/\bpost_vid_[a-zA-Z0-9_\-.]+\.(?:mp4|webm|ogg|mov|m4v|m3u8)(?:\?[^\s"'<>#]*)?(?:#t=[0-9.,]+)?(?=\s|$)/gi, '')
                    .trim();
                if (!text) return '';
                const esc = (s) => String(s)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
                const cfg = window.ATG_LIVING_EMOJIS;
                let knownIds = null;
                if (cfg && Array.isArray(cfg.catalog) && cfg.catalog.length > 0) {
                    knownIds = new Set();
                    const toneable = new Set(cfg.toneable || []);
                    cfg.catalog.forEach((e) => {
                        knownIds.add(e.id);
                        if (toneable.has(e.id)) {
                            (cfg.tones || []).forEach((t) => knownIds.add(e.id.replace(/_3d$/, '_' + t + '_3d')));
                        }
                    });
                }
                const titleFor = (id) => {
                    const base = id.replace(/_(medium_light|medium_dark|light|medium|dark)_3d$/i, '_3d');
                    if (cfg && Array.isArray(cfg.catalog)) {
                        const hit = cfg.catalog.find((e) => e.id === base || e.id === id);
                        if (hit && hit.title) return esc(hit.title);
                    }
                    return esc(base.replace(/_3d$/i, '').split('_').filter(Boolean).map((w) => w.charAt(0).toUpperCase() + w.slice(1)).join(' ') || id);
                };
                return esc(text)
                    .replace(/:me_(hello|laugh|wow|love|nod|dance|point|clap)@([A-Za-z0-9_-]{1,64}):/gi, (_, reaction, uid) => {
                        const r = String(reaction).toLowerCase();
                        return '<img src="/api/emoji/avatar-sticker/' + encodeURIComponent(uid) + '/' + encodeURIComponent(r) + '?v=live2" alt="Avatar sticker: ' + esc(r) + '" width="24" height="24" class="atg-3d-emoji" style="vertical-align:middle;margin:0 2px;">';
                    })
                    .replace(/:([a-z0-9_]+_3d):/gi, (full, rawId) => {
                        const id = String(rawId).toLowerCase();
                        if (knownIds && !knownIds.has(id)) return full;
                        return '<img src="/public/img/emoji/' + id + '.svg?v=20261107a" onerror="if(!this.dataset.fb){this.dataset.fb=\'1\';this.src=\'/img/emoji/' + id + '.svg?v=20261107a\';}" alt="' + titleFor(id) + '" width="20" height="20" class="atg-3d-emoji" style="vertical-align:middle;margin:0 2px;">';
                    });
            },

            async loadData() {
                this.loading = true;
                try {
                    const summary = await getProfileWidgetsSummary();
                    let memData = summary && summary.memories ? summary.memories : null;
                    if (!memData) {
                        const response = await fetch('/api/memories/today', {
                            headers: { 'Accept': 'application/json' }
                        });
                        if (!response.ok) throw new Error('Failed to fetch memories');
                        const result = await response.json();
                        if (result.status === 'success' && result.data) {
                            memData = result.data;
                        }
                    }
                    if (memData) {
                        this.memories = memData.memories || [];
                        this.milestones = memData.milestones || [];
                    }
                } catch (err) {
                    console.warn('[MemoriesWidget] Load error:', err);
                } finally {
                    this.loading = false;
                    this.loaded = true;
                }
            }
        };
    };
}

function weeklyReelPlayer(reelId, scenes, audioUrl) {
    return {
        reelId: reelId,
        scenes: Array.isArray(scenes) ? scenes : [],
        audioUrl: audioUrl || '',
        aspectRatio: '16:9',
        isPlaying: true,
        sfxEnabled: false,
        isExporting: false,
        visible: true,
        elapsedMs: 0,
        totalMs: 30000,
        sceneTimings: [],
        lastSceneIdx: -1,
        lastFrameTs: null,
        rafId: null,
        audioCtx: null,
        imageCache: {},
        timecodeLabel: '00.0s',

        init() {
            if (!this.scenes.length) return;
            this.buildTimings();
            this.preloadImages();
            this.$nextTick(() => {
                this.resizeCanvas();
                window.addEventListener('resize', () => this.resizeCanvas());
                this.startLoop();
            });
        },

        buildTimings() {
            let cursor = 0;
            this.sceneTimings = this.scenes.map((s, idx) => {
                const dur = Math.max(2500, ((Number(s.duration) || 5) * 1000));
                const entry = { idx, start: cursor, end: cursor + dur, dur, scene: s };
                cursor += dur;
                return entry;
            });
            this.totalMs = Math.max(1000, cursor);
        },

        safeMediaUrl(url) {
            if (!url || typeof url !== 'string') return '';
            const trimmed = url.trim();
            if (trimmed.startsWith('/') && !trimmed.startsWith('//')) return trimmed;
            if (trimmed.startsWith('https://') || trimmed.startsWith('http://')) return trimmed;
            return '';
        },

        preloadImages() {
            this.scenes.forEach((s) => {
                const url = this.safeMediaUrl(s.image_url);
                if (url && !this.imageCache[url]) {
                    const img = new Image();
                    img.crossOrigin = 'anonymous';
                    img.src = url;
                    this.imageCache[url] = img;
                }
            });
        },

        setAspectRatio(ratio) {
            this.aspectRatio = ratio === '9:16' ? '9:16' : '16:9';
            this.$nextTick(() => {
                this.resizeCanvas();
                this.renderFrame(this.elapsedMs);
            });
        },

        resizeCanvas() {
            const canvas = this.$refs.motionCanvas;
            if (!canvas) return;
            if (this.aspectRatio === '9:16') {
                canvas.width = 720;
                canvas.height = 1280;
            } else {
                canvas.width = 1280;
                canvas.height = 720;
            }
        },

        playChime(freq = 480, dur = 0.12) {
            if (!this.sfxEnabled) return;
            try {
                if (!this.audioCtx) {
                    this.audioCtx = new (window.AudioContext || window.webkitAudioContext)();
                }
                if (this.audioCtx.state === 'suspended') {
                    this.audioCtx.resume();
                }
                const osc = this.audioCtx.createOscillator();
                const gain = this.audioCtx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(freq, this.audioCtx.currentTime);
                osc.frequency.exponentialRampToValueAtTime(freq * 1.16, this.audioCtx.currentTime + dur);
                gain.gain.setValueAtTime(0.045, this.audioCtx.currentTime);
                gain.gain.exponentialRampToValueAtTime(0.001, this.audioCtx.currentTime + dur);
                osc.connect(gain);
                gain.connect(this.audioCtx.destination);
                osc.start();
                osc.stop(this.audioCtx.currentTime + dur);
            } catch (_) {}
        },

        toggleSfx() {
            this.sfxEnabled = !this.sfxEnabled;
            if (this.sfxEnabled) {
                this.playChime(587.33, 0.14);
                if (this.$refs.audioTrack && this.isPlaying) {
                    this.$refs.audioTrack.play().catch(() => {});
                }
            } else if (this.$refs.audioTrack) {
                this.$refs.audioTrack.pause();
            }
        },

        togglePlay() {
            this.isPlaying = !this.isPlaying;
            if (this.$refs.audioTrack) {
                if (this.isPlaying && this.sfxEnabled) {
                    this.$refs.audioTrack.play().catch(() => {});
                } else {
                    this.$refs.audioTrack.pause();
                }
            }
        },

        prevScene() {
            const cur = this.sceneTimings.find(t => this.elapsedMs >= t.start && this.elapsedMs < t.end) || this.sceneTimings[0];
            const prevIdx = Math.max(0, (cur ? cur.idx : 0) - 1);
            this.elapsedMs = this.sceneTimings[prevIdx].start + 10;
            this.lastSceneIdx = -1;
            this.renderFrame(this.elapsedMs);
        },

        nextScene() {
            const cur = this.sceneTimings.find(t => this.elapsedMs >= t.start && this.elapsedMs < t.end) || this.sceneTimings[0];
            const nextIdx = ((cur ? cur.idx : 0) + 1) % this.sceneTimings.length;
            this.elapsedMs = this.sceneTimings[nextIdx].start + 10;
            this.lastSceneIdx = -1;
            this.renderFrame(this.elapsedMs);
        },

        startLoop() {
            const tick = (ts) => {
                if (!this.visible) return;
                if (this.lastFrameTs === null) this.lastFrameTs = ts;
                const dt = Math.min(100, ts - this.lastFrameTs);
                this.lastFrameTs = ts;
                if (this.isPlaying) {
                    this.elapsedMs += dt;
                    if (this.elapsedMs >= this.totalMs) {
                        this.elapsedMs = 0;
                        this.lastSceneIdx = -1;
                    }
                    this.renderFrame(this.elapsedMs);
                }
                this.rafId = requestAnimationFrame(tick);
            };
            this.rafId = requestAnimationFrame(tick);
        },

        clamp01(v) { return Math.max(0, Math.min(1, v)); },
        springOut(t) {
            const x = this.clamp01(t);
            const c4 = (2 * Math.PI) / 3;
            return x === 0 ? 0 : x === 1 ? 1 : Math.pow(2, -10 * x) * Math.sin((x * 10 - 0.75) * c4) + 1;
        },
        easeOutCubic(t) {
            const x = this.clamp01(t);
            return 1 - Math.pow(1 - x, 3);
        },

        wrapLines(ctx, text, maxWidth) {
            const words = String(text || '').split(/\s+/);
            const lines = [];
            let line = '';
            for (const word of words) {
                const test = line ? line + ' ' + word : word;
                if (ctx.measureText(test).width > maxWidth && line) {
                    lines.push(line);
                    line = word;
                } else {
                    line = test;
                }
            }
            if (line) lines.push(line);
            return lines;
        },

        renderFrame(ms) {
            const canvas = this.$refs.motionCanvas;
            if (!canvas) return;
            const ctx = canvas.getContext('2d');
            const w = canvas.width;
            const h = canvas.height;
            const isVertical = h > w;

            const current = this.sceneTimings.find(t => ms >= t.start && ms < t.end) || this.sceneTimings[this.sceneTimings.length - 1];
            if (!current) return;

            if (current.idx !== this.lastSceneIdx) {
                this.lastSceneIdx = current.idx;
                this.playChime(440 + current.idx * 55, 0.12);
            }

            const s = current.scene;
            const localMs = ms - current.start;
            const accent = s.accent || '#38bdf8';

            // Background
            const grad = ctx.createLinearGradient(0, 0, w, h);
            grad.addColorStop(0, '#0b1120');
            grad.addColorStop(1, '#1e1b4b');
            ctx.fillStyle = grad;
            ctx.fillRect(0, 0, w, h);

            const drift = Math.sin(ms * 0.0012) * 35;
            const g1 = ctx.createRadialGradient(w * 0.25 + drift, h * 0.25, 20, w * 0.25 + drift, h * 0.25, w * 0.55);
            g1.addColorStop(0, accent + '38');
            g1.addColorStop(1, 'transparent');
            ctx.fillStyle = g1;
            ctx.fillRect(0, 0, w, h);

            const pad = isVertical ? 44 : 56;

            // Render by scene type
            if (s.type === 'fun_fact_intro' || s.type === 'intro') {
                const pop = this.springOut(localMs / 850);
                const countTarget = Number(s.stat_value || 0);
                const countNow = Math.round(countTarget * this.easeOutCubic((localMs - 550) / 1300));
                ctx.save();
                ctx.translate(w / 2, h / 2);
                ctx.scale(0.88 + 0.12 * pop, 0.88 + 0.12 * pop);
                ctx.globalAlpha = this.clamp01(localMs / 350);
                ctx.textAlign = 'center';

                ctx.fillStyle = '#fcd34d';
                ctx.font = `700 ${isVertical ? 26 : 28}px system-ui, sans-serif`;
                ctx.fillText(s.badge || 'WEEKLY FAMILY FUN FACTS', 0, isVertical ? -220 : -145);

                ctx.fillStyle = '#ffffff';
                ctx.font = `800 ${isVertical ? 58 : 60}px system-ui, sans-serif`;
                const titleLines = this.wrapLines(ctx, s.title || 'Our Family Week in Numbers', w - pad * 2);
                const titleLineH = 68;
                const titleStartY = isVertical ? -135 : -75;
                titleLines.forEach((ln, i) => ctx.fillText(ln, 0, titleStartY + i * titleLineH));

                if (countTarget > 0) {
                    ctx.fillStyle = '#38bdf8';
                    ctx.font = `800 ${isVertical ? 156 : 148}px system-ui, sans-serif`;
                    ctx.fillText(String(countNow), 0, isVertical ? 110 : 85);
                    ctx.fillStyle = '#e2e8f0';
                    ctx.font = `600 ${isVertical ? 34 : 34}px system-ui, sans-serif`;
                    const capLines = this.wrapLines(ctx, s.caption || '', w - pad * 2);
                    capLines.slice(0, 2).forEach((ln, i) => ctx.fillText(ln, 0, (isVertical ? 185 : 150) + i * 42));
                } else {
                    ctx.fillStyle = '#cbd5e1';
                    ctx.font = `500 ${isVertical ? 34 : 34}px system-ui, sans-serif`;
                    const capLines = this.wrapLines(ctx, s.caption || s.subtitle || '', w - pad * 2);
                    capLines.slice(0, 3).forEach((ln, i) => ctx.fillText(ln, 0, (isVertical ? 80 : 65) + i * 44));
                }
                ctx.restore();
            } else if (s.type === 'fun_fact_leaderboard') {
                ctx.save();
                ctx.globalAlpha = this.easeOutCubic(localMs / 500);
                ctx.textAlign = 'left';
                ctx.fillStyle = '#7dd3fc';
                ctx.font = `700 ${isVertical ? 26 : 26}px system-ui, sans-serif`;
                ctx.fillText(s.badge || 'FUN FACT #1', pad, pad + 26);

                ctx.fillStyle = '#ffffff';
                ctx.font = `800 ${isVertical ? 46 : 46}px system-ui, sans-serif`;
                const lines = this.wrapLines(ctx, s.title || '', w - pad * 2);
                const titleLineH = 56;
                lines.forEach((ln, i) => ctx.fillText(ln, pad, pad + 88 + i * titleLineH));

                ctx.fillStyle = '#cbd5e1';
                ctx.font = `400 ${isVertical ? 28 : 28}px system-ui, sans-serif`;
                const subLines = this.wrapLines(ctx, s.subtitle || '', w - pad * 2);
                const subStartY = pad + 88 + lines.length * titleLineH + 8;
                subLines.slice(0, 2).forEach((ln, i) => ctx.fillText(ln, pad, subStartY + i * 36));

                const lb = Array.isArray(s.leaderboard) ? s.leaderboard : [];
                const maxPosts = Math.max(1, ...lb.map(b => Number(b.posts || 1)));
                const subEndY = subStartY + Math.min(2, subLines.length) * 36;
                const startY = isVertical ? Math.max(410, subEndY + 56) : Math.max(295, subEndY + 34);
                const rowStep = isVertical ? 210 : 120;
                const barH = isVertical ? 72 : 60;
                const colors = ['#f59e0b', '#38bdf8', '#a78bfa'];
                lb.forEach((b, idx) => {
                    const y = startY + idx * rowStep;
                    const prog = this.springOut((localMs - 300 - idx * 180) / 850);
                    const barAreaW = isVertical ? (w - pad * 2) : (w - pad * 2 - 330);
                    const barX = isVertical ? pad : (pad + 310);
                    const barY = isVertical ? (y + 42) : y;
                    const targetW = Math.max(36, (Number(b.posts || 0) / maxPosts) * barAreaW * prog);

                    ctx.fillStyle = '#f8fafc';
                    ctx.font = `600 ${isVertical ? 34 : 32}px system-ui, sans-serif`;
                    ctx.fillText(String(b.name || 'Member'), pad, y + (isVertical ? 18 : 40));

                    ctx.fillStyle = 'rgba(255,255,255,0.09)';
                    ctx.beginPath();
                    ctx.roundRect(barX, barY, barAreaW, barH, 14);
                    ctx.fill();

                    ctx.fillStyle = colors[idx % colors.length];
                    ctx.beginPath();
                    ctx.roundRect(barX, barY, targetW, barH, 14);
                    ctx.fill();

                    ctx.fillStyle = '#ffffff';
                    ctx.font = `700 ${isVertical ? 28 : 26}px system-ui, sans-serif`;
                    ctx.fillText(`${b.posts || 0} posts`, barX + 18, barY + (isVertical ? 46 : 39));
                });
                ctx.restore();
            } else if (s.type === 'fun_fact_golden_hour') {
                ctx.save();
                ctx.globalAlpha = this.easeOutCubic(localMs / 500);
                ctx.textAlign = 'left';
                ctx.fillStyle = '#fcd34d';
                ctx.font = `700 ${isVertical ? 26 : 26}px system-ui, sans-serif`;
                ctx.fillText(s.badge || 'FUN FACT #2', pad, pad + 26);

                ctx.fillStyle = '#ffffff';
                ctx.font = `800 ${isVertical ? 46 : 46}px system-ui, sans-serif`;
                const lines = this.wrapLines(ctx, s.title || '', w - pad * 2);
                const titleLineH = 56;
                lines.forEach((ln, i) => ctx.fillText(ln, pad, pad + 88 + i * titleLineH));

                ctx.fillStyle = '#cbd5e1';
                ctx.font = `400 ${isVertical ? 28 : 28}px system-ui, sans-serif`;
                const subLines = this.wrapLines(ctx, s.subtitle || '', w - pad * 2);
                const subStartY = pad + 88 + lines.length * titleLineH + 8;
                subLines.slice(0, 2).forEach((ln, i) => ctx.fillText(ln, pad, subStartY + i * 36));

                const daily = s.daily_counts || { Mon: 1, Tue: 1, Wed: 2, Thu: 2, Fri: 3, Sat: 2, Sun: 4 };
                const keys = Object.keys(daily);
                const maxV = Math.max(1, ...Object.values(daily).map(Number));
                const baseY = h - (isVertical ? 150 : 82);
                const maxH = isVertical ? 480 : 240;
                const colW = (w - pad * 2) / keys.length;
                const goldenShort = String(s.golden_day || 'Sunday').slice(0, 3);

                keys.forEach((day, idx) => {
                    const val = Number(daily[day] || 0);
                    const p = this.springOut((localMs - 250 - idx * 80) / 800);
                    const bh = Math.max(16, (val / maxV) * maxH * p);
                    const x = pad + idx * colW + 8;
                    const bw = colW - 16;
                    const isPeak = day === goldenShort;

                    ctx.fillStyle = isPeak ? '#f59e0b' : 'rgba(148, 163, 184, 0.35)';
                    ctx.beginPath();
                    ctx.roundRect(x, baseY - bh, bw, bh, 10);
                    ctx.fill();

                    if (isPeak && p > 0.6) {
                        ctx.fillStyle = '#fcd34d';
                        ctx.font = `700 ${isVertical ? 22 : 22}px system-ui, sans-serif`;
                        ctx.textAlign = 'center';
                        ctx.fillText('★ PEAK', x + bw / 2, baseY - bh - 16);
                    }
                    ctx.fillStyle = isPeak ? '#ffffff' : '#94a3b8';
                    ctx.font = isPeak ? `700 ${isVertical ? 26 : 26}px system-ui, sans-serif` : `500 ${isVertical ? 24 : 24}px system-ui, sans-serif`;
                    ctx.textAlign = 'center';
                    ctx.fillText(day, x + bw / 2, baseY + 38);
                });
                ctx.restore();
            } else if (s.type === 'fun_fact_most_loved') {
                const cardPop = this.springOut((localMs - 200) / 800);
                ctx.save();
                ctx.globalAlpha = this.easeOutCubic(localMs / 500);
                ctx.textAlign = 'left';
                ctx.fillStyle = '#fda4af';
                ctx.font = `700 ${isVertical ? 26 : 26}px system-ui, sans-serif`;
                ctx.fillText(s.badge || 'FUN FACT #3', pad, pad + 26);

                ctx.fillStyle = '#ffffff';
                ctx.font = `800 ${isVertical ? 46 : 46}px system-ui, sans-serif`;
                const tLines = this.wrapLines(ctx, s.title || '', w - pad * 2);
                tLines.forEach((ln, i) => ctx.fillText(ln, pad, pad + 88 + i * 56));

                ctx.save();
                ctx.translate(w / 2, h / 2 + (isVertical ? 80 : 85));
                ctx.scale(0.92 + 0.08 * cardPop, 0.92 + 0.08 * cardPop);
                const cw = w - pad * 2;
                const ch = isVertical ? 460 : 290;
                ctx.fillStyle = 'rgba(255,255,255,0.08)';
                ctx.strokeStyle = 'rgba(255,255,255,0.22)';
                ctx.lineWidth = 2;
                ctx.beginPath();
                ctx.roundRect(-cw / 2, -ch / 2, cw, ch, 22);
                ctx.fill();
                ctx.stroke();

                ctx.fillStyle = '#fcd34d';
                ctx.font = `700 ${isVertical ? 22 : 22}px system-ui, sans-serif`;
                ctx.fillText(`MOST CELEBRATED POST  •  ${String(s.quote_author || 'Family').toUpperCase()}`, -cw / 2 + 34, -ch / 2 + 50);

                ctx.fillStyle = '#ffffff';
                ctx.font = `600 ${isVertical ? 34 : 36}px system-ui, sans-serif`;
                const qLines = this.wrapLines(ctx, `“${s.quote_text || ''}”`, cw - 68);
                const maxQuoteLines = isVertical ? 5 : 3;
                qLines.slice(0, maxQuoteLines).forEach((ln, i) => ctx.fillText(ln, -cw / 2 + 34, -ch / 2 + 108 + i * 46));

                ctx.fillStyle = '#fda4af';
                ctx.font = `700 ${isVertical ? 26 : 26}px system-ui, sans-serif`;
                ctx.fillText(`❤️ ${s.quote_likes || 0} reactions   •   💬 ${s.quote_comments || 0} replies`, -cw / 2 + 34, ch / 2 - 36);
                ctx.restore();
                ctx.restore();
            } else if (s.type === 'photo' || s.type === 'sanctuary' || s.type === 'milestone') {
                const url = this.safeMediaUrl(s.image_url);
                const img = url ? this.imageCache[url] : null;
                const zoom = 1 + 0.08 * (localMs / current.dur);
                if (img && img.complete && img.naturalWidth > 0) {
                    const scale = Math.max(w / img.naturalWidth, h / img.naturalHeight) * zoom;
                    const dw = img.naturalWidth * scale;
                    const dh = img.naturalHeight * scale;
                    ctx.drawImage(img, (w - dw) / 2, (h - dh) / 2, dw, dh);
                }
                const shade = ctx.createLinearGradient(0, h * 0.45, 0, h);
                shade.addColorStop(0, 'rgba(0,0,0,0.1)');
                shade.addColorStop(1, 'rgba(0,0,0,0.84)');
                ctx.fillStyle = shade;
                ctx.fillRect(0, 0, w, h);

                ctx.save();
                ctx.globalAlpha = this.easeOutCubic(localMs / 500);
                ctx.textAlign = 'left';
                if (s.author) {
                    ctx.fillStyle = '#fcd34d';
                    ctx.font = `700 ${isVertical ? 24 : 24}px system-ui, sans-serif`;
                    ctx.fillText(`SHARED BY ${String(s.author).toUpperCase()}`, pad, h - (isVertical ? 175 : 150));
                }
                ctx.fillStyle = '#ffffff';
                ctx.font = `700 ${isVertical ? 38 : 38}px system-ui, sans-serif`;
                const cLines = this.wrapLines(ctx, s.caption || s.title || '', w - pad * 2);
                cLines.slice(0, 2).forEach((ln, i) => ctx.fillText(ln, pad, h - (isVertical ? 120 : 100) + i * 48));
                ctx.restore();
            } else {
                // Outro
                const pop = this.springOut(localMs / 800);
                ctx.save();
                ctx.translate(w / 2, h / 2);
                ctx.scale(0.9 + 0.1 * pop, 0.9 + 0.1 * pop);
                ctx.globalAlpha = this.clamp01(localMs / 400);
                ctx.textAlign = 'center';
                ctx.fillStyle = '#fcd34d';
                ctx.font = `700 ${isVertical ? 26 : 26}px system-ui, sans-serif`;
                ctx.fillText(s.badge || 'READY FOR THE FAMILY FEED', 0, -110);
                ctx.fillStyle = '#ffffff';
                ctx.font = `800 ${isVertical ? 54 : 56}px system-ui, sans-serif`;
                const oLines = this.wrapLines(ctx, s.title || 'One Family. Endless Love.', w - pad * 2);
                oLines.slice(0, 2).forEach((ln, i) => ctx.fillText(ln, 0, -35 + i * 64));
                ctx.fillStyle = '#cbd5e1';
                ctx.font = `400 ${isVertical ? 30 : 32}px system-ui, sans-serif`;
                const sLines = this.wrapLines(ctx, s.subtitle || '', w - pad * 2);
                sLines.slice(0, 2).forEach((ln, i) => ctx.fillText(ln, 0, (oLines.length > 1 ? 85 : 40) + i * 40));
                ctx.restore();
            }

            // Bottom progress bar
            ctx.fillStyle = 'rgba(255,255,255,0.16)';
            ctx.fillRect(0, h - 6, w, 6);
            ctx.fillStyle = accent;
            ctx.fillRect(0, h - 6, (ms / this.totalMs) * w, 6);

            this.timecodeLabel = (ms / 1000).toFixed(1).padStart(4, '0') + 's';
        },

        async exportVideo(event) {
            const btn = event?.currentTarget || event?.target;
            const canvas = this.$refs.motionCanvas;
            if (!canvas || typeof canvas.captureStream !== 'function' || typeof MediaRecorder === 'undefined') {
                alert('Video export requires a modern browser supporting MediaRecorder.');
                return;
            }
            if (window.ScoreTenantSpinner) window.ScoreTenantSpinner.start(btn);
            this.isExporting = true;
            try {
                const stream = canvas.captureStream(30);
                const mimeType = MediaRecorder.isTypeSupported('video/webm;codecs=vp9') ? 'video/webm;codecs=vp9' : 'video/webm';
                const recorder = new MediaRecorder(stream, { mimeType });
                const chunks = [];
                recorder.ondataavailable = (e) => { if (e.data && e.data.size > 0) chunks.push(e.data); };
                recorder.onstop = () => {
                    const blob = new Blob(chunks, { type: mimeType });
                    const url = URL.createObjectURL(blob);
                    const a = document.createElement('a');
                    a.href = url;
                    a.download = `family-fun-facts-${this.aspectRatio.replace(':', 'x')}.webm`;
                    a.click();
                    URL.revokeObjectURL(url);
                    this.isExporting = false;
                    if (window.ScoreTenantSpinner) window.ScoreTenantSpinner.stop(btn);
                };
                this.elapsedMs = 0;
                this.lastSceneIdx = -1;
                this.isPlaying = true;
                recorder.start();
                setTimeout(() => {
                    if (recorder.state === 'recording') recorder.stop();
                }, Math.min(this.totalMs, 15000));
            } catch (err) {
                this.isExporting = false;
                if (window.ScoreTenantSpinner) window.ScoreTenantSpinner.stop(btn);
            }
        },

        async regenerateReel(event) {
            const btn = event?.currentTarget || event?.target;
            if (window.ScoreTenantSpinner) window.ScoreTenantSpinner.start(btn);
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ||
                              document.querySelector('input[name="token"]')?.value || '';
            try {
                const res = await fetch('/api/weekly-reel/generate', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                    body: JSON.stringify({ token: csrfToken })
                });
                const data = await res.json();
                if (window.ScoreTenantSpinner) window.ScoreTenantSpinner.stop(btn);
                if (data && data.success) {
                    window.location.reload();
                } else {
                    alert(data?.error || 'Could not refresh weekly fun facts.');
                }
            } catch (e) {
                if (window.ScoreTenantSpinner) window.ScoreTenantSpinner.stop(btn);
            }
        },

        async approveReel(event) {
            const btn = event?.currentTarget || event?.target;
            if (window.ScoreTenantSpinner) window.ScoreTenantSpinner.start(btn);
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ||
                              document.querySelector('input[name="token"]')?.value || '';
            try {
                const response = await fetch('/api/weekly-reel/approve', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                    body: JSON.stringify({
                        reel_id: this.reelId,
                        aspect_ratio: this.aspectRatio,
                        token: csrfToken
                    })
                });
                const data = await response.json();
                if (window.ScoreTenantSpinner) window.ScoreTenantSpinner.stop(btn);

                if (data.success) {
                    this.visible = false;
                    if (this.rafId) cancelAnimationFrame(this.rafId);
                    if (this.$refs.audioTrack) this.$refs.audioTrack.pause();
                    window.dispatchEvent(new CustomEvent('fp:feed-refresh'));
                    if (window.Swal) {
                        Swal.fire({
                            title: 'Fun Facts Published!',
                            text: 'Your Weekly Family Fun Facts presentation has been shared to the feed and Reels tray.',
                            icon: 'success',
                            confirmButtonColor: '#16a34a'
                        });
                    }
                } else {
                    alert(data.error || 'Failed to approve weekly fun facts. Please try again.');
                }
            } catch (err) {
                if (window.ScoreTenantSpinner) window.ScoreTenantSpinner.stop(btn);
                alert('A network error occurred. Please try again.');
            }
        },

        async dismissReel() {
            if (!confirm('Would you like to dismiss this week’s fun-facts recap?')) return;
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ||
                              document.querySelector('input[name="token"]')?.value || '';
            try {
                await fetch('/api/weekly-reel/dismiss', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                    body: JSON.stringify({ reel_id: this.reelId, token: csrfToken })
                });
            } catch (e) {}
            this.visible = false;
            if (this.rafId) cancelAnimationFrame(this.rafId);
            if (this.$refs.audioTrack) this.$refs.audioTrack.pause();
        }
    };
}

window.dailyFamilySparkWidget = function dailyFamilySparkWidget() {
  return {
    loading: true,
    loaded: false,
    errorMessage: '',
    spark: null,
    showReplies: true,
    votingOption: null,
    submittingReply: false,
    replyText: '',
    editingReplyId: null,
    editReplyText: '',
    savingEditReplyId: null,
    deletingReplyId: null,
    sparkFamilyRoster: [],
    sparkMentionOpen: false,
    sparkMentionMatches: [],
    sparkMentionIndex: 0,
    sparkEmojiOpen: false,
    sparkEmojiTab: 'standard',
    sparkSkinTone: (typeof localStorage !== 'undefined' ? (parseInt(localStorage.getItem('fp_skin_tone') || '0', 10) || 0) : 0),
    sparkSkinTones: [
      { tone: 0, swatch: '🟡', label: 'Default' },
      { tone: 1, swatch: '🏻', label: 'Light' },
      { tone: 2, swatch: '🏼', label: 'Medium-Light' },
      { tone: 3, swatch: '🏽', label: 'Medium' },
      { tone: 4, swatch: '🏾', label: 'Medium-Dark' },
      { tone: 5, swatch: '🏿', label: 'Dark' },
    ],
    sparkEmojiItems: [
      { base: '👍', skins: ['👍', '👍🏻', '👍🏼', '👍🏽', '👍🏾', '👍🏿'] },
      { base: '👋', skins: ['👋', '👋🏻', '👋🏼', '👋🏽', '👋🏾', '👋🏿'] },
      { base: '👏', skins: ['👏', '👏🏻', '👏🏼', '👏🏽', '👏🏾', '👏🏿'] },
      { base: '🙏', skins: ['🙏', '🙏🏻', '🙏🏼', '🙏🏽', '🙏🏾', '🙏🏿'] },
      { base: '🙌', skins: ['🙌', '🙌🏻', '🙌🏼', '🙌🏽', '🙌🏾', '🙌🏿'] },
      { base: '💪', skins: ['💪', '💪🏻', '💪🏼', '💪🏽', '💪🏾', '💪🏿'] },
      { base: '🤝', skins: ['🤝', '🤝🏻', '🤝🏼', '🤝🏽', '🤝🏾', '🤝🏿'] },
      { base: '🫶', skins: ['🫶', '🫶🏻', '🫶🏼', '🫶🏽', '🫶🏾', '🫶🏿'] },
      { base: '✌️', skins: ['✌️', '✌🏻', '✌🏼', '✌🏽', '✌🏾', '✌🏿'] },
      '❤️', '💖', '🥰', '😍', '😂', '🤣',
      '😊', '🥹', '🥳', '😎', '🤗', '😮',
      '😢', '😭', '🔥', '💯', '🎉', '✨',
      '🎂', '🎈', '🥂', '💐', '🌟', '👑',
      '🍰', '☕', '🍕', '🏡', '🌸', '🍀',
      '🤔', '😅', '👀', '🏆', '🎁', '📸',
    ],
    sparkMeStickers: null,
    sparkMeStickersError: false,
    sparkSticker: null,

    sparkMediaUrl(url) {
      if (!url || typeof url !== 'string') return '';
      if (/^https:\/\/lh3\.googleusercontent\.com\/.+=[sw]\d+(?:-no)?$/i.test(url)) {
        return url.replace(/=[sw]\d+(?:-no)?$/i, '=w720');
      }
      return url;
    },

    get sparkEmojiPalette() {
      const tone = this.sparkSkinTone || 0;
      return this.sparkEmojiItems.map(item => (typeof item === 'string' ? item : ((item.skins && item.skins[tone]) ? item.skins[tone] : item.base)));
    },

    get sparkLivingPalette() {
      const cfg = window.ATG_LIVING_EMOJIS;
      if (!cfg || !Array.isArray(cfg.catalog)) return [];
      const toneKey = (cfg.tones || [])[(this.sparkSkinTone || 0) - 1] || null;
      const toneable = new Set(cfg.toneable || []);
      return cfg.catalog.map(e => ({
        id: (toneKey && toneable.has(e.id)) ? e.id.replace(/_3d$/, `_${toneKey}_3d`) : e.id,
        title: e.title,
      }));
    },

    setSparkSkinTone(tone) {
      this.sparkSkinTone = tone;
      try { localStorage.setItem('fp_skin_tone', String(tone)); } catch (_) {}
    },

    openSparkMeTab() {
      this.sparkEmojiTab = 'me';
      if (this.sparkMeStickers || !window.AtgEmojiEngine || !window.AtgEmojiEngine.getMeStickers) return;
      this.sparkMeStickersError = false;
      window.AtgEmojiEngine.getMeStickers()
        .then(d => { this.sparkMeStickers = d || { available: false }; })
        .catch(() => { this.sparkMeStickersError = true; });
    },

    insertSparkEmoji(emoji) {
      const input = document.getElementById('sparkReplyInput');
      const current = this.replyText || '';
      if (input && typeof input.selectionStart === 'number') {
        const start = input.selectionStart;
        const end = input.selectionEnd ?? start;
        this.replyText = current.slice(0, start) + emoji + current.slice(end);
        const caret = start + emoji.length;
        this.$nextTick(() => {
          input.focus();
          input.setSelectionRange(caret, caret);
        });
      } else {
        this.replyText = current + emoji;
      }
      this.sparkEmojiOpen = false;
    },

    insertSparkLivingEmoji(emojiId) {
      if (!/^[a-z0-9_]+_3d$/.test(emojiId)) return;
      const current = this.replyText || '';
      const sep = current && !/\s$/.test(current) ? ' ' : '';
      this.replyText = `${current}${sep}:${emojiId}: `;
      this.sparkEmojiOpen = false;
    },

    selectSparkMeSticker(token, url = '', label = '') {
      if (!/^:me_[a-z]+@[A-Za-z0-9_-]{1,64}:$/.test(token)) return;
      this.sparkSticker = { token, url: String(url || ''), label: String(label || '') };
      this.sparkEmojiOpen = false;
    },
    showCreateModal: false,
    submittingCreate: false,
    createErrorMessage: '',
    newSparkTitle: '',
    newSparkPrompt: '',
    newSparkOptions: '',

    async loadSparkRoster() {
      if (this.sparkFamilyRoster.length > 0) return;
      try {
        const bootEl = document.getElementById('feed-bootstrap');
        if (bootEl) {
          const boot = JSON.parse(bootEl.textContent || '{}');
          if (Array.isArray(boot?.familyRoster) && boot.familyRoster.length > 0) {
            this.sparkFamilyRoster = boot.familyRoster.map(m => ({
              id: String(m.id || ''),
              firstName: String(m.firstName || '').trim(),
              lastName: String(m.lastName || '').trim(),
              img: m.img || ''
            }));
            return;
          }
        }
      } catch (_) {}

      try {
        const res = await fetch('/allMembers/processApiData', {
          headers: { 'Accept': 'application/json' },
          credentials: 'same-origin'
        });
        const json = await res.json();
        const members = json?.data || json?.message || [];
        if (Array.isArray(members)) {
          this.sparkFamilyRoster = members.map(m => ({
            id: String(m.id || ''),
            firstName: String(m.firstName || '').trim(),
            lastName: String(m.lastName || '').trim(),
            img: m.img || ''
          }));
        }
      } catch (_) {}
    },

    async handleSparkReplyInput(event) {
      const input = event.target;
      const text = input.value || '';
      const cursorPos = input.selectionEnd ?? text.length;
      const match = text.slice(0, cursorPos).match(/(?:^|\s)@([A-Za-z0-9_'\- ]{0,40})$/);
      if (!match) {
        this.sparkMentionOpen = false;
        this.sparkMentionMatches = [];
        return;
      }
      if (this.sparkFamilyRoster.length === 0) {
        await this.loadSparkRoster();
      }
      const latestText = input.value || '';
      const latestPos = input.selectionEnd ?? latestText.length;
      const latestMatch = latestText.slice(0, latestPos).match(/(?:^|\s)@([A-Za-z0-9_'\- ]{0,40})$/);
      if (!latestMatch) {
        this.sparkMentionOpen = false;
        this.sparkMentionMatches = [];
        return;
      }
      const query = (latestMatch[1] || '').trim().toLowerCase();
      const meId = String(this.spark?.current_user_id || '');
      const matches = this.sparkFamilyRoster.filter(m => {
        if (!m.firstName && !m.lastName) return false;
        if (meId && String(m.id) === meId) return false;
        const full = `${m.firstName} ${m.lastName}`.toLowerCase();
        if (!query) return true;
        return full.includes(query) || m.firstName.toLowerCase().startsWith(query) || m.lastName.toLowerCase().startsWith(query);
      }).slice(0, 6);
      this.sparkMentionMatches = matches;
      this.sparkMentionIndex = 0;
      this.sparkMentionOpen = matches.length > 0;
    },

    handleSparkReplyKeydown(event) {
      if (!this.sparkMentionOpen || !this.sparkMentionMatches.length) return;
      const len = this.sparkMentionMatches.length;
      if (event.key === 'ArrowDown') {
        event.preventDefault();
        this.sparkMentionIndex = (this.sparkMentionIndex + 1) % len;
      } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        this.sparkMentionIndex = (this.sparkMentionIndex - 1 + len) % len;
      } else if (event.key === 'Enter' || event.key === 'Tab') {
        const chosen = this.sparkMentionMatches[this.sparkMentionIndex];
        if (chosen) {
          event.preventDefault();
          this.selectSparkMention(chosen);
        }
      } else if (event.key === 'Escape') {
        this.sparkMentionOpen = false;
      }
    },

    selectSparkMention(member) {
      if (!member) return;
      const input = document.getElementById('sparkReplyInput');
      const text = this.replyText || '';
      const cursorPos = input && typeof input.selectionEnd === 'number' ? input.selectionEnd : text.length;
      const before = text.slice(0, cursorPos);
      const after = text.slice(cursorPos);
      const replacedBefore = before.replace(/(?:^|\s)@([A-Za-z0-9_'\- ]*)$/, (m) => {
        const prefix = m.startsWith(' ') ? ' ' : '';
        return `${prefix}@${member.firstName} ${member.lastName} `;
      });
      const newCaret = replacedBefore.length;
      this.replyText = replacedBefore + after;
      this.sparkMentionOpen = false;
      this.sparkMentionMatches = [];
      this.$nextTick(() => {
        if (input) {
          input.focus();
          input.setSelectionRange(newCaret, newCaret);
        }
      });
    },

    formatSparkReplyBody(raw) {
      let esc = String(raw || '').replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
      }[c]));
      const stickerRe = /:(?:[a-z0-9_]+_3d|me_[a-z]+@[A-Za-z0-9_-]{1,64}):/gi;
      const emojiOnly = /:(?:[a-z0-9_]+_3d|me_[a-z]+@[A-Za-z0-9_-]{1,64}):/i.test(raw || '') && String(raw || '').replace(stickerRe, '').trim() === '';
      const liveClass = emojiOnly ? 'atg-emoji-container atg-live-emoji atg-live-emoji--jumbo' : 'atg-emoji-container atg-live-emoji';
      const meClass = emojiOnly ? 'atg-me-sticker atg-me-sticker--jumbo' : 'atg-me-sticker';

      esc = esc.replace(/:me_(hello|laugh|wow|love|nod|dance|point|clap)@([A-Za-z0-9_-]{1,64}):/g, (m, reaction, uid) => {
        return `<span class="${meClass}" role="button" tabindex="0" onclick="event.stopPropagation(); window.AtgEmojiEngine && window.AtgEmojiEngine.tapSticker(this, '${reaction}')"><img src="/api/emoji/avatar-sticker/${uid}/${reaction}?v=live2" loading="lazy" width="56" height="56" alt="Avatar sticker: ${reaction}" onerror="this.closest('.atg-me-sticker').remove()"></span>`;
      });

      const cfg = window.ATG_LIVING_EMOJIS;
      const knownIds = new Set();
      if (cfg && Array.isArray(cfg.catalog)) {
        const tones = cfg.tones || [];
        const toneable = new Set(cfg.toneable || []);
        cfg.catalog.forEach(e => {
          knownIds.add(String(e.id || '').toLowerCase());
          if (toneable.has(e.id)) {
            tones.forEach(t => knownIds.add(String(e.id).replace(/_3d$/, `_${t}_3d`).toLowerCase()));
          }
        });
      }

      esc = esc.replace(/:([a-z0-9_]+_3d):/gi, (m, rawId) => {
        const id = rawId.toLowerCase();
        if (knownIds.size > 0 && !knownIds.has(id)) return m;
        return `<span class="${liveClass}" role="button" tabindex="0" onclick="event.stopPropagation(); window.AtgEmojiEngine && window.AtgEmojiEngine.tapLive(this, '${id}')"><img src="/public/img/emoji/${id}.svg?v=20261107a" onerror="this.src='/img/emoji/${id}.svg?v=20261107a'" class="atg-3d-emoji" loading="lazy" width="26" height="26" alt="${id}" title="Tap to play"></span>`;
      });

      const honorificsOn = String(this.spark?.kinship_honorifics || 'on').toLowerCase() !== 'off';
      const dir = (this.spark?.kinship_directory && typeof this.spark.kinship_directory === 'object')
        ? this.spark.kinship_directory
        : {};
      const meId = String(this.spark?.current_user_id || '').trim();
      const escAttr = (s) => String(s || '').replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
      }[c]));
      const mentionRe = /(?:(\b(?:grandpa|grandad|granddad|grandfather|grandma|gran|nanny|nan|grandmother|great-grandpa|great-grandma|great-grandfather|great-grandmother|great-uncle|great-aunt|great-aunty|dad|daddy|father|pa|papa|baba|mum|mummy|mom|mommy|mother|ma|mama|uncle|aunt|aunty|auntie)[ \t]+))?(?<![\w@])@([A-Za-z\u00C0-\u024F0-9_.'-]+(?:&#0*39;[A-Za-z\u00C0-\u024F0-9_.-]+)?(?:[ \t]+[A-Za-z\u00C0-\u024F0-9_.'-]+(?:&#0*39;[A-Za-z\u00C0-\u024F0-9_.-]+)?){0,2})(?![\w])/gi;

      return esc.replace(mentionRe, (full, vocative, captured) => {
        const words = String(captured || '').split(/[ \t]+/);
        let matched = null;
        let used = 0;
        for (let len = Math.min(words.length, 3); len >= 1; len -= 1) {
          const cand = words.slice(0, len).join(' ').replace(/&#0*39;/g, "'").replace(/&amp;/g, '&').toLowerCase().trim();
          if (dir[cand]) {
            matched = dir[cand];
            used = len;
            break;
          }
        }
        if (!matched || matched.ambiguous) {
          const cnt = Math.min(words.length, 2);
          const mPart = words.slice(0, cnt).join(' ');
          const rest = words.slice(cnt).length ? ' ' + words.slice(cnt).join(' ') : '';
          return `${vocative || ''}<span class="mention-chip">@${mPart}</span>${rest}`;
        }
        const rest = words.slice(used).length ? ' ' + words.slice(used).join(' ') : '';
        const targetId = String(matched.id || '').trim();
        const isSelf = Boolean(meId && targetId && meId === targetId);
        const hon = (!isSelf && honorificsOn && matched.honorific) ? String(matched.honorific) : '';
        const labelName = hon ? (matched.displayFullName || `${hon} ${matched.fullName}`) : matched.fullName;
        const href = targetId ? (isSelf ? '/profilePage' : `/allMembers/seeProfile/${encodeURIComponent(targetId)}`) : '';
        const tip = isSelf
          ? `Mentioned you (${matched.fullName})`
          : (matched.kinship && !['Family Member', 'Relative', 'Extended Relative'].includes(matched.kinship)
            ? `${matched.kinship} · ${matched.fullName}`
            : `Mentioned: ${matched.fullName}`);
        const prefix = hon ? '' : (vocative || '');
        if (href) {
          return `${prefix}<a href="${escAttr(href)}" class="mention-chip mention-chip--link" title="${escAttr(tip)}">@${escAttr(labelName)}</a>${rest}`;
        }
        return `${prefix}<span class="mention-chip" title="${escAttr(tip)}">@${escAttr(labelName)}</span>${rest}`;
      });
    },

    startEditReply(reply) {
      this.editingReplyId = reply.id;
      this.editReplyText = reply.body || '';
      this.$nextTick(() => {
        const el = document.getElementById('sparkEditInput_' + reply.id);
        if (el) el.focus();
      });
    },

    cancelEditReply() {
      this.editingReplyId = null;
      this.editReplyText = '';
    },

    async saveEditReply(reply) {
      if (!this.spark || !reply || this.savingEditReplyId || this.editReplyText.trim() === '') return;
      this.savingEditReplyId = reply.id;
      this.errorMessage = '';
      try {
        const res = await fetch('/api/sparks/reply/update', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': this.getCsrfToken()
          },
          credentials: 'same-origin',
          body: JSON.stringify({
            csrf_token: this.getCsrfToken(),
            spark_id: this.spark.id,
            reply_id: reply.id,
            body: this.editReplyText.trim()
          })
        });
        const json = await res.json();
        if (!res.ok || json.status !== 'success') {
          throw new Error(json.message || 'Could not update your reply.');
        }
        this.spark = json.data;
        this.editingReplyId = null;
        this.editReplyText = '';
        if (typeof this.$toast === 'function') {
          this.$toast('Reply updated!', 'success');
        }
      } catch (err) {
        this.errorMessage = err.message || 'Unable to update your reply.';
      } finally {
        this.savingEditReplyId = null;
      }
    },

    async deleteReply(reply) {
      if (!this.spark || !reply || this.deletingReplyId) return;
      if (typeof window.confirm === 'function' && !window.confirm('Delete this reply? This cannot be undone.')) {
        return;
      }
      this.deletingReplyId = reply.id;
      this.errorMessage = '';
      try {
        const res = await fetch('/api/sparks/reply/delete', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': this.getCsrfToken()
          },
          credentials: 'same-origin',
          body: JSON.stringify({
            csrf_token: this.getCsrfToken(),
            spark_id: this.spark.id,
            reply_id: reply.id
          })
        });
        const json = await res.json();
        if (!res.ok || json.status !== 'success') {
          throw new Error(json.message || 'Could not delete your reply.');
        }
        this.spark = json.data;
        if (this.editingReplyId === reply.id) {
          this.editingReplyId = null;
          this.editReplyText = '';
        }
        if (typeof this.$toast === 'function') {
          this.$toast('Reply deleted.', 'success');
        }
      } catch (err) {
        this.errorMessage = err.message || 'Unable to delete your reply.';
      } finally {
        this.deletingReplyId = null;
      }
    },

    getCsrfToken() {
      if (typeof this.$csrf === 'function') {
        return this.$csrf();
      }
      const meta = document.querySelector('meta[name="csrf-token"]');
      if (meta && meta.content) return meta.content;
      const input = document.querySelector('input[name="csrf_token"], input[name="_token"]');
      return input ? input.value : '';
    },

    async initSpark() {
      await this.loadSpark();
    },

    async loadSpark() {
      this.loading = true;
      this.errorMessage = '';
      try {
        const summary = await getProfileWidgetsSummary();
        if (summary && summary.spark) {
          this.spark = summary.spark;
          this.loaded = true;
          return;
        }
        const res = await fetch('/api/sparks/active', {
          headers: { 'Accept': 'application/json' },
          credentials: 'same-origin'
        });
        const json = await res.json();
        if (!res.ok || json.status !== 'success') {
          throw new Error(json.message || 'Could not load today\'s Family Spark.');
        }
        this.spark = json.data;
        this.loaded = true;
      } catch (err) {
        this.errorMessage = err.message || 'Unable to connect right now.';
      } finally {
        this.loading = false;
      }
    },

    async castVote(optionIndex) {
      if (!this.spark || this.votingOption !== null) return;
      this.votingOption = optionIndex;
      this.errorMessage = '';
      try {
        const res = await fetch('/api/sparks/respond', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': this.getCsrfToken()
          },
          credentials: 'same-origin',
          body: JSON.stringify({
            csrf_token: this.getCsrfToken(),
            spark_id: this.spark.id,
            response_type: 'vote',
            selected_option_index: optionIndex
          })
        });
        const json = await res.json();
        if (!res.ok || json.status !== 'success') {
          throw new Error(json.message || 'Vote could not be saved.');
        }
        this.spark = json.data;
        if (typeof this.$toast === 'function') {
          this.$toast('Vote recorded!', 'success');
        }
      } catch (err) {
        this.errorMessage = err.message || 'Unable to save your vote.';
      } finally {
        this.votingOption = null;
      }
    },

    async submitReply() {
      const typed = (this.replyText || '').trim();
      const stickerTok = this.sparkSticker?.token || '';
      const combined = [typed, stickerTok].filter(Boolean).join(' ');
      if (!this.spark || this.submittingReply || combined === '') return;
      this.submittingReply = true;
      this.errorMessage = '';
      try {
        const res = await fetch('/api/sparks/respond', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': this.getCsrfToken()
          },
          credentials: 'same-origin',
          body: JSON.stringify({
            csrf_token: this.getCsrfToken(),
            spark_id: this.spark.id,
            response_type: 'text',
            body: combined
          })
        });
        const json = await res.json();
        if (!res.ok || json.status !== 'success') {
          throw new Error(json.message || 'Reply could not be posted.');
        }
        this.spark = json.data;
        this.replyText = '';
        this.sparkSticker = null;
        this.showReplies = true;
        if (typeof this.$toast === 'function') {
          this.$toast('Reply added to the Spark!', 'success');
        }
      } catch (err) {
        this.errorMessage = err.message || 'Unable to post your reply.';
      } finally {
        this.submittingReply = false;
      }
    },

    openCreateModal() {
      this.newSparkTitle = '';
      this.newSparkPrompt = '';
      this.newSparkOptions = '';
      this.createErrorMessage = '';
      this.showCreateModal = true;
    },

    async createSpark() {
      if (this.submittingCreate) return;
      this.submittingCreate = true;
      this.createErrorMessage = '';
      const opts = this.newSparkOptions
        .split(',')
        .map(s => s.trim())
        .filter(s => s.length > 0)
        .slice(0, 4);

      try {
        const res = await fetch('/api/sparks/create', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': this.getCsrfToken()
          },
          credentials: 'same-origin',
          body: JSON.stringify({
            csrf_token: this.getCsrfToken(),
            title: this.newSparkTitle.trim(),
            prompt_text: this.newSparkPrompt.trim(),
            options: opts
          })
        });
        const json = await res.json();
        if (!res.ok || json.status !== 'success') {
          throw new Error(json.message || 'Could not publish your Family Spark.');
        }
        this.spark = json.data;
        this.showCreateModal = false;
        this.showReplies = true;
        if (typeof this.$toast === 'function') {
          this.$toast('Your Family Spark is live!', 'success');
        }
      } catch (err) {
        this.createErrorMessage = err.message || 'Unable to publish your Family Spark.';
      } finally {
        this.submittingCreate = false;
      }
    }
  };
}
