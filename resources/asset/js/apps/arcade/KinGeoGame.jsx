import { useState, useEffect, useRef } from 'preact/hooks';
import { formatElapsedMs } from './arcadeEngine';
import { createGameSfx } from './hooks/useSoundEffects';
import styles from './ArcadeShell.module.css';

export function KinGeoGame({ puzzle, onProgress, onComplete, submitting, sound }) {
    const playArcadeSfx = createGameSfx(sound);
    const rounds = Array.isArray(puzzle?.rounds) ? puzzle.rounds : [];
    const totalRounds = rounds.length || 1;

    const [currentIndex, setCurrentIndex] = useState(0);
    const [answers, setAnswers] = useState([]);
    const [elapsedMs, setElapsedMs] = useState(0);
    const [selectedIdx, setSelectedIdx] = useState(null);
    const [showFact, setShowFact] = useState(false);

    const startTimeRef = useRef(Date.now());
    const completedRef = useRef(false);
    const replayRef = useRef([]);

    useEffect(() => {
        setCurrentIndex(0);
        setAnswers([]);
        setElapsedMs(0);
        setSelectedIdx(null);
        setShowFact(false);
        startTimeRef.current = Date.now();
        completedRef.current = false;
        replayRef.current = [];
    }, [puzzle?.seedKey, puzzle?.difficulty]);

    useEffect(() => {
        const id = window.setInterval(() => {
            if (!completedRef.current) {
                setElapsedMs(Date.now() - startTimeRef.current);
            }
        }, 250);
        return () => window.clearInterval(id);
    }, []);

    useEffect(() => {
        const pct = Math.min(100, Math.round((answers.length / totalRounds) * 100));
        if (onProgress) onProgress(pct, elapsedMs);
    }, [answers.length, totalRounds]);

    const currentRound = rounds[currentIndex] || null;

    const handleSelect = (optIdx) => {
        if (completedRef.current || submitting || selectedIdx !== null || !currentRound) return;
        setSelectedIdx(optIdx);
        setShowFact(true);
        playArcadeSfx('tap');
    };

    const handleNext = () => {
        if (selectedIdx === null || completedRef.current) return;
        const nextAnswers = [...answers, selectedIdx];
        replayRef.current.push({ t: Date.now() - startTimeRef.current, round: currentIndex + 1, choice: selectedIdx });
        setAnswers(nextAnswers);
        setSelectedIdx(null);
        setShowFact(false);

        if (currentIndex + 1 < totalRounds) {
            setCurrentIndex((i) => i + 1);
        } else {
            completedRef.current = true;
            const finalMs = Date.now() - startTimeRef.current;
            setElapsedMs(finalMs);
            playArcadeSfx('complete');
            if (onComplete) {
                onComplete({
                    submission: { answers: nextAnswers },
                    elapsedMs: finalMs,
                    movesCount: nextAnswers.length,
                    hintsUsed: 0,
                    mistakesCount: 0,
                    replay: replayRef.current,
                });
            }
        }
    };

    const handleReset = () => {
        setCurrentIndex(0);
        setAnswers([]);
        setElapsedMs(0);
        setSelectedIdx(null);
        setShowFact(false);
        startTimeRef.current = Date.now();
        completedRef.current = false;
        replayRef.current = [];
    };

    if (!currentRound) {
        return <p className={styles.gameInstruction}>Loading Geo-Politics briefing…</p>;
    }

    return (
        <div className={styles.gameBoardWrap}>
            <div className={styles.gameMetaRow}>
                <div className={styles.metaBadge}>
                    <i className="bi bi-stopwatch" aria-hidden="true" />
                    <span>{formatElapsedMs(elapsedMs)}</span>
                </div>
                <div className={styles.metaBadge}>
                    <i className="bi bi-globe-europe-africa" aria-hidden="true" />
                    <span>{currentRound.region || 'World Affairs'}</span>
                </div>
                <div className={styles.metaBadge}>
                    <span>Round {Math.min(currentIndex + 1, totalRounds)}/{totalRounds}</span>
                </div>
            </div>

            <p className={styles.gameInstruction}>Pick 1 of the 4 answers below to reveal the Diplomatic Brief, then tap Next Question.</p>

            <div className={styles.quizCard}>
                <div className={styles.quizPromptGeo}>{currentRound.prompt}</div>
                <div className={styles.quizOptionsStack}>
                    {(currentRound.options || []).map((opt, idx) => (
                        <button
                            key={idx}
                            type="button"
                            className={`${styles.quizOptionBtn} ${styles.quizOptionBtnFull} ${selectedIdx === idx ? styles.quizOptionBtnSelected : ''}`}
                            onClick={() => handleSelect(idx)}
                            disabled={submitting || completedRef.current || selectedIdx !== null}
                        >
                            {opt}
                        </button>
                    ))}
                </div>

                {showFact && currentRound.fact && (
                    <div className={styles.quizFactBox} role="status">
                        <div className="fw-bold mb-1">
                            <i className="bi bi-lightbulb-fill text-warning me-1" aria-hidden="true" />
                            Diplomatic Brief
                        </div>
                        <p className="mb-2 small">{currentRound.fact}</p>
                        <button
                            type="button"
                            className={`${styles.ctrlBtn} ${styles.ctrlBtnPrimary}`}
                            onClick={handleNext}
                        >
                            <span>{currentIndex + 1 < totalRounds ? 'Next Question' : 'Submit Answers'}</span>
                            <i className="bi bi-arrow-right" aria-hidden="true" />
                        </button>
                    </div>
                )}
            </div>

            <div className={styles.gameControls}>
                <button
                    type="button"
                    className={styles.ctrlBtn}
                    onClick={handleReset}
                    disabled={submitting}
                    title="Restart KinGeo"
                >
                    <i className="bi bi-arrow-counterclockwise" aria-hidden="true" />
                    <span>Restart</span>
                </button>
            </div>
        </div>
    );
}
