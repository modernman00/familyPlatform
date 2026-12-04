import { useState } from 'preact/hooks';
import { isExternalHttpsUrl } from './celebrationMeta';

/**
 * Playful call-to-action row for Family Historian celebration posts
 * (main birthday, separate Group Card reveal, and separate Goodwill Video reveal).
 * Replaces raw URLs in captions with tappable 44px buttons and a confetti burst.
 */
const WISH_COPY = {
    birthday: { emoji: '🎂', label: 'Send a birthday wish' },
    anniversary: { emoji: '🥂', label: 'Send congratulations' },
    celebration: { emoji: '🎉', label: 'Join the celebration' },
};

const CONFETTI_PIECES = [
    { x: '-55px', y: '-68px', r: '-25deg', c: '#fde047' },
    { x: '-28px', y: '-82px', r: '18deg', c: '#f472b6' },
    { x: '0px', y: '-90px', r: '-12deg', c: '#22d3ee' },
    { x: '32px', y: '-78px', r: '30deg', c: '#a3e635' },
    { x: '58px', y: '-62px', r: '-35deg', c: '#fb923c' },
    { x: '-42px', y: '-48px', r: '42deg', c: '#c084fc' },
    { x: '44px', y: '-46px', r: '-20deg', c: '#fde047' },
];

const pillBase = {
    minHeight: '44px',
    borderRadius: '999px',
    fontWeight: 700,
    fontSize: '0.875rem',
    whiteSpace: 'nowrap',
    flexShrink: 0,
    gap: '0.4rem',
    padding: '0 1rem',
    textDecoration: 'none',
    transition: 'transform 160ms ease, box-shadow 160ms ease',
};

function ActionLink({ href, emoji, label, style }) {
    if (!href) return null;
    const external = isExternalHttpsUrl(href);
    return (
        <a
            href={href}
            {...(external ? { target: '_blank', rel: 'noopener noreferrer' } : {})}
            className="btn d-inline-flex align-items-center justify-content-center"
            style={{ ...pillBase, ...style }}
        >
            <span aria-hidden="true">{emoji}</span>
            <span>{label}</span>
        </a>
    );
}

export function CelebrationActions({ celebration, onWish }) {
    const [burstKey, setBurstKey] = useState(0);
    if (!celebration) return null;
    const copy = WISH_COPY[celebration.type] || WISH_COPY.celebration;

    const handleWishClick = (e) => {
        setBurstKey((k) => k + 1);
        onWish?.(e);
    };

    const wishButton = (label, isSecondary = false) => (
        <button
            type="button"
            className="btn position-relative d-inline-flex align-items-center justify-content-center fp-celebration-actions__wish"
            style={isSecondary
                ? { ...pillBase, background: '#fdf2f8', color: '#831843', border: '1px solid #f9a8d4' }
                : {
                    ...pillBase,
                    background: 'linear-gradient(135deg, #ec4899 0%, #8b5cf6 100%)',
                    color: '#ffffff',
                    border: 'none',
                    boxShadow: '0 6px 16px -6px rgba(139, 92, 246, 0.6)',
                }}
            onClick={handleWishClick}
        >
            <span aria-hidden="true">{copy.emoji}</span>
            <span>{label}</span>
            {burstKey > 0 && (
                <span key={burstKey} className="fp-confetti-burst" aria-hidden="true">
                    {CONFETTI_PIECES.map((p, idx) => (
                        <i
                            key={idx}
                            className="fp-confetti-piece"
                            style={{ '--tx': p.x, '--ty': p.y, '--rot': p.r, background: p.c }}
                        />
                    ))}
                </span>
            )}
        </button>
    );

    const renderButtons = () => {
        if (celebration.kind === 'group_card') {
            return (
                <>
                    <ActionLink
                        href={celebration.cardViewUrl || celebration.cardSignUrl}
                        emoji="💌"
                        label="Open Signed Card"
                        style={{
                            background: 'linear-gradient(135deg, #9f1239 0%, #7e22ce 100%)',
                            color: '#ffffff',
                            border: 'none',
                            boxShadow: '0 6px 16px -6px rgba(159, 18, 57, 0.55)',
                        }}
                    />
                    <ActionLink
                        href={celebration.cardSignUrl}
                        emoji="✍️"
                        label="Add your signature"
                        style={{ background: '#fef3c7', color: '#78350f', border: '1px solid #fcd34d' }}
                    />
                    {wishButton('Leave a wish', true)}
                </>
            );
        }

        if (celebration.kind === 'goodwill_video') {
            return (
                <>
                    <ActionLink
                        href={celebration.videoCinemaUrl || celebration.videoRecordUrl}
                        emoji="▶️"
                        label="Watch Goodwill Cinema"
                        style={{
                            background: 'linear-gradient(135deg, #4338ca 0%, #db2777 100%)',
                            color: '#ffffff',
                            border: 'none',
                            boxShadow: '0 6px 16px -6px rgba(67, 56, 202, 0.55)',
                        }}
                    />
                    <ActionLink
                        href={celebration.videoRecordUrl}
                        emoji="🎥"
                        label="Record a tribute"
                        style={{ background: '#ede9fe', color: '#4c1d95', border: '1px solid #c4b5fd' }}
                    />
                    {wishButton('Leave a wish', true)}
                </>
            );
        }

        return (
            <>
                {wishButton(copy.label, false)}
                <ActionLink
                    href={celebration.partyCardUrl}
                    emoji="🎬"
                    label="Play party card"
                    style={{ background: '#fef3c7', color: '#78350f', border: '1px solid #fcd34d' }}
                />
                <ActionLink
                    href={celebration.signedCardUrl}
                    emoji="💌"
                    label="Sign the group card"
                    style={{ background: '#ede9fe', color: '#4c1d95', border: '1px solid #c4b5fd' }}
                />
                <ActionLink
                    href={celebration.goodwillVideoUrl}
                    emoji="🎥"
                    label="Goodwill video"
                    style={{ background: '#fce7f3', color: '#831843', border: '1px solid #f9a8d4' }}
                />
            </>
        );
    };

    return (
        <div
            className="fp-celebration-actions d-flex flex-wrap align-items-center px-1 pb-2"
            style={{ gap: '0.5rem' }}
            role="group"
            aria-label="Celebration actions"
        >
            {renderButtons()}

            <style>{`
                .fp-celebration-actions .btn:hover { transform: translateY(-1px); }
                .fp-celebration-actions .btn:focus-visible { outline: 3px solid #8b5cf6; outline-offset: 2px; }
                .fp-confetti-burst { position: absolute; left: 50%; top: 50%; pointer-events: none; }
                .fp-confetti-piece {
                    position: absolute;
                    width: 8px;
                    height: 8px;
                    border-radius: 2px;
                    animation: fpConfettiPop 750ms cubic-bezier(0.16, 1, 0.3, 1) forwards;
                }
                @keyframes fpConfettiPop {
                    0% { opacity: 1; transform: translate(-50%, -50%) scale(0.6) rotate(0deg); }
                    100% { opacity: 0; transform: translate(var(--tx), var(--ty)) scale(1.1) rotate(var(--rot)); }
                }
                @media (prefers-reduced-motion: reduce) {
                    .fp-celebration-actions .btn { transition: none; }
                    .fp-celebration-actions .btn:hover { transform: none; }
                    .fp-confetti-burst { display: none; }
                }
            `}</style>
        </div>
    );
}

export default CelebrationActions;
