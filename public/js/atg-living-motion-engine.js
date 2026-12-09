/**
 * ATG Sovereign Living Motion Engine (v3.0 — WebGL2 478-Point Delaunay Morph & Formant Lip-Sync)
 *
 * Uses free, open-source browser primitives:
 *  - Apache 2.0 @mediapipe/tasks-vision (478-point Face Landmarker)
 *  - Zero-dependency O(n log n) Bowyer-Watson Delaunay Triangulation
 *  - WebGL2 Dual-Texture Mesh Morph Shader (with Canvas2D Piecewise Affine Triangle fallback)
 *  - Real-time Web Audio F1/F2 Formant Viseme Lip-Sync (zero robotic speechSynthesis)
 */
(function (global) {
  'use strict';

  if (global && global.AtgLivingMotionEngine && global.AtgLivingMotionShare && global.__AtgSpeechSync) {
    return;
  }

  var MEDIAPIPE_BASE = 'https://cdn.jsdelivr.net/npm/@mediapipe/tasks-vision@0.10.14';
  var MEDIAPIPE_MODEL = 'https://storage.googleapis.com/mediapipe-models/face_landmarker/face_landmarker/float16/1/face_landmarker.task';

  // High-signal subset of MediaPipe 478 landmarks (face oval, brows, eyes, nose, outer+inner lips, cheeks)
  var FACE_ANCHOR_INDICES = [
    10, 338, 297, 332, 284, 251, 389, 356, 454, 323, 361, 288, 397, 365, 379, 378,
    400, 377, 152, 148, 176, 149, 150, 136, 172, 58, 132, 93, 234, 127, 162, 21,
    54, 103, 67, 109,
    // Brows
    70, 63, 105, 66, 107, 336, 296, 334, 293, 300,
    // Left eye
    33, 160, 159, 158, 133, 153, 145, 144,
    // Right eye
    362, 385, 386, 387, 263, 373, 374, 380,
    // Nose
    168, 6, 197, 195, 5, 4, 1, 98, 327,
    // Outer & inner lips (expanded inner ring for clean WebGL2 Delaunay syllable articulation)
    61, 185, 40, 39, 37, 0, 267, 269, 270, 409, 291, 375, 321, 405, 314, 17, 84, 181, 91, 146,
    78, 191, 80, 81, 82, 13, 312, 311, 310, 415, 308, 324, 318, 402, 317, 14, 87, 178, 88, 95,
    // Cheeks & chin
    205, 425, 207, 427
  ];

  // Semantic roles & anatomic weights for direct MediaPipe 478-point lip & jaw vertex deformation
  var UPPER_LIP_OUTER_WEIGHTS = { 0: 1.0, 37: 0.85, 267: 0.85, 39: 0.65, 269: 0.65, 40: 0.45, 270: 0.45, 185: 0.25, 409: 0.25 };
  var UPPER_LIP_INNER_WEIGHTS = { 13: 1.0, 82: 0.85, 312: 0.85, 81: 0.65, 311: 0.65, 80: 0.45, 310: 0.45, 191: 0.25, 415: 0.25 };
  var LOWER_LIP_OUTER_WEIGHTS = { 17: 1.0, 84: 0.88, 314: 0.88, 181: 0.68, 405: 0.68, 91: 0.46, 321: 0.46, 146: 0.25, 375: 0.25 };
  // Monotonic anatomical weights from center (14) -> 87/317 -> 178/402 -> 88/318 -> 95/324 (corners 78/308)
  var LOWER_LIP_INNER_WEIGHTS = { 14: 1.0, 87: 0.88, 317: 0.88, 178: 0.68, 402: 0.68, 88: 0.46, 318: 0.46, 95: 0.25, 324: 0.25 };
  var INNER_LIP_SEAM_PAIRS = [
    [13, 14], [82, 87], [312, 317], [81, 178], [311, 402],
    [80, 88], [310, 318], [191, 95], [415, 324]
  ];
  var JAW_CHIN_WEIGHTS = { 152: 1.0, 148: 0.85, 377: 0.85, 176: 0.65, 400: 0.65, 149: 0.45, 378: 0.45, 150: 0.30, 379: 0.30, 136: 0.18, 365: 0.18, 172: 0.10, 397: 0.10 };
  var CHEEK_SMILE_WEIGHTS = { 205: 0.55, 425: 0.55, 207: 0.40, 427: 0.40 };
  var MOUTH_CORNER_SIDES = { 61: -1, 78: -1, 291: 1, 308: 1 };

  // Precomputed slot map from MediaPipe 478 landmark ID -> index inside one face's anchor block
  var ANCHOR_SLOT_BY_LM = Object.create(null);
  for (var _lmSlot = 0; _lmSlot < FACE_ANCHOR_INDICES.length; _lmSlot++) {
    ANCHOR_SLOT_BY_LM[FACE_ANCHOR_INDICES[_lmSlot]] = _lmSlot;
  }

  // Speech-sync DSP constants matching server-side PcmVisemeAnalyzer (2-frame attack / 3-frame release)
  var GROUP_MAX_NUM_FACES = 10;
  var SPEECH_ATTACK_ALPHA = 0.55;
  var SPEECH_RELEASE_ALPHA = 0.42;
  var SPEECH_CLOSE_THRESHOLD = 0.15;
  var SPEECH_ABS_NOISE_FLOOR = 0.015;

  function createAudioDspState() {
    return {
      env: 0,
      peakRef: 0.18,
      medianRef: 0.08,
      silentRun: 0,
      smoothedHigh: 0.25,
      smoothedZcrHz: 450,
      wasClosed: true
    };
  }

  function hasAttachedAudioSource(el) {
    if (!el) return false;
    if (typeof el.getAttribute === 'function') {
      var attrSrc = el.getAttribute('src');
      if (typeof attrSrc === 'string') return attrSrc.trim().length > 0;
      return Boolean(el.srcObject);
    }
    if (typeof el.src === 'string') return el.src.trim().length > 0;
    return true;
  }

  /**
   * Compute per-frame normalized RMS, sample-rate-invariant ZCR, low/high bin energy ratio,
   * and frame-rate-independent 2-frame attack / 3-frame release (30 fps ref) viseme state
   * from Web Audio AnalyserNode buffers.
   */
  function analyzeAnalyserBuffers(timeData, freqData, sampleRate, dspState, dtSec) {
    var state = dspState || createAudioDspState();
    var sr = sampleRate && sampleRate > 4000 ? sampleRate : 48000;
    var stepFrames = Math.max(
      0.15,
      Math.min(3.0, ((typeof dtSec === 'number' && isFinite(dtSec) && dtSec > 0) ? dtSec : (1 / 30)) * 30)
    );
    var attAlpha = 1 - Math.pow(1 - SPEECH_ATTACK_ALPHA, stepFrames);
    var relAlpha = 1 - Math.pow(1 - SPEECH_RELEASE_ALPHA, stepFrames);
    var peakDecay = Math.pow(0.992, stepFrames);
    var medAlpha = 1 - Math.pow(0.92, stepFrames);
    var specAlpha = 1 - Math.pow(0.40, stepFrames);

    var rawRms = 0;
    var zcrHz = 0;

    if (timeData && timeData.length > 1) {
      var n = timeData.length;
      var isByte = (timeData instanceof Uint8Array);
      var mean = 0;
      for (var i = 0; i < n; i++) {
        mean += isByte ? ((timeData[i] - 128) / 128) : timeData[i];
      }
      mean /= n;

      var sumSq = 0;
      var crossings = 0;
      var prevSign = 0;
      var hyst = 0.0005;
      for (var k = 0; k < n; k++) {
        var x = (isByte ? ((timeData[k] - 128) / 128) : timeData[k]) - mean;
        sumSq += x * x;
        if (x > hyst) {
          if (prevSign === -1) crossings++;
          prevSign = 1;
        } else if (x < -hyst) {
          if (prevSign === 1) crossings++;
          prevSign = -1;
        }
      }
      rawRms = Math.sqrt(sumSq / n);
      var zcr = crossings / (n - 1);
      zcrHz = 0.5 * zcr * sr;
    }

    var lowEnergy = 0;
    var highEnergy = 0;
    var totalBinSum = 0;
    if (freqData && freqData.length > 0) {
      var nyquist = sr / 2;
      var binHz = nyquist / freqData.length;
      for (var b = 0; b < freqData.length; b++) {
        var hz = b * binHz;
        var mag = freqData[b] / 255;
        totalBinSum += mag;
        var e = mag * mag;
        if (hz >= 140 && hz < 1100) {
          lowEnergy += e;
        } else if (hz >= 1100 && hz <= 4800) {
          highEnergy += e;
        }
      }
      // Fallback RMS estimate from spectrum when time-domain buffer is unavailable
      if (!timeData || !timeData.length) {
        rawRms = (totalBinSum / freqData.length) * 0.75;
      }
    }

    var bandSum = lowEnergy + highEnergy;
    var highShare = bandSum > 1e-9 ? (highEnergy / bandSum) : 0;
    var lowHighRatio = highEnergy > 1e-9 ? Math.min(50, lowEnergy / highEnergy) : (lowEnergy > 1e-9 ? 50 : 0);

    // Adaptive peak & noise-floor tracking
    if (rawRms > SPEECH_ABS_NOISE_FLOOR) {
      if (rawRms > state.peakRef) {
        var pkUp = 1 - Math.pow(0.7, stepFrames);
        state.peakRef = state.peakRef + pkUp * (rawRms - state.peakRef);
      } else {
        state.peakRef = Math.max(0.08, state.peakRef * peakDecay);
      }
      state.medianRef = state.medianRef + medAlpha * (rawRms - state.medianRef);
    }

    var noiseGate = Math.max(SPEECH_ABS_NOISE_FLOOR, 0.18 * state.medianRef);
    var rawNorm = 0;
    var isBilabialClosure = false;
    if (rawRms > noiseGate) {
      rawNorm = Math.min(1, (rawRms - noiseGate) / Math.max(0.04, state.peakRef - noiseGate));
      if (rawRms < 0.36 * state.medianRef && highShare < 0.12 && zcrHz < 400) {
        isBilabialClosure = true;
      }
    }

    var targetRms = isBilabialClosure ? 0 : rawNorm;
    if (isBilabialClosure) {
      state.env = 0;
      state.silentRun += stepFrames;
    } else if (targetRms > state.env) {
      // Fast 2-frame attack (30 fps reference)
      state.env += attAlpha * (targetRms - state.env);
      state.silentRun = 0;
    } else {
      // Smooth 3-frame release (30 fps reference)
      state.env += relAlpha * (targetRms - state.env);
      if (targetRms <= 0) {
        state.silentRun += stepFrames;
      } else {
        state.silentRun = 0;
      }
    }

    var viseme = 'closed';
    var stateIdx = 0;
    if (isBilabialClosure || state.silentRun >= 2.99 || state.env < SPEECH_CLOSE_THRESHOLD) {
      if (isBilabialClosure || state.silentRun >= 2.99) state.env = 0;
      viseme = 'closed';
      stateIdx = 0;
      state.wasClosed = true;
    } else {
      if (targetRms > 0) {
        if (state.wasClosed) {
          state.smoothedHigh = highShare;
          state.smoothedZcrHz = zcrHz;
        } else {
          state.smoothedHigh += specAlpha * (highShare - state.smoothedHigh);
          state.smoothedZcrHz += specAlpha * (zcrHz - state.smoothedZcrHz);
        }
      }
      state.wasClosed = false;
      var isSpread = (state.smoothedHigh >= 0.42)
        || (state.smoothedZcrHz >= 1150)
        || (lowHighRatio > 0 && lowHighRatio < 1.25 && state.smoothedZcrHz >= 850);
      if (isSpread) {
        viseme = 'wide_smile_spread';
        stateIdx = 2;
      } else {
        viseme = 'open_vowel';
        stateIdx = 1;
      }
    }

    return {
      rms: clamp01(state.env),
      highShare: clamp01(highShare),
      zcrHz: zcrHz,
      lowHighRatio: lowHighRatio,
      viseme: viseme,
      stateIdx: stateIdx
    };
  }

  /**
   * Sample a server-computed compact PHP PCM viseme timeline at exact audio currentTimeSec.
   */
  function sampleVisemeTimeline(timeline, currentTimeSec) {
    if (!timeline || !timeline.has_speech || !Array.isArray(timeline.visemes) || !timeline.visemes.length) {
      return { rms: 0, highShare: 0, zcrHz: 0, lowHighRatio: 0, viseme: 'closed', stateIdx: 0 };
    }
    var fps = timeline.fps > 0 ? timeline.fps : 30;
    var t = typeof currentTimeSec === 'number' && isFinite(currentTimeSec) ? currentTimeSec : 0;
    var lastSec = typeof timeline.last_speech_sec === 'number' ? timeline.last_speech_sec : timeline.duration;
    if (t < 0 || (lastSec > 0 && t > lastSec + (3.5 / fps))) {
      return { rms: 0, highShare: 0, zcrHz: 0, lowHighRatio: 0, viseme: 'closed', stateIdx: 0 };
    }

    var exact = t * fps;
    var idx = Math.floor(exact);
    if (idx < 0 || idx >= timeline.visemes.length) {
      return { rms: 0, highShare: 0, zcrHz: 0, lowHighRatio: 0, viseme: 'closed', stateIdx: 0 };
    }
    var nextIdx = Math.min(timeline.visemes.length - 1, idx + 1);
    var frac = exact - idx;

    var curState = timeline.visemes[idx] | 0;
    var rmsA = Array.isArray(timeline.rms) ? (timeline.rms[idx] || 0) : (curState > 0 ? 0.7 : 0);
    var rmsB = Array.isArray(timeline.rms) ? (timeline.rms[nextIdx] || 0) : rmsA;
    var highA = Array.isArray(timeline.high) ? (timeline.high[idx] || 0) : (curState === 2 ? 0.75 : 0.15);
    var highB = Array.isArray(timeline.high) ? (timeline.high[nextIdx] || 0) : highA;

    if (curState === 0 && (timeline.visemes[nextIdx] | 0) === 0) {
      return { rms: 0, highShare: 0, zcrHz: 0, lowHighRatio: 0, viseme: 'closed', stateIdx: 0 };
    }

    var rms = clamp01(rmsA + (rmsB - rmsA) * frac);
    var highShare = clamp01(highA + (highB - highA) * frac);
    if (curState === 0 || rms < SPEECH_CLOSE_THRESHOLD * 0.85) {
      return { rms: curState === 0 ? 0 : rms * 0.4, highShare: highShare, zcrHz: 0, lowHighRatio: 0, viseme: 'closed', stateIdx: 0 };
    }

    return {
      rms: rms,
      highShare: highShare,
      zcrHz: 0,
      lowHighRatio: highShare > 0.01 ? ((1 - highShare) / highShare) : 50,
      viseme: curState === 2 ? 'wide_smile_spread' : 'open_vowel',
      stateIdx: curState
    };
  }

  /**
   * Compute per-vertex (dx, dy) lip & jaw displacements for MediaPipe 478-point Delaunay vertices.
   * Displacements are proportional to detected face height & mouth width and strictly clamped to avoid tearing.
   */
  function computeLipVertexDeltas(points, faceCount, speechState, scaleFactor) {
    var count = points ? points.length : 0;
    var deltas = new Float32Array(count * 2);
    if (!count || !faceCount || !speechState || speechState.rms <= 0.002 || speechState.viseme === 'closed') {
      return deltas;
    }

    var env = clamp01(speechState.rms);
    var highShare = clamp01(speechState.highShare || 0);
    var isSpread = (speechState.viseme === 'wide_smile_spread' || speechState.stateIdx === 2);
    var scale = typeof scaleFactor === 'number' ? scaleFactor : 1.0;

    var openAmt = env * (isSpread ? 0.58 : 1.0) * scale;
    var spreadAmt = isSpread
      ? (env * (0.45 + 0.55 * highShare) * scale)
      : (-env * (1.0 - highShare) * 0.30 * scale);

    var blockLen = FACE_ANCHOR_INDICES.length;
    var slotForehead = ANCHOR_SLOT_BY_LM[10];
    var slotChin = ANCHOR_SLOT_BY_LM[152];
    var slotLeftCorner = ANCHOR_SLOT_BY_LM[61];
    var slotRightCorner = ANCHOR_SLOT_BY_LM[291];

    var activeFaces = Math.min(faceCount, Math.floor(count / blockLen));
    for (var fi = 0; fi < activeFaces; fi++) {
      var base = fi * blockLen;
      var pTop = points[base + slotForehead];
      var pChin = points[base + slotChin];
      var pLeft = points[base + slotLeftCorner];
      var pRight = points[base + slotRightCorner];
      if (!pTop || !pChin || !pLeft || !pRight) continue;

      var faceH = Math.max(0.08, Math.min(0.85, Math.abs(pChin.y - pTop.y)));
      var mouthW = Math.max(0.04, Math.min(0.50, Math.hypot(pRight.x - pLeft.x, pRight.y - pLeft.y)));

      for (var j = 0; j < blockLen; j++) {
        var lmId = FACE_ANCHOR_INDICES[j];
        var vi = base + j;
        var dx = 0;
        var dy = 0;

        if (UPPER_LIP_INNER_WEIGHTS[lmId]) {
          dy -= openAmt * faceH * 0.024 * UPPER_LIP_INNER_WEIGHTS[lmId];
        } else if (UPPER_LIP_OUTER_WEIGHTS[lmId]) {
          dy -= openAmt * faceH * 0.016 * UPPER_LIP_OUTER_WEIGHTS[lmId];
        } else if (LOWER_LIP_INNER_WEIGHTS[lmId]) {
          dy += openAmt * faceH * 0.076 * LOWER_LIP_INNER_WEIGHTS[lmId];
        } else if (LOWER_LIP_OUTER_WEIGHTS[lmId]) {
          dy += openAmt * faceH * 0.062 * LOWER_LIP_OUTER_WEIGHTS[lmId];
        } else if (MOUTH_CORNER_SIDES[lmId]) {
          dx += MOUTH_CORNER_SIDES[lmId] * spreadAmt * mouthW * 0.095;
          if (spreadAmt > 0) {
            dy -= spreadAmt * faceH * 0.010;
          }
        } else if (JAW_CHIN_WEIGHTS[lmId]) {
          dy += openAmt * faceH * 0.044 * JAW_CHIN_WEIGHTS[lmId];
        } else if (CHEEK_SMILE_WEIGHTS[lmId] && spreadAmt > 0) {
          dy -= spreadAmt * faceH * 0.008 * CHEEK_SMILE_WEIGHTS[lmId];
        }

        if (dx !== 0 || dy !== 0) {
          deltas[vi * 2] = Math.max(-0.04, Math.min(0.04, dx));
          deltas[vi * 2 + 1] = Math.max(-0.06, Math.min(0.06, dy));
        }
      }
    }

    return deltas;
  }

  /**
   * Compute synchronized gentle head-tilt, nod & smile micro-motion for EVERY detected face
   * in group_photo / group_celebration renders (up to GROUP_MAX_NUM_FACES = 4).
   */
  function computeGroupMultiFaceDeltas(points, faceCount, elapsedSec, scaleFactor) {
    var count = points ? points.length : 0;
    var deltas = new Float32Array(count * 2);
    if (!count || !faceCount) {
      return deltas;
    }

    var blockLen = FACE_ANCHOR_INDICES.length;
    var activeFaces = Math.min(faceCount, GROUP_MAX_NUM_FACES, Math.floor(count / blockLen));
    if (activeFaces <= 0) {
      return deltas;
    }

    var t = (typeof elapsedSec === 'number' && isFinite(elapsedSec)) ? elapsedSec : 0;
    var scale = typeof scaleFactor === 'number' ? scaleFactor : 1.0;

    var slotForehead = ANCHOR_SLOT_BY_LM[10];
    var slotChin = ANCHOR_SLOT_BY_LM[152];
    var slotNose = ANCHOR_SLOT_BY_LM[1];
    var slotLeftCorner = ANCHOR_SLOT_BY_LM[61];
    var slotRightCorner = ANCHOR_SLOT_BY_LM[291];

    var EYE_CRINKLE_SLOTS = [
      ANCHOR_SLOT_BY_LM[145], ANCHOR_SLOT_BY_LM[153],
      ANCHOR_SLOT_BY_LM[374], ANCHOR_SLOT_BY_LM[380]
    ];
    var CHEEK_SLOTS = [
      ANCHOR_SLOT_BY_LM[205], ANCHOR_SLOT_BY_LM[425],
      ANCHOR_SLOT_BY_LM[207], ANCHOR_SLOT_BY_LM[427]
    ];
    var SMILE_CORNER_SLOTS = [
      { slot: ANCHOR_SLOT_BY_LM[61], side: -1 },
      { slot: ANCHOR_SLOT_BY_LM[78], side: -1 },
      { slot: ANCHOR_SLOT_BY_LM[291], side: 1 },
      { slot: ANCHOR_SLOT_BY_LM[308], side: 1 }
    ];

    for (var fi = 0; fi < activeFaces; fi++) {
      var base = fi * blockLen;
      var pTop = points[base + slotForehead];
      var pChin = points[base + slotChin];
      var pNose = points[base + slotNose];
      var pLeft = points[base + slotLeftCorner];
      var pRight = points[base + slotRightCorner];
      if (!pTop || !pChin || !pNose) continue;

      var faceH = Math.max(0.06, Math.min(0.85, Math.abs(pChin.y - pTop.y)));
      var mouthW = (pLeft && pRight)
        ? Math.max(0.03, Math.min(0.45, Math.hypot(pRight.x - pLeft.x, pRight.y - pLeft.y)))
        : (faceH * 0.32);

      // Gentle phase offset per face so subjects move harmoniously rather than robotically in lockstep
      var phase = fi * 0.22;
      var tiltEnv = 0.5 - 0.5 * Math.cos(t * 1.15 + phase);
      var towardCentre = Math.max(-1, Math.min(1, (0.5 - pNose.x) * 2.2));
      var tiltRad = (towardCentre * 0.022 * tiltEnv + Math.sin(t * 0.95 + phase) * 0.014) * scale;
      var cosT = Math.cos(tiltRad);
      var sinT = Math.sin(tiltRad);
      var nodY = Math.sin(t * 1.45 + phase * 0.8) * faceH * 0.012 * scale;
      var smileAmt = (0.5 - 0.5 * Math.cos(t * 1.15 + fi * 0.18)) * scale;

      var pivotX = pChin.x;
      var pivotY = pChin.y;

      for (var j = 0; j < blockLen; j++) {
        var vi = base + j;
        var pt = points[vi];
        var rx = pt.x - pivotX;
        var ry = pt.y - pivotY;
        var rotDx = (rx * cosT - ry * sinT) - rx;
        var rotDy = (rx * sinT + ry * cosT) - ry + nodY;
        deltas[vi * 2] = rotDx;
        deltas[vi * 2 + 1] = rotDy;
      }

      for (var sc = 0; sc < SMILE_CORNER_SLOTS.length; sc++) {
        var cItem = SMILE_CORNER_SLOTS[sc];
        if (typeof cItem.slot !== 'number') continue;
        var cVi = base + cItem.slot;
        deltas[cVi * 2] += cItem.side * mouthW * 0.055 * smileAmt;
        deltas[cVi * 2 + 1] -= faceH * 0.018 * smileAmt;
      }

      for (var ck = 0; ck < CHEEK_SLOTS.length; ck++) {
        var ckSlot = CHEEK_SLOTS[ck];
        if (typeof ckSlot !== 'number') continue;
        deltas[(base + ckSlot) * 2 + 1] -= faceH * 0.014 * smileAmt;
      }

      for (var ec = 0; ec < EYE_CRINKLE_SLOTS.length; ec++) {
        var ecSlot = EYE_CRINKLE_SLOTS[ec];
        if (typeof ecSlot !== 'number') continue;
        deltas[(base + ecSlot) * 2 + 1] -= faceH * 0.009 * smileAmt;
      }

      for (var cj = 0; cj < blockLen; cj++) {
        var cvi = base + cj;
        deltas[cvi * 2] = Math.max(-0.035, Math.min(0.035, deltas[cvi * 2]));
        deltas[cvi * 2 + 1] = Math.max(-0.035, Math.min(0.035, deltas[cvi * 2 + 1]));
      }
    }

    return deltas;
  }

  /**
   * Extract normalized [0..1] face bounding boxes sorted left-to-right from MediaPipe face landmarks.
   */
  function extractNormalizedFaceBoxes(faces, maxFaces) {
    if (!Array.isArray(faces) || !faces.length) return [];
    var limit = Math.max(1, Math.min(GROUP_MAX_NUM_FACES, maxFaces || GROUP_MAX_NUM_FACES));
    var sorted = faces.filter(function (f) {
      return Array.isArray(f) && f.length >= 20;
    }).slice().sort(function (a, b) {
      return ((a[1] && a[1].x) || 0) - ((b[1] && b[1].x) || 0);
    });

    var boxes = [];
    for (var i = 0; i < Math.min(limit, sorted.length); i++) {
      var lms = sorted[i];
      var minX = 1, minY = 1, maxX = 0, maxY = 0;
      for (var j = 0; j < lms.length; j++) {
        var lx = clamp01(lms[j].x);
        var ly = clamp01(lms[j].y);
        if (lx < minX) minX = lx;
        if (ly < minY) minY = ly;
        if (lx > maxX) maxX = lx;
        if (ly > maxY) maxY = ly;
      }
      var bw = maxX - minX;
      var bh = maxY - minY;
      if (bw >= 0.03 && bh >= 0.03) {
        var rw = Math.round(bw * 100000) / 100000;
        var rh = Math.round(bh * 100000) / 100000;
        boxes.push({
          x: Math.round(minX * 100000) / 100000,
          y: Math.round(minY * 100000) / 100000,
          w: rw,
          h: rh,
          width: rw,
          height: rh
        });
      }
    }
    return boxes;
  }

  // 16 fixed perimeter frame anchors so background/shoulders stay anchored cleanly
  var PERIMETER_ANCHORS = [
    { x: 0.0, y: 0.0 }, { x: 0.33, y: 0.0 }, { x: 0.67, y: 0.0 }, { x: 1.0, y: 0.0 },
    { x: 1.0, y: 0.33 }, { x: 1.0, y: 0.67 }, { x: 1.0, y: 1.0 },
    { x: 0.67, y: 1.0 }, { x: 0.33, y: 1.0 }, { x: 0.0, y: 1.0 },
    { x: 0.0, y: 0.67 }, { x: 0.0, y: 0.33 },
    { x: 0.25, y: 0.85 }, { x: 0.5, y: 0.88 }, { x: 0.75, y: 0.85 }, { x: 0.5, y: 0.12 }
  ];

  var _visionModPromise = null;
  var _landmarkerPromise = null;

  function loadFaceLandmarker() {
    if (_landmarkerPromise) return _landmarkerPromise;
    _landmarkerPromise = (function () {
      var loadMod = _visionModPromise || import(/* @vite-ignore */ MEDIAPIPE_BASE + '/vision_bundle.mjs');
      _visionModPromise = loadMod;
      return loadMod.then(function (vision) {
        return vision.FilesetResolver.forVisionTasks(MEDIAPIPE_BASE + '/wasm').then(function (fileset) {
          return vision.FaceLandmarker.createFromOptions(fileset, {
            baseOptions: {
              modelAssetPath: MEDIAPIPE_MODEL,
              delegate: 'CPU'
            },
            runningMode: 'IMAGE',
            numFaces: GROUP_MAX_NUM_FACES,
            minFaceDetectionConfidence: 0.35,
            minFacePresenceConfidence: 0.35,
            outputFaceBlendshapes: false
          });
        });
      });
    })().catch(function () {
      _landmarkerPromise = null;
      return null;
    });
    return _landmarkerPromise;
  }

  /**
   * Prepare a triangulation-only copy of landmark points with a tiny vertical micro-separation
   * between tightly closed upper & lower inner-lip seam pairs so Bowyer-Watson never evicts
   * upper-lip vertices when a portrait's mouth starts shut (rest UVs/coords remain untouched).
   */
  function prepareTriangulationPoints(points, faceCount) {
    if (!Array.isArray(points) || !points.length) return [];
    var out = new Array(points.length);
    for (var i = 0; i < points.length; i++) {
      out[i] = { x: points[i].x, y: points[i].y };
    }
    var blockLen = FACE_ANCHOR_INDICES.length;
    var activeFaces = Math.min(faceCount || 0, Math.floor(points.length / blockLen));
    for (var fi = 0; fi < activeFaces; fi++) {
      var base = fi * blockLen;
      for (var p = 0; p < INNER_LIP_SEAM_PAIRS.length; p++) {
        var upIdx = base + ANCHOR_SLOT_BY_LM[INNER_LIP_SEAM_PAIRS[p][0]];
        var loIdx = base + ANCHOR_SLOT_BY_LM[INNER_LIP_SEAM_PAIRS[p][1]];
        var up = out[upIdx];
        var lo = out[loIdx];
        if (!up || !lo) continue;
        if (lo.y - up.y < 0.0016) {
          var midY = (up.y + lo.y) * 0.5;
          up.y = clamp01(midY - 0.0008);
          lo.y = clamp01(midY + 0.0008);
        }
      }
    }
    return out;
  }

  /**
   * Bowyer-Watson O(n log n) 2D Delaunay Triangulation.
   * Returns Uint16Array of triangle vertex index triplets.
   */
  function triangulatePoints(points) {
    var n = points.length;
    if (n < 3) return new Uint16Array(0);

    // Clone and apply microscopic deterministic tie-break on exact coincident coordinates
    // + outward convexity nudge (1e-4) on non-corner perimeter anchors so collinear border
    // vertices never form degenerate r2=Infinity circumcircles that drop boundary triangles.
    var allPts = new Array(n + 3);
    for (var ci = 0; ci < n; ci++) {
      var px = points[ci].x;
      var py = points[ci].y;
      var isLeftEdge = px <= 1e-6 && py > 1e-4 && py < 1 - 1e-4;
      var isRightEdge = px >= 1 - 1e-6 && py > 1e-4 && py < 1 - 1e-4;
      var isTopEdge = py <= 1e-6 && px > 1e-4 && px < 1 - 1e-4;
      var isBottomEdge = py >= 1 - 1e-6 && px > 1e-4 && px < 1 - 1e-4;
      if (isLeftEdge) px = -1e-4;
      else if (isRightEdge) px = 1 + 1e-4;
      if (isTopEdge) py = -1e-4;
      else if (isBottomEdge) py = 1 + 1e-4;

      for (var prev = 0; prev < ci; prev++) {
        var ddx = px - allPts[prev].x;
        var ddy = py - allPts[prev].y;
        if (ddx * ddx + ddy * ddy < 1e-10) {
          var ang = (ci * 2.399963229728653); // golden-angle deterministic offset
          px += Math.cos(ang) * 2e-5;
          py += Math.sin(ang) * 2e-5;
        }
      }
      allPts[ci] = { x: px, y: py };
    }
    // Wide super-triangle vertices appended temporarily at indices n, n+1, n+2
    allPts[n] = { x: -100.0, y: -100.0 };
    allPts[n + 1] = { x: 100.0, y: -100.0 };
    allPts[n + 2] = { x: 0.0, y: 100.0 };

    function circumcircle(a, b, c) {
      var ax = a.x, ay = a.y;
      var bx = b.x, by = b.y;
      var cx = c.x, cy = c.y;
      var d = 2 * (ax * (by - cy) + bx * (cy - ay) + cx * (ay - by));
      if (Math.abs(d) < 1e-12) {
        return { x: 0, y: 0, r2: -1, degenerate: true };
      }
      var a2 = ax * ax + ay * ay;
      var b2 = bx * bx + by * by;
      var c2 = cx * cx + cy * cy;
      var ux = (a2 * (by - cy) + b2 * (cy - ay) + c2 * (ay - by)) / d;
      var uy = (a2 * (cx - bx) + b2 * (ax - cx) + c2 * (bx - ax)) / d;
      var dx = ax - ux;
      var dy = ay - uy;
      return { x: ux, y: uy, r2: dx * dx + dy * dy };
    }

    function makeTri(i0, i1, i2) {
      return { i0: i0, i1: i1, i2: i2, cc: circumcircle(allPts[i0], allPts[i1], allPts[i2]) };
    }

    var triangles = [makeTri(n, n + 1, n + 2)];

    for (var p = 0; p < n; p++) {
      var pt = allPts[p];
      var bad = [];
      var good = [];
      for (var t = 0; t < triangles.length; t++) {
        var tri = triangles[t];
        var dx = pt.x - tri.cc.x;
        var dy = pt.y - tri.cc.y;
        if (dx * dx + dy * dy <= tri.cc.r2 + 1e-10) {
          bad.push(tri);
        } else {
          good.push(tri);
        }
      }

      // Extract boundary edges that appear once in bad triangles
      var edgeCount = Object.create(null);
      var edgeList = [];
      var addEdge = function (u, v) {
        var key = u < v ? (u + '_' + v) : (v + '_' + u);
        if (edgeCount[key]) {
          edgeCount[key].count++;
        } else {
          edgeCount[key] = { u: u, v: v, count: 1 };
          edgeList.push(edgeCount[key]);
        }
      };

      for (var b = 0; b < bad.length; b++) {
        var bt = bad[b];
        addEdge(bt.i0, bt.i1);
        addEdge(bt.i1, bt.i2);
        addEdge(bt.i2, bt.i0);
      }

      triangles = good;
      for (var e = 0; e < edgeList.length; e++) {
        if (edgeList[e].count === 1) {
          triangles.push(makeTri(edgeList[e].u, edgeList[e].v, p));
        }
      }
    }

    var out = [];
    for (var k = 0; k < triangles.length; k++) {
      var tr = triangles[k];
      if (tr.i0 < n && tr.i1 < n && tr.i2 < n) {
        var pa = allPts[tr.i0], pb = allPts[tr.i1], pc = allPts[tr.i2];
        var cross = Math.abs((pb.x - pa.x) * (pc.y - pa.y) - (pc.x - pa.x) * (pb.y - pa.y));
        if (cross >= 1e-12) {
          out.push(tr.i0, tr.i1, tr.i2);
        }
      }
    }
    return new Uint16Array(out);
  }

  function computeMeshCoverageArea(points, indices) {
    if (!points || !indices || indices.length < 3) return 0;
    var area = 0;
    for (var i = 0; i + 2 < indices.length; i += 3) {
      var p0 = points[indices[i]];
      var p1 = points[indices[i + 1]];
      var p2 = points[indices[i + 2]];
      if (!p0 || !p1 || !p2) continue;
      area += 0.5 * Math.abs((p1.x - p0.x) * (p2.y - p0.y) - (p2.x - p0.x) * (p1.y - p0.y));
    }
    return area;
  }

  function buildUniformGridMesh(cols, rows) {
    var pts = [];
    for (var r = 0; r <= rows; r++) {
      for (var c = 0; c <= cols; c++) {
        pts.push({ x: c / cols, y: r / rows });
      }
    }
    var indices = [];
    var stride = cols + 1;
    for (var rr = 0; rr < rows; rr++) {
      for (var cc = 0; cc < cols; cc++) {
        var tl = rr * stride + cc;
        var tr = tl + 1;
        var bl = (rr + 1) * stride + cc;
        var br = bl + 1;
        indices.push(tl, tr, bl, tr, br, bl);
      }
    }
    return { points: pts, triangles: new Uint16Array(indices) };
  }

  function clamp01(v) {
    return v < 0 ? 0 : (v > 1 ? 1 : v);
  }

  function drawTexturedTriangle2d(ctx, img, x0, y0, x1, y1, x2, y2, u0, v0, u1, v1, u2, v2) {
    ctx.save();
    ctx.beginPath();
    ctx.moveTo(x0, y0);
    ctx.lineTo(x1, y1);
    ctx.lineTo(x2, y2);
    ctx.closePath();
    ctx.clip();

    var denom = u0 * (v1 - v2) + u1 * (v2 - v0) + u2 * (v0 - v1);
    if (Math.abs(denom) < 1e-6) {
      ctx.restore();
      return;
    }

    var m11 = (x0 * (v1 - v2) + x1 * (v2 - v0) + x2 * (v0 - v1)) / denom;
    var m21 = (x0 * (u2 - u1) + x1 * (u0 - u2) + x2 * (u1 - u0)) / denom;
    var dx = (x0 * (u1 * v2 - u2 * v1) + x1 * (u2 * v0 - u0 * v2) + x2 * (u0 * v1 - u1 * v0)) / denom;
    var m12 = (y0 * (v1 - v2) + y1 * (v2 - v0) + y2 * (v0 - v1)) / denom;
    var m22 = (y0 * (u2 - u1) + y1 * (u0 - u2) + y2 * (u1 - u0)) / denom;
    var dy = (y0 * (u1 * v2 - u2 * v1) + y1 * (u2 * v0 - u0 * v2) + y2 * (u0 * v1 - u1 * v0)) / denom;

    ctx.transform(m11, m12, m21, m22, dx, dy);
    ctx.drawImage(img, 0, 0);
    ctx.restore();
  }

  var VERTEX_SHADER_SRC = [
    '#version 300 es',
    'in vec2 a_posA;',
    'in vec2 a_posB;',
    'in vec2 a_lipDelta;',
    'uniform float u_alpha;',
    'uniform float u_breath;',
    'out vec2 v_uvA;',
    'out vec2 v_uvB;',
    'void main() {',
    '  vec2 p = mix(a_posA, a_posB, u_alpha) + a_lipDelta;',
    '  float shoulderMask = smoothstep(0.62, 0.96, p.y) * (1.0 - smoothstep(0.96, 1.0, p.y));',
    '  p.y += u_breath * shoulderMask;',
    '  v_uvA = a_posA;',
    '  v_uvB = a_posB;',
    '  gl_Position = vec4(p.x * 2.0 - 1.0, 1.0 - p.y * 2.0, 0.0, 1.0);',
    '}'
  ].join('\n');

  var FRAGMENT_SHADER_SRC = [
    '#version 300 es',
    'precision highp float;',
    'in vec2 v_uvA;',
    'in vec2 v_uvB;',
    'uniform sampler2D u_texA;',
    'uniform sampler2D u_texB;',
    'uniform float u_alpha;',
    'out vec4 fragColor;',
    'void main() {',
    '  vec4 colA = texture(u_texA, v_uvA);',
    '  vec4 colB = texture(u_texB, v_uvB);',
    '  float t = smoothstep(0.0, 1.0, u_alpha);',
    '  fragColor = mix(colA, colB, t);',
    '}'
  ].join('\n');

  function AtgLivingMotionEngine(canvas, options) {
    if (!canvas) {
      throw new Error('AtgLivingMotionEngine requires a valid HTMLCanvasElement.');
    }
    this.canvas = canvas;
    this.options = options || {};
    this.gl = null;
    this.glProg = null;
    this.glReady = false;
    this.ctx2d = null;

    this._initRenderer();

    this.frames = []; // Array<{ img: HTMLImageElement, points: Array<{x,y}>|null, texture: WebGLTexture|null }>
    this.triangles = null;
    this.uniformMesh = buildUniformGridMesh(8, 8);
    this.isLoaded = false;
    this.isRunning = false;
    this.rafId = null;

    this.emotionMode = 'warm_smile';
    this.isTalkMode = false;
    this.groupMode = false;
    this.simSpeechEndTime = 0;

    // Web Audio formant & per-frame viseme lip-sync state
    this.audioCtx = null;
    this.analyser = null;
    this.freqData = null;
    this.timeData = null;
    this.mediaSourceMap = new WeakMap();
    this.attachedAudioEl = null;
    this.isAudioDriven = false;
    this.activeFormantTarget = 1; // 1=open_vowel, 2=wide_smile_spread, 3=round_open_vowel
    this.speechBlend = 0;
    this.visemeTimeline = null;
    this.audioDspState = createAudioDspState();
    this.speechState = { rms: 0, highShare: 0, zcrHz: 0, lowHighRatio: 0, viseme: 'closed', stateIdx: 0 };

    // Smooth timeline pair state
    this.frameIdxA = 0;
    this.frameIdxB = 0;
    this.morphAlpha = 0;
    this.breathOffset = 0;
    this.landmarkCount = 0;
    this.calibratedFaceCount = 0;
    this.detectedFaceBoxes = [];
    this.lastElapsedSec = 0;
    this._lastTickMs = 0;
  }

  AtgLivingMotionEngine.prototype._initRenderer = function () {
    try {
      var gl = this.canvas.getContext('webgl2', { preserveDrawingBuffer: true, alpha: true, antialias: true });
      if (gl) {
        var vs = this._compileShader(gl, gl.VERTEX_SHADER, VERTEX_SHADER_SRC);
        var fs = this._compileShader(gl, gl.FRAGMENT_SHADER, FRAGMENT_SHADER_SRC);
        if (vs && fs) {
          var prog = gl.createProgram();
          gl.attachShader(prog, vs);
          gl.attachShader(prog, fs);
          gl.linkProgram(prog);
          if (gl.getProgramParameter(prog, gl.LINK_STATUS)) {
            this.gl = gl;
            this.glProg = prog;
            this.glVao = gl.createVertexArray();
            this.glBufA = gl.createBuffer();
            this.glBufB = gl.createBuffer();
            this.glBufDelta = gl.createBuffer();
            this.glIdxBuf = gl.createBuffer();
            this.glQuadBuf = gl.createBuffer();
            gl.bindBuffer(gl.ARRAY_BUFFER, this.glQuadBuf);
            gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([
              0, 0, 1, 0, 0, 1,
              1, 0, 1, 1, 0, 1
            ]), gl.STATIC_DRAW);
            this.glQuadZeroBuf = gl.createBuffer();
            gl.bindBuffer(gl.ARRAY_BUFFER, this.glQuadZeroBuf);
            gl.bufferData(gl.ARRAY_BUFFER, new Float32Array(12), gl.STATIC_DRAW);
            this.glReady = true;
            return;
          }
        }
      }
    } catch (_) {
      this.glReady = false;
    }
    this.ctx2d = this.canvas.getContext('2d');
  };

  AtgLivingMotionEngine.prototype._compileShader = function (gl, type, src) {
    var sh = gl.createShader(type);
    gl.shaderSource(sh, src);
    gl.compileShader(sh);
    if (!gl.getShaderParameter(sh, gl.COMPILE_STATUS)) {
      gl.deleteShader(sh);
      return null;
    }
    return sh;
  };

  AtgLivingMotionEngine.prototype._decodeImage = function (source) {
    return new Promise(function (resolve, reject) {
      if (typeof HTMLImageElement !== 'undefined' && source instanceof HTMLImageElement) {
        resolve(source);
        return;
      }
      var clean = typeof source === 'string' ? source.trim() : '';
      if (!clean) {
        reject(new Error('Invalid image source.'));
        return;
      }
      if (!/^(?:https?:|data:|blob:|\/)/i.test(clean)) {
        clean = '/' + clean;
      }
      var isInline = /^(?:data:|blob:)/i.test(clean);
      var attempt = function (withCors) {
        var img = new Image();
        img.decoding = 'async';
        if (withCors && !isInline) img.crossOrigin = 'anonymous';
        img.onload = function () { resolve(img); };
        img.onerror = function (e) {
          if (withCors && !isInline) {
            attempt(false);
            return;
          }
          reject(e || new Error('Unable to load image.'));
        };
        img.src = clean;
      };
      attempt(true);
    });
  };

  AtgLivingMotionEngine.prototype._createTexture = function (img) {
    if (!this.glReady || !this.gl) return null;
    var gl = this.gl;
    var tex = gl.createTexture();
    gl.bindTexture(gl.TEXTURE_2D, tex);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
    gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, img);
    return tex;
  };

  AtgLivingMotionEngine.prototype._releaseFrames = function () {
    if (this.glReady && this.gl) {
      for (var i = 0; i < this.frames.length; i++) {
        if (this.frames[i].texture) {
          try { this.gl.deleteTexture(this.frames[i].texture); } catch (_) {}
        }
      }
    }
    this.frames = [];
  };

  /**
   * Load a single portrait image (replaces previous sequence until neural keyframes arrive).
   */
  AtgLivingMotionEngine.prototype.loadImage = function (source) {
    return this.loadKeyframeSequence([source]);
  };

  AtgLivingMotionEngine.prototype._normaliseImageToCanvas = function (img) {
    if (typeof document === 'undefined') return img;
    var sw = img.naturalWidth || img.width || 512;
    var sh = img.naturalHeight || img.height || 576;
    if (!sw || !sh) return img;

    var tw = 512;
    var th = 576;
    if (this.groupMode) {
      var gAspect = sw / sh;
      if (gAspect >= 1.0) {
        tw = 768;
        th = Math.max(320, Math.min(768, Math.round((tw / gAspect) / 16) * 16));
      } else {
        th = 640;
        tw = Math.max(320, Math.min(768, Math.round((th * gAspect) / 16) * 16));
      }
    }

    var off = document.createElement('canvas');
    off.width = tw;
    off.height = th;
    var octx = off.getContext('2d');
    if (!octx) return img;

    var srcAspect = sw / sh;
    var dstAspect = tw / th;
    var cropX = 0;
    var cropY = 0;
    var cropW = sw;
    var cropH = sh;
    if (srcAspect > dstAspect) {
      cropW = Math.round(sh * dstAspect);
      cropX = Math.round((sw - cropW) / 2);
    } else {
      cropH = Math.round(sw / dstAspect);
      cropY = Math.round((sh - cropH) * 0.25);
    }
    octx.imageSmoothingEnabled = true;
    octx.imageSmoothingQuality = 'high';
    octx.drawImage(img, cropX, cropY, cropW, cropH, 0, 0, tw, th);
    return off;
  };

  /**
   * Load [F0, F1, F2, F3] keyframes, detect 478 MediaPipe landmarks per frame,
   * compute Delaunay triangulation on F0, and upload WebGL2 textures.
   */
  AtgLivingMotionEngine.prototype.loadKeyframeSequence = function (sources) {
    var self = this;
    var list = Array.isArray(sources) ? sources.filter(Boolean) : [];
    if (!list.length) return Promise.reject(new Error('No keyframes supplied.'));

    return Promise.all(list.map(function (src) { return self._decodeImage(src); })).then(function (imgs) {
      self._releaseFrames();
      for (var i = 0; i < imgs.length; i++) {
        var normCanvas = self._normaliseImageToCanvas(imgs[i]);
        if (i === 0 && self.options.autoResizeCanvas !== false && normCanvas && normCanvas.width && normCanvas.height) {
          if (self.canvas.width !== normCanvas.width || self.canvas.height !== normCanvas.height) {
            self.canvas.width = normCanvas.width;
            self.canvas.height = normCanvas.height;
          }
          if (self.canvas.style) {
            self.canvas.style.aspectRatio = normCanvas.width + ' / ' + normCanvas.height;
          }
        }
        self.frames.push({
          img: normCanvas,
          points: self.uniformMesh.points,
          texture: self._createTexture(normCanvas)
        });
      }
      self.triangles = self.uniformMesh.triangles;
      self.calibratedFaceCount = 0;
      self.detectedFaceBoxes = [];
      self.landmarkCount = 0;
      self.isLoaded = true;
      self.frameIdxA = 0;
      self.frameIdxB = Math.min(1, self.frames.length - 1);
      self.morphAlpha = 0;
      self.drawStatic();

      // Upgrade mesh asynchronously with MediaPipe 478-point Delaunay triangulation
      if (self.frames.length > 0 && typeof document !== 'undefined') {
        self._calibrateMediaPipeMeshes();
      }
      return true;
    });
  };

  AtgLivingMotionEngine.prototype._calibrateMediaPipeMeshes = function () {
    var self = this;
    var snapshotFrames = self.frames.slice();
    loadFaceLandmarker().then(function (landmarker) {
      if (!landmarker || self.frames.length !== snapshotFrames.length || self.frames[0] !== snapshotFrames[0]) {
        return;
      }
      var extracted = [];
      var expectedFaceCount = 0;
      var refFaces = [];
      for (var i = 0; i < snapshotFrames.length; i++) {
        var img = snapshotFrames[i].img;
        try {
          var c = document.createElement('canvas');
          c.width = img.width || 512;
          c.height = img.height || 576;
          var cctx = c.getContext('2d');
          cctx.drawImage(img, 0, 0, c.width, c.height);
          var res = landmarker.detect(c);
          var faces = res && Array.isArray(res.faceLandmarks)
            ? res.faceLandmarks.filter(function (f) { return Array.isArray(f) && f.length >= 468; })
            : [];
          if (!faces.length) {
            return; // Keep clean uniform grid if any frame lacks landmarks
          }
          // Sort faces left-to-right by nose tip (landmark 1) so group indices stay aligned across frames
          faces.sort(function (a, b) {
            return ((a[1] && a[1].x) || 0) - ((b[1] && b[1].x) || 0);
          });
          var useFaces = self.groupMode ? faces.slice(0, GROUP_MAX_NUM_FACES) : [faces[0]];
          if (i === 0) {
            self.detectedFaceBoxes = extractNormalizedFaceBoxes(faces, GROUP_MAX_NUM_FACES);
            expectedFaceCount = useFaces.length;
            refFaces = useFaces;
          } else if (useFaces.length !== expectedFaceCount) {
            if (self.groupMode && expectedFaceCount > 1) {
              // Match each reference face to its nearest detected face; fall back to ref face if briefly undetected
              var aligned = [];
              for (var rf = 0; rf < expectedFaceCount; rf++) {
                var rNose = refFaces[rf][1] || { x: 0.5, y: 0.5 };
                var bestFace = refFaces[rf];
                var bestD2 = 0.04; // max 20% canvas distance match threshold
                for (var cf = 0; cf < faces.length; cf++) {
                  var cNose = faces[cf][1];
                  if (!cNose) continue;
                  var ddx = cNose.x - rNose.x;
                  var ddy = cNose.y - rNose.y;
                  var d2 = ddx * ddx + ddy * ddy;
                  if (d2 < bestD2) {
                    bestD2 = d2;
                    bestFace = faces[cf];
                  }
                }
                aligned.push(bestFace);
              }
              useFaces = aligned;
            } else {
              useFaces = [faces[0]];
              if (expectedFaceCount !== 1) return;
            }
          }
          var pts = [];
          for (var fi = 0; fi < useFaces.length; fi++) {
            var face = useFaces[fi];
            for (var j = 0; j < FACE_ANCHOR_INDICES.length; j++) {
              var lm = face[FACE_ANCHOR_INDICES[j]];
              pts.push({ x: clamp01(lm.x), y: clamp01(lm.y) });
            }
          }
          for (var p = 0; p < PERIMETER_ANCHORS.length; p++) {
            pts.push({ x: PERIMETER_ANCHORS[p].x, y: PERIMETER_ANCHORS[p].y });
          }
          extracted.push(pts);
        } catch (_) {
          return;
        }
      }
      if (extracted.length === snapshotFrames.length && extracted[0].length >= 20) {
        var triPts = prepareTriangulationPoints(extracted[0], expectedFaceCount);
        var triIndices = triangulatePoints(triPts);
        var covArea = computeMeshCoverageArea(extracted[0], triIndices);
        if (triIndices.length >= 6 && covArea >= 0.995) {
          for (var k = 0; k < snapshotFrames.length; k++) {
            snapshotFrames[k].points = extracted[k];
          }
          self.triangles = triIndices;
          self.landmarkCount = extracted[0].length;
          self.calibratedFaceCount = expectedFaceCount;
        }
      }
    }).catch(function () {});
  };

  AtgLivingMotionEngine.prototype.setEmotionMode = function (mode) {
    var prevGroup = this.groupMode;
    this.emotionMode = mode || 'warm_smile';
    this.isTalkMode = (this.emotionMode === 'talk_tribute' || this.emotionMode === 'talking');
    if (this.emotionMode === 'group_celebration' || this.emotionMode === 'group_photo') {
      this.groupMode = true;
      if (!prevGroup && this.frames.length > 0 && this.calibratedFaceCount <= 1 && typeof document !== 'undefined') {
        this._calibrateMediaPipeMeshes();
      }
    }
  };

  AtgLivingMotionEngine.prototype.setGroupMode = function (enabled) {
    var prevGroup = this.groupMode;
    this.groupMode = Boolean(enabled);
    if (this.groupMode !== prevGroup && this.frames.length > 0 && typeof document !== 'undefined') {
      this._calibrateMediaPipeMeshes();
    }
  };

  AtgLivingMotionEngine.prototype.getDetectedFaceBoxes = function () {
    return Array.isArray(this.detectedFaceBoxes) ? this.detectedFaceBoxes.slice() : [];
  };

  /**
   * Static helper: run MediaPipe FaceLandmarker on an HTMLImageElement or image URL/data-URI
   * and return sorted normalized [0..1] face bounding boxes (never rejects; returns [] on fallback).
   */
  AtgLivingMotionEngine.detectFaceBoxesFromImage = function (imgOrSrc, maxFaces) {
    if (typeof document === 'undefined' || !imgOrSrc) {
      return Promise.resolve([]);
    }
    var resolveImg = (typeof imgOrSrc === 'string')
      ? new Promise(function (resolve, reject) {
          var cleanSrc = imgOrSrc.trim();
          if (!cleanSrc) {
            reject(new Error('Empty image source'));
            return;
          }
          var isInline = /^(?:data:|blob:)/i.test(cleanSrc);
          var im = new Image();
          if (!isInline) {
            im.crossOrigin = 'anonymous';
          }
          im.onload = function () { resolve(im); };
          im.onerror = function (err) {
            if (!isInline && im.crossOrigin) {
              var retry = new Image();
              retry.onload = function () { resolve(retry); };
              retry.onerror = reject;
              retry.src = cleanSrc;
              return;
            }
            reject(err);
          };
          im.src = cleanSrc;
        })
      : Promise.resolve(imgOrSrc);

    return Promise.all([resolveImg, loadFaceLandmarker()]).then(function (pair) {
      var img = pair[0];
      var landmarker = pair[1];
      if (!img || !landmarker) return [];
      var sw = img.naturalWidth || img.width || 0;
      var sh = img.naturalHeight || img.height || 0;
      if (sw < 16 || sh < 16) return [];

      var maxDim = 640;
      var scale = Math.min(1, maxDim / Math.max(sw, sh));
      var dw = Math.max(64, Math.round(sw * scale));
      var dh = Math.max(64, Math.round(sh * scale));
      var c = document.createElement('canvas');
      c.width = dw;
      c.height = dh;
      var cctx = c.getContext('2d');
      if (!cctx) return [];
      cctx.drawImage(img, 0, 0, dw, dh);
      var res = landmarker.detect(c);
      var faces = res && Array.isArray(res.faceLandmarks)
        ? res.faceLandmarks.filter(function (f) { return Array.isArray(f) && f.length >= 468; })
        : [];
      return extractNormalizedFaceBoxes(faces, maxFaces || GROUP_MAX_NUM_FACES);
    }).catch(function () {
      return [];
    });
  };

  /**
   * Format normalized face bounding boxes into canonical detected_faces_json string ([{x, y, width, height}]).
   */
  AtgLivingMotionEngine.formatDetectedFacesJson = function (boxes) {
    if (!Array.isArray(boxes) || !boxes.length) {
      return '[]';
    }
    var out = [];
    for (var i = 0; i < boxes.length && out.length < GROUP_MAX_NUM_FACES; i++) {
      var b = boxes[i];
      if (!b || typeof b !== 'object') continue;
      var x = clamp01(Number(b.x));
      var y = clamp01(Number(b.y));
      var w = Number(b.width !== undefined ? b.width : b.w);
      var h = Number(b.height !== undefined ? b.height : b.h);
      if (!isFinite(w) || !isFinite(h) || w < 0.02 || h < 0.02) continue;
      out.push({
        x: Math.round(x * 10000) / 10000,
        y: Math.round(y * 10000) / 10000,
        width: Math.round(Math.min(1 - x, w) * 10000) / 10000,
        height: Math.round(Math.min(1 - y, h) * 10000) / 10000
      });
    }
    return JSON.stringify(out);
  };

  AtgLivingMotionEngine.prototype.setVisemeTimeline = function (timeline) {
    if (timeline && Array.isArray(timeline.visemes) && timeline.visemes.length > 0) {
      this.visemeTimeline = timeline;
      this.isAudioDriven = true;
    } else {
      this.visemeTimeline = null;
    }
  };

  AtgLivingMotionEngine.prototype.attachAudioElement = function (audioEl) {
    if (!audioEl) return;
    this.attachedAudioEl = audioEl;
    this.audioDspState = createAudioDspState();
    var AudioCtx = global.AudioContext || global.webkitAudioContext;
    var analyserBound = false;
    if (AudioCtx) {
      try {
        if (!this.audioCtx) {
          this.audioCtx = new AudioCtx();
        }
        if (this.audioCtx && this.audioCtx.state === 'suspended' && typeof this.audioCtx.resume === 'function') {
          var resumePromise = this.audioCtx.resume();
          if (resumePromise && typeof resumePromise.catch === 'function') {
            resumePromise.catch(function () {});
          }
        }
        if (!this.analyser && this.audioCtx && typeof this.audioCtx.createAnalyser === 'function') {
          this.analyser = this.audioCtx.createAnalyser();
          this.analyser.fftSize = 1024;
          this.analyser.smoothingTimeConstant = 0.2;
          this.freqData = new Uint8Array(this.analyser.frequencyBinCount);
          this.timeData = typeof Float32Array !== 'undefined'
            ? new Float32Array(this.analyser.fftSize)
            : new Uint8Array(this.analyser.fftSize);
        }

        if (this.analyser && !this.mediaSourceMap.has(audioEl)) {
          var src = this.audioCtx.createMediaElementSource(audioEl);
          src.connect(this.analyser);
          this.analyser.connect(this.audioCtx.destination);
          this.mediaSourceMap.set(audioEl, src);
        }
        analyserBound = Boolean(this.analyser && this.mediaSourceMap.has(audioEl));
      } catch (_) {
        // Gracefully degrade when AudioContext is autoplay-blocked or element is already bound;
        // server-computed visemeTimeline remains locked to audioEl.currentTime.
        analyserBound = false;
      }
    }

    this.isAudioDriven = Boolean(this.visemeTimeline || analyserBound);
    if (!this.isRunning) {
      this.start();
    }
  };

  AtgLivingMotionEngine.prototype.detachAudioElement = function () {
    this.attachedAudioEl = null;
    this.visemeTimeline = null;
    this.isAudioDriven = false;
    this.audioDspState = createAudioDspState();
    this.speechState = { rms: 0, highShare: 0, zcrHz: 0, lowHighRatio: 0, viseme: 'closed', stateIdx: 0 };
    this.speechBlend = 0;
  };

  AtgLivingMotionEngine.prototype.startTributeSpeech = function (durationMs) {
    this.visemeTimeline = null;
    this.isAudioDriven = false;
    this.isTalkMode = true;
    this.simSpeechEndTime = performance.now() + (durationMs || 5000);
    if (!this.isRunning) {
      this.start();
    }
  };

  AtgLivingMotionEngine.prototype.start = function () {
    if (!this.isLoaded || this.isRunning) return;
    this.isRunning = true;
    var startMs = performance.now();
    this._lastTickMs = startMs;
    var self = this;

    function tick(now) {
      if (!self.isRunning) return;
      var elapsedSec = (now - startMs) / 1000;
      var dtSec = self._lastTickMs > 0 ? Math.max(0.004, Math.min(0.1, (now - self._lastTickMs) / 1000)) : (1 / 30);
      self._lastTickMs = now;
      self._updateState(now, elapsedSec, dtSec);
      self._renderFrame();
      self.rafId = requestAnimationFrame(tick);
    }
    this.rafId = requestAnimationFrame(tick);
  };

  AtgLivingMotionEngine.prototype.stop = function () {
    this.isRunning = false;
    if (this.rafId) {
      cancelAnimationFrame(this.rafId);
      this.rafId = null;
    }
  };

  AtgLivingMotionEngine.prototype._applySpeechStateToFrames = function (speech, count) {
    this.speechState = speech;
    this.speechBlend = speech.rms;
    if (count <= 1 || speech.viseme === 'closed' || speech.rms < 0.02) {
      this.frameIdxA = 0;
      this.frameIdxB = 0;
      this.morphAlpha = 0;
      return;
    }

    var targetIdx = 1; // open_vowel (F1)
    if (speech.viseme === 'wide_smile_spread' && count > 2) {
      targetIdx = 2; // wide_smile_spread (F2)
    } else if (speech.viseme === 'open_vowel' && count > 3 && speech.rms < 0.72 && speech.highShare < 0.14) {
      targetIdx = 3; // soft rounded open_vowel (F3)
    }
    this.activeFormantTarget = targetIdx;
    this.frameIdxA = 0;
    this.frameIdxB = Math.min(targetIdx, count - 1);
    this.morphAlpha = speech.rms;
  };

  AtgLivingMotionEngine.prototype._sampleActiveAudioSpeech = function (dtSec) {
    var stepFrames = Math.max(
      0.15,
      Math.min(3.0, ((typeof dtSec === 'number' && isFinite(dtSec) && dtSec > 0) ? dtSec : (1 / 30)) * 30)
    );
    var relAlpha = 1 - Math.pow(1 - SPEECH_RELEASE_ALPHA, stepFrames);

    var activeAudioEl = hasAttachedAudioSource(this.attachedAudioEl) ? this.attachedAudioEl : null;

    // 1. Frame-accurate server-computed PHP PCM viseme timeline locked to audio currentTime
    if (this.visemeTimeline && activeAudioEl) {
      if (!activeAudioEl.paused && !activeAudioEl.ended) {
        return {
          hasAudioSource: true,
          playing: true,
          speech: sampleVisemeTimeline(this.visemeTimeline, activeAudioEl.currentTime || 0)
        };
      }
      var decayedRms = this.speechState.rms * (1 - relAlpha);
      if (decayedRms < SPEECH_CLOSE_THRESHOLD) decayedRms = 0;
      return {
        hasAudioSource: true,
        playing: false,
        speech: {
          rms: decayedRms,
          highShare: 0,
          zcrHz: 0,
          lowHighRatio: 0,
          viseme: decayedRms > 0 ? this.speechState.viseme : 'closed',
          stateIdx: decayedRms > 0 ? this.speechState.stateIdx : 0
        }
      };
    }

    // 2. Real-time Web Audio AnalyserNode (RMS + ZCR + low/high energy ratio + 2-frame attack / 3-frame release)
    if (this.isAudioDriven && this.analyser && this.freqData && activeAudioEl) {
      if (!activeAudioEl.paused && !activeAudioEl.ended) {
        this.analyser.getByteFrequencyData(this.freqData);
        if (this.timeData) {
          if (typeof this.analyser.getFloatTimeDomainData === 'function' && this.timeData instanceof Float32Array) {
            this.analyser.getFloatTimeDomainData(this.timeData);
          } else if (typeof this.analyser.getByteTimeDomainData === 'function') {
            if (!(this.timeData instanceof Uint8Array)) {
              this.timeData = new Uint8Array(this.analyser.fftSize);
            }
            this.analyser.getByteTimeDomainData(this.timeData);
          }
        }
        var sr = (this.audioCtx && this.audioCtx.sampleRate) ? this.audioCtx.sampleRate : 48000;
        return {
          hasAudioSource: true,
          playing: true,
          speech: analyzeAnalyserBuffers(this.timeData, this.freqData, sr, this.audioDspState, dtSec)
        };
      }
      this.audioDspState.env *= (1 - relAlpha);
      if (this.audioDspState.env < SPEECH_CLOSE_THRESHOLD) this.audioDspState.env = 0;
      return {
        hasAudioSource: true,
        playing: false,
        speech: {
          rms: this.audioDspState.env,
          highShare: 0,
          zcrHz: 0,
          lowHighRatio: 0,
          viseme: this.audioDspState.env > 0 ? this.speechState.viseme : 'closed',
          stateIdx: this.audioDspState.env > 0 ? this.speechState.stateIdx : 0
        }
      };
    }

    return {
      hasAudioSource: false,
      playing: false,
      speech: { rms: 0, highShare: 0, zcrHz: 0, lowHighRatio: 0, viseme: 'closed', stateIdx: 0 }
    };
  };

  AtgLivingMotionEngine.prototype._updateState = function (now, elapsedSec, dtSec) {
    var count = this.frames.length;
    this.lastElapsedSec = elapsedSec || 0;
    this.breathOffset = Math.sin((elapsedSec * Math.PI * 2) / 4.2) * 0.0045;

    var audioSample = this._sampleActiveAudioSpeech(dtSec);

    // In speaking mode (talk_tribute), lock BOTH keyframes and lip/jaw vertex deltas strictly to audio
    if (this.isTalkMode && audioSample.hasAudioSource) {
      this._applySpeechStateToFrames(audioSample.speech, count);
      return;
    }

    // For non-talk presets (warm_smile, wave_gesture, etc.), keep gesture choreography running
    // while still feeding active audio into lip/jaw vertex deformation if voiceover is playing
    this.speechState = audioSample.playing
      ? audioSample.speech
      : { rms: 0, highShare: 0, zcrHz: 0, lowHighRatio: 0, viseme: 'closed', stateIdx: 0 };
    this.speechBlend = this.speechState.rms;

    if (count <= 1) {
      this.frameIdxA = 0;
      this.frameIdxB = 0;
      this.morphAlpha = 0;
      return;
    }

    // Simulated syllabic cadence when speaking caption without live audio playback
    if (this.isTalkMode && now < this.simSpeechEndTime) {
      var syll = Math.abs(Math.sin(elapsedSec * 8.4)) * 0.7 + Math.abs(Math.cos(elapsedSec * 4.9)) * 0.3;
      var visIdx = 1 + (Math.floor(elapsedSec * 4.5) % Math.max(1, count - 1));
      var simActive = syll > 0.22;
      var simRms = simActive ? Math.min(1, syll) : 0;
      this._applySpeechStateToFrames({
        rms: simRms,
        highShare: visIdx === 2 ? 0.7 : 0.2,
        zcrHz: 0,
        lowHighRatio: 0,
        viseme: !simActive ? 'closed' : (visIdx === 2 ? 'wide_smile_spread' : 'open_vowel'),
        stateIdx: !simActive ? 0 : (visIdx === 2 ? 2 : 1)
      }, count);
      return;
    }

    // In talk_tribute mode without active audio, rest peacefully at closed mouth instead of looping open mouths
    if (this.isTalkMode) {
      this.frameIdxA = 0;
      this.frameIdxB = 0;
      this.morphAlpha = 0;
      return;
    }

    // Preset-aware sustained expression / gesture timeline (never flashes and disappears in 1s)
    var seq = [0];
    if (count >= 4) {
      if (this.emotionMode === 'wave_gesture') {
        seq = [0, 1, 2, 1, 2, 1, 2, 3, 3, 0];
      } else if (this.emotionMode === 'warm_smile') {
        seq = [0, 1, 2, 2, 3, 3, 2, 2, 0];
      } else if (this.emotionMode === 'joyful_laugh') {
        seq = [0, 1, 2, 1, 2, 2, 3, 3, 1, 0];
      } else if (this.emotionMode === 'loving_blessing') {
        seq = [0, 1, 2, 2, 3, 3, 2, 1, 0];
      } else if (this.emotionMode === 'group_celebration' || this.emotionMode === 'group_photo') {
        seq = [0, 1, 2, 0];
      } else if (this.emotionMode === 'warm_embrace' || this.emotionMode === 'warm_lean_in') {
        seq = [0, 1, 2, 2, 3, 3, 2, 1, 0];
      } else if (this.emotionMode === 'celebrate_kiss') {
        seq = [0, 1, 2, 2, 1, 2, 3, 3, 1, 0];
      } else if (this.emotionMode === 'loving_gaze') {
        seq = [0, 1, 2, 2, 3, 3, 2, 1, 0];
      } else if (this.emotionMode === 'vintage_heirloom' || this.emotionMode === 'vintage_portrait') {
        seq = [0, 1, 2, 3, 0];
      } else {
        for (var f = 1; f < count; f++) seq.push(f);
        for (var b = count - 2; b >= 1; b--) seq.push(b);
      }
    } else {
      for (var sf = 1; sf < count; sf++) { seq.push(sf); seq.push(sf); }
      seq.push(0);
    }

    var stepSec = 0.72;
    var totalCycle = seq.length * stepSec;
    var pos = (elapsedSec % totalCycle) / stepSec;
    var idx = Math.floor(pos);
    var frac = pos - idx;
    var nextIdx = (idx + 1) % seq.length;

    // Hold smoothly on keyframes for expressive facial & hand pacing
    var eased = frac < 0.2 ? 0 : (frac > 0.8 ? 1 : (frac - 0.2) / 0.6);
    eased = eased * eased * (3 - 2 * eased);

    this.frameIdxA = seq[idx];
    this.frameIdxB = seq[nextIdx];
    this.morphAlpha = eased;
  };

  AtgLivingMotionEngine.prototype._renderFrame = function () {
    if (!this.frames.length || !this.triangles) return;
    var fA = this.frames[this.frameIdxA] || this.frames[0];
    var fB = this.frames[this.frameIdxB] || fA;

    if (this.glReady && this.gl && fA.texture && fB.texture) {
      this._renderWebGl2(fA, fB, this.morphAlpha, this.breathOffset);
      return;
    }
    this._renderCanvas2dFallback(fA, fB, this.morphAlpha);
  };

  AtgLivingMotionEngine.prototype._renderWebGl2 = function (fA, fB, alpha, breath) {
    var gl = this.gl;
    var w = this.canvas.width;
    var h = this.canvas.height;
    gl.viewport(0, 0, w, h);
    gl.clearColor(0.06, 0.08, 0.12, 1.0);
    gl.clear(gl.COLOR_BUFFER_BIT);
    gl.useProgram(this.glProg);
    gl.bindVertexArray(this.glVao);

    var ptsA = fA.points;
    var ptsB = fB.points;
    var count = Math.min(ptsA.length, ptsB.length);
    var arrA = new Float32Array(count * 2);
    var arrB = new Float32Array(count * 2);
    for (var i = 0; i < count; i++) {
      arrA[i * 2] = ptsA[i].x;
      arrA[i * 2 + 1] = ptsA[i].y;
      arrB[i * 2] = ptsB[i].x;
      arrB[i * 2 + 1] = ptsB[i].y;
    }

    var vertexScale = this.frames.length <= 1 ? 1.0 : 0.42;
    var lipDeltas = computeLipVertexDeltas(ptsA, this.calibratedFaceCount, this.speechState, vertexScale);
    if (lipDeltas.length !== count * 2) {
      lipDeltas = new Float32Array(count * 2);
    }
    if (this.groupMode && this.calibratedFaceCount > 0) {
      var grpDeltas = computeGroupMultiFaceDeltas(ptsA, this.calibratedFaceCount, this.lastElapsedSec || 0, this.frames.length <= 1 ? 1.0 : 0.45);
      for (var gi = 0; gi < Math.min(lipDeltas.length, grpDeltas.length); gi++) {
        lipDeltas[gi] += grpDeltas[gi];
      }
    }

    var locA = gl.getAttribLocation(this.glProg, 'a_posA');
    var locB = gl.getAttribLocation(this.glProg, 'a_posB');
    var locDelta = gl.getAttribLocation(this.glProg, 'a_lipDelta');
    var uAlphaLoc = gl.getUniformLocation(this.glProg, 'u_alpha');
    var uBreathLoc = gl.getUniformLocation(this.glProg, 'u_breath');

    gl.activeTexture(gl.TEXTURE0);
    gl.bindTexture(gl.TEXTURE_2D, fA.texture);
    gl.uniform1i(gl.getUniformLocation(this.glProg, 'u_texA'), 0);

    gl.activeTexture(gl.TEXTURE1);
    gl.bindTexture(gl.TEXTURE_2D, fB.texture);
    gl.uniform1i(gl.getUniformLocation(this.glProg, 'u_texB'), 1);

    gl.uniform1f(uAlphaLoc, alpha);

    // Full-frame backdrop quad pass first so no dark clear-colour void can ever peek through mesh edges
    if (this.glQuadBuf && this.glQuadZeroBuf) {
      gl.bindBuffer(gl.ARRAY_BUFFER, this.glQuadBuf);
      gl.enableVertexAttribArray(locA);
      gl.vertexAttribPointer(locA, 2, gl.FLOAT, false, 0, 0);
      gl.enableVertexAttribArray(locB);
      gl.vertexAttribPointer(locB, 2, gl.FLOAT, false, 0, 0);
      if (locDelta >= 0) {
        gl.bindBuffer(gl.ARRAY_BUFFER, this.glQuadZeroBuf);
        gl.enableVertexAttribArray(locDelta);
        gl.vertexAttribPointer(locDelta, 2, gl.FLOAT, false, 0, 0);
      }
      gl.uniform1f(uBreathLoc, 0.0);
      gl.drawArrays(gl.TRIANGLES, 0, 6);
    }

    gl.bindBuffer(gl.ARRAY_BUFFER, this.glBufA);
    gl.bufferData(gl.ARRAY_BUFFER, arrA, gl.DYNAMIC_DRAW);
    gl.enableVertexAttribArray(locA);
    gl.vertexAttribPointer(locA, 2, gl.FLOAT, false, 0, 0);

    gl.bindBuffer(gl.ARRAY_BUFFER, this.glBufB);
    gl.bufferData(gl.ARRAY_BUFFER, arrB, gl.DYNAMIC_DRAW);
    gl.enableVertexAttribArray(locB);
    gl.vertexAttribPointer(locB, 2, gl.FLOAT, false, 0, 0);

    if (locDelta >= 0 && this.glBufDelta) {
      gl.bindBuffer(gl.ARRAY_BUFFER, this.glBufDelta);
      gl.bufferData(gl.ARRAY_BUFFER, lipDeltas, gl.DYNAMIC_DRAW);
      gl.enableVertexAttribArray(locDelta);
      gl.vertexAttribPointer(locDelta, 2, gl.FLOAT, false, 0, 0);
    }

    gl.bindBuffer(gl.ELEMENT_ARRAY_BUFFER, this.glIdxBuf);
    gl.bufferData(gl.ELEMENT_ARRAY_BUFFER, this.triangles, gl.STATIC_DRAW);

    gl.uniform1f(uBreathLoc, breath);

    gl.drawElements(gl.TRIANGLES, this.triangles.length, gl.UNSIGNED_SHORT, 0);
  };

  AtgLivingMotionEngine.prototype._renderCanvas2dFallback = function (fA, fB, alpha) {
    var ctx = this.ctx2d;
    if (!ctx) return;
    var w = this.canvas.width;
    var h = this.canvas.height;
    ctx.clearRect(0, 0, w, h);
    ctx.imageSmoothingEnabled = true;
    ctx.imageSmoothingQuality = 'high';

    var ptsA = fA.points;
    var ptsB = fB.points;
    var tris = this.triangles;
    var imgAW = fA.img.naturalWidth || fA.img.width || w;
    var imgAH = fA.img.naturalHeight || fA.img.height || h;
    var imgBW = fB.img.naturalWidth || fB.img.width || w;
    var imgBH = fB.img.naturalHeight || fB.img.height || h;

    var vertexScale = this.frames.length <= 1 ? 1.0 : 0.42;
    var hasLipWarp = this.calibratedFaceCount > 0 && this.speechState && this.speechState.rms > 0.005 && this.speechState.viseme !== 'closed';
    var hasGroupWarp = this.groupMode && this.calibratedFaceCount > 0;
    if (!ptsA || !ptsB || ((fA === fB || alpha <= 0.01) && !hasLipWarp && !hasGroupWarp)) {
      ctx.drawImage(fA.img, 0, 0, w, h);
      return;
    }

    var lipDeltas = hasLipWarp
      ? computeLipVertexDeltas(ptsA, this.calibratedFaceCount, this.speechState, vertexScale)
      : (hasGroupWarp ? new Float32Array(Math.min(ptsA.length, ptsB.length) * 2) : null);
    if (hasGroupWarp && lipDeltas) {
      var grpDeltas2d = computeGroupMultiFaceDeltas(ptsA, this.calibratedFaceCount, this.lastElapsedSec || 0, this.frames.length <= 1 ? 1.0 : 0.45);
      for (var gj = 0; gj < Math.min(lipDeltas.length, grpDeltas2d.length); gj++) {
        lipDeltas[gj] += grpDeltas2d[gj];
      }
    }

    for (var i = 0; i < tris.length; i += 3) {
      var i0 = tris[i], i1 = tris[i + 1], i2 = tris[i + 2];
      var dx0 = lipDeltas ? (lipDeltas[i0 * 2] || 0) : 0;
      var dy0 = lipDeltas ? (lipDeltas[i0 * 2 + 1] || 0) : 0;
      var dx1 = lipDeltas ? (lipDeltas[i1 * 2] || 0) : 0;
      var dy1 = lipDeltas ? (lipDeltas[i1 * 2 + 1] || 0) : 0;
      var dx2 = lipDeltas ? (lipDeltas[i2 * 2] || 0) : 0;
      var dy2 = lipDeltas ? (lipDeltas[i2 * 2 + 1] || 0) : 0;

      var x0 = ((1 - alpha) * ptsA[i0].x + alpha * ptsB[i0].x + dx0) * w;
      var y0 = ((1 - alpha) * ptsA[i0].y + alpha * ptsB[i0].y + dy0) * h;
      var x1 = ((1 - alpha) * ptsA[i1].x + alpha * ptsB[i1].x + dx1) * w;
      var y1 = ((1 - alpha) * ptsA[i1].y + alpha * ptsB[i1].y + dy1) * h;
      var x2 = ((1 - alpha) * ptsA[i2].x + alpha * ptsB[i2].x + dx2) * w;
      var y2 = ((1 - alpha) * ptsA[i2].y + alpha * ptsB[i2].y + dy2) * h;

      ctx.globalAlpha = 1.0;
      drawTexturedTriangle2d(
        ctx, fA.img, x0, y0, x1, y1, x2, y2,
        ptsA[i0].x * imgAW, ptsA[i0].y * imgAH,
        ptsA[i1].x * imgAW, ptsA[i1].y * imgAH,
        ptsA[i2].x * imgAW, ptsA[i2].y * imgAH
      );
      if (fA !== fB && alpha > 0.02) {
        ctx.globalAlpha = alpha;
        drawTexturedTriangle2d(
          ctx, fB.img, x0, y0, x1, y1, x2, y2,
          ptsB[i0].x * imgBW, ptsB[i0].y * imgBH,
          ptsB[i1].x * imgBW, ptsB[i1].y * imgBH,
          ptsB[i2].x * imgBW, ptsB[i2].y * imgBH
        );
      }
    }
    ctx.globalAlpha = 1.0;
  };

  AtgLivingMotionEngine.prototype.drawStatic = function () {
    if (!this.frames.length) return;
    this.frameIdxA = 0;
    this.frameIdxB = 0;
    this.morphAlpha = 0;
    this._renderFrame();
  };

  AtgLivingMotionEngine.prototype.recordVideoBlob = function (durationMs, audioEl) {
    var self = this;
    var ms = durationMs || 4200;
    return new Promise(function (resolve, reject) {
      if (typeof self.canvas.captureStream !== 'function' || typeof MediaRecorder === 'undefined') {
        reject(new Error('Video recording is not supported in this browser.'));
        return;
      }
      if (!self.isRunning) self.start();

      var videoStream = self.canvas.captureStream(30);
      var combinedStream = new MediaStream(videoStream.getVideoTracks());
      var audioDest = null;

      if (audioEl && self.audioCtx && self.mediaSourceMap.has(audioEl)) {
        try {
          audioDest = self.audioCtx.createMediaStreamDestination();
          self.analyser.connect(audioDest);
          audioDest.stream.getAudioTracks().forEach(function (t) { combinedStream.addTrack(t); });
        } catch (_) {
          audioDest = null;
        }
      }

      var cleanupAudioDest = function () {
        if (audioDest && self.analyser) {
          try { self.analyser.disconnect(audioDest); } catch (_) {}
          audioDest = null;
        }
      };

      var candidates = ['video/mp4;codecs=avc1', 'video/webm;codecs=vp9', 'video/webm;codecs=vp8', 'video/webm'];
      var mimeType = 'video/webm';
      if (typeof MediaRecorder.isTypeSupported === 'function') {
        for (var i = 0; i < candidates.length; i++) {
          if (MediaRecorder.isTypeSupported(candidates[i])) {
            mimeType = candidates[i];
            break;
          }
        }
      }

      var chunks = [];
      var recorder = new MediaRecorder(combinedStream, { mimeType: mimeType });
      recorder.ondataavailable = function (e) {
        if (e.data && e.data.size > 0) chunks.push(e.data);
      };
      recorder.onstop = function () {
        cleanupAudioDest();
        var ext = mimeType.indexOf('mp4') !== -1 ? 'mp4' : 'webm';
        resolve({ blob: new Blob(chunks, { type: mimeType }), mimeType: mimeType, extension: ext });
      };
      recorder.onerror = function (err) {
        cleanupAudioDest();
        reject((err && err.error) ? err.error : new Error('Video recording failed.'));
      };
      recorder.start();
      setTimeout(function () {
        if (recorder.state !== 'inactive') recorder.stop();
      }, ms);
    });
  };

  global.AtgLivingMotionEngine = AtgLivingMotionEngine;
  global.__AtgDelaunayTriangulate = triangulatePoints;
  global.__AtgSpeechSync = {
    FACE_ANCHOR_INDICES: FACE_ANCHOR_INDICES,
    ANCHOR_SLOT_BY_LM: ANCHOR_SLOT_BY_LM,
    GROUP_MAX_NUM_FACES: GROUP_MAX_NUM_FACES,
    createAudioDspState: createAudioDspState,
    analyzeAnalyserBuffers: analyzeAnalyserBuffers,
    sampleVisemeTimeline: sampleVisemeTimeline,
    computeLipVertexDeltas: computeLipVertexDeltas,
    computeGroupMultiFaceDeltas: computeGroupMultiFaceDeltas,
    extractNormalizedFaceBoxes: extractNormalizedFaceBoxes,
    prepareTriangulationPoints: prepareTriangulationPoints,
    computeMeshCoverageArea: computeMeshCoverageArea
  };
  var sharedFileCache = typeof Map === 'function' ? new Map() : null;
  var buildDownloadUrl = function (videoUrl, filename, inline) {
    var clean = String(videoUrl || '').trim();
    if (!clean || clean.indexOf('blob:') === 0 || clean.indexOf('data:') === 0) {
      return clean;
    }
    var fname = filename || 'myfamilyplatform-living-video.mp4';
    return '/api/heirloom/download-video?url=' + encodeURIComponent(clean)
      + '&filename=' + encodeURIComponent(fname)
      + (inline ? '&inline=1' : '');
  };
  var triggerAttachmentDownload = function (videoUrl, filename) {
    var dlHref = buildDownloadUrl(videoUrl, filename, false);
    if (!dlHref) return;
    var a = document.createElement('a');
    a.href = dlHref;
    a.download = filename || 'myfamilyplatform-living-video.mp4';
    a.style.display = 'none';
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
  };
  var prefetchVideoFile = function (videoUrl, filename) {
    var clean = String(videoUrl || '').trim();
    if (!clean) return Promise.reject(new Error('No video URL to prefetch.'));
    var fname = filename || 'myfamilyplatform-living-video.mp4';
    if (sharedFileCache && sharedFileCache.has(clean)) {
      var existing = sharedFileCache.get(clean);
      if (existing && existing.file) return Promise.resolve(existing.file);
    }
    var proxyUrl = buildDownloadUrl(clean, fname, true);
    return fetch(proxyUrl, { credentials: 'same-origin' })
      .then(function (resp) {
        if (!resp.ok) throw new Error('Unable to fetch MP4 file.');
        return resp.blob();
      })
      .then(function (blob) {
        var mime = (blob && blob.type && blob.type.indexOf('video/') === 0) ? blob.type : 'video/mp4';
        var file = new File([blob], fname, { type: mime });
        if (sharedFileCache) {
          if (sharedFileCache.size >= 4) {
            var firstKey = sharedFileCache.keys().next().value;
            if (firstKey !== undefined) sharedFileCache.delete(firstKey);
          }
          sharedFileCache.set(clean, { file: file, filename: fname });
        }
        return file;
      });
  };
  var shareVideoFile = function (videoUrl, options) {
    var opts = options || {};
    var filename = opts.filename || 'myfamilyplatform-living-video.mp4';
    var title = opts.title || 'Living Motion Video — myfamilyplatform.com';
    var caption = (opts.caption || 'Made by myfamilyplatform.com').trim();
    var notify = typeof opts.notify === 'function'
      ? opts.notify
      : function (msg, type) {
          if (typeof global.swalToast === 'function') global.swalToast(msg, type || 'info');
        };

    if (!videoUrl) {
      return Promise.reject(new Error('No Living Motion video available yet.'));
    }

    var attemptNativeShare = function (fileObj) {
      if (
        typeof navigator !== 'undefined' &&
        typeof navigator.share === 'function' &&
        typeof navigator.canShare === 'function' &&
        navigator.canShare({ files: [fileObj] })
      ) {
        return navigator.share({
          files: [fileObj],
          title: title,
          text: caption
        }).then(function () {
          return { method: 'native_share' };
        });
      }
      return null;
    };

    // Synchronously reuse prefetched File so iOS Safari/Android Chrome never drop user gesture activation
    if (sharedFileCache && sharedFileCache.has(videoUrl)) {
      var cached = sharedFileCache.get(videoUrl);
      if (cached && cached.file) {
        var syncShare = attemptNativeShare(cached.file);
        if (syncShare) {
          return syncShare.catch(function (err) {
            if (err && err.name === 'AbortError') return { method: 'cancelled' };
            triggerAttachmentDownload(videoUrl, filename);
            notify('MP4 saved to your device — share to WhatsApp, Instagram, TikTok or Facebook!', 'success');
            return { method: 'download' };
          });
        }
      }
    }

    return prefetchVideoFile(videoUrl, filename)
      .then(function (fileObj) {
        var sharePromise = attemptNativeShare(fileObj);
        if (sharePromise) {
          return sharePromise.catch(function (err) {
            if (err && err.name === 'AbortError') {
              return { method: 'cancelled' };
            }
            if (err && err.name === 'NotAllowedError') {
              notify('Video ready — tap Share once more to open WhatsApp, Instagram or Save Video!', 'info');
              return { method: 'tap_again' };
            }
            triggerAttachmentDownload(videoUrl, filename);
            notify('MP4 saved to your device — share to WhatsApp, Instagram, TikTok or Facebook!', 'success');
            return { method: 'download' };
          });
        }
        triggerAttachmentDownload(videoUrl, filename);
        notify('MP4 saved to your device — ready to share on WhatsApp, Instagram, TikTok or Facebook!', 'success');
        return { method: 'download' };
      })
      .catch(function () {
        triggerAttachmentDownload(videoUrl, filename);
        notify('MP4 downloaded to your device — ready to share!', 'success');
        return { method: 'download_direct' };
      });
  };
  var autoplayVideo = function (videoEl, hasAudio, onMutedFallback) {
    if (!videoEl) return;
    videoEl.playsInline = true;
    videoEl.setAttribute('playsinline', '');
    videoEl.setAttribute('webkit-playsinline', '');
    videoEl.autoplay = true;
    videoEl.setAttribute('autoplay', '');
    videoEl.preload = 'auto';
    videoEl.loop = !hasAudio;
    var tryPlay = function (allowFallback) {
      if (typeof videoEl.play !== 'function') return;
      var p = videoEl.play();
      if (p && typeof p.catch === 'function') {
        p.catch(function () {
          if (allowFallback) {
            videoEl.muted = true;
            videoEl.defaultMuted = true;
            if (typeof onMutedFallback === 'function') onMutedFallback(true);
            var p2 = videoEl.play();
            if (p2 && typeof p2.catch === 'function') p2.catch(function () {});
          }
        });
      }
    };
    if (!hasAudio) {
      videoEl.muted = true;
      videoEl.defaultMuted = true;
      if (typeof onMutedFallback === 'function') onMutedFallback(false);
      tryPlay(false);
    } else {
      videoEl.muted = false;
      videoEl.defaultMuted = false;
      tryPlay(true);
    }
    if (typeof videoEl.addEventListener === 'function') {
      videoEl.addEventListener('canplay', function () {
        if (videoEl.paused) {
          if (!hasAudio || videoEl.muted) {
            tryPlay(false);
          } else {
            tryPlay(true);
          }
        }
      }, { once: true });
    }
  };

  global.AtgLivingMotionShare = {
    buildDownloadUrl: buildDownloadUrl,
    prefetchVideoFile: prefetchVideoFile,
    downloadVideo: function (videoUrl, filename, notify) {
      triggerAttachmentDownload(videoUrl, filename);
      if (typeof notify === 'function') {
        notify('Downloading MP4 to your device…', 'success');
      } else if (typeof global.swalToast === 'function') {
        global.swalToast('Downloading MP4 to your device…', 'success');
      }
    },
    shareVideoFile: shareVideoFile,
    shareWhatsAppStory: shareVideoFile,
    autoplayVideo: autoplayVideo
  };
})(typeof window !== 'undefined' ? window : this);
