import { useState, useEffect, useRef, useMemo } from 'preact/hooks';
import gsap from 'gsap';
import { CanvasPhysicsEngine } from '@modernman00/shared-js-lib';
import { formatElapsedMs, triggerArcadeConfetti } from './arcadeEngine';
import { triggerHaptic } from './hooks/useSoundEffects';
import styles from './KinVaultGame.module.css';

const SPLASH_DIRS = [
    [0, 1],
    [1, 0],
    [0, -1],
    [-1, 0],
];

const SPECIAL_META = {
    key: { icon: '🔑', label: 'Golden Key' },
    star: { icon: '⭐', label: 'Star Emblem' },
    extra_1: { icon: '+1', label: 'Extra Shot (+1)' },
    extra_2: { icon: '+2', label: 'Double Extra Shot (+2)' },
};

const WORD_LADDER = [0, 140, 320, 560, 860, 1220, 1650, 2200];

function resolveOutcomeTier(score) {
    if (score >= 3400) return { label: 'Mythic Crown', icon: '👑' };
    if (score >= 2400) return { label: 'Royal Sovereign', icon: '💎' };
    if (score >= 1600) return { label: 'Gold Vault', icon: '🏆' };
    if (score >= 950) return { label: 'Silver Cache', icon: '✨' };
    return { label: 'Bronze Vault', icon: '🪙' };
}

function prefersReducedMotion() {
    if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
        return false;
    }
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

/**
 * Pure deterministic simulation over turns[] — mirrors FamilyArcadeService::validateAndScoreKinVault()
 * so client HUD, animations, and server verification stay 100% locked together.
 */
function evaluateVaultState(puzzle, turns, bonusDropSlots = []) {
    const empty = {
        shotsRemaining: puzzle?.baseShots || 10,
        powerShotsLeft: puzzle?.maxPowerShots || 2,
        keys: 0,
        stars: 0,
        megaUnlocked: false,
        vaultDropUnlocked: false,
        revealedMap: new Map(),
        revealedLetters: new Set(),
        columnCounts: { crown: 0, emerald: 0, compass: 0, lantern: 0, harp: 0 },
        rowsDone: 0,
        colsDone: 0,
        wordsDone: 0,
        megaWordsDone: 0,
        completedWordIds: new Set(),
        bonusDropPts: 0,
        score: 0,
    };
    if (!puzzle || !Array.isArray(puzzle.boardCells)) return empty;

    const cellMap = new Map();
    puzzle.boardCells.forEach((cell) => {
        cellMap.set(`${cell.r},${cell.c}`, cell);
    });

    let shotsRemaining = puzzle.baseShots || 10;
    let powerUsed = 0;
    let keys = 0;
    let stars = 0;
    let megaUnlocked = false;
    let overflowPts = 0;
    let prevRowsDone = 0;
    const revealedMap = new Map();
    const revealedLetters = new Set();
    const columnCounts = { crown: 0, emerald: 0, compass: 0, lantern: 0, harp: 0 };

    const applyCell = (cell, mult, source) => {
        if (!cell) return;
        revealedMap.set(`${cell.r},${cell.c}`, { ...cell, mult, source });
        revealedLetters.add(cell.letter);

        if (Object.prototype.hasOwnProperty.call(columnCounts, cell.token)) {
            const after = columnCounts[cell.token] + mult;
            columnCounts[cell.token] = Math.min(4, after);
            if (after > 4) {
                overflowPts += (after - 4) * 40;
            }
        }

        if (cell.special === 'key') keys += mult;
        else if (cell.special === 'star') stars += mult;
        else if (cell.special === 'extra_1') shotsRemaining += mult > 1 ? 2 : 1;
        else if (cell.special === 'extra_2') shotsRemaining += mult > 1 ? 3 : 2;
    };

    for (const turn of turns) {
        if (shotsRemaining <= 0) break;
        const coordKey = `${turn.r},${turn.c}`;
        if (revealedMap.has(coordKey)) continue;
        const cell = cellMap.get(coordKey);
        if (!cell) continue;

        const isPower = Boolean(turn.power) && powerUsed < (puzzle.maxPowerShots || 2);
        if (isPower) powerUsed += 1;

        shotsRemaining -= 1;
        applyCell(cell, isPower ? 2 : 1, isPower ? 'power' : 'pick');

        if (isPower) {
            for (const [dr, dc] of SPLASH_DIRS) {
                const nr = turn.r + dr;
                const nc = turn.c + dc;
                const nk = `${nr},${nc}`;
                if (nr >= 0 && nr < 6 && nc >= 0 && nc < 6 && !revealedMap.has(nk)) {
                    applyCell(cellMap.get(nk), 1, 'splash');
                    break;
                }
            }
        }

        if (!megaUnlocked && keys >= (puzzle.keysRequired || 3)) {
            megaUnlocked = true;
            shotsRemaining += 2;
        }

        const currRows = Math.min(...Object.values(columnCounts));
        if (currRows > prevRowsDone) {
            shotsRemaining += currRows - prevRowsDone;
            prevRowsDone = currRows;
        }
    }

    const completedWordIds = new Set();
    let wordsDone = 0;
    (puzzle.diamond?.words || []).forEach((wSpec) => {
        const allHit = wSpec.word.split('').every((ch) => revealedLetters.has(ch));
        if (allHit) {
            wordsDone += 1;
            completedWordIds.add(wSpec.id);
        }
    });

    let megaWordsDone = 0;
    if (megaUnlocked) {
        (puzzle.diamond?.megaLockWords || []).forEach((mw) => {
            if (mw.split('').every((ch) => revealedLetters.has(ch))) {
                megaWordsDone += 1;
            }
        });
    }

    const colsDone = Object.values(columnCounts).filter((v) => v >= 4).length;
    const rowsDone = Math.min(...Object.values(columnCounts));
    const buckets = puzzle.bonusDropBuckets || [300, 500, 850, 1400, 850, 500, 300];
    const bonusDropPts = stars >= (puzzle.starsRequired || 4)
        ? Math.min(4200, bonusDropSlots.reduce((sum, s) => sum + (buckets[s] || 0), 0))
        : 0;

    const baseFloor = puzzle.difficulty === 'easy' ? 300 : (puzzle.difficulty === 'hard' ? 500 : 400);
    const wordLadderPts = WORD_LADDER[Math.min(wordsDone, WORD_LADDER.length - 1)];
    const score = turns.length === 0
        ? 0
        : (
            baseFloor
            + wordLadderPts
            + colsDone * 220
            + rowsDone * 180
            + (megaUnlocked ? 200 + megaWordsDone * 180 : 0)
            + bonusDropPts
            + overflowPts
        );

    return {
        shotsRemaining,
        powerShotsLeft: Math.max(0, (puzzle.maxPowerShots || 2) - powerUsed),
        keys,
        stars,
        megaUnlocked,
        vaultDropUnlocked: stars >= (puzzle.starsRequired || 4),
        revealedMap,
        revealedLetters,
        columnCounts,
        rowsDone,
        colsDone,
        wordsDone,
        megaWordsDone,
        completedWordIds,
        bonusDropPts,
        score,
    };
}

function SovereignVaultGem3D({ powerArmed, wordsDone }) {
    const stageRef = useRef(null);
    const mountRef = useRef(null);
    const [webglOk, setWebglOk] = useState(true);
    const spinBoostRef = useRef(1);
    const pausedRef = useRef(false);

    useEffect(() => {
        spinBoostRef.current = powerArmed ? 3.2 : (1 + wordsDone * 0.25);
    }, [powerArmed, wordsDone]);

    useEffect(() => {
        const container = mountRef.current;
        const stageEl = stageRef.current;
        if (!container || typeof window === 'undefined' || prefersReducedMotion()) {
            setWebglOk(false);
            return undefined;
        }

        let cancelled = false;
        let renderer = null;
        let animId = 0;

        const handleVis = (ev) => {
            pausedRef.current = Boolean(ev?.skipped);
        };
        if (stageEl) {
            stageEl.addEventListener('contentvisibilityautostatechange', handleVis);
        }

        import('three')
            .then((THREE) => {
                if (cancelled || !mountRef.current) return;
                try {
                    const scene = new THREE.Scene();
                    const camera = new THREE.PerspectiveCamera(40, 1, 0.1, 50);
                    camera.position.set(0, 0.2, 3.2);

                    renderer = new THREE.WebGLRenderer({ alpha: true, antialias: true });
                    renderer.setSize(56, 56);
                    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
                    container.innerHTML = '';
                    container.appendChild(renderer.domElement);

                    scene.add(new THREE.AmbientLight(0xffffff, 0.9));
                    const goldLight = new THREE.DirectionalLight(0xfbbf24, 2.4);
                    goldLight.position.set(2, 3, 3);
                    scene.add(goldLight);

                    const gem = new THREE.Mesh(
                        new THREE.OctahedronGeometry(0.86, 0),
                        new THREE.MeshStandardMaterial({
                            color: 0xf59e0b,
                            emissive: 0x78350f,
                            metalness: 0.72,
                            roughness: 0.18,
                        })
                    );
                    const ring = new THREE.Mesh(
                        new THREE.TorusGeometry(1.15, 0.06, 10, 28),
                        new THREE.MeshStandardMaterial({
                            color: 0xfef3c7,
                            metalness: 0.85,
                            roughness: 0.2,
                        })
                    );
                    ring.rotation.x = Math.PI / 3;
                    scene.add(gem);
                    scene.add(ring);

                    const tick = () => {
                        if (cancelled) return;
                        animId = window.requestAnimationFrame(tick);
                        if (pausedRef.current) return;
                        const boost = spinBoostRef.current;
                        gem.rotation.y += 0.018 * boost;
                        gem.rotation.x += 0.008 * boost;
                        ring.rotation.z -= 0.012 * boost;
                        renderer.render(scene, camera);
                    };
                    tick();
                } catch {
                    setWebglOk(false);
                }
            })
            .catch(() => setWebglOk(false));

        return () => {
            cancelled = true;
            if (stageEl) {
                stageEl.removeEventListener('contentvisibilityautostatechange', handleVis);
            }
            if (animId) window.cancelAnimationFrame(animId);
            if (renderer && typeof renderer.dispose === 'function') {
                renderer.dispose();
            }
        };
    }, []);

    return (
        <div ref={stageRef} className={styles.gemStageRow}>
            <div className={styles.gemMount} aria-hidden="true">
                {webglOk ? (
                    <div ref={mountRef} style={{ width: '56px', height: '56px' }} />
                ) : (
                    <span style={{ fontSize: '1.6rem' }}>💎</span>
                )}
            </div>
            <div style={{ minWidth: 0 }}>
                <div className={styles.zoneTitle} style={{ fontSize: '0.86rem' }}>
                    {powerArmed ? '2× POWER SHOT ARMED!' : 'Sovereign Diamond Core'}
                </div>
                <div className={styles.zoneSub}>
                    {powerArmed
                        ? 'Next pick doubles tokens, specials & splashes an adjacent tile!'
                        : 'Reveal Golden Letters on the 6×6 Vault to light up intersecting words.'}
                </div>
            </div>
        </div>
    );
}

export function KinVaultGame({ puzzle, onProgress, onComplete, submitting, sound }) {
    const [turns, setTurns] = useState([]);
    const [powerArmed, setPowerArmed] = useState(false);
    const [sweepingCoord, setSweepingCoord] = useState(null);
    const [isLaunching, setIsLaunching] = useState(false);
    const [announcement, setAnnouncement] = useState(
        'Scan Row/Col Radar (✦ Specials, ● Letters) and tap a tile — or tap LAUNCH SHOT (GO). Arm 2× POWER SHOT to double Keys 🔑 & Stars ⭐!'
    );
    const [elapsedMs, setElapsedMs] = useState(0);
    const [bonusDialogOpen, setBonusDialogOpen] = useState(false);
    const [bonusDropSlots, setBonusDropSlots] = useState([]);
    const [dropFinished, setDropFinished] = useState(false);
    const [displayScore, setDisplayScore] = useState(0);

    const startTimeRef = useRef(Date.now());
    const completedSentRef = useRef(false);
    const dialogRef = useRef(null);
    const canvasRef = useRef(null);
    const physicsRef = useRef(null);
    const scoreTweenRef = useRef({ val: 0 });
    const prevUnlocksRef = useRef({ mega: false, drop: false, words: 0, rows: 0 });
    const orbSeqRef = useRef(0);
    const launchIntervalRef = useRef(0);
    const dropCloseTimerRef = useRef(0);
    const turnsRef = useRef([]);

    // Reset state whenever seed or difficulty changes
    useEffect(() => {
        if (launchIntervalRef.current) {
            window.clearInterval(launchIntervalRef.current);
            launchIntervalRef.current = 0;
        }
        if (dropCloseTimerRef.current) {
            window.clearTimeout(dropCloseTimerRef.current);
            dropCloseTimerRef.current = 0;
        }
        turnsRef.current = [];
        setTurns([]);
        setPowerArmed(false);
        setSweepingCoord(null);
        setIsLaunching(false);
        setBonusDialogOpen(false);
        setBonusDropSlots([]);
        setDropFinished(false);
        setDisplayScore(0);
        scoreTweenRef.current.val = 0;
        prevUnlocksRef.current = { mega: false, drop: false, words: 0, rows: 0 };
        completedSentRef.current = false;
        startTimeRef.current = Date.now();
        setElapsedMs(0);
        setAnnouncement('Scan Row/Col Radar (✦ Specials, ● Letters) and tap a tile — or tap LAUNCH SHOT (GO). Arm 2× POWER SHOT to double Keys 🔑 & Stars ⭐!');
        return () => {
            if (launchIntervalRef.current) window.clearInterval(launchIntervalRef.current);
            if (dropCloseTimerRef.current) window.clearTimeout(dropCloseTimerRef.current);
        };
    }, [puzzle?.seedKey, puzzle?.difficulty]);

    // Timer tick
    useEffect(() => {
        const timer = window.setInterval(() => {
            if (!completedSentRef.current) {
                setElapsedMs(Date.now() - startTimeRef.current);
            }
        }, 500);
        return () => window.clearInterval(timer);
    }, [puzzle?.seedKey, puzzle?.difficulty]);

    const state = useMemo(
        () => evaluateVaultState(puzzle, turns, bonusDropSlots),
        [puzzle, turns, bonusDropSlots]
    );

    // Animate score odometer smoothly with GSAP
    useEffect(() => {
        if (prefersReducedMotion() || typeof gsap === 'undefined') {
            setDisplayScore(state.score);
            return;
        }
        const tween = gsap.to(scoreTweenRef.current, {
            val: state.score,
            duration: 0.45,
            ease: 'power2.out',
            onUpdate: () => setDisplayScore(Math.round(scoreTweenRef.current.val)),
        });
        return () => tween.kill();
    }, [state.score]);

    // Celebrate milestone unlocks & progress callback
    useEffect(() => {
        const prev = prevUnlocksRef.current;
        if (state.megaUnlocked && !prev.mega) {
            sound?.playVaultUnlock?.();
            triggerHaptic([20, 40, 25]);
            setAnnouncement('🔓 3 Golden Keys! Mega Lock Vault UNLOCKED (+2 Extra Shots & +200 pts)!');
        } else if (state.vaultDropUnlocked && !prev.drop) {
            sound?.playVaultUnlock?.();
            triggerHaptic([20, 40, 25]);
            setAnnouncement('⭐ 4 Star Emblems! Physics Vault Drop Bonus UNLOCKED!');
        } else if (state.rowsDone > prev.rows) {
            sound?.playRowComplete?.();
            setAnnouncement(`✨ Horizontal Row Bonus! +1 Extra Shot & +180 pts!`);
        } else if (state.wordsDone > prev.words) {
            sound?.playRowComplete?.();
        }
        prevUnlocksRef.current = {
            mega: state.megaUnlocked,
            drop: state.vaultDropUnlocked,
            words: state.wordsDone,
            rows: state.rowsDone,
        };

        const totalBudget = Math.max(1, turns.length + state.shotsRemaining);
        const pct = turns.length === 0
            ? 0
            : Math.min(100, Math.round((turns.length / totalBudget) * 100));
        onProgress?.(pct, Date.now() - startTimeRef.current);
    }, [state, turns.length]);

    const allShotsSpent = state.shotsRemaining === 0 || state.revealedMap.size >= 36;
    const readyToSubmit = allShotsSpent && (!state.vaultDropUnlocked || dropFinished);

    // Submit final authoritative run when shots are spent and (if unlocked) Physics Drop completed
    useEffect(() => {
        if (!puzzle || !readyToSubmit || completedSentRef.current || turns.length === 0) return;
        completedSentRef.current = true;
        const finalElapsed = Math.max(800, Date.now() - startTimeRef.current);
        setElapsedMs(finalElapsed);
        triggerArcadeConfetti();
        onComplete?.({
            elapsedMs: finalElapsed,
            movesCount: turns.length,
            hintsUsed: 0,
            mistakesCount: 0,
            submission: {
                turns,
                bonusDropSlots,
            },
            replay: turns.map((t, idx) => ({
                step: idx + 1,
                r: t.r,
                c: t.c,
                power: Boolean(t.power),
            })),
        });
    }, [readyToSubmit, puzzle, turns, bonusDropSlots]);

    // Auto-open Bonus Vault Drop modal when all shots finish with 4+ stars
    useEffect(() => {
        if (allShotsSpent && state.vaultDropUnlocked && !dropFinished && !bonusDialogOpen) {
            setBonusDialogOpen(true);
        }
    }, [allShotsSpent, state.vaultDropUnlocked, dropFinished, bonusDialogOpen]);

    // Sync native <dialog> open/close safely
    useEffect(() => {
        const dlg = dialogRef.current;
        if (!dlg) return;
        if (bonusDialogOpen) {
            if (typeof dlg.showModal === 'function') {
                if (!dlg.open) dlg.showModal();
            } else {
                dlg.setAttribute('open', 'open');
            }
        } else if (dlg.open) {
            if (typeof dlg.close === 'function') dlg.close();
            else dlg.removeAttribute('open');
        }
    }, [bonusDialogOpen]);

    // CanvasPhysicsEngine setup inside Physics Vault Drop modal
    useEffect(() => {
        if (!bonusDialogOpen || prefersReducedMotion() || !canvasRef.current) return undefined;
        const canvas = canvasRef.current;
        const ctx = typeof canvas.getContext === 'function' ? canvas.getContext('2d') : null;
        if (!ctx) return undefined;

        const engine = new CanvasPhysicsEngine(canvas, {
            width: 420,
            height: 310,
            gravity: { x: 0, y: 0.28 },
            restitution: 0.72,
            friction: 0.992,
        });
        physicsRef.current = engine;

        // 4 staggered rows of glowing golden pegs
        for (let row = 0; row < 4; row++) {
            const cols = row % 2 === 0 ? 6 : 5;
            const spacing = 62;
            const startX = (420 - (cols - 1) * spacing) / 2;
            const y = 78 + row * 48;
            for (let c = 0; c < cols; c++) {
                engine.addStaticPeg(startX + c * spacing, y, 7, '#fbbf24');
            }
        }

        const buckets = puzzle?.bonusDropBuckets || [300, 500, 850, 1400, 850, 500, 300];
        let rafId = 0;
        let active = true;
        const settledIds = new Set();

        const loop = () => {
            if (!active) return;
            engine.step();
            engine.render();

            // Draw 7 bucket gates at the bottom
            const bw = 420 / buckets.length;
            ctx.save();
            buckets.forEach((pts, i) => {
                const bx = i * bw;
                ctx.fillStyle = i === 3 ? 'rgba(245, 158, 11, 0.28)' : 'rgba(30, 41, 59, 0.72)';
                ctx.fillRect(bx + 2, 266, bw - 4, 42);
                ctx.strokeStyle = i === 3 ? '#fbbf24' : '#475569';
                ctx.lineWidth = 1.5;
                ctx.strokeRect(bx + 2, 266, bw - 4, 42);
                ctx.fillStyle = i === 3 ? '#fef3c7' : '#e2e8f0';
                ctx.font = 'bold 11px system-ui, sans-serif';
                ctx.textAlign = 'center';
                ctx.fillText(`+${pts}`, bx + bw / 2, 291);
            });
            ctx.restore();

            // Settle orbs reaching bottom buckets
            for (const body of engine.bodies) {
                if (!settledIds.has(body.id) && body.y >= 264) {
                    settledIds.add(body.id);
                    const slotIdx = Math.min(buckets.length - 1, Math.max(0, Math.floor((body.x / 420) * buckets.length)));
                    engine.addParticleBurst(body.x, 268, 22, ['#fbbf24', '#10b981', '#f43f5e']);
                    sound?.playVaultUnlock?.();
                    setBonusDropSlots((prev) => {
                        if (prev.length >= 3) return prev;
                        const next = [...prev, slotIdx];
                        if (next.length === 3) {
                            dropCloseTimerRef.current = window.setTimeout(() => {
                                setDropFinished(true);
                                setBonusDialogOpen(false);
                            }, 550);
                        }
                        return next;
                    });
                }
            }

            rafId = window.requestAnimationFrame(loop);
        };
        rafId = window.requestAnimationFrame(loop);

        return () => {
            active = false;
            window.cancelAnimationFrame(rafId);
            physicsRef.current = null;
        };
    }, [bonusDialogOpen, puzzle?.bonusDropBuckets]);

    const handleDropOrbInLane = (laneIdx) => {
        if (bonusDropSlots.length >= 3 || dropFinished) return;
        const buckets = puzzle?.bonusDropBuckets || [300, 500, 850, 1400, 850, 500, 300];
        const engine = physicsRef.current;

        if (!engine || prefersReducedMotion()) {
            // Instant accessible/reduced-motion orb drop
            sound?.playPegBounce?.(laneIdx);
            const next = [...bonusDropSlots, laneIdx];
            setBonusDropSlots(next);
            if (next.length >= 3) {
                setDropFinished(true);
                setBonusDialogOpen(false);
            }
            return;
        }

        if (engine.bodies.length >= 3) return;
        orbSeqRef.current += 1;
        const orbNum = orbSeqRef.current;
        const bw = 420 / buckets.length;
        const deterministicJitter = (((orbNum + laneIdx) % 5) - 2) * 1.6;
        const x = bw * laneIdx + bw / 2 + deterministicJitter;
        let bounceCount = 0;
        engine.addCircle({
            id: `orb_${orbNum}`,
            x,
            y: 24,
            radius: 13,
            vx: (((orbNum % 3) - 1) * 0.45),
            vy: 1.5,
            color: '#fbbf24',
            emoji: '🪙',
            isDraggable: false,
            onCollision: () => {
                bounceCount += 1;
                if (bounceCount <= 4) {
                    sound?.playPegBounce?.(bounceCount + laneIdx);
                }
            },
        });
        sound?.playTap?.();
    };

    const fireCoordinate = (r, c) => {
        if (!puzzle || isLaunching || submitting) return;
        const liveState = evaluateVaultState(puzzle, turnsRef.current, bonusDropSlots);
        if (liveState.shotsRemaining <= 0 || liveState.revealedMap.size >= 36) return;
        const coordKey = `${r},${c}`;
        if (liveState.revealedMap.has(coordKey)) return;

        const usePower = powerArmed && liveState.powerShotsLeft > 0;
        const cell = puzzle.boardCells.find((item) => item.r === r && item.c === c);
        if (!cell) return;

        triggerHaptic(usePower ? [18, 30, 18] : 12);
        if (usePower) {
            sound?.playPowerCharge?.();
        } else {
            sound?.playConnect?.(turnsRef.current.length + 1);
        }

        const nextTurns = [...turnsRef.current, { r, c, power: usePower }];
        turnsRef.current = nextTurns;
        setPowerArmed(false);
        setTurns(nextTurns);

        const sp = SPECIAL_META[cell.special]?.label;
        setAnnouncement(
            `${usePower ? '⚡ 2× POWER SHOT ' : '🎯 '}Revealed ${cell.coord}: "${cell.letter}"`
            + (sp ? ` + ${sp}` : '')
            + (usePower ? ' (+ Splash neighbour!)' : '')
        );
    };

    const handleLaunchSpin = () => {
        if (!puzzle || isLaunching || allShotsSpent || submitting) return;
        const unrevealed = puzzle.boardCells.filter(
            (cell) => !state.revealedMap.has(`${cell.r},${cell.c}`)
        );
        if (unrevealed.length === 0) return;

        // Score unrevealed tiles heuristically so LAUNCH SHOT feels exciting & generous
        const neededChars = new Set();
        (puzzle.diamond?.words || []).forEach((wSpec) => {
            wSpec.word.split('').forEach((ch) => {
                if (!state.revealedLetters.has(ch)) neededChars.add(ch);
            });
        });

        const ranked = [...unrevealed].sort((a, b) => {
            const scoreCell = (cell) => {
                let s = neededChars.has(cell.letter) ? 4 : 0;
                if (cell.special !== 'none') s += 3;
                if ((state.columnCounts[cell.token] || 0) < 4) s += 2;
                return s;
            };
            return scoreCell(b) - scoreCell(a);
        });
        const topPool = ranked.slice(0, Math.min(4, ranked.length));
        const target = topPool[Math.floor(Math.random() * topPool.length)];

        if (prefersReducedMotion()) {
            fireCoordinate(target.r, target.c);
            return;
        }

        setIsLaunching(true);
        let tick = 0;
        const steps = 6;
        if (launchIntervalRef.current) window.clearInterval(launchIntervalRef.current);
        launchIntervalRef.current = window.setInterval(() => {
            const preview = unrevealed[Math.floor(Math.random() * unrevealed.length)];
            setSweepingCoord(`${preview.r},${preview.c}`);
            sound?.playSlotTick?.(tick);
            tick += 1;
            if (tick >= steps) {
                window.clearInterval(launchIntervalRef.current);
                launchIntervalRef.current = 0;
                setSweepingCoord(null);
                setIsLaunching(false);
                fireCoordinate(target.r, target.c);
            }
        }, 65);
    };

    const diamondWords = puzzle?.diamond?.words || [];
    const completedCellKeys = useMemo(() => {
        const set = new Set();
        diamondWords.forEach((w) => {
            if (state.completedWordIds.has(w.id)) {
                w.cells.forEach(([r, c]) => set.add(`${r},${c}`));
            }
        });
        return set;
    }, [diamondWords, state.completedWordIds]);

    if (!puzzle || puzzle.game !== 'kinvault' || !Array.isArray(puzzle.boardCells)) {
        return null;
    }

    const tokens = puzzle.tokens || [];
    const rowLabels = ['A', 'B', 'C', 'D', 'E', 'F'];
    const tier = resolveOutcomeTier(displayScore);
    const diamondGrid = puzzle.diamond?.grid || [];
    const megaLockWords = puzzle.diamond?.megaLockWords || [];

    return (
        <div className={styles.vaultWrap} data-testid="kinvault-arena">
            {/* Top Status Strip */}
            <div className={styles.hudStrip}>
                <div className={styles.hudCell}>
                    <span className={styles.hudLabel}>Vault Score</span>
                    <span className={styles.hudValue} data-testid="kinvault-score">
                        {displayScore.toLocaleString()} pts
                    </span>
                    <span className={styles.tierPill}>
                        <span aria-hidden="true">{tier.icon}</span> {tier.label}
                    </span>
                </div>
                <div className={styles.hudCell}>
                    <span className={styles.hudLabel}>Shots Left</span>
                    <span className={styles.hudValue} data-testid="kinvault-shots">
                        {state.shotsRemaining}
                    </span>
                    <span className={styles.zoneSub}>{state.powerShotsLeft} Power Shots ready</span>
                </div>
                <div className={styles.hudCell}>
                    <span className={styles.hudLabel}>Bonus Vault Unlocks</span>
                    <span className={styles.hudValue}>
                        🔑 {Math.min(3, state.keys)}/3 &bull; ⭐ {Math.min(4, state.stars)}/4
                    </span>
                    <span className={styles.zoneSub}>
                        {state.wordsDone}/{diamondWords.length} Words &bull; {state.colsDone}/5 Columns
                    </span>
                </div>
                <div className={styles.hudCell}>
                    <span className={styles.hudLabel}>Timer</span>
                    <span className={styles.hudValue}>{formatElapsedMs(elapsedMs)}</span>
                    <span className={styles.zoneSub}>{puzzle.diamond?.themeName || 'Royal Vault'}</span>
                </div>
            </div>

            {/* Live Combo Announcer */}
            <div
                className={`${styles.comboBanner} ${powerArmed || state.megaUnlocked || state.vaultDropUnlocked ? styles.comboBannerHot : ''}`}
                role="status"
                aria-live="polite"
            >
                <span>{announcement}</span>
                {state.vaultDropUnlocked && !dropFinished && (
                    <button
                        type="button"
                        className={styles.powerBtn}
                        onClick={() => setBonusDialogOpen(true)}
                    >
                        <span>⭐ Open Physics Vault Drop</span>
                    </button>
                )}
            </div>

            {/* 2-Row Responsive Console */}
            <div className={styles.consoleGrid}>
                {/* Zone 1: 3D Gem Core & 7x7 Diamond Crossword */}
                <section className={styles.zoneCard} aria-label="Diamond crossword vault">
                    <SovereignVaultGem3D powerArmed={powerArmed} wordsDone={state.wordsDone} />

                    <div className={styles.zoneHeader}>
                        <h2 className={styles.zoneTitle}>
                            <i className="bi bi-gem text-warning" aria-hidden="true" />
                            <span>Diamond Word Vault</span>
                        </h2>
                        <span className={styles.zoneSub}>
                            Ladder: {WORD_LADDER[Math.min(state.wordsDone, WORD_LADDER.length - 1)]} pts
                        </span>
                    </div>

                    <div className={styles.diamondBoard} role="group" aria-label="7 by 7 Diamond Crossword">
                        {diamondGrid.map((row, r) =>
                            row.map((letter, c) => {
                                const inDiamond = Math.abs(r - 3) + Math.abs(c - 3) <= 3;
                                if (!inDiamond) {
                                    return <div key={`${r}-${c}`} className={styles.diamondVoid} aria-hidden="true" />;
                                }
                                if (!letter) {
                                    return <div key={`${r}-${c}`} className={styles.diamondShell} aria-hidden="true" />;
                                }
                                const hit = state.revealedLetters.has(letter);
                                const wordDone = completedCellKeys.has(`${r},${c}`);
                                return (
                                    <div
                                        key={`${r}-${c}`}
                                        className={`${styles.diamondLetter} ${hit ? styles.diamondLetterHit : ''} ${wordDone ? styles.diamondLetterWordComplete : ''}`}
                                        aria-label={`${letter} ${hit ? 'matched' : 'unmatched'}`}
                                    >
                                        {letter}
                                    </div>
                                );
                            })
                        )}
                    </div>

                    <div className={styles.diamondWordChips}>
                        {diamondWords.map((wSpec) => {
                            const done = state.completedWordIds.has(wSpec.id);
                            return (
                                <span
                                    key={wSpec.id}
                                    className={`${styles.diamondWordChip} ${done ? styles.diamondWordChipDone : ''}`}
                                >
                                    {wSpec.word} {done ? '✓' : ''}
                                </span>
                            );
                        })}
                    </div>
                </section>

                {/* Zone 2: 6x6 Coordinate Grid Locker + Radar */}
                <section className={`${styles.zoneCard} ${styles.gridZone}`} aria-label="6 by 6 coordinate vault grid">
                    <div className={styles.zoneHeader}>
                        <h2 className={styles.zoneTitle}>
                            <i className="bi bi-grid-3x3-gap-fill text-warning" aria-hidden="true" />
                            <span>Coordinate Vault (A1–F6)</span>
                        </h2>
                        <span className={styles.zoneSub}>✦ Specials &bull; ● Word Letters</span>
                    </div>

                    <div className={styles.vaultGridWrap} role="group" aria-label="Vault Coordinates A1 to F6">
                        {/* Top-left corner */}
                        <div className={styles.radarHeader} aria-hidden="true">R/C</div>

                        {/* Column radar headers 1..6 */}
                        {[0, 1, 2, 3, 4, 5].map((c) => {
                            const clue = puzzle.colClues?.[c] || { specials: 0, wordLetters: 0 };
                            return (
                                <div key={`col-${c}`} className={styles.radarHeader} title={`Column ${c + 1}: ${clue.specials} specials, ${clue.wordLetters} key letters`}>
                                    <span>{c + 1}</span>
                                    <span className={styles.radarMeta}>✦{clue.specials} ●{clue.wordLetters}</span>
                                </div>
                            );
                        })}

                        {/* Rows A..F */}
                        {rowLabels.map((rowLbl, r) => {
                            const rClue = puzzle.rowClues?.[r] || { specials: 0, wordLetters: 0 };
                            return [
                                <div key={`row-${r}`} className={styles.radarHeader} title={`Row ${rowLbl}: ${rClue.specials} specials, ${rClue.wordLetters} key letters`}>
                                    <span>{rowLbl}</span>
                                    <span className={styles.radarMeta}>✦{rClue.specials}</span>
                                </div>,
                                ...[0, 1, 2, 3, 4, 5].map((c) => {
                                    const cell = puzzle.boardCells.find((item) => item.r === r && item.c === c);
                                    const rev = state.revealedMap.get(`${r},${c}`);
                                    const tok = tokens.find((t) => t.key === cell?.token);
                                    const spMeta = cell ? SPECIAL_META[cell.special] : null;
                                    const isSweeping = sweepingCoord === `${r},${c}`;

                                    return (
                                        <button
                                            key={`${r}-${c}`}
                                            type="button"
                                            disabled={Boolean(rev) || allShotsSpent || isLaunching || submitting}
                                            onClick={() => fireCoordinate(r, c)}
                                            className={`${styles.vaultTile} ${rev ? styles.vaultTileRevealed : ''} ${rev?.mult === 2 ? styles.vaultTilePowerHit : ''} ${isSweeping ? styles.vaultTileSweeping : ''}`}
                                            aria-label={
                                                rev
                                                    ? `${cell.coord} revealed: letter ${cell.letter}, ${tok?.label || ''}${spMeta ? ', ' + spMeta.label : ''}`
                                                    : `Fire shot at ${cell?.coord || ''}${powerArmed ? ' with 2x Power Shot' : ''}`
                                            }
                                        >
                                            {rev ? (
                                                <>
                                                    <span className={styles.tileLetter}>{cell.letter}</span>
                                                    <span className={styles.tileIcons}>
                                                        <span>{tok?.icon || '🪙'}</span>
                                                        {spMeta && <span>{spMeta.icon}</span>}
                                                    </span>
                                                </>
                                            ) : (
                                                <span className={styles.tileCoord}>{cell?.coord}</span>
                                            )}
                                        </button>
                                    );
                                }),
                            ];
                        })}
                    </div>

                    {/* Controls */}
                    {state.vaultDropUnlocked && !dropFinished && allShotsSpent ? (
                        <button
                            type="button"
                            className={styles.bonusCtaBtn}
                            onClick={() => setBonusDialogOpen(true)}
                        >
                            <span>⭐ PLAY PHYSICS VAULT DROP BONUS!</span>
                        </button>
                    ) : (
                        <div className={styles.actionBar}>
                            <button
                                type="button"
                                className={`${styles.powerBtn} ${powerArmed ? styles.powerBtnArmed : ''}`}
                                disabled={state.powerShotsLeft <= 0 || allShotsSpent || isLaunching || submitting}
                                aria-pressed={powerArmed}
                                onClick={() => {
                                    triggerHaptic(12);
                                    sound?.playTap?.();
                                    setPowerArmed((prev) => !prev);
                                }}
                            >
                                <span>⚡</span>
                                <span>2× POWER SHOT ({state.powerShotsLeft})</span>
                            </button>
                            <button
                                type="button"
                                className={styles.launchBtn}
                                disabled={allShotsSpent || isLaunching || submitting}
                                onClick={handleLaunchSpin}
                            >
                                <span>🎲</span>
                                <span>{isLaunching ? 'LOCKING ON…' : `LAUNCH SHOT (${state.shotsRemaining})`}</span>
                            </button>
                        </div>
                    )}
                </section>

                {/* Zone 3 (Bottom Full-Span): Crown Collection Columns & Mega Lock */}
                <section className={`${styles.zoneCard} ${styles.columnsZone}`} aria-label="Crown collection columns and Mega Lock vault">
                    <div className={styles.zoneHeader}>
                        <h2 className={styles.zoneTitle}>
                            <i className="bi bi-bar-chart-steps text-warning" aria-hidden="true" />
                            <span>Crown Columns &amp; Mega Lock Vault</span>
                        </h2>
                        <span className={styles.zoneSub}>+220/col &bull; +180/row &bull; 3 Keys Unlatch Mega Lock</span>
                    </div>

                    <div className={styles.columnsMegaSplit}>
                        <div className={styles.columnsBoard}>
                            {tokens.map((tok) => {
                                const count = state.columnCounts[tok.key] || 0;
                                return (
                                    <div key={tok.key} className={styles.tokenCol} aria-label={`${tok.label}: ${count} of 4`}>
                                        <div className={styles.tokenColHead}>
                                            <span aria-hidden="true">{tok.icon}</span>
                                            <span>{count}/4</span>
                                        </div>
                                        {[1, 2, 3, 4].map((tierIdx) => {
                                            const filled = count >= tierIdx;
                                            return (
                                                <div
                                                    key={tierIdx}
                                                    className={`${styles.tokenSlot} ${filled ? styles.tokenSlotFilled : ''}`}
                                                    style={filled ? { backgroundColor: tok.colour } : undefined}
                                                >
                                                    {filled ? '✓' : ''}
                                                </div>
                                            );
                                        })}
                                    </div>
                                );
                            })}

                            <div className={styles.rowBonusCol} aria-label="Horizontal row bonus triggers">
                                <span className={styles.rowBonusHead}>ROW</span>
                                {[1, 2, 3, 4].map((rowIdx) => {
                                    const done = state.rowsDone >= rowIdx;
                                    return (
                                        <span
                                            key={rowIdx}
                                            className={`${styles.rowBonusPill} ${done ? styles.rowBonusDone : ''}`}
                                        >
                                            {done ? '+180✓' : '? +1'}
                                        </span>
                                    );
                                })}
                            </div>
                        </div>

                        {/* Mega Lock Bonus Vault (Unlocked by 3 Golden Keys) */}
                        <div className={`${styles.megaLockBox} ${state.megaUnlocked ? styles.megaLockUnlocked : ''}`}>
                            <div className={styles.zoneHeader}>
                                <span className={styles.zoneTitle} style={{ fontSize: '0.84rem' }}>
                                    {state.megaUnlocked ? '🔓 Mega Lock UNLOCKED!' : `🔐 Mega Lock (${Math.min(3, state.keys)}/3 🔑)`}
                                </span>
                                <span className={styles.zoneSub}>+180 pts/word</span>
                            </div>
                            {megaLockWords.map((mw) => {
                                const done = mw.split('').every((ch) => state.revealedLetters.has(ch));
                                return (
                                    <div key={mw} className={styles.megaWordRow}>
                                        <div className={styles.megaLetters}>
                                            {mw.split('').map((ch, idx) => {
                                                const hit = state.revealedLetters.has(ch);
                                                return (
                                                    <span
                                                        key={idx}
                                                        className={`${styles.megaChar} ${hit ? styles.megaCharHit : ''}`}
                                                    >
                                                        {ch}
                                                    </span>
                                                );
                                            })}
                                        </div>
                                        <span className={`${styles.wordStatusTag} ${done && state.megaUnlocked ? styles.wordStatusComplete : ''}`}>
                                            {done ? (state.megaUnlocked ? '✓ +180' : 'Matched (Need 🔑)') : '+180'}
                                        </span>
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                </section>
            </div>

            {/* Native <dialog> for Interactive 60fps Physics Vault Drop Bonus */}
            <dialog
                ref={dialogRef}
                className={styles.vaultDialog}
                aria-labelledby="kinvault-drop-title"
                onCancel={(e) => {
                    if (!dropFinished) e.preventDefault();
                }}
            >
                <div className={styles.zoneHeader} style={{ marginBottom: '10px' }}>
                    <h2 id="kinvault-drop-title" className={styles.zoneTitle} style={{ fontSize: '1.08rem' }}>
                        ⭐ Interactive Physics Vault Drop ({bonusDropSlots.length}/3 Orbs)
                    </h2>
                    <span className={styles.tierPill}>
                        +{state.bonusDropPts.toLocaleString()} pts
                    </span>
                </div>
                <p className={styles.zoneSub} style={{ marginBottom: '10px', fontSize: '0.84rem' }}>
                    Choose a drop chute below to release 3 Golden Orbs through the pegs into the Sovereign Multiplier Buckets!
                </p>

                <canvas
                    ref={canvasRef}
                    width={420}
                    height={310}
                    className={styles.physicsCanvas}
                    aria-label="Physics Vault Drop pegboard"
                />

                <div className={styles.dropLanesRow} role="group" aria-label="Drop chute lanes">
                    {(puzzle.bonusDropBuckets || [300, 500, 850, 1400, 850, 500, 300]).map((pts, idx) => (
                        <button
                            key={idx}
                            type="button"
                            className={styles.dropLaneBtn}
                            disabled={bonusDropSlots.length >= 3 || dropFinished}
                            onClick={() => handleDropOrbInLane(idx)}
                            aria-label={`Drop orb in chute ${idx + 1} (${pts} points)`}
                        >
                            ⬇ {pts}
                        </button>
                    ))}
                </div>
            </dialog>
        </div>
    );
}
