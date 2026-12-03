// Run: node tests/js/kinshipTreeV2.test.mjs
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const src = readFileSync(new URL('../../public/js/vendor/kinshiptree.js', import.meta.url), 'utf8');
const sandbox = { console: { warn() {}, log() {} } };
vm.runInNewContext(src.replace("})(typeof window !== 'undefined' ? window : this);", '})(globalThis);'), sandbox);
const KinshipTree = sandbox.KinshipTree;

// 1. Semantic zoom tiers + +-0.04 hysteresis
assert.equal(KinshipTree.computeZoomTier(0.65, 'mid'), 'far');
assert.equal(KinshipTree.computeZoomTier(0.70, 'far'), 'far', 'hysteresis prevents flicker at 0.70 from far');
assert.equal(KinshipTree.computeZoomTier(0.74, 'far'), 'mid');
assert.equal(KinshipTree.computeZoomTier(1.10, 'mid'), 'mid', 'hysteresis prevents flicker at 1.10 from mid');
assert.equal(KinshipTree.computeZoomTier(1.14, 'mid'), 'near');
assert.equal(KinshipTree.computeZoomTier(1.06, 'near'), 'near', 'hysteresis keeps near until < 1.06');
assert.equal(KinshipTree.computeZoomTier(1.05, 'near'), 'mid');

// 2. Focal-point pinch anchoring
const startT = { x: 100, y: 50, scale: 1.0 };
const mid = { x: 300, y: 200 };
const pinched = KinshipTree.computeFocalPinch(startT, mid, mid, 100, 200, 0.25, 2.8);
assert.equal(pinched.scale, 2.0);
// World coordinate under midpoint stays fixed: (300 - 100) / 1 = 200 -> (300 - pinched.x) / 2 = 200
assert.equal((mid.x - pinched.x) / pinched.scale, (mid.x - startT.x) / startT.scale);
assert.equal((mid.y - pinched.y) / pinched.scale, (mid.y - startT.y) / startT.scale);
assert.equal(KinshipTree.computeFocalPinch(startT, mid, mid, 100, 500, 0.25, 2.8).scale, 2.8);
assert.equal(KinshipTree.computeFocalPinch(startT, mid, mid, 100, 10, 0.25, 2.8).scale, 0.25);

// 3. Gotcha 2: safeGradientCoords guards zero-width/height boxes on straight lines
const vGrad = KinshipTree.safeGradientCoords(250, 100, 250, 340);
assert.ok(Math.abs(vGrad.x2 - vGrad.x1) >= 1, 'vertical gradient x span >= 1');
assert.equal(vGrad.y2 - vGrad.y1, 240);
const hGrad = KinshipTree.safeGradientCoords(100, 200, 320, 200);
assert.ok(Math.abs(hGrad.y2 - hGrad.y1) >= 1, 'horizontal gradient y span >= 1');
assert.equal(hGrad.x2 - hGrad.x1, 220);

// 4. Step 2.8: Placeholder avatar detection + seeded palette + initials
assert.equal(KinshipTree.isPlaceholderAvatar(''), true);
assert.equal(KinshipTree.isPlaceholderAvatar('/resources/images/profile/avatarM.png'), true);
assert.equal(KinshipTree.isPlaceholderAvatar('/resources/images/profile/avatarF.png?v=2'), true);
assert.equal(KinshipTree.isPlaceholderAvatar('/uploads/family/wally.jpg'), false);

const p1 = Array.from(KinshipTree.getSeededAvatarPalette('42', false));
const p1Repeat = Array.from(KinshipTree.getSeededAvatarPalette('42', false));
assert.deepEqual(p1, p1Repeat);
assert.deepEqual(Array.from(KinshipTree.getSeededAvatarPalette('42', true)), ['#475569', '#1e293b', '#e2e8f0']);

assert.equal(KinshipTree.extractInitials('Wally', 'Olaogun', ''), 'WO');
assert.equal(KinshipTree.extractInitials('Ajibike', '', ''), 'AJ');
assert.equal(KinshipTree.extractInitials('', '', 'Pa John Adekoya'), 'PA');

console.log('kinshipTreeV2 pure helpers OK');
