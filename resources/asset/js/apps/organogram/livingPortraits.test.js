import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { DeformablePhotoPuppet } from '../../components/atgPuppetMeshEngine.js';
import { extractCompactLandmarksFrom478 } from '../../components/familyTree/mediapipeLandmarkerClient.js';
import { TreeLivingPortraitOverlay } from '../../components/familyTree/livingPortraitOverlay.js';
import { vseRuntime } from '@modernman00/shared-js-lib/VisualSupremacyRuntime.js';

describe('Phase 3 Living Portraits (Presets, 478 Landmarks & Tree Overlay)', () => {
  afterEach(() => {
    vi.restoreAllMocks();
    vseRuntime.reducedMotion = false;
    vseRuntime.isLowPowerMode = false;
    window.__FEATURE_LIVING_PORTRAITS__ = undefined;
  });

  it('bounds smile/neutral preset transitions to 350–500ms, uses cubic easing and triggers a gentle blink', () => {
    const puppet = new DeformablePhotoPuppet({ gridCols: 12, gridRows: 12 });

    // Even if caller passes too-short duration, clamped to >= 350ms
    puppet.setExpressionPreset('smile', { durationMs: 120, smileIntensity: 0.75, triggerBlink: true, now: 1000 });
    expect(puppet._portraitPreset.durationMs).toBe(350);

    // Mid-transition at 1000 + 175ms (~50%) -> eased smile ~0.375, not settled
    const mid = puppet.stepPortraitPreset(1175, { reducedMotion: false });
    expect(mid.settled).toBe(false);
    expect(mid.smileValue).toBeGreaterThan(0.2);
    expect(mid.smileValue).toBeLessThan(0.7);

    // Around blink peak (blink starts at 1000 + 150 = 1150, half duration = 110 -> 1260ms)
    const blinkPeak = puppet.stepPortraitPreset(1260, { reducedMotion: false });
    expect(blinkPeak.blinkValue).toBeGreaterThan(0.7);

    // After duration + blink finishes -> settled at target smile with open eyes
    const done = puppet.stepPortraitPreset(1420, { reducedMotion: false });
    expect(done.settled).toBe(true);
    expect(done.smileValue).toBeCloseTo(0.75, 2);
    expect(done.blinkValue).toBe(0);

    // Neutral preset cleanly eases toward subtle calm pose
    puppet.setExpressionPreset('neutral', { durationMs: 420, triggerBlink: false, now: 2000 });
    const neutralDone = puppet.stepPortraitPreset(2450, { reducedMotion: false });
    expect(neutralDone.settled).toBe(true);
    expect(neutralDone.smileValue).toBeCloseTo(-0.1, 2);
  });

  it('extracts compact normalised anchors from 478 MediaPipe landmarks and applies them to DeformablePhotoPuppet', () => {
    const mock478 = Array.from({ length: 478 }, () => ({ x: 0.5, y: 0.5, z: 0 }));
    // Eyes
    [33, 133, 159, 145].forEach((i) => { mock478[i] = { x: 0.38, y: 0.34, z: 0 }; });
    [362, 263, 386, 374].forEach((i) => { mock478[i] = { x: 0.62, y: 0.34, z: 0 }; });
    // Nose, lip centre, corners, cheeks, chin
    mock478[1] = { x: 0.5, y: 0.44, z: 0 };
    mock478[13] = { x: 0.5, y: 0.56, z: 0 };
    mock478[14] = { x: 0.5, y: 0.58, z: 0 };
    mock478[61] = { x: 0.43, y: 0.57, z: 0 };
    mock478[291] = { x: 0.57, y: 0.57, z: 0 };
    mock478[205] = { x: 0.39, y: 0.49, z: 0 };
    mock478[425] = { x: 0.61, y: 0.49, z: 0 };
    mock478[152] = { x: 0.5, y: 0.72, z: 0 };

    const compact = extractCompactLandmarksFrom478(mock478, 0.8);
    expect(compact.source).toBe('mediapipe_face_landmarker_478');
    expect(compact.rig.leftEye.x).toBeCloseTo(0.38, 3);
    expect(compact.rig.rightEye.x).toBeCloseTo(0.62, 3);
    expect(compact.rig.leftMouthCorner.x).toBeCloseTo(0.43, 3);
    expect(compact.rig.neckY).toBeCloseTo(0.8, 3);
    expect(JSON.stringify(compact).length).toBeLessThan(4096);

    const puppet = new DeformablePhotoPuppet({ gridCols: 12, gridRows: 12 });
    expect(puppet.applyLandmarks(compact)).toBe(true);
    expect(puppet.rig.leftEye.x).toBeCloseTo(0.38, 3);
    expect(puppet.rig.leftMouthCorner.x).toBeCloseTo(0.43, 3);
  });

  it('respects data-ai-consent="granted" and VisualSupremacyRuntime reduced-motion guard on tree overlay', async () => {
    window.__FEATURE_LIVING_PORTRAITS__ = true;
    vseRuntime.reducedMotion = false;
    vseRuntime.isLowPowerMode = false;

    vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockImplementation(() => ({
      clearRect: vi.fn(),
      drawImage: vi.fn(),
      save: vi.fn(),
      restore: vi.fn(),
      beginPath: vi.fn(),
      moveTo: vi.fn(),
      lineTo: vi.fn(),
      closePath: vi.fn(),
      clip: vi.fn(),
      transform: vi.fn(),
      fill: vi.fn(),
      stroke: vi.fn(),
      ellipse: vi.fn(),
      quadraticCurveTo: vi.fn(),
    }));

    const container = document.createElement('div');
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    const nodeUnconsented = document.createElementNS('http://www.w3.org/2000/svg', 'g');
    nodeUnconsented.setAttribute('class', 'kinship-node');
    nodeUnconsented.setAttribute('data-id', '10');
    nodeUnconsented.setAttribute('data-ai-consent', 'none');

    const nodeConsented = document.createElementNS('http://www.w3.org/2000/svg', 'g');
    nodeConsented.setAttribute('class', 'kinship-node');
    nodeConsented.setAttribute('data-id', '20');
    nodeConsented.setAttribute('data-ai-consent', 'granted');
    const img = document.createElementNS('http://www.w3.org/2000/svg', 'image');
    img.setAttribute('class', 'kinship-node-portrait-img');
    img.setAttribute('href', '/resources/images/profile/test.jpg');
    nodeConsented.appendChild(img);

    svg.appendChild(nodeUnconsented);
    svg.appendChild(nodeConsented);
    container.appendChild(svg);
    document.body.appendChild(container);

    const overlay = new TreeLivingPortraitOverlay({
      container,
      getNodeById: (id) => (id === '20' ? { id: '20', img: '/resources/images/profile/test.jpg', expressionPreset: 'smile' } : { id: '10' }),
    });
    expect(overlay.init()).toBe(true);

    // 1. Unconsented node is strictly ignored
    const denied = await overlay.activateNode('10', nodeUnconsented, { pointerType: 'pen' });
    expect(denied).toBe(false);

    // 2. Reduced-motion blocks activation even when consent is granted
    vseRuntime.reducedMotion = true;
    const blockedByReducedMotion = await overlay.activateNode('20', nodeConsented, { pointerType: 'pen' });
    expect(blockedByReducedMotion).toBe(false);

    overlay.destroy();
    container.remove();
  });
});
