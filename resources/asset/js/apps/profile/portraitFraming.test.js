// @vitest-environment jsdom
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import {
  isDefaultAvatarSrc,
  mergeFaceBoxes,
  computeObjectPosition,
  analyzePortraitSaliency,
  getCachedPortraitData,
  setCachedPortraitData,
  framePortraitImage,
} from '../../components/portraitFraming.js';

function parseObjectPosition(posStr) {
  const [xStr, yStr] = posStr.split(' ');
  return {
    x: parseFloat(xStr),
    y: parseFloat(yStr),
  };
}

function visibleWindowY(posYPercent, naturalW, naturalH, boxW, boxH) {
  const scale = Math.max(boxW / naturalW, boxH / naturalH);
  const dispH = naturalH * scale;
  const overflowY = Math.max(0, dispH - boxH);
  const topPx = (posYPercent / 100) * overflowY;
  return {
    topNorm: topPx / dispH,
    botNorm: (topPx + boxH) / dispH,
  };
}

describe('portraitFraming', () => {
  beforeEach(() => {
    vi.restoreAllMocks();
    window.localStorage.clear();
  });

  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('frames low-framed portrait selfie (Olusola car selfie, 9:16, y=0.56, h=0.24) with crown and chin visible', () => {
    const box = { x: 0.25, y: 0.56, w: 0.45, h: 0.24 };
    const pos = computeObjectPosition(box, 900, 1600, 300, 260);
    const { x, y } = parseObjectPosition(pos);

    expect(x).toBe(50);
    expect(y).toBeGreaterThanOrEqual(80);

    const win = visibleWindowY(y, 900, 1600, 300, 260);
    const headTop = Math.max(0, box.y - box.h * 0.42);
    const headBot = Math.min(1, box.y + box.h * 1.12);
    expect(win.topNorm).toBeLessThanOrEqual(headTop + 0.005);
    expect(win.botNorm).toBeGreaterThanOrEqual(headBot - 0.005);
  });

  it('frames low-framed sky/heart selfie (Oluwatobi, 9:16, y=0.50, h=0.28) with glasses and chin visible', () => {
    const box = { x: 0.28, y: 0.50, w: 0.44, h: 0.28 };
    const pos = computeObjectPosition(box, 900, 1600, 300, 260);
    const { y } = parseObjectPosition(pos);

    expect(y).toBeGreaterThanOrEqual(72);

    const win = visibleWindowY(y, 900, 1600, 300, 260);
    const headTop = Math.max(0, box.y - box.h * 0.42);
    const headBot = Math.min(1, box.y + box.h * 1.12);
    expect(win.topNorm).toBeLessThanOrEqual(headTop + 0.005);
    expect(win.botNorm).toBeGreaterThanOrEqual(headBot - 0.005);
  });

  it('frames standing portrait (9:16, y=0.10, h=0.14) near the top without clipping head', () => {
    const box = { x: 0.35, y: 0.10, w: 0.28, h: 0.14 };
    const pos = computeObjectPosition(box, 900, 1600, 300, 260);
    const { y } = parseObjectPosition(pos);

    expect(y).toBeLessThanOrEqual(10);
    const win = visibleWindowY(y, 900, 1600, 300, 260);
    expect(win.topNorm).toBeLessThanOrEqual(box.y);
  });

  it('frames standard headshot (3:4, y=0.26, h=0.32) with balanced vertical position', () => {
    const box = { x: 0.30, y: 0.26, w: 0.40, h: 0.32 };
    const pos = computeObjectPosition(box, 900, 1200, 300, 260);
    const { y } = parseObjectPosition(pos);

    expect(y).toBeGreaterThanOrEqual(15);
    expect(y).toBeLessThanOrEqual(45);
  });

  it('merges prominent couple faces while ignoring tiny background faces (< 35% area)', () => {
    expect(mergeFaceBoxes([])).toBeNull();

    const mainLeft = { x: 0.15, y: 0.25, w: 0.22, h: 0.26 }; // area 0.0572
    const mainRight = { x: 0.55, y: 0.28, w: 0.20, h: 0.24 }; // area 0.048 (~84% of largest)
    const tinyBg = { x: 0.88, y: 0.70, w: 0.05, h: 0.06 }; // area 0.003 (~5% of largest)

    const merged = mergeFaceBoxes([tinyBg, mainRight, mainLeft]);
    expect(merged).not.toBeNull();
    expect(merged.x).toBeCloseTo(0.15, 4);
    expect(merged.y).toBeCloseTo(0.25, 4);
    expect(merged.x + merged.w).toBeCloseTo(0.75, 4);
    expect(merged.y + merged.h).toBeCloseTo(0.52, 4);
  });

  it('centers off-center landscape photo (16:9, face at x=0.72, w=0.14) horizontally', () => {
    const box = { x: 0.72, y: 0.22, w: 0.14, h: 0.28 };
    const pos = computeObjectPosition(box, 1600, 900, 260, 260);
    const { x, y } = parseObjectPosition(pos);

    expect(x).toBeGreaterThanOrEqual(70);
    expect(y).toBe(50);
  });

  it('clamps extreme close-up faces larger than the card frame without NaN', () => {
    const box = { x: 0.10, y: 0.05, w: 0.80, h: 0.85 };
    const pos = computeObjectPosition(box, 900, 1600, 300, 260);
    const { x, y } = parseObjectPosition(pos);

    expect(Number.isFinite(x)).toBe(true);
    expect(Number.isFinite(y)).toBe(true);
    expect(x).toBeGreaterThanOrEqual(0);
    expect(x).toBeLessThanOrEqual(100);
    expect(y).toBeGreaterThanOrEqual(0);
    expect(y).toBeLessThanOrEqual(100);
  });

  it('detects default avatar sources and leaves custom photos false', () => {
    expect(isDefaultAvatarSrc('')).toBe(true);
    expect(isDefaultAvatarSrc('/resources/images/profile/avatarM.png')).toBe(true);
    expect(isDefaultAvatarSrc('/resources/images/profile/avatarF.png?v=3')).toBe(true);
    expect(isDefaultAvatarSrc('avatarM.png')).toBe(true);
    expect(isDefaultAvatarSrc('/resources/images/profile/user_12345.jpg')).toBe(false);
    expect(isDefaultAvatarSrc('/resources/images/profile/_thumbs/240_o2_photo.webp')).toBe(false);
  });

  it('computes lower-half saliency centroid when upper half is flat/bright and subject is in lower half', () => {
    const S = 64;
    const pixels = new Uint8ClampedArray(S * S * 4);
    for (let y = 0; y < S; y++) {
      for (let x = 0; x < S; x++) {
        const i = (y * S + x) * 4;
        if (y < 32) {
          // Flat bright sky/ceiling
          pixels[i] = 220;
          pixels[i + 1] = 225;
          pixels[i + 2] = 230;
          pixels[i + 3] = 255;
        } else {
          // High-contrast warm face pattern in lower half
          const checker = (x + y) % 2 === 0 ? 185 : 95;
          pixels[i] = checker;
          pixels[i + 1] = Math.round(checker * 0.72);
          pixels[i + 2] = Math.round(checker * 0.55);
          pixels[i + 3] = 255;
        }
      }
    }

    const fakeCtx = {
      clearRect: vi.fn(),
      drawImage: vi.fn(),
      getImageData: vi.fn(() => ({ data: pixels })),
    };
    vi.spyOn(document, 'createElement').mockImplementation((tag) => {
      if (tag === 'canvas') {
        return { width: S, height: S, getContext: () => fakeCtx };
      }
      return document.createElementNS('http://www.w3.org/1999/xhtml', tag);
    });

    const imgEl = { naturalWidth: 900, naturalHeight: 1600 };
    const focal = analyzePortraitSaliency(imgEl);
    expect(focal.fy).toBeGreaterThan(0.55);
  });

  it('computes upper-third saliency centroid when subject is in upper third', () => {
    const S = 64;
    const pixels = new Uint8ClampedArray(S * S * 4);
    for (let y = 0; y < S; y++) {
      for (let x = 0; x < S; x++) {
        const i = (y * S + x) * 4;
        if (y >= 8 && y <= 24 && x >= 18 && x <= 46) {
          const checker = (x + y) % 2 === 0 ? 190 : 85;
          pixels[i] = checker;
          pixels[i + 1] = Math.round(checker * 0.7);
          pixels[i + 2] = Math.round(checker * 0.52);
          pixels[i + 3] = 255;
        } else {
          // Flat dark coat/background elsewhere
          pixels[i] = 28;
          pixels[i + 1] = 32;
          pixels[i + 2] = 40;
          pixels[i + 3] = 255;
        }
      }
    }

    const fakeCtx = {
      clearRect: vi.fn(),
      drawImage: vi.fn(),
      getImageData: vi.fn(() => ({ data: pixels })),
    };
    vi.spyOn(document, 'createElement').mockImplementation((tag) => {
      if (tag === 'canvas') {
        return { width: S, height: S, getContext: () => fakeCtx };
      }
      return document.createElementNS('http://www.w3.org/1999/xhtml', tag);
    });

    const imgEl = { naturalWidth: 900, naturalHeight: 1600 };
    const focal = analyzePortraitSaliency(imgEl);
    expect(focal.fy).toBeLessThan(0.40);
  });

  it('persists cache entries in localStorage and fails safely when localStorage throws', () => {
    const url = '/resources/images/profile/olusola_unique_test_1.jpg';
    setCachedPortraitData(url, {
      box: { x: 0.25, y: 0.56, w: 0.45, h: 0.24 },
      focal: { fx: 0.475, fy: 0.68 },
      source: 'blazeface',
      ts: 1700000000000,
    });

    const got = getCachedPortraitData(url);
    expect(got).not.toBeNull();
    expect(got.source).toBe('blazeface');
    expect(got.box.y).toBeCloseTo(0.56, 3);

    // Simulate localStorage failure (private browsing quota error)
    const setSpy = vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
      throw new Error('QuotaExceededError');
    });
    expect(() =>
      setCachedPortraitData('/resources/images/profile/olusola_unique_test_2.jpg', {
        box: null,
        focal: { fx: 0.5, fy: 0.6 },
        source: 'saliency',
      })
    ).not.toThrow();
    setSpy.mockRestore();
  });

  it('frames default avatars to 50% 50% and applies cached face box to custom portraits', () => {
    const defaultImg = document.createElement('img');
    defaultImg.setAttribute('src', '/resources/images/profile/avatarM.png');
    framePortraitImage(defaultImg);
    expect(defaultImg.style.objectPosition).toBe('50% 50%');
    expect(defaultImg.dataset.portraitFramed).toBe('default');

    const customUrl = '/resources/images/profile/custom_tobi_test.jpg';
    setCachedPortraitData(customUrl, {
      box: { x: 0.28, y: 0.50, w: 0.44, h: 0.28 },
      focal: { fx: 0.5, fy: 0.64 },
      source: 'blazeface',
    });

    const customImg = document.createElement('img');
    customImg.setAttribute('src', customUrl);
    Object.defineProperty(customImg, 'complete', { value: true });
    Object.defineProperty(customImg, 'naturalWidth', { value: 900 });
    Object.defineProperty(customImg, 'naturalHeight', { value: 1600 });
    customImg.getBoundingClientRect = () => ({ width: 300, height: 260, top: 0, left: 0, right: 300, bottom: 260 });

    framePortraitImage(customImg);
    const { y } = parseObjectPosition(customImg.style.objectPosition);
    expect(y).toBeGreaterThanOrEqual(72);
    expect(customImg.dataset.portraitFramed).toBe('blazeface');
  });
});
