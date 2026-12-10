/**
 * Creative Studio — Shared Floating Picture-in-Picture (PiP) & Expandable Preview
 * Supports HTML/Blade live cards and HTML5 Canvas (Poster & 4K Video) mirroring.
 */
(function (window) {
    'use strict';

    function safeReadBool(key, fallback) {
        try {
            var val = window.localStorage.getItem(key);
            if (val === null) return fallback;
            return val === '1';
        } catch (e) {
            return fallback;
        }
    }

    function safeWriteBool(key, value) {
        try {
            window.localStorage.setItem(key, value ? '1' : '0');
        } catch (e) {
            // Ignore storage quota / private mode errors
        }
    }

    function mirrorCanvas(source, target) {
        if (!source || !target || !source.width || !source.height) return;
        if (target.width !== source.width || target.height !== source.height) {
            target.width = source.width;
            target.height = source.height;
        }
        var ctx = target.getContext('2d');
        if (!ctx) return;
        ctx.clearRect(0, 0, target.width, target.height);
        ctx.imageSmoothingEnabled = true;
        ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(source, 0, 0, target.width, target.height);
    }

    window.FPStudioPip = {
        create: function (opts) {
            opts = opts || {};
            var storageKey = opts.storageKey || 'fp_studio_pip_min';
            var defaultMinimised = Boolean(opts.defaultMinimised);
            var fps = opts.fps || 10;
            var intervalMs = Math.max(16, Math.round(1000 / fps));

            return {
                stageVisible: true,
                pipForced: false,
                pipMinimised: safeReadBool(storageKey, defaultMinimised),
                pipExpanded: false,
                pipBottom: false,
                pipPlaying: false,
                pipTimecode: '00:00.0 / 00:00.0',
                _rafId: null,
                _lastTick: 0,

                initPip: function () {
                    var self = this;
                    var stageEl = opts.stageSelector ? document.querySelector(opts.stageSelector) : null;
                    if (stageEl && 'IntersectionObserver' in window) {
                        var observer = new IntersectionObserver(function (entries) {
                            var entry = entries && entries[0];
                            if (!entry) return;
                            self.stageVisible = Boolean(
                                entry.isIntersecting
                                || (entry.boundingClientRect && entry.boundingClientRect.top > 0)
                            );
                        }, { threshold: 0.12 });
                        observer.observe(stageEl);
                    }

                    if (opts.canvasSelector) {
                        this._startMirrorLoop();
                    }
                },

                isPipDockVisible: function (blocked) {
                    if (blocked || this.pipExpanded || this.pipMinimised) return false;
                    return !this.stageVisible || this.pipForced;
                },

                isPipPillVisible: function (blocked) {
                    if (blocked || this.pipExpanded || !this.pipMinimised) return false;
                    return !this.stageVisible || this.pipForced;
                },

                togglePipPopout: function () {
                    if (this.pipForced && !this.pipMinimised) {
                        this.pipForced = false;
                        return;
                    }
                    this.pipForced = true;
                    this.pipMinimised = false;
                    safeWriteBool(storageKey, false);
                },

                minimisePip: function () {
                    this.pipMinimised = true;
                    this.pipForced = false;
                    safeWriteBool(storageKey, true);
                },

                restorePip: function () {
                    this.pipMinimised = false;
                    safeWriteBool(storageKey, false);
                },

                expandPip: function () {
                    this.pipExpanded = true;
                },

                closeExpandedPip: function () {
                    this.pipExpanded = false;
                },

                toggleCorner: function () {
                    this.pipBottom = !this.pipBottom;
                },

                triggerVideoPlayPause: function () {
                    if (!opts.videoPlayBtnSelector) return;
                    var btn = document.querySelector(opts.videoPlayBtnSelector);
                    if (btn) btn.click();
                },

                _startMirrorLoop: function () {
                    var self = this;
                    function tick(now) {
                        self._rafId = window.requestAnimationFrame(tick);
                        if (now - self._lastTick < intervalMs) return;
                        self._lastTick = now;

                        var dockOpen = self.isPipDockVisible(false);
                        var modalOpen = self.pipExpanded;
                        if (!dockOpen && !modalOpen) return;

                        var src = document.querySelector(opts.canvasSelector);
                        if (!src) return;

                        if (dockOpen && self.$refs && self.$refs.pipCanvas) {
                            mirrorCanvas(src, self.$refs.pipCanvas);
                        }
                        if (modalOpen && self.$refs && self.$refs.pipModalCanvas) {
                            mirrorCanvas(src, self.$refs.pipModalCanvas);
                        }

                        if (opts.videoTimecodeSelector) {
                            var tc = document.querySelector(opts.videoTimecodeSelector);
                            if (tc) self.pipTimecode = tc.textContent || self.pipTimecode;
                        }
                        if (opts.videoPlayIconSelector) {
                            var ic = document.querySelector(opts.videoPlayIconSelector);
                            if (ic) self.pipPlaying = ic.classList.contains('bi-pause-fill');
                        }
                    }
                    this._rafId = window.requestAnimationFrame(tick);
                }
            };
        }
    };
})(window);
