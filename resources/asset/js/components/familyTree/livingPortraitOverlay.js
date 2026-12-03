/**
 * Phase 3: Living Portraits — Tree Hover/Pen/Tap Overlay & Studio Controller.
 *
 * Performance & Privacy invariants:
 * - Zero eager MediaPipe WASM cost: mediapipeLandmarkerClient.js is imported dynamically ONLY inside the Studio.
 * - Single pooled off-SVG <canvas> keeps pan/pinch at 60fps and leaves SVG 100% pure for vector export.
 * - Animations trigger ONLY for nodes with data-ai-consent="granted" and respect VisualSupremacyRuntime.
 */

import { DeformablePhotoPuppet } from '../atgPuppetMeshEngine.js';
import { vseRuntime, initVisualSupremacy } from '@modernman00/shared-js-lib/VisualSupremacyRuntime.js';

function readCsrfToken() {
  if (typeof window !== 'undefined' && typeof window.$csrf === 'function') {
    const t = window.$csrf();
    if (t) return t;
  }
  const meta = document.querySelector('meta[name="csrf-token"]');
  if (meta && meta.getAttribute('content')) return meta.getAttribute('content');
  const inp = document.querySelector('#livingPortraitStudioModal input[name="token"], input[name="token"], input[name="_token"]');
  return inp ? inp.value : '';
}

function showUkToast(message, variant = 'info') {
  if (typeof window !== 'undefined' && typeof window.$toast === 'function') {
    window.$toast(message, variant);
    return;
  }
  if (typeof window !== 'undefined' && window.Swal && typeof window.Swal.fire === 'function') {
    window.Swal.fire({
      toast: true,
      position: 'top-end',
      icon: variant === 'error' ? 'error' : (variant === 'success' ? 'success' : 'info'),
      title: message,
      showConfirmButton: false,
      timer: 3200,
    });
  }
}

export function isReducedMotionActive() {
  if (vseRuntime && vseRuntime.reducedMotion) return true;
  if (typeof window !== 'undefined' && typeof window.matchMedia === 'function') {
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  }
  return false;
}

export function isPortraitMotionAllowed() {
  if (isReducedMotionActive()) return false;
  if (vseRuntime && vseRuntime.isLowPowerMode) return false;
  if (typeof document !== 'undefined' && document.hidden) return false;
  return true;
}

export async function decodePortraitImage(url) {
  if (!url) throw new Error('Missing portrait URL.');
  const load = (src, withCors) => new Promise((resolve, reject) => {
    const img = new Image();
    img.decoding = 'async';
    if (withCors) img.crossOrigin = 'anonymous';
    img.onload = () => resolve(img);
    img.onerror = () => reject(new Error('Image load failed.'));
    img.src = src;
  });

  const isCrossOrigin = typeof window !== 'undefined'
    && /^https?:\/\//i.test(url)
    && !url.startsWith(window.location.origin);

  if (!isCrossOrigin) {
    return load(url, false);
  }
  try {
    return await load(url, true);
  } catch (_) {
    return load(url, false);
  }
}

/**
 * Lightweight tree overlay: one pooled canvas animating only the hovered / tapped
 * portrait whose data-ai-consent="granted".
 */
export class TreeLivingPortraitOverlay {
  constructor({ container, getNodeById }) {
    this.container = typeof container === 'string' ? document.getElementById(container) : container;
    this.getNodeById = typeof getNodeById === 'function' ? getNodeById : () => null;
    this.puppet = new DeformablePhotoPuppet({ gridCols: 16, gridRows: 18 });
    this.imageCache = new Map();
    this.activeNodeId = null;
    this.activePointerType = null;
    this.rafId = null;
    this.holdTimer = null;
    this.reversing = false;
    this._boundCleanup = [];

    this.canvas = document.createElement('canvas');
    this.canvas.className = 'kinship-living-portrait-canvas';
    this.canvas.width = 160;
    this.canvas.height = 160;
    this.canvas.hidden = true;
    this.canvas.setAttribute('aria-hidden', 'true');
    this.ctx = this.canvas.getContext('2d');
  }

  init() {
    if (!this.container || !this.ctx) return false;
    if (typeof window !== 'undefined' && window.__FEATURE_LIVING_PORTRAITS__ !== true) {
      return false;
    }

    try { initVisualSupremacy(); } catch (_) {}

    const compStyle = typeof window !== 'undefined' && window.getComputedStyle
      ? window.getComputedStyle(this.container).position
      : '';
    if (compStyle === 'static' || !compStyle) {
      this.container.style.position = 'relative';
    }
    this.container.appendChild(this.canvas);

    const onPointerOver = (e) => {
      if (e.pointerType !== 'mouse' && e.pointerType !== 'pen') return;
      const nodeEl = e.target && e.target.closest ? e.target.closest('.kinship-node') : null;
      if (!nodeEl) return;
      if (nodeEl.getAttribute('data-ai-consent') !== 'granted') return;
      const nodeId = String(nodeEl.getAttribute('data-id') || '');
      if (!nodeId || this.activeNodeId === nodeId) return;
      this.activateNode(nodeId, nodeEl, { pointerType: e.pointerType });
    };

    const onPointerOut = (e) => {
      if (!this.activeNodeId) return;
      if (this.activePointerType === 'touch') return;
      const currentEl = e.target && e.target.closest ? e.target.closest('.kinship-node') : null;
      if (!currentEl || String(currentEl.getAttribute('data-id') || '') !== this.activeNodeId) return;
      const rel = e.relatedTarget && e.relatedTarget.closest ? e.relatedTarget.closest('.kinship-node') : null;
      if (rel === currentEl) return;
      this.easeOutAndHide();
    };

    const onNodeTap = (e) => {
      const detail = e && e.detail ? e.detail : {};
      if (detail.pointerType && detail.pointerType !== 'touch') return;
      const nodeId = String(detail.nodeId || '');
      if (!nodeId) return;
      const nodeEl = this.container.querySelector(`.kinship-node[data-id="${CSS.escape ? CSS.escape(nodeId) : nodeId}"]`);
      if (!nodeEl || nodeEl.getAttribute('data-ai-consent') !== 'granted') return;
      this.activateNode(nodeId, nodeEl, { pointerType: 'touch' });
    };

    const onCancel = () => this.stopAndHide();

    this._listen(this.container, 'pointerover', onPointerOver, { passive: true });
    this._listen(this.container, 'pointerout', onPointerOut, { passive: true });
    this._listen(this.container, 'kinship:node-tap', onNodeTap);
    this._listen(this.container, 'kinship:transform-start', onCancel);
    this._listen(window, 'resize', onCancel, { passive: true });
    this._listen(document, 'visibilitychange', () => {
      if (document.hidden) this.stopAndHide();
    });

    if (typeof window !== 'undefined' && typeof window.matchMedia === 'function') {
      const mq = window.matchMedia('(prefers-reduced-motion: reduce)');
      if (mq && typeof mq.addEventListener === 'function') {
        const onReduce = (ev) => {
          if (ev.matches) this.stopAndHide();
        };
        mq.addEventListener('change', onReduce);
        this._boundCleanup.push(() => mq.removeEventListener('change', onReduce));
      }
    }

    return true;
  }

  _listen(target, ev, fn, opts) {
    target.addEventListener(ev, fn, opts);
    this._boundCleanup.push(() => target.removeEventListener(ev, fn, opts));
  }

  async _getImage(url) {
    if (this.imageCache.has(url)) {
      return this.imageCache.get(url);
    }
    const img = await decodePortraitImage(url);
    if (this.imageCache.size >= 12) {
      const firstKey = this.imageCache.keys().next().value;
      this.imageCache.delete(firstKey);
    }
    this.imageCache.set(url, img);
    return img;
  }

  _syncCanvasRect(nodeEl) {
    const imgEl = nodeEl.querySelector('.kinship-node-portrait-img') || nodeEl.querySelector('image');
    if (!imgEl || !this.container) return false;
    const svg = this.container.querySelector('svg');
    if (svg && (svg.classList.contains('kinship-zoom-very-far') || svg.getAttribute('data-zoom-tier') === 'far')) {
      return false;
    }

    const containerRect = this.container.getBoundingClientRect();
    const imgRect = imgEl.getBoundingClientRect();
    if (!containerRect.width || imgRect.width < 28 || imgRect.height < 28) {
      return false;
    }

    const size = Math.round(Math.min(imgRect.width, imgRect.height));
    const dpr = Math.min(2, (typeof window !== 'undefined' && window.devicePixelRatio) || 1);
    this.canvas.width = Math.max(64, Math.round(size * dpr));
    this.canvas.height = Math.max(64, Math.round(size * dpr));
    this.canvas.style.left = `${(imgRect.left - containerRect.left).toFixed(1)}px`;
    this.canvas.style.top = `${(imgRect.top - containerRect.top).toFixed(1)}px`;
    this.canvas.style.width = `${imgRect.width.toFixed(1)}px`;
    this.canvas.style.height = `${imgRect.height.toFixed(1)}px`;
    return true;
  }

  async activateNode(nodeId, nodeEl, { pointerType = 'mouse' } = {}) {
    if (!isPortraitMotionAllowed()) return false;
    const consent = nodeEl.getAttribute('data-ai-consent');
    if (consent !== 'granted') return false;

    const nodeData = this.getNodeById(nodeId) || {};
    const imgUrl = nodeData.img || nodeEl.querySelector('image')?.getAttribute('href') || '';
    if (!imgUrl) return false;

    this.stopAndHide();
    this.activeNodeId = nodeId;
    this.activePointerType = pointerType;
    this.reversing = false;

    try {
      const img = await this._getImage(imgUrl);
      if (this.activeNodeId !== nodeId || !isPortraitMotionAllowed()) return false;
      if (!this._syncCanvasRect(nodeEl)) {
        this.stopAndHide();
        return false;
      }

      const isDeceased = Boolean(nodeData.isDeceased || nodeData.is_deceased || nodeEl.classList.contains('kinship-deceased'));
      this.canvas.style.filter = isDeceased ? 'grayscale(100%)' : 'none';

      this.puppet.setImage(img);
      const rigAnchors = nodeData.rigAnchors || (nodeData.raw && nodeData.raw.rigAnchors);
      if (rigAnchors) {
        this.puppet.applyLandmarks(rigAnchors);
      }

      const preset = nodeEl.getAttribute('data-expression-preset') || nodeData.expressionPreset || 'smile';
      const targetPreset = preset === 'original' ? 'smile' : preset;
      const intensity = typeof nodeData.smileIntensity === 'number' && nodeData.smileIntensity > 0
        ? nodeData.smileIntensity
        : 0.72;

      this.puppet.setExpressionPreset(targetPreset, {
        durationMs: 420,
        smileIntensity: intensity,
        triggerBlink: true,
      });

      this.canvas.hidden = false;
      this._runAnimationLoop(() => {
        if (this.activePointerType === 'touch' && !this.reversing) {
          this.holdTimer = setTimeout(() => {
            this.easeOutAndHide();
          }, 850);
        }
      });
      return true;
    } catch (_) {
      this.stopAndHide();
      return false;
    }
  }

  easeOutAndHide() {
    if (!this.activeNodeId || this.reversing) return;
    this.reversing = true;
    if (this.holdTimer) {
      clearTimeout(this.holdTimer);
      this.holdTimer = null;
    }
    this.puppet.setExpressionPreset('original', {
      durationMs: 360,
      triggerBlink: false,
    });
    this._runAnimationLoop(() => {
      this.stopAndHide();
    });
  }

  _runAnimationLoop(onSettled) {
    if (this.rafId !== null) {
      cancelAnimationFrame(this.rafId);
      this.rafId = null;
    }
    const t0 = performance.now();
    const tick = (now) => {
      if (!this.activeNodeId || !isPortraitMotionAllowed()) {
        this.stopAndHide();
        return;
      }
      const res = this.puppet.stepPortraitPreset(now, {
        reducedMotion: isReducedMotionActive(),
        elapsedSec: (now - t0) / 1000,
      });

      const cw = this.canvas.width;
      const ch = this.canvas.height;
      const iw = this.puppet.imgW || 1;
      const ih = this.puppet.imgH || 1;
      const scale = Math.max(cw / iw, ch / ih);
      const dw = iw * scale;
      const dh = ih * scale;
      const dx = (cw - dw) / 2;
      const dy = (ch - dh) / 2;

      this.ctx.clearRect(0, 0, cw, ch);
      this.puppet.render(this.ctx, dx, dy, dw, dh);

      if (res.settled) {
        this.rafId = null;
        if (typeof onSettled === 'function') onSettled();
        return;
      }
      this.rafId = requestAnimationFrame(tick);
    };
    this.rafId = requestAnimationFrame(tick);
  }

  stopAndHide() {
    if (this.rafId !== null) {
      cancelAnimationFrame(this.rafId);
      this.rafId = null;
    }
    if (this.holdTimer) {
      clearTimeout(this.holdTimer);
      this.holdTimer = null;
    }
    this.activeNodeId = null;
    this.activePointerType = null;
    this.reversing = false;
    this.canvas.hidden = true;
    if (this.ctx) {
      this.ctx.clearRect(0, 0, this.canvas.width, this.canvas.height);
    }
  }

  destroy() {
    this.stopAndHide();
    this._boundCleanup.forEach((off) => off());
    this._boundCleanup = [];
    if (this.canvas && this.canvas.parentElement) {
      this.canvas.parentElement.removeChild(this.canvas);
    }
  }
}

/**
 * Interactive Living Portrait Studio modal controller.
 */
export class LivingPortraitStudioController {
  constructor() {
    this.modalEl = document.getElementById('livingPortraitStudioModal');
    this.puppet = new DeformablePhotoPuppet({ gridCols: 20, gridRows: 22 });
    this.currentNodeId = '';
    this.ownerData = null;
    this.cachedLandmarks = null;
    this.currentPreset = 'original';
    this.smileStrength = 0.72;
    this.consentGranted = false;
    this.studioImg = null;
    this.rafId = null;
    this._wired = false;
  }

  wireEvents() {
    if (this._wired || !this.modalEl) return;
    this._wired = true;

    const consentBtn = document.getElementById('lpConsentToggleBtn');
    const slider = document.getElementById('lpSmileSlider');
    const blinkBtn = document.getElementById('lpPreviewBlinkBtn');
    const refineBtn = document.getElementById('lpRefineLandmarksBtn');
    const compareBtn = document.getElementById('lpCompareBeforeAfterBtn');
    const saveBtn = document.getElementById('lpSavePortraitBtn');
    const retryBtn = document.getElementById('lpRetryFetchBtn');

    if (consentBtn) {
      consentBtn.addEventListener('click', () => this.toggleConsent());
    }

    if (slider) {
      slider.addEventListener('input', (e) => {
        const val = Math.max(0, Math.min(100, Number(e.target.value) || 0));
        this.smileStrength = Math.round((val / 100) * 100) / 100;
        this.currentPreset = val <= 8 ? 'neutral' : 'smile';
        this.puppet.setSmileSlider(this.smileStrength);
        this._syncPresetButtons();
        this._renderSingleFrame();
      });
    }

    this.modalEl.querySelectorAll('[data-lp-preset]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const preset = btn.getAttribute('data-lp-preset') || 'smile';
        this.selectPreset(preset);
      });
    });

    if (blinkBtn) {
      blinkBtn.addEventListener('click', () => {
        if (!this.studioImg || isReducedMotionActive()) return;
        this.puppet.triggerGentleBlink();
        this._startStudioLoop();
      });
    }

    if (refineBtn) {
      refineBtn.addEventListener('click', () => this.runLazyMediaPipeDetection());
    }

    if (compareBtn) {
      compareBtn.addEventListener('click', () => this.openBeforeAfterComparison());
    }

    if (saveBtn) {
      saveBtn.addEventListener('click', () => this.saveLandmarksAndPreset());
    }

    if (retryBtn && this.currentNodeId) {
      retryBtn.addEventListener('click', () => this.open(this.currentNodeId));
    }

    this.modalEl.addEventListener('hidden.bs.modal', () => {
      this._stopStudioLoop();
    });
  }

  async open(nodeId) {
    if (!this.modalEl || window.__FEATURE_LIVING_PORTRAITS__ !== true) return;
    this.wireEvents();
    this.currentNodeId = String(nodeId || '');
    this._stopStudioLoop();
    this._setViewState('loading');

    if (window.bootstrap && window.bootstrap.Modal) {
      window.bootstrap.Modal.getOrCreateInstance(this.modalEl).show();
    }

    try {
      const resp = await fetch(`/member/organogram/portrait-asset/${encodeURIComponent(this.currentNodeId)}`, {
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
      });
      const json = await resp.json();
      if (!resp.ok || !json || !json.ok) {
        throw new Error((json && (json.message || json.error)) || 'Unable to load Living Portrait settings.');
      }

      this.ownerData = json.data;
      await this._hydrateFromOwnerData();
    } catch (err) {
      const errMsg = document.getElementById('lpErrorMessage');
      if (errMsg) errMsg.textContent = (err && err.message) || 'Network error while loading Living Portrait details.';
      this._setViewState('error');
    }
  }

  _setViewState(state) {
    const skel = document.getElementById('lpStudioSkeleton');
    const err = document.getElementById('lpStudioError');
    const body = document.getElementById('lpStudioMain');
    if (skel) skel.classList.toggle('d-none', state !== 'loading');
    if (err) err.classList.toggle('d-none', state !== 'error');
    if (body) body.classList.toggle('d-none', state !== 'ready');
  }

  async _hydrateFromOwnerData() {
    const d = this.ownerData;
    if (!d) return;

    const node = d.node || {};
    const asset = d.ownerAsset || {};

    const nameEl = document.getElementById('lpMemberName');
    const roleHintEl = document.getElementById('lpConsentPolicyHint');
    const noPhotoEl = document.getElementById('lpNoRealPhotoNotice');
    const studioWorkspace = document.getElementById('lpEditorControlsWrap');
    const reducedNote = document.getElementById('lpReducedMotionNotice');

    if (nameEl) {
      nameEl.textContent = node.fullName || 'Family Relative';
      nameEl.title = node.fullName || 'Family Relative';
    }
    if (roleHintEl) {
      roleHintEl.textContent = node.isDeceased
        ? 'In loving memory — authorised by you as family owner or manager. Your original archival photo is always preserved.'
        : 'Only you control how your photograph appears. Your original image is always preserved non-destructively.';
    }
    if (reducedNote) {
      reducedNote.classList.toggle('d-none', !isReducedMotionActive());
    }

    this.consentGranted = asset.aiConsentStatus === 'granted';
    this.currentPreset = this.consentGranted ? (asset.expressionPreset || 'smile') : 'original';

    let parsedLandmarks = null;
    if (asset.landmarksJson) {
      try {
        parsedLandmarks = typeof asset.landmarksJson === 'string'
          ? JSON.parse(asset.landmarksJson)
          : asset.landmarksJson;
      } catch (_) {}
    }
    this.cachedLandmarks = parsedLandmarks;
    this.smileStrength = (parsedLandmarks && typeof parsedLandmarks.smileIntensity === 'number')
      ? parsedLandmarks.smileIntensity
      : (this.currentPreset === 'smile' ? 0.72 : (this.currentPreset === 'neutral' ? 0.0 : 0.72));

    const slider = document.getElementById('lpSmileSlider');
    if (slider) {
      slider.value = String(Math.round((this.currentPreset === 'neutral' ? 0 : this.smileStrength) * 100));
    }

    this._syncConsentUi();
    this._syncPresetButtons();

    const hasPhoto = Boolean(node.hasRealPhoto && (asset.originalAssetUrl || node.avatarUrl));
    if (noPhotoEl) noPhotoEl.classList.toggle('d-none', hasPhoto);
    if (studioWorkspace) studioWorkspace.classList.toggle('d-none', !hasPhoto || !this.consentGranted);

    const canvas = document.getElementById('lpStudioCanvas');
    if (hasPhoto && canvas) {
      const url = asset.originalAssetUrl || node.avatarUrl;
      try {
        const img = await decodePortraitImage(url);
        this.studioImg = img;
        this.puppet.setImage(img);
        if (parsedLandmarks) {
          this.puppet.applyLandmarks(parsedLandmarks);
          this._setLandmarkStatus(
            parsedLandmarks.source === 'mediapipe_face_landmarker_478'
              ? '478-point facial landmarks cached'
              : 'Smart portrait framing cached'
          );
        } else {
          this._setLandmarkStatus('Smart pixel framing (tap HD refine for 478-point mesh)');
        }
        canvas.style.filter = node.isDeceased ? 'grayscale(100%)' : 'none';
        this.puppet.renderStaticPreset(
          canvas.getContext('2d'),
          0,
          0,
          canvas.width,
          canvas.height,
          { preset: this.currentPreset, smileStrength: this.smileStrength }
        );
      } catch (_) {
        this._setLandmarkStatus('Portrait preview unavailable offline.');
      }
    }

    this._setViewState('ready');

    // Auto-run lazy MediaPipe 478-point detection when consent is granted and landmarks aren't cached yet
    if (hasPhoto && this.consentGranted && !this.cachedLandmarks) {
      this.runLazyMediaPipeDetection();
    }
  }

  _setLandmarkStatus(text) {
    const el = document.getElementById('lpLandmarkStatus');
    if (el) el.textContent = text;
  }

  _syncConsentUi() {
    const badge = document.getElementById('lpConsentBadge');
    const toggleBtn = document.getElementById('lpConsentToggleBtn');
    const controlsWrap = document.getElementById('lpEditorControlsWrap');
    const enhancedBadge = document.getElementById('lpStudioEnhancedBadge');
    const hasPhoto = Boolean(this.ownerData && this.ownerData.node && this.ownerData.node.hasRealPhoto);

    if (badge) {
      badge.textContent = this.consentGranted ? 'Consent granted' : 'Not enabled';
      badge.className = this.consentGranted
        ? 'badge rounded-pill bg-success px-3 py-1'
        : 'badge rounded-pill bg-secondary px-3 py-1';
    }
    if (toggleBtn) {
      toggleBtn.disabled = !hasPhoto;
      toggleBtn.textContent = this.consentGranted ? 'Revoke consent & restore original' : 'Enable Living Portrait';
      toggleBtn.className = this.consentGranted
        ? 'btn btn-outline-danger fw-semibold px-3 rounded-pill flex-shrink-0'
        : 'btn btn-warning text-dark fw-bold px-4 rounded-pill flex-shrink-0';
    }
    if (controlsWrap) {
      controlsWrap.classList.toggle('d-none', !hasPhoto || !this.consentGranted);
    }
    if (enhancedBadge) {
      const showEnhanced = this.consentGranted && this.currentPreset !== 'original';
      enhancedBadge.classList.toggle('d-none', !showEnhanced);
    }
  }

  _syncPresetButtons() {
    if (!this.modalEl) return;
    this.modalEl.querySelectorAll('[data-lp-preset]').forEach((btn) => {
      const isMatch = btn.getAttribute('data-lp-preset') === this.currentPreset;
      btn.classList.toggle('btn-warning', isMatch);
      btn.classList.toggle('text-dark', isMatch);
      btn.classList.toggle('btn-outline-light', !isMatch);
      btn.setAttribute('aria-pressed', isMatch ? 'true' : 'false');
    });
    const enhancedBadge = document.getElementById('lpStudioEnhancedBadge');
    if (enhancedBadge) {
      enhancedBadge.classList.toggle('d-none', !(this.consentGranted && this.currentPreset !== 'original'));
    }
  }

  selectPreset(preset) {
    this.currentPreset = preset;
    const slider = document.getElementById('lpSmileSlider');
    if (preset === 'neutral') {
      this.smileStrength = 0;
      if (slider) slider.value = '0';
    } else if (preset === 'smile') {
      if (this.smileStrength < 0.25) this.smileStrength = 0.72;
      if (slider) slider.value = String(Math.round(this.smileStrength * 100));
    }
    this._syncPresetButtons();
    if (!this.studioImg) return;

    if (isReducedMotionActive()) {
      this._renderSingleFrame();
      return;
    }

    this.puppet.setExpressionPreset(preset, {
      durationMs: 420,
      smileIntensity: this.smileStrength,
      triggerBlink: preset !== 'original',
    });
    this._startStudioLoop();
  }

  _renderSingleFrame() {
    const canvas = document.getElementById('lpStudioCanvas');
    if (!canvas || !this.studioImg) return;
    const ctx = canvas.getContext('2d');
    if (!ctx) return;
    const cw = canvas.width;
    const ch = canvas.height;
    const iw = this.puppet.imgW || 1;
    const ih = this.puppet.imgH || 1;
    const scale = Math.max(cw / iw, ch / ih);
    const dw = iw * scale;
    const dh = ih * scale;
    ctx.clearRect(0, 0, cw, ch);
    this.puppet.renderStaticPreset(ctx, (cw - dw) / 2, (ch - dh) / 2, dw, dh, {
      preset: this.currentPreset,
      smileStrength: this.smileStrength,
    });
  }

  _startStudioLoop() {
    this._stopStudioLoop();
    const canvas = document.getElementById('lpStudioCanvas');
    if (!canvas || !this.studioImg) return;
    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    const t0 = performance.now();
    const tick = (now) => {
      const res = this.puppet.stepPortraitPreset(now, {
        reducedMotion: isReducedMotionActive(),
        elapsedSec: (now - t0) / 1000,
      });
      const cw = canvas.width;
      const ch = canvas.height;
      const iw = this.puppet.imgW || 1;
      const ih = this.puppet.imgH || 1;
      const scale = Math.max(cw / iw, ch / ih);
      const dw = iw * scale;
      const dh = ih * scale;
      ctx.clearRect(0, 0, cw, ch);
      this.puppet.render(ctx, (cw - dw) / 2, (ch - dh) / 2, dw, dh);

      if (res.settled) {
        this.rafId = null;
        return;
      }
      this.rafId = requestAnimationFrame(tick);
    };
    this.rafId = requestAnimationFrame(tick);
  }

  _stopStudioLoop() {
    if (this.rafId !== null) {
      cancelAnimationFrame(this.rafId);
      this.rafId = null;
    }
  }

  async toggleConsent() {
    if (!this.currentNodeId) return;
    const btn = document.getElementById('lpConsentToggleBtn');
    const nextStatus = this.consentGranted ? 'revoked' : 'granted';
    if (btn) btn.disabled = true;

    try {
      const token = readCsrfToken();
      const resp = await fetch('/member/organogram/portrait-consent', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': token,
        },
        body: JSON.stringify({
          node_id: this.currentNodeId,
          consent_status: nextStatus,
          expression_preset: nextStatus === 'granted' ? 'smile' : 'original',
          token,
        }),
      });
      const json = await resp.json();
      if (!resp.ok || !json || !json.ok) {
        throw new Error((json && (json.message || json.error)) || 'Unable to update consent.');
      }

      const payload = json.data || {};
      if (this.ownerData) {
        this.ownerData.ownerAsset = payload.ownerAsset || this.ownerData.ownerAsset;
      }
      this.consentGranted = nextStatus === 'granted';
      this.currentPreset = payload.treeHook ? payload.treeHook.expressionPreset : (this.consentGranted ? 'smile' : 'original');
      if (!this.consentGranted) {
        this.cachedLandmarks = null;
      }
      this._syncConsentUi();
      this._syncPresetButtons();
      this._syncLiveTreeNode(this.currentNodeId, payload.treeHook);
      showUkToast(json.message || 'Living Portrait consent updated.', 'success');

      if (this.consentGranted) {
        this.selectPreset(this.currentPreset);
        if (!this.cachedLandmarks && this.studioImg) {
          this.runLazyMediaPipeDetection();
        }
      } else {
        this.selectPreset('original');
      }
    } catch (err) {
      showUkToast((err && err.message) || 'Could not update Living Portrait consent.', 'error');
    } finally {
      if (btn) btn.disabled = false;
    }
  }

  async runLazyMediaPipeDetection() {
    if (!this.studioImg) return;
    const btn = document.getElementById('lpRefineLandmarksBtn');
    if (btn) btn.disabled = true;
    this._setLandmarkStatus('Loading 478-point Face Landmarker…');

    try {
      const mod = await import('./mediapipeLandmarkerClient.js');
      const res = await mod.detectPortraitLandmarks(this.studioImg, {
        smileIntensity: this.smileStrength,
      });

      if (res && res.ok && res.landmarks) {
        this.cachedLandmarks = res.landmarks;
        this.puppet.applyLandmarks(res.landmarks);
        this._setLandmarkStatus('478-point facial landmarks locked & ready');
        if (!isReducedMotionActive()) {
          this.puppet.setExpressionPreset(this.currentPreset === 'original' ? 'smile' : this.currentPreset, {
            durationMs: 420,
            smileIntensity: this.smileStrength,
            triggerBlink: true,
          });
          this._startStudioLoop();
        } else {
          this._renderSingleFrame();
        }
      } else {
        this._setLandmarkStatus((res && res.reason) || 'Using automatic geometric portrait framing.');
      }
    } catch (_) {
      this._setLandmarkStatus('Using automatic geometric portrait framing.');
    } finally {
      if (btn) btn.disabled = false;
    }
  }

  _buildCurrentLandmarksPayload() {
    const r = this.puppet.rig;
    const round4 = (n) => Math.round(Math.max(0, Math.min(1, Number(n) || 0.5)) * 10000) / 10000;
    const normPt = (p) => ({ x: round4(p.x), y: round4(p.y) });

    if (this.cachedLandmarks && this.cachedLandmarks.rig) {
      return {
        ...this.cachedLandmarks,
        smileIntensity: round4(this.smileStrength),
      };
    }

    return {
      version: 1,
      source: 'pixel_heuristic',
      smileIntensity: round4(this.smileStrength),
      rig: {
        headCenter: normPt(r.headCenter),
        leftEye: normPt(r.leftEye),
        rightEye: normPt(r.rightEye),
        mouth: normPt(r.mouth),
        neckY: round4(r.neckY),
      },
      contour: [],
    };
  }

  async saveLandmarksAndPreset() {
    if (!this.currentNodeId || !this.consentGranted) return;
    const btn = document.getElementById('lpSavePortraitBtn');
    if (btn) btn.disabled = true;

    try {
      const token = readCsrfToken();
      const landmarksPayload = this._buildCurrentLandmarksPayload();
      const resp = await fetch('/member/organogram/portrait-landmarks', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': token,
        },
        body: JSON.stringify({
          node_id: this.currentNodeId,
          expression_preset: this.currentPreset,
          landmarks: landmarksPayload,
          token,
        }),
      });
      const json = await resp.json();
      if (!resp.ok || !json || !json.ok) {
        throw new Error((json && (json.message || json.error)) || 'Unable to save portrait settings.');
      }

      const data = json.data || {};
      this.cachedLandmarks = landmarksPayload;
      this._syncLiveTreeNode(this.currentNodeId, data.treeHook);
      showUkToast(json.message || 'Living Portrait settings saved.', 'success');
    } catch (err) {
      showUkToast((err && err.message) || 'Could not save portrait settings.', 'error');
    } finally {
      if (btn) btn.disabled = false;
    }
  }

  openBeforeAfterComparison() {
    if (!this.ownerData || typeof window.__expandThenNow !== 'function') {
      showUkToast('Comparison viewer is not ready yet.', 'info');
      return;
    }

    const asset = this.ownerData.ownerAsset || {};
    const node = this.ownerData.node || {};
    const originalUrl = asset.originalAssetUrl || node.avatarUrl || '';
    if (!originalUrl || !this.studioImg) return;

    const snap = document.createElement('canvas');
    snap.width = 512;
    snap.height = 512;
    const sctx = snap.getContext('2d');
    if (!sctx) return;

    const iw = this.puppet.imgW || 512;
    const ih = this.puppet.imgH || 512;
    const scale = Math.max(512 / iw, 512 / ih);
    const dw = iw * scale;
    const dh = ih * scale;
    this.puppet.renderStaticPreset(sctx, (512 - dw) / 2, (512 - dh) / 2, dw, dh, {
      preset: this.currentPreset === 'original' ? 'smile' : this.currentPreset,
      smileStrength: this.smileStrength,
    });

    let afterDataUrl = originalUrl;
    try {
      afterDataUrl = snap.toDataURL('image/png');
    } catch (_) {
      showUkToast('Unable to export cross-origin image comparison preview.', 'info');
      return;
    }

    const afterLabel = this.currentPreset === 'neutral'
      ? 'Composed Neutral'
      : `Warm Smile (${Math.round(this.smileStrength * 100)}%)`;

    window.__expandThenNow(
      {
        before_img: originalUrl,
        after_img: afterDataUrl,
        before_label: 'Original photo',
        after_label: afterLabel,
        delta_badge: '✨ Living Portrait',
        comparison_mode: 'living_portrait',
        fullName: node.fullName || 'Living Portrait',
      },
      {
        fullName: node.fullName || 'Living Portrait',
        post_desc: node.isDeceased
          ? 'Non-destructive Living Portrait tribute — original archival photograph preserved unchanged.'
          : 'Non-destructive Living Portrait enhancement — your original photograph stays completely intact.',
      }
    );
  }

  _syncLiveTreeNode(nodeId, treeHook) {
    if (!treeHook) return;
    const tree = typeof window !== 'undefined' ? window.family : null;
    if (tree && Array.isArray(tree.nodes)) {
      const target = tree.nodes.find((n) => String(n.id) === String(nodeId));
      if (target) {
        target.aiConsentStatus = treeHook.aiConsentStatus;
        target.hasOriginal = Boolean(treeHook.hasOriginal);
        target.expressionPreset = treeHook.expressionPreset;
        target.smileIntensity = treeHook.smileIntensity;
        target.hasLandmarks = Boolean(treeHook.hasLandmarks);
        target.rigAnchors = treeHook.rigAnchors || null;
        if (target.raw) {
          Object.assign(target.raw, {
            aiConsentStatus: treeHook.aiConsentStatus,
            hasOriginal: Boolean(treeHook.hasOriginal),
            expressionPreset: treeHook.expressionPreset,
            smileIntensity: treeHook.smileIntensity,
            hasLandmarks: Boolean(treeHook.hasLandmarks),
            rigAnchors: treeHook.rigAnchors || null,
          });
        }
      }
      if (typeof tree.render === 'function') {
        tree.render();
      } else if (typeof tree.draw === 'function') {
        tree.draw();
      }
    }
    const cardBadge = document.getElementById('cardEnhancedBadge');
    if (cardBadge) {
      cardBadge.classList.toggle(
        'd-none',
        !(treeHook.aiConsentStatus === 'granted' && treeHook.expressionPreset !== 'original')
      );
    }
  }
}

export function initLivingPortraits() {
  if (typeof window === 'undefined' || window.__FEATURE_LIVING_PORTRAITS__ !== true) {
    return null;
  }

  const container = document.getElementById('tree');
  const overlay = container
    ? new TreeLivingPortraitOverlay({
        container,
        getNodeById: (id) => {
          const nodes = window.family && Array.isArray(window.family.nodes) ? window.family.nodes : [];
          return nodes.find((n) => String(n.id) === String(id)) || null;
        },
      })
    : null;
  if (overlay) {
    overlay.init();
  }

  const studio = new LivingPortraitStudioController();
  window.__livingPortraitOverlay = overlay;
  window.__livingPortraitStudio = studio;
  window.__openLivingPortraitStudio = (nodeId) => studio.open(nodeId);
  return { overlay, studio };
}

if (typeof document !== 'undefined') {
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => initLivingPortraits(), { once: true });
  } else {
    initLivingPortraits();
  }
}
