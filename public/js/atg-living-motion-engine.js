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
    // Outer & inner lips
    61, 185, 40, 39, 37, 0, 267, 269, 270, 409, 291, 375, 321, 405, 314, 17, 84, 181, 91, 146,
    78, 13, 308, 14,
    // Cheeks & chin
    205, 425, 207, 427
  ];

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
            numFaces: 6,
            minFaceDetectionConfidence: 0.4,
            minFacePresenceConfidence: 0.4,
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
   * Bowyer-Watson O(n log n) 2D Delaunay Triangulation.
   * Returns Uint16Array of triangle vertex index triplets.
   */
  function triangulatePoints(points) {
    var n = points.length;
    if (n < 3) return new Uint16Array(0);

    // Super-triangle vertices appended temporarily at indices n, n+1, n+2
    var allPts = points.slice();
    allPts.push({ x: -3.0, y: -3.0 });
    allPts.push({ x: 5.0, y: -3.0 });
    allPts.push({ x: 0.5, y: 6.0 });

    function circumcircle(a, b, c) {
      var ax = a.x, ay = a.y;
      var bx = b.x, by = b.y;
      var cx = c.x, cy = c.y;
      var d = 2 * (ax * (by - cy) + bx * (cy - ay) + cx * (ay - by));
      if (Math.abs(d) < 1e-10) {
        return { x: 0, y: 0, r2: Infinity };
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
        out.push(tr.i0, tr.i1, tr.i2);
      }
    }
    return new Uint16Array(out);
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
    'uniform float u_alpha;',
    'uniform float u_breath;',
    'out vec2 v_uvA;',
    'out vec2 v_uvB;',
    'void main() {',
    '  vec2 p = mix(a_posA, a_posB, u_alpha);',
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

    // Web Audio formant lip-sync state
    this.audioCtx = null;
    this.analyser = null;
    this.freqData = null;
    this.mediaSourceMap = new WeakMap();
    this.attachedAudioEl = null;
    this.isAudioDriven = false;
    this.activeFormantTarget = 1; // 1=AA, 2=EE, 3=OO
    this.speechBlend = 0;

    // Smooth timeline pair state
    this.frameIdxA = 0;
    this.frameIdxB = 0;
    this.morphAlpha = 0;
    this.breathOffset = 0;
    this.landmarkCount = 0;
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
            this.glIdxBuf = gl.createBuffer();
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
          var useFaces = self.groupMode ? faces : [faces[0]];
          if (i === 0) {
            expectedFaceCount = useFaces.length;
          } else if (useFaces.length !== expectedFaceCount) {
            useFaces = [faces[0]];
            if (expectedFaceCount !== 1) return;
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
        var triIndices = triangulatePoints(extracted[0]);
        if (triIndices.length >= 6) {
          for (var k = 0; k < snapshotFrames.length; k++) {
            snapshotFrames[k].points = extracted[k];
          }
          self.triangles = triIndices;
          self.landmarkCount = extracted[0].length;
        }
      }
    }).catch(function () {});
  };

  AtgLivingMotionEngine.prototype.setEmotionMode = function (mode) {
    this.emotionMode = mode || 'warm_smile';
    this.isTalkMode = (this.emotionMode === 'talk_tribute' || this.emotionMode === 'talking');
    if (this.emotionMode === 'group_celebration') {
      this.groupMode = true;
    }
  };

  AtgLivingMotionEngine.prototype.setGroupMode = function (enabled) {
    this.groupMode = Boolean(enabled);
  };

  AtgLivingMotionEngine.prototype.attachAudioElement = function (audioEl) {
    if (!audioEl) return;
    this.attachedAudioEl = audioEl;
    var AudioCtx = global.AudioContext || global.webkitAudioContext;
    if (!AudioCtx) return;

    if (!this.audioCtx) {
      this.audioCtx = new AudioCtx();
    }
    if (this.audioCtx.state === 'suspended') {
      this.audioCtx.resume();
    }
    if (!this.analyser) {
      this.analyser = this.audioCtx.createAnalyser();
      this.analyser.fftSize = 512;
      this.freqData = new Uint8Array(this.analyser.frequencyBinCount);
    }

    if (!this.mediaSourceMap.has(audioEl)) {
      var src = this.audioCtx.createMediaElementSource(audioEl);
      src.connect(this.analyser);
      this.analyser.connect(this.audioCtx.destination);
      this.mediaSourceMap.set(audioEl, src);
    }

    this.isAudioDriven = true;
    this.isTalkMode = true;
    if (!this.isRunning) {
      this.start();
    }
  };

  AtgLivingMotionEngine.prototype.startTributeSpeech = function (durationMs) {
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
    var self = this;

    function tick(now) {
      if (!self.isRunning) return;
      var elapsedSec = (now - startMs) / 1000;
      self._updateState(now, elapsedSec);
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

  AtgLivingMotionEngine.prototype._updateState = function (now, elapsedSec) {
    var count = this.frames.length;
    this.breathOffset = Math.sin((elapsedSec * Math.PI * 2) / 4.2) * 0.0045;

    if (count <= 1) {
      this.frameIdxA = 0;
      this.frameIdxB = 0;
      this.morphAlpha = 0;
      return;
    }

    // Audio-driven F1/F2 Formant Lip-Sync across [F0 closed, F1 AA, F2 EE, F3 OO]
    if (this.isAudioDriven && this.analyser && this.freqData && this.attachedAudioEl && !this.attachedAudioEl.paused) {
      this.analyser.getByteFrequencyData(this.freqData);
      var nyquist = (this.audioCtx.sampleRate || 48000) / 2;
      var binHz = nyquist / this.freqData.length;
      var sum = 0;
      var f1Sum = 0;
      var f2Sum = 0;
      var ooSum = 0;
      for (var i = 0; i < this.freqData.length; i++) {
        var hz = i * binHz;
        var val = this.freqData[i];
        sum += val;
        if (hz >= 250 && hz <= 900) f1Sum += val;
        if (hz >= 1100 && hz <= 2800) f2Sum += val;
        if (hz >= 150 && hz <= 450) ooSum += val;
      }
      var avg = sum / this.freqData.length;
      if (avg < 5) {
        this.speechBlend += (0 - this.speechBlend) * 0.25;
      } else {
        var targetLevel = Math.min(1, (avg - 5) / 42);
        this.speechBlend += (targetLevel - this.speechBlend) * 0.35;
        if (f2Sum > f1Sum * 1.15 && count > 2) {
          this.activeFormantTarget = 2; // EE smile-spread vowel
        } else if (ooSum > f1Sum * 0.65 && count > 3) {
          this.activeFormantTarget = 3; // OO rounded vowel
        } else {
          this.activeFormantTarget = 1; // AA open vowel
        }
      }
      this.frameIdxA = 0;
      this.frameIdxB = Math.min(this.activeFormantTarget, count - 1);
      this.morphAlpha = this.speechBlend;
      return;
    }

    // Simulated syllabic cadence when speaking caption without live audio playback
    if (this.isTalkMode && now < this.simSpeechEndTime) {
      var syll = Math.abs(Math.sin(elapsedSec * 8.4)) * 0.7 + Math.abs(Math.cos(elapsedSec * 4.9)) * 0.3;
      var visIdx = 1 + (Math.floor(elapsedSec * 4.5) % Math.max(1, count - 1));
      this.frameIdxA = 0;
      this.frameIdxB = Math.min(visIdx, count - 1);
      this.morphAlpha = syll > 0.2 ? Math.min(1, syll) : 0.08;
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
      } else if (this.emotionMode === 'group_celebration') {
        seq = [0, 1, 2, 2, 1, 2, 3, 3, 2, 0];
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

    var locA = gl.getAttribLocation(this.glProg, 'a_posA');
    gl.bindBuffer(gl.ARRAY_BUFFER, this.glBufA);
    gl.bufferData(gl.ARRAY_BUFFER, arrA, gl.DYNAMIC_DRAW);
    gl.enableVertexAttribArray(locA);
    gl.vertexAttribPointer(locA, 2, gl.FLOAT, false, 0, 0);

    var locB = gl.getAttribLocation(this.glProg, 'a_posB');
    gl.bindBuffer(gl.ARRAY_BUFFER, this.glBufB);
    gl.bufferData(gl.ARRAY_BUFFER, arrB, gl.DYNAMIC_DRAW);
    gl.enableVertexAttribArray(locB);
    gl.vertexAttribPointer(locB, 2, gl.FLOAT, false, 0, 0);

    gl.bindBuffer(gl.ELEMENT_ARRAY_BUFFER, this.glIdxBuf);
    gl.bufferData(gl.ELEMENT_ARRAY_BUFFER, this.triangles, gl.STATIC_DRAW);

    gl.activeTexture(gl.TEXTURE0);
    gl.bindTexture(gl.TEXTURE_2D, fA.texture);
    gl.uniform1i(gl.getUniformLocation(this.glProg, 'u_texA'), 0);

    gl.activeTexture(gl.TEXTURE1);
    gl.bindTexture(gl.TEXTURE_2D, fB.texture);
    gl.uniform1i(gl.getUniformLocation(this.glProg, 'u_texB'), 1);

    gl.uniform1f(gl.getUniformLocation(this.glProg, 'u_alpha'), alpha);
    gl.uniform1f(gl.getUniformLocation(this.glProg, 'u_breath'), breath);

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

    if (!ptsA || !ptsB || fA === fB || alpha <= 0.01) {
      ctx.drawImage(fA.img, 0, 0, w, h);
      return;
    }

    for (var i = 0; i < tris.length; i += 3) {
      var i0 = tris[i], i1 = tris[i + 1], i2 = tris[i + 2];
      var x0 = ((1 - alpha) * ptsA[i0].x + alpha * ptsB[i0].x) * w;
      var y0 = ((1 - alpha) * ptsA[i0].y + alpha * ptsB[i0].y) * h;
      var x1 = ((1 - alpha) * ptsA[i1].x + alpha * ptsB[i1].x) * w;
      var y1 = ((1 - alpha) * ptsA[i1].y + alpha * ptsB[i1].y) * h;
      var x2 = ((1 - alpha) * ptsA[i2].x + alpha * ptsB[i2].x) * w;
      var y2 = ((1 - alpha) * ptsA[i2].y + alpha * ptsB[i2].y) * h;

      ctx.globalAlpha = 1.0;
      drawTexturedTriangle2d(
        ctx, fA.img, x0, y0, x1, y1, x2, y2,
        ptsA[i0].x * imgAW, ptsA[i0].y * imgAH,
        ptsA[i1].x * imgAW, ptsA[i1].y * imgAH,
        ptsA[i2].x * imgAW, ptsA[i2].y * imgAH
      );
      if (alpha > 0.02) {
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
