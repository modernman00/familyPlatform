/**
 * Reusable Heritage Photo Restore & One-Tap Living Motion Widget
 * Shared by Create Post (#postModal) and Avatar Studio (/member/emoji-studio).
 */
(function (window, document) {
    'use strict';

    if (window.HeritageRestoreWidget) {
        return;
    }

    function byId(id) {
        return document.getElementById(id);
    }

    function readCsrfToken() {
        const input = document.querySelector('input[name="token"]');
        if (input && input.value) return input.value;
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? (meta.getAttribute('content') || '') : '';
    }

    function toast(msg, icon) {
        if (!msg) return;
        if (typeof window.swalToast === 'function') {
            window.swalToast(msg, icon || 'info');
        }
    }

    /**
     * Auto-downscale high-resolution smartphone photos (> 2048px or > 3.5 MB) to JPEG <= 2048px
     * before uploading so 12MP-48MP camera images never hit server 4096x4096 safety limits.
     * HEIC/HEIF files fall back cleanly to raw DataURL so server-side HEIC transcode runs.
     */
    function readAndDownscalePhotoFile(file, maxEdge, quality) {
        const limitEdge = Number(maxEdge) > 0 ? Number(maxEdge) : 2048;
        const jpegQuality = Number(quality) > 0 ? Number(quality) : 0.92;
        const readRawDataUrl = () => new Promise((resolve, reject) => {
            if (file && file.size > 10 * 1024 * 1024) {
                reject(new Error('This photograph exceeds the 10 MB upload limit. Please choose a smaller photo.'));
                return;
            }
            const reader = new FileReader();
            reader.onload = () => {
                if (typeof reader.result === 'string' && reader.result.indexOf('data:image/') === 0) {
                    resolve(reader.result);
                } else {
                    reject(new Error('Could not read the selected image file.'));
                }
            };
            reader.onerror = () => reject(new Error('Could not read the selected image file.'));
            reader.readAsDataURL(file);
        });

        const name = String((file && file.name) || '');
        const type = String((file && file.type) || '');
        if (/\.(heic|heif)$/i.test(name) || /heic|heif/i.test(type) || typeof URL === 'undefined' || typeof URL.createObjectURL !== 'function') {
            return readRawDataUrl();
        }

        return new Promise((resolve, reject) => {
            let objectUrl = '';
            try {
                objectUrl = URL.createObjectURL(file);
            } catch (_) {
                readRawDataUrl().then(resolve, reject);
                return;
            }
            const img = new Image();
            img.onload = () => {
                try { URL.revokeObjectURL(objectUrl); } catch (_) {}
                const w = img.naturalWidth || 0;
                const h = img.naturalHeight || 0;
                const longEdge = Math.max(w, h);
                const needsDownscale = w > 0 && h > 0 && (longEdge > limitEdge || (file && file.size > 3500000));
                if (!needsDownscale) {
                    readRawDataUrl().then(resolve, reject);
                    return;
                }
                const scale = longEdge > limitEdge ? (limitEdge / longEdge) : 1;
                const outW = Math.max(16, Math.round(w * scale));
                const outH = Math.max(16, Math.round(h * scale));
                try {
                    const canvas = document.createElement('canvas');
                    canvas.width = outW;
                    canvas.height = outH;
                    const ctx = canvas.getContext('2d');
                    if (!ctx) {
                        readRawDataUrl().then(resolve, reject);
                        return;
                    }
                    ctx.drawImage(img, 0, 0, outW, outH);
                    let dataUrl = canvas.toDataURL('image/jpeg', jpegQuality);
                    if (typeof dataUrl === 'string' && dataUrl.length > 5500000) {
                        dataUrl = canvas.toDataURL('image/jpeg', 0.84);
                    }
                    if (typeof dataUrl === 'string' && dataUrl.indexOf('data:image/') === 0) {
                        resolve(dataUrl);
                    } else {
                        readRawDataUrl().then(resolve, reject);
                    }
                } catch (_) {
                    readRawDataUrl().then(resolve, reject);
                }
            };
            img.onerror = () => {
                try { URL.revokeObjectURL(objectUrl); } catch (_) {}
                readRawDataUrl().then(resolve, reject);
            };
            img.src = objectUrl;
        });
    }

    function downscaleDataUrlIfNeeded(dataUrl, maxEdge, quality) {
        if (typeof dataUrl !== 'string' || dataUrl.indexOf('data:image/') !== 0) {
            return Promise.resolve(dataUrl);
        }
        if (/^data:image\/(heic|heif)/i.test(dataUrl)) {
            return Promise.resolve(dataUrl);
        }
        const limitEdge = Number(maxEdge) > 0 ? Number(maxEdge) : 2048;
        const jpegQuality = Number(quality) > 0 ? Number(quality) : 0.92;
        return new Promise((resolve) => {
            const img = new Image();
            img.onload = () => {
                const w = img.naturalWidth || 0;
                const h = img.naturalHeight || 0;
                const longEdge = Math.max(w, h);
                if (w <= 0 || h <= 0 || (longEdge <= limitEdge && dataUrl.length <= 4500000)) {
                    resolve(dataUrl);
                    return;
                }
                const scale = longEdge > limitEdge ? (limitEdge / longEdge) : 1;
                const outW = Math.max(16, Math.round(w * scale));
                const outH = Math.max(16, Math.round(h * scale));
                try {
                    const canvas = document.createElement('canvas');
                    canvas.width = outW;
                    canvas.height = outH;
                    const ctx = canvas.getContext('2d');
                    if (!ctx) { resolve(dataUrl); return; }
                    ctx.drawImage(img, 0, 0, outW, outH);
                    let scaled = canvas.toDataURL('image/jpeg', jpegQuality);
                    if (typeof scaled === 'string' && scaled.length > 5500000) {
                        scaled = canvas.toDataURL('image/jpeg', 0.84);
                    }
                    resolve((typeof scaled === 'string' && scaled.indexOf('data:image/') === 0) ? scaled : dataUrl);
                } catch (_) {
                    resolve(dataUrl);
                }
            };
            img.onerror = () => resolve(dataUrl);
            img.src = dataUrl;
        });
    }

    async function readJsonSafely(resp, actionLabel) {
        const label = actionLabel || 'Request';
        let rawText = '';
        try {
            rawText = await resp.text();
        } catch (_) {
            rawText = '';
        }
        let body = null;
        if (rawText) {
            try {
                body = JSON.parse(rawText);
            } catch (_) {
                body = null;
            }
        }
        if (body && typeof body === 'object') {
            return body;
        }
        if (resp.status === 413) {
            return { success: false, error: 'This photograph is too large to upload. Please choose a smaller photo or resize it first.' };
        }
        if (resp.status === 401) {
            return { success: false, error: 'Your session expired. Please refresh the page and sign in again.' };
        }
        if (!resp.ok) {
            return { success: false, error: label + ' failed (HTTP ' + resp.status + '). Please try again.' };
        }
        return {};
    }

    const GROUP_ACTION_PRESETS = [
        'group_warm_smiles',
        'group_joyful_laugh',
        'group_loving_gaze',
        'group_lean_celebrate'
    ];

    function isGroupPresetKey(preset) {
        const key = String(preset || '');
        return GROUP_ACTION_PRESETS.indexOf(key) !== -1
            || key === 'group_celebration'
            || key.indexOf('group_') === 0;
    }

    function sanitiseFaceBoxes(boxes) {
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
    }

    function serialiseDetectedFacesJson(boxes) {
        const clean = sanitiseFaceBoxes(boxes);
        if (!clean.length) return '[]';
        const Engine = window.AtgLivingMotionEngine;
        if (Engine && typeof Engine.formatDetectedFacesJson === 'function') {
            return Engine.formatDetectedFacesJson(clean);
        }
        return JSON.stringify(clean.map((b) => ({
            x: b.x,
            y: b.y,
            width: b.w,
            height: b.h
        })));
    }

    async function detectFaceBoxesSafe(src) {
        const Engine = window.AtgLivingMotionEngine;
        if (!Engine || typeof Engine.detectFaceBoxesFromImage !== 'function' || !src) {
            return [];
        }
        try {
            const detected = await Promise.race([
                Engine.detectFaceBoxesFromImage(src, 10),
                new Promise((resolve) => setTimeout(() => resolve([]), 5500))
            ]);
            return sanitiseFaceBoxes(detected);
        } catch (_) {
            return [];
        }
    }

    function setBtnBusy(btn, busy, busyLabel) {
        if (!btn) return;
        if (busy) {
            if (!btn.dataset.origHtml) {
                btn.dataset.origHtml = btn.innerHTML;
            }
            btn.disabled = true;
            btn.setAttribute('aria-busy', 'true');
            if (window.ScoreTenantSpinner && typeof window.ScoreTenantSpinner.start === 'function') {
                window.ScoreTenantSpinner.start(btn);
            } else if (busyLabel) {
                btn.innerHTML = '<span class="st-spinner-border me-2" role="status" aria-hidden="true"></span><span>' + busyLabel + '</span>';
            }
        } else {
            btn.disabled = false;
            btn.removeAttribute('aria-busy');
            if (window.ScoreTenantSpinner && typeof window.ScoreTenantSpinner.stop === 'function') {
                window.ScoreTenantSpinner.stop(btn);
            }
            if (btn.dataset.origHtml) {
                btn.innerHTML = btn.dataset.origHtml;
            }
        }
    }

    function mount(options) {
        const opts = options || {};
        const p = String(opts.prefix || '').trim();
        if (!p) return null;

        const root = byId(p + 'Root');
        if (!root) return null;
        if (root.dataset.hrwMounted === '1' && root.__hrwCtrl) {
            return root.__hrwCtrl;
        }
        root.dataset.hrwMounted = '1';

        const closeBtn = byId(p + 'CloseBtn');
        const sourceBadge = byId(p + 'SourceBadge');
        const fileInput = byId(p + 'FileInput');
        const useContextBtn = byId(p + 'UseContextPhotoBtn');
        const colourToggle = byId(p + 'ColourToggle');
        const colourOnBtn = byId(p + 'ColourOnBtn');
        const colourOffBtn = byId(p + 'ColourOffBtn');
        const autoFrameToggle = byId(p + 'AutoFrameToggle');
        const runBtn = byId(p + 'RunBtn');
        const progressWrap = byId(p + 'ProgressWrap');
        const progressLabel = byId(p + 'ProgressLabel');
        const progressPct = byId(p + 'ProgressPct');
        const progressFill = byId(p + 'ProgressFill');
        const errorBox = byId(p + 'ErrorBox');

        const compareWrap = byId(p + 'CompareWrap');
        const metaBadge = byId(p + 'MetaBadge');
        const compareStage = byId(p + 'CompareStage');
        const afterImg = byId(p + 'AfterImg');
        const beforeImg = byId(p + 'BeforeImg');
        const compareHandle = byId(p + 'CompareHandle');
        const compareRange = byId(p + 'CompareRange');
        const comparePct = byId(p + 'ComparePct');

        const useInPostBtn = byId(p + 'UseInPostBtn');
        const presetSelect = byId(p + 'MotionPresetSelect');
        const makeItMoveBtn = byId(p + 'MakeItMoveBtn');
        const useAsAvatarBtn = byId(p + 'UseAsAvatarBtn');
        const saveGalleryBtn = byId(p + 'SaveGalleryBtn');
        const videoResultWrap = byId(p + 'VideoResultWrap');
        const videoPlayer = byId(p + 'VideoPlayer');
        const attachVideoBtn = byId(p + 'AttachVideoBtn');
        const videoDlLink = byId(p + 'VideoDownloadLink');
        const statusMsg = byId(p + 'StatusMsg');

        const blankGif = 'data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==';
        const state = {
            sourceImage: '',
            sourceLabel: '',
            restoredResult: null,
            faceBoxes: [],
            preDetectedBoxes: null,
            preDetectedForSrc: '',
            pendingSourcePromise: null,
            sourceReadToken: 0,
            splitPct: 50,
            lastVideoUrl: '',
            lastPosterUrl: '',
            isRestoring: false,
            isSaving: false,
            isMoving: false,
            progressTimer: null
        };

        const showError = (msg) => {
            if (!errorBox) return;
            if (!msg) {
                errorBox.textContent = '';
                errorBox.classList.add('d-none');
                return;
            }
            errorBox.textContent = msg;
            errorBox.classList.remove('d-none');
        };

        const showStatus = (msg) => {
            if (!statusMsg) return;
            if (!msg) {
                statusMsg.textContent = '';
                statusMsg.classList.add('d-none');
                return;
            }
            statusMsg.textContent = msg;
            statusMsg.classList.remove('d-none');
        };

        const updateProgress = (pct, label) => {
            const clamped = Math.max(5, Math.min(100, Math.round(Number(pct) || 0)));
            if (progressFill) progressFill.style.width = clamped + '%';
            if (progressPct) progressPct.textContent = clamped + '%';
            if (progressLabel && label) progressLabel.textContent = label;
        };

        const setRestoringBusy = (busy, initialLabel) => {
            state.isRestoring = Boolean(busy);
            if (state.progressTimer) {
                clearInterval(state.progressTimer);
                state.progressTimer = null;
            }
            setBtnBusy(runBtn, busy, 'Restoring photo…');
            if (busy) {
                if (progressWrap) progressWrap.classList.remove('d-none');
                updateProgress(14, initialLabel || 'Analysing photograph & framing borders…');
                let tickPct = 14;
                state.progressTimer = setInterval(() => {
                    tickPct = Math.min(88, tickPct + 7);
                    const lbl = tickPct < 38
                        ? 'Removing scratches, creases & glare…'
                        : (tickPct < 68 ? 'Restoring authentic details & skin tones…' : 'Finalising archival PNG…');
                    updateProgress(tickPct, lbl);
                }, 900);
            } else if (progressWrap) {
                setTimeout(() => {
                    if (!state.isRestoring) progressWrap.classList.add('d-none');
                }, 350);
            }
        };

        const syncColourMode = (wantColour) => {
            const on = Boolean(wantColour);
            if (colourToggle) {
                colourToggle.checked = on;
                colourToggle.setAttribute('aria-checked', on ? 'true' : 'false');
            }
            if (colourOnBtn) {
                colourOnBtn.classList.toggle('is-active', on);
                colourOnBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
            }
            if (colourOffBtn) {
                colourOffBtn.classList.toggle('is-active', !on);
                colourOffBtn.setAttribute('aria-pressed', !on ? 'true' : 'false');
            }
        };

        const setCompareSplit = (pct) => {
            const clamped = Math.max(0, Math.min(100, Math.round(Number(pct))));
            state.splitPct = clamped;
            if (compareStage) compareStage.style.setProperty('--hrw-compare-pct', clamped + '%');
            if (compareHandle) compareHandle.setAttribute('aria-valuenow', String(clamped));
            if (compareRange && Number(compareRange.value) !== clamped) compareRange.value = String(clamped);
            if (comparePct) comparePct.textContent = clamped + '%';
        };

        const updateStageAspectFromImages = () => {
            if (!compareStage || !afterImg || !beforeImg) return;
            const aw = afterImg.naturalWidth || 0;
            const ah = afterImg.naturalHeight || 0;
            const ratio = (aw > 0 && ah > 0)
                ? Math.max(0.42, Math.min(2.25, aw / ah))
                : 0.75;
            compareStage.style.aspectRatio = ratio.toFixed(4);
            compareStage.style.maxWidth = 'min(100%, calc(min(68vh, 560px) * ' + ratio.toFixed(4) + '))';
            compareStage.classList.remove('is-matched-cover');
        };

        const clearResultViews = () => {
            state.restoredResult = null;
            state.faceBoxes = [];
            state.lastVideoUrl = '';
            state.lastPosterUrl = '';
            if (compareWrap) compareWrap.classList.add('d-none');
            if (beforeImg) beforeImg.src = blankGif;
            if (afterImg) afterImg.src = blankGif;
            setCompareSplit(50);
            if (videoPlayer) {
                try { videoPlayer.pause(); } catch (_) {}
                videoPlayer.removeAttribute('src');
                videoPlayer.removeAttribute('poster');
                try { videoPlayer.load(); } catch (_) {}
            }
            if (videoResultWrap) videoResultWrap.classList.add('d-none');
        };

        const warmDetectFacesForSource = (src) => {
            if (!src || /^data:image\/(heic|heif)/i.test(src)) return;
            const targetSrc = src;
            detectFaceBoxesSafe(targetSrc).then((boxes) => {
                if (state.sourceImage === targetSrc && Array.isArray(boxes) && boxes.length > 0) {
                    state.preDetectedBoxes = boxes;
                    state.preDetectedForSrc = targetSrc;
                }
            }).catch(() => {});
        };

        const setSourceImage = (src, label) => {
            state.sourceImage = src || '';
            state.sourceLabel = label || (src ? 'Selected Photo' : '');
            state.preDetectedBoxes = null;
            state.preDetectedForSrc = '';
            clearResultViews();
            showError('');
            showStatus('');
            if (sourceBadge) {
                sourceBadge.textContent = state.sourceLabel || 'Choose a photo below';
            }
            if (state.sourceImage) {
                warmDetectFacesForSource(state.sourceImage);
            }
        };

        const refreshContextButton = async () => {
            if (!useContextBtn) return;
            if (typeof opts.hasContextImage === 'function') {
                const has = await Promise.resolve(opts.hasContextImage());
                useContextBtn.classList.toggle('d-none', !has);
            } else if (typeof opts.getContextImageSource === 'function') {
                useContextBtn.classList.remove('d-none');
            } else {
                useContextBtn.classList.add('d-none');
            }
        };

        if (closeBtn && typeof opts.onClose === 'function') {
            closeBtn.addEventListener('click', (e) => {
                e.preventDefault();
                opts.onClose();
            });
        }

        if (colourToggle) {
            colourToggle.addEventListener('change', () => syncColourMode(colourToggle.checked));
        }
        if (colourOnBtn) {
            colourOnBtn.addEventListener('click', () => syncColourMode(true));
        }
        if (colourOffBtn) {
            colourOffBtn.addEventListener('click', () => syncColourMode(false));
        }
        if (autoFrameToggle) {
            autoFrameToggle.addEventListener('change', () => {
                autoFrameToggle.setAttribute('aria-checked', autoFrameToggle.checked ? 'true' : 'false');
            });
        }

        if (fileInput) {
            fileInput.addEventListener('change', () => {
                const file = fileInput.files && fileInput.files[0];
                if (!file) return;
                const readToken = ++state.sourceReadToken;
                state.sourceImage = '';
                state.sourceLabel = '';
                state.preDetectedBoxes = null;
                state.preDetectedForSrc = '';
                clearResultViews();
                showError('');
                showStatus('');
                if (sourceBadge) {
                    sourceBadge.textContent = 'Preparing photo…';
                }
                const pRead = readAndDownscalePhotoFile(file, 2048, 0.92).then((dataUrl) => {
                    if (readToken !== state.sourceReadToken) return;
                    setSourceImage(dataUrl, file.name || 'Uploaded Photo');
                }).catch((err) => {
                    if (readToken !== state.sourceReadToken) return;
                    setSourceImage('', '');
                    showError((err && err.message) || 'Could not read the selected image file.');
                }).finally(() => {
                    if (readToken === state.sourceReadToken) {
                        state.pendingSourcePromise = null;
                    }
                });
                state.pendingSourcePromise = pRead;
            });
        }

        if (useContextBtn && typeof opts.getContextImageSource === 'function') {
            useContextBtn.addEventListener('click', async () => {
                try {
                    const readToken = ++state.sourceReadToken;
                    state.pendingSourcePromise = null;
                    const res = await Promise.resolve(opts.getContextImageSource());
                    if (readToken !== state.sourceReadToken) return;
                    if (!res || !res.source) {
                        showError('No attached or active portrait photo was found to load.');
                        return;
                    }
                    const preparedSrc = await downscaleDataUrlIfNeeded(res.source, 2048, 0.92);
                    if (readToken !== state.sourceReadToken) return;
                    setSourceImage(preparedSrc, res.label || 'Current Portrait');
                    if (fileInput) fileInput.value = '';
                    toast('Loaded photo for restoration.', 'info');
                } catch (err) {
                    showError((err && err.message) || 'Could not load current photo.');
                }
            });
        }

        if (beforeImg) beforeImg.addEventListener('load', updateStageAspectFromImages);
        if (afterImg) afterImg.addEventListener('load', updateStageAspectFromImages);

        if (compareRange) {
            compareRange.addEventListener('input', () => setCompareSplit(compareRange.value));
        }

        if (compareStage && compareHandle) {
            let dragging = false;
            const updateFromX = (clientX) => {
                const rect = compareStage.getBoundingClientRect();
                if (!rect.width) return;
                setCompareSplit(((clientX - rect.left) / rect.width) * 100);
            };
            compareHandle.addEventListener('pointerdown', (e) => {
                e.preventDefault();
                e.stopPropagation();
                dragging = true;
                if (compareHandle.setPointerCapture) {
                    try { compareHandle.setPointerCapture(e.pointerId); } catch (_) {}
                }
            });
            window.addEventListener('pointermove', (e) => {
                if (dragging) updateFromX(e.clientX);
            }, { passive: true });
            const stopDrag = () => { dragging = false; };
            window.addEventListener('pointerup', stopDrag);
            window.addEventListener('pointercancel', stopDrag);
            compareHandle.addEventListener('touchstart', (e) => {
                if (e.touches && e.touches.length === 1) dragging = true;
            }, { passive: true });
            window.addEventListener('touchmove', (e) => {
                if (dragging && e.touches && e.touches.length === 1) updateFromX(e.touches[0].clientX);
            }, { passive: true });
            window.addEventListener('touchend', stopDrag);
            compareHandle.addEventListener('keydown', (e) => {
                const step = e.shiftKey ? 10 : 5;
                if (e.key === 'ArrowLeft') { e.preventDefault(); setCompareSplit(state.splitPct - step); }
                else if (e.key === 'ArrowRight') { e.preventDefault(); setCompareSplit(state.splitPct + step); }
                else if (e.key === 'Home') { e.preventDefault(); setCompareSplit(0); }
                else if (e.key === 'End') { e.preventDefault(); setCompareSplit(100); }
            });
        }

        const pollRestoreStatus = (jobId) => {
            let attempts = 0;
            return new Promise((resolve, reject) => {
                const check = () => {
                    attempts++;
                    fetch('/api/heirloom/restore-status/' + encodeURIComponent(jobId), {
                        method: 'GET',
                        credentials: 'same-origin',
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                    })
                    .then(async (r) => {
                        const data = await readJsonSafely(r, 'Restoration status');
                        if (!r.ok) {
                            throw new Error((data && (data.error || data.message)) || ('Restoration status failed (HTTP ' + r.status + ').'));
                        }
                        return data;
                    })
                    .then((data) => {
                        if (data && typeof data.progress_percent === 'number') {
                            if (state.progressTimer) { clearInterval(state.progressTimer); state.progressTimer = null; }
                            updateProgress(data.progress_percent, data.progress_label || 'Restoring photo…');
                        }
                        if (data && data.status === 'completed') {
                            updateProgress(100, data.progress_label || 'Photo restored!');
                            resolve(data);
                        } else if (data && data.status === 'failed') {
                            reject(new Error(data.error || 'Photo restoration failed.'));
                        } else if (attempts >= 60) {
                            reject(new Error('Photo restoration timed out. Please try again.'));
                        } else {
                            setTimeout(check, 1500);
                        }
                    })
                    .catch(reject);
                };
                setTimeout(check, 1500);
            });
        };

        const pollVideoStatus = (jobId) => {
            let attempts = 0;
            return new Promise((resolve, reject) => {
                const check = () => {
                    attempts++;
                    fetch('/api/heirloom/video-status/' + encodeURIComponent(jobId), {
                        method: 'GET',
                        credentials: 'same-origin',
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                    })
                    .then(async (r) => {
                        const data = await readJsonSafely(r, 'Video status');
                        if (!r.ok) {
                            throw new Error((data && (data.error || data.message)) || ('Video status failed (HTTP ' + r.status + ').'));
                        }
                        return data;
                    })
                    .then((data) => {
                        if (data && data.progress_label && data.status === 'processing') {
                            const pct = typeof data.progress_percent === 'number' ? (' (' + data.progress_percent + '%)') : '';
                            showStatus('🎬 ' + data.progress_label + pct);
                        }
                        if (data && data.status === 'completed') {
                            resolve(data);
                        } else if (data && data.status === 'failed') {
                            reject(new Error(data.error || 'Living Motion video generation failed.'));
                        } else if (attempts >= 60) {
                            reject(new Error('Timed out waiting for Living Motion video.'));
                        } else {
                            setTimeout(check, 1500);
                        }
                    })
                    .catch(reject);
                };
                setTimeout(check, 1500);
            });
        };

        if (runBtn) {
            runBtn.addEventListener('click', async () => {
                if (state.isRestoring) return;
                if (state.pendingSourcePromise) {
                    setRestoringBusy(true, 'Preparing photo…');
                    try {
                        await state.pendingSourcePromise;
                    } catch (_) {
                    } finally {
                        setRestoringBusy(false);
                    }
                }
                let imgSrc = state.sourceImage;
                if (!imgSrc && typeof opts.getContextImageSource === 'function') {
                    const ctxRes = await Promise.resolve(opts.getContextImageSource()).catch(() => null);
                    if (ctxRes && ctxRes.source) {
                        imgSrc = await downscaleDataUrlIfNeeded(ctxRes.source, 2048, 0.92);
                        setSourceImage(imgSrc, ctxRes.label || 'Current Photo');
                    }
                }
                if (!imgSrc) {
                    if (!errorBox || errorBox.classList.contains('d-none')) {
                        showError('Please upload or choose a family photo to restore first.');
                    }
                    return;
                }

                const csrf = readCsrfToken();
                const wantColour = !colourToggle || Boolean(colourToggle.checked);
                const wantAutoFrame = !autoFrameToggle || Boolean(autoFrameToggle.checked);
                showError('');
                showStatus('');
                setRestoringBusy(true, 'Analysing photograph & framing borders…');

                try {
                    let detectedBoxes = (state.preDetectedForSrc === imgSrc && Array.isArray(state.preDetectedBoxes) && state.preDetectedBoxes.length > 0)
                        ? state.preDetectedBoxes
                        : await detectFaceBoxesSafe(imgSrc);

                    let requestPayload = {
                        token: csrf,
                        csrf_token: csrf,
                        image_source: imgSrc,
                        colourise: wantColour,
                        auto_frame: wantAutoFrame,
                        face_boxes: detectedBoxes,
                        detected_faces_json: serialiseDetectedFacesJson(detectedBoxes)
                    };

                    const isHeifSrc = typeof imgSrc === 'string' && (/^data:image\/(heic|heif)/i.test(imgSrc) || /\.(heic|heif)(\?|#|$)/i.test(imgSrc));
                    if (!isHeifSrc && window.HeritageRestoreOnnx && typeof window.HeritageRestoreOnnx.isSupported === 'function' && window.HeritageRestoreOnnx.isSupported()) {
                        try {
                            const clientRes = await window.HeritageRestoreOnnx.restoreInBrowser(imgSrc, {
                                colourise: wantColour,
                                autoFrame: wantAutoFrame,
                                faceBoxes: detectedBoxes,
                                onProgress: (pct, lbl) => updateProgress(pct, lbl)
                            });
                            if (clientRes && clientRes.restoredPngDataUrl) {
                                const outBoxes = sanitiseFaceBoxes(clientRes.faceBoxes && clientRes.faceBoxes.length ? clientRes.faceBoxes : detectedBoxes);
                                requestPayload = {
                                    token: csrf,
                                    csrf_token: csrf,
                                    image_source: imgSrc,
                                    colourise: wantColour,
                                    auto_frame: wantAutoFrame,
                                    client_engine: 'browser_onnx_opencv',
                                    client_restored_image: clientRes.restoredPngDataUrl,
                                    client_original_image: clientRes.originalJpegDataUrl || '',
                                    client_metrics: clientRes.metrics || {},
                                    face_boxes: outBoxes,
                                    detected_faces_json: serialiseDetectedFacesJson(outBoxes)
                                };
                            }
                        } catch (_) {
                            // Fall back seamlessly to server-side ImageMagick + FFmpeg restoration
                        }
                    }

                    const resp = await fetch('/api/heirloom/restore-photo', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrf,
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: JSON.stringify(requestPayload)
                    });
                    const body = await readJsonSafely(resp, 'Photo restoration');
                    if (resp.status === 429 || (body && body.quota_exceeded)) {
                        let qMsg = (body && (body.error || body.message))
                            || 'You have reached today’s photo restoration limit. Please try again tomorrow.';
                        if (body && typeof body.daily_used === 'number' && typeof body.daily_limit === 'number' && qMsg.indexOf(String(body.daily_limit)) === -1) {
                            qMsg += ' (' + body.daily_used + ' / ' + body.daily_limit + ' used today)';
                        }
                        throw new Error(qMsg);
                    }
                    if (!resp.ok || !body || body.success === false) {
                        throw new Error((body && (body.error || body.message)) || ('Restoration failed (HTTP ' + resp.status + ').'));
                    }

                    let finalRes = body;
                    if (typeof body.progress_percent === 'number') {
                        updateProgress(body.progress_percent, body.progress_label || 'Restoring photo…');
                    }
                    if (body.status === 'processing' && body.job_id) {
                        finalRes = await pollRestoreStatus(body.job_id);
                    }
                    if (!finalRes || !finalRes.restored_url) {
                        throw new Error('Restored image URL was missing from the server response.');
                    }

                    updateProgress(100, 'Photo restored!');
                    state.restoredResult = finalRes;
                    state.faceBoxes = sanitiseFaceBoxes(finalRes.face_boxes);
                    state.lastVideoUrl = '';
                    state.lastPosterUrl = '';
                    if (videoResultWrap) videoResultWrap.classList.add('d-none');

                    if (beforeImg) beforeImg.src = finalRes.original_url || imgSrc;
                    if (afterImg) afterImg.src = finalRes.restored_url;
                    if (compareStage) {
                        const rw = parseInt(finalRes.width || 0, 10) || 0;
                        const rh = parseInt(finalRes.height || 0, 10) || 0;
                        const ratio = (rw > 0 && rh > 0)
                            ? Math.max(0.42, Math.min(2.25, rw / rh))
                            : (4 / 3);
                        compareStage.style.aspectRatio = ratio.toFixed(4);
                        compareStage.style.maxWidth = 'min(100%, calc(min(68vh, 560px) * ' + ratio.toFixed(4) + '))';
                        compareStage.classList.remove('is-matched-cover');
                    }
                    setCompareSplit(50);

                    const faceCount = parseInt(finalRes.face_count || 0, 10) || state.faceBoxes.length || 1;
                    const modeLabel = finalRes.colourise === false ? 'Classic B&W' : 'Natural Colour';
                    const tierStr = String(finalRes.tier || '');
                    const engineUsed = String(finalRes.engine_used || '');
                    let tierLabel = 'In-House Sovereign';
                    if (engineUsed === 'browser_onnx_opencv' || tierStr === 'browser_onnx_opencv') {
                        tierLabel = 'Browser AI (OpenCV + ONNX)';
                    } else if (engineUsed === 'fal_restore' || tierStr.indexOf('neural_fal') === 0) {
                        tierLabel = 'Fal.ai Archival AI';
                    } else if (engineUsed === 'replicate_restore' || tierStr.indexOf('neural_replicate') === 0) {
                        tierLabel = 'Replicate Archival AI';
                    } else if (engineUsed === 'gemini_restore' || tierStr.indexOf('neural_gemini') === 0) {
                        tierLabel = 'Gemini AI';
                    }
                    if (metaBadge) {
                        metaBadge.textContent = modeLabel + ' • ' + faceCount + (faceCount === 1 ? ' face' : ' faces') + ' • ' + tierLabel;
                    }
                    if (presetSelect) {
                        const rawRec = finalRes.recommended_preset || 'vintage_heirloom';
                        const mappedRec = rawRec === 'vintage_portrait'
                            ? 'vintage_heirloom'
                            : (rawRec === 'group_photo' ? 'group_warm_smiles' : rawRec);
                        const candidate = faceCount >= 2
                            ? (GROUP_ACTION_PRESETS.indexOf(mappedRec) !== -1 ? mappedRec : 'group_warm_smiles')
                            : mappedRec;
                        const hasOpt = Array.from(presetSelect.options || []).some((opt) => opt.value === candidate);
                        presetSelect.value = hasOpt ? candidate : 'vintage_heirloom';
                    }
                    if (compareWrap) {
                        compareWrap.classList.remove('d-none');
                        if (typeof compareWrap.scrollIntoView === 'function') {
                            try { compareWrap.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); } catch (_) {}
                        }
                    }
                    if (finalRes.quota_fallback) {
                        showStatus('✅ Restored using free Studio Polish (daily AI quota reached — border trimmed & exposure balanced). Drag the slider to compare!');
                    } else {
                        showStatus('✅ Restored! Drag the slider from 0% to 100% to compare Original & Restored.');
                    }
                } catch (err) {
                    const msg = (err && err.message) || 'Could not restore this photo. Please try again.';
                    showError(msg);
                    toast(msg, 'error');
                } finally {
                    setRestoringBusy(false);
                }
            });
        }

        if (saveGalleryBtn) {
            saveGalleryBtn.addEventListener('click', async () => {
                if (state.isSaving) return;
                if (!state.restoredResult || !state.restoredResult.restored_url) {
                    showError('Please restore a photo first before saving to your gallery.');
                    return;
                }
                const csrf = readCsrfToken();
                state.isSaving = true;
                setBtnBusy(saveGalleryBtn, true, 'Saving…');
                showError('');
                try {
                    const isColour = state.restoredResult.colourise !== false;
                    const cleanTitle = (state.sourceLabel || 'Restored Heritage Portrait').replace(/\.[a-z0-9]{2,5}$/i, '').slice(0, 140);
                    const resp = await fetch('/api/heirloom/save-restored-gallery', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrf,
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: JSON.stringify({
                            token: csrf,
                            csrf_token: csrf,
                            restored_url: state.restoredResult.restored_url,
                            title: cleanTitle + ' (Restored)',
                            era_year: isColour ? 'Restored & Colourised' : 'Restored Classic B&W',
                            story_note: 'Archival heritage photo restored in Heritage Studio.'
                        })
                    });
                    const body = await readJsonSafely(resp, 'Save to gallery');
                    if (!resp.ok || !body || body.success === false) {
                        throw new Error((body && (body.error || body.message)) || 'Could not save restored photo to gallery.');
                    }
                    const okMsg = body.message || 'Restored heritage photo saved to your family gallery.';
                    showStatus('✅ ' + okMsg);
                    toast(okMsg, 'success');
                } catch (err) {
                    const msg = (err && err.message) || 'Could not save restored photo.';
                    showError(msg);
                    toast(msg, 'error');
                } finally {
                    state.isSaving = false;
                    setBtnBusy(saveGalleryBtn, false);
                }
            });
        }

        if (useInPostBtn && typeof opts.onUseInPost === 'function') {
            useInPostBtn.addEventListener('click', async () => {
                if (!state.restoredResult || !state.restoredResult.restored_url) {
                    showError('Please restore a photo first.');
                    return;
                }
                setBtnBusy(useInPostBtn, true, 'Attaching…');
                showError('');
                try {
                    await Promise.resolve(opts.onUseInPost(state.restoredResult.restored_url, state.restoredResult));
                    showStatus('✅ Restored photo attached to your post!');
                } catch (err) {
                    const msg = (err && err.message) || 'Could not attach restored photo to post.';
                    showError(msg);
                    toast(msg, 'error');
                } finally {
                    setBtnBusy(useInPostBtn, false);
                }
            });
        }

        if (useAsAvatarBtn && typeof opts.onUseAsAvatar === 'function') {
            useAsAvatarBtn.addEventListener('click', async () => {
                if (!state.restoredResult || !state.restoredResult.restored_url) {
                    showError('Please restore a photo first.');
                    return;
                }
                setBtnBusy(useAsAvatarBtn, true, 'Loading…');
                showError('');
                try {
                    await Promise.resolve(opts.onUseAsAvatar(state.restoredResult.restored_url, state.restoredResult));
                    showStatus('✅ Loaded into Avatar Studio!');
                } catch (err) {
                    const msg = (err && err.message) || 'Could not load restored portrait into Avatar Studio.';
                    showError(msg);
                    toast(msg, 'error');
                } finally {
                    setBtnBusy(useAsAvatarBtn, false);
                }
            });
        }

        if (makeItMoveBtn) {
            makeItMoveBtn.addEventListener('click', async () => {
                if (state.isMoving) return;
                if (!state.restoredResult || !state.restoredResult.restored_url) {
                    showError('Please restore a photo first before making it move.');
                    return;
                }
                const restoredUrl = state.restoredResult.restored_url;
                state.isMoving = true;
                setBtnBusy(makeItMoveBtn, true, 'Animating…');
                showError('');
                showStatus('🎬 Bringing your restored photo to life (usually 10–25s)…');

                try {
                    let finalBoxes = sanitiseFaceBoxes(state.faceBoxes);
                    if (finalBoxes.length < 2 || state.restoredResult?.restoration_metrics?.border_trimmed) {
                        const postCropBoxes = await detectFaceBoxesSafe(restoredUrl);
                        if (postCropBoxes.length >= finalBoxes.length && postCropBoxes.length > 0) {
                            finalBoxes = postCropBoxes;
                            state.faceBoxes = postCropBoxes;
                        }
                    }
                    const faceCount = Math.max(parseInt(state.restoredResult.face_count || 0, 10) || 0, finalBoxes.length, 1);
                    const rawRec = state.restoredResult.recommended_preset || 'vintage_heirloom';
                    const normRec = rawRec === 'vintage_portrait'
                        ? 'vintage_heirloom'
                        : (rawRec === 'group_photo' ? 'group_warm_smiles' : rawRec);
                    const chosenPreset = presetSelect
                        ? (faceCount >= 2 && !isGroupPresetKey(presetSelect.value) ? 'group_warm_smiles' : presetSelect.value)
                        : (faceCount >= 2 ? 'group_warm_smiles' : normRec);

                    if (typeof opts.onMakeItMove === 'function') {
                        await Promise.resolve(opts.onMakeItMove({
                            restoredUrl: restoredUrl,
                            originalUrl: state.restoredResult.original_url || state.sourceImage,
                            faceBoxes: finalBoxes,
                            detectedFacesJson: serialiseDetectedFacesJson(finalBoxes),
                            faceCount: faceCount,
                            recommendedPreset: chosenPreset
                        }));
                        return;
                    }

                    // Inline Create Post Living Motion generation from the restored high-res PNG
                    const csrf = readCsrfToken();
                    const isGroup = Boolean(faceCount >= 2 || isGroupPresetKey(chosenPreset));
                    const resp = await fetch('/api/heirloom/generate-video', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrf,
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: JSON.stringify({
                            token: csrf,
                            csrf_token: csrf,
                            image_source: restoredUrl,
                            motion_preset: chosenPreset,
                            group_photo: isGroup,
                            face_boxes: finalBoxes,
                            detected_faces_json: serialiseDetectedFacesJson(finalBoxes),
                            output_format: 'portrait',
                            burn_captions: true,
                            cinematic_polish: true
                        })
                    });
                    const body = await readJsonSafely(resp, 'Living Motion video');
                    if (resp.status === 429 || (body && body.quota_exceeded)) {
                        throw new Error((body && (body.error || body.message)) || 'Daily Living Motion limit reached. Please try again tomorrow.');
                    }
                    if (!resp.ok || !body || body.success === false) {
                        throw new Error((body && (body.error || body.message)) || 'Unable to generate Living Motion video.');
                    }

                    let finalVid = body;
                    if (body.status === 'processing' && body.job_id) {
                        finalVid = await pollVideoStatus(body.job_id);
                    }
                    if (!finalVid || !finalVid.video_url) {
                        throw new Error('No playable Living Motion video was returned.');
                    }

                    state.lastVideoUrl = finalVid.video_url;
                    state.lastPosterUrl = finalVid.poster_url || restoredUrl;
                    if (videoPlayer) {
                        videoPlayer.src = finalVid.video_url;
                        videoPlayer.poster = state.lastPosterUrl;
                        videoPlayer.muted = true;
                        videoPlayer.playsInline = true;
                        videoPlayer.play().catch(() => {});
                    }
                    if (videoDlLink) {
                        videoDlLink.href = '/api/heirloom/download-video?url=' + encodeURIComponent(finalVid.video_url) + '&filename=living-motion-restored.mp4';
                    }
                    if (videoResultWrap) {
                        videoResultWrap.classList.remove('d-none');
                        if (typeof videoResultWrap.scrollIntoView === 'function') {
                            try { videoResultWrap.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); } catch (_) {}
                        }
                    }
                    showStatus('✅ Living Motion video ready! Tap "Attach Video to Post" to share it.');
                    toast('Living Motion video ready!', 'success');
                } catch (err) {
                    const msg = (err && err.message) || 'Could not animate restored photo.';
                    showError(msg);
                    toast(msg, 'error');
                } finally {
                    state.isMoving = false;
                    setBtnBusy(makeItMoveBtn, false);
                }
            });
        }

        if (attachVideoBtn && typeof opts.onAttachVideoToPost === 'function') {
            attachVideoBtn.addEventListener('click', () => {
                if (!state.lastVideoUrl) return;
                opts.onAttachVideoToPost(state.lastVideoUrl, state.lastPosterUrl);
            });
        }

        const ctrl = {
            setSourceImage: setSourceImage,
            refreshContextButton: refreshContextButton,
            getState: function () { return state; },
            reset: function () {
                state.sourceReadToken++;
                state.pendingSourcePromise = null;
                setSourceImage('', '');
                if (fileInput) fileInput.value = '';
                syncColourMode(true);
                if (autoFrameToggle) {
                    autoFrameToggle.checked = true;
                    autoFrameToggle.setAttribute('aria-checked', 'true');
                }
                setCompareSplit(50);
                refreshContextButton();
            }
        };

        root.__hrwCtrl = ctrl;
        setCompareSplit(50);
        refreshContextButton();
        return ctrl;
    }

    window.HeritageRestoreWidget = { mount: mount };
})(window, document);
