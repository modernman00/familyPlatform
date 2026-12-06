import { useState, useEffect, useRef, useMemo } from 'preact/hooks';
import { formatElapsedMs, kinZipEdgeKey, findKinZipHintStep } from './arcadeEngine';
import { triggerHaptic } from './hooks/useSoundEffects';
import styles from './ArcadeShell.module.css';

export function KinZipGame({ puzzle, onProgress, onComplete, submitting, sound }) {
    const size = puzzle?.size || 6;
    const totalCells = size * size;
    const checkpoints = puzzle?.checkpoints || [];
    const walls = puzzle?.walls || [];

    const [path, setPath] = useState([]);
    const [hintsUsed, setHintsUsed] = useState(0);
    const [hintCell, setHintCell] = useState(null);
    const [elapsedMs, setElapsedMs] = useState(0);
    const [isDragging, setIsDragging] = useState(false);
    const [rippleNodeKey, setRippleNodeKey] = useState(null);
    const [wallHit, setWallHit] = useState(null);
    const [statusNote, setStatusNote] = useState('Start at dot 1, then tap or drag square by square (no diagonals) through 1 → 2 → 3… Go around thick gold walls and fill every square.');

    const startTimeRef = useRef(Date.now());
    const replayRef = useRef([]);
    const completedRef = useRef(false);
    const gridRef = useRef(null);
    const dragRafRef = useRef(null);
    const lastDragTargetRef = useRef('');
    const wallHitTimerRef = useRef(null);

    const wallSet = useMemo(() => {
        const s = new Set();
        walls.forEach(([r1, c1, r2, c2]) => {
            s.add(kinZipEdgeKey(r1, c1, r2, c2));
        });
        return s;
    }, [walls]);

    const cpMap = useMemo(() => {
        const m = new Map();
        checkpoints.forEach((cp) => m.set(`${cp.r},${cp.c}`, cp.num));
        return m;
    }, [checkpoints]);

    // Reset when puzzle changes
    useEffect(() => {
        setPath([]);
        setHintsUsed(0);
        setHintCell(null);
        setElapsedMs(0);
        setStatusNote('Start at dot 1, then tap or drag square by square (no diagonals) through 1 → 2 → 3… Go around thick gold walls and fill every square.');
        startTimeRef.current = Date.now();
        replayRef.current = [];
        completedRef.current = false;
    }, [puzzle?.seedKey, puzzle?.difficulty]);

    // Ensure drag state clears even if pointer is released outside the grid
    useEffect(() => {
        if (!isDragging) return undefined;
        const stopDrag = () => setIsDragging(false);
        window.addEventListener('pointerup', stopDrag);
        window.addEventListener('pointercancel', stopDrag);
        return () => {
            window.removeEventListener('pointerup', stopDrag);
            window.removeEventListener('pointercancel', stopDrag);
        };
    }, [isDragging]);

    // Live timer
    useEffect(() => {
        const id = window.setInterval(() => {
            if (!completedRef.current) {
                setElapsedMs(Date.now() - startTimeRef.current);
            }
        }, 250);
        return () => window.clearInterval(id);
    }, []);

    // Report progress % to Ghost / SSE Race bar
    useEffect(() => {
        const pct = Math.min(100, Math.round((path.length / totalCells) * 100));
        if (onProgress) onProgress(pct, elapsedMs);
    }, [path.length, totalCells]);

    const nextExpectedCheckpoint = useMemo(() => {
        let next = 1;
        for (const [r, c] of path) {
            if (cpMap.get(`${r},${c}`) === next) {
                next += 1;
            }
        }
        return next;
    }, [path, cpMap]);

    const checkCompletion = (nextPath) => {
        if (completedRef.current || nextPath.length !== totalCells) return;
        let expected = 1;
        for (const [r, c] of nextPath) {
            const num = cpMap.get(`${r},${c}`);
            if (num !== undefined) {
                if (num !== expected) return;
                expected += 1;
            }
        }
        if (expected <= checkpoints.length) return;

        completedRef.current = true;
        const finalMs = Date.now() - startTimeRef.current;
        setElapsedMs(finalMs);
        triggerHaptic(20);
        sound?.playVictory?.();
        setStatusNote('Brilliant! Every cell and dot connected!');
        if (onComplete) {
            onComplete({
                submission: { path: nextPath },
                elapsedMs: finalMs,
                movesCount: replayRef.current.length,
                hintsUsed,
                mistakesCount: 0,
                replay: replayRef.current,
            });
        }
    };

    const tryStepTo = (r, c) => {
        if (completedRef.current || submitting) return;
        setHintCell(null);

        const existingIdx = path.findIndex(([pr, pc]) => pr === r && pc === c);
        if (existingIdx !== -1) {
            if (existingIdx < path.length - 1) {
                const sliced = path.slice(0, existingIdx + 1);
                setPath(sliced);
                replayRef.current.push({ t: Date.now() - startTimeRef.current, op: 'back', len: sliced.length });
                triggerHaptic(10);
                sound?.playTap?.();
            }
            return;
        }

        if (path.length === 0) {
            if (cpMap.get(`${r},${c}`) !== 1) {
                setStatusNote('Start on dot 1 first.');
                triggerHaptic(18);
                sound?.playError?.();
                return;
            }
            const nextPath = [[r, c]];
            setPath(nextPath);
            setRippleNodeKey(`${r},${c}`);
            replayRef.current.push({ t: Date.now() - startTimeRef.current, r, c });
            triggerHaptic(14);
            sound?.playConnect?.(1);
            setStatusNote('Keep going — connect dot 2 next.');
            return;
        }

        const [lr, lc] = path[path.length - 1];
        if (Math.abs(r - lr) + Math.abs(c - lc) !== 1) {
            return; // Only orthogonal adjacent moves
        }
        if (wallSet.has(kinZipEdgeKey(lr, lc, r, c))) {
            setStatusNote('Blocked by a wall — route around it.');
            triggerHaptic(18);
            sound?.playError?.();
            const side = r < lr ? 'top' : r > lr ? 'bottom' : c < lc ? 'left' : 'right';
            setWallHit({ r: lr, c: lc, side });
            if (wallHitTimerRef.current) window.clearTimeout(wallHitTimerRef.current);
            wallHitTimerRef.current = window.setTimeout(() => setWallHit(null), 120);
            return;
        }

        const cellCp = cpMap.get(`${r},${c}`);
        if (cellCp !== undefined && cellCp !== nextExpectedCheckpoint) {
            setStatusNote(`Visit dot ${nextExpectedCheckpoint} before dot ${cellCp}.`);
            triggerHaptic(18);
            sound?.playError?.();
            return;
        }

        const nextPath = [...path, [r, c]];
        setPath(nextPath);
        replayRef.current.push({ t: Date.now() - startTimeRef.current, r, c });
        triggerHaptic(12);
        if (cellCp !== undefined) {
            setRippleNodeKey(`${r},${c}`);
            sound?.playConnect?.(cellCp);
        } else {
            sound?.playTap?.();
        }
        setStatusNote(
            nextPath.length === totalCells
                ? 'Grid filled!'
                : `${nextPath.length}/${totalCells} cells filled`
        );
        checkCompletion(nextPath);
    };

    const handlePointerMove = (e) => {
        if (!isDragging || !gridRef.current) return;
        const rect = gridRef.current.getBoundingClientRect();
        const x = e.clientX - rect.left;
        const y = e.clientY - rect.top;
        if (x < 0 || y < 0 || x >= rect.width || y >= rect.height) return;
        const c = Math.floor((x / rect.width) * size);
        const r = Math.floor((y / rect.height) * size);
        if (r < 0 || r >= size || c < 0 || c >= size) return;
        const targetKey = `${r},${c}`;
        if (lastDragTargetRef.current === targetKey) return;
        lastDragTargetRef.current = targetKey;
        if (dragRafRef.current) window.cancelAnimationFrame(dragRafRef.current);
        dragRafRef.current = window.requestAnimationFrame(() => {
            dragRafRef.current = null;
            tryStepTo(r, c);
        });
    };

    const handleUndo = () => {
        if (path.length === 0 || completedRef.current) return;
        const next = path.slice(0, -1);
        setPath(next);
        triggerHaptic(10);
        sound?.playTap?.();
    };

    const maxHints = 3;

    const handleReset = () => {
        if (completedRef.current) return;
        setPath([]);
        setHintCell(null);
        setStatusNote('Board reset. Start on dot 1.');
        triggerHaptic(10);
        sound?.playTap?.();
    };

    const handleHint = () => {
        if (completedRef.current) return;
        if (hintsUsed >= maxHints) {
            setStatusNote(`Maximum ${maxHints} hints used for this puzzle. You can do this!`);
            triggerHaptic(16);
            sound?.playError?.();
            return;
        }
        const nextStep = findKinZipHintStep(puzzle, path);
        if (nextStep) {
            const nextCount = hintsUsed + 1;
            setHintsUsed(nextCount);
            setHintCell(`${nextStep[0]},${nextStep[1]}`);
            tryStepTo(nextStep[0], nextStep[1]);
            const remaining = maxHints - nextCount;
            if (remaining > 0) {
                setStatusNote(`Hint applied (${remaining} hint${remaining === 1 ? '' : 's'} remaining).`);
            } else {
                setStatusNote('Hint applied (0 hints remaining).');
            }
        } else {
            setStatusNote('Try undoing a few steps — a dot or corner may be blocked.');
            triggerHaptic(16);
            sound?.playError?.();
        }
    };

    const pathIndexMap = useMemo(() => {
        const m = new Map();
        path.forEach(([r, c], idx) => m.set(`${r},${c}`, idx));
        return m;
    }, [path]);

    return (
        <div className={styles.gameBoardWrap}>
            <div className={styles.gameMetaRow}>
                <div className={styles.metaBadge}>
                    <i className="bi bi-stopwatch" aria-hidden="true" />
                    <span>{formatElapsedMs(elapsedMs)}</span>
                </div>
                <div className={styles.metaBadge}>
                    <span>{(puzzle?.difficulty || 'medium').toUpperCase()}</span>
                    <span>&bull;</span>
                    <span>{size}&times;{size}</span>
                </div>
                <div className={styles.metaBadge}>
                    <span>{path.length}/{totalCells} cells</span>
                </div>
            </div>

            <p className={styles.gameInstruction} aria-live="polite">{statusNote}</p>

            <div
                ref={gridRef}
                className={styles.zipGrid}
                style={{ gridTemplateColumns: `repeat(${size}, minmax(0, 1fr))` }}
                onPointerUp={() => setIsDragging(false)}
                onPointerLeave={() => setIsDragging(false)}
                onPointerMove={handlePointerMove}
                role="grid"
                aria-label={`KinZip ${size} by ${size} puzzle grid`}
            >
                {/* SVG Path Overlay */}
                {path.length > 1 && (
                    <svg
                        className={styles.zipSvgOverlay}
                        viewBox={`0 0 ${size * 100} ${size * 100}`}
                        preserveAspectRatio="none"
                        aria-hidden="true"
                    >
                        <polyline
                            fill="none"
                            stroke="url(#kinZipGrad)"
                            strokeWidth="34"
                            strokeLinecap="round"
                            strokeLinejoin="round"
                            points={path.map(([r, c]) => `${c * 100 + 50},${r * 100 + 50}`).join(' ')}
                        />
                        <defs>
                            <linearGradient id="kinZipGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                                <stop offset="0%" stopColor="#f59e0b" />
                                <stop offset="100%" stopColor="#dc2626" />
                            </linearGradient>
                        </defs>
                    </svg>
                )}

                {Array.from({ length: size }).map((_, r) =>
                    Array.from({ length: size }).map((__, c) => {
                        const key = `${r},${c}`;
                        const cpNum = cpMap.get(key);
                        const pIdx = pathIndexMap.get(key);
                        const isVisited = pIdx !== undefined;
                        const isHead = pIdx === path.length - 1 && path.length > 0;
                        const isHint = hintCell === key;

                        const wallTop = r > 0 && wallSet.has(kinZipEdgeKey(r, c, r - 1, c));
                        const wallBottom = r + 1 < size && wallSet.has(kinZipEdgeKey(r, c, r + 1, c));
                        const wallLeft = c > 0 && wallSet.has(kinZipEdgeKey(r, c, r, c - 1));
                        const wallRight = c + 1 < size && wallSet.has(kinZipEdgeKey(r, c, r, c + 1));
                        const isHitCell = wallHit && wallHit.r === r && wallHit.c === c;
                        const hasRipple = rippleNodeKey === key;

                        return (
                            <button
                                key={key}
                                type="button"
                                className={[
                                    styles.zipCell,
                                    isVisited ? styles.zipCellVisited : '',
                                    isHead ? styles.zipCellHead : '',
                                    isHint ? styles.zipCellHint : '',
                                    wallTop ? styles.wallTop : '',
                                    wallBottom ? styles.wallBottom : '',
                                    wallLeft ? styles.wallLeft : '',
                                    wallRight ? styles.wallRight : '',
                                    isHitCell && wallHit.side === 'top' ? styles.wallHitTop : '',
                                    isHitCell && wallHit.side === 'bottom' ? styles.wallHitBottom : '',
                                    isHitCell && wallHit.side === 'left' ? styles.wallHitLeft : '',
                                    isHitCell && wallHit.side === 'right' ? styles.wallHitRight : '',
                                ].filter(Boolean).join(' ')}
                                onPointerDown={(e) => {
                                    e.preventDefault();
                                    if (gridRef.current?.setPointerCapture && e.pointerId !== undefined) {
                                        try {
                                            gridRef.current.setPointerCapture(e.pointerId);
                                        } catch {
                                            // Ignore unsupported capture (e.g. synthetic test events)
                                        }
                                    }
                                    lastDragTargetRef.current = key;
                                    setIsDragging(true);
                                    tryStepTo(r, c);
                                }}
                                aria-label={`Row ${r + 1} Column ${c + 1}${cpNum ? `, Dot ${cpNum}` : ''}${isVisited ? ', visited' : ''}`}
                            >
                                {cpNum !== undefined && (
                                    <span className={styles.zipDotWrap}>
                                        {hasRipple && (
                                            <span
                                                className={styles.zipNodeRipple}
                                                onAnimationEnd={() => setRippleNodeKey(null)}
                                                aria-hidden="true"
                                            />
                                        )}
                                        <span className={`${styles.zipDot} ${isVisited ? styles.zipDotActive : ''}`}>
                                            {cpNum}
                                        </span>
                                    </span>
                                )}
                            </button>
                        );
                    })
                )}
            </div>

            <div className={styles.gameControls}>
                <button type="button" className={styles.ctrlBtn} onClick={handleUndo} disabled={path.length === 0 || submitting}>
                    <i className="bi bi-arrow-counterclockwise" aria-hidden="true" />
                    <span>Undo</span>
                </button>
                <button
                    type="button"
                    className={styles.ctrlBtn}
                    onClick={handleHint}
                    disabled={submitting || hintsUsed >= maxHints}
                    title={hintsUsed >= maxHints ? 'Maximum 3 hints reached' : `${maxHints - hintsUsed} hints remaining`}
                >
                    <i className="bi bi-lightbulb-fill" aria-hidden="true" />
                    <span>Hint ({maxHints - hintsUsed})</span>
                </button>
                <button type="button" className={styles.ctrlBtn} onClick={handleReset} disabled={path.length === 0 || submitting}>
                    <i className="bi bi-arrow-repeat" aria-hidden="true" />
                    <span>Reset</span>
                </button>
            </div>
        </div>
    );
}
