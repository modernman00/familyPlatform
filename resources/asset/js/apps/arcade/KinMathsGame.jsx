import { useState, useEffect, useRef } from 'preact/hooks';
import { formatElapsedMs } from './arcadeEngine';
import { createGameSfx } from './hooks/useSoundEffects';
import styles from './ArcadeShell.module.css';

export function KinMathsGame({ puzzle, onProgress, onComplete, submitting, sound }) {
    const playArcadeSfx = createGameSfx(sound);
    const rounds = Array.isArray(puzzle?.rounds) ? puzzle.rounds : [];
    const totalRounds = rounds.length || 1;

    const [currentIndex, setCurrentIndex] = useState(0);
    const [answers, setAnswers] = useState([]);
    const [streak, setStreak] = useState(0);
    const [elapsedMs, setElapsedMs] = useState(0);
    const [selectedOpt, setSelectedOpt] = useState(null);

    const startTimeRef = useRef(Date.now());
    const completedRef = useRef(false);
    const replayRef = useRef([]);

    useEffect(() => {
        setCurrentIndex(0);
        setAnswers([]);
        setStreak(0);
        setElapsedMs(0);
        setSelectedOpt(null);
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

    const handlePick = (opt) => {
        if (completedRef.current || submitting || selectedOpt !== null || !currentRound) return;
        setSelectedOpt(opt);
        playArcadeSfx('tap');

        const nextAnswers = [...answers, opt];
        replayRef.current.push({ t: Date.now() - startTimeRef.current, round: currentIndex + 1, value: opt });

        window.setTimeout(() => {
            setSelectedOpt(null);
            setAnswers(nextAnswers);
            setStreak((s) => s + 1);

            if (currentIndex + 1 < totalRounds) {
                setCurrentIndex((i) => i + 1);
            } else if (!completedRef.current) {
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
        }, 180);
    };

    const handleReset = () => {
        setCurrentIndex(0);
        setAnswers([]);
        setStreak(0);
        setElapsedMs(0);
        setSelectedOpt(null);
        startTimeRef.current = Date.now();
        completedRef.current = false;
        replayRef.current = [];
    };

    if (!currentRound) {
        return <p className={styles.gameInstruction}>Loading KinMaths challenge…</p>;
    }

    return (
        <div className={styles.gameBoardWrap}>
            <div className={styles.gameMetaRow}>
                <div className={styles.metaBadge}>
                    <i className="bi bi-stopwatch" aria-hidden="true" />
                    <span>{formatElapsedMs(elapsedMs)}</span>
                </div>
                <div className={styles.metaBadge}>
                    <span>Round {Math.min(currentIndex + 1, totalRounds)}/{totalRounds}</span>
                </div>
                <div className={styles.metaBadge}>
                    <span>⚡ {streak} answered</span>
                </div>
            </div>

            <p className={styles.gameInstruction}>Tap the right answer from the 4 choices below — speed and accuracy both boost your Family Cup score.</p>

            <div className={styles.quizCard}>
                <div className={styles.quizEyebrow}>Quick Mental Arithmetic</div>
                <div className={styles.quizPromptMaths}>{currentRound.prompt}</div>
                <div className={styles.quizOptionsGrid}>
                    {(currentRound.options || []).map((opt) => (
                        <button
                            key={opt}
                            type="button"
                            className={`${styles.quizOptionBtn} ${selectedOpt === opt ? styles.quizOptionBtnSelected : ''}`}
                            onClick={() => handlePick(opt)}
                            disabled={submitting || completedRef.current}
                        >
                            {opt}
                        </button>
                    ))}
                </div>
            </div>

            <div className={styles.gameControls}>
                <button
                    type="button"
                    className={styles.ctrlBtn}
                    onClick={handleReset}
                    disabled={submitting}
                    title="Restart KinMaths"
                >
                    <i className="bi bi-arrow-counterclockwise" aria-hidden="true" />
                    <span>Restart</span>
                </button>
            </div>
        </div>
    );
}
