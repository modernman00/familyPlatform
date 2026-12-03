/**
 * Lazy-loaded MediaPipe 478-Point Face Landmarker Client (Tier 2).
 *
 * Loaded via dynamic import() ONLY inside the Living Portrait Studio when
 * initialising or refining facial landmarks. Normalised coordinates are cached in
 * member_photo_assets.landmarks_json so Family Tree rendering stays instant with
 * zero WASM downloads.
 */

export const MEDIAPIPE_VISION_BASE = 'https://cdn.jsdelivr.net/npm/@mediapipe/tasks-vision@0.10.14';
export const MEDIAPIPE_FACE_LANDMARKER_MODEL =
  'https://storage.googleapis.com/mediapipe-models/face_landmarker/face_landmarker/float16/1/face_landmarker.task';

// Key eye, lip, brow & oval landmark indices from the 478-point FaceMesh topology
export const KEY_CONTOUR_INDICES = [
  1, 13, 14, 61, 291, 152, 10, 234, 454,
  33, 133, 159, 145, 362, 263, 386, 374,
  70, 63, 105, 66, 107, 336, 296, 334, 293, 300,
  205, 425, 37, 0, 267, 84, 17, 314,
  78, 95, 88, 178, 87, 317, 402, 318, 324, 308,
];

function round4(n) {
  const clamped = Math.max(0, Math.min(1, Number(n) || 0));
  return Math.round(clamped * 10000) / 10000;
}

function avgPoint(landmarks, indices) {
  let sx = 0;
  let sy = 0;
  let count = 0;
  for (const idx of indices) {
    const pt = landmarks[idx];
    if (pt && typeof pt.x === 'number' && typeof pt.y === 'number') {
      sx += pt.x;
      sy += pt.y;
      count++;
    }
  }
  if (!count) return { x: 0.5, y: 0.5 };
  return { x: round4(sx / count), y: round4(sy / count) };
}

/**
 * Extract compact normalised rig anchors + contour sample from a 478-point detection.
 *
 * @param {Array<{x:number, y:number, z?:number}>} landmarks
 * @param {number} [smileIntensity=0.72]
 */
export function extractCompactLandmarksFrom478(landmarks, smileIntensity = 0.72) {
  if (!Array.isArray(landmarks) || landmarks.length < 468) {
    throw new Error('Expected at least 468 MediaPipe face landmarks.');
  }

  const pick = (idx) => {
    const pt = landmarks[idx] || { x: 0.5, y: 0.5 };
    return { x: round4(pt.x), y: round4(pt.y) };
  };

  const leftEye = avgPoint(landmarks, [33, 133, 159, 145]);
  const rightEye = avgPoint(landmarks, [362, 263, 386, 374]);
  const mouth = avgPoint(landmarks, [13, 14]);
  const chin = pick(152);

  const rig = {
    headCenter: pick(1),
    leftEye,
    rightEye,
    leftEyeUpper: pick(159),
    leftEyeLower: pick(145),
    rightEyeUpper: pick(386),
    rightEyeLower: pick(374),
    mouth,
    leftMouthCorner: pick(61),
    rightMouthCorner: pick(291),
    upperLip: pick(13),
    lowerLip: pick(14),
    leftCheek: pick(205),
    rightCheek: pick(425),
    chin,
    neckY: round4(Math.min(0.92, chin.y + 0.08)),
  };

  const contour = [];
  for (const idx of KEY_CONTOUR_INDICES) {
    const pt = landmarks[idx];
    if (pt && typeof pt.x === 'number' && typeof pt.y === 'number') {
      contour.push({ i: idx, x: round4(pt.x), y: round4(pt.y) });
    }
  }

  return {
    version: 1,
    source: 'mediapipe_face_landmarker_478',
    smileIntensity: round4(Math.max(0, Math.min(1, Number(smileIntensity) || 0.72))),
    rig,
    contour,
  };
}

let _visionModulePromise = null;

async function loadVisionModule() {
  if (!_visionModulePromise) {
    _visionModulePromise = import(/* @vite-ignore */ `${MEDIAPIPE_VISION_BASE}/vision_bundle.mjs`);
  }
  return _visionModulePromise;
}

/**
 * Lazy-load MediaPipe Face Landmarker WASM, detect 478 landmarks on an image,
 * return compact normalised coordinates, and immediately release WASM memory.
 *
 * @param {HTMLImageElement|HTMLCanvasElement} imageEl
 * @param {{ smileIntensity?: number, timeoutMs?: number }} [options]
 */
export async function detectPortraitLandmarks(imageEl, { smileIntensity = 0.72, timeoutMs = 8000 } = {}) {
  if (!imageEl) {
    return { ok: false, fallback: true, reason: 'No portrait image available.' };
  }

  let landmarker = null;
  let timerId = null;
  let aborted = false;

  try {
    const timeoutPromise = new Promise((_, reject) => {
      timerId = setTimeout(() => {
        aborted = true;
        reject(new Error('Landmark detection timed out.'));
      }, timeoutMs);
    });

    const detectPromise = (async () => {
      const vision = await loadVisionModule();
      const fileset = await vision.FilesetResolver.forVisionTasks(`${MEDIAPIPE_VISION_BASE}/wasm`);
      const instance = await vision.FaceLandmarker.createFromOptions(fileset, {
        baseOptions: {
          modelAssetPath: MEDIAPIPE_FACE_LANDMARKER_MODEL,
          delegate: 'CPU',
        },
        runningMode: 'IMAGE',
        numFaces: 1,
        minFaceDetectionConfidence: 0.45,
        minFacePresenceConfidence: 0.45,
        outputFaceBlendshapes: false,
      });
      if (aborted) {
        if (typeof instance.close === 'function') {
          try { instance.close(); } catch (_) {}
        }
        return { ok: false, fallback: true, reason: 'Landmark detection timed out.' };
      }
      landmarker = instance;

      // Draw onto an explicit max-1024px canvas so SVG/high-res photos process fast & safely
      const w = imageEl.naturalWidth || imageEl.width || 512;
      const h = imageEl.naturalHeight || imageEl.height || 512;
      const scale = Math.min(1, 1024 / Math.max(w, h, 1));
      const c = document.createElement('canvas');
      c.width = Math.max(128, Math.round(w * scale));
      c.height = Math.max(128, Math.round(h * scale));
      const ctx = c.getContext('2d');
      if (!ctx) throw new Error('Canvas 2D context unavailable.');
      ctx.drawImage(imageEl, 0, 0, c.width, c.height);

      const result = landmarker.detect(c);
      const face = result && Array.isArray(result.faceLandmarks) ? result.faceLandmarks[0] : null;
      if (!face || face.length < 468) {
        return {
          ok: false,
          fallback: true,
          reason: 'No facial landmarks matched — using automatic portrait framing.',
        };
      }

      const compact = extractCompactLandmarksFrom478(face, smileIntensity);
      return {
        ok: true,
        fallback: false,
        landmarks: compact,
      };
    })();

    return await Promise.race([detectPromise, timeoutPromise]);
  } catch (err) {
    return {
      ok: false,
      fallback: true,
      reason: (err && err.message) ? err.message : 'Unable to initialise landmark model.',
    };
  } finally {
    if (timerId) clearTimeout(timerId);
    if (landmarker && typeof landmarker.close === 'function') {
      try {
        landmarker.close();
      } catch (_) {}
    }
  }
}
