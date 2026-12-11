/**
 * KinshipTree.js — World-Class Dynamic Family Tree & Lineage Visualization Engine
 * 
 * Proprietary In-House Engine designed for FamilyPlatform.
 * 100% Standalone, Zero External Dependencies, Zero Licensing Fees ($0 vs Balkan $1,000).
 * Provides Drop-in Compatibility with Balkan FamilyTreeJS API.
 * 
 * Features:
 * - Multi-parent Kinship DAG layout with recursive subtree collision resolution
 * - Smooth 60fps pan/zoom with momentum and mouse/touch gesture anchoring
 * - Cinematic Dark Glassmorphism with gender-adaptive glowing accents & avatars
 * - "Trace Lineage to Me" Kinship Path Illuminator with animated golden pulses
 * - Interactive Branch Collapsing with Descendant Count Badges
 * - High-Resolution Vector (SVG) & 300 DPI Poster (PNG) Export
 * 
 * (c) 2026 The Modernman Platform Group. All Rights Reserved.
 */

(function (global) {
  'use strict';

  // =========================================================================
  // 0. MULTI-CULTURAL NAME & TITLE NORMALIZATION HELPER (Capital-First)
  // =========================================================================
  function formatPersonName(raw) {
    if (!raw) return '';
    raw = String(raw).trim().replace(/\s+/g, ' ');
    if (!raw) return '';

    const compoundTitles = {
      'high chief': 'High Chief',
      'clan head': 'Clan Head',
      'tribal chief': 'Tribal Chief',
      'assoc prof': 'Assoc. Prof.',
      'assoc. prof.': 'Assoc. Prof.',
      'rev dr': 'Rev. Dr.',
      'rev. dr.': 'Rev. Dr.',
      'rev father': 'Rev. Father',
      'rev. father': 'Rev. Father',
      'pastor mrs': 'Pastor (Mrs)',
      'pastor (mrs)': 'Pastor (Mrs)',
      'dr mrs': 'Dr (Mrs)',
      'dr (mrs)': 'Dr (Mrs)',
      'chief mrs': 'Chief (Mrs)',
      'chief (mrs)': 'Chief (Mrs)',
      'prof mrs': 'Prof. (Mrs)',
      'prof (mrs)': 'Prof. (Mrs)',
      'al-hajj': 'Al-Hajj',
      'al hajj': 'Al-Hajj'
    };

    const singleTitles = {
      // Standard & Everyday Global Honorifics
      'mr': 'Mr', 'mr.': 'Mr', 'mrs': 'Mrs', 'mrs.': 'Mrs',
      'ms': 'Ms', 'ms.': 'Ms', 'miss': 'Miss', 'master': 'Master', 'mx': 'Mx',

      // European & Romance Honorifics
      'monsieur': 'Monsieur', 'madame': 'Madame', 'mademoiselle': 'Mademoiselle',
      'herr': 'Herr', 'frau': 'Frau', 'don': 'Don', 'dona': 'Dona', 'doña': 'Doña',
      'senhor': 'Senhor', 'senhora': 'Senhora', 'signor': 'Signor', 'signora': 'Signora',

      // Academic & Professional
      'prof': 'Prof.', 'prof.': 'Prof.', 'professor': 'Professor',
      'dr': 'Dr.', 'dr.': 'Dr.', 'doctor': 'Doctor',
      'engr': 'Engr.', 'engr.': 'Engr.', 'engineer': 'Engineer',
      'barr': 'Barr.', 'barr.': 'Barr.', 'barrister': 'Barrister',
      'advocate': 'Advocate', 'counsel': 'Counsel',
      'pharm': 'Pharm.', 'pharm.': 'Pharm.', 'pharmacist': 'Pharmacist',
      'arch': 'Arch.', 'arch.': 'Arch.', 'architect': 'Architect',
      'surv': 'Surv.', 'surv.': 'Surv.', 'surveyor': 'Surveyor',

      // Global Royalty & Nobility
      'king': 'King', 'queen': 'Queen', 'prince': 'Prince', 'princess': 'Princess',
      'emperor': 'Emperor', 'empress': 'Empress', 'sultan': 'Sultan', 'sultana': 'Sultana',
      'emir': 'Emir', 'raja': 'Raja', 'rani': 'Rani', 'maharaja': 'Maharaja', 'maharani': 'Maharani',
      'tsar': 'Tsar', 'tsarina': 'Tsarina', 'archduke': 'Archduke', 'archduchess': 'Archduchess',
      'duke': 'Duke', 'duchess': 'Duchess', 'earl': 'Earl', 'count': 'Count', 'countess': 'Countess',
      'viscount': 'Viscount', 'viscountess': 'Viscountess', 'baron': 'Baron', 'baroness': 'Baroness',
      'lord': 'Lord', 'lady': 'Lady', 'sir': 'Sir', 'dame': 'Dame', 'laird': 'Laird',

      // Global Spiritual & Religious
      'father': 'Father', 'mother': 'Mother', 'brother': 'Brother', 'sister': 'Sister',
      'pastor': 'Pastor', 'pst': 'Pst.', 'pst.': 'Pst.', 'rev': 'Rev.', 'rev.': 'Rev.', 'reverend': 'Reverend',
      'bishop': 'Bishop', 'archbishop': 'Archbishop', 'cardinal': 'Cardinal',
      'rabbi': 'Rabbi', 'cantor': 'Cantor', 'imam': 'Imam', 'sheikh': 'Sheikh', 'mufti': 'Mufti',
      'pandit': 'Pandit', 'swami': 'Swami', 'guru': 'Guru', 'monk': 'Monk', 'lama': 'Lama',
      'apostle': 'Apostle', 'prophet': 'Prophet', 'prophetess': 'Prophetess',
      'elder': 'Elder', 'deacon': 'Deacon', 'deaconess': 'Deaconess',
      'alhaji': 'Alhaji', 'alhaja': 'Alhaja', 'mallam': 'Mallam',

      // Traditional, Indigenous & Cultural Chieftaincy
      'chief': 'Chief', 'chieftain': 'Chieftain', 'oba': 'Oba', 'otunba': 'Otunba',
      'kabiyesi': 'Kabiyesi', 'oloye': 'Oloye', 'baale': 'Baale', 'asiwaju': 'Asiwaju',
      'yeye': 'Yeye', 'iyalode': 'Iyalode', 'igwe': 'Igwe', 'obi': 'Obi', 'eze': 'Eze',

      // Civil, State & Diplomatic
      'hon': 'Hon.', 'hon.': 'Hon.', 'honourable': 'Honourable',
      'sen': 'Senator', 'senator': 'Senator', 'gov': 'Governor', 'governor': 'Governor',
      'amb': 'Ambassador', 'ambassador': 'Ambassador',
      'president': 'President', 'premier': 'Premier', 'minister': 'Minister',
      'chancellor': 'Chancellor', 'mayor': 'Mayor',
      'justice': 'Justice', 'judge': 'Judge',
      'gen': 'Gen.', 'gen.': 'Gen.', 'general': 'General',
      'col': 'Col.', 'col.': 'Col.', 'colonel': 'Colonel',
      'capt': 'Capt.', 'capt.': 'Capt.', 'captain': 'Captain', 'major': 'Major'
    };

    const postNominals = {
      'jr': 'Jr.', 'jr.': 'Jr.', 'sr': 'Sr.', 'sr.': 'Sr.',
      'ii': 'II', 'iii': 'III', 'iv': 'IV', 'v': 'V', 'vi': 'VI',
      'vii': 'VII', 'viii': 'VIII',
      'san': 'SAN', 'kc': 'KC', 'qc': 'QC', 'phd': 'PhD', 'md': 'MD',
      'mbbs': 'MBBS', 'cfr': 'CFR', 'con': 'CON', 'ofr': 'OFR', 'oon': 'OON',
      'mfr': 'MFR', 'mon': 'MON', 'obe': 'OBE', 'mbe': 'MBE', 'cbe': 'CBE',
      'kbe': 'KBE', 'dbe': 'DBE'
    };

    let prefix = '';
    let remainder = raw;
    const lowerRaw = raw.toLowerCase();

    for (const [key, val] of Object.entries(compoundTitles)) {
      if (lowerRaw === key || lowerRaw.startsWith(key + ' ')) {
        prefix = val + ' ';
        remainder = raw.slice(key.length).trim();
        break;
      }
    }

    const capitalizePart = function (str) {
      if (!str) return '';
      const low = str.toLowerCase();
      if (low.startsWith('mc') && low.length > 2) {
        return 'Mc' + low.charAt(2).toUpperCase() + low.slice(3);
      }
      return low.charAt(0).toUpperCase() + low.slice(1);
    };

    const words = remainder ? remainder.split(' ') : [];
    const formatted = words.map(function (w) {
      if (!w) return '';
      const wLow = w.toLowerCase();
      if (postNominals[wLow]) return postNominals[wLow];
      if (singleTitles[wLow]) return singleTitles[wLow];
      if (w.includes('-')) {
        return w.split('-').map(capitalizePart).join('-');
      }
      if (w.includes("'") || w.includes("’")) {
        const d = w.includes("'") ? "'" : "’";
        return w.split(d).map(capitalizePart).join(d);
      }
      return capitalizePart(w);
    });

    const result = (prefix + formatted.join(' ')).trim();
    return result || raw;
  }
  global.formatPersonName = formatPersonName;

  // =========================================================================
  // 1. KINSHIP DAG LAYOUT ENGINE
  // =========================================================================
  class KinshipLayoutEngine {
    constructor(options = {}) {
      const isCompactViewport = typeof window !== 'undefined' && window.innerWidth < 768;
      this.nodeWidth = options.nodeWidth || (isCompactViewport ? 176 : 250);
      this.nodeHeight = options.nodeHeight || (isCompactViewport ? 248 : 340);
      this.genGap = options.genGap || (isCompactViewport ? 88 : 120);
      this.partnerGap = options.partnerGap || (isCompactViewport ? 14 : 28);
      this.siblingGap = options.siblingGap || (isCompactViewport ? 16 : 36);
      this.subtreeMargin = options.subtreeMargin || (isCompactViewport ? 32 : 50);
      this.topMargin = options.topMargin || (isCompactViewport ? 48 : 70);
      this.rootId = options.rootId || '19';
    }

    computeLayout(rawNodes, collapsedNodes = new Set(), graphUnions = [], expandedInLawSpouses = new Set()) {
      if (!rawNodes || rawNodes.length === 0) {
        return { nodes: [], unions: [], links: [], bounds: { minX: 0, maxX: 0, minY: 0, maxY: 0, width: 0, height: 0 } };
      }

      // Progressive Disclosure: filter out extended in-law branch nodes (spouse's parents & siblings)
      // unless their connecting spouse's ID is in expandedInLawSpouses.
      const expandedSpousesStr = new Set(Array.from(expandedInLawSpouses || []).map(String));
      const activeNodes = rawNodes.filter(n => {
        const isInLaw = Boolean(n.is_inlaw_branch || (n.raw && n.raw.is_inlaw_branch));
        if (!isInLaw) return true;
        const spouseId = String(n.inlaw_spouse_id || (n.raw && n.raw.inlaw_spouse_id) || '');
        return spouseId && expandedSpousesStr.has(spouseId);
      });

      // Index and defensively normalize raw node data
      const nodeMap = new Map();
      activeNodes.forEach(n => {
        const id = String(n.id);
        // A person is never their own partner (single-parent unions are stored as p1 == p2) and a partner link is listed once.
        const pids = Array.from(new Set((n.pids || []).map(String))).filter(pid => pid !== id);
        const fid = n.fid !== undefined && n.fid !== null && n.fid !== '' ? String(n.fid) : null;
        const mid = n.mid !== undefined && n.mid !== null && n.mid !== '' ? String(n.mid) : null;
        
        // Name split helper with sentence/capital-first formatting
        const cleanFullName = formatPersonName(n.name || ((n.first_name || '') + ' ' + (n.last_name || '')).trim() || 'Relative');
        let nameL1 = n.nameL1 ? formatPersonName(n.nameL1) : cleanFullName;
        let nameL2 = n.nameL2 ? formatPersonName(n.nameL2) : '';
        if ((!n.nameL1 || !n.nameL2) && cleanFullName.length > 15 && cleanFullName.indexOf(' ') !== -1) {
          const parts = cleanFullName.trim().split(/\s+/);
          let bestIdx = 1, bestDiff = Infinity;
          for (let i = 1; i < parts.length; i++) {
            const a = parts.slice(0, i).join(' ').length;
            const b = parts.slice(i).join(' ').length;
            const diff = Math.abs(a - b);
            if (diff < bestDiff) { bestDiff = diff; bestIdx = i; }
          }
          nameL1 = parts.slice(0, bestIdx).join(' ');
          nameL2 = parts.slice(bestIdx).join(' ');
        }

        nodeMap.set(id, {
          ...n,
          id,
          fid,
          mid,
          pids,
          nameL1,
          nameL2,
          children: [],
          partners: pids,
          gen: (typeof n.generation_level !== 'undefined' && Number.isFinite(Number(n.generation_level))) ? Number(n.generation_level) : 0,
          x: 0,
          y: 0,
          width: this.nodeWidth,
          height: this.nodeHeight,
          descendantCount: 0
        });
      });

      // Populate children lists (deduplicated)
      nodeMap.forEach(node => {
        if (node.fid && nodeMap.has(node.fid)) {
          const fNode = nodeMap.get(node.fid);
          if (!fNode.children.includes(node.id)) fNode.children.push(node.id);
        }
        if (node.mid && nodeMap.has(node.mid)) {
          const mNode = nodeMap.get(node.mid);
          if (!mNode.children.includes(node.id)) mNode.children.push(node.id);
        }
      });

      // Calculate total descendant count for each node (only direct/adopted children via fid/mid, cycle-safe)
      const calcDescendants = (nodeId, visited = new Set()) => {
        if (visited.has(nodeId)) return 0;
        visited.add(nodeId);
        const node = nodeMap.get(nodeId);
        if (!node) return 0;
        let count = 0;
        node.children.forEach(cid => {
          if (visited.has(cid)) return;
          count += 1 + calcDescendants(cid, visited);
        });
        return count;
      };
      nodeMap.forEach(node => {
        node.descendantCount = calcDescendants(node.id);
      });

      // Compute Generation Levels (Topological stabilization with cycle guard)
      let changed = true;
      let iterations = 0;
      while (changed && iterations < 35) {
        changed = false;
        iterations++;
        nodeMap.forEach(node => {
          let parentMaxGen = -Infinity;
          if (node.fid && nodeMap.has(node.fid)) parentMaxGen = Math.max(parentMaxGen, nodeMap.get(node.fid).gen);
          if (node.mid && nodeMap.has(node.mid)) parentMaxGen = Math.max(parentMaxGen, nodeMap.get(node.mid).gen);

          if (parentMaxGen !== -Infinity) {
            const targetGen = parentMaxGen + 1;
            const hasDeeperPartner = Array.from(node.partners).some(pid => nodeMap.has(pid) && nodeMap.get(pid).gen > targetGen);
            if (node.gen < targetGen || (node.gen > targetGen && !hasDeeperPartner)) {
              node.gen = targetGen;
              changed = true;
            }
          }

          // Synchronize spouses to same generation
          node.partners.forEach(pid => {
            if (nodeMap.has(pid)) {
              const partner = nodeMap.get(pid);
              if (partner.gen !== node.gen) {
                const maxGen = Math.max(partner.gen, node.gen);
                if (node.gen !== maxGen) { node.gen = maxGen; changed = true; }
                if (partner.gen !== maxGen) { partner.gen = maxGen; changed = true; }
              }
            }
          });
        });
      }

      // Normalize min generation to 0
      let minGen = Infinity, maxGen = -Infinity;
      nodeMap.forEach(n => {
        if (n.gen < minGen) minGen = n.gen;
        if (n.gen > maxGen) maxGen = n.gen;
      });
      if (minGen !== Infinity && minGen !== 0) {
        nodeMap.forEach(n => n.gen -= minGen);
        maxGen -= minGen;
      }

      // Multi-union households (half-siblings, former partners): explicit union graph layout
      if (this._hasMultiUnion(graphUnions)) {
        const multiUnions = this._layoutMultiUnion(nodeMap, collapsedNodes, graphUnions);
        return this._finalizeLayout(nodeMap, multiUnions, collapsedNodes);
      }

      // Build Family Unions (Couples & Single Parents)
      const unions = [];
      const processedPartners = new Set();
      const rootId = String(this.rootId || '19');

      const orderSiblingsCentered = (siblings, focusId) => {
        const sStr = siblings.map(String);
        const idx = sStr.indexOf(String(focusId));
        if (idx === -1) return siblings;
        const others = siblings.filter(id => String(id) !== String(focusId));
        const left = [];
        const right = [];
        others.forEach((id, i) => {
          if (i % 2 === 0) left.unshift(id);
          else right.push(id);
        });
        return [...left, focusId, ...right];
      };

      nodeMap.forEach(node => {
        if (node.partners.length > 0) {
          node.partners.forEach(pid => {
            const pairKey = [node.id, pid].sort().join('_');
            if (!processedPartners.has(pairKey) && nodeMap.has(pid)) {
              processedPartners.add(pairKey);
              const partner = nodeMap.get(pid);
              const rawSharedChildren = Array.from(new Set([
                ...node.children.filter(cid => partner.children.includes(cid)),
                ...node.children.filter(cid => {
                  const c = nodeMap.get(cid);
                  return c && (c.fid === partner.id || c.mid === partner.id || partner.partners.length <= 1);
                }),
                ...partner.children.filter(cid => {
                  const c = nodeMap.get(cid);
                  return c && (c.fid === node.id || c.mid === node.id || node.partners.length <= 1);
                })
              ]));
              const sharedChildren = orderSiblingsCentered(rawSharedChildren, rootId);
              unions.push({
                id: `u_${node.id}_${pid}`,
                partner1: node.gender === 'female' ? partner : node,
                partner2: node.gender === 'female' ? node : partner,
                children: sharedChildren,
                gen: Math.min(node.gen, partner.gen)
              });
            }
          });
        }
      });

      // Collect single parent unions
      nodeMap.forEach(node => {
        const hasUnionWithAllChildren = node.children.every(cid => {
          return unions.some(u => (u.partner1.id === node.id || (u.partner2 && u.partner2.id === node.id)) && u.children.includes(cid));
        });
        if (!hasUnionWithAllChildren && node.children.length > 0) {
          const unassignedChildren = node.children.filter(cid => {
            return !unions.some(u => (u.partner1.id === node.id || (u.partner2 && u.partner2.id === node.id)) && u.children.includes(cid));
          });
          if (unassignedChildren.length > 0) {
            unions.push({
              id: `u_single_${node.id}`,
              partner1: node,
              partner2: null,
              children: orderSiblingsCentered(unassignedChildren, rootId),
              gen: node.gen
            });
          }
        }
      });

      // A person can sit in several unions (a single-parent one plus a couple one). Their row slot must be
      // sized and docked by the couple union, otherwise the partner is never placed beside them.
      const unionOf = (id) => {
        const mine = unions.filter(u => u.partner1.id === id || (u.partner2 && u.partner2.id === id));
        return mine.find(u => u.partner2) || mine[0];
      };

      // Recursive Subtree Layout & Collision Avoidance
      const placedNodes = new Set();
      const maxXByGen = new Map();
      const getMaxX = (gen) => maxXByGen.get(gen) || 0;
      const setMaxX = (gen, x) => maxXByGen.set(gen, Math.max(getMaxX(gen), x));

      unions.sort((a, b) => a.gen - b.gen);

      const layoutSubtree = (union, startX = null, focusChildId = null) => {
        const gen = union.gen;
        const y = this.topMargin + gen * (this.nodeHeight + this.genGap);

        // Immutability Guard: preserve existing X coordinate if partner is already placed
        let p1X;
        if (placedNodes.has(union.partner1.id) && startX === null) {
          p1X = union.partner1.x;
        } else {
          p1X = startX !== null ? startX : (getMaxX(gen) > 0 ? getMaxX(gen) + this.subtreeMargin : 60);
          if (p1X < getMaxX(gen) + this.subtreeMargin && startX === null) {
            p1X = getMaxX(gen) + this.subtreeMargin;
          }
        }

        let rightEdge = p1X + this.nodeWidth;

        // Inseparable Couple Invariant:
        // If layoutSubtree was called for a child who is partner2, dock them at startX and dock partner1 directly adjacent
        const isChildPartner2 = (startX !== null && union.partner2 && (
          (focusChildId && String(union.partner2.id) === String(focusChildId)) ||
          union.partner2.x === startX ||
          placedNodes.has(union.partner2.id)
        ));

        if (isChildPartner2) {
          union.partner2.x = p1X;
          union.partner2.y = y;
          placedNodes.add(union.partner2.id);
          union.partner1.x = p1X + this.nodeWidth + this.partnerGap;
          union.partner1.y = y;
          placedNodes.add(union.partner1.id);
          rightEdge = union.partner1.x + this.nodeWidth;
        } else {
          union.partner1.x = p1X;
          union.partner1.y = y;
          placedNodes.add(union.partner1.id);

          if (union.partner2) {
            union.partner2.x = p1X + this.nodeWidth + this.partnerGap;
            union.partner2.y = y;
            placedNodes.add(union.partner2.id);
            rightEdge = union.partner2.x + this.nodeWidth;
          }
        }

        setMaxX(gen, rightEdge);

        const unionCenter = union.partner2 
          ? (union.partner1.x + union.partner2.x + this.nodeWidth) / 2
          : (union.partner1.x + this.nodeWidth / 2);

        union.midX = unionCenter;
        union.midY = y + this.nodeHeight;

        // Check branch collapse state
        const isCollapsed = collapsedNodes.has(union.partner1.id) || (union.partner2 && collapsedNodes.has(union.partner2.id));

        if (!isCollapsed && union.children.length > 0) {
          const childGen = gen + 1;
          const childY = this.topMargin + childGen * (this.nodeHeight + this.genGap);
          const childObjs = union.children.map(cid => nodeMap.get(cid)).filter(Boolean);

          const childWidths = [];
          childObjs.forEach(child => {
            const childUnion = unionOf(child.id);
            if (childUnion && childUnion.partner2) {
              childWidths.push(this.nodeWidth * 2 + this.partnerGap);
            } else {
              childWidths.push(this.nodeWidth);
            }
          });

          const totalChildrenWidth = childWidths.reduce((a, b) => a + b, 0) + (childObjs.length - 1) * this.siblingGap;
          let childrenStartX = unionCenter - totalChildrenWidth / 2;

          if (childrenStartX < getMaxX(childGen) + this.subtreeMargin) {
            const shift = (getMaxX(childGen) + this.subtreeMargin) - childrenStartX;
            childrenStartX += shift;
            union.partner1.x += shift;
            if (union.partner2) union.partner2.x += shift;
            union.midX += shift;
            const maxPartnerX = Math.max(union.partner1.x, union.partner2 ? union.partner2.x : -Infinity);
            setMaxX(gen, maxPartnerX + this.nodeWidth);
          }

          let currentChildX = childrenStartX;
          childObjs.forEach((child) => {
            if (placedNodes.has(child.id)) {
              return;
            }
            child.x = currentChildX;
            child.y = childY;
            placedNodes.add(child.id);

            const childUnion = unionOf(child.id);
            if (childUnion) {
              layoutSubtree(childUnion, currentChildX, child.id);
              currentChildX = getMaxX(childGen) + this.siblingGap;
            } else {
              currentChildX += this.nodeWidth + this.siblingGap;
              setMaxX(childGen, child.x + this.nodeWidth);
            }
          });
        }
      };

      // Place root unions
      unions.forEach(union => {
        // Immutability Guard: If partner1 is already placed within another subtree, do not re-position as a root union
        if (placedNodes.has(union.partner1.id) && (!union.partner2 || placedNodes.has(union.partner2.id))) {
          if (union.children.length > 0 && union.children.some(cid => !placedNodes.has(cid))) {
            layoutSubtree(union, union.partner1.x);
          }
          return;
        }

        const p1HasParents = (union.partner1.fid && nodeMap.has(union.partner1.fid)) || (union.partner1.mid && nodeMap.has(union.partner1.mid));
        const p2HasParents = union.partner2 ? ((union.partner2.fid && nodeMap.has(union.partner2.fid)) || (union.partner2.mid && nodeMap.has(union.partner2.mid))) : false;

        if (!p1HasParents && !p2HasParents) {
          layoutSubtree(union);
        }
      });

      // Place remaining unconnected nodes defensively
      nodeMap.forEach(node => {
        if (!placedNodes.has(node.id)) {
          const gen = node.gen;
          const x = getMaxX(gen) > 0 ? getMaxX(gen) + this.subtreeMargin : 60;
          const y = this.topMargin + gen * (this.nodeHeight + this.genGap);
          node.x = x;
          node.y = y;
          setMaxX(gen, x + this.nodeWidth);
          placedNodes.add(node.id);
        }
      });

      // Branch styles (half / step) also apply on the classic single-union layout
      if (Array.isArray(graphUnions) && graphUnions.length) {
        const kindMap = {};
        graphUnions.forEach(gu => Object.assign(kindMap, gu && gu.kinds ? gu.kinds : {}));
        unions.forEach(u => { u.kinds = kindMap; });
      }
      return this._finalizeLayout(nodeMap, unions, collapsedNodes);
    }

    // Layout invariant, whichever layout path produced the coordinates: the two partners of a couple
    // sit side by side on the same row. A partner the placement logic could not dock (e.g. added after
    // the tree was built, or hanging off a second union) is moved beside their partner, and the
    // nodes to the right of that slot - with their descendants - make room. Returns the repair count.
    _enforcePartnerAdjacency(nodeMap, unions) {
      const W = this.nodeWidth;
      const step = W + this.partnerGap;
      const rowOf = (n) => Array.from(nodeMap.values()).filter(o => Math.abs(o.y - n.y) < 1);
      const hasParent = (n) => !!((n.fid && nodeMap.has(n.fid)) || (n.mid && nodeMap.has(n.mid)));
      const descendants = (id, into, skip) => {
        const node = nodeMap.get(id);
        if (!node) return;
        node.children.forEach(cid => {
          if (into.has(cid) || (skip && skip.has(cid))) return;
          into.add(cid);
          descendants(cid, into, skip);
        });
      };
      const directAdj = (u) => {
        const a = u.partner1, b = u.partner2;
        if (!a || !b || a.id === b.id) return true;
        const gap = Math.abs(a.x - b.x);
        return Math.abs(a.y - b.y) <= 1 && gap >= W - 1 && gap <= step + 1;
      };
      // In a multi-partner chain (e.g. [EASKIT's mother, Oluyomi, Iyabo, Biliki]), a second former/additional
      // partner sits beside the current spouse on the same row. They are connected to the shared parent via
      // adjacent unions on that row and must NOT be treated as a detached/stranded partner!
      const isChainConnected = (a, b) => {
        if (Math.abs(a.y - b.y) > 1) return false;
        const visited = new Set([a.id]);
        const queue = [a.id];
        while (queue.length > 0) {
          const curr = queue.shift();
          if (curr === b.id) return true;
          for (const o of unions) {
            if (!o.partner1 || !o.partner2 || !directAdj(o)) continue;
            const p1 = o.partner1.id, p2 = o.partner2.id;
            if (p1 === curr && !visited.has(p2)) { visited.add(p2); queue.push(p2); }
            else if (p2 === curr && !visited.has(p1)) { visited.add(p1); queue.push(p1); }
          }
        }
        return false;
      };
      const broken = (u) => {
        const a = u.partner1, b = u.partner2;
        if (!a || !b || a.id === b.id) return false;
        if (directAdj(u)) return false;
        if (isChainConnected(a, b)) return false;
        return true;
      };

      let repairs = 0;
      for (let pass = 0; pass < 8; pass++) {
        const bad = unions.filter(broken);
        if (bad.length === 0) break;
        bad.forEach(u => {
          if (!broken(u)) return;
          let anchor = u.partner1, mover = u.partner2;
          const score = (n) => (hasParent(n) ? 2 : 0) + (n.x < (n === u.partner1 ? u.partner2 : u.partner1).x ? 1 : 0);
          if (score(mover) > score(anchor)) [anchor, mover] = [mover, anchor];

          // Slot: just right of the anchor's already-docked partner chain
          const chain = new Set([anchor.id]);
          let grew = true;
          while (grew) {
            grew = false;
            unions.forEach(o => {
              if (!o.partner1 || !o.partner2 || broken(o)) return;
              const inA = chain.has(o.partner1.id), inB = chain.has(o.partner2.id);
              if (inA !== inB) { chain.add(inA ? o.partner2.id : o.partner1.id); grew = true; }
            });
          }
          chain.delete(mover.id);
          const chainRight = Math.max(...Array.from(chain).map(id => nodeMap.get(id).x));
          const slotX = chainRight + step;

          // The mover keeps their own children (not shared with the anchor) with them
          const moverSet = new Set([mover.id]);
          descendants(mover.id, moverSet, new Set(anchor.children));
          const delta = slotX - mover.x;
          moverSet.forEach(id => { nodeMap.get(id).x += delta; });
          mover.y = anchor.y;

          // Make room: everything to the right of the slot on this row moves over, subtrees included
          const crowded = rowOf(anchor).some(o => o.id !== mover.id && !moverSet.has(o.id) && Math.abs(o.x - slotX) < step - 1);
          if (crowded) {
            const push = new Set();
            rowOf(anchor).forEach(o => {
              if (o.id !== mover.id && !moverSet.has(o.id) && !chain.has(o.id) && o.x >= slotX - 1) push.add(o.id);
            });
            Array.from(push).forEach(id => descendants(id, push, moverSet));
            push.forEach(id => { nodeMap.get(id).x += step; });
          }
          repairs++;
        });
      }

      if (repairs > 0) {
        unions.forEach(u => {
          if (!u.partner1) return;
          u.midY = u.partner1.y + this.nodeHeight;
          if (u.partner2 && u.partner2.id !== u.partner1.id) {
            const isNonAdj = Math.abs(u.partner1.x - u.partner2.x) > step + 2;
            if (isNonAdj) {
              // Anchor non-adjacent multi-union drop point to the outer partner so it never lands on an intervening spouse
              const p1Count = unions.filter(o => o.partner2 && (o.partner1.id === u.partner1.id || o.partner2.id === u.partner1.id)).length;
              const p2Count = unions.filter(o => o.partner2 && (o.partner1.id === u.partner2.id || o.partner2.id === u.partner2.id)).length;
              const outerP = p1Count <= p2Count ? u.partner1 : u.partner2;
              u.midX = outerP.x + W / 2;
            } else {
              u.midX = (Math.min(u.partner1.x, u.partner2.x) + Math.max(u.partner1.x, u.partner2.x) + W) / 2;
            }
          } else {
            u.midX = u.partner1.x + W / 2;
          }
        });
        if (typeof console !== 'undefined') console.warn('[KinshipTree] re-docked ' + repairs + ' detached partner(s) beside their spouse');
      }
      return repairs;
    }

    _finalizeLayout(nodeMap, unions, collapsedNodes) {
      this._enforcePartnerAdjacency(nodeMap, unions);
      // 5. Construct Smooth SVG Connector Paths
      const links = [];

      // Partner marriage links
      let nonAdjacentIdx = 0;
      unions.forEach(u => {
        if (u.partner1 && u.partner2) {
          const leftP = u.partner1.x < u.partner2.x ? u.partner1 : u.partner2;
          const rightP = u.partner1.x < u.partner2.x ? u.partner2 : u.partner1;
          const x1 = leftP.x + this.nodeWidth;
          const x2 = rightP.x;
          const y = leftP.y + this.nodeHeight / 2;
          const p1 = u.partner1;
          const p2 = u.partner2;
          const isGhostUnion = !!(p1.is_placeholder || p2.is_placeholder);
          const explicitType = typeof u.union_type === 'string' && u.numericId !== undefined;
          const isFormerUnion = (p1.is_current === 0 || p2.is_current === 0 || u.is_current === 0) && !isGhostUnion;
          const isDivorced = explicitType
            ? ((['divorced', 'separated', 'annulled'].includes(u.union_type) || isFormerUnion) && !isGhostUnion)
            : (p1.divorced && p1.divorced.includes(p2.id))
            || (p2.divorced && p2.divorced.includes(p1.id))
            || (p1.union_type === 'divorced' || p2.union_type === 'divorced' || u.union_type === 'divorced')
            || (String(p1.title || '').toLowerCase().includes('former') || String(p2.title || '').toLowerCase().includes('former'))
            || (String(p1.title || '').toLowerCase().includes('divorced') || String(p2.title || '').toLowerCase().includes('divorced'))
            || isFormerUnion;

          const isNonAdjacent = Math.abs(p1.x - p2.x) > (this.nodeWidth + this.partnerGap + 2);
          if (isNonAdjacent) {
            // Non-adjacent multi-union (e.g. Oluyomi at idx 1, Iyabo at idx 2, Biliki at idx 3):
            // Never slice horizontally through the intervening spouse card! Instead, route a clean
            // stepped co-parent bridge beneath the cards from the shared parent to the outer partner.
            const archOffset = 14 + (nonAdjacentIdx++ % 3) * 8;
            const bottomY = leftP.y + this.nodeHeight;
            const archY = bottomY + archOffset;
            const leftCenterX = leftP.x + this.nodeWidth / 2;
            const rightCenterX = rightP.x + this.nodeWidth / 2;
            const outerP = u.outerPartner || rightP;
            const junctionX = outerP.x + this.nodeWidth / 2;

            const curveDepth = archY + 14;
            const curveMidY = bottomY + 0.75 * (curveDepth - bottomY);
            u.midX = junctionX;
            u.midY = curveMidY;

            links.push({
              type: 'partner',
              id: `link_partner_${u.partner1.id}_${u.partner2.id}`,
              d: `M ${leftCenterX} ${bottomY} C ${leftCenterX} ${curveDepth}, ${rightCenterX} ${curveDepth}, ${rightCenterX} ${bottomY}`,
              midX: junctionX,
              midY: curveMidY,
              from: u.partner1.id,
              to: u.partner2.id,
              isDivorced: !!isDivorced,
              isGhost: explicitType && isGhostUnion,
              isNonAdjacent: true,
              unionType: explicitType ? u.union_type : (isDivorced ? 'divorced' : 'married')
            });
          } else {
            links.push({
              type: 'partner',
              id: `link_partner_${u.partner1.id}_${u.partner2.id}`,
              d: `M ${x1} ${y} L ${x2} ${y}`,
              midX: (x1 + x2) / 2,
              midY: y,
              from: u.partner1.id,
              to: u.partner2.id,
              isDivorced: !!isDivorced,
              isGhost: explicitType && isGhostUnion,
              isNonAdjacent: false,
              unionType: explicitType ? u.union_type : (isDivorced ? 'divorced' : 'married')
            });
          }
        }

        // Parent-to-children links (organic cubic Bézier curves for all children)
        const isCollapsed = collapsedNodes.has(u.partner1.id) || (u.partner2 && collapsedNodes.has(u.partner2.id));
        if (!isCollapsed && u.children.length > 0) {
          const uX = u.midX;
          const uY = u.midY;
          const childNodes = u.children.map(cid => nodeMap.get(cid)).filter(Boolean);
          const p2Id = u.partner2 ? u.partner2.id : '';
          const isNonAdjLink = u.partner1 && u.partner2 && Math.abs(u.partner1.x - u.partner2.x) > (this.nodeWidth + this.partnerGap + 2);

          // For adjacent couples, draw a vertical drop-stem from the marriage ring (y + H/2)
          // down to the child-branch junction (uY = y + H) so curves never appear to float
          // out of a single parent's corner.
          if (u.partner1 && u.partner2 && !isNonAdjLink && childNodes.length > 0) {
            const ringBottomY = u.partner1.y + this.nodeHeight / 2 + 8;
            if (uY > ringBottomY + 2) {
              const anyBio = childNodes.some(c => Boolean(c.is_biological_kin || (c.raw && c.raw.is_biological_kin)));
              links.push({
                type: 'parent_child_stem',
                id: `link_stem_${u.id}`,
                d: `M ${uX} ${ringBottomY} L ${uX} ${uY}`,
                x1: uX,
                y1: ringBottomY,
                x2: uX,
                y2: uY,
                from: u.partner1.id,
                from2: p2Id,
                parentGen: u.partner1.gen,
                childGen: u.partner1.gen,
                isBioLink: anyBio
              });
            }
          }

          childNodes.forEach(c => {
            const cX = c.x + this.nodeWidth / 2;
            const cY = c.y;
            const spanY = cY - uY;
            const ctrlY1 = uY + spanY * 0.48;
            const ctrlY2 = uY + spanY * 0.52;
            const isBioLink = Boolean(c.is_biological_kin || (c.raw && c.raw.is_biological_kin));
            const childDnaPct = (typeof c.shared_dna_pct === 'number')
              ? c.shared_dna_pct
              : (c.raw && typeof c.raw.shared_dna_pct === 'number' ? c.raw.shared_dna_pct : null);
            const childDnaFormatted = String(c.shared_dna_formatted || (c.raw && c.raw.shared_dna_formatted) || '');

            links.push({
              type: 'parent_child',
              id: `link_c_${u.id}_${c.id}`,
              d: `M ${uX} ${uY} C ${uX} ${ctrlY1}, ${cX} ${ctrlY2}, ${cX} ${cY}`,
              x1: uX,
              y1: uY,
              x2: cX,
              y2: cY,
              midX: (uX + cX) / 2,
              midY: uY + spanY * 0.5,
              from: u.partner1.id,
              from2: p2Id,
              to: c.id,
              parentGen: u.partner1.gen,
              childGen: c.gen,
              kind: (u.kinds && u.kinds[c.id]) || '',
              isBioLink,
              childDnaPct,
              childDnaFormatted
            });
          });
        }
      });

      // Total Bounding Box
      let minX = Infinity, maxX = -Infinity, minY = Infinity, maxY = -Infinity;
      nodeMap.forEach(n => {
        minX = Math.min(minX, n.x);
        maxX = Math.max(maxX, n.x + n.width);
        minY = Math.min(minY, n.y);
        maxY = Math.max(maxY, n.y + n.height);
      });

      return {
        nodes: Array.from(nodeMap.values()),
        unions,
        links,
        nodeMap,
        bounds: {
          minX: minX === Infinity ? 0 : minX,
          maxX: maxX === -Infinity ? 0 : maxX,
          minY: minY === Infinity ? 0 : minY,
          maxY: maxY === -Infinity ? 0 : maxY,
          width: maxX - minX,
          height: maxY - minY
        }
      };
    }

    // ---------------------------------------------------------------------
    // Multi-union layout (half-siblings, former partners, remarriage).
    // Driven by the explicit union graph instead of fid/mid heuristics:
    //   graphUnions = [{ id, p1, p2, union_type, is_current, children: [ids] }]
    // A person with several partners becomes a horizontal chain
    // [former ... person ... current ...]; each union's children hang in a
    // group laid out in chain order so half-siblings sit under the shared parent.
    // ---------------------------------------------------------------------
    _hasMultiUnion(graphUnions) {
      if (!Array.isArray(graphUnions) || graphUnions.length < 2) return false;
      const count = new Map();
      for (const gu of graphUnions) {
        if (!gu || gu.p1 === undefined || gu.p2 === undefined || String(gu.p1) === String(gu.p2)) continue;
        for (const id of [String(gu.p1), String(gu.p2)]) {
          count.set(id, (count.get(id) || 0) + 1);
          if (count.get(id) > 1) return true;
        }
      }
      return false;
    }

    _layoutMultiUnion(nodeMap, collapsedNodes, graphUnions) {
      const W = this.nodeWidth;
      const H = this.nodeHeight;
      const rowY = (gen) => this.topMargin + gen * (H + this.genGap);

      const unions = [];
      const personUnions = new Map();
      const childOwner = new Map();
      const push = (map, key, val) => { if (!map.has(key)) map.set(key, []); map.get(key).push(val); };

      graphUnions.forEach(gu => {
        const p1 = nodeMap.get(String(gu.p1));
        const p2 = nodeMap.get(String(gu.p2));
        if (!p1) return;
        const single = !p2 || p2.id === p1.id;
        const u = {
          id: `u_${gu.id}`,
          partner1: p1,
          partner2: single ? null : p2,
          children: [],
          gen: single ? p1.gen : Math.min(p1.gen, p2.gen),
          union_type: String(gu.union_type || 'married'),
          is_current: Number(gu.is_current) === 1 ? 1 : 0,
          numericId: Number(gu.id) || 0,
          kinds: gu.kinds || {},
          busOffset: 0
        };
        (gu.children || []).map(String).forEach(cid => {
          if (nodeMap.has(cid) && !childOwner.has(cid) && cid !== p1.id && (!p2 || cid !== p2.id)) {
            childOwner.set(cid, u);
            u.children.push(cid);
          }
        });
        unions.push(u);
        push(personUnions, p1.id, u);
        if (u.partner2) push(personUnions, u.partner2.id, u);
      });

      const rootId = String(this.rootId || '');
      const orderCentered = (kids) => {
        const idx = kids.indexOf(rootId);
        if (idx === -1) return kids;
        const others = kids.filter(k => k !== rootId);
        const left = [], right = [];
        others.forEach((k, i) => (i % 2 === 0 ? left.unshift(k) : right.push(k)));
        return [...left, rootId, ...right];
      };
      unions.forEach(u => { u.children = orderCentered(u.children); });

      const coupleUnions = (id) => (personUnions.get(id) || []).filter(u => u.partner2);
      const sortUnions = (arr) => arr.slice().sort((a, b) => (b.is_current - a.is_current) || (a.numericId - b.numericId));
      const claimed = new Set();

      // Horizontal chain for a pivot person: [former..., pivot, current, ...further partners]
      const chainFor = (pivotId) => {
        const left = [];
        const right = [];
        const seen = new Set([pivotId]);
        const extend = (id, dir) => {
          for (const u of sortUnions(coupleUnions(id))) {
            const other = u.partner1.id === id ? u.partner2 : u.partner1;
            if (seen.has(other.id) || claimed.has(other.id)) continue;
            seen.add(other.id);
            (dir > 0 ? right : left).push(other.id);
            extend(other.id, dir);
          }
        };
        const us = sortUnions(coupleUnions(pivotId));
        const hasCurrent = us.some(u => u.is_current === 1);
        let formerIdx = 0;
        us.forEach(u => {
          const other = u.partner1.id === pivotId ? u.partner2 : u.partner1;
          if (seen.has(other.id) || claimed.has(other.id)) return;
          let dir;
          if (u.is_current === 1) dir = 1;
          else if (hasCurrent) dir = (formerIdx++ % 2 === 0) ? -1 : 1;
          else dir = (formerIdx++ % 2 === 0) ? 1 : -1;
          seen.add(other.id);
          (dir > 0 ? right : left).push(other.id);
          extend(other.id, dir);
        });
        return [...left.reverse(), pivotId, ...right];
      };

      const memo = new Map();
      const measure = (pivotId) => {
        if (memo.has(pivotId)) return memo.get(pivotId);
        const chain = chainFor(pivotId);
        chain.forEach(id => claimed.add(id));
        const idxOf = new Map(chain.map((id, i) => [id, i]));
        const chainWidth = chain.length * W + (chain.length - 1) * this.partnerGap;
        const pivotIdx = idxOf.get(pivotId) ?? 0;

        const collapsed = chain.some(id => collapsedNodes.has(id));
        const groupDefs = [];
        const chainUnions = new Set();
        chain.forEach(id => (personUnions.get(id) || []).forEach(u => chainUnions.add(u)));
        chainUnions.forEach(u => {
          const i1 = idxOf.get(u.partner1.id);
          const i2 = u.partner2 ? idxOf.get(u.partner2.id) : undefined;
          if (i1 === undefined && i2 === undefined) return;
          let key;
          if (i1 !== undefined && i2 !== undefined) {
            if (Math.abs(i1 - i2) > 1) {
              // Non-adjacent multi-union in chain (e.g. Oluyomi at idx 1, Biliki at idx 3 with Iyabo at idx 2):
              // sort by the outer partner's chain index so half-siblings sit beneath their own mother/father!
              key = Math.abs(i1 - pivotIdx) >= Math.abs(i2 - pivotIdx) ? i1 : i2;
            } else {
              key = (i1 + i2) / 2;
            }
          } else {
            key = i1 !== undefined ? i1 : i2;
          }
          groupDefs.push({ union: u, key });
        });
        groupDefs.sort((a, b) => a.key - b.key || a.union.numericId - b.union.numericId);

        const info = { pivotId, chain, chainWidth, groups: [], width: chainWidth, T: 0 };
        memo.set(pivotId, info);

        groupDefs.forEach((gd, gi) => {
          gd.union.busOffset = ((gi % 3) - 1) * 14;
          if (collapsed) { info.groups.push({ union: gd.union, kids: [], width: 0 }); return; }
          const kids = [];
          gd.union.children.forEach(cid => {
            if (claimed.has(cid)) return;
            const sub = measure(cid);
            kids.push({ id: cid, info: sub });
          });
          const gw = kids.reduce((a, k) => a + k.info.width, 0) + Math.max(0, kids.length - 1) * this.siblingGap;
          info.groups.push({ union: gd.union, kids, width: gw });
        });
        const nonEmpty = info.groups.filter(g => g.kids.length > 0);
        info.T = nonEmpty.reduce((a, g) => a + g.width, 0) + Math.max(0, nonEmpty.length - 1) * this.siblingGap * 1.5;
        info.width = Math.max(chainWidth, info.T);
        return info;
      };

      const placed = new Set();
      const place = (info, leftX) => {
        const x0 = leftX + (info.width - info.chainWidth) / 2;
        info.chain.forEach((id, i) => {
          const n = nodeMap.get(id);
          n.x = x0 + i * (W + this.partnerGap);
          n.y = rowY(n.gen);
          placed.add(id);
        });
        const nonEmptyGroups = info.groups.filter(g => g.kids.length > 0);
        let cur = leftX + (info.width - info.T) / 2;
        if (nonEmptyGroups.length === 1 && info.T < info.width) {
          const onlyUnion = nonEmptyGroups[0].union;
          if (onlyUnion && onlyUnion.partner1) {
            const uCenterX = onlyUnion.partner2
              ? (Math.min(onlyUnion.partner1.x, onlyUnion.partner2.x) + Math.max(onlyUnion.partner1.x, onlyUnion.partner2.x) + W) / 2
              : onlyUnion.partner1.x + W / 2;
            const desiredCur = uCenterX - info.T / 2;
            cur = Math.max(leftX, Math.min(leftX + info.width - info.T, desiredCur));
          }
        }
        nonEmptyGroups.forEach(g => {
          g.kids.forEach(k => {
            place(k.info, cur);
            cur += k.info.width + this.siblingGap;
          });
          cur += this.siblingGap * 0.5;
        });
        info.groups.forEach(g => {
          const u = g.union;
          const y = rowY(u.partner1.gen);
          u.midY = y + H;
          if (u.partner2) {
            const isNonAdj = Math.abs(u.partner1.x - u.partner2.x) > (W + this.partnerGap + 2);
            if (isNonAdj) {
              const p1Dist = Math.abs(u.partner1.x - (nodeMap.get(info.pivotId)?.x ?? u.partner1.x));
              const p2Dist = Math.abs(u.partner2.x - (nodeMap.get(info.pivotId)?.x ?? u.partner2.x));
              const outerP = p1Dist >= p2Dist ? u.partner1 : u.partner2;
              u.outerPartner = outerP;
              u.midX = outerP.x + W / 2;
            } else {
              u.midX = (Math.min(u.partner1.x, u.partner2.x) + Math.max(u.partner1.x, u.partner2.x) + W) / 2;
            }
          } else {
            u.midX = u.partner1.x + W / 2;
          }
        });
      };

      // Founders: people with no parent union, ancestors first
      const ordered = Array.from(nodeMap.values()).sort((a, b) => (a.gen - b.gen) || (Number(a.id) - Number(b.id)));
      let cursor = 60;
      ordered.forEach(n => {
        if (claimed.has(n.id) || childOwner.has(n.id)) return;
        // Pick the best pivot among the cluster reachable through couple unions
        const members = [];
        const q = [n.id];
        const seenM = new Set([n.id]);
        while (q.length) {
          const id = q.shift();
          members.push(id);
          coupleUnions(id).forEach(u => {
            const o = u.partner1.id === id ? u.partner2.id : u.partner1.id;
            if (!seenM.has(o) && !claimed.has(o) && !childOwner.has(o)) { seenM.add(o); q.push(o); }
          });
        }
        const score = (id) => {
          const us = personUnions.get(id) || [];
          return us.length * 1000 + us.reduce((a, u) => a + u.children.length, 0);
        };
        members.sort((a, b) => (score(b) - score(a)) || (Number(a) - Number(b)));
        const info = measure(members[0]);
        place(info, cursor);
        cursor += info.width + this.subtreeMargin;
      });

      // Defensive: anything still unplaced
      nodeMap.forEach(node => {
        if (!placed.has(node.id)) {
          node.x = cursor;
          node.y = rowY(node.gen);
          cursor += W + this.subtreeMargin;
          placed.add(node.id);
        }
      });

      // Unions left without geometry (no members measured) get a sane midpoint
      unions.forEach(u => {
        if (u.midX === undefined) {
          u.midY = u.partner1.y + H;
          u.midX = u.partner2 ? (u.partner1.x + u.partner2.x + W) / 2 : u.partner1.x + W / 2;
        }
      });
      return unions;
    }

  }

  // =========================================================================
  // 2. KINSHIPTREE MAIN CLASS
  // =========================================================================
  class KinshipTree {
    constructor(container, options = {}) {
      if (!container) throw new Error('[KinshipTree] Container element is required.');
      this.container = typeof container === 'string' ? document.getElementById(container) : container;
      this.options = Object.assign({
        mode: 'dark',
        scaleInitial: 'center', // Smart default: Focus on root user at readable scale!
        rootId: '19',
        pointerGestures: true,
        enableVisualV2: true,
        nodeWidth: typeof window !== 'undefined' && window.innerWidth < 768 ? 165 : 210,
        nodeHeight: typeof window !== 'undefined' && window.innerWidth < 768 ? 180 : 205,
        nodeBinding: {
          field_0: 'nameL1',
          field_1: 'nameL2',
          field_2: 'title',
          img_0: 'img'
        },
        nodes: [],
        unions: []
      }, options);

      this.nodes = Array.isArray(this.options.nodes) ? this.options.nodes : [];
      this.listeners = new Map();
      this.collapsedNodes = new Set();
      this.expandedInLawSpouses = new Set(Array.isArray(this.options.expandedInLawSpouses) ? this.options.expandedInLawSpouses.map(String) : []);
      this.highlightedNodeId = null;
      this.activeLineageTrace = null;

      // Transform viewport state
      this.transform = { x: 0, y: 0, scale: 1 };
      this.isDragging = false;
      this.dragStart = { x: 0, y: 0 };
      this.initialPinchDistance = null;
      this.initialPinchScale = 1;
      this.selectedNodeId = null;
      this.hoveredNodeId = null;
      this.dnaLensActive = false;

      // Phase 1 & 2 state (pointer gestures, semantic zoom, focus mode, ResizeObserver)
      this.activePointers = new Map();
      this.zoomTier = 'mid';
      this.focusedNodeId = null;
      this._inertiaRaf = null;
      this._animateRaf = null;
      this._resizeObserver = null;
      this._resizeRaf = null;
      this._lastContainerSize = null;
      this._suppressNextClickUntil = 0;
      this._lastTap = { time: 0, nodeId: null, x: 0, y: 0 };
      this._visibilityHandler = null;
      this._legacyResizeHandler = null;

      this.layoutEngine = new KinshipLayoutEngine({
        nodeWidth: this.options.nodeWidth,
        nodeHeight: this.options.nodeHeight,
        rootId: this.options.rootId
      });

      this.initDOM();
      this.render();
      this.bindEvents();

      // Initial viewport framing: phones open focused on root lineage; tablets/desktop fit connected family
      const initialMode = this.options.scaleInitial || 'family';
      const isPhoneDefault = typeof window !== 'undefined' && window.innerWidth <= 640;
      if (initialMode === 'fit' || initialMode === 'family') {
        const initialFrame = () => {
          if (isPhoneDefault) {
            this.fitFocusedLineage(this.options.rootId, false);
          } else {
            this.fit('family', null, false);
          }
        };
        setTimeout(initialFrame, 50);
        setTimeout(initialFrame, 180);
      } else {
        setTimeout(() => this.fit('family'), 100);
      }
    }

    on(event, callback) {
      if (!this.listeners.has(event)) this.listeners.set(event, []);
      this.listeners.get(event).push(callback);
      return this;
    }

    emit(event, data) {
      const handlers = this.listeners.get(event) || [];
      handlers.forEach(fn => {
        try { fn(this, data); } catch (err) { console.error('[KinshipTree] Event error:', err); }
      });
    }

    initDOM() {
      this.container.innerHTML = '';
      this.container.style.position = this.container.style.position || 'relative';
      this.container.style.width = '100%';
      this.container.style.height = '100%';
      this.container.style.overflow = 'hidden';
      this.container.style.overscrollBehavior = 'none';

      this.svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
      this.svg.setAttribute('class', this.options.enableVisualV2 !== false ? 'kinship-canvas kinship-v2' : 'kinship-canvas');
      this.svg.style.display = 'block';
      this.svg.style.width = '100%';
      this.svg.style.height = '100%';
      this.svg.style.cursor = 'grab';
      this.svg.style.userSelect = 'none';
      this.svg.style.touchAction = 'none';
      this.svg.style.overscrollBehavior = 'none';

      // SVG Definitions (Filters, Gradients, Glowing Halos, Heritage Pattern)
      const defs = document.createElementNS('http://www.w3.org/2000/svg', 'defs');
      defs.innerHTML = `
        <!-- Subtle Blueprint Dot Grid (kept for fallback compatibility) -->
        <pattern id="kinshipDotGrid" width="36" height="36" patternUnits="userSpaceOnUse">
          <circle cx="2" cy="2" r="1.5" fill="rgba(255,255,255,0.06)"></circle>
        </pattern>

        <!-- Adinkra-Inspired Heritage Geometric Pattern (~4% opacity) -->
        <pattern id="kinshipHeritagePattern" width="64" height="64" patternUnits="userSpaceOnUse">
          <g fill="none" stroke="#f59e0b" stroke-opacity="0.042" stroke-width="1">
            <path d="M32 6 L58 32 L32 58 L6 32 Z"></path>
            <path d="M32 16 L48 32 L32 48 L16 32 Z"></path>
            <circle cx="32" cy="32" r="4"></circle>
            <path d="M0 0 L10 10 M64 0 L54 10 M0 64 L10 54 M64 64 L54 54"></path>
          </g>
        </pattern>

        <filter id="kinshipDropShadow" x="-25%" y="-25%" width="150%" height="150%">
          <feDropShadow dx="0" dy="10" stdDeviation="14" flood-color="#020617" flood-opacity="0.45"></feDropShadow>
        </filter>
        <filter id="kinshipGlow" x="-30%" y="-30%" width="160%" height="160%">
          <feGaussianBlur stdDeviation="8" result="blur"></feGaussianBlur>
          <feComposite in="SourceGraphic" in2="blur" operator="over"></feComposite>
        </filter>

        <!-- Dark Glassmorphic Card Bodies -->
        <filter id="kinshipDeceasedGrayscale">
          <feColorMatrix type="matrix" values="0.33 0.33 0.33 0 0  0.33 0.33 0.33 0 0  0.33 0.33 0.33 0 0  0 0 0 1 0"/>
        </filter>
        <linearGradient id="gradCardDarkDeceased" x1="0%" y1="0%" x2="0%" y2="100%">
          <stop offset="0%" stop-color="#1e293b" stop-opacity="0.95"></stop>
          <stop offset="100%" stop-color="#090d16" stop-opacity="0.98"></stop>
        </linearGradient>
        <linearGradient id="gradTopDeceased" x1="0%" y1="0%" x2="100%" y2="0%">
          <stop offset="0%" stop-color="#475569"></stop>
          <stop offset="50%" stop-color="#94a3b8"></stop>
          <stop offset="100%" stop-color="#475569"></stop>
        </linearGradient>

        <linearGradient id="gradCardDarkMale" x1="0%" y1="0%" x2="0%" y2="100%">
          <stop offset="0%" stop-color="#1e293b" stop-opacity="0.95"></stop>
          <stop offset="100%" stop-color="#0f172a" stop-opacity="0.98"></stop>
        </linearGradient>
        <linearGradient id="gradCardDarkFemale" x1="0%" y1="0%" x2="0%" y2="100%">
          <stop offset="0%" stop-color="#2a1428" stop-opacity="0.95"></stop>
          <stop offset="100%" stop-color="#0f172a" stop-opacity="0.98"></stop>
        </linearGradient>

        <!-- Vibrant Top Header Accents -->
        <linearGradient id="gradTopMale" x1="0%" y1="0%" x2="100%" y2="0%">
          <stop offset="0%" stop-color="#3b82f6"></stop>
          <stop offset="100%" stop-color="#06b6d4"></stop>
        </linearGradient>
        <linearGradient id="gradTopFemale" x1="0%" y1="0%" x2="100%" y2="0%">
          <stop offset="0%" stop-color="#ec4899"></stop>
          <stop offset="100%" stop-color="#f43f5e"></stop>
        </linearGradient>

        <!-- Connectors Gradients -->
        <linearGradient id="gradPartnerLine" x1="0%" y1="0%" x2="100%" y2="0%">
          <stop offset="0%" stop-color="#38bdf8" stop-opacity="0.85"></stop>
          <stop offset="50%" stop-color="#ec4899" stop-opacity="0.95"></stop>
          <stop offset="100%" stop-color="#f43f5e" stop-opacity="0.85"></stop>
        </linearGradient>
        <linearGradient id="gradBusLine" x1="0%" y1="0%" x2="0%" y2="100%">
          <stop offset="0%" stop-color="#60a5fa" stop-opacity="0.9"></stop>
          <stop offset="50%" stop-color="#818cf8" stop-opacity="0.95"></stop>
          <stop offset="100%" stop-color="#a78bfa" stop-opacity="0.9"></stop>
        </linearGradient>
        <linearGradient id="gradBiologicalLine" x1="0%" y1="0%" x2="0%" y2="100%">
          <stop offset="0%" stop-color="#34d399" stop-opacity="0.95"></stop>
          <stop offset="100%" stop-color="#818cf8" stop-opacity="0.95"></stop>
        </linearGradient>

        <!-- Lineage-Role Card Borders -->
        <linearGradient id="gradRootBorder" x1="0%" y1="0%" x2="100%" y2="100%">
          <stop offset="0%" stop-color="#fde68a"></stop>
          <stop offset="50%" stop-color="#f59e0b"></stop>
          <stop offset="100%" stop-color="#fbbf24"></stop>
        </linearGradient>
        <linearGradient id="gradBloodlineBorder" x1="0%" y1="0%" x2="100%" y2="100%">
          <stop offset="0%" stop-color="#34d399" stop-opacity="0.8"></stop>
          <stop offset="50%" stop-color="#60a5fa" stop-opacity="0.75"></stop>
          <stop offset="100%" stop-color="#818cf8" stop-opacity="0.8"></stop>
        </linearGradient>

        <!-- Golden Lineage Active Glow -->
        <linearGradient id="gradGoldenPulse" x1="0%" y1="0%" x2="100%" y2="100%">
          <stop offset="0%" stop-color="#fbbf24"></stop>
          <stop offset="50%" stop-color="#f59e0b"></stop>
          <stop offset="100%" stop-color="#d97706"></stop>
        </linearGradient>
        <style>
          .kinship-viewport { will-change: transform; }
          .kinship-dna-chips, .kinship-role-pill, .kinship-meta-secondary, .kinship-heritage-bg { transition: opacity 0.18s ease; }
          .kinship-name-group { transform-box: fill-box; transform-origin: center; transition: transform 0.2s ease; }
          .kinship-name-group text { paint-order: stroke; stroke: rgba(2, 6, 23, 0.78); stroke-width: 3px; stroke-linejoin: round; }
          .kinship-zoom-very-far .kinship-dna-chips { opacity: 0; pointer-events: none; }
          .kinship-zoom-far .kinship-role-pill,
          .kinship-zoom-far .kinship-dna-pill,
          .kinship-zoom-far .kinship-dna-chips,
          .kinship-zoom-far .kinship-meta-secondary,
          .kinship-zoom-far .kinship-heritage-bg { opacity: 0 !important; pointer-events: none !important; }
          .kinship-zoom-far .kinship-name-group { transform: translateY(-16px) scale(1.24); }
          .kinship-zoom-mid .kinship-dna-chips,
          .kinship-zoom-mid .kinship-meta-secondary { opacity: 0; pointer-events: none; }
          .kinship-zoom-near .kinship-role-pill,
          .kinship-zoom-near .kinship-dna-pill,
          .kinship-zoom-near .kinship-dna-chips,
          .kinship-zoom-near .kinship-meta-secondary { opacity: 1; }
          .kinship-dna-pill { transition: transform 0.15s ease, opacity 0.15s ease; }
          .kinship-dna-halo path { transition: opacity 0.15s ease, filter 0.15s ease; }
          .kinship-node { transition: opacity 0.2s ease, transform 0.14s ease; }
          .kinship-v2 .kinship-node .kinship-card-rect { filter: brightness(calc(0.84 + var(--gen-depth, 0.5) * 0.24)); }
          .kinship-v2 .kinship-node.kinship-is-root .kinship-card-rect,
          .kinship-v2 .kinship-node.kinship-focus-active .kinship-card-rect { filter: brightness(1.08); }
          .kinship-node:active .kinship-card-rect { filter: brightness(1.14); }
          .kinship-card-border { transition: stroke 0.18s ease, stroke-width 0.18s ease, stroke-opacity 0.18s ease; }
          .kinship-node:hover .kinship-card-border { stroke-opacity: 1; stroke-width: 2.5px; }
          .kinship-node:hover .kinship-dna-halo path { filter: brightness(1.16); }
          .kinship-node.kinship-selected .kinship-card-border { stroke: #fbbf24; stroke-width: 2.8px; stroke-opacity: 1; }
          .kinship-link, .kinship-link-aura, .kinship-union-halo { transition: opacity 0.2s ease, stroke-width 0.2s ease, stroke 0.2s ease; }
          .kinship-node.kinship-dimmed { opacity: 0.24 !important; }
          .kinship-link.kinship-dimmed { opacity: 0.16 !important; }
          .kinship-node.kinship-path-active { opacity: 1 !important; }
          .kinship-node.kinship-path-active .kinship-card-border { stroke: #fbbf24 !important; stroke-width: 2.8px !important; }
          .kinship-link.kinship-path-active { opacity: 1 !important; stroke: #fbbf24 !important; stroke-width: 3.6px !important; }
          .kinship-focus-mode .kinship-node:not(.kinship-focus-active) { opacity: 0.18 !important; }
          .kinship-focus-mode .kinship-link:not(.kinship-focus-active),
          .kinship-focus-mode .kinship-link-aura:not(.kinship-focus-active) { opacity: 0.18 !important; }
          .kinship-focus-mode .kinship-union-halo:not(.kinship-focus-active) { opacity: 0.04 !important; }
          .kinship-focus-mode .kinship-node.kinship-focus-active { opacity: 1 !important; }
          .kinship-focus-mode .kinship-link.kinship-focus-active { opacity: 1 !important; }
          @keyframes kinshipLineagePulse { from { stroke-dashoffset: 48; } to { stroke-dashoffset: 0; } }
          .kinship-link-pulse.kinship-pulse-active { stroke-dasharray: 10 14; stroke-width: 3.2px; filter: drop-shadow(0 0 4px rgba(251, 191, 36, 0.85)); animation: kinshipLineagePulse 1.6s linear infinite; opacity: 0.96; }
          .kinship-paused .kinship-link-pulse { animation-play-state: paused !important; opacity: 0 !important; }
          .kinship-zoom-far:not(.kinship-focus-mode) .kinship-link-pulse { animation-play-state: paused !important; opacity: 0 !important; }
          .kinship-dna-lens .kinship-link-partner { opacity: 0.35; }
          .kinship-dna-lens .kinship-link-parent_child:not(.kinship-link-bio) { opacity: 0.22; }
          .kinship-dna-lens .kinship-link-bio { stroke: #10b981; stroke-width: 3.2px; opacity: 1; }
          .kinship-quick-actions { opacity: 0; pointer-events: none; transition: opacity 0.16s ease; }
          .kinship-node.kinship-selected .kinship-quick-actions { opacity: 1; pointer-events: auto; }
          @media (pointer: coarse) {
            .kinship-node.kinship-selected .kinship-quick-actions { opacity: 1; pointer-events: auto; }
          }
          @media (prefers-reduced-motion: reduce) {
            .kinship-node, .kinship-link, .kinship-link-aura, .kinship-union-halo, .kinship-card-border, .kinship-dna-chips, .kinship-role-pill, .kinship-meta-secondary, .kinship-name-group, .kinship-quick-actions { transition: none !important; }
            .kinship-link-pulse { animation: none !important; opacity: 0 !important; }
          }
        </style>
        <g class="kinship-dynamic-defs"></g>
      `;
      this.svg.appendChild(defs);
      this.dynamicDefs = defs.querySelector('.kinship-dynamic-defs');

      // Subtle Adinkra Heritage Background Pattern
      const bgGrid = document.createElementNS('http://www.w3.org/2000/svg', 'rect');
      bgGrid.setAttribute('class', 'kinship-heritage-bg');
      bgGrid.setAttribute('width', '100%');
      bgGrid.setAttribute('height', '100%');
      bgGrid.setAttribute('fill', 'url(#kinshipHeritagePattern)');
      bgGrid.setAttribute('pointer-events', 'none');
      this.svg.appendChild(bgGrid);

      // Viewport container for pan & zoom transforms
      this.viewport = document.createElementNS('http://www.w3.org/2000/svg', 'g');
      this.viewport.setAttribute('class', 'kinship-viewport');
      this.svg.appendChild(this.viewport);

      // Soft Family-Unit Halos Layer (beneath links and cards)
      this.halosLayer = document.createElementNS('http://www.w3.org/2000/svg', 'g');
      this.halosLayer.setAttribute('class', 'kinship-halos-layer');
      this.halosLayer.setAttribute('pointer-events', 'none');
      this.viewport.appendChild(this.halosLayer);

      // Background Layer (Links & Generational Bands)
      this.linksLayer = document.createElementNS('http://www.w3.org/2000/svg', 'g');
      this.linksLayer.setAttribute('class', 'kinship-links-layer');
      this.viewport.appendChild(this.linksLayer);

      // Foreground Layer (Cards & Portals)
      this.nodesLayer = document.createElementNS('http://www.w3.org/2000/svg', 'g');
      this.nodesLayer.setAttribute('class', 'kinship-nodes-layer');
      this.viewport.appendChild(this.nodesLayer);

      this.container.appendChild(this.svg);
    }

    render() {
      this.layout = this.layoutEngine.computeLayout(this.nodes, this.collapsedNodes, this.options.unions || [], this.expandedInLawSpouses);
      this.layoutBounds = this.layout.bounds;

      // Clear dynamic SVG defs and layers cleanly
      if (this.dynamicDefs) this.dynamicDefs.innerHTML = '';
      if (this.halosLayer) this.halosLayer.innerHTML = '';
      this.linksLayer.innerHTML = '';

      // Compute generation depth range for depth lighting (--gen-depth: 0..1)
      let minGen = Infinity;
      let maxGen = -Infinity;
      this.layout.nodes.forEach(n => {
        const g = typeof n.gen === 'number' ? n.gen : 0;
        if (g < minGen) minGen = g;
        if (g > maxGen) maxGen = g;
      });
      if (minGen === Infinity) { minGen = 0; maxGen = 0; }
      const genSpan = Math.max(1, maxGen - minGen);

      // Render Soft Family-Unit Halos beneath links & cards
      if (this.halosLayer && Array.isArray(this.layout.unions) && this.layout.nodeMap) {
        const haloPalettes = [
          { fill: 'rgba(99, 102, 241, 0.085)', stroke: 'rgba(129, 140, 248, 0.22)' },
          { fill: 'rgba(20, 184, 166, 0.08)', stroke: 'rgba(45, 212, 191, 0.20)' },
          { fill: 'rgba(245, 158, 11, 0.08)', stroke: 'rgba(251, 191, 36, 0.20)' },
          { fill: 'rgba(236, 72, 153, 0.075)', stroke: 'rgba(244, 114, 182, 0.18)' }
        ];
        this.layout.unions.forEach((u, uIdx) => {
          const isCollapsed = this.collapsedNodes.has(u.partner1.id) || (u.partner2 && this.collapsedNodes.has(u.partner2.id));
          const members = [u.partner1];
          if (u.partner2 && u.partner2.id !== u.partner1.id) members.push(u.partner2);
          if (!isCollapsed && Array.isArray(u.children)) {
            u.children.forEach(cid => {
              const childNode = this.layout.nodeMap.get(cid);
              if (childNode) members.push(childNode);
            });
          }
          if (members.length < 2) return;

          let minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
          members.forEach(m => {
            minX = Math.min(minX, m.x);
            minY = Math.min(minY, m.y);
            maxX = Math.max(maxX, m.x + (m.width || this.layoutEngine.nodeWidth));
            maxY = Math.max(maxY, m.y + (m.height || this.layoutEngine.nodeHeight));
          });
          if (minX === Infinity) return;

          const pad = 22;
          const genIdx = Math.abs(Math.round(u.partner1.gen || 0)) % haloPalettes.length;
          const pal = haloPalettes[genIdx];
          const halo = document.createElementNS('http://www.w3.org/2000/svg', 'rect');
          halo.setAttribute('class', 'kinship-union-halo');
          halo.setAttribute('data-union-id', String(u.id || uIdx));
          halo.setAttribute('data-members', members.map(m => String(m.id)).join(','));
          halo.setAttribute('x', (minX - pad).toFixed(1));
          halo.setAttribute('y', (minY - pad).toFixed(1));
          halo.setAttribute('width', (maxX - minX + pad * 2).toFixed(1));
          halo.setAttribute('height', (maxY - minY + pad * 2).toFixed(1));
          halo.setAttribute('rx', '28');
          halo.setAttribute('fill', pal.fill);
          halo.setAttribute('stroke', pal.stroke);
          halo.setAttribute('stroke-width', '1');
          this.halosLayer.appendChild(halo);
        });
      }

      // Render links
      const stamps = [];
      let linkGradCounter = 0;
      this.layout.links.forEach(link => {
        const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        path.setAttribute('d', link.d);
        path.setAttribute('class', `kinship-link kinship-link-${link.type}`);
        path.setAttribute('id', link.id);
        path.setAttribute('data-from', String(link.from || ''));
        path.setAttribute('data-to', String(link.to || ''));
        path.setAttribute('fill', 'none');

        if (link.type === 'partner') {
          if (link.isGhost) {
            // Unknown other parent: faint dotted tie so a half-sibling still visibly hangs from the known parent
            path.setAttribute('stroke', '#64748b');
            path.setAttribute('stroke-width', '1.5');
            path.setAttribute('stroke-dasharray', '2 5');
            path.setAttribute('opacity', '0.7');
            this.linksLayer.appendChild(path);
          } else if (link.isDivorced) {
            path.setAttribute('stroke', '#94a3b8');
            path.setAttribute('stroke-width', '2');
            path.setAttribute('stroke-dasharray', '4 4');
            this.linksLayer.appendChild(path);

            // Divorce Indicator (Genealogical // symbol)
            const circle = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
            circle.setAttribute('cx', link.midX);
            circle.setAttribute('cy', link.midY);
            circle.setAttribute('r', '9');
            circle.setAttribute('fill', '#0f172a');
            circle.setAttribute('stroke', '#94a3b8');
            circle.setAttribute('stroke-width', '1.5');
            this.linksLayer.appendChild(circle);

            // Double red slash //
            const slash1 = document.createElementNS('http://www.w3.org/2000/svg', 'line');
            slash1.setAttribute('x1', link.midX - 4);
            slash1.setAttribute('y1', link.midY + 5);
            slash1.setAttribute('x2', link.midX - 1);
            slash1.setAttribute('y2', link.midY - 5);
            slash1.setAttribute('stroke', '#ef4444');
            slash1.setAttribute('stroke-width', '1.8');
            slash1.setAttribute('stroke-linecap', 'round');
            this.linksLayer.appendChild(slash1);

            const slash2 = document.createElementNS('http://www.w3.org/2000/svg', 'line');
            slash2.setAttribute('x1', link.midX + 1);
            slash2.setAttribute('y1', link.midY + 5);
            slash2.setAttribute('x2', link.midX + 4);
            slash2.setAttribute('y2', link.midY - 5);
            slash2.setAttribute('stroke', '#ef4444');
            slash2.setAttribute('stroke-width', '1.8');
            slash2.setAttribute('stroke-linecap', 'round');
            this.linksLayer.appendChild(slash2);

            // Status stamp (drawn above the cards so the narrow partner gap never clips it)
            if (!link.isNonAdjacent) {
              const stampMap = { separated: 'SEPARATED', annulled: 'ANNULLED', partner: 'FORMER', married: 'FORMER' };
              stamps.push({ x: link.midX, y: link.midY, color: ({ separated: '#f59e0b', annulled: '#94a3b8', partner: '#94a3b8' })[link.unionType] || '#ef4444',
                text: stampMap[link.unionType] || 'DIVORCED' });
            }
          } else {
            path.setAttribute('stroke', 'url(#gradPartnerLine)');
            path.setAttribute('stroke-width', '2.5');
            path.setAttribute('stroke-dasharray', '6 4');
            path.setAttribute('stroke-linecap', 'round');
            this.linksLayer.appendChild(path);

            // Wedding / Union symbol in the middle
            const circle = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
            circle.setAttribute('cx', link.midX);
            circle.setAttribute('cy', link.midY);
            circle.setAttribute('r', '8');
            circle.setAttribute('fill', '#0f172a');
            circle.setAttribute('stroke', '#f43f5e');
            circle.setAttribute('stroke-width', '2');
            this.linksLayer.appendChild(circle);

            // Inner ring dot
            const dot = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
            dot.setAttribute('cx', link.midX);
            dot.setAttribute('cy', link.midY);
            dot.setAttribute('r', '3');
            dot.setAttribute('fill', '#fbbf24');
            this.linksLayer.appendChild(dot);

            if (link.unionType === 'widowed' && !link.isNonAdjacent) {
              stamps.push({ x: link.midX, y: link.midY, color: '#94a3b8', text: 'WIDOWED' });
            }
          }
        } else {
          if (link.from2) path.setAttribute('data-from2', String(link.from2));
          if (link.isBioLink) path.classList.add('kinship-link-bio');

          // Tapered gradient stroke (with Gotcha 2 zero-box guard on userSpaceOnUse gradients)
          let strokeRef = link.isBioLink ? 'url(#gradBiologicalLine)' : 'url(#gradBusLine)';
          if (this.dynamicDefs && typeof link.x1 === 'number' && typeof link.y1 === 'number' && typeof link.x2 === 'number' && typeof link.y2 === 'number') {
            const safeCoords = KinshipTree.safeGradientCoords(link.x1, link.y1, link.x2, link.y2);
            const gradId = `kinshipLinkGrad_${linkGradCounter++}`;
            const grad = document.createElementNS('http://www.w3.org/2000/svg', 'linearGradient');
            grad.setAttribute('id', gradId);
            grad.setAttribute('gradientUnits', 'userSpaceOnUse');
            grad.setAttribute('x1', String(safeCoords.x1));
            grad.setAttribute('y1', String(safeCoords.y1));
            grad.setAttribute('x2', String(safeCoords.x2));
            grad.setAttribute('y2', String(safeCoords.y2));
            const cStart = link.isBioLink ? '#34d399' : '#38bdf8';
            const cEnd = link.isBioLink ? '#818cf8' : '#a78bfa';
            grad.innerHTML = `<stop offset="0%" stop-color="${cStart}" stop-opacity="0.96"></stop><stop offset="100%" stop-color="${cEnd}" stop-opacity="0.88"></stop>`;
            this.dynamicDefs.appendChild(grad);
            strokeRef = `url(#${gradId})`;
          }

          // Faint wider under-stroke for cheap GPU-friendly tapered visual weight
          if (link.kind !== 'half' && link.kind !== 'step') {
            const auraPath = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            auraPath.setAttribute('d', link.d);
            auraPath.setAttribute('class', 'kinship-link-aura');
            auraPath.setAttribute('data-from', String(link.from || ''));
            if (link.from2) auraPath.setAttribute('data-from2', String(link.from2));
            auraPath.setAttribute('data-to', String(link.to || ''));
            auraPath.setAttribute('fill', 'none');
            auraPath.setAttribute('stroke', strokeRef);
            auraPath.setAttribute('stroke-width', '6.5');
            auraPath.setAttribute('stroke-opacity', '0.15');
            auraPath.setAttribute('stroke-linecap', 'round');
            auraPath.setAttribute('pointer-events', 'none');
            this.linksLayer.appendChild(auraPath);
          }

          path.setAttribute('stroke', strokeRef);
          path.setAttribute('stroke-width', '2.6');
          if (link.kind === 'half') path.setAttribute('stroke-dasharray', '8 5');
          else if (link.kind === 'step') path.setAttribute('stroke-dasharray', '2 5');
          path.setAttribute('stroke-linecap', 'round');
          path.setAttribute('stroke-linejoin', 'round');
          this.linksLayer.appendChild(path);

          // Pulse overlay (only animated when .kinship-pulse-active is added on active focus lineage, max 40 paths)
          const pulsePath = document.createElementNS('http://www.w3.org/2000/svg', 'path');
          pulsePath.setAttribute('d', link.d);
          pulsePath.setAttribute('class', 'kinship-link-pulse');
          pulsePath.setAttribute('data-from', String(link.from || ''));
          if (link.from2) pulsePath.setAttribute('data-from2', String(link.from2));
          pulsePath.setAttribute('data-to', String(link.to || ''));
          pulsePath.setAttribute('fill', 'none');
          pulsePath.setAttribute('stroke', '#fde68a');
          pulsePath.setAttribute('stroke-width', '2.4');
          pulsePath.setAttribute('stroke-linecap', 'round');
          pulsePath.setAttribute('opacity', '0');
          pulsePath.setAttribute('pointer-events', 'none');
          this.linksLayer.appendChild(pulsePath);

          // In DNA Lens mode, stamp estimated shared DNA % along biological curves
          if (this.dnaLensActive && link.isBioLink && link.childDnaFormatted && typeof link.midX === 'number' && typeof link.midY === 'number') {
            stamps.push({
              x: link.midX,
              y: link.midY + 22,
              color: '#10b981',
              text: `🧬 ${link.childDnaFormatted}`
            });
          }
        }
      });

      // Render Nodes
      this.nodesLayer.innerHTML = '';
      const isMobile = typeof window !== 'undefined' && window.innerWidth < 768;
      const W = this.layoutEngine.nodeWidth;
      const H = this.layoutEngine.nodeHeight;
      const CX = W / 2;
      // Portrait is the focal point: ~55-60% of node height
      const portraitR = isMobile ? 64 : 96;
      const portraitCY = portraitR + 10;
      const cardY = Math.round(portraitCY - portraitR * 0.3);

      const polarPt = (cx, cy, r, deg) => [
        cx + r * Math.sin((deg * Math.PI) / 180),
        cy - r * Math.cos((deg * Math.PI) / 180)
      ];
      const arcSector = (cx, cy, r0, r1, a0, a1) => {
        const span = Math.max(1.5, Math.min(356, a1 - a0));
        const endA = a0 + span;
        const largeArc = span > 180 ? 1 : 0;
        const [x1, y1] = polarPt(cx, cy, r1, a0);
        const [x2, y2] = polarPt(cx, cy, r1, endA);
        const [x3, y3] = polarPt(cx, cy, r0, endA);
        const [x4, y4] = polarPt(cx, cy, r0, a0);
        return `M${x1.toFixed(2)} ${y1.toFixed(2)}A${r1} ${r1} 0 ${largeArc} 1 ${x2.toFixed(2)} ${y2.toFixed(2)}L${x3.toFixed(2)} ${y3.toFixed(2)}A${r0} ${r0} 0 ${largeArc} 0 ${x4.toFixed(2)} ${y4.toFixed(2)}Z`;
      };

      const measureCanvas = (typeof document !== 'undefined' && document.createElement) ? document.createElement('canvas') : null;
      const measureCtx = measureCanvas ? measureCanvas.getContext('2d') : null;
      const measureSvgTextWidth = (text, fontSizePx) => {
        const str = String(text || '');
        if (measureCtx) {
          measureCtx.font = `800 ${fontSizePx}px Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif`;
          return Math.ceil(measureCtx.measureText(str).width) + 3;
        }
        return Math.ceil(str.length * (fontSizePx * 0.62)) + 3;
      };

      this.layout.nodes.forEach(node => {
        const isDeceased = Boolean(node.isDeceased || node.is_deceased || (node.raw && node.raw.is_deceased));
        const isMale = (node.gender || 'male').toLowerCase() === 'male';
        const cardFill = isDeceased ? 'url(#gradCardDarkDeceased)' : (isMale ? 'url(#gradCardDarkMale)' : 'url(#gradCardDarkFemale)');
        const topAccent = isDeceased ? 'url(#gradTopDeceased)' : (isMale ? 'url(#gradTopMale)' : 'url(#gradTopFemale)');
        const accentBorder = isDeceased ? 'rgba(148, 163, 184, 0.65)' : (isMale ? 'rgba(59, 130, 246, 0.45)' : 'rgba(236, 72, 153, 0.45)');
        const accentColor = isDeceased ? '#94a3b8' : (isMale ? '#3b82f6' : '#ec4899');
        const hasRealPhoto = !KinshipTree.isPlaceholderAvatar(node.img);
        const avatarUrl = hasRealPhoto ? String(node.img) : '';
        const safeNodeId = String(node.id).replace(/[^a-zA-Z0-9_-]/g, '_');

        // Seeded gradient palette for Step 2.8 Initials-on-Gradient avatars
        const palette = KinshipTree.getSeededAvatarPalette(node.id, isDeceased);
        const avatarGradId = `kinshipAvatarGrad_${safeNodeId}`;
        if (this.dynamicDefs) {
          const ag = document.createElementNS('http://www.w3.org/2000/svg', 'linearGradient');
          ag.setAttribute('id', avatarGradId);
          ag.setAttribute('x1', '0%');
          ag.setAttribute('y1', '0%');
          ag.setAttribute('x2', '100%');
          ag.setAttribute('y2', '100%');
          ag.innerHTML = `<stop offset="0%" stop-color="${palette[0]}"></stop><stop offset="100%" stop-color="${palette[1]}"></stop>`;
          this.dynamicDefs.appendChild(ag);
        }

        const isRoot = Boolean(node.is_root) || (String(node.id) === String(this.options.rootId)) || (typeof window !== 'undefined' && String(node.legacyId) === String(window.__ROOT_USER_ID__));
        const nodeGen = typeof node.gen === 'number' ? node.gen : 0;
        const genDepth = genSpan > 0 ? Math.max(0, Math.min(1, (nodeGen - minGen) / genSpan)) : 0.6;
        const aiConsent = String(node.aiConsentStatus || (node.raw && node.raw.aiConsentStatus) || 'none');
        const hasOriginal = (node.hasOriginal || (node.raw && node.raw.hasOriginal)) ? '1' : '0';
        const expressionPreset = String(node.expressionPreset || (node.raw && node.raw.expressionPreset) || 'original');
        const hasLandmarks = (node.hasLandmarks || (node.raw && node.raw.hasLandmarks)) ? '1' : '0';
        const isEnhancedPortrait = (typeof window !== 'undefined' && window.__FEATURE_LIVING_PORTRAITS__ === true)
          && aiConsent === 'granted'
          && expressionPreset !== 'original'
          && hasRealPhoto;

        const g = document.createElementNS('http://www.w3.org/2000/svg', 'g');
        g.setAttribute('class', `kinship-node ${isDeceased ? 'kinship-deceased' : ''} ${isRoot ? 'kinship-is-root' : ''} ${node.id === this.highlightedNodeId ? 'kinship-highlighted' : ''}`);
        g.setAttribute('data-id', node.id);
        g.setAttribute('data-gen-depth', genDepth.toFixed(2));
        g.setAttribute('data-ai-consent', aiConsent);
        g.setAttribute('data-has-original', hasOriginal);
        g.setAttribute('data-expression-preset', expressionPreset);
        g.setAttribute('data-has-landmarks', hasLandmarks);
        g.style.setProperty('--gen-depth', genDepth.toFixed(3));
        g.setAttribute('transform', `translate(${node.x}, ${node.y})`);
        g.style.cursor = 'pointer';
        if (node.is_placeholder) g.setAttribute('opacity', '0.55');

        // Escaped label texts (strictly sentence-cased capital-first, auto-fitted within card width)
        const rawFirst = formatPersonName(node.nameL1 || node.name || 'Relative');
        const rawLast = node.nameL2 ? formatPersonName(node.nameL2) : '';
        const combinedName = rawLast ? `${rawFirst} ${rawLast}` : rawFirst;
        const maxNameW = Math.max(100, W - 18);
        const baseL1Size = isMobile ? 17 : 20;
        const baseL2Size = isMobile ? 15 : 17;
        const minL1Size = isMobile ? 12.5 : 14;
        const minL2Size = isMobile ? 11.5 : 13;

        const fitNameLine = (text, startSize, minSize, maxWidth = maxNameW) => {
          const clean = String(text || '').trim();
          if (!clean) return { text: '', fontSize: startSize };
          let sz = startSize;
          while (sz > minSize && measureSvgTextWidth(clean, sz) > maxWidth) {
            sz = Math.max(minSize, +(sz - 0.5).toFixed(1));
          }
          let out = clean;
          if (measureSvgTextWidth(out, sz) > maxWidth) {
            while (out.length > 2 && measureSvgTextWidth(out + '…', sz) > maxWidth) {
              out = out.slice(0, -1);
            }
            out = out.trimEnd() + '…';
          }
          return { text: out, fontSize: sz };
        };

        const fitsSingleLine = !rawLast || measureSvgTextWidth(combinedName, baseL1Size) <= maxNameW;
        const fittedL1 = fitNameLine(fitsSingleLine ? combinedName : rawFirst, baseL1Size, minL1Size);
        const fittedL2 = fitsSingleLine ? { text: '', fontSize: baseL2Size } : fitNameLine(rawLast, baseL2Size, minL2Size);
        const nameL1 = this.escapeXML(fittedL1.text);
        const nameL2 = this.escapeXML(fittedL2.text);
        const nameL1FontSize = fittedL1.fontSize;
        const nameL2FontSize = fittedL2.fontSize;
        const fullDisplayName = this.escapeXML(combinedName);
        const avatarInitials = this.escapeXML(KinshipTree.extractInitials(rawFirst, rawLast, node.name || 'R'));
        const rawTitle = node.is_placeholder ? 'Tap to add' : (node.title || 'Family Member');
        const fittedTitle = fitNameLine(rawTitle.toUpperCase(), isMobile ? 11 : 12.5, 9.5, W - 34);
        const titleFontSize = fittedTitle.fontSize;
        const title = this.escapeXML(fittedTitle.text);

        // Lifespan calculation for deceased ancestors
        const birthYr = node.birth_year || (node.birth_date ? String(node.birth_date).substring(0, 4) : (node.raw && node.raw.birth_year ? String(node.raw.birth_year) : (node.raw && node.raw.birth_date ? String(node.raw.birth_date).substring(0, 4) : null)));
        const deathYr = node.death_year || (node.death_date ? String(node.death_date).substring(0, 4) : (node.raw && node.raw.death_year ? String(node.raw.death_year) : (node.raw && node.raw.death_date ? String(node.raw.death_date).substring(0, 4) : null)));
        let lifespanText = '';
        if (isDeceased) {
          if (birthYr && deathYr) {
            lifespanText = `${birthYr} – ${deathYr}`;
          } else if (deathYr) {
            lifespanText = `d. ${deathYr}`;
          } else if (birthYr) {
            lifespanText = `b. ${birthYr} · Passed`;
          } else {
            lifespanText = `Remembered with Love`;
          }
        }

        const inLawBranchCount = Number(node.inlaw_branch_count || (node.raw && node.raw.inlaw_branch_count) || 0);
        const isInLawExpanded = this.expandedInLawSpouses.has(String(node.id));

        const isPlaceholder = Boolean(node.is_placeholder);
        const isReadOnly = Boolean(this.options.isReadOnly) || (typeof window !== 'undefined' && Boolean(window.__IS_READ_ONLY__));
        const canRemove = !isRoot && !isPlaceholder && !isReadOnly;

        // Option A: Heritage Halo + Shared DNA Tab + 3 Readable Chips
        const showDna = (typeof window === 'undefined' || window.__SHOW_TREE_DNA__ !== false) && !isPlaceholder;
        const rawDnaPct = (typeof node.shared_dna_pct === 'number')
          ? node.shared_dna_pct
          : (node.raw && typeof node.raw.shared_dna_pct === 'number' ? node.raw.shared_dna_pct : null);
        const dnaFormatted = String(node.shared_dna_formatted || (node.raw && node.raw.shared_dna_formatted) || '');
        const dnaCmRange = String(node.shared_cm_range || (node.raw && node.raw.shared_cm_range) || '');
        const isBioKin = Boolean(node.is_biological_kin || (node.raw && node.raw.is_biological_kin));
        const dnaMakeup = node.dna_makeup || (node.raw && node.raw.dna_makeup) || null;
        const activeRegions = (dnaMakeup && Array.isArray(dnaMakeup.active_regions)) ? dnaMakeup.active_regions : [];
        const haploY = (dnaMakeup && dnaMakeup.haplogroup_y) ? String(dnaMakeup.haplogroup_y) : '';
        const haploMt = (dnaMakeup && dnaMakeup.haplogroup_mt) ? String(dnaMakeup.haplogroup_mt) : '';
        const explicitTree = (dnaMakeup && dnaMakeup.explicit_tree) ? dnaMakeup.explicit_tree : null;

        const dnaTooltipDetails = (explicitTree && explicitTree.tooltip_tree_text)
          ? String(explicitTree.tooltip_tree_text) + (haploY ? `\nY-DNA: ${haploY}` : '') + (haploMt ? ` | mtDNA: ${haploMt}` : '')
          : (activeRegions.map(r => `${r.percentage}% ${r.region}`).join(', ')
            + (haploY ? ` | Y-DNA: ${haploY}` : '')
            + (haploMt ? ` | mtDNA: ${haploMt}` : ''));

        // 1. Heritage Halo around the circular portrait (10px high-visibility segmented ring)
        const hasHalo = showDna && activeRegions.length > 0;
        const haloRingSvg = hasHalo ? (() => {
          const r0 = portraitR + 2;
          const r1 = portraitR + (isMobile ? 10.5 : 12.0);
          const gap = activeRegions.length > 1 ? 4.5 : 3;
          let angle = 0;
          let paths = `<circle cx="${CX}" cy="${portraitCY}" r="${(r0 + r1) / 2}" fill="none" stroke="rgba(15, 23, 42, 0.88)" stroke-width="${(r1 - r0) + 2}"></circle>`;
          activeRegions.forEach(reg => {
            const pct = Math.max(0, Math.min(100, Number(reg.percentage) || 0));
            const span = (pct / 100) * 360;
            if (span <= 0.5) return;
            const safeColor = /^#[0-9a-fA-F]{6}$/.test(String(reg.color || '')) ? reg.color : '#10b981';
            const regName = this.escapeXML(String(reg.region || 'Lineage'));
            const pctLabel = Math.round(pct * 10) / 10;
            paths += `<path d="${arcSector(CX, portraitCY, r0, r1, angle + gap / 2, angle + span - gap / 2)}" fill="${safeColor}"><title>${pctLabel}% ${regName}</title></path>`;
            angle += span;
          });
          const outerMemorialRing = isDeceased
            ? `<circle cx="${CX}" cy="${portraitCY}" r="${portraitR + 14.5}" fill="none" stroke="#94a3b8" stroke-width="1.5" stroke-dasharray="4 2"></circle>`
            : '';
          return `<g class="kinship-dna-halo kinship-dna-pop-trigger" data-node-id="${node.id}">${paths}${outerMemorialRing}</g>`;
        })() : '';

        // 2. Shared DNA Tab directly beneath the portrait (persistent at all zoom levels)
        const hasSharedTab = showDna && rawDnaPct !== null;
        const sharedTabY = portraitCY + portraitR + 6;
        const sharedTabH = isMobile ? 22 : 24;
        const sharedTabFontSize = isMobile ? 11.5 : 12.5;
        const sharedTabLabel = isRoot
          ? '🧬 100% you'
          : (isBioKin && rawDnaPct > 0 ? `🧬 ~${dnaFormatted} est.` : 'In-law');
        const sharedTabW = (!isBioKin || rawDnaPct === 0)
          ? (isMobile ? 64 : 70)
          : Math.min(W - 18, Math.max(isMobile ? 104 : 118, measureSvgTextWidth(sharedTabLabel, sharedTabFontSize) + 22));

        // 3. Role Pill & Name vertical coordinates
        const rolePillH = isMobile ? 22 : 24;
        const rolePillY = hasSharedTab ? (sharedTabY + sharedTabH + 4) : (portraitCY + portraitR + 8);
        const rolePillW = Math.min(W - 16, Math.max(84, measureSvgTextWidth(fittedTitle.text, titleFontSize) + 26));
        const hasMaidenLine = Boolean((node.maiden_name || node.birth_family_code) && !node.is_placeholder);
        const nameL1Y = rolePillY + rolePillH + (isMobile ? 22 : 26);
        let identityBottomY = nameL1Y + 4;
        const nameL2Y = identityBottomY + (isMobile ? 18 : 21);
        if (nameL2) identityBottomY = nameL2Y + 3;
        const maidenRawText = hasMaidenLine
          ? `${node.maiden_name ? 'née ' + node.maiden_name : ''}${node.maiden_name && node.birth_family_code ? ' · ' : ''}${node.birth_family_code ? '#' + node.birth_family_code : ''}`
          : '';
        const fittedMaiden = fitNameLine(maidenRawText, isMobile ? 11.5 : 12.5, 9.5, W - 20);
        const maidenLineY = identityBottomY + (isMobile ? 14 : 15);
        if (hasMaidenLine) identityBottomY = maidenLineY + 2;
        const lifespanLineY = identityBottomY + (isMobile ? 14 : 15);
        if (lifespanText) identityBottomY = lifespanLineY + 2;

        // 4. Up to 3 Readable DNA Chips under the name (Strictly contained inside [13, W - 13])
        const formatChipRegionName = (rawReg, maxLen = (isMobile ? 13 : 16)) => {
          const clean = String(rawReg || 'Lineage')
            .replace(/\s*\([^)]*\)/g, '')
            .replace(/\s+Ancestral Line$/i, ' line')
            .replace(/\s+Diaspora$/i, '')
            .trim();
          return clean.length > maxLen ? clean.substring(0, maxLen - 1) + '…' : clean;
        };

        const chipsStartY = identityBottomY + (isMobile ? 7 : 8);
        const dnaChipsSvg = (showDna && activeRegions.length > 0) ? (() => {
          const maxRowW = W - 22;
          const chipGap = isMobile ? 4 : 5;
          const chipH = isMobile ? 21 : 23;
          const rowStep = isMobile ? 24 : 26;
          const textLeftPad = isMobile ? 16 : 17;
          const textRightPad = isMobile ? 8 : 9;
          const padW = textLeftPad + textRightPad;
          let chipFontSize = isMobile ? 10.8 : 11.8;

          const items = activeRegions.slice(0, 3).map(r => ({
            rawRegion: String(r.region || 'Lineage'),
            label: formatChipRegionName(r.region, isMobile ? 13 : 16),
            fullLabel: String(r.region || 'Lineage'),
            pct: Math.round((Number(r.percentage) || 0) * 10) / 10,
            color: /^#[0-9a-fA-F]{6}$/.test(String(r.color || '')) ? r.color : '#10b981'
          }));

          const calcWidth = (it, fSize) => measureSvgTextWidth(`${it.label} ${it.pct}%`, fSize) + padW;
          const rowWidth = (arr, fSize) => arr.reduce((s, it) => s + calcWidth(it, fSize), 0) + Math.max(0, arr.length - 1) * chipGap;

          let rows = [items];
          if (items.length > 1 && rowWidth(items, chipFontSize) > maxRowW) {
            // Try slightly tighter font size first if it only overflows by a few pixels
            const tighterFont = isMobile ? 10.0 : 10.8;
            if (items.length === 2 && rowWidth(items, tighterFont) <= maxRowW) {
              chipFontSize = tighterFont;
              rows = [items];
            } else if (items.length === 3) {
              const pairRow = items.slice(0, 2);
              const thirdRow = items.slice(2);
              if (rowWidth(pairRow, tighterFont) <= maxRowW) {
                chipFontSize = tighterFont;
                rows = [pairRow, thirdRow];
              } else {
                // Shorten labels slightly so the 2-chip top row fits inside maxRowW
                pairRow.forEach(it => { it.label = formatChipRegionName(it.rawRegion, isMobile ? 10 : 12); });
                chipFontSize = tighterFont;
                rows = [pairRow, thirdRow];
              }
            } else {
              // 2 chips that still exceed maxRowW: stack into 2 centered rows so neither ever touches card borders
              rows = [[items[0]], [items[1]]];
            }
          }

          let out = '';
          rows.forEach((row, rIdx) => {
            // Final safety clamp per row so rowTotalW never exceeds maxRowW
            while (rowWidth(row, chipFontSize) > maxRowW && chipFontSize > 9.0) {
              chipFontSize = Number((chipFontSize - 0.3).toFixed(1));
            }
            const rWidths = row.map(it => Math.min(maxRowW, calcWidth(it, chipFontSize)));
            const rowTotalW = rWidths.reduce((s, w) => s + w, 0) + Math.max(0, row.length - 1) * chipGap;
            let x = CX - rowTotalW / 2;
            const yy = chipsStartY + rIdx * rowStep;
            row.forEach((it, idx) => {
              const w = rWidths[idx];
              out += `<g>
                <title>${it.pct}% ${this.escapeXML(it.fullLabel)}</title>
                <rect x="${x.toFixed(1)}" y="${yy.toFixed(1)}" width="${w.toFixed(1)}" height="${chipH}" rx="${(chipH / 2).toFixed(1)}"
                      fill="${it.color}" fill-opacity="0.14" stroke="${it.color}" stroke-opacity="0.55" stroke-width="1"></rect>
                <circle cx="${(x + 8.5).toFixed(1)}" cy="${(yy + chipH / 2).toFixed(1)}" r="3.4" fill="${it.color}"></circle>
                <text x="${(x + textLeftPad).toFixed(1)}" y="${(yy + (isMobile ? 14.5 : 15.8)).toFixed(1)}" font-size="${chipFontSize}" font-weight="700" fill="#e2e8f0">${this.escapeXML(it.label)} <tspan fill="${it.color}" font-weight="800">${it.pct}%</tspan></text>
              </g>`;
              x += w + chipGap;
            });
          });
          return out;
        })() : '';

        const cardStroke = isRoot
          ? 'url(#gradRootBorder)'
          : (isDeceased ? '#94a3b8' : (isBioKin ? 'url(#gradBloodlineBorder)' : accentBorder));
        const cardStrokeWidth = isRoot ? '2.6' : (isDeceased ? '2' : (isBioKin ? '2' : '1.5'));
        const useDropShadow = this.nodes.length <= 80;

        if (String(node.id) === String(this.selectedNodeId)) {
          g.classList.add('kinship-selected');
        }

        g.innerHTML = `
          <!-- Card Body with Shadow & Lineage-Role Border -->
          <rect x="4" y="${cardY}" width="${W - 8}" height="${H - cardY - 4}" rx="18" ry="18" 
                fill="${cardFill}" ${useDropShadow ? 'filter="url(#kinshipDropShadow)"' : ''} class="kinship-card-rect"></rect>
          <rect x="4" y="${cardY}" width="${W - 8}" height="${H - cardY - 4}" rx="18" ry="18" 
                fill="none" stroke="${cardStroke}" stroke-width="${cardStrokeWidth}"
                stroke-opacity="${isRoot || isBioKin ? '0.95' : '0.8'}"
                class="kinship-card-border"
                ${isDeceased ? 'stroke-dasharray="8 4"' : ''}></rect>

          <!-- Top Accent Bar (Gives luxury card aesthetic) -->
          <path d="M 6 ${cardY + 14} Q 6 ${cardY} 18 ${cardY} L ${W - 18} ${cardY} Q ${W - 6} ${cardY} ${W - 6} ${cardY + 14} L ${W - 6} ${cardY + 18} L 6 ${cardY + 18} Z" 
                fill="${isRoot ? 'url(#gradGoldenPulse)' : topAccent}"></path>

          ${isRoot ? `
            <g transform="translate(12, ${cardY + 4})">
              <rect x="0" y="0" width="60" height="20" rx="10" fill="#78350f" stroke="#fbbf24" stroke-width="1.2"></rect>
              <text x="30" y="13.5" font-size="10" font-weight="800" fill="#fde68a" text-anchor="middle" letter-spacing="0.5px">★ YOU</text>
            </g>
          ` : ''}

          <!-- Circular Portrait with Heritage Halo Ring & Seeded Initials-on-Gradient -->
          <circle cx="${CX}" cy="${portraitCY}" r="${portraitR + (hasHalo ? 14 : 4)}" fill="#0b1120" ${useDropShadow ? 'filter="url(#kinshipDropShadow)"' : ''}></circle>
          <circle cx="${CX}" cy="${portraitCY}" r="${portraitR}" fill="url(#${avatarGradId})"></circle>
          <text x="${CX}" y="${portraitCY + Math.round(portraitR * 0.22)}" font-size="${Math.round(portraitR * 0.56)}" font-weight="800" fill="${palette[2]}" text-anchor="middle" letter-spacing="1px">
            ${avatarInitials}
          </text>
          ${hasRealPhoto ? `
            <clipPath id="avatarClip_${safeNodeId}">
              <circle cx="${CX}" cy="${portraitCY}" r="${portraitR}"></circle>
            </clipPath>
            <image class="kinship-node-portrait-img" x="${CX - portraitR}" y="10" width="${portraitR * 2}" height="${portraitR * 2}" 
                   preserveAspectRatio="xMidYMid slice" clip-path="url(#avatarClip_${safeNodeId})" href="${this.escapeXML(avatarUrl)}"
                   onerror="this.style.display='none'"
                   ${isDeceased ? 'filter="url(#kinshipDeceasedGrayscale)" opacity="0.9"' : ''}></image>
          ` : ''}
          <circle cx="${CX}" cy="${portraitCY}" r="${portraitR}" fill="none" stroke="${isRoot ? '#fbbf24' : accentColor}" stroke-width="${hasHalo ? '1.8' : '2.5'}"
                  ${isDeceased ? 'stroke-dasharray="4 2"' : ''}></circle>
          ${haloRingSvg}
          ${isEnhancedPortrait ? `
            <g class="kinship-enhanced-badge" transform="translate(${CX - portraitR - 2}, ${portraitCY - portraitR + 2})">
              <title>Living Portrait (Enhanced)</title>
              <rect x="0" y="0" width="60" height="17" rx="8.5" fill="rgba(15, 23, 42, 0.92)" stroke="#fbbf24" stroke-width="1.1"></rect>
              <text x="30" y="11.5" font-size="8.8" font-weight="800" fill="#fde68a" text-anchor="middle" letter-spacing="0.3px">✨ Enhanced</text>
            </g>
          ` : ''}

          <!-- Awaiting-confirmation badge -->
          ${node.pending_confirmation ? `
            <g transform="translate(${CX + portraitR + 2}, 16)">
              <title>Waiting for a family member to confirm this connection</title>
              <circle cx="0" cy="0" r="10" fill="#f59e0b" stroke="#ffffff" stroke-width="1.8"></circle>
              <text x="0" y="4" font-size="12" font-weight="900" fill="#0f172a" text-anchor="middle">?</text>
            </g>
          ` : ''}

          <!-- Verified Member Badge (if registered) -->
          ${node.legacyId && !isDeceased ? `
            <g transform="translate(${CX + portraitR + 2}, ${portraitCY + 14})">
              <circle cx="0" cy="0" r="8.5" fill="#3b82f6" stroke="#ffffff" stroke-width="1.6"></circle>
              <path d="M -3 0 L -1 2 L 3 -2" fill="none" stroke="#ffffff" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"></path>
            </g>
          ` : ''}

          <!-- Deceased Dove & Tribute Badge on Portrait Ring (if deceased) -->
          ${isDeceased ? `
            <g transform="translate(${CX + portraitR + 2}, ${portraitCY + 14})" title="Deceased Ancestor">
              <circle cx="0" cy="0" r="9.5" fill="#1e293b" stroke="#94a3b8" stroke-width="1.6" filter="url(#kinshipDropShadow)"></circle>
              <text x="0" y="3.5" font-size="9" text-anchor="middle">🕊️</text>
            </g>
          ` : ''}

          <!-- Deceased Ribbon / Badge (if deceased) -->
          ${isDeceased ? `
            <g class="kinship-deceased-banner" transform="translate(8, ${cardY + 4})">
              <rect x="0" y="0" width="94" height="20" rx="10" fill="rgba(15, 23, 42, 0.95)" stroke="#94a3b8" stroke-width="1.1" filter="url(#kinshipDropShadow)"></rect>
              <text x="47" y="13.5" font-size="9.5" font-weight="800" fill="#f8fafc" text-anchor="middle" letter-spacing="0.4px">🕊️ IN MEMORY</text>
            </g>
          ` : ''}

          <!-- Living Voice Capsule Pulsing Badge (if audio recorded) -->
          ${node.voice_capsule_url ? `
            <g transform="translate(${CX - portraitR - 3}, ${portraitCY + 14})" title="Living Voice Capsule Available">
              <circle cx="0" cy="0" r="9.5" fill="#f59e0b" stroke="#ffffff" stroke-width="1.6" filter="url(#kinshipDropShadow)"></circle>
              <path d="M -3 -4 C -1 -5, 1 -5, 3 -4 M -4 -1 C -1 -2, 1 -2, 4 -1 M -3 2 C -1 1, 1 1, 3 2" fill="none" stroke="#0f172a" stroke-width="1.5" stroke-linecap="round"></path>
              <circle cx="0" cy="0" r="12" fill="none" stroke="#f59e0b" stroke-width="1" opacity="0.6">
                <animate attributeName="r" values="9.5;14;9.5" dur="2s" repeatCount="indefinite"/>
                <animate attributeName="opacity" values="0.8;0;0.8" dur="2s" repeatCount="indefinite"/>
              </circle>
            </g>
          ` : ''}

          <!-- Option A Layer 1: Shared DNA Tab directly beneath the Portrait (44px hit area) -->
          ${hasSharedTab ? `
            <g class="kinship-dna-pill kinship-dna-pop-trigger" data-node-id="${node.id}" style="cursor: pointer;">
              <title>${isBioKin && rawDnaPct > 0
                ? (isRoot ? '100% Reference DNA Estimate (You · ~6,800 cM)' : 'Tree-estimated shared DNA with You: ~' + this.escapeXML(dnaFormatted) + (dnaCmRange ? ' (Est. ' + this.escapeXML(dnaCmRange) + ')' : ' (Estimate)'))
                : 'Non-Biological Kinship Link (Marital / In-Law · 0% Shared Autosomal DNA)'}</title>
              <rect x="${(CX - Math.max(44, sharedTabW) / 2).toFixed(1)}" y="${sharedTabY - 10}" width="${Math.max(44, sharedTabW).toFixed(1)}" height="44" fill="transparent"></rect>
              <rect x="${(CX - sharedTabW / 2).toFixed(1)}" y="${sharedTabY}" width="${sharedTabW.toFixed(1)}" height="${sharedTabH}" rx="${(sharedTabH / 2).toFixed(1)}"
                    fill="${isBioKin && rawDnaPct > 0 ? (isRoot ? '#78350f' : '#064e3b') : '#1e293b'}"
                    stroke="${isBioKin && rawDnaPct > 0 ? (isRoot ? '#f59e0b' : '#10b981') : '#64748b'}"
                    stroke-width="1.2"></rect>
              <text x="${CX}" y="${(sharedTabY + sharedTabH * 0.68).toFixed(1)}" font-size="${sharedTabFontSize}" font-weight="800"
                    fill="${isBioKin && rawDnaPct > 0 ? (isRoot ? '#fde68a' : '#6ee7b7') : '#cbd5e1'}"
                    text-anchor="middle">
                ${this.escapeXML(sharedTabLabel)}
              </text>
            </g>
          ` : ''}

          <!-- Role / Kinship Title Pill Badge -->
          <g class="kinship-role-pill">
            <title>${this.escapeXML(rawTitle)}</title>
            <rect x="${(CX - rolePillW / 2).toFixed(1)}" y="${rolePillY}" width="${rolePillW.toFixed(1)}" height="${rolePillH}" rx="${(rolePillH / 2).toFixed(1)}" 
                  fill="${isDeceased ? 'rgba(148, 163, 184, 0.16)' : 'rgba(245, 158, 11, 0.14)'}" 
                  stroke="${isDeceased ? 'rgba(148, 163, 184, 0.45)' : 'rgba(245, 158, 11, 0.4)'}" stroke-width="1"></rect>
            <text x="${CX}" y="${(rolePillY + rolePillH * 0.68).toFixed(1)}" font-size="${titleFontSize}" font-weight="800" 
                  letter-spacing="0.6px" fill="${isDeceased ? '#cbd5e1' : '#fbbf24'}" text-anchor="middle" text-transform="uppercase">
              ${title}
            </text>
          </g>

          <!-- Name Lines -->
          <g class="kinship-name-group">
            <title>${fullDisplayName}</title>
            <text x="${CX}" y="${nameL1Y}" font-size="${nameL1FontSize}" font-weight="800" 
                  fill="#ffffff" text-anchor="middle">
              ${nameL1}
            </text>
            ${nameL2 ? `
              <text x="${CX}" y="${nameL2Y}" font-size="${nameL2FontSize}" font-weight="700" 
                    fill="#e2e8f0" text-anchor="middle">
                ${nameL2}
              </text>
            ` : ''}
          </g>

          <g class="kinship-meta-secondary">
            ${hasMaidenLine ? `
              <text x="${CX}" y="${maidenLineY}" font-size="${fittedMaiden.fontSize}" font-weight="600" font-style="italic"
                    fill="#f9a8d4" text-anchor="middle">${this.escapeXML(fittedMaiden.text)}</text>
            ` : ''}

            <!-- Lifespan Display (if deceased) -->
            ${lifespanText ? `
              <text x="${CX}" y="${lifespanLineY}" font-size="${isMobile ? 11 : 12}" font-weight="700" 
                    fill="#cbd5e1" letter-spacing="0.3px" text-anchor="middle">
                ${this.escapeXML(lifespanText)}
              </text>
            ` : ''}
          </g>

          <!-- Option A Layer 2: Up to 3 Readable DNA Make-Up Chips (Auto-hidden only at very far <55% zoom) -->
          ${(showDna && activeRegions.length > 0) ? `
            <g class="kinship-dna-chips kinship-dna-bar kinship-dna-pop-trigger" data-node-id="${node.id}">
              <title>${this.escapeXML(dnaTooltipDetails)}</title>
              ${dnaChipsSvg}
            </g>
          ` : ''}

          <!-- Branch Collapse / Expand Toggle Badge (44px hit area) -->
          ${node.descendantCount > 0 ? `
            <g class="kinship-collapse-btn" data-node-id="${node.id}" transform="translate(${CX - (inLawBranchCount > 0 ? 80 : 30)}, ${H - 13})" style="cursor: pointer;">
              <rect x="-4" y="-10" width="68" height="44" fill="transparent"></rect>
              <rect x="0" y="0" width="60" height="24" rx="12" fill="#0f172a" stroke="${accentColor}" stroke-width="1.5" ${useDropShadow ? 'filter="url(#kinshipDropShadow)"' : ''}></rect>
              <text x="30" y="16" font-size="12" font-weight="800" fill="${accentColor}" text-anchor="middle">
                ${this.collapsedNodes.has(node.id) ? `+${node.descendantCount}` : '−'}
              </text>
            </g>
          ` : ''}

          <!-- Spouse / In-Law Extended Family Progressive Disclosure Pill (44px hit area) -->
          ${inLawBranchCount > 0 ? `
            <g class="kinship-inlaw-btn" data-spouse-id="${node.id}" transform="translate(${node.descendantCount > 0 ? (CX - 14) : (CX - 72)}, ${H - 13})" style="cursor: pointer;">
              <title>${isInLawExpanded ? 'Hide ' + nameL1 + '\'s extended family branch' : 'Click to show ' + nameL1 + '\'s extended family (+' + inLawBranchCount + ' relatives)'}</title>
              <rect x="-4" y="-10" width="152" height="44" fill="transparent"></rect>
              <rect x="0" y="0" width="144" height="24" rx="12" fill="${isInLawExpanded ? '#f59e0b' : '#0f172a'}" stroke="#f59e0b" stroke-width="1.6" ${useDropShadow ? 'filter="url(#kinshipDropShadow)"' : ''}></rect>
              <text x="72" y="16" font-size="11" font-weight="800" fill="${isInLawExpanded ? '#0f172a' : '#fbbf24'}" text-anchor="middle" letter-spacing="0.3px">
                ${isInLawExpanded ? '− HIDE FAMILY' : `👥 +${inLawBranchCount} FAMILY`}
              </text>
            </g>
          ` : ''}

          <!-- Direct Node Remove Action Button (44x44px circular hit area) -->
          ${canRemove ? `
            <g class="kinship-node-remove-btn" data-node-id="${node.id}" transform="translate(${W - 28}, ${cardY + 12})" style="cursor: pointer;">
              <title>Remove ${nameL1} from family tree</title>
              <circle cx="0" cy="0" r="22" fill="transparent" class="kinship-hit-target"></circle>
              <circle cx="0" cy="0" r="11" fill="#0f172a" stroke="rgba(239, 68, 68, 0.75)" stroke-width="1.5" ${useDropShadow ? 'filter="url(#kinshipDropShadow)"' : ''}></circle>
              <path d="M -4 -4 L 4 4 M 4 -4 L -4 4" stroke="#f87171" stroke-width="2" stroke-linecap="round"></path>
            </g>
          ` : ''}

          <!-- In-Place Quick-Action Handles when Node is Selected (44x44px circular hit targets) -->
          <g class="kinship-quick-actions">
            <g class="kinship-quick-focus-btn" data-action="focus" data-node-id="${node.id}" transform="translate(-4, ${cardY + 28})" style="cursor: pointer;">
              <title>Focus on ${nameL1}'s branch</title>
              <circle cx="0" cy="0" r="22" fill="transparent" class="kinship-hit-target"></circle>
              <circle cx="0" cy="0" r="13" fill="#0f172a" stroke="#fbbf24" stroke-width="1.8"></circle>
              <circle cx="0" cy="0" r="4.2" fill="none" stroke="#fbbf24" stroke-width="1.6"></circle>
              <path d="M 0 -7.5 L 0 -5 M 0 5 L 0 7.5 M -7.5 0 L -5 0 M 5 0 L 7.5 0" stroke="#fbbf24" stroke-width="1.6" stroke-linecap="round"></path>
            </g>
            ${(!isPlaceholder && !isReadOnly) ? `
              <g class="kinship-quick-add-btn" data-action="parent" data-node-id="${node.id}" transform="translate(${CX}, -14)" style="cursor: pointer;">
                <title>Add parent of ${nameL1}</title>
                <circle cx="0" cy="0" r="22" fill="transparent" class="kinship-hit-target"></circle>
                <circle cx="0" cy="0" r="13" fill="#0f172a" stroke="#38bdf8" stroke-width="1.8"></circle>
                <path d="M -4.5 0 L 4.5 0 M 0 -4.5 L 0 4.5" stroke="#38bdf8" stroke-width="2" stroke-linecap="round"></path>
              </g>
              <g class="kinship-quick-add-btn" data-action="partner" data-node-id="${node.id}" transform="translate(${W + 4}, ${cardY + 28})" style="cursor: pointer;">
                <title>Add partner / spouse of ${nameL1}</title>
                <circle cx="0" cy="0" r="22" fill="transparent" class="kinship-hit-target"></circle>
                <circle cx="0" cy="0" r="13" fill="#0f172a" stroke="#ec4899" stroke-width="1.8"></circle>
                <path d="M -4.5 0 L 4.5 0 M 0 -4.5 L 0 4.5" stroke="#ec4899" stroke-width="2" stroke-linecap="round"></path>
              </g>
              <g class="kinship-quick-add-btn" data-action="child" data-node-id="${node.id}" transform="translate(${CX}, ${H + 22})" style="cursor: pointer;">
                <title>Add child of ${nameL1}</title>
                <circle cx="0" cy="0" r="22" fill="transparent" class="kinship-hit-target"></circle>
                <circle cx="0" cy="0" r="13" fill="#0f172a" stroke="#10b981" stroke-width="1.8"></circle>
                <path d="M -4.5 0 L 4.5 0 M 0 -4.5 L 0 4.5" stroke="#10b981" stroke-width="2" stroke-linecap="round"></path>
              </g>
            ` : ''}
          </g>
        `;

        // Desktop hover preview for DNA popover + subtle lineage path illumination
        g.querySelectorAll('.kinship-dna-pop-trigger').forEach(triggerEl => {
          triggerEl.addEventListener('mouseenter', (ev) => {
            if (typeof window !== 'undefined' && typeof window.showTreeNodeDnaPopover === 'function') {
              if (window.matchMedia && window.matchMedia('(hover: hover)').matches) {
                window.showTreeNodeDnaPopover(node, ev, false);
              }
            }
          });
          triggerEl.addEventListener('mouseleave', () => {
            if (typeof window !== 'undefined' && typeof window.scheduleHideTreeNodeDnaPopover === 'function') {
              window.scheduleHideTreeNodeDnaPopover();
            }
          });
        });

        // Desktop hover path illumination (reversible, no inline filter thrashing)
        g.addEventListener('mouseenter', () => {
          if (typeof window !== 'undefined' && window.matchMedia && window.matchMedia('(hover: hover)').matches) {
            if (!this.activeLineageTrace) {
              this.highlightPathToRoot(node.id);
            }
          }
        });
        g.addEventListener('mouseleave', () => {
          if (typeof window !== 'undefined' && window.matchMedia && window.matchMedia('(hover: hover)').matches) {
            if (!this.activeLineageTrace) {
              this.clearPathHighlight();
            }
          }
        });

        // Node click listener
        g.addEventListener('click', (e) => {
          if (Date.now() < this._suppressNextClickUntil) {
            e.stopPropagation();
            return;
          }

          // Check if in-place quick-focus button clicked
          const quickFocusBtn = e.target.closest('.kinship-quick-focus-btn');
          if (quickFocusBtn) {
            e.stopPropagation();
            this.focusBranch(node.id);
            return;
          }

          // Check if in-place quick-add button clicked
          const quickAddBtn = e.target.closest('.kinship-quick-add-btn');
          if (quickAddBtn) {
            e.stopPropagation();
            const action = quickAddBtn.getAttribute('data-action') || 'child';
            this.emit('quick_add', { action, node, originalEvent: e });
            return;
          }

          // Check if DNA pill/halo tapped on touch device
          const dnaTrigger = e.target.closest('.kinship-dna-pop-trigger');
          if (dnaTrigger && typeof window !== 'undefined' && window.matchMedia && !window.matchMedia('(hover: hover)').matches) {
            if (typeof window.showTreeNodeDnaPopover === 'function') {
              e.stopPropagation();
              window.showTreeNodeDnaPopover(node, e, true);
              return;
            }
          }

          // Check if direct node remove button clicked
          const removeBtn = e.target.closest('.kinship-node-remove-btn');
          if (removeBtn) {
            e.stopPropagation();
            if (typeof window.confirmRemovePerson === 'function') {
              const targetName = node.name || nameL1 || 'Relative';
              window.confirmRemovePerson(node.id, targetName);
            }
            return;
          }

          // Check if in-law family branch toggle clicked
          const inlawBtn = e.target.closest('.kinship-inlaw-btn');
          if (inlawBtn) {
            e.stopPropagation();
            this.emit('inlaw_toggle', {
              spouseId: String(node.id),
              node: node,
              isExpanded: this.expandedInLawSpouses.has(String(node.id)),
              count: inLawBranchCount,
              originalEvent: e
            });
            if (!this.listeners.has('inlaw_toggle') || this.listeners.get('inlaw_toggle').length === 0) {
              this.toggleInLawBranch(node.id);
            }
            return;
          }

          // Check if collapse toggle clicked
          const collapseBtn = e.target.closest('.kinship-collapse-btn');
          if (collapseBtn) {
            e.stopPropagation();
            this.toggleBranch(node.id);
            return;
          }

          // Select node for quick-action handles & path highlight
          this.selectNode(node.id);

          // Emit Balkan-compatible click event payload
          this.emit('click', {
            node: { id: node.id },
            data: node,
            originalEvent: e
          });
        });

        this.nodesLayer.appendChild(g);
      });

      stamps.forEach(st => {
        const w = st.text.length * 7.4 + 18;
        const grp = document.createElementNS('http://www.w3.org/2000/svg', 'g');
        grp.setAttribute('class', 'kinship-union-stamp');
        grp.setAttribute('pointer-events', 'none');
        grp.innerHTML = `<rect x="${st.x - w / 2}" y="${st.y - 34}" width="${w}" height="20" rx="10" fill="#0f172a" stroke="${st.color}" stroke-width="1.2"></rect>
          <text x="${st.x}" y="${st.y - 20}" text-anchor="middle" font-size="11" font-weight="800" letter-spacing="0.8" fill="${st.color}">${st.text}</text>`;
        this.nodesLayer.appendChild(grp);
      });

      this.updateTransform();
      if (this.focusedNodeId) {
        this._applyFocusState(this.focusedNodeId);
      }
    }

    setData(nodes, unions) {
      this.nodes = Array.isArray(nodes) ? nodes : [];
      this.options.nodes = this.nodes;
      if (Array.isArray(unions)) {
        this.options.unions = unions;
      }

      const remainingIds = new Set(this.nodes.map(n => String(n.id)));

      if (this.collapsedNodes instanceof Set) {
        for (const id of Array.from(this.collapsedNodes)) {
          if (!remainingIds.has(String(id))) this.collapsedNodes.delete(id);
        }
      }
      if (this.expandedInLawSpouses instanceof Set) {
        for (const id of Array.from(this.expandedInLawSpouses)) {
          if (!remainingIds.has(String(id))) this.expandedInLawSpouses.delete(id);
        }
      }

      if (this.selectedNodeId && !remainingIds.has(String(this.selectedNodeId))) {
        this.selectedNodeId = null;
      }
      if (this.hoveredNodeId && !remainingIds.has(String(this.hoveredNodeId))) {
        this.hoveredNodeId = null;
      }
      if (this.highlightedNodeId && !remainingIds.has(String(this.highlightedNodeId))) {
        this.highlightedNodeId = null;
      }
      if (this.activeLineageTrace && !remainingIds.has(String(this.activeLineageTrace))) {
        this.activeLineageTrace = null;
      }
      if (this.focusedNodeId && !remainingIds.has(String(this.focusedNodeId))) {
        this.clearFocusMode(false);
      }

      this.render();
    }

    removeNode(nodeId) {
      const sid = String(nodeId);
      if (!sid || !Array.isArray(this.nodes)) return false;
      if (!this.nodes.some(n => String(n.id) === sid)) return false;

      const nextNodes = this.nodes
        .filter(n => String(n.id) !== sid)
        .map(n => {
          const next = Object.assign({}, n);
          if (Array.isArray(next.pids)) {
            next.pids = next.pids.filter(pid => String(pid) !== sid);
          }
          if (next.fid !== undefined && next.fid !== null && String(next.fid) === sid) {
            next.fid = undefined;
          }
          if (next.mid !== undefined && next.mid !== null && String(next.mid) === sid) {
            next.mid = undefined;
          }
          return next;
        });

      const currentUnions = Array.isArray(this.options.unions) ? this.options.unions : [];
      const nextUnions = currentUnions
        .filter(u => String(u.p1) !== sid && String(u.p2) !== sid)
        .map(u => {
          const nextU = Object.assign({}, u);
          if (Array.isArray(nextU.children)) {
            nextU.children = nextU.children.filter(cid => String(cid) !== sid);
          }
          if (nextU.kinds && typeof nextU.kinds === 'object') {
            const nextKinds = Object.assign({}, nextU.kinds);
            delete nextKinds[sid];
            nextU.kinds = nextKinds;
          }
          return nextU;
        });

      this.setData(nextNodes, nextUnions);
      return true;
    }

    toggleBranch(nodeId) {
      if (this.collapsedNodes.has(nodeId)) {
        this.collapsedNodes.delete(nodeId);
      } else {
        this.collapsedNodes.add(nodeId);
      }
      this.render();
    }

    toggleInLawBranch(spouseNodeId, forceState = null) {
      const id = String(spouseNodeId);
      const shouldExpand = forceState !== null ? Boolean(forceState) : !this.expandedInLawSpouses.has(id);
      if (shouldExpand) {
        this.expandedInLawSpouses.add(id);
      } else {
        this.expandedInLawSpouses.delete(id);
      }
      this.render();
      setTimeout(() => this.fit('family', null, true), 60);
      return shouldExpand;
    }

    isInLawBranchExpanded(spouseNodeId) {
      return this.expandedInLawSpouses.has(String(spouseNodeId));
    }

    selectNode(nodeId) {
      this.selectedNodeId = nodeId ? String(nodeId) : null;
      if (!this.nodesLayer) return;
      this.nodesLayer.querySelectorAll('.kinship-node').forEach(el => {
        el.classList.toggle('kinship-selected', el.dataset.id === this.selectedNodeId);
      });
    }

    setDnaLens(enabled) {
      this.dnaLensActive = Boolean(enabled);
      if (this.svg) {
        this.svg.classList.toggle('kinship-dna-lens', this.dnaLensActive);
      }
      this.render();
    }

    highlightPathToRoot(targetId) {
      if (!this.layout || !this.layout.nodeMap || !this.svg) return;
      const rootId = String(this.options.rootId || '');
      const startId = String(targetId || '');
      if (!startId || !rootId || startId === rootId) {
        this.clearPathHighlight();
        return;
      }

      const queue = [[startId]];
      const visited = new Set([startId]);
      let shortestPath = null;

      while (queue.length > 0) {
        const path = queue.shift();
        const currId = path[path.length - 1];
        if (currId === rootId) {
          shortestPath = path;
          break;
        }
        const curr = this.layout.nodeMap.get(currId);
        if (!curr) continue;
        const neighbors = [...(curr.partners || []), curr.fid, curr.mid, ...(curr.children || [])].filter(Boolean);
        for (let i = 0; i < neighbors.length; i++) {
          const sid = String(neighbors[i]);
          if (!visited.has(sid)) {
            visited.add(sid);
            queue.push([...path, sid]);
          }
        }
      }

      if (!shortestPath) {
        this.clearPathHighlight();
        return;
      }

      const pathSet = new Set(shortestPath);
      const pathPairs = new Set();
      for (let i = 0; i < shortestPath.length - 1; i++) {
        const a = String(shortestPath[i]);
        const b = String(shortestPath[i + 1]);
        pathPairs.add(`${a}->${b}`);
        pathPairs.add(`${b}->${a}`);
      }

      // Include the second biological parent + partner link when full siblings share both parents
      for (let i = 1; i < shortestPath.length - 1; i++) {
        const prevId = String(shortestPath[i - 1]);
        const midId = String(shortestPath[i]);
        const nextId = String(shortestPath[i + 1]);
        const prevNode = this.layout.nodeMap.get(prevId);
        const nextNode = this.layout.nodeMap.get(nextId);
        if (!prevNode || !nextNode) continue;

        const isSharedParent = (String(prevNode.fid || '') === midId || String(prevNode.mid || '') === midId)
          && (String(nextNode.fid || '') === midId || String(nextNode.mid || '') === midId);
        if (isSharedParent && prevNode.fid && prevNode.mid
          && String(prevNode.fid) === String(nextNode.fid)
          && String(prevNode.mid) === String(nextNode.mid)) {
          const otherParentId = String(prevNode.fid) === midId ? String(prevNode.mid) : String(prevNode.fid);
          if (this.layout.nodeMap.has(otherParentId)) {
            pathSet.add(otherParentId);
            pathPairs.add(`${midId}->${otherParentId}`);
            pathPairs.add(`${otherParentId}->${midId}`);
            pathPairs.add(`${prevId}->${otherParentId}`);
            pathPairs.add(`${otherParentId}->${prevId}`);
            pathPairs.add(`${nextId}->${otherParentId}`);
            pathPairs.add(`${otherParentId}->${nextId}`);
          }
        }
      }

      this.nodesLayer.querySelectorAll('.kinship-node').forEach(el => {
        const onPath = pathSet.has(el.dataset.id);
        el.classList.toggle('kinship-path-active', onPath);
        el.classList.toggle('kinship-dimmed', !onPath);
      });

      this.linksLayer.querySelectorAll('.kinship-link').forEach(el => {
        const from = el.getAttribute('data-from') || '';
        const from2 = el.getAttribute('data-from2') || '';
        const to = el.getAttribute('data-to') || '';
        const onPath = pathPairs.has(`${from}->${to}`) || (from2 && pathPairs.has(`${from2}->${to}`));
        el.classList.toggle('kinship-path-active', Boolean(onPath));
        el.classList.toggle('kinship-dimmed', !onPath);
      });
    }

    clearPathHighlight() {
      if (!this.nodesLayer || !this.linksLayer) return;
      this.nodesLayer.querySelectorAll('.kinship-node').forEach(el => {
        el.classList.remove('kinship-path-active', 'kinship-dimmed');
      });
      this.linksLayer.querySelectorAll('.kinship-link').forEach(el => {
        el.classList.remove('kinship-path-active', 'kinship-dimmed');
      });
    }

    // =========================================================================
    // 3. VIEWPORT TRANSFORMATIONS & GESTURE SYSTEM
    // =========================================================================
    updateTransform() {
      if (!this.viewport) return;
      this.viewport.setAttribute('transform', `translate(${this.transform.x}, ${this.transform.y}) scale(${this.transform.scale})`);
      if (this.svg) {
        this.zoomTier = KinshipTree.computeZoomTier(this.transform.scale, this.zoomTier || 'mid');
        this.svg.setAttribute('data-zoom-tier', this.zoomTier);
        this.svg.classList.toggle('kinship-zoom-far', this.zoomTier === 'far');
        this.svg.classList.toggle('kinship-zoom-mid', this.zoomTier === 'mid');
        this.svg.classList.toggle('kinship-zoom-near', this.zoomTier === 'near');
        this.svg.classList.toggle('kinship-zoom-very-far', this.transform.scale < 0.55);
      }
      if (typeof window !== 'undefined' && typeof window.hideTreeNodeDnaPopover === 'function') {
        window.hideTreeNodeDnaPopover(false);
      }
      if (this.container && typeof CustomEvent === 'function') {
        this.container.dispatchEvent(new CustomEvent('kinship:transform-start'));
      }
    }

    _prefersReducedMotion() {
      return typeof window !== 'undefined' &&
        typeof window.matchMedia === 'function' &&
        window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    }

    _cancelMotion() {
      if (this._animateRaf) {
        cancelAnimationFrame(this._animateRaf);
        this._animateRaf = null;
      }
      if (this._inertiaRaf) {
        cancelAnimationFrame(this._inertiaRaf);
        this._inertiaRaf = null;
      }
    }

    getFocusedLineageIds(nodeId) {
      const ids = new Set();
      if (!this.layout || !this.layout.nodeMap || !nodeId) return ids;
      const targetId = String(nodeId);
      const start = this.layout.nodeMap.get(targetId);
      if (!start) return ids;
      ids.add(targetId);

      // Direct partners
      (start.partners || []).forEach(pid => {
        if (pid) ids.add(String(pid));
      });
      if (Array.isArray(this.layout.unions)) {
        this.layout.unions.forEach(u => {
          if (String(u.partner1?.id) === targetId && u.partner2?.id) ids.add(String(u.partner2.id));
          if (String(u.partner2?.id) === targetId && u.partner1?.id) ids.add(String(u.partner1.id));
        });
      }

      // Direct ancestors upward
      const upQueue = [start];
      const seenUp = new Set([targetId]);
      while (upQueue.length > 0) {
        const curr = upQueue.shift();
        [curr.fid, curr.mid].forEach(pid => {
          const spid = pid ? String(pid) : '';
          if (spid && !seenUp.has(spid) && this.layout.nodeMap.has(spid)) {
            seenUp.add(spid);
            ids.add(spid);
            upQueue.push(this.layout.nodeMap.get(spid));
          }
        });
      }

      // Direct descendants downward
      const downQueue = [start];
      const seenDown = new Set([targetId]);
      while (downQueue.length > 0) {
        const curr = downQueue.shift();
        (curr.children || []).forEach(cid => {
          const scid = cid ? String(cid) : '';
          if (scid && !seenDown.has(scid) && this.layout.nodeMap.has(scid)) {
            seenDown.add(scid);
            ids.add(scid);
            downQueue.push(this.layout.nodeMap.get(scid));
          }
        });
      }

      return ids;
    }

    _applyFocusState(nodeId) {
      if (!this.svg || !this.nodesLayer || !this.linksLayer) return;
      const lineageIds = this.getFocusedLineageIds(nodeId);
      if (lineageIds.size === 0) return;

      this.svg.classList.add('kinship-focus-mode');

      this.nodesLayer.querySelectorAll('.kinship-node').forEach(el => {
        el.classList.toggle('kinship-focus-active', lineageIds.has(String(el.dataset.id)));
      });

      const isLinkInLineage = (el) => {
        const from = String(el.getAttribute('data-from') || '');
        const from2 = String(el.getAttribute('data-from2') || '');
        const to = String(el.getAttribute('data-to') || '');
        if (el.classList.contains('kinship-link-partner')) {
          return lineageIds.has(from) && lineageIds.has(to);
        }
        return (lineageIds.has(from) || (from2 && lineageIds.has(from2))) && (!to || lineageIds.has(to));
      };

      this.linksLayer.querySelectorAll('.kinship-link, .kinship-link-aura').forEach(el => {
        el.classList.toggle('kinship-focus-active', isLinkInLineage(el));
      });

      // Animate pulses ONLY on active lineage links, hard-capped at 40 paths for mobile performance
      let pulseCount = 0;
      this.linksLayer.querySelectorAll('.kinship-link-pulse').forEach(el => {
        const active = isLinkInLineage(el) && pulseCount < 40;
        if (active) pulseCount++;
        el.classList.toggle('kinship-pulse-active', active);
      });

      if (this.halosLayer) {
        this.halosLayer.querySelectorAll('.kinship-union-halo').forEach(el => {
          const members = String(el.getAttribute('data-members') || '').split(',').filter(Boolean);
          const anyActive = members.some(mid => lineageIds.has(mid));
          el.classList.toggle('kinship-focus-active', anyActive);
        });
      }
    }

    focusBranch(nodeId) {
      if (!this.layout || !this.layout.nodeMap) return;
      const sid = String(nodeId || '');
      const node = this.layout.nodeMap.get(sid);
      if (!node) return;

      this.focusedNodeId = sid;
      this.selectNode(sid);
      this._applyFocusState(sid);

      const targetScale = Math.max(0.85, Math.min(this.transform.scale, 1.05));
      const rect = this.container.getBoundingClientRect();
      const targetX = (rect.width / 2) - (node.x + node.width / 2) * targetScale;
      const targetY = (rect.height / 2) - (node.y + node.height / 2) * targetScale;
      this.animateTransform(targetX, targetY, targetScale, 450);

      if (typeof navigator !== 'undefined' && typeof navigator.vibrate === 'function' && !this._prefersReducedMotion()) {
        try { navigator.vibrate(12); } catch (_) {}
      }

      this.emit('focus_change', { nodeId: sid, node });
    }

    clearFocusMode(fitWhole = false) {
      this.focusedNodeId = null;
      if (this.svg) {
        this.svg.classList.remove('kinship-focus-mode');
      }
      if (this.nodesLayer) {
        this.nodesLayer.querySelectorAll('.kinship-node').forEach(el => el.classList.remove('kinship-focus-active'));
      }
      if (this.linksLayer) {
        this.linksLayer.querySelectorAll('.kinship-link, .kinship-link-aura').forEach(el => el.classList.remove('kinship-focus-active'));
        this.linksLayer.querySelectorAll('.kinship-link-pulse').forEach(el => el.classList.remove('kinship-pulse-active'));
      }
      if (this.halosLayer) {
        this.halosLayer.querySelectorAll('.kinship-union-halo').forEach(el => el.classList.remove('kinship-focus-active'));
      }
      this.emit('focus_change', { nodeId: null, node: null });
      if (fitWhole) {
        this.fit('family', null, true);
      }
    }

    fitFocusedLineage(nodeId = null, animate = true) {
      if (!this.layout || !this.layout.nodeMap) return;
      const targetId = String(nodeId || this.options.rootId || '');
      const lineageIds = this.getFocusedLineageIds(targetId);
      if (lineageIds.size === 0) {
        this.fit('family', null, animate);
        return;
      }

      let minX = Infinity, maxX = -Infinity, minY = Infinity, maxY = -Infinity;
      this.layout.nodes.forEach(n => {
        if (lineageIds.has(String(n.id))) {
          minX = Math.min(minX, n.x);
          maxX = Math.max(maxX, n.x + n.width);
          minY = Math.min(minY, n.y);
          maxY = Math.max(maxY, n.y + n.height);
        }
      });
      if (minX === Infinity) {
        this.fit('family', null, animate);
        return;
      }

      const rect = this.container.getBoundingClientRect();
      const boundsW = Math.max(180, maxX - minX);
      const boundsH = Math.max(200, maxY - minY);
      const padX = 18;
      const padY = 26;
      const availW = Math.max(160, rect.width - padX * 2);
      const availH = Math.max(180, rect.height - padY * 2);
      let targetScale = Math.min(availW / boundsW, availH / boundsH);
      targetScale = Math.max(0.55, Math.min(targetScale, 1.05));

      const focusNode = this.layout.nodeMap.get(targetId);
      let targetX = padX + (availW - boundsW * targetScale) / 2 - minX * targetScale;
      let targetY = Math.max(24, (rect.height - boundsH * targetScale) / 2 - minY * targetScale);

      // If focused lineage is still wider than mobile screen at readable 0.55 scale, anchor horizontally on focusNode
      if (boundsW * targetScale > availW && focusNode) {
        targetX = (rect.width / 2) - (focusNode.x + focusNode.width / 2) * targetScale;
      }

      if (animate) {
        this.animateTransform(targetX, targetY, targetScale, 420);
      } else {
        this.transform.x = targetX;
        this.transform.y = targetY;
        this.transform.scale = targetScale;
        this.updateTransform();
      }
    }

    center(nodeId, targetScale = null) {
      if (!this.layout || !this.layout.nodeMap) return;
      let node = this.layout.nodeMap.get(String(nodeId));
      if (!node && Array.isArray(this.nodes)) {
        const rawTarget = this.nodes.find(n => String(n.id) === String(nodeId));
        const inLawSpouseId = rawTarget && (rawTarget.inlaw_spouse_id || (rawTarget.raw && rawTarget.raw.inlaw_spouse_id));
        if (inLawSpouseId && !this.expandedInLawSpouses.has(String(inLawSpouseId))) {
          this.expandedInLawSpouses.add(String(inLawSpouseId));
          this.render();
          node = this.layout.nodeMap.get(String(nodeId));
        }
      }
      if (!node) {
        node = this.layout.nodes.find(n => n.gen === 0) || this.layout.nodes[0];
      }
      if (!node) return;

      const rect = this.container.getBoundingClientRect();
      const scale = targetScale || Math.max(0.8, Math.min(this.transform.scale, 1.15));

      const targetX = (rect.width / 2) - (node.x + node.width / 2) * scale;
      const targetY = (rect.height / 2) - (node.y + node.height / 2) * scale;

      this.animateTransform(targetX, targetY, scale);
      this.highlight(node.id);
    }

    getConnectedFamilyIds(rootId) {
      if (!this.nodes || this.nodes.length === 0) return new Set();
      const map = new Map();
      this.nodes.forEach(n => map.set(String(n.id), n));
      const visited = new Set();
      const queue = [String(rootId)];
      visited.add(String(rootId));

      while (queue.length > 0) {
        const currId = queue.shift();
        const curr = map.get(currId);
        if (!curr) continue;

        const neighbors = [
          curr.fid, curr.mid,
          ...(curr.pids || []),
          ...this.nodes.filter(n => String(n.fid) === currId || String(n.mid) === currId).map(n => n.id)
        ].filter(Boolean).map(String);

        neighbors.forEach(nid => {
          if (!visited.has(nid) && map.has(nid)) {
            visited.add(nid);
            queue.push(nid);
          }
        });
      }
      return visited;
    }

    fit(target = 'family', scaleOverride = null, animate = true) {
      if (!this.layout || !this.layout.bounds || this.layout.bounds.width === 0) return;
      const rect = this.container.getBoundingClientRect();
      let bounds = this.layout.bounds;

      if (target === 'family' || (target !== 'all' && this.options.rootId)) {
        const rootId = String(target !== 'family' && target !== 'all' ? target : (this.options.rootId || '19'));
        const connectedIds = this.getConnectedFamilyIds(rootId);
        if (connectedIds.size > 0) {
          let minX = Infinity, maxX = -Infinity, minY = Infinity, maxY = -Infinity;
          this.layout.nodes.forEach(n => {
            if (connectedIds.has(String(n.id))) {
              minX = Math.min(minX, n.x);
              maxX = Math.max(maxX, n.x + n.width);
              minY = Math.min(minY, n.y);
              maxY = Math.max(maxY, n.y + n.height);
            }
          });
          if (minX !== Infinity) {
            bounds = {
              minX, maxX, minY, maxY,
              width: maxX - minX,
              height: maxY - minY
            };
          }
        }
      }

      const isCompact = typeof window !== 'undefined' && window.innerWidth < 768;
      const paddingLeft = isCompact ? 14 : 50;
      const paddingRight = isCompact ? 14 : 50;
      const paddingY = isCompact ? 20 : 50;
      const availableW = Math.max(180, rect.width - paddingLeft - paddingRight);
      const availableH = Math.max(200, rect.height - paddingY * 2);

      const scaleX = availableW / bounds.width;
      const scaleY = availableH / bounds.height;
      let targetScale = scaleOverride || Math.min(scaleX, scaleY);
      targetScale = Math.max(isCompact ? 0.36 : 0.32, Math.min(targetScale, 1.15));

      const targetX = paddingLeft + (availableW - bounds.width * targetScale) / 2 - bounds.minX * targetScale;
      const targetY = Math.max(35, (rect.height - bounds.height * targetScale) / 2 - bounds.minY * targetScale);

      if (animate) {
        this.animateTransform(targetX, targetY, targetScale);
      } else {
        this.transform.x = targetX;
        this.transform.y = targetY;
        this.transform.scale = targetScale;
        this.updateTransform();
      }
    }

    reset() {
      const rootId = this.options.rootId || (this.nodes[0] ? this.nodes[0].id : '19');
      this.center(rootId, 0.9);
    }

    zoom(inOrOut) {
      const rect = this.container.getBoundingClientRect();
      const cx = rect.width / 2;
      const cy = rect.height / 2;
      const factor = (inOrOut === true || inOrOut > 1) ? 1.25 : 0.8;
      const newScale = Math.max(0.25, Math.min(this.transform.scale * factor, 2.8));

      // Zoom centered on viewport center
      const newX = cx - (cx - this.transform.x) * (newScale / this.transform.scale);
      const newY = cy - (cy - this.transform.y) * (newScale / this.transform.scale);

      this.animateTransform(newX, newY, newScale);
    }

    highlight(nodeId) {
      this.highlightedNodeId = String(nodeId);
      document.querySelectorAll('.kinship-node').forEach(el => {
        if (el.dataset.id === String(nodeId)) {
          el.classList.add('kinship-highlighted');
          el.style.filter = 'url(#kinshipGlow)';
          setTimeout(() => {
            el.classList.remove('kinship-highlighted');
            if (!this.activeLineageTrace) el.style.filter = 'none';
          }, 3500);
        } else {
          el.classList.remove('kinship-highlighted');
        }
      });
    }

    animateTransform(targetX, targetY, targetScale, duration = 400) {
      this._cancelMotion();

      if (this._prefersReducedMotion() || duration <= 0) {
        this.transform.x = targetX;
        this.transform.y = targetY;
        this.transform.scale = targetScale;
        this.updateTransform();
        return;
      }

      const startX = this.transform.x;
      const startY = this.transform.y;
      const startScale = this.transform.scale;
      const startTime = performance.now();

      const easeOutCubic = t => 1 - Math.pow(1 - t, 3);

      const tick = (now) => {
        const elapsed = now - startTime;
        const progress = Math.min(1, elapsed / duration);
        const ease = easeOutCubic(progress);

        this.transform.x = startX + (targetX - startX) * ease;
        this.transform.y = startY + (targetY - startY) * ease;
        this.transform.scale = startScale + (targetScale - startScale) * ease;

        this.updateTransform();

        if (progress < 1) {
          this._animateRaf = requestAnimationFrame(tick);
        } else {
          this._animateRaf = null;
        }
      };
      this._animateRaf = requestAnimationFrame(tick);
    }

    // =========================================================================
    // 4. CINEMATIC LINEAGE TRACER ("Trace Lineage to Me")
    // =========================================================================
    traceLineage(targetId, rootUserId = null) {
      if (!this.layout || !this.layout.nodeMap) return;
      let startNode = this.layout.nodeMap.get(String(targetId));
      if (!startNode && Array.isArray(this.nodes)) {
        const rawTarget = this.nodes.find(n => String(n.id) === String(targetId));
        const inLawSpouseId = rawTarget && (rawTarget.inlaw_spouse_id || (rawTarget.raw && rawTarget.raw.inlaw_spouse_id));
        if (inLawSpouseId && !this.expandedInLawSpouses.has(String(inLawSpouseId))) {
          this.expandedInLawSpouses.add(String(inLawSpouseId));
          this.render();
          startNode = this.layout.nodeMap.get(String(targetId));
        }
      }
      if (!startNode) return;

      // Find root node (either passed rootUserId or generation 0 root)
      let endNodeId = rootUserId;
      if (!endNodeId) {
        const root = this.layout.nodes.find(n => n.gen === 0);
        endNodeId = root ? root.id : null;
      }
      if (!endNodeId || String(endNodeId) === String(targetId)) return;

      // BFS shortest path finder on family DAG
      const pathNodes = new Set();
      const queue = [[String(targetId)]];
      const visited = new Set([String(targetId)]);
      let shortestPath = null;

      while (queue.length > 0) {
        const path = queue.shift();
        const currentId = path[path.length - 1];

        if (String(currentId) === String(endNodeId)) {
          shortestPath = path;
          break;
        }

        const curr = this.layout.nodeMap.get(currentId);
        if (curr) {
          const neighbors = [...(curr.partners || []), curr.fid, curr.mid, ...(curr.children || [])].filter(Boolean);
          neighbors.forEach(nid => {
            const sid = String(nid);
            if (!visited.has(sid)) {
              visited.add(sid);
              queue.push([...path, sid]);
            }
          });
        }
      }

      if (shortestPath) {
        shortestPath.forEach(id => pathNodes.add(id));
        this.activeLineageTrace = shortestPath;

        // Apply dimming & glowing styles
        document.querySelectorAll('.kinship-node').forEach(el => {
          if (pathNodes.has(el.dataset.id)) {
            el.style.opacity = '1';
            el.style.filter = 'url(#kinshipGlow)';
            el.querySelector('.kinship-card-rect')?.setAttribute('stroke', '#fbbf24');
            el.querySelector('.kinship-card-rect')?.setAttribute('stroke-width', '2.5');
          } else {
            el.style.opacity = '0.22';
            el.style.filter = 'none';
          }
        });

        // Build set of connections along shortestPath for link illumination
        const pathPairs = new Set();
        for (let i = 0; i < shortestPath.length - 1; i++) {
          const a = String(shortestPath[i]);
          const b = String(shortestPath[i + 1]);
          pathPairs.add(`${a}->${b}`);
          pathPairs.add(`${b}->${a}`);
        }

        document.querySelectorAll('.kinship-link').forEach(el => {
          const from = el.getAttribute('data-from');
          const to = el.getAttribute('data-to');
          const isPartner = el.classList.contains('kinship-link-partner');

          let isOnPath = false;
          if (isPartner) {
            isOnPath = pathPairs.has(`${from}->${to}`) || (pathNodes.has(from) && pathNodes.has(to));
          } else {
            // Drop or parent_child to a path node
            if (pathNodes.has(to)) {
              isOnPath = true;
            } else if (pathNodes.has(from) && (el.classList.contains('kinship-link-trunk') || el.classList.contains('kinship-link-bus'))) {
              // Trunk and bus of an ancestor on the path
              isOnPath = true;
            }
          }

          if (isOnPath) {
            el.style.opacity = '1';
            el.setAttribute('stroke', '#fbbf24');
            el.setAttribute('stroke-width', '3.5');
            el.style.filter = 'url(#kinshipGlow)';
          } else {
            el.style.opacity = '0.2';
            el.setAttribute('stroke-width', '2');
            el.style.filter = 'none';
          }
        });
      }
    }

    clearLineageTrace() {
      this.activeLineageTrace = null;
      document.querySelectorAll('.kinship-node').forEach(el => {
        el.style.opacity = '1';
        el.style.filter = 'none';
        const isMale = el.querySelector('.kinship-card-rect')?.getAttribute('fill')?.includes('Male');
        el.querySelector('.kinship-card-rect')?.setAttribute('stroke', isMale ? 'rgba(59,130,246,0.45)' : 'rgba(236,72,153,0.45)');
        el.querySelector('.kinship-card-rect')?.setAttribute('stroke-width', '1.5');
      });
      document.querySelectorAll('.kinship-link').forEach(el => {
        el.style.opacity = '1';
        el.style.filter = 'none';
        if (el.classList.contains('kinship-link-partner')) {
          el.setAttribute('stroke', '#f43f5e');
          el.setAttribute('stroke-width', '2.5');
        } else {
          el.setAttribute('stroke', '#818cf8');
          el.setAttribute('stroke-width', '2.5');
        }
      });
    }

    traceKinshipPath(fromId, toId) {
      if (!fromId && !toId) return;
      const target = toId || fromId;
      const root = fromId && toId ? fromId : null;
      return this.traceLineage(target, root);
    }

    // =========================================================================
    // 5. EVENT BINDINGS (POINTER EVENTS, FOCAL PINCH, INERTIA, RESIZEOBSERVER)
    // =========================================================================
    bindEvents() {
      // Mouse Wheel Zoom anchored to mouse pointer
      this.svg.addEventListener('wheel', (e) => {
        e.preventDefault();
        this._cancelMotion();
        const rect = this.svg.getBoundingClientRect();
        const mouseX = e.clientX - rect.left;
        const mouseY = e.clientY - rect.top;

        const delta = -e.deltaY * 0.0018;
        const newScale = Math.max(0.25, Math.min(this.transform.scale * (1 + delta), 2.8));

        this.transform.x = mouseX - (mouseX - this.transform.x) * (newScale / this.transform.scale);
        this.transform.y = mouseY - (mouseY - this.transform.y) * (newScale / this.transform.scale);
        this.transform.scale = newScale;

        this.updateTransform();
      }, { passive: false });

      // Clicking empty canvas deselects active node and exits focus mode
      this.svg.addEventListener('click', (e) => {
        if (Date.now() < this._suppressNextClickUntil) return;
        if (!e.target.closest('.kinship-node')) {
          this.selectNode(null);
          if (this.focusedNodeId) {
            this.clearFocusMode(false);
          }
          if (!this.activeLineageTrace) {
            this.clearPathHighlight();
          }
        }
      });

      // Pause active lineage pulse animations when tab is hidden
      if (typeof document !== 'undefined') {
        this._visibilityHandler = () => {
          if (this.svg) {
            this.svg.classList.toggle('kinship-paused', Boolean(document.hidden));
          }
        };
        document.addEventListener('visibilitychange', this._visibilityHandler);
      }

      // iPad Stage Manager / Split-View / Orientation ResizeObserver
      this.initResizeObserver();

      // Pointer Events (with feature-flag rollback to legacy mouse+touch handlers)
      if (this.options.pointerGestures !== false && typeof window !== 'undefined' && 'PointerEvent' in window) {
        this.bindPointerEvents();
      } else {
        this.bindLegacyEvents();
      }
    }

    initResizeObserver() {
      const rect = this.container.getBoundingClientRect();
      this._lastContainerSize = { width: rect.width, height: rect.height };

      const handleResize = () => {
        if (this._resizeRaf) cancelAnimationFrame(this._resizeRaf);
        this._resizeRaf = requestAnimationFrame(() => {
          this._resizeRaf = null;
          if (!this.container || !this.svg) return;
          const nextRect = this.container.getBoundingClientRect();
          const newW = nextRect.width;
          const newH = nextRect.height;
          if (newW <= 0 || newH <= 0) return;

          const prev = this._lastContainerSize;
          this._lastContainerSize = { width: newW, height: newH };

          if (prev && prev.width > 0 && prev.height > 0) {
            // Preserve the focal world coordinate at container centre during Stage Manager / drawer resizes
            const scale = this.transform.scale || 1;
            const worldCX = (prev.width / 2 - this.transform.x) / scale;
            const worldCY = (prev.height / 2 - this.transform.y) / scale;
            this.transform.x = (newW / 2) - worldCX * scale;
            this.transform.y = (newH / 2) - worldCY * scale;
            this.updateTransform();
          } else if (newW <= 640) {
            this.fitFocusedLineage(this.options.rootId, false);
          } else {
            this.fit('family', null, false);
          }
        });
      };

      if (typeof ResizeObserver === 'function') {
        this._resizeObserver = new ResizeObserver(() => handleResize());
        this._resizeObserver.observe(this.container);
      } else if (typeof window !== 'undefined') {
        this._legacyResizeHandler = handleResize;
        window.addEventListener('resize', handleResize);
        window.addEventListener('orientationchange', handleResize);
      }
    }

    bindPointerEvents() {
      let dragOrigin = { x: 0, y: 0 };
      let transformOrigin = { x: 0, y: 0 };
      let hasDragged = false;
      let wasPinch = false;
      let pinchStart = null;
      let velocity = { vx: 0, vy: 0, lastX: 0, lastY: 0, lastTime: 0 };

      const preventSafariGesture = (e) => {
        if (e.cancelable) e.preventDefault();
      };
      this.svg.addEventListener('gesturestart', preventSafariGesture, { passive: false });
      this.svg.addEventListener('gesturechange', preventSafariGesture, { passive: false });
      this.svg.addEventListener('gestureend', preventSafariGesture, { passive: false });

      const startPinchFromPointers = () => {
        const pts = Array.from(this.activePointers.values());
        if (pts.length < 2) return;
        const rect = this.svg.getBoundingClientRect();
        const p0 = pts[0];
        const p1 = pts[1];
        pinchStart = {
          mid: {
            x: ((p0.x + p1.x) / 2) - rect.left,
            y: ((p0.y + p1.y) / 2) - rect.top
          },
          dist: Math.hypot(p1.x - p0.x, p1.y - p0.y),
          transform: { ...this.transform }
        };
        hasDragged = true;
        wasPinch = true;
        this.isDragging = false;
        // Capture both pointers once pinch starts so tracking survives leaving SVG bounds
        pts.forEach(p => {
          if (!p.captured && typeof this.svg.setPointerCapture === 'function') {
            try {
              this.svg.setPointerCapture(p.id);
              p.captured = true;
            } catch (_) {}
          }
        });
      };

      this.svg.addEventListener('pointerdown', (e) => {
        if (e.pointerType === 'mouse' && e.button !== 0) return;
        if (e.target.closest('button')) return;

        this._cancelMotion();
        const startedOnControl = Boolean(
          e.target.closest('.kinship-quick-add-btn, .kinship-quick-focus-btn, .kinship-node-remove-btn, .kinship-collapse-btn, .kinship-inlaw-btn, .kinship-dna-pop-trigger')
        );

        // Gotcha 1: NEVER call setPointerCapture on pointerdown so iOS Safari does not swallow taps on 44px controls
        this.activePointers.set(e.pointerId, {
          id: e.pointerId,
          x: e.clientX,
          y: e.clientY,
          startX: e.clientX,
          startY: e.clientY,
          captured: false,
          startedOnControl
        });

        if (this.activePointers.size === 1) {
          hasDragged = false;
          wasPinch = false;
          pinchStart = null;
          dragOrigin = { x: e.clientX, y: e.clientY };
          transformOrigin = { ...this.transform };
          velocity = { vx: 0, vy: 0, lastX: e.clientX, lastY: e.clientY, lastTime: performance.now() };
        } else if (this.activePointers.size === 2) {
          startPinchFromPointers();
        }
      });

      this.svg.addEventListener('pointermove', (e) => {
        const ptr = this.activePointers.get(e.pointerId);
        if (!ptr) return;
        ptr.x = e.clientX;
        ptr.y = e.clientY;

        if (this.activePointers.size >= 2 && pinchStart) {
          const pts = Array.from(this.activePointers.values());
          const p0 = pts[0];
          const p1 = pts[1];
          const rect = this.svg.getBoundingClientRect();
          const currMid = {
            x: ((p0.x + p1.x) / 2) - rect.left,
            y: ((p0.y + p1.y) / 2) - rect.top
          };
          const currDist = Math.hypot(p1.x - p0.x, p1.y - p0.y);
          const next = KinshipTree.computeFocalPinch(
            pinchStart.transform,
            pinchStart.mid,
            currMid,
            pinchStart.dist,
            currDist,
            0.25,
            2.8
          );
          this.transform.x = next.x;
          this.transform.y = next.y;
          this.transform.scale = next.scale;
          this.updateTransform();
          return;
        }

        if (this.activePointers.size === 1) {
          if (ptr.startedOnControl) return;
          const distFromStart = Math.hypot(e.clientX - ptr.startX, e.clientY - ptr.startY);
          if (!hasDragged) {
            if (distFromStart <= 8) return;
            hasDragged = true;
            this.isDragging = true;
            this.svg.style.cursor = 'grabbing';
            // Gotcha 1: Acquire pointer capture only AFTER exceeding the 8px drag threshold
            if (!ptr.captured && typeof this.svg.setPointerCapture === 'function') {
              try {
                this.svg.setPointerCapture(e.pointerId);
                ptr.captured = true;
              } catch (_) {}
            }
          }

          this.transform.x = transformOrigin.x + (e.clientX - dragOrigin.x);
          this.transform.y = transformOrigin.y + (e.clientY - dragOrigin.y);

          const now = performance.now();
          const dt = Math.max(1, now - velocity.lastTime);
          const instVx = (e.clientX - velocity.lastX) / dt;
          const instVy = (e.clientY - velocity.lastY) / dt;
          velocity.vx = velocity.vx * 0.4 + instVx * 0.6;
          velocity.vy = velocity.vy * 0.4 + instVy * 0.6;
          velocity.lastX = e.clientX;
          velocity.lastY = e.clientY;
          velocity.lastTime = now;

          this.updateTransform();
        }
      });

      const handlePointerEnd = (e) => {
        const ptr = this.activePointers.get(e.pointerId);
        if (!ptr) return;

        if (ptr.captured && typeof this.svg.releasePointerCapture === 'function') {
          try {
            if (!this.svg.hasPointerCapture || this.svg.hasPointerCapture(e.pointerId)) {
              this.svg.releasePointerCapture(e.pointerId);
            }
          } catch (_) {}
        }

        this.activePointers.delete(e.pointerId);

        if (hasDragged) {
          this._suppressNextClickUntil = Date.now() + 320;
        }

        // Transitioning 2 -> 1 pointers: re-baseline drag origin from remaining pointer to prevent pan jump
        if (this.activePointers.size === 1) {
          const remaining = Array.from(this.activePointers.values())[0];
          pinchStart = null;
          dragOrigin = { x: remaining.x, y: remaining.y };
          transformOrigin = { ...this.transform };
          velocity = { vx: 0, vy: 0, lastX: remaining.x, lastY: remaining.y, lastTime: performance.now() };
          return;
        }

        if (this.activePointers.size === 0) {
          this.isDragging = false;
          this.svg.style.cursor = 'grab';
          pinchStart = null;

          // Launch smooth pan inertia fling (skipped under reduced motion or after pinch)
          const speed = Math.hypot(velocity.vx, velocity.vy);
          if (hasDragged && !wasPinch && speed > 0.25 && !this._prefersReducedMotion()) {
            let vx = Math.max(-2.5, Math.min(2.5, velocity.vx)) * 16;
            let vy = Math.max(-2.5, Math.min(2.5, velocity.vy)) * 16;
            const step = () => {
              this.transform.x += vx;
              this.transform.y += vy;
              vx *= 0.91;
              vy *= 0.91;
              this.updateTransform();
              if (Math.hypot(vx, vy) > 0.2) {
                this._inertiaRaf = requestAnimationFrame(step);
              } else {
                this._inertiaRaf = null;
              }
            };
            this._inertiaRaf = requestAnimationFrame(step);
          }

          // Double-tap on a node enters tap-to-focus mode
          if (!hasDragged && e.type === 'pointerup' && !ptr.startedOnControl) {
            const nodeEl = e.target && e.target.closest ? e.target.closest('.kinship-node') : null;
            if (nodeEl) {
              const nid = String(nodeEl.getAttribute('data-id') || '');
              const now = Date.now();
              const isSameNode = this._lastTap.nodeId === nid;
              const isFastEnough = (now - this._lastTap.time) <= 320;
              const isCloseEnough = Math.hypot(e.clientX - this._lastTap.x, e.clientY - this._lastTap.y) <= 24;
              if (nid && isSameNode && isFastEnough && isCloseEnough) {
                this._lastTap = { time: 0, nodeId: null, x: 0, y: 0 };
                this._suppressNextClickUntil = now + 260;
                this.focusBranch(nid);
                return;
              }
              this._lastTap = { time: now, nodeId: nid, x: e.clientX, y: e.clientY };
              if (nid && this.container && typeof CustomEvent === 'function') {
                this.container.dispatchEvent(new CustomEvent('kinship:node-tap', {
                  detail: { nodeId: nid, pointerType: e.pointerType || 'mouse' }
                }));
              }
            }
          }
        }
      };

      this.svg.addEventListener('pointerup', handlePointerEnd);
      this.svg.addEventListener('pointercancel', handlePointerEnd);
    }

    bindLegacyEvents() {
      // Legacy Mouse + Touch Pan & Pinch-to-Zoom (kept for feature-flag rollback)
      this.svg.addEventListener('mousedown', (e) => {
        if (e.button !== 0 || e.target.closest('.kinship-node') || e.target.closest('button')) return;
        this.isDragging = true;
        this.svg.style.cursor = 'grabbing';
        this.dragStart = {
          x: e.clientX - this.transform.x,
          y: e.clientY - this.transform.y
        };
      });

      this._legacyMouseMove = (e) => {
        if (!this.isDragging) return;
        this.transform.x = e.clientX - this.dragStart.x;
        this.transform.y = e.clientY - this.dragStart.y;
        this.updateTransform();
      };
      this._legacyMouseUp = () => {
        if (this.isDragging) {
          this.isDragging = false;
          this.svg.style.cursor = 'grab';
        }
      };
      window.addEventListener('mousemove', this._legacyMouseMove);
      window.addEventListener('mouseup', this._legacyMouseUp);

      this.svg.addEventListener('touchstart', (e) => {
        if (e.touches.length === 1) {
          this.isDragging = true;
          this.dragStart = {
            x: e.touches[0].clientX - this.transform.x,
            y: e.touches[0].clientY - this.transform.y
          };
        } else if (e.touches.length === 2) {
          this.isDragging = false;
          this.initialPinchDistance = Math.hypot(
            e.touches[0].clientX - e.touches[1].clientX,
            e.touches[0].clientY - e.touches[1].clientY
          );
          this.initialPinchScale = this.transform.scale;
        }
      }, { passive: true });

      this.svg.addEventListener('touchmove', (e) => {
        if (e.cancelable) e.preventDefault();
        if (e.touches.length === 1 && this.isDragging) {
          this.transform.x = e.touches[0].clientX - this.dragStart.x;
          this.transform.y = e.touches[0].clientY - this.dragStart.y;
          this.updateTransform();
        } else if (e.touches.length === 2 && this.initialPinchDistance) {
          const currentDistance = Math.hypot(
            e.touches[0].clientX - e.touches[1].clientX,
            e.touches[0].clientY - e.touches[1].clientY
          );
          const ratio = currentDistance / this.initialPinchDistance;
          this.transform.scale = Math.max(0.25, Math.min(this.initialPinchScale * ratio, 2.8));
          this.updateTransform();
        }
      }, { passive: false });

      this.svg.addEventListener('touchend', () => {
        this.isDragging = false;
        this.initialPinchDistance = null;
      });
    }

    destroy() {
      this._cancelMotion();
      if (this._resizeRaf) {
        cancelAnimationFrame(this._resizeRaf);
        this._resizeRaf = null;
      }
      if (this._resizeObserver) {
        this._resizeObserver.disconnect();
        this._resizeObserver = null;
      }
      if (this._visibilityHandler && typeof document !== 'undefined') {
        document.removeEventListener('visibilitychange', this._visibilityHandler);
        this._visibilityHandler = null;
      }
      if (this._legacyResizeHandler && typeof window !== 'undefined') {
        window.removeEventListener('resize', this._legacyResizeHandler);
        window.removeEventListener('orientationchange', this._legacyResizeHandler);
        this._legacyResizeHandler = null;
      }
      if (this._legacyMouseMove && typeof window !== 'undefined') {
        window.removeEventListener('mousemove', this._legacyMouseMove);
        window.removeEventListener('mouseup', this._legacyMouseUp);
      }
      this.activePointers.clear();
    }

    // =========================================================================
    // 6. HIGH-RESOLUTION VECTOR & POSTER EXPORT
    // =========================================================================
    getLayoutBounds() {
      let minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;

      const nodes = (this.layout && this.layout.nodes && this.layout.nodes.length > 0)
        ? this.layout.nodes
        : (this.nodes || []);

      nodes.forEach(n => {
        const x = typeof n.x === 'number' ? n.x : 0;
        const y = typeof n.y === 'number' ? n.y : 0;
        const w = n.width || (this.layoutEngine ? this.layoutEngine.nodeWidth : 210);
        const h = n.height || (this.layoutEngine ? this.layoutEngine.nodeHeight : 205);
        minX = Math.min(minX, x);
        maxX = Math.max(maxX, x + w);
        minY = Math.min(minY, y);
        maxY = Math.max(maxY, y + h);
      });

      if (minX === Infinity || maxX === -Infinity) {
        minX = 0; minY = 0; maxX = 1200; maxY = 800;
      }

      const padding = 80;
      return {
        minX: minX - padding,
        minY: minY - padding,
        maxX: maxX + padding,
        maxY: maxY + padding,
        width: (maxX - minX) + (padding * 2),
        height: (maxY - minY) + (padding * 2)
      };
    }

    async inlineSvgImages(clonedSvg) {
      const images = Array.from(clonedSvg.querySelectorAll('image'));
      await Promise.all(images.map(async (img) => {
        const src = img.getAttribute('href') || img.getAttribute('xlink:href');
        if (!src || src.startsWith('data:')) return;

        try {
          const absUrl = src.startsWith('http')
            ? src
            : (window.location.origin + (src.startsWith('/') ? src : '/' + src));
          const response = await fetch(absUrl);
          if (response.ok) {
            const blob = await response.blob();
            const dataUrl = await new Promise((resolve) => {
              const reader = new FileReader();
              reader.onloadend = () => resolve(reader.result);
              reader.onerror = () => resolve(null);
              reader.readAsDataURL(blob);
            });
            if (dataUrl) {
              img.setAttribute('href', dataUrl);
              img.setAttribute('xlink:href', dataUrl);
            }
          }
        } catch (e) {
          // If fetch fails or CORS occurs, leave original or fallback to SVG initials
        }
      }));
    }

    prepareSvgForExport(clonedSvg) {
      if (!clonedSvg) return clonedSvg;
      clonedSvg.classList.remove(
        'kinship-focus-mode',
        'kinship-paused',
        'kinship-zoom-far',
        'kinship-zoom-mid',
        'kinship-zoom-near',
        'kinship-zoom-very-far'
      );
      clonedSvg.querySelectorAll('.kinship-heritage-bg, .kinship-quick-actions, .kinship-link-pulse').forEach(el => {
        el.remove();
      });
      clonedSvg.querySelectorAll('.kinship-dimmed, .kinship-focus-active, .kinship-pulse-active, .kinship-selected, .kinship-path-active').forEach(el => {
        el.classList.remove('kinship-dimmed', 'kinship-focus-active', 'kinship-pulse-active', 'kinship-selected', 'kinship-path-active');
      });
      return clonedSvg;
    }

    async exportSVG(filename = 'Family_Heritage_Tree.svg') {
      try {
        const bounds = this.getLayoutBounds();
        const clonedSvg = this.svg.cloneNode(true);
        clonedSvg.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
        clonedSvg.setAttribute('xmlns:xlink', 'http://www.w3.org/1999/xlink');
        this.prepareSvgForExport(clonedSvg);

        const viewport = clonedSvg.querySelector('.kinship-viewport');
        if (viewport) {
          viewport.setAttribute('transform', '');
        }

        await this.inlineSvgImages(clonedSvg);

        clonedSvg.setAttribute('viewBox', `${bounds.minX} ${bounds.minY} ${bounds.width} ${bounds.height}`);
        clonedSvg.setAttribute('width', bounds.width);
        clonedSvg.setAttribute('height', bounds.height);

        const bgRect = document.createElementNS('http://www.w3.org/2000/svg', 'rect');
        bgRect.setAttribute('x', bounds.minX);
        bgRect.setAttribute('y', bounds.minY);
        bgRect.setAttribute('width', bounds.width);
        bgRect.setAttribute('height', bounds.height);
        bgRect.setAttribute('fill', '#0b0f19');
        clonedSvg.insertBefore(bgRect, clonedSvg.firstChild);

        const svgData = new XMLSerializer().serializeToString(clonedSvg);
        const blob = new Blob([svgData], { type: 'image/svg+xml;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = filename;
        a.click();
        URL.revokeObjectURL(url);
      } catch (err) {
        console.error('exportSVG error:', err);
      }
    }

    async exportPNG(filename = 'Family_Heritage_Poster.png', scale = 2) {
      try {
        const bounds = this.getLayoutBounds();
        const clonedSvg = this.svg.cloneNode(true);
        clonedSvg.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
        clonedSvg.setAttribute('xmlns:xlink', 'http://www.w3.org/1999/xlink');
        this.prepareSvgForExport(clonedSvg);

        const viewport = clonedSvg.querySelector('.kinship-viewport');
        if (viewport) {
          viewport.setAttribute('transform', '');
        }

        await this.inlineSvgImages(clonedSvg);

        clonedSvg.setAttribute('viewBox', `${bounds.minX} ${bounds.minY} ${bounds.width} ${bounds.height}`);
        clonedSvg.setAttribute('width', bounds.width);
        clonedSvg.setAttribute('height', bounds.height);

        const bgRect = document.createElementNS('http://www.w3.org/2000/svg', 'rect');
        bgRect.setAttribute('x', bounds.minX);
        bgRect.setAttribute('y', bounds.minY);
        bgRect.setAttribute('width', bounds.width);
        bgRect.setAttribute('height', bounds.height);
        bgRect.setAttribute('fill', '#0b0f19');
        clonedSvg.insertBefore(bgRect, clonedSvg.firstChild);

        const svgData = new XMLSerializer().serializeToString(clonedSvg);
        const canvas = document.createElement('canvas');
        const ctx = canvas.getContext('2d');

        canvas.width = Math.ceil(bounds.width * scale);
        canvas.height = Math.ceil(bounds.height * scale);

        ctx.fillStyle = '#0b0f19';
        ctx.fillRect(0, 0, canvas.width, canvas.height);

        const svgBlob = new Blob([svgData], { type: 'image/svg+xml;charset=utf-8' });
        const url = URL.createObjectURL(svgBlob);
        const img = new Image();

        img.onload = () => {
          ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
          URL.revokeObjectURL(url);

          try {
            const pngUrl = canvas.toDataURL('image/png');
            const a = document.createElement('a');
            a.href = pngUrl;
            a.download = filename;
            a.click();
          } catch (e) {
            console.error('PNG export failed:', e);
          }
        };
        img.onerror = (e) => {
          console.error('Failed to load SVG Blob into Image for canvas rendering', e);
          URL.revokeObjectURL(url);
        };
        img.src = url;
      } catch (err) {
        console.error('exportPNG error:', err);
      }
    }

    escapeXML(str) {
      return String(str || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&apos;');
    }
  }

  // =========================================================================
  // 7. PURE STATIC HELPERS & DROP-IN BALKAN COMPATIBILITY SHIMS
  // =========================================================================
  KinshipTree.computeZoomTier = function(scale, prevTier = 'mid') {
    const s = Number(scale) || 1;
    if (prevTier === 'far') {
      if (s >= 1.14) return 'near';
      if (s >= 0.74) return 'mid';
      return 'far';
    }
    if (prevTier === 'near') {
      if (s < 0.66) return 'far';
      if (s < 1.06) return 'mid';
      return 'near';
    }
    if (s < 0.66) return 'far';
    if (s >= 1.14) return 'near';
    return 'mid';
  };

  KinshipTree.computeFocalPinch = function(startTransform, startMid, currMid, startDist, currDist, minScale = 0.25, maxScale = 2.8) {
    const baseScale = Number(startTransform && startTransform.scale) || 1;
    const ratio = startDist > 0 ? (currDist / startDist) : 1;
    const scale = Math.max(minScale, Math.min(maxScale, baseScale * ratio));
    const scaleRatio = scale / baseScale;
    const x = currMid.x - (startMid.x - (Number(startTransform && startTransform.x) || 0)) * scaleRatio;
    const y = currMid.y - (startMid.y - (Number(startTransform && startTransform.y) || 0)) * scaleRatio;
    return { x, y, scale };
  };

  KinshipTree.safeGradientCoords = function(x1, y1, x2, y2) {
    const nx1 = Number(x1) || 0;
    const ny1 = Number(y1) || 0;
    const nx2 = Number(x2) || 0;
    const ny2 = Number(y2) || 0;
    return {
      x1: nx1,
      y1: ny1,
      x2: Math.abs(nx2 - nx1) < 1 ? nx1 + 1 : nx2,
      y2: Math.abs(ny2 - ny1) < 1 ? ny1 + 1 : ny2
    };
  };

  KinshipTree.isPlaceholderAvatar = function(imgUrl) {
    if (!imgUrl) return true;
    const s = String(imgUrl).trim();
    if (s === '') return true;
    return /(?:^|\/)avatar[MF]\.png(?:\?.*)?$/i.test(s);
  };

  KinshipTree.getSeededAvatarPalette = function(memberId, isDeceased = false) {
    if (isDeceased) {
      return ['#475569', '#1e293b', '#e2e8f0'];
    }
    const palettes = [
      ['#4338ca', '#1e1b4b', '#e0e7ff'], // Royal Indigo
      ['#0f766e', '#042f2e', '#ccfbf1'], // Emerald Teal
      ['#b45309', '#451a03', '#fef3c7'], // Warm Amber Bronze
      ['#9d174d', '#500724', '#fce7f3'], // Plum Rose
      ['#0369a1', '#082f49', '#e0f2fe'], // Sapphire Cyan
      ['#9a3412', '#431407', '#ffedd5'], // Terracotta Gold
      ['#15803d', '#052e16', '#dcfce7'], // Forest Jade
      ['#991b1b', '#450a0a', '#fee2e2']  // Crimson Ochre
    ];
    const key = String(memberId || '0');
    let hash = 0;
    for (let i = 0; i < key.length; i++) {
      hash = ((hash << 5) - hash + key.charCodeAt(i)) | 0;
    }
    return palettes[Math.abs(hash) % palettes.length];
  };

  KinshipTree.extractInitials = function(nameL1, nameL2, fallbackName) {
    const clean = (s) => String(s || '').trim().replace(/[^a-zA-ZÀ-ÿ0-9\s-]/g, '');
    const p1 = clean(nameL1);
    const p2 = clean(nameL2);
    if (p1 && p2) {
      return (p1[0] + p2[0]).toUpperCase();
    }
    const parts = clean(p1 || fallbackName || 'R').split(/\s+/).filter(Boolean);
    if (parts.length >= 2) {
      return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
    }
    if (parts.length === 1 && parts[0].length >= 2) {
      return parts[0].slice(0, 2).toUpperCase();
    }
    return (parts[0] ? parts[0][0] : 'R').toUpperCase();
  };

  KinshipTree.action = { zoom: 'zoom', pan: 'pan' };
  KinshipTree.match = { boundary: 'fit' };
  KinshipTree.templates = {
    tommy: {},
    tommy_male: {},
    tommy_female: {}
  };

  KinshipTree.prototype.traceKinshipPath = function(fromId, toId) {
    const target = toId || fromId;
    const root = fromId && toId ? fromId : null;
    return this.traceLineage(target, root);
  };

  // Expose as global KinshipTree and drop-in FamilyTree
  KinshipTree.LayoutEngine = KinshipLayoutEngine;
  global.KinshipTree = KinshipTree;
  global.FamilyTree = KinshipTree;

})(typeof window !== 'undefined' ? window : this);
