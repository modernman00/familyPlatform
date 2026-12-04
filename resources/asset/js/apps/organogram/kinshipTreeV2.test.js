import { describe, it, expect, beforeEach, vi } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';

function loadKinshipTreeIntoJsdom() {
  const src = readFileSync(resolve(process.cwd(), 'public/js/vendor/kinshiptree.js'), 'utf8');
  const fn = new Function('window', src + '\nreturn window.KinshipTree;');
  return fn(window);
}

describe('KinshipTree v2 (Phase 1 & 2 DOM, Gestures, Export, Phase 3 Hooks)', () => {
  let KinshipTree;
  let container;

  beforeEach(() => {
    KinshipTree = loadKinshipTreeIntoJsdom();
    document.body.innerHTML = '<div id="tree" style="width: 1000px; height: 700px;"></div>';
    container = document.getElementById('tree');
    container.getBoundingClientRect = () => ({ left: 0, top: 0, width: 1000, height: 700, right: 1000, bottom: 700 });
    if (!globalThis.PointerEvent) {
      globalThis.PointerEvent = class PointerEvent extends MouseEvent {
        constructor(type, props = {}) {
          super(type, props);
          this.pointerId = props.pointerId ?? 1;
          this.pointerType = props.pointerType ?? 'touch';
        }
      };
    }
  });

  function makeSampleTree(extraOptions = {}) {
    const nodes = [
      { id: '1', name: 'John Adekoya', nameL1: 'John', nameL2: 'Adekoya', gender: 'male', pids: ['2'], img: '/resources/images/profile/avatarM.png', aiConsentStatus: 'none', hasOriginal: false },
      { id: '2', name: 'Dorcas Adekoya', nameL1: 'Dorcas', nameL2: 'Adekoya', gender: 'female', pids: ['1'], img: '', aiConsentStatus: 'granted', hasOriginal: true },
      { id: '3', name: 'Wally Olaogun', nameL1: 'Wally', nameL2: 'Olaogun', gender: 'male', fid: '1', mid: '2', img: '/uploads/wally.jpg', is_root: true, aiConsentStatus: 'none', hasOriginal: true },
    ];
    const unions = [
      { id: 'u1', p1: '1', p2: '2', union_type: 'married', is_current: 1, children: ['3'], kinds: {} },
    ];
    const tree = new KinshipTree(container, {
      rootId: '3',
      nodes,
      unions,
      ...extraOptions,
    });
    tree.svg.getBoundingClientRect = () => ({ left: 0, top: 0, width: 1000, height: 700, right: 1000, bottom: 700 });
    return tree;
  }

  it('renders initials-on-gradient for placeholder/empty avatars, real <image> for uploads, halos, Adinkra pattern, and Phase 3 data attrs', () => {
    const tree = makeSampleTree();
    const n1 = tree.nodesLayer.querySelector('.kinship-node[data-id="1"]');
    const n2 = tree.nodesLayer.querySelector('.kinship-node[data-id="2"]');
    const n3 = tree.nodesLayer.querySelector('.kinship-node[data-id="3"]');

    expect(n1.querySelector('image')).toBeNull();
    expect(n2.querySelector('image')).toBeNull();
    expect(n3.querySelector('image')).not.toBeNull();

    expect(n1.getAttribute('data-ai-consent')).toBe('none');
    expect(n1.getAttribute('data-has-original')).toBe('0');
    expect(n2.getAttribute('data-ai-consent')).toBe('granted');
    expect(n2.getAttribute('data-has-original')).toBe('1');

    expect(tree.svg.querySelector('#kinshipHeritagePattern')).not.toBeNull();
    expect(tree.halosLayer.querySelectorAll('.kinship-union-halo').length).toBeGreaterThan(0);

    // 44px circular hit target on quick-focus control
    const focusHit = n3.querySelector('.kinship-quick-focus-btn circle.kinship-hit-target');
    expect(focusHit).not.toBeNull();
    expect(focusHit.getAttribute('r')).toBe('22');

    // Straight vertical stem/link gradients guarded by safeGradientCoords
    tree.dynamicDefs.querySelectorAll('linearGradient[gradientUnits="userSpaceOnUse"]').forEach((grad) => {
      const dx = Math.abs(Number(grad.getAttribute('x2')) - Number(grad.getAttribute('x1')));
      const dy = Math.abs(Number(grad.getAttribute('y2')) - Number(grad.getAttribute('y1')));
      expect(dx).toBeGreaterThanOrEqual(1);
      expect(dy).toBeGreaterThanOrEqual(1);
    });
  });

  it('Gotcha 1: does NOT call setPointerCapture on pointerdown or <= 8px tap, only after > 8px drag', () => {
    const tree = makeSampleTree();
    const captureSpy = vi.fn();
    const releaseSpy = vi.fn();
    tree.svg.setPointerCapture = captureSpy;
    tree.svg.releasePointerCapture = releaseSpy;
    tree.svg.hasPointerCapture = () => true;

    // 4px micro-movement tap: must NOT capture
    tree.svg.dispatchEvent(new PointerEvent('pointerdown', { pointerId: 10, clientX: 100, clientY: 100 }));
    expect(captureSpy).not.toHaveBeenCalled();

    tree.svg.dispatchEvent(new PointerEvent('pointermove', { pointerId: 10, clientX: 104, clientY: 103 }));
    expect(captureSpy).not.toHaveBeenCalled();

    tree.svg.dispatchEvent(new PointerEvent('pointerup', { pointerId: 10, clientX: 104, clientY: 103 }));
    expect(captureSpy).not.toHaveBeenCalled();

    // 25px drag: must capture after crossing 8px threshold
    tree.svg.dispatchEvent(new PointerEvent('pointerdown', { pointerId: 11, clientX: 100, clientY: 100 }));
    expect(captureSpy).not.toHaveBeenCalled();

    tree.svg.dispatchEvent(new PointerEvent('pointermove', { pointerId: 11, clientX: 125, clientY: 100 }));
    expect(captureSpy).toHaveBeenCalledWith(11);

    tree.svg.dispatchEvent(new PointerEvent('pointerup', { pointerId: 11, clientX: 125, clientY: 100 }));
    expect(releaseSpy).toHaveBeenCalledWith(11);
  });

  it('activates focus mode, marks lineage active + pulses, and strips transient overlays in prepareSvgForExport()', () => {
    const tree = makeSampleTree();
    tree.focusBranch('3');

    expect(tree.svg.classList.contains('kinship-focus-mode')).toBe(true);
    expect(tree.nodesLayer.querySelector('.kinship-node[data-id="3"]').classList.contains('kinship-focus-active')).toBe(true);
    expect(tree.nodesLayer.querySelector('.kinship-node[data-id="1"]').classList.contains('kinship-focus-active')).toBe(true);
    expect(tree.linksLayer.querySelectorAll('.kinship-link-pulse.kinship-pulse-active').length).toBeLessThanOrEqual(40);
    expect(tree.linksLayer.querySelectorAll('.kinship-link-pulse.kinship-pulse-active').length).toBeGreaterThan(0);

    const cloned = tree.svg.cloneNode(true);
    tree.prepareSvgForExport(cloned);
    expect(cloned.classList.contains('kinship-focus-mode')).toBe(false);
    expect(cloned.querySelector('.kinship-heritage-bg')).toBeNull();
    expect(cloned.querySelector('.kinship-quick-actions')).toBeNull();
    expect(cloned.querySelector('.kinship-link-pulse')).toBeNull();

    tree.clearFocusMode(false);
    expect(tree.svg.classList.contains('kinship-focus-mode')).toBe(false);
  });

  it('re-baselines 2->1 pointer transition without pan jump', () => {
    const tree = makeSampleTree();
    tree.svg.setPointerCapture = vi.fn();
    tree.svg.releasePointerCapture = vi.fn();
    tree.svg.hasPointerCapture = () => false;

    tree.transform = { x: 50, y: 40, scale: 1 };
    tree.svg.dispatchEvent(new PointerEvent('pointerdown', { pointerId: 1, clientX: 200, clientY: 200 }));
    tree.svg.dispatchEvent(new PointerEvent('pointerdown', { pointerId: 2, clientX: 300, clientY: 200 }));
    tree.svg.dispatchEvent(new PointerEvent('pointermove', { pointerId: 2, clientX: 400, clientY: 200 }));
    const afterPinch = { ...tree.transform };
    expect(afterPinch.scale).toBeCloseTo(2, 2);

    // Lift pointer 2, then move pointer 1 by 10px: should pan smoothly by +10px from afterPinch.x
    tree.svg.dispatchEvent(new PointerEvent('pointerup', { pointerId: 2, clientX: 400, clientY: 200 }));
    tree.svg.dispatchEvent(new PointerEvent('pointermove', { pointerId: 1, clientX: 210, clientY: 205 }));
    expect(tree.transform.x).toBeCloseTo(afterPinch.x + 10, 2);
    expect(tree.transform.y).toBeCloseTo(afterPinch.y + 5, 2);

    tree.svg.dispatchEvent(new PointerEvent('pointerup', { pointerId: 1, clientX: 210, clientY: 205 }));
  });

  it('removes a node and its union/partner references in place without reloading', () => {
    const tree = makeSampleTree();
    tree.focusBranch('2');
    expect(tree.selectedNodeId).toBe('2');
    expect(tree.focusedNodeId).toBe('2');

    expect(tree.removeNode('999')).toBe(false);
    expect(tree.removeNode('2')).toBe(true);

    expect(tree.nodes.map(n => String(n.id))).toEqual(['1', '3']);
    expect(tree.nodesLayer.querySelector('.kinship-node[data-id="2"]')).toBeNull();
    expect(tree.nodesLayer.querySelector('.kinship-node[data-id="1"]')).not.toBeNull();
    expect(tree.nodesLayer.querySelector('.kinship-node[data-id="3"]')).not.toBeNull();

    const john = tree.nodes.find(n => String(n.id) === '1');
    const wally = tree.nodes.find(n => String(n.id) === '3');
    expect(john.pids).toEqual([]);
    expect(wally.mid).toBeUndefined();
    expect(wally.fid).toBe('1');
    expect(tree.options.unions).toEqual([]);
    expect(tree.selectedNodeId).toBeNull();
    expect(tree.focusedNodeId).toBeNull();

    // Removing the other parent leaves a single root node rendering cleanly with empty unions
    expect(tree.removeNode('1')).toBe(true);
    expect(tree.nodes.map(n => String(n.id))).toEqual(['3']);
    expect(tree.nodesLayer.querySelectorAll('.kinship-node').length).toBe(1);
    expect(tree.nodes[0].fid).toBeUndefined();
  });
});
