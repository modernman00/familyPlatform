/**
 * LivingHeirloomAnimator Client Helper (v3.0 — Photo-to-Video & WebGL2 Delaunay Morph Adapter)
 *
 * Delegates rendering to AtgLivingMotionEngine (MediaPipe 478-point Delaunay triangulation
 * + WebGL2 dual-texture morph + Formant Audio Lip-Sync) with zero whole-image tilting
 * and zero cartoon oval overlays.
 */
(function (global) {
  'use strict';

  class LivingHeirloomAnimator {
    constructor(canvas, options) {
      if (!canvas) {
        throw new Error('LivingHeirloomAnimator requires a valid HTMLCanvasElement.');
      }
      this.canvas = canvas;
      this.options = options || {};
      this.engine = typeof global.AtgLivingMotionEngine === 'function'
        ? new global.AtgLivingMotionEngine(canvas, options)
        : null;
      this.isLoaded = false;
      this.isRunning = false;
    }

    loadImage(source) {
      var self = this;
      if (!this.engine) {
        return Promise.reject(new Error('AtgLivingMotionEngine is not loaded.'));
      }
      return this.engine.loadImage(source).then(function (ok) {
        self.isLoaded = Boolean(ok);
        return ok;
      });
    }

    loadKeyframeSequence(sources) {
      var self = this;
      if (!this.engine) {
        return Promise.reject(new Error('AtgLivingMotionEngine is not loaded.'));
      }
      return this.engine.loadKeyframeSequence(sources).then(function (ok) {
        self.isLoaded = Boolean(ok);
        return ok;
      });
    }

    setEmotionMode(mode) {
      if (this.engine) this.engine.setEmotionMode(mode);
    }

    setGroupMode(enabled) {
      if (this.engine && typeof this.engine.setGroupMode === 'function') {
        this.engine.setGroupMode(Boolean(enabled));
      }
    }

    getDetectedFaceBoxes() {
      if (this.engine && typeof this.engine.getDetectedFaceBoxes === 'function') {
        return this.engine.getDetectedFaceBoxes();
      }
      return [];
    }

    attachAudioElement(audioEl) {
      if (this.engine) this.engine.attachAudioElement(audioEl);
      this.isRunning = this.engine ? this.engine.isRunning : false;
    }

    detachAudioElement() {
      if (this.engine && typeof this.engine.detachAudioElement === 'function') {
        this.engine.detachAudioElement();
      }
    }

    setVisemeTimeline(timeline) {
      if (this.engine && typeof this.engine.setVisemeTimeline === 'function') {
        this.engine.setVisemeTimeline(timeline);
      }
    }

    startTributeSpeech(durationMs) {
      if (this.engine) this.engine.startTributeSpeech(durationMs);
      this.isRunning = this.engine ? this.engine.isRunning : false;
    }

    exportVideoClip(durationMs, audioEl) {
      if (!this.engine) {
        return Promise.reject(new Error('Video export engine unavailable.'));
      }
      return this.engine.recordVideoBlob(durationMs, audioEl).then(function (res) {
        return res.blob;
      });
    }

    start() {
      if (this.engine) {
        this.engine.start();
        this.isRunning = this.engine.isRunning;
      }
    }

    stop() {
      if (this.engine) {
        this.engine.stop();
        this.isRunning = false;
      }
    }

    drawStatic() {
      if (this.engine) this.engine.drawStatic();
    }
  }

  global.AtgLivingHeirloomMotionStage = LivingHeirloomAnimator;
  global.LivingHeirloomAnimator = LivingHeirloomAnimator;
})(typeof window !== 'undefined' ? window : this);
