/**
 * Smart Face-Aware Portrait Framing Module
 *
 * Dynamically computes CSS object-position for portrait avatars and member cards
 * using native FaceDetector (when available), lazy-loaded MediaPipe BlazeFace,
 * and a fast synchronous Sobel + chrominance saliency fallback so low-framed
 * selfies, hats/headwear, and standing portraits never suffer blind top-crop clipping.
 */

const CACHE_KEY = 'fp_portrait_face_v1';
const CACHE_LIMIT = 250;
const MEDIAPIPE_VISION_BASE = 'https://cdn.jsdelivr.net/npm/@mediapipe/tasks-vision@0.10.14';
const BLAZE_FACE_MODEL = 'https://storage.googleapis.com/mediapipe-models/face_detector/blaze_face_short_range/float16/1/blaze_face_short_range.tflite';
const DETECT_TIMEOUT_MS = 8000;
const DETECTOR_IDLE_CLOSE_MS = 5000;

const memoryCache = new Map();
const pendingImages = new WeakSet();
const observedListeners = new WeakSet();

let storageLoaded = false;
let blazeFaceUnavailable = false;
let blazeDetectorPromise = null;
let idleCloseTimer = null;
let detectCanvas = null;
let detectCtx = null;

// Sequential detection queue to avoid concurrent WASM spikes
const detectQueue = [];
let queueRunning = false;

const clamp = (val, min, max) => Math.min(max, Math.max(min, val));

/**
 * Determine whether an image URL points to a built-in default vector avatar.
 *
 * @param {string} src
 * @returns {boolean}
 */
export function isDefaultAvatarSrc(src) {
  if (!src || typeof src !== 'string') return true;
  const clean = src.trim().split('#')[0].split('?')[0].toLowerCase();
  if (!clean) return true;
  return clean.endsWith('/avatarm.png') || clean.endsWith('/avatarf.png') || clean === 'avatarm.png' || clean === 'avatarf.png';
}

/**
 * Normalize a source URL into a stable cache key (pathname + search).
 *
 * @param {string} src
 * @returns {string}
 */
function normalizeCacheKey(src) {
  if (!src || typeof src !== 'string') return '';
  const trimmed = src.trim();
  if (!trimmed || trimmed.startsWith('data:') || trimmed.startsWith('blob:')) return '';
  try {
    const base = (typeof window !== 'undefined' && window.location && window.location.origin)
      ? window.location.origin
      : 'http://localhost';
    const parsed = new URL(trimmed, base);
    return parsed.pathname + parsed.search;
  } catch (_) {
    return trimmed;
  }
}

function loadCacheFromStorage() {
  if (storageLoaded) return;
  storageLoaded = true;
  if (typeof window === 'undefined' || !window.localStorage) return;
  try {
    const raw = window.localStorage.getItem(CACHE_KEY);
    if (!raw) return;
    const parsed = JSON.parse(raw);
    if (parsed && typeof parsed === 'object') {
      for (const [k, v] of Object.entries(parsed)) {
        if (v && typeof v === 'object' && v.focal) {
          memoryCache.set(k, v);
        }
      }
    }
  } catch (_) {
    // Ignore storage errors (private mode, quota, jsdom restrictions)
  }
}

function persistCacheToStorage() {
  if (typeof window === 'undefined' || !window.localStorage) return;
  try {
    const obj = {};
    for (const [k, v] of memoryCache.entries()) {
      obj[k] = v;
    }
    window.localStorage.setItem(CACHE_KEY, JSON.stringify(obj));
  } catch (_) {
    // Ignore storage quota / security exceptions
  }
}

/**
 * Retrieve cached framing data for an image source.
 *
 * @param {string} src
 * @returns {{ box: {x:number,y:number,w:number,h:number}|null, focal: {fx:number,fy:number}, source: string, ts: number }|null}
 */
export function getCachedPortraitData(src) {
  const key = normalizeCacheKey(src);
  if (!key) return null;
  loadCacheFromStorage();
  return memoryCache.get(key) || null;
}

/**
 * Persist framing data for an image source (LRU-bounded to 250 entries).
 *
 * @param {string} src
 * @param {{ box?: {x:number,y:number,w:number,h:number}|null, focal: {fx:number,fy:number}, source: string, ts?: number }} entry
 */
export function setCachedPortraitData(src, entry) {
  const key = normalizeCacheKey(src);
  if (!key || !entry || !entry.focal) return;
  loadCacheFromStorage();

  const normalizedEntry = {
    box: entry.box || null,
    focal: entry.focal,
    source: entry.source || 'saliency',
    ts: typeof entry.ts === 'number' ? entry.ts : Date.now(),
  };

  if (memoryCache.has(key)) {
    memoryCache.delete(key);
  }
  memoryCache.set(key, normalizedEntry);

  if (memoryCache.size > CACHE_LIMIT) {
    // Evict oldest by ts (or insertion order fallback)
    const entries = Array.from(memoryCache.entries()).sort((a, b) => (a[1].ts || 0) - (b[1].ts || 0));
    while (memoryCache.size > CACHE_LIMIT && entries.length > 0) {
      const oldest = entries.shift();
      if (oldest) memoryCache.delete(oldest[0]);
    }
  }

  persistCacheToStorage();
}

/**
 * Merge prominent detected face boxes (normalized [0..1]) into a single union box
 * so couples or parent-child portraits frame everyone without being pulled away
 * by tiny background bystanders (< 35% of largest face area).
 *
 * @param {Array<{x:number,y:number,w:number,h:number}>} boxes
 * @returns {{x:number,y:number,w:number,h:number}|null}
 */
export function mergeFaceBoxes(boxes) {
  if (!Array.isArray(boxes) || boxes.length === 0) return null;

  const valid = boxes
    .filter((b) => b && Number.isFinite(b.x) && Number.isFinite(b.y) && Number.isFinite(b.w) && Number.isFinite(b.h) && b.w > 0 && b.h > 0)
    .map((b) => {
      const x1 = clamp(b.x, 0, 1);
      const y1 = clamp(b.y, 0, 1);
      const x2 = clamp(b.x + b.w, 0, 1);
      const y2 = clamp(b.y + b.h, 0, 1);
      return { x: x1, y: y1, w: Math.max(0, x2 - x1), h: Math.max(0, y2 - y1) };
    })
    .filter((b) => b.w > 0 && b.h > 0);

  if (valid.length === 0) return null;

  valid.sort((a, b) => (b.w * b.h) - (a.w * a.h));
  const largestArea = valid[0].w * valid[0].h;
  const threshold = largestArea * 0.35;

  let minX = 1;
  let minY = 1;
  let maxX = 0;
  let maxY = 0;

  for (const box of valid) {
    if ((box.w * box.h) >= threshold) {
      if (box.x < minX) minX = box.x;
      if (box.y < minY) minY = box.y;
      if (box.x + box.w > maxX) maxX = box.x + box.w;
      if (box.y + box.h > maxY) maxY = box.y + box.h;
    }
  }

  return {
    x: clamp(minX, 0, 1),
    y: clamp(minY, 0, 1),
    w: clamp(maxX - minX, 0, 1),
    h: clamp(maxY - minY, 0, 1),
  };
}

/**
 * Compute exact CSS `object-position` percentages given a face bounding box
 * `{ x, y, w, h }` or focal point `{ fx, fy }`, natural image dimensions,
 * and container dimensions.
 *
 * @param {{x:number,y:number,w:number,h:number}|{fx:number,fy:number}} target
 * @param {number} naturalW
 * @param {number} naturalH
 * @param {number} boxW
 * @param {number} boxH
 * @returns {string}
 */
export function computeObjectPosition(target, naturalW, naturalH, boxW, boxH) {
  if (!target || !naturalW || !naturalH || !boxW || !boxH) {
    return '50% 35%';
  }

  const scale = Math.max(boxW / naturalW, boxH / naturalH);
  const dispW = naturalW * scale;
  const dispH = naturalH * scale;
  const overflowX = Math.max(0, dispW - boxW);
  const overflowY = Math.max(0, dispH - boxH);

  let posX = 50;
  let posY = 35;

  const isFaceBox = typeof target.x === 'number' && typeof target.y === 'number'
    && typeof target.w === 'number' && typeof target.h === 'number';

  if (isFaceBox) {
    const { x, y, w, h } = target;
    if (overflowX > 1) {
      const faceCenterX = x + w * 0.5;
      const offsetLeft = faceCenterX * dispW - 0.5 * boxW;
      posX = clamp((offsetLeft / overflowX) * 100, 0, 100);
    } else {
      posX = 50;
    }

    if (overflowY > 1) {
      const headTop = Math.max(0, y - h * 0.42);
      const headBot = Math.min(1, y + h * 1.12);
      const faceCenterY = y + h * 0.45;
      let offsetTop = faceCenterY * dispH - 0.44 * boxH;

      if ((headBot - headTop) * dispH <= boxH) {
        if (headBot * dispH - offsetTop > boxH) {
          offsetTop = headBot * dispH - boxH;
        }
        if (headTop * dispH < offsetTop) {
          offsetTop = headTop * dispH;
        }
      } else {
        offsetTop = (y + h * 0.48) * dispH - 0.48 * boxH;
      }

      posY = clamp((offsetTop / overflowY) * 100, 0, 100);
    } else {
      posY = 50;
    }
  } else {
    const fx = typeof target.fx === 'number' ? target.fx : 0.5;
    const fy = typeof target.fy === 'number' ? target.fy : 0.35;

    if (overflowX > 1) {
      posX = clamp(((fx * dispW - 0.5 * boxW) / overflowX) * 100, 0, 100);
    } else {
      posX = 50;
    }

    if (overflowY > 1) {
      posY = clamp(((fy * dispH - 0.45 * boxH) / overflowY) * 100, 0, 100);
    } else {
      posY = 50;
    }
  }

  const fmtX = Math.round(posX * 10) / 10;
  const fmtY = Math.round(posY * 10) / 10;
  return `${fmtX}% ${fmtY}%`;
}

/**
 * Synchronous, zero-network canvas saliency fallback (~1-2ms).
 * Evaluates edge energy + mild chrominance boost without upper-half bias or caps,
 * so lower-framed selfies and bright-sky portraits remain centered on the subject.
 *
 * @param {HTMLImageElement|HTMLCanvasElement} imgEl
 * @returns {{fx: number, fy: number}}
 */
export function analyzePortraitSaliency(imgEl) {
  const fallback = { fx: 0.5, fy: 0.35 };
  if (!imgEl || typeof document === 'undefined') return fallback;

  try {
    const S = 64;
    const canvas = document.createElement('canvas');
    canvas.width = S;
    canvas.height = S;
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    if (!ctx) return fallback;

    ctx.clearRect(0, 0, S, S);
    ctx.drawImage(imgEl, 0, 0, S, S);
    const imgData = ctx.getImageData(0, 0, S, S);
    const data = imgData && imgData.data;
    if (!data || data.length < S * S * 4) return fallback;

    let sumW = 0;
    let sumX = 0;
    let sumY = 0;

    for (let y = 1; y < S - 1; y++) {
      const normY = y / S;
      if (normY < 0.05 || normY > 0.94) continue;

      for (let x = 1; x < S - 1; x++) {
        const normX = x / S;
        if (normX < 0.05 || normX > 0.95) continue;

        const idx = (y * S + x) * 4;
        const r = data[idx];
        const g = data[idx + 1];
        const b = data[idx + 2];

        const lum = 0.299 * r + 0.587 * g + 0.114 * b;
        if (lum > 230 || lum < 10) continue;

        const idxRight = (y * S + (x + 1)) * 4;
        const idxDown = ((y + 1) * S + x) * 4;
        const gradX = Math.abs(r - data[idxRight]) + Math.abs(g - data[idxRight + 1]) + Math.abs(b - data[idxRight + 2]);
        const gradY = Math.abs(r - data[idxDown]) + Math.abs(g - data[idxDown + 1]) + Math.abs(b - data[idxDown + 2]);
        const edgeEnergy = (gradX + gradY) * 0.333;

        // Skip flat bright ceilings / sky regions
        if (edgeEnergy < 8 && lum > 175) continue;

        const minGB = Math.min(g, b);
        const isSkin = r > 55 && g > 32 && b > 18 && r > g && g >= b * 0.85 && (r - minGB) > 12 && (r - g) < 95;
        if (!isSkin && edgeEnergy < 6) continue;

        const skinBoost = isSkin ? 1.8 : 1.0;
        const centerPrior = (normX >= 0.18 && normX <= 0.82) ? 1.35 : 0.75;

        const weight = (edgeEnergy + (isSkin ? 6 : 0)) * skinBoost * centerPrior;
        sumW += weight;
        sumX += normX * weight;
        sumY += normY * weight;
      }
    }

    if (sumW <= 0) return fallback;

    return {
      fx: clamp(sumX / sumW, 0.20, 0.80),
      fy: clamp(sumY / sumW, 0.15, 0.82),
    };
  } catch (_) {
    return fallback;
  }
}

function scheduleDetectorIdleClose() {
  if (idleCloseTimer) {
    clearTimeout(idleCloseTimer);
    idleCloseTimer = null;
  }
  idleCloseTimer = setTimeout(() => {
    if (queueRunning || detectQueue.length > 0) return;
    const p = blazeDetectorPromise;
    blazeDetectorPromise = null;
    if (p) {
      p.then((detector) => {
        if (detector && typeof detector.close === 'function') {
          try { detector.close(); } catch (_) {}
        }
      }).catch(() => {});
    }
  }, DETECTOR_IDLE_CLOSE_MS);
}

async function getBlazeFaceDetector() {
  if (blazeFaceUnavailable || typeof window === 'undefined') return null;
  if (blazeDetectorPromise) return blazeDetectorPromise;

  blazeDetectorPromise = (async () => {
    let timerId = null;
    try {
      const timeoutPromise = new Promise((_, reject) => {
        timerId = setTimeout(() => reject(new Error('timeout')), DETECT_TIMEOUT_MS);
      });

      const loadPromise = (async () => {
        const vision = await import(/* @vite-ignore */ `${MEDIAPIPE_VISION_BASE}/vision_bundle.mjs`);
        const fileset = await vision.FilesetResolver.forVisionTasks(`${MEDIAPIPE_VISION_BASE}/wasm`);
        return await vision.FaceDetector.createFromOptions(fileset, {
          baseOptions: { modelAssetPath: BLAZE_FACE_MODEL, delegate: 'CPU' },
          runningMode: 'IMAGE',
          minDetectionConfidence: 0.45,
        });
      })();

      return await Promise.race([loadPromise, timeoutPromise]);
    } catch (_) {
      blazeFaceUnavailable = true;
      blazeDetectorPromise = null;
      return null;
    } finally {
      if (timerId) clearTimeout(timerId);
    }
  })();

  return blazeDetectorPromise;
}

async function detectWithBlazeFace(imgEl) {
  const detector = await getBlazeFaceDetector();
  if (!detector || !imgEl || !imgEl.naturalWidth || !imgEl.naturalHeight) return null;

  try {
    const nw = imgEl.naturalWidth;
    const nh = imgEl.naturalHeight;
    const scale = Math.min(1, 320 / Math.max(nw, nh));
    const cw = Math.max(32, Math.round(nw * scale));
    const ch = Math.max(32, Math.round(nh * scale));

    if (!detectCanvas) {
      detectCanvas = document.createElement('canvas');
      detectCtx = detectCanvas.getContext('2d');
    }
    if (!detectCtx) return null;

    detectCanvas.width = cw;
    detectCanvas.height = ch;
    detectCtx.clearRect(0, 0, cw, ch);
    detectCtx.drawImage(imgEl, 0, 0, cw, ch);

    const res = detector.detect(detectCanvas);
    const detections = (res && Array.isArray(res.detections)) ? res.detections : [];
    const boxes = detections
      .map((d) => d && d.boundingBox)
      .filter((b) => b && b.width > 0 && b.height > 0)
      .map((b) => ({
        x: b.originX / cw,
        y: b.originY / ch,
        w: b.width / cw,
        h: b.height / ch,
      }));

    return mergeFaceBoxes(boxes);
  } catch (_) {
    return null;
  }
}

async function detectWithNativeFaceDetector(imgEl) {
  if (typeof window === 'undefined' || typeof window.FaceDetector !== 'function') {
    return null;
  }
  const nw = imgEl.naturalWidth;
  const nh = imgEl.naturalHeight;
  if (!nw || !nh) return null;

  try {
    const fd = new window.FaceDetector({ fastMode: true, maxDetectedFaces: 4 });
    const faces = await fd.detect(imgEl);
    if (!Array.isArray(faces) || faces.length === 0) return null;
    const boxes = faces
      .map((f) => f && f.boundingBox)
      .filter((b) => b && b.width > 0 && b.height > 0)
      .map((b) => ({
        x: b.x / nw,
        y: b.y / nh,
        w: b.width / nw,
        h: b.height / nh,
      }));
    return mergeFaceBoxes(boxes);
  } catch (_) {
    return null;
  }
}

/**
 * Detect primary face bounding box using native FaceDetector first,
 * then MediaPipe BlazeFace Short-Range (sequentially queued).
 *
 * @param {HTMLImageElement} imgEl
 * @returns {Promise<{box: {x:number,y:number,w:number,h:number}, source: 'native'|'blazeface'}|null>}
 */
export async function detectFaceBox(imgEl) {
  if (!imgEl || !imgEl.naturalWidth || !imgEl.naturalHeight) return null;

  const nativeBox = await detectWithNativeFaceDetector(imgEl);
  if (nativeBox) {
    return { box: nativeBox, source: 'native' };
  }

  if (blazeFaceUnavailable) return null;

  return new Promise((resolve) => {
    detectQueue.push({ imgEl, resolve });
    drainDetectQueue();
  });
}

async function drainDetectQueue() {
  if (queueRunning) return;
  queueRunning = true;
  if (idleCloseTimer) {
    clearTimeout(idleCloseTimer);
    idleCloseTimer = null;
  }

  try {
    while (detectQueue.length > 0) {
      const item = detectQueue.shift();
      if (!item) continue;
      const box = await detectWithBlazeFace(item.imgEl);
      item.resolve(box ? { box, source: 'blazeface' } : null);
      // Yield between images so main thread stays responsive
      if (detectQueue.length > 0) {
        await new Promise((r) => setTimeout(r, 0));
      }
    }
  } finally {
    queueRunning = false;
    scheduleDetectorIdleClose();
  }
}

function measureContainerDimensions(imgEl) {
  let boxW = 0;
  let boxH = 0;
  if (imgEl && typeof imgEl.getBoundingClientRect === 'function') {
    const rect = imgEl.getBoundingClientRect();
    boxW = rect.width || 0;
    boxH = rect.height || 0;
  }
  if (!boxW && imgEl) boxW = imgEl.clientWidth || 0;
  if (!boxH && imgEl) boxH = imgEl.clientHeight || 0;

  if (!boxW || !boxH) {
    const parent = imgEl && imgEl.parentElement;
    if (parent && typeof parent.getBoundingClientRect === 'function') {
      const pRect = parent.getBoundingClientRect();
      if (!boxW) boxW = pRect.width || parent.clientWidth || 0;
      if (!boxH) boxH = pRect.height || parent.clientHeight || 0;
    }
  }

  return {
    boxW: boxW > 0 ? boxW : 300,
    boxH: boxH > 0 ? boxH : 260,
    isMeasured: boxW > 0 && boxH > 0,
  };
}

function applyEntryToElement(imgEl, entry) {
  if (!imgEl || !imgEl.naturalWidth || !imgEl.naturalHeight || !entry) return;
  const { boxW, boxH } = measureContainerDimensions(imgEl);
  const target = entry.box || entry.focal;
  const pos = computeObjectPosition(target, imgEl.naturalWidth, imgEl.naturalHeight, boxW, boxH);
  imgEl.style.objectPosition = pos;
  imgEl.dataset.portraitFramed = entry.source || 'saliency';
}

function processLoadedPortrait(imgEl) {
  if (!imgEl) return;
  const src = imgEl.currentSrc || imgEl.getAttribute('src') || imgEl.src || '';

  if (isDefaultAvatarSrc(src)) {
    imgEl.style.objectPosition = '50% 50%';
    imgEl.dataset.portraitFramed = 'default';
    return;
  }

  if (!imgEl.naturalWidth || !imgEl.naturalHeight) return;

  const cached = getCachedPortraitData(src);
  if (cached) {
    applyEntryToElement(imgEl, cached);
    if (cached.source === 'blazeface' || cached.source === 'native') {
      return;
    }
  } else {
    const focal = analyzePortraitSaliency(imgEl);
    const saliencyEntry = { box: null, focal, source: 'saliency', ts: Date.now() };
    applyEntryToElement(imgEl, saliencyEntry);
    setCachedPortraitData(src, saliencyEntry);
  }

  if (pendingImages.has(imgEl)) return;
  pendingImages.add(imgEl);

  detectFaceBox(imgEl)
    .then((detected) => {
      pendingImages.delete(imgEl);
      if (!detected || !detected.box) return;

      const currentSrc = imgEl.currentSrc || imgEl.getAttribute('src') || imgEl.src || '';
      if (normalizeCacheKey(currentSrc) !== normalizeCacheKey(src)) return;

      const box = detected.box;
      const entry = {
        box,
        focal: { fx: box.x + box.w * 0.5, fy: box.y + box.h * 0.5 },
        source: detected.source,
        ts: Date.now(),
      };
      setCachedPortraitData(src, entry);
      applyEntryToElement(imgEl, entry);
    })
    .catch(() => {
      pendingImages.delete(imgEl);
    });
}

/**
 * Frame a single portrait image element with smart face/saliency positioning.
 *
 * @param {HTMLImageElement} imgEl
 */
export function framePortraitImage(imgEl) {
  if (!imgEl || imgEl.tagName !== 'IMG') return;
  const src = imgEl.currentSrc || imgEl.getAttribute('src') || imgEl.src || '';

  if (isDefaultAvatarSrc(src)) {
    imgEl.style.objectPosition = '50% 50%';
    imgEl.dataset.portraitFramed = 'default';
    return;
  }

  if (imgEl.complete && imgEl.naturalWidth > 0) {
    processLoadedPortrait(imgEl);
    return;
  }

  if (!observedListeners.has(imgEl)) {
    observedListeners.add(imgEl);
    imgEl.addEventListener(
      'load',
      () => {
        observedListeners.delete(imgEl);
        processLoadedPortrait(imgEl);
      },
      { once: true }
    );
  }
}

/**
 * Frame all `[data-smart-portrait="1"]` images inside a root container.
 *
 * @param {Document|Element} [root=document]
 */
export function framePortraitsIn(root = typeof document !== 'undefined' ? document : null) {
  if (!root || typeof root.querySelectorAll !== 'function') return;
  root.querySelectorAll('img[data-smart-portrait="1"]').forEach((img) => {
    framePortraitImage(img);
  });
}

/**
 * Initialise global portrait framing, DOM observers, and resize/profile listeners.
 */
export function initPortraitFraming() {
  if (typeof window === 'undefined' || typeof document === 'undefined') return;

  window.AtgPortraitFraming = {
    framePortraitImage,
    framePortraitsIn,
    computeObjectPosition,
    analyzePortraitSaliency,
    isDefaultAvatarSrc,
  };

  framePortraitsIn(document);

  if (typeof MutationObserver !== 'undefined' && document.body) {
    const observer = new MutationObserver((mutations) => {
      for (const m of mutations) {
        if (m.type === 'attributes' && m.attributeName === 'src') {
          const target = m.target;
          if (target && target.tagName === 'IMG' && target.getAttribute('data-smart-portrait') === '1') {
            framePortraitImage(target);
          }
        } else if (m.type === 'childList' && m.addedNodes && m.addedNodes.length > 0) {
          m.addedNodes.forEach((node) => {
            if (!node || node.nodeType !== 1) return;
            if (node.tagName === 'IMG' && node.getAttribute('data-smart-portrait') === '1') {
              framePortraitImage(node);
            } else if (typeof node.querySelectorAll === 'function') {
              framePortraitsIn(node);
            }
          });
        }
      }
    });

    observer.observe(document.body, {
      childList: true,
      subtree: true,
      attributes: true,
      attributeFilter: ['src'],
    });
  }

  window.addEventListener('fp:profile-updated', () => {
    setTimeout(() => framePortraitsIn(document), 50);
  });

  let resizeTimer = null;
  window.addEventListener('resize', () => {
    if (resizeTimer) clearTimeout(resizeTimer);
    resizeTimer = setTimeout(() => {
      document.querySelectorAll('img[data-smart-portrait="1"]').forEach((img) => {
        const src = img.currentSrc || img.getAttribute('src') || img.src || '';
        if (isDefaultAvatarSrc(src) || !img.naturalWidth || !img.naturalHeight) return;
        const cached = getCachedPortraitData(src);
        if (cached) {
          applyEntryToElement(img, cached);
        } else {
          framePortraitImage(img);
        }
      });
    }, 200);
  });
}
