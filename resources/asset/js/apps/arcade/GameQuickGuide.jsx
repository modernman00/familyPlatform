import { useState, useEffect } from 'preact/hooks';
import styles from './ArcadeShell.module.css';

export const GAME_QUICK_GUIDES = {
    kingrid: {
        headline: 'Mini Sudoku (1–5) with bigger/smaller arrows',
        steps: [
            {
                label: 'Tap & enter',
                text: 'Tap any blank square (red outline), then tap 1–5 below (or type 1–5 on your keyboard).',
            },
            {
                label: 'Read > and <',
                text: 'The open mouth always faces the BIGGER number (4 > 2). Vertical: ⌄ means top > bottom, ⌃ means bottom > top.',
            },
            {
                label: 'To win',
                text: 'Put 1–5 once in every row and column (no repeats) with every gold sign true.',
            },
        ],
        legend: [
            { token: '4 > 2', meaning: 'Left bigger' },
            { token: '1 < 3', meaning: 'Right bigger' },
            { token: '⌄', meaning: 'Top bigger' },
            { token: '⌃', meaning: 'Bottom bigger' },
        ],
    },
    kinzip: {
        headline: 'Draw one unbroken snake path through every square',
        steps: [
            {
                label: 'Start at 1',
                text: 'Tap or drag from dot 1 to neighbouring squares (up, down, left, or right — no diagonals).',
            },
            {
                label: 'Order & walls',
                text: 'Visit numbered dots in order (1 → 2 → 3…) and route around thick gold walls. Tap an earlier square to backtrack.',
            },
            {
                label: 'To win',
                text: 'Fill every single square on the board in one unbroken path.',
            },
        ],
    },
    kinword: {
        headline: 'Sort 16 words into 4 matching groups of 4',
        steps: [
            {
                label: 'Pick 4',
                text: 'Tap 4 words that share a hidden theme (e.g. 4 afternoon tea items or 4 cities).',
            },
            {
                label: 'Submit',
                text: 'Tap Submit Group. You have 4 hearts — if 3 of 4 match, you’ll get a “One away!” clue.',
            },
            {
                label: 'To win',
                text: 'Solve all 4 matching groups before losing your 4 hearts.',
            },
        ],
    },
    kinpulse: {
        headline: 'Watch, listen, and copy the flashing pad sequence',
        steps: [
            {
                label: 'Watch',
                text: 'Tap Start Sequence (or any pad) and watch which coloured squares light up and chime.',
            },
            {
                label: 'Repeat',
                text: 'Tap the exact same coloured squares back in the exact same order.',
            },
            {
                label: 'To win',
                text: 'Each round adds one more square — clear every round to win.',
            },
        ],
    },
    wordie: {
        headline: 'Guess the hidden 5-letter word in 6 tries',
        steps: [
            {
                label: 'Type 5 letters',
                text: 'Enter any 5-letter word on the keyboard and tap ENTER.',
            },
            {
                label: 'Use colours',
                text: 'Green = right letter & spot · Gold = in the word, wrong spot · Grey = not in the word.',
            },
            {
                label: 'To win',
                text: 'Guess the hidden family word within 6 tries.',
            },
        ],
        legend: [
            { token: 'Green', meaning: 'Right spot' },
            { token: 'Gold', meaning: 'Wrong spot' },
            { token: 'Grey', meaning: 'Not in word' },
        ],
    },
    cheeseboard: {
        headline: 'Place 1 Crown per row, column & colour (not Chess)',
        steps: [
            {
                label: 'How to tap',
                text: 'Tap a square ONCE for × (empty), TWICE for 👑 (Crown), THREE times to clear.',
            },
            {
                label: 'Territory rule',
                text: 'Place 1 👑 in every row, 1 in every column, and 1 in every coloured zone.',
            },
            {
                label: 'No touching',
                text: 'Crowns can NEVER touch each other — not even diagonally at corners!',
            },
        ],
        legend: [
            { token: '1× tap', meaning: 'Mark × empty' },
            { token: '2× tap', meaning: 'Place 👑 Crown' },
            { token: '3× tap', meaning: 'Clear square' },
        ],
    },
    chess: {
        headline: 'Classic 8×8 Chess — play White and checkmate the Black King',
        steps: [
            {
                label: 'Select piece',
                text: 'You play White (bottom). Tap any white piece to light up its legal moves, then tap a lit square.',
            },
            {
                label: 'Piece guide',
                text: 'Pawns go forward (capture diagonally) · Rooks straight · Bishops diagonally · Knights jump in an L · Queen goes any line.',
            },
            {
                label: 'To win',
                text: 'Trap the black King in Checkmate (under attack with no safe escape).',
            },
        ],
    },
    ayo: {
        headline: 'Traditional Yorùbá Ayò — sow seeds and capture on 4',
        steps: [
            {
                label: 'Sow seeds',
                text: 'You own the bottom 6 pits. Tap any pit with seeds to drop 1 seed per pit going anti-clockwise.',
            },
            {
                label: 'Capture on 4',
                text: 'If your LAST seed lands on the opponent’s top row and makes EXACTLY 4 seeds, you capture them (plus consecutive 4s behind it).',
            },
            {
                label: 'To win',
                text: 'First to capture 25 seeds wins. Fair play: never leave your opponent with 0 seeds if you can feed them.',
            },
        ],
        legend: [
            { token: 'Bottom 6', meaning: 'Your pits' },
            { token: '= 4 on top', meaning: 'Capture seeds' },
            { token: '25', meaning: 'Seeds to win' },
        ],
    },
    minesweeper: {
        headline: 'Clear every safe square using number clues to avoid mines',
        steps: [
            {
                label: 'Tap to dig',
                text: 'Tap a square to uncover it. Blank (0) squares automatically open safe neighbouring areas.',
            },
            {
                label: 'Read numbers',
                text: 'Each number (1–8) counts how many hidden mines touch that square across its 8 neighbours.',
            },
            {
                label: 'Flag & win',
                text: 'Use Flag 🚩 mode (or tap & hold on mobile) to mark mines. Uncover every safe square to win.',
            },
        ],
        legend: [
            { token: '1–8', meaning: 'Nearby mines' },
            { token: '🚩', meaning: 'Hold or Flag mode' },
        ],
    },
    kinmaths: {
        headline: 'Fast mental arithmetic & percentage rounds',
        steps: [
            {
                label: 'Read sum',
                text: 'Solve the mental arithmetic or percentage question shown on the card.',
            },
            {
                label: 'Tap answer',
                text: 'Choose 1 of the 4 answer buttons — faster accurate answers earn higher points.',
            },
            {
                label: 'To win',
                text: 'Complete all rounds with at least 50% correct to score on the Family Cup table.',
            },
        ],
    },
    kingeo: {
        headline: 'World affairs, strategic waterways & diplomacy trivia',
        steps: [
            {
                label: 'Read brief',
                text: 'Answer each world affairs, geography, trade route, or diplomatic institution question.',
            },
            {
                label: 'Unlock fact',
                text: 'Tap 1 of the 4 choices to reveal the short Diplomatic Brief explaining the answer.',
            },
            {
                label: 'Advance',
                text: 'Tap Next Question after each brief — complete all rounds to submit your score.',
            },
        ],
    },
    kinvault: {
        headline: 'Use radar clues to reveal letters, Keys & Stars for bonus drops',
        steps: [
            {
                label: 'Aim or GO',
                text: 'Scan Row/Col Radar (✦ Specials, ● Word Letters) and tap a tile — or tap LAUNCH SHOT (GO) to auto-aim.',
            },
            {
                label: '2× Power',
                text: 'Arm 2× POWER SHOT to double Keys/Stars/Crowns and splash-reveal a neighbour. Collect 3 Keys 🔑 (Mega Lock) & 4 Stars ⭐ (Bonus Drop).',
            },
            {
                label: 'To win',
                text: 'Letters light up the 7×7 Diamond Words & Crown Columns; spend all shots (and drop bonus orbs) to finish.',
            },
        ],
        legend: [
            { token: '✦', meaning: 'Specials in line' },
            { token: '●', meaning: 'Word letters' },
            { token: '🔑×3', meaning: 'Mega Lock +2 shots' },
            { token: '⭐×4', meaning: 'Pegboard Bonus' },
        ],
    },
};

export function GameQuickGuide({ gameSlug, gameName, hasStarted, onOpenDemo }) {
    const [expanded, setExpanded] = useState(!hasStarted);

    useEffect(() => {
        setExpanded(!hasStarted);
    }, [gameSlug]);

    const guide = GAME_QUICK_GUIDES[gameSlug];
    if (!guide) return null;

    const displayName = gameName || gameSlug;

    return (
        <section className={styles.quickGuideCard} aria-label={`Quick rules for ${displayName}`}>
            <div className={styles.quickGuideHeader}>
                <div className={styles.quickGuideTitleGroup}>
                    <span className={styles.quickGuideBadge}>
                        <i className="bi bi-compass-fill" aria-hidden="true" />
                        <span>HOW TO PLAY {displayName.toUpperCase()}</span>
                    </span>
                    <p className={styles.quickGuideHeadline}>{guide.headline}</p>
                </div>
                <div className={styles.quickGuideActions}>
                    <button
                        type="button"
                        className={styles.quickGuideToggleBtn}
                        onClick={() => setExpanded((v) => !v)}
                        aria-expanded={expanded}
                    >
                        <i className={`bi ${expanded ? 'bi-chevron-up' : 'bi-chevron-down'}`} aria-hidden="true" />
                        <span>{expanded ? 'Hide Guide' : 'Quick Rules'}</span>
                    </button>
                    <button
                        type="button"
                        className={styles.quickGuideDemoBtn}
                        onClick={onOpenDemo}
                    >
                        <i className="bi bi-play-fill" aria-hidden="true" />
                        <span>Step-by-Step Demo</span>
                    </button>
                </div>
            </div>

            {expanded && (
                <div className={styles.quickGuideBody}>
                    <ol className={styles.quickGuideSteps}>
                        {guide.steps.map((step, idx) => (
                            <li key={step.label} className={styles.quickGuideStep}>
                                <span className={styles.quickGuideStepNum} aria-hidden="true">{idx + 1}</span>
                                <div className={styles.quickGuideStepText}>
                                    <strong>{step.label}:</strong> {step.text}
                                </div>
                            </li>
                        ))}
                    </ol>

                    {Array.isArray(guide.legend) && guide.legend.length > 0 && (
                        <div className={styles.quickGuideLegend} aria-label={`${displayName} symbol key`}>
                            {guide.legend.map((item) => (
                                <span key={item.token} className={styles.quickGuideLegendPill}>
                                    <span className={styles.quickGuideLegendToken}>{item.token}</span>
                                    <span>{item.meaning}</span>
                                </span>
                            ))}
                        </div>
                    )}
                </div>
            )}
        </section>
    );
}
