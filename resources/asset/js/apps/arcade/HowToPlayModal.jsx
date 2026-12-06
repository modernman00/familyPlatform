import { useState, useEffect, useRef } from 'preact/hooks';
import { playArcadeSfx } from './arcadeEngine';
import styles from './ArcadeShell.module.css';

const GAME_GUIDES = {
    kinzip: {
        name: 'KinZip',
        subtitle: 'Draw one path through every square',
        rules: [
            'Start at dot 1, then tap or drag to the next square (up, down, left or right — no diagonals).',
            'Visit the numbered dots in order (1 → 2 → 3…) and go around the thick gold walls.',
            'Fill every single square on the board to win!',
        ],
        strategyTips: [
            { icon: 'bi-box-arrow-in-down-left', title: 'Corner Traps First', desc: 'Any cell in a corner has only two valid exits. If a wall blocks one, the path is 100% forced.' },
            { icon: 'bi-border-style', title: 'Route Around Thick Walls', desc: 'Gold walls block straight lines. Always plan corridor turns before wandering into the open centre.' },
            { icon: 'bi-slash-circle', title: 'No Isolated Islands', desc: 'Never draw a segment that leaves a solitary empty square surrounded by walls and lines — it becomes unvisitable.' },
            { icon: 'bi-arrow-left-right', title: 'Work Backwards from Dots', desc: 'If the forward path seems ambiguous, trace backwards from the next target dot to spot where it must arrive.' },
        ],
        proTip: 'Think of KinZip as a snake filling a labyrinth: the walls are your guides, not obstacles.',
        totalSteps: 9,
        intervalMs: 1800,
    },
    kingrid: {
        name: 'KinGrid',
        subtitle: 'Mini Sudoku (1–5) with bigger / smaller arrows',
        rules: [
            'Tap an empty square (red outline), then tap a number 1–5 below (or type 1–5 on your keyboard).',
            'Every row across and column down must contain 1 to 5 once — no repeats allowed!',
            'Follow the > and < signs: the wide open mouth ALWAYS points to the BIGGER number (4 > 2). Vertical: ⌄ means top > bottom, ⌃ means bottom > top.',
        ],
        symbolLegend: [
            { token: '4 > 2', meaning: 'Left is bigger than right' },
            { token: '1 < 3', meaning: 'Left is smaller than right' },
            { token: '⌄', meaning: 'Top is bigger than bottom' },
            { token: '⌃', meaning: 'Bottom is bigger than top' },
        ],
        strategyTips: [
            { icon: 'bi-bullseye', title: 'Spot Guaranteed Clues First', desc: 'Look for 2 > [?] (must be 1) or 4 < [?] (must be 5) — instant free numbers without guessing.' },
            { icon: 'bi-123', title: 'Remember 1 and 5 Limits', desc: '1 is the smallest (it can never sit on the wide open side of > or <); 5 is the biggest (never on the pointy side).' },
            { icon: 'bi-grid-3x3', title: 'Finish Almost-Full Lines', desc: 'Check any row or column with 4 numbers filled — the missing 5th number must go in the last blank square.' },
            { icon: 'bi-arrows-angle-expand', title: 'Follow Chains of Signs', desc: 'In chains like A < B < C, A can never be 4 or 5, C can never be 1 or 2, and B is trapped in the middle.' },
        ],
        proTip: 'In a 5×5 grid, 1 and 5 have the tightest rules. Always check the signs first before placing middle numbers!',
        totalSteps: 7,
        intervalMs: 2100,
    },
    kinword: {
        name: 'KinWord',
        subtitle: 'Group 16 words into 4 matching sets of 4',
        rules: [
            'Look for 4 words that belong together (for example: 4 Sunday roast items, or 4 seaside towns).',
            'Tap those 4 words to highlight them in gold, then tap Submit.',
            'Find all 4 groups before you lose your 4 hearts! (Tip: if 3 of 4 match, we will tell you!)',
        ],
        strategyTips: [
            { icon: 'bi-intersect', title: 'Spot Multiple Overlaps', desc: 'Certain words are deliberate decoys that fit two groups. Identify at least 3 candidates per theme before submitting.' },
            { icon: 'bi-heart-half', title: 'Three-of-Four Alerts', desc: 'If the banner says "One away!", don\'t throw away all 4 words — swap out only the single weakest link.' },
            { icon: 'bi-puzzle', title: 'Compound Word Patterns', desc: 'Watch for words that share a prefix or suffix (for example, words that follow "TEA": Tea bag, Tea cup, Tea pot, Tea spoon).' },
            { icon: 'bi-funnel', title: 'Eliminate the Obvious', desc: 'Solving just one straightforward group shrinks the remaining board from 16 to 12 words, making tough connections obvious.' },
        ],
        proTip: 'Never guess four random words on turn 1. Take 20 seconds to survey the whole grid for subtle wordplay themes.',
        totalSteps: 10,
        intervalMs: 1850,
    },
    kinpulse: {
        name: 'KinPulse',
        subtitle: 'Watch, listen & copy the pattern',
        rules: [
            'Tap Start Sequence (or any square) and watch the coloured squares light up.',
            'Copy the exact same pattern by tapping the squares in the same order.',
            'Each round adds one more square to remember — finish all rounds to win!',
        ],
        strategyTips: [
            { icon: 'bi-music-note-beamed', title: 'Rhythmic Chunking', desc: 'Group the sequence into pairs or triplets (like a phone number) instead of trying to hold 8 disconnected numbers.' },
            { icon: 'bi-soundwave', title: 'Pitch & Height Mapping', desc: 'High musical tones belong to the upper rows, while low resonant tones belong to the bottom pads.' },
            { icon: 'bi-hand-index-thumb', title: 'Spatial Staging', desc: 'Keep your thumb or pointer hovering over the quadrant where the current pattern sequence starts.' },
            { icon: 'bi-lightning-charge', title: 'Watch the Spring Surge', desc: 'The multi-stage kinetic pulse and shockwave ring give unmistakable visual cues for exact timing.' },
        ],
        proTip: 'Sing or say the numbers or colours out loud as they flash — dual audio-visual memory boosts recall by 40%!',
        totalSteps: 10,
        intervalMs: 1850,
    },
    wordie: {
        name: 'Wordie',
        subtitle: 'Guess the 5-letter family word in 6 tries',
        rules: [
            'Type a 5-letter word and tap Enter.',
            'Green tiles mean the letter is correct and in the right spot.',
            'Gold tiles mean the letter is in the word, but in a different position.',
            'Grey tiles mean the letter is not in the word at all.',
        ],
        symbolLegend: [
            { token: 'Green', meaning: 'Right letter & spot' },
            { token: 'Gold', meaning: 'In word, wrong spot' },
            { token: 'Grey', meaning: 'Not in the word' },
        ],
        strategyTips: [
            { icon: 'bi-alphabet', title: 'Start with 3 Vowels', desc: 'Use strong opener words like SHARE, HEART, or CLOUD to test the most common vowels and consonants right away.' },
            { icon: 'bi-keyboard', title: 'Track On-Screen Keys', desc: 'The keyboard highlights letters in real-time. Never reuse a grey letter you have already eliminated!' },
            { icon: 'bi-lightning', title: 'Information Over Guessing', desc: 'On turn 2, don\'t rush to solve. Test 5 completely new letters to cut down possibilities.' },
            { icon: 'bi-gem', title: 'Family Themes', desc: 'Many daily words celebrate family life, celebrations, heirlooms, and British heritage.' },
        ],
        proTip: 'A green letter is anchored; use your next turns to probe the remaining unknown spots!',
        totalSteps: 6,
        intervalMs: 1950,
    },
    cheeseboard: {
        name: 'Cheeseboard (Queens)',
        subtitle: 'Crown Territory Puzzle (Not Chess!)',
        rules: [
            'Tap a square once for × (empty marker), twice for 👑 (Crown), and three times to clear.',
            'Place exactly 1 Crown in every row and 1 Crown in every column.',
            'Place exactly 1 Crown in every coloured territory region.',
            'Crowns CANNOT touch each other in any direction — not even diagonally!',
        ],
        symbolLegend: [
            { token: '1× tap', meaning: 'Mark × (ruled out)' },
            { token: '2× tap', meaning: 'Place 👑 Crown' },
            { token: '3× tap', meaning: 'Clear square' },
        ],
        strategyTips: [
            { icon: 'bi-x-circle', title: 'Mark × Early and Often', desc: 'Crossing out impossible squares instantly narrows down where crowns MUST be placed.' },
            { icon: 'bi-cone-striped', title: 'The Diagonal Halo Rule', desc: 'Whenever you place a Crown, immediately place × in all 8 surrounding squares.' },
            { icon: 'bi-palette', title: 'Hunt Tiny Colour Regions', desc: 'If a colour region has only 1 or 2 squares, focus there first — the crown is almost forced!' },
            { icon: 'bi-shield-shaded', title: 'Row & Col Scans', desc: 'If a row has only one uncrossed square left, the crown must go there!' },
        ],
        proTip: 'Cheeseboard is a Queens territorial deduction game, not traditional chess. Corner every crown into its own space.',
        totalSteps: 7,
        intervalMs: 2000,
    },
    chess: {
        name: 'Family Chess',
        subtitle: 'Checkmate the opposing King on the classical 8×8 board',
        rules: [
            'White moves first. Tap any piece to see its valid legal destination squares.',
            'Pawns move forward 1 square (or 2 on their first move) and capture diagonally.',
            'Knights jump in an L-shape; Bishops slide diagonally; Rooks slide straight; Queens slide in any direction.',
            'Deliver Checkmate to the enemy King while protecting your own from capture!',
        ],
        strategyTips: [
            { icon: 'bi-bullseye', title: 'Control the Centre (d4, e4, d5, e5)', desc: 'Pieces in the centre command the most squares and launch attacks into enemy lines.' },
            { icon: 'bi-shield-check', title: 'Develop Knights & Bishops Early', desc: 'Bring your minor pieces out before launching forward Queen attacks.' },
            { icon: 'bi-crown', title: 'Pawn Promotion Sovereignty', desc: 'Marching a pawn to the 8th rank promotes it directly to a Queen with a crown.' },
            { icon: 'bi-eye', title: 'Look for Checks & Forks', desc: 'Knights excel at simultaneous attacks on the enemy King and Queen.' },
        ],
        proTip: 'Always check if your opponent has placed your King in check before planning counter-strikes.',
        totalSteps: 8,
        intervalMs: 1950,
    },
    ayo: {
        name: 'Ayò Olópon',
        subtitle: 'The Revered Yorùbá Board Game of Kings',
        rules: [
            'The board has 12 pits (6 South, 6 North) with 4 seeds each (48 seeds total).',
            'On your turn, choose any pit on your side and sow seeds anti-clockwise, dropping 1 per pit.',
            'If a pit holds 12 or more seeds, skip your starting pit as you lap around.',
            'Capture seeds when your final seed lands on the opponent’s side and makes EXACTLY 4 seeds (jẹ mẹ́rin)!',
            'Chain captures: Any consecutive pits immediately behind it with 4 seeds are also captured.',
            'Do not starve your opponent: You must sow seeds to feed them if their side is empty.',
        ],
        symbolLegend: [
            { token: 'Bottom 6', meaning: 'Your pits (South)' },
            { token: '= 4 on top', meaning: 'Capture seeds' },
            { token: '25 seeds', meaning: 'Target to win' },
        ],
        strategyTips: [
            { icon: 'bi-gem', title: 'Hunt 3-Seed Pits (Ojú Mẹ́ta)', desc: 'Pits with 3 seeds are primed for capture — calculate when your sowing hand will land on them.' },
            { icon: 'bi-arrow-left-right', title: 'Build Accumulator Pits (Ọlọ́kọ)', desc: 'Hoard 10 to 14 seeds in a home pit to lap the board and trigger mass chain captures.' },
            { icon: 'bi-shield-shaded', title: 'Guard Against Chain Raids', desc: 'Avoid leaving multiple consecutive pits on your side with 3 seeds where an opponent can harvest 8 or 12 seeds in one turn.' },
            { icon: 'bi-heart-fill', title: 'Honour the Starvation Rule', desc: 'In Yorùbá custom, starving an opponent is illegal. Always leave an open seed pathway.' },
        ],
        proTip: 'Ọlọ́gbọ́n l’ó ń ta Ayò — Wisdom and foresight guide the true champion. 25 seeds guarantees victory!',
        totalSteps: 8,
        intervalMs: 2100,
    },
    minesweeper: {
        name: 'Minesweeper',
        subtitle: 'Uncover all safe squares without hitting a mine',
        rules: [
            'Tap a square to reveal what is underneath.',
            'Numbers tell you how many hidden mines touch that square (1 to 8).',
            'On mobile, tap & hold any square (or switch to Flag 🚩 mode above the board) to mark suspected mines.',
            'Clear all safe squares across the 8×8 grid to win!',
        ],
        symbolLegend: [
            { token: '1–8', meaning: 'Mines touching this square' },
            { token: '0 / blank', meaning: 'Auto-opens safe area' },
            { token: '🚩', meaning: 'Hold or Flag mode' },
        ],
        strategyTips: [
            { icon: 'bi-phone', title: 'Mobile Quick-Flagging', desc: 'Use the Reveal ⛏️ / Flag 🚩 toggle right above the grid, or press and hold any unopened square for 0.4s to drop a flag.' },
            { icon: 'bi-shield-check', title: 'The "1-1" Flat Wall Pattern', desc: 'When two 1s sit against a flat unopened wall, the 3rd square out is 100% safe to click.' },
            { icon: 'bi-diagram-2', title: 'The "1-2" Edge Clue', desc: 'When a 1 and a 2 sit side-by-side on an edge, the mine is always under the square touching the 2.' },
            { icon: 'bi-water', title: 'Zero Cascade Rewards', desc: 'Hitting an empty 0 square clears a whole cluster automatically — use that open ground to expand safely.' },
        ],
        proTip: 'Never guess unless mathematically forced. Scan numbers that touch their exact quota of flags.',
        totalSteps: 8,
        intervalMs: 1900,
    },
    kinmaths: {
        name: 'KinMaths',
        subtitle: 'Sharp mental arithmetic & percentage sprints',
        rules: [
            'Read each arithmetic or percentage question carefully.',
            'Tap the correct answer from the 4 choices as fast as you can.',
            'Complete all rounds accurately to earn Family Cup speed & accuracy points!',
        ],
        strategyTips: [
            { icon: 'bi-percent', title: 'Anchor on 10%', desc: 'For percentages like 20% or 25%, find 10% (divide by 10) or a quarter (divide by 4) first.' },
            { icon: 'bi-lightning', title: 'Last-Digit Check', desc: 'For multiplication, check the units digit first (e.g. 14 × 7 ends in 8) to eliminate wrong options instantly.' },
            { icon: 'bi-stopwatch', title: 'Steady Pace', desc: 'Accuracy counts! At least 50% must be correct to qualify, and faster completion boosts your score.' },
        ],
        proTip: 'Break tricky multiplications into tens and ones: 16 × 12 = (16 × 10) + (16 × 2) = 192.',
        totalSteps: 5,
        intervalMs: 2000,
    },
    kingeo: {
        name: 'KinGeo',
        subtitle: 'Geo-Politics, diplomacy & world affairs',
        rules: [
            'Read each world affairs, maritime trade, or diplomatic institution question.',
            'Select your answer and read the Diplomatic Brief to learn the context.',
            'Tap Next Question to advance and submit your Family Cup score at the end!',
        ],
        strategyTips: [
            { icon: 'bi-globe-europe-africa', title: 'Know Key Institutions', desc: 'Remember the headquarters of major bodies: AU (Addis Ababa), ICJ (The Hague), ECHR (Strasbourg).' },
            { icon: 'bi-compass', title: 'Strategic Waterways', desc: 'Major global trade chokepoints include Hormuz, Malacca, Suez, and Bab-el-Mandeb.' },
            { icon: 'bi-book', title: 'Read Every Brief', desc: 'Each round includes a concise diplomatic fact so every game builds your world affairs mastery.' },
        ],
        proTip: 'Eliminate options from the wrong continent or era first before locking in your answer.',
        totalSteps: 5,
        intervalMs: 2000,
    },
    kinvault: {
        name: 'KinVault Royale',
        subtitle: '2× Power Shots, Coordinate Radar, Diamond Words & Physics Vault Drop',
        rules: [
            'Use the Row & Column Radar (✦ Specials, ● Word Letters) to pick a tile on the 6×6 Vault — or tap LAUNCH SHOT (GO) for an automatic lock-on.',
            'Arm 2× POWER SHOT to double the cell’s Crown tokens, Keys/Stars, and Extra Shots while splash-revealing a neighbouring tile.',
            'Every Golden Letter lights up the 7×7 Diamond Word Vault and 3-word Mega Lock (unlocked by 3 Keys).',
            'Collect 4 Star Emblems to unlock the interactive Physics Vault Drop bonus round for up to +4,200 extra Family Cup points!',
        ],
        symbolLegend: [
            { token: '✦', meaning: 'Specials in row/col' },
            { token: '●', meaning: 'Word letters in row/col' },
            { token: '🔑 × 3', meaning: 'Unlocks Mega Lock (+2 shots)' },
            { token: '⭐ × 4', meaning: 'Unlocks Pegboard Drop' },
        ],
        strategyTips: [
            { icon: 'bi-radar', title: 'Read the Radar First', desc: 'Scan Row & Column headers for high ✦ and ● totals before firing — especially before activating a 2× Power Shot.' },
            { icon: 'bi-lightning-charge-fill', title: 'Save 2× Power for Specials', desc: 'Using 2× Power Shot on a Key or Star tile counts as 2 Keys or 2 Stars, fast-tracking both Mega Lock and Physics Vault Drop.' },
            { icon: 'bi-bar-chart-steps', title: 'Watch Horizontal Rows', desc: 'Every time all 5 Crown Columns gain another level, you earn +180 pts and +1 Extra Shot to keep the chain going!' },
            { icon: 'bi-gem', title: 'Aim for the Centre Chute', desc: 'In the Physics Vault Drop, dropping golden orbs near the middle chutes gives the highest chance at the +1,400 centre bucket.' },
        ],
        proTip: 'Chain Extra Shots, Row Bonuses, and Mega Lock (+2 shots) to reveal half the board and sweep the Diamond Word Ladder!',
        totalSteps: 6,
        intervalMs: 2100,
    },
};

const KINZIP_DEMO_PATH = [
    [0, 0], [0, 1], [0, 2],
    [1, 2], [1, 1], [1, 0],
    [2, 0], [2, 1], [2, 2],
];

const KINZIP_NARRATIONS = [
    'Start at dot 1 in the top-left corner.',
    'Move right to (1, 2) — a gold wall blocks going straight down.',
    'Continue right to the corner so no cell is left behind.',
    'Step down into the middle row.',
    'Move left to reach dot 2 in order!',
    'Continue left to cover the rest of the middle row.',
    'Step down into the bottom-left corner.',
    'Move right along the bottom row.',
    'Reach dot 3! All 9 cells filled — puzzle complete!',
];

const KINGRID_STEPS = [
    { selected: null, grid: [[3, 0, 0], [0, 2, 0], [0, 0, 1]], note: 'Starting board: gold squares (3, 2, 1) are locked clues. Put 1, 2, 3 in every row & column.' },
    { selected: [0, 1], grid: [[3, 1, 0], [0, 2, 0], [0, 0, 1]], note: 'Row 1 already has 3, and the < sign points to the middle square (middle is SMALLER than right), so place 1.' },
    { selected: [0, 2], grid: [[3, 1, 2], [0, 2, 0], [0, 0, 1]], note: 'Only 2 is missing from Row 1 — place 2 (1 < 2 is true!).' },
    { selected: [1, 0], grid: [[3, 1, 2], [1, 2, 0], [0, 0, 1]], note: 'Row 2 has 2, and the vertical ⌃ sign means bottom-left is BIGGER than middle-left, so place 1.' },
    { selected: [1, 2], grid: [[3, 1, 2], [1, 2, 3], [0, 0, 1]], note: 'Only 3 is missing from Row 2 — place 3.' },
    { selected: [2, 0], grid: [[3, 1, 2], [1, 2, 3], [2, 0, 1]], note: 'Column 1 already has 3 and 1, so 2 must go here (and 1 < 2 vertically is true!).' },
    { selected: [2, 1], grid: [[3, 1, 2], [1, 2, 3], [2, 3, 1]], note: 'Place 3 in the final square. Every row, column & sign solved!' },
];

const KINWORD_TILES = ['TEA', 'CROWN', 'SCONE', 'PALACE', 'BISCUIT', 'THRONE', 'JAM', 'SCEPTRE'];
const KINWORD_STEPS = [
    { selected: [], solved: [], note: 'Scan the board for 4 words that share a hidden theme.' },
    { selected: ['TEA'], solved: [], note: 'Tap "TEA"…' },
    { selected: ['TEA', 'SCONE'], solved: [], note: 'Tap "SCONE"…' },
    { selected: ['TEA', 'SCONE', 'BISCUIT'], solved: [], note: 'Tap "BISCUIT"…' },
    { selected: ['TEA', 'SCONE', 'BISCUIT', 'JAM'], solved: [], note: 'All 4 selected — press Submit Group!' },
    { selected: [], solved: [{ title: 'British Afternoon Tea', words: ['TEA', 'SCONE', 'BISCUIT', 'JAM'], tier: 1 }], note: 'Group 1 solved: British Afternoon Tea!' },
    { selected: ['CROWN', 'PALACE'], solved: [{ title: 'British Afternoon Tea', words: ['TEA', 'SCONE', 'BISCUIT', 'JAM'], tier: 1 }], note: 'Now group the remaining royal words…' },
    { selected: ['CROWN', 'PALACE', 'THRONE', 'SCEPTRE'], solved: [{ title: 'British Afternoon Tea', words: ['TEA', 'SCONE', 'BISCUIT', 'JAM'], tier: 1 }], note: '4 words selected — press Submit Group!' },
    { selected: [], solved: [{ title: 'British Afternoon Tea', words: ['TEA', 'SCONE', 'BISCUIT', 'JAM'], tier: 1 }, { title: 'Royal Regalia', words: ['CROWN', 'PALACE', 'THRONE', 'SCEPTRE'], tier: 2 }], note: 'All groups solved! You win!' },
    { selected: [], solved: [{ title: 'British Afternoon Tea', words: ['TEA', 'SCONE', 'BISCUIT', 'JAM'], tier: 1 }, { title: 'Royal Regalia', words: ['CROWN', 'PALACE', 'THRONE', 'SCEPTRE'], tier: 2 }], note: 'All groups solved! Ready to play the real board.' },
];

const KINVAULT_STEPS = [
    { coord: 'A1', letter: 'C', badge: '👑', power: false, words: 0, note: 'Pick a high-radar coordinate (or tap LAUNCH SHOT) to reveal Golden Letters & tokens.' },
    { coord: 'B3', letter: 'R', badge: '⭐×2', power: true, words: 0, note: 'Arm 2× POWER SHOT! Doubles Star Emblems (2/4) & splash-reveals an adjacent tile.' },
    { coord: 'C4', letter: 'O', badge: '🔑+1', power: false, words: 1, note: 'Letters stamp automatically onto the 7×7 Diamond — completing CUP & feeding Crown Columns!' },
    { coord: 'D2', letter: 'W', badge: '🔑×3', power: false, words: 2, note: '3 Golden Keys collected! Mega Lock Vault unlatches (+2 Extra Shots & +200 pts)!' },
    { coord: 'E5', letter: 'N', badge: '⭐×4', power: true, words: 4, note: 'CROWN completed & 4th Star collected! Horizontal Row Bonus grants another +1 Shot!' },
    { coord: 'VAULT', letter: '💎', badge: '+1,400', power: false, words: 5, note: 'Drop 3 Golden Orbs through the Physics Pegboard to claim a Royal Sovereign haul!' },
];

const KINPULSE_STEPS = [
    { phase: 'Watch', active: -1, note: 'Press Start Sequence to watch the platform play.' },
    { phase: 'Watch', active: 0, note: 'Round 1 (Watch): Pad 1 lights up & plays a tone.' },
    { phase: 'Echo', active: 0, note: 'Round 1 (Your turn): Tap Pad 1 to echo it back.' },
    { phase: 'Watch', active: 0, note: 'Round 2 (Watch): Pad 1 lights up first…' },
    { phase: 'Watch', active: 2, note: 'Round 2 (Watch): …followed by Pad 3!' },
    { phase: 'Echo', active: 0, note: 'Round 2 (Your turn): Tap Pad 1…' },
    { phase: 'Echo', active: 2, note: 'Round 2 (Your turn): …then tap Pad 3!' },
    { phase: 'Watch', active: 1, note: 'Round 3 adds Pad 2 to the end (1 → 3 → 2).' },
    { phase: 'Echo', active: 1, note: 'Echo all 3 pads in order to clear the round!' },
    { phase: 'Won', active: -1, note: 'Sequence mastered! Ready to play KinPulse.' },
];

// Ayò Olópon demo. Pits 0-5 are South (you), 6-11 are North (opponent).
// `hl` marks the pits being played, `cap` marks pits just captured.
const AYO_START = [4, 4, 4, 4, 4, 4, 4, 4, 4, 4, 4, 4];
const AYO_SCENE = [6, 4, 4, 3, 6, 2, 3, 3, 5, 4, 4, 4];
const AYO_STEPS = [
    { pits: AYO_START, hl: [], cap: [], score: 0, note: 'The board starts with 4 seeds in each of the 12 pits. You own the bottom row.' },
    { pits: AYO_START, hl: [3], cap: [], score: 0, note: 'Choose a pit on your side — pick up the 4 seeds in the highlighted pit.' },
    { pits: [4, 4, 4, 0, 5, 5, 5, 5, 4, 4, 4, 4], hl: [4, 5, 6, 7], cap: [], score: 0, note: 'Sow anti-clockwise, one seed per pit. The last pit holds 5, so nothing is captured.' },
    { pits: AYO_SCENE, hl: [5, 6, 7], cap: [], score: 0, note: 'Later in the game: your end pit holds 2 seeds, and the two opponent pits ahead each hold 3.' },
    { pits: [6, 4, 4, 3, 6, 0, 4, 4, 5, 4, 4, 4], hl: [6, 7], cap: [], score: 0, note: 'Sow 2 seeds. The last seed lands on the opponent’s side and makes EXACTLY 4 — a capture (jẹ mẹ́rin)!' },
    { pits: [6, 4, 4, 3, 6, 0, 0, 0, 5, 4, 4, 4], hl: [], cap: [6, 7], score: 8, note: 'Chain capture: the pit right behind it also holds 4, so you take both — 8 seeds!' },
    { pits: [6, 4, 4, 3, 6, 0, 0, 0, 5, 4, 4, 4], hl: [], cap: [], score: 8, note: 'Fair play: you may never starve your opponent. If their side is empty, you must feed them.' },
    { pits: [6, 4, 4, 3, 6, 0, 0, 0, 5, 4, 4, 4], hl: [], cap: [], score: 8, note: 'The first to capture 25 seeds wins. Ready to play the real board?' },
];

// ---- Wordie demo: answer is HEART. g = green, y = gold, x = grey. ----
const WORDIE_STEPS = [
    { rows: [], note: 'Guess the hidden 5-letter word. You have 6 tries.' },
    { rows: [['CLOUD', 'xxxxx']], note: 'Guess 1: CLOUD — every tile is grey, so none of those letters are in the word.' },
    { rows: [['CLOUD', 'xxxxx'], ['SHARE', 'xyggy']], note: 'Guess 2: SHARE — A and R are green (right spot). H and E are gold (wrong spot).' },
    { rows: [['CLOUD', 'xxxxx'], ['SHARE', 'xyggy']], note: 'Green letters stay anchored. Move the gold H and E into new positions.' },
    { rows: [['CLOUD', 'xxxxx'], ['SHARE', 'xyggy'], ['HEART', 'ggggg']], note: 'Guess 3: HEART — all green. You solved it!' },
    { rows: [['CLOUD', 'xxxxx'], ['SHARE', 'xyggy'], ['HEART', 'ggggg']], note: 'Fewer guesses earn more Family Cup points. Ready to play?' },
];
const WORDIE_COLOURS = {
    g: { bg: '#15803d', fg: '#ffffff' },
    y: { bg: '#fcd34d', fg: '#1c1917' },
    x: { bg: '#475569', fg: '#ffffff' },
};

// ---- Cheeseboard (Queens) demo: 4x4 with four colour territories. ----
const CHEESE_REGIONS = ['AABB', 'CCBB', 'CDDD', 'DDDD'];
const CHEESE_COLOURS = { A: '#fecdd3', B: '#bae6fd', C: '#fde68a', D: '#bbf7d0' };
const CHEESE_STEPS = [
    { crowns: [], crosses: [], note: 'Each colour is a territory. Place one 👑 in every row, column and colour.' },
    { crowns: [[0, 1]], crosses: [], note: 'Start with the smallest territory (pink). Try a crown in its right-hand square.' },
    { crowns: [[0, 1]], crosses: [[0, 0], [0, 2], [1, 0], [1, 1], [1, 2]], note: 'Halo rule: crowns cannot touch, even diagonally — cross out every neighbour.' },
    { crowns: [[0, 1], [2, 0]], crosses: [[0, 0], [0, 2], [1, 0], [1, 1], [1, 2], [2, 1], [3, 0], [3, 1]], note: 'Yellow has only one open square left, so the crown must go there.' },
    { crowns: [[0, 1], [2, 0], [1, 3]], crosses: [[0, 0], [0, 2], [0, 3], [1, 0], [1, 1], [1, 2], [2, 1], [2, 2], [2, 3], [3, 0], [3, 1]], note: 'Row 2 has one open square left — place a crown and cross out its neighbours.' },
    { crowns: [[0, 1], [2, 0], [1, 3], [3, 2]], crosses: [[0, 0], [0, 2], [0, 3], [1, 0], [1, 1], [1, 2], [2, 1], [2, 2], [2, 3], [3, 0], [3, 1], [3, 3]], note: 'The last crown fits the final row, column and territory.' },
    { crowns: [[0, 1], [2, 0], [1, 3], [3, 2]], crosses: [], note: 'Solved! One crown per row, column and colour, with none touching.' },
];

// ---- Family Chess demo: sparse boards that teach each piece. ----
const chessXY = (sq) => [sq.charCodeAt(0) - 97, 8 - parseInt(sq[1], 10)];
const chessSq = (c, r) => `${String.fromCharCode(97 + c)}${8 - r}`;
const DIAG = [[1, 1], [1, -1], [-1, 1], [-1, -1]];
const ORTH = [[1, 0], [-1, 0], [0, 1], [0, -1]];
const chessRays = (from, dirs) => {
    const [c0, r0] = chessXY(from);
    const out = [];
    dirs.forEach(([dc, dr]) => {
        let c = c0 + dc;
        let r = r0 + dr;
        while (c >= 0 && c < 8 && r >= 0 && r < 8) {
            out.push(chessSq(c, r));
            c += dc;
            r += dr;
        }
    });
    return out;
};
const CHESS_STEPS = [
    { pieces: { e2: '♙' }, hl: ['e3', 'e4'], note: 'A pawn moves forward 1 square, or 2 from its starting square.' },
    { pieces: { e4: '♙', d5: '♟' }, hl: ['d5', 'e5'], note: 'Pawns capture diagonally. This pawn can take the black pawn on d5.' },
    { pieces: { g1: '♘' }, hl: ['f3', 'h3', 'e2'], note: 'A knight jumps in an L-shape and can leap over other pieces.' },
    { pieces: { c1: '♗' }, hl: chessRays('c1', DIAG), note: 'A bishop slides any distance along a diagonal.' },
    { pieces: { a1: '♖' }, hl: chessRays('a1', ORTH), note: 'A rook slides any distance in a straight line.' },
    { pieces: { d4: '♕' }, hl: chessRays('d4', [...DIAG, ...ORTH]), note: 'The queen combines rook and bishop — any direction, any distance.' },
    { pieces: { e1: '♖', e8: '♚' }, hl: ['e8'], note: 'Check! The rook attacks the black king, so black must respond at once.' },
    { pieces: { g6: '♔', g7: '♕', h8: '♚' }, hl: ['h8'], note: 'Checkmate! The king is attacked and has no safe square. You win.' },
];

// ---- Minesweeper demo: 3x3 grid with mines at (0,2) and (2,0). ----
const MINE_NUMBERS = [[0, 1, 'M'], [1, 2, 1], ['M', 1, 0]];
const MINE_STEPS = [
    { open: [], flags: [], hl: [], note: 'Two mines are hidden in this grid. Tap a square to reveal it.' },
    { open: ['0,0', '0,1', '1,0', '1,1'], flags: [], hl: ['0,0'], note: 'A 0 touches no mines, so it opens its neighbours automatically.' },
    { open: ['0,0', '0,1', '1,0', '1,1', '1,2', '2,1', '2,2'], flags: [], hl: ['2,2'], note: 'Another 0 in the opposite corner opens even more of the board.' },
    { open: ['0,0', '0,1', '1,0', '1,1', '1,2', '2,1', '2,2'], flags: [], hl: ['0,1'], note: 'This 1 touches only one hidden square, so that square must be a mine.' },
    { open: ['0,0', '0,1', '1,0', '1,1', '1,2', '2,1', '2,2'], flags: ['0,2'], hl: ['0,2'], note: 'Flag it with 🚩 so you never tap it by accident.' },
    { open: ['0,0', '0,1', '1,0', '1,1', '1,2', '2,1', '2,2'], flags: ['0,2'], hl: ['1,0'], note: 'This 1 also touches just one hidden square — another mine.' },
    { open: ['0,0', '0,1', '1,0', '1,1', '1,2', '2,1', '2,2'], flags: ['0,2', '2,0'], hl: ['2,0'], note: 'Flag the second mine.' },
    { open: ['0,0', '0,1', '1,0', '1,1', '1,2', '2,1', '2,2'], flags: ['0,2', '2,0'], hl: [], note: 'Every safe square is open and both mines are flagged. You win!' },
];

// ---- KinMaths demo: clear mental arithmetic step-through ----
const KINMATHS_STEPS = [
    { prompt: 'What is 25% of 80?', options: ['16', '20', '24', '30'], picked: null, streak: 0, note: 'Read the question carefully and scan the 4 answer choices.' },
    { prompt: 'What is 25% of 80?', options: ['16', '20', '24', '30'], picked: null, streak: 0, note: 'Shortcut: 25% is a quarter, so divide 80 by 4 (= 20).' },
    { prompt: 'What is 25% of 80?', options: ['16', '20', '24', '30'], picked: '20', streak: 1, note: 'Tap 20! The next question appears straight away.' },
    { prompt: '14 × 7 = ?', options: ['84', '92', '98', '104'], picked: null, streak: 1, note: 'Quick units check: 4 × 7 ends in 8 — only 98 ends in 8!' },
    { prompt: '14 × 7 = ?', options: ['84', '92', '98', '104'], picked: '98', streak: 2, note: 'Tap 98! Finish all rounds with 50%+ accuracy for Family Cup points.' },
];

// ---- KinGeo demo: world affairs + Diplomatic Brief ----
const KINGEO_STEPS = [
    { region: 'Africa & Diplomacy', prompt: 'Where is the African Union headquartered?', options: ['Nairobi', 'Addis Ababa', 'Abuja', 'Cairo'], picked: null, showBrief: false, note: 'Read the geography or world affairs question.' },
    { region: 'Africa & Diplomacy', prompt: 'Where is the African Union headquartered?', options: ['Nairobi', 'Addis Ababa', 'Abuja', 'Cairo'], picked: 'Addis Ababa', showBrief: false, note: 'Tap one of the 4 choices to lock in your answer.' },
    { region: 'Africa & Diplomacy', prompt: 'Where is the African Union headquartered?', options: ['Nairobi', 'Addis Ababa', 'Abuja', 'Cairo'], picked: 'Addis Ababa', showBrief: true, note: 'A Diplomatic Brief opens underneath with the key context.' },
    { region: 'Africa & Diplomacy', prompt: 'Where is the African Union headquartered?', options: ['Nairobi', 'Addis Ababa', 'Abuja', 'Cairo'], picked: 'Addis Ababa', showBrief: true, note: 'Tap Next Question to move to the next round.' },
    { region: 'Maritime Trade', prompt: 'Which strait links the Persian Gulf to the Arabian Sea?', options: ['Hormuz', 'Malacca', 'Gibraltar', 'Bosphorus'], picked: null, showBrief: false, note: 'Complete every round to submit your Family Cup score!' },
];

export function HowToPlayModal({ initialGame = 'kinzip', onClose }) {
    const prefersReducedMotion = typeof window !== 'undefined' && typeof window.matchMedia === 'function' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const [demoGame, setDemoGame] = useState(GAME_GUIDES[initialGame] ? initialGame : 'kinzip');
    const [activeView, setActiveView] = useState('demo'); // 'demo' | 'strategy'
    const [step, setStep] = useState(0);
    const [playing, setPlaying] = useState(!prefersReducedMotion);
    const [soundOn, setSoundOn] = useState(false);
    const timerRef = useRef(null);
    const dialogRef = useRef(null);
    const cardRef = useRef(null);
    const pressedOutsideRef = useRef(false);

    const guide = GAME_GUIDES[demoGame] || GAME_GUIDES.kinzip;

    useEffect(() => {
        setStep(0);
        setPlaying(!prefersReducedMotion);
    }, [demoGame, prefersReducedMotion]);

    useEffect(() => {
        const dlg = dialogRef.current;
        if (!dlg) return undefined;
        if (typeof dlg.showModal === 'function') {
            if (!dlg.open) dlg.showModal();
        } else {
            dlg.setAttribute('open', 'open');
        }
        return () => {
            if (dlg.open && typeof dlg.close === 'function') {
                dlg.close();
            } else {
                dlg.removeAttribute('open');
            }
        };
    }, []);

    useEffect(() => {
        const onKeyDown = (e) => {
            if (e.key === 'Escape' && onClose) {
                onClose();
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [onClose]);

    useEffect(() => {
        if (timerRef.current) {
            window.clearInterval(timerRef.current);
            timerRef.current = null;
        }
        if (!playing) return undefined;

        timerRef.current = window.setInterval(() => {
            setStep((prev) => {
                const next = prev + 1;
                if (next >= guide.totalSteps) {
                    setPlaying(false);
                    if (soundOn) playArcadeSfx('complete');
                    return guide.totalSteps - 1;
                }
                if (soundOn) {
                    if (demoGame === 'kinpulse') {
                        const pulseStep = KINPULSE_STEPS[next];
                        if (pulseStep && pulseStep.active >= 0) {
                            playArcadeSfx('pulse', pulseStep.active);
                        }
                    } else {
                        playArcadeSfx('connect', next);
                    }
                }
                return next;
            });
        }, guide.intervalMs);

        return () => {
            if (timerRef.current) {
                window.clearInterval(timerRef.current);
                timerRef.current = null;
            }
        };
    }, [playing, demoGame, guide.totalSteps, guide.intervalMs, soundOn]);

    const handleReplay = () => {
        setStep(0);
        setPlaying(true);
        setSoundOn(true);
    };

    const handlePrevStep = () => {
        setPlaying(false);
        setStep((s) => Math.max(0, s - 1));
    };

    const handleNextStep = () => {
        setPlaying(false);
        setStep((s) => Math.min(guide.totalSteps - 1, s + 1));
    };

    const isOutsideCard = (e) => {
        const card = cardRef.current;
        if (!card) return false;
        const rect = card.getBoundingClientRect();
        return e.clientX < rect.left || e.clientX > rect.right || e.clientY < rect.top || e.clientY > rect.bottom;
    };

    const renderDemoBoard = () => {
        if (demoGame === 'kinzip') {
            const visited = KINZIP_DEMO_PATH.slice(0, step + 1);
            const visitedSet = new Set(visited.map(([r, c]) => `${r},${c}`));
            const head = visited[visited.length - 1];
            const cpLookup = { '0,0': 1, '1,1': 2, '2,2': 3 };

            return (
                <div className={styles.demoBoardCenter}>
                    <div className={styles.demoZipGrid} role="img" aria-label="KinZip live platform demonstration">
                        {[0, 1, 2].map((r) => [0, 1, 2].map((c) => {
                            const key = `${r},${c}`;
                            const isVisited = visitedSet.has(key);
                            const isHead = head && head[0] === r && head[1] === c;
                            const hasBottomWall = r === 0 && c === 1;
                            const hasTopWall = r === 1 && c === 1;
                            const cp = cpLookup[key];
                            return (
                                <div
                                    key={key}
                                    className={`${styles.demoZipCell} ${isVisited ? styles.demoZipVisited : ''} ${isHead ? styles.demoZipHead : ''} ${hasBottomWall ? styles.wallBottom : ''} ${hasTopWall ? styles.wallTop : ''}`}
                                >
                                    {cp !== undefined && (
                                        <span className={`${styles.demoZipDot} ${isVisited ? styles.zipDotActive : ''}`}>
                                            {cp}
                                        </span>
                                    )}
                                </div>
                            );
                        }))}
                    </div>
                    <p className={styles.demoNarration} aria-live="polite">
                        <strong>Step {step + 1}/{guide.totalSteps}:</strong> {KINZIP_NARRATIONS[step] || ''}
                    </p>
                </div>
            );
        }

        if (demoGame === 'kingrid') {
            const current = KINGRID_STEPS[step] || KINGRID_STEPS[0];
            return (
                <div className={styles.demoBoardCenter}>
                    <div className={styles.demoLogicGrid} role="img" aria-label="KinGrid live platform demonstration">
                        {current.grid.map((row, r) => row.map((val, c) => {
                            const isGiven = (r === 0 && c === 0) || (r === 1 && c === 1) || (r === 2 && c === 2);
                            const isSelected = current.selected && current.selected[0] === r && current.selected[1] === c;
                            return (
                                <div key={`${r}-${c}`} className={styles.logicCellWrap}>
                                    <div className={`${styles.demoLogicCell} ${isGiven ? styles.logicCellGiven : ''} ${isSelected ? styles.logicCellSelected : ''}`}>
                                        {val > 0 ? val : ''}
                                    </div>
                                    {r === 0 && c === 1 && <span className={styles.ineqRight} aria-hidden="true">&lt;</span>}
                                    {r === 1 && c === 0 && <span className={styles.ineqDown} aria-hidden="true">&lt;</span>}
                                </div>
                            );
                        }))}
                    </div>
                    <p className={styles.demoNarration} aria-live="polite">
                        <strong>Step {step + 1}/{guide.totalSteps}:</strong> {current.note}
                    </p>
                </div>
            );
        }

        if (demoGame === 'kinword') {
            const current = KINWORD_STEPS[step] || KINWORD_STEPS[0];
            const solvedWords = new Set(current.solved.flatMap((g) => g.words));
            const remaining = KINWORD_TILES.filter((w) => !solvedWords.has(w));
            return (
                <div className={styles.demoBoardCenter}>
                    {current.solved.length > 0 && (
                        <div className={styles.demoSolvedWrap}>
                            {current.solved.map((g) => (
                                <div key={g.title} className={`${styles.demoSolvedPill} ${g.tier === 1 ? styles.wordTier1 : styles.wordTier2}`}>
                                    <strong>{g.title}:</strong> {g.words.join(', ')}
                                </div>
                            ))}
                        </div>
                    )}
                    {remaining.length > 0 && (
                        <div className={styles.demoWordGrid} role="img" aria-label="KinWord live platform demonstration">
                            {remaining.map((w) => {
                                const isSel = current.selected.includes(w);
                                return (
                                    <div key={w} className={`${styles.demoWordTile} ${isSel ? styles.wordTileSelected : ''}`}>
                                        {w}
                                    </div>
                                );
                            })}
                        </div>
                    )}
                    <p className={styles.demoNarration} aria-live="polite">
                        <strong>Step {step + 1}/{guide.totalSteps}:</strong> {current.note}
                    </p>
                </div>
            );
        }

        if (demoGame === 'wordie') {
            const current = WORDIE_STEPS[step] || WORDIE_STEPS[0];
            const rows = [...current.rows];
            while (rows.length < 3) rows.push(['', '']);
            return (
                <div className={styles.demoBoardCenter}>
                    <div role="img" aria-label="Wordie live platform demonstration" style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
                        {rows.map(([word, marks], r) => (
                            <div key={r} style={{ display: 'flex', gap: 8, justifyContent: 'center' }}>
                                {[0, 1, 2, 3, 4].map((i) => {
                                    const colour = marks ? WORDIE_COLOURS[marks[i]] : null;
                                    return (
                                        <div
                                            key={i}
                                            style={{
                                                width: 44,
                                                height: 44,
                                                display: 'flex',
                                                alignItems: 'center',
                                                justifyContent: 'center',
                                                fontWeight: 800,
                                                fontSize: '1.25rem',
                                                borderRadius: 8,
                                                flexShrink: 0,
                                                background: colour ? colour.bg : '#fff7ed',
                                                color: colour ? colour.fg : '#1c1917',
                                                border: `2px solid ${colour ? colour.bg : '#d6c3a5'}`,
                                            }}
                                        >
                                            {word ? word[i] : ''}
                                        </div>
                                    );
                                })}
                            </div>
                        ))}
                    </div>
                    <p className={styles.demoNarration} aria-live="polite">
                        <strong>Step {step + 1}/{guide.totalSteps}:</strong> {current.note}
                    </p>
                </div>
            );
        }

        if (demoGame === 'cheeseboard') {
            const current = CHEESE_STEPS[step] || CHEESE_STEPS[0];
            const has = (list, r, c) => list.some(([rr, cc]) => rr === r && cc === c);
            return (
                <div className={styles.demoBoardCenter}>
                    <div role="img" aria-label="Cheeseboard live platform demonstration" style={{ display: 'grid', gridTemplateColumns: 'repeat(4, 44px)', gap: 4 }}>
                        {CHEESE_REGIONS.map((row, r) => row.split('').map((reg, c) => (
                            <div
                                key={`${r}-${c}`}
                                style={{
                                    width: 44,
                                    height: 44,
                                    display: 'flex',
                                    alignItems: 'center',
                                    justifyContent: 'center',
                                    borderRadius: 8,
                                    fontSize: '1.25rem',
                                    fontWeight: 700,
                                    color: '#1c1917',
                                    background: CHEESE_COLOURS[reg],
                                    border: '2px solid rgba(28,25,23,0.25)',
                                }}
                            >
                                {has(current.crowns, r, c) ? '👑' : has(current.crosses, r, c) ? '×' : ''}
                            </div>
                        )))}
                    </div>
                    <p className={styles.demoNarration} aria-live="polite">
                        <strong>Step {step + 1}/{guide.totalSteps}:</strong> {current.note}
                    </p>
                </div>
            );
        }

        if (demoGame === 'chess') {
            const current = CHESS_STEPS[step] || CHESS_STEPS[0];
            return (
                <div className={styles.demoBoardCenter}>
                    <div role="img" aria-label="Family Chess live platform demonstration" style={{ display: 'grid', gridTemplateColumns: 'repeat(8, 36px)', border: '2px solid #78350f', borderRadius: 8, overflow: 'hidden' }}>
                        {Array.from({ length: 64 }, (_, i) => {
                            const r = Math.floor(i / 8);
                            const c = i % 8;
                            const sq = chessSq(c, r);
                            const isHl = current.hl.includes(sq);
                            const dark = (r + c) % 2 === 1;
                            return (
                                <div
                                    key={sq}
                                    style={{
                                        width: 36,
                                        height: 36,
                                        display: 'flex',
                                        alignItems: 'center',
                                        justifyContent: 'center',
                                        fontSize: '1.25rem',
                                        color: '#1c1917',
                                        background: isHl ? '#fcd34d' : dark ? '#d6b98c' : '#fff7ed',
                                        transition: 'background 0.3s',
                                    }}
                                >
                                    {current.pieces[sq] || ''}
                                </div>
                            );
                        })}
                    </div>
                    <p className={styles.demoNarration} aria-live="polite">
                        <strong>Step {step + 1}/{guide.totalSteps}:</strong> {current.note}
                    </p>
                </div>
            );
        }

        if (demoGame === 'minesweeper') {
            const current = MINE_STEPS[step] || MINE_STEPS[0];
            return (
                <div className={styles.demoBoardCenter}>
                    <div role="img" aria-label="Minesweeper live platform demonstration" style={{ display: 'grid', gridTemplateColumns: 'repeat(3, 44px)', gap: 4 }}>
                        {MINE_NUMBERS.map((row, r) => row.map((val, c) => {
                            const key = `${r},${c}`;
                            const isOpen = current.open.includes(key);
                            const isFlag = current.flags.includes(key);
                            const isHl = current.hl.includes(key);
                            return (
                                <div
                                    key={key}
                                    style={{
                                        width: 44,
                                        height: 44,
                                        display: 'flex',
                                        alignItems: 'center',
                                        justifyContent: 'center',
                                        borderRadius: 8,
                                        fontWeight: 800,
                                        fontSize: '1.25rem',
                                        background: isOpen ? '#fff7ed' : '#475569',
                                        color: '#1c1917',
                                        border: `2px solid ${isHl ? '#b45309' : isOpen ? '#d6c3a5' : '#334155'}`,
                                        boxShadow: isHl ? '0 0 0 3px rgba(180,83,9,0.35)' : 'none',
                                    }}
                                >
                                    {isFlag ? '🚩' : isOpen && val !== 0 ? val : ''}
                                </div>
                            );
                        }))}
                    </div>
                    <p className={styles.demoNarration} aria-live="polite">
                        <strong>Step {step + 1}/{guide.totalSteps}:</strong> {current.note}
                    </p>
                </div>
            );
        }

        if (demoGame === 'ayo') {
            const current = AYO_STEPS[step] || AYO_STEPS[0];
            const renderPit = (idx) => {
                const isHl = current.hl.includes(idx);
                const isCap = current.cap.includes(idx);
                return (
                    <div
                        key={idx}
                        style={{
                            width: 44,
                            height: 44,
                            borderRadius: '50%',
                            display: 'flex',
                            alignItems: 'center',
                            justifyContent: 'center',
                            fontWeight: 700,
                            fontSize: '0.875rem',
                            color: '#1c1917',
                            background: isCap ? '#fde68a' : isHl ? '#fcd34d' : '#fff7ed',
                            border: `2px solid ${isCap || isHl ? '#b45309' : '#d6c3a5'}`,
                            boxShadow: isHl || isCap ? '0 0 0 3px rgba(180,83,9,0.25)' : 'none',
                            transition: 'background 0.3s, box-shadow 0.3s',
                            flexShrink: 0,
                        }}
                    >
                        {current.pits[idx]}
                    </div>
                );
            };
            const northRow = [11, 10, 9, 8, 7, 6];
            const southRow = [0, 1, 2, 3, 4, 5];
            return (
                <div className={styles.demoBoardCenter}>
                    <div role="img" aria-label="Ayò Olópon live platform demonstration" style={{ display: 'flex', flexDirection: 'column', gap: 8, padding: 12, borderRadius: 16, background: '#78350f' }}>
                        <div style={{ display: 'flex', gap: 8, justifyContent: 'center' }}>{northRow.map(renderPit)}</div>
                        <div style={{ display: 'flex', gap: 8, justifyContent: 'center' }}>{southRow.map(renderPit)}</div>
                    </div>
                    <p className={styles.demoNarration}>
                        <strong>Seeds captured: {current.score}/25</strong>
                    </p>
                    <p className={styles.demoNarration} aria-live="polite">
                        <strong>Step {step + 1}/{guide.totalSteps}:</strong> {current.note}
                    </p>
                </div>
            );
        }

        if (demoGame === 'kinvault') {
            const current = KINVAULT_STEPS[step] || KINVAULT_STEPS[0];
            return (
                <div className={styles.demoBoardCenter}>
                    <div role="img" aria-label="KinVault Royale live platform demonstration" style={{ display: 'flex', flexDirection: 'column', gap: 8, padding: 14, borderRadius: 16, background: '#0f172a', border: '1px solid #fbbf24', width: '100%', maxWidth: 320 }}>
                        <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', fontSize: '0.8rem', fontWeight: 800, color: '#fde68a' }}>
                            <span>{current.power ? '⚡ 2× POWER SHOT' : '🎯 VAULT SHOT'}</span>
                            <span>WORDS: {current.words}/7</span>
                        </div>
                        <div style={{ display: 'flex', gap: 6, justifyContent: 'center' }}>
                            {['C', 'R', 'O', 'W', 'N'].map((ch, i) => {
                                const lit = i <= step;
                                return (
                                    <span
                                        key={ch}
                                        style={{
                                            width: 40,
                                            height: 40,
                                            borderRadius: 8,
                                            display: 'inline-flex',
                                            alignItems: 'center',
                                            justifyContent: 'center',
                                            fontWeight: 900,
                                            background: lit ? '#fbbf24' : '#1e293b',
                                            color: lit ? '#0f172a' : '#cbd5e1',
                                            border: '1px solid #fef3c7',
                                        }}
                                    >
                                        {ch}
                                    </span>
                                );
                            })}
                        </div>
                        <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', padding: '8px 10px', borderRadius: 10, background: '#1e293b', color: '#f8fafc', fontWeight: 700, fontSize: '0.82rem' }}>
                            <span>Tile {current.coord} → <strong>{current.letter}</strong></span>
                            <span style={{ color: '#fbbf24' }}>{current.badge}</span>
                        </div>
                    </div>
                    <p className={styles.demoNarration} aria-live="polite">
                        <strong>Step {step + 1}/{guide.totalSteps}:</strong> {current.note}
                    </p>
                </div>
            );
        }

        if (demoGame === 'kinmaths') {
            const current = KINMATHS_STEPS[step] || KINMATHS_STEPS[0];
            return (
                <div className={styles.demoBoardCenter}>
                    <div role="img" aria-label="KinMaths live platform demonstration" className={styles.demoQuizCard}>
                        <div className={styles.demoQuizHeader}>
                            <span>Round 1/10</span>
                            <span>⚡ {current.streak} answered</span>
                        </div>
                        <div className={styles.demoQuizMathsPrompt}>{current.prompt}</div>
                        <div className={styles.demoQuizOptions}>
                            {current.options.map((opt) => (
                                <div
                                    key={opt}
                                    className={`${styles.demoQuizOpt} ${current.picked === opt ? styles.demoQuizOptCorrect : ''}`}
                                >
                                    {opt}
                                </div>
                            ))}
                        </div>
                    </div>
                    <p className={styles.demoNarration} aria-live="polite">
                        <strong>Step {step + 1}/{guide.totalSteps}:</strong> {current.note}
                    </p>
                </div>
            );
        }

        if (demoGame === 'kingeo') {
            const current = KINGEO_STEPS[step] || KINGEO_STEPS[0];
            return (
                <div className={styles.demoBoardCenter}>
                    <div role="img" aria-label="KinGeo live platform demonstration" className={styles.demoQuizCard}>
                        <div className={styles.demoQuizHeader}>
                            <span>🌍 {current.region}</span>
                            <span>Briefing</span>
                        </div>
                        <div className={styles.demoQuizGeoPrompt}>{current.prompt}</div>
                        <div className={styles.demoQuizStack}>
                            {current.options.map((opt) => (
                                <div
                                    key={opt}
                                    className={`${styles.demoQuizOpt} ${current.picked === opt ? styles.demoQuizOptCorrect : ''}`}
                                >
                                    {opt}
                                </div>
                            ))}
                        </div>
                        {current.showBrief && (
                            <div className={styles.demoBriefBox}>
                                <strong>Diplomatic Brief:</strong> Founded in 2002; headquartered in Addis Ababa, Ethiopia.
                            </div>
                        )}
                    </div>
                    <p className={styles.demoNarration} aria-live="polite">
                        <strong>Step {step + 1}/{guide.totalSteps}:</strong> {current.note}
                    </p>
                </div>
            );
        }

        // KinPulse
        const current = KINPULSE_STEPS[step] || KINPULSE_STEPS[0];
        const padColours = ['#dc2626', '#b45309', '#059669', '#2563eb'];
        return (
            <div className={styles.demoBoardCenter}>
                <span className={styles.demoPhaseBadge}>
                    {current.phase === 'Watch' ? '👀 Platform Watching' : current.phase === 'Echo' ? '👆 Platform Echoing' : '🏆 Round Cleared'}
                </span>
                <div className={styles.demoPulseGrid} role="img" aria-label="KinPulse live platform demonstration">
                    {padColours.map((col, idx) => {
                        const isLit = current.active === idx;
                        return (
                            <div
                                key={idx}
                                className={`${styles.demoPulsePad} ${isLit ? styles.pulsePadActive : ''}`}
                                style={{ '--pad-colour': col }}
                            >
                                <span>{idx + 1}</span>
                            </div>
                        );
                    })}
                </div>
                <p className={styles.demoNarration} aria-live="polite">
                    <strong>Step {step + 1}/{guide.totalSteps}:</strong> {current.note}
                </p>
            </div>
        );
    };

    return (
        <dialog
            ref={dialogRef}
            className={styles.howToNativeDialog}
            aria-labelledby="how-to-play-title"
            onCancel={(e) => {
                e.preventDefault();
                if (onClose) onClose();
            }}
            onPointerDown={(e) => {
                pressedOutsideRef.current = e.target === dialogRef.current && isOutsideCard(e);
            }}
            onPointerUp={(e) => {
                if (pressedOutsideRef.current && e.target === dialogRef.current && isOutsideCard(e) && onClose) {
                    onClose();
                }
                pressedOutsideRef.current = false;
            }}
        >
            <div ref={cardRef} className={`${styles.modalCard} ${styles.howToPlayCard}`}>
                <div className={styles.modalHeader}>
                    <div>
                        <span className={styles.heroEyebrow} style={{ color: '#b45309' }}>INTERACTIVE GUIDE &amp; LIVE DEMO</span>
                        <h2 id="how-to-play-title" className={styles.modalTitle}>How to Play {guide.name}</h2>
                    </div>
                    <button type="button" className={styles.closeBtn} onClick={onClose} aria-label="Close How to Play guide">
                        <i className="bi bi-x-lg" aria-hidden="true" />
                    </button>
                </div>

                {/* Game Switcher Pills inside Modal */}
                <div className={styles.demoTabs} data-scroll-affordance="true" role="tablist" aria-label="Choose a game guide">
                    {Object.entries(GAME_GUIDES).map(([slug, info]) => (
                        <button
                            key={slug}
                            type="button"
                            role="tab"
                            aria-selected={demoGame === slug}
                            className={`${styles.demoTabBtn} ${demoGame === slug ? styles.demoTabActive : ''}`}
                            onClick={() => setDemoGame(slug)}
                        >
                            {info.name}
                        </button>
                    ))}
                </div>

                {/* Segmented View Switcher: Rules & Live Demo vs. How to Think */}
                <div className={styles.howToViewToggle} role="tablist" aria-label="Guide view mode">
                    <button
                        type="button"
                        role="tab"
                        aria-selected={activeView === 'demo'}
                        className={`${styles.howToViewBtn} ${activeView === 'demo' ? styles.howToViewBtnActive : ''}`}
                        onClick={() => setActiveView('demo')}
                    >
                        <i className="bi bi-play-circle-fill" aria-hidden="true" />
                        <span>Rules &amp; Live Demo</span>
                    </button>
                    <button
                        type="button"
                        role="tab"
                        aria-selected={activeView === 'strategy'}
                        className={`${styles.howToViewBtn} ${activeView === 'strategy' ? styles.howToViewBtnActive : ''}`}
                        onClick={() => setActiveView('strategy')}
                    >
                        <i className="bi bi-lightbulb-fill" aria-hidden="true" />
                        <span>How to Think</span>
                    </button>
                </div>

                {activeView === 'demo' ? (
                    <div className={styles.howToPlayBody}>
                        {/* Left: Rules */}
                        <div className={styles.howToRulesCol}>
                            <p className={styles.demoSubtitle}>{guide.subtitle}</p>
                            <ol className={styles.howToSteps}>
                                {guide.rules.map((rule, idx) => (
                                    <li key={idx} className={styles.howToStepItem}>
                                        <span className={styles.howToStepNum}>{idx + 1}</span>
                                        <span>{rule}</span>
                                    </li>
                                ))}
                            </ol>
                            {Array.isArray(guide.symbolLegend) && guide.symbolLegend.length > 0 && (
                                <div className={styles.symbolLegendGrid} aria-label={`${guide.name} symbol key`}>
                                    {guide.symbolLegend.map((item) => (
                                        <div key={item.token} className={styles.symbolLegendItem}>
                                            <span className={styles.symbolLegendBadge}>{item.token}</span>
                                            <span>{item.meaning}</span>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>

                        {/* Right: Live Platform Auto-Play Demo */}
                        <div className={styles.howToDemoCol}>
                            <div className={styles.demoColHeader}>
                                <span className={styles.demoLivePill}>
                                    <i className="bi bi-robot" aria-hidden="true" /> Watch Platform Play
                                </span>
                                <div className={styles.demoControls}>
                                    <button
                                        type="button"
                                        className={styles.demoCtrlBtn}
                                        onClick={handlePrevStep}
                                        disabled={step === 0}
                                        aria-label="Previous demo step"
                                    >
                                        <i className="bi bi-chevron-left" aria-hidden="true" />
                                        <span>Prev</span>
                                    </button>
                                    <button
                                        type="button"
                                        className={styles.demoCtrlBtn}
                                        onClick={handleNextStep}
                                        disabled={step >= guide.totalSteps - 1}
                                        aria-label="Next demo step"
                                    >
                                        <span>Next</span>
                                        <i className="bi bi-chevron-right" aria-hidden="true" />
                                    </button>
                                    <button
                                        type="button"
                                        className={styles.demoCtrlBtn}
                                        onClick={() => {
                                            setSoundOn(true);
                                            if (step >= guide.totalSteps - 1) {
                                                setStep(0);
                                                setPlaying(true);
                                            } else {
                                                setPlaying((p) => !p);
                                            }
                                        }}
                                    >
                                        <i className={`bi ${playing ? 'bi-pause-fill' : 'bi-play-fill'}`} aria-hidden="true" />
                                        <span>{playing ? 'Pause' : 'Play'}</span>
                                    </button>
                                    <button type="button" className={styles.demoCtrlBtn} onClick={handleReplay}>
                                        <i className="bi bi-arrow-counterclockwise" aria-hidden="true" />
                                        <span>Replay</span>
                                    </button>
                                </div>
                            </div>

                            {renderDemoBoard()}

                            <div className={styles.demoStepDots} role="group" aria-label="Demo step selector">
                                {Array.from({ length: guide.totalSteps }, (_, idx) => (
                                    <button
                                        key={idx}
                                        type="button"
                                        className={`${styles.demoStepDot} ${step === idx ? styles.demoStepDotActive : ''}`}
                                        onClick={() => {
                                            setPlaying(false);
                                            setStep(idx);
                                        }}
                                        aria-label={`Jump to step ${idx + 1} of ${guide.totalSteps}`}
                                        aria-current={step === idx ? 'step' : undefined}
                                    >
                                        {idx + 1}
                                    </button>
                                ))}
                            </div>
                        </div>
                    </div>
                ) : (
                    <div className={styles.strategyCodexWrap} role="region" aria-label={`${guide.name} deduction strategy`}>
                        <div className={styles.strategyIntro}>
                            <span className={styles.strategyIntroBadge}>
                                <i className="bi bi-compass-fill me-1" aria-hidden="true" />
                                DEDUCTION PLAYBOOK &amp; MENTAL HEURISTICS
                            </span>
                            <p className={styles.strategyIntroText}>
                                Every puzzle in <strong>{guide.name}</strong> is deterministically constructed and 100% solvable through pure logic. Never guess—use this inspection checklist to spot free moves instantly.
                            </p>
                        </div>

                        <div className={styles.strategyGrid}>
                            {(guide.strategyTips || []).map((tip, idx) => (
                                <div key={idx} className={styles.strategyCard}>
                                    <div className={styles.strategyCardHead}>
                                        <span className={styles.strategyCardIcon}>
                                            <i className={`bi ${tip.icon}`} aria-hidden="true" />
                                        </span>
                                        <strong className={styles.strategyCardTitle}>{tip.title}</strong>
                                    </div>
                                    <p className={styles.strategyCardDesc}>{tip.desc}</p>
                                </div>
                            ))}
                        </div>

                        {guide.proTip && (
                            <div className={styles.strategyProTip}>
                                <i className="bi bi-star-fill text-warning me-2" aria-hidden="true" />
                                <span><strong>Golden Rule:</strong> {guide.proTip}</span>
                            </div>
                        )}
                    </div>
                )}

                <div className={styles.modalActions} style={{ marginTop: '14px', justifyContent: 'flex-end' }}>
                    <button type="button" className={`${styles.ctrlBtn} ${styles.ctrlBtnPrimary}`} onClick={onClose}>
                        <i className="bi bi-controller" aria-hidden="true" /> Got It — Play {guide.name} Now
                    </button>
                </div>
            </div>
        </dialog>
    );
}
