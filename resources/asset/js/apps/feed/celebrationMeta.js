/**
 * Family Historian celebration helpers.
 *
 * Birthday/anniversary posts carry their party links in media_meta.celebratory_remotion.
 * Day-0 posts can also publish separate Group Card (`kind: 'group_card'`) and Goodwill Video
 * (`kind: 'goodwill_video'`) reveal posts. Older posts had raw URLs pasted into the caption;
 * we strip those lines and recover the links so they render as proper buttons.
 */

const LEGACY_PARTY_CARD_RE = /^\s*🎬\s*Watch the Remotion Celebratory Card:\s*(\S+)\s*$/imu;
const LEGACY_SIGNED_CARD_RE = /^\s*💌\s*View the Signed PartyPlatform Card:\s*(\S+)\s*$/imu;

const TRUSTED_PARTY_ORIGINS = new Set([
    'https://mypartyplatform.com',
    'https://www.mypartyplatform.com',
    'https://partyplatform.com',
    'https://www.partyplatform.com',
    'https://partyplatform.test',
]);

export const isSafeCelebrationUrl = (url) => {
    if (typeof url !== 'string') return false;
    const trimmed = url.trim();
    if (!trimmed) return false;
    if (trimmed.startsWith('/') && !trimmed.startsWith('//')) return true;
    try {
        const parsed = new URL(trimmed);
        if (parsed.protocol !== 'https:') return false;
        const origin = parsed.origin.toLowerCase();
        const currentOrigin = typeof window !== 'undefined' && window.location?.origin
            ? window.location.origin.toLowerCase()
            : '';
        return (currentOrigin !== '' && origin === currentOrigin) || TRUSTED_PARTY_ORIGINS.has(origin);
    } catch {
        return false;
    }
};

export const isExternalHttpsUrl = (url) => {
    if (typeof url !== 'string' || !/^https:\/\//i.test(url.trim())) return false;
    try {
        const parsed = new URL(url.trim());
        const currentOrigin = typeof window !== 'undefined' && window.location?.origin
            ? window.location.origin.toLowerCase()
            : '';
        return parsed.origin.toLowerCase() !== currentOrigin;
    } catch {
        return false;
    }
};

const parseMeta = (post) => {
    const raw = post?.media_meta;
    if (!raw) return null;
    if (typeof raw === 'object') return raw;
    try {
        return JSON.parse(raw);
    } catch {
        return null;
    }
};

const resolvePartyOrigin = () => {
    const host = typeof window !== 'undefined' && window.location?.hostname
        ? window.location.hostname.toLowerCase()
        : '';
    if (host.endsWith('.test') || host === 'localhost' || host === '127.0.0.1') {
        return 'https://partyplatform.test';
    }
    return 'https://mypartyplatform.com';
};

const safeUrl = (candidate) => (isSafeCelebrationUrl(candidate) ? String(candidate).trim() : '');

const resolvePartyUrl = (candidate) => {
    if (typeof candidate !== 'string') return '';
    const trimmed = candidate.trim();
    if (!trimmed) return '';
    if ((trimmed.startsWith('/card/') || trimmed.startsWith('/goodwill/')) && !trimmed.startsWith('//')) {
        return safeUrl(resolvePartyOrigin() + trimmed);
    }
    return safeUrl(trimmed);
};

/**
 * @returns {{
 *   kind: string,
 *   type: string,
 *   partyCardUrl: string,
 *   cardViewUrl: string,
 *   cardSignUrl: string,
 *   videoCinemaUrl: string,
 *   videoRecordUrl: string,
 *   signedCardUrl: string,
 *   goodwillVideoUrl: string,
 *   signatureCount: number|null,
 *   videoCount: number|null
 * } | null}
 */
export function getCelebration(post) {
    if (!post) return null;
    const meta = parseMeta(post)?.celebratory_remotion;
    const message = String(post.postMessage || '');

    let partyCardUrl = typeof meta?.remotion_url === 'string' ? meta.remotion_url : '';
    let signedCardUrl = typeof meta?.signed_card_url === 'string' ? meta.signed_card_url : '';
    const goodwillVideoUrl = typeof meta?.goodwill_video_url === 'string' ? meta.goodwill_video_url : '';
    const cardViewUrl = typeof meta?.card_view_url === 'string' ? meta.card_view_url : '';
    const cardSignUrl = typeof meta?.card_sign_url === 'string' ? meta.card_sign_url : '';
    const videoCinemaUrl = typeof meta?.video_cinema_url === 'string' ? meta.video_cinema_url : '';
    const videoRecordUrl = typeof meta?.video_record_url === 'string' ? meta.video_record_url : '';
    const kind = typeof meta?.kind === 'string' ? meta.kind : '';
    let type = typeof meta?.type === 'string' ? meta.type : '';

    if (!partyCardUrl) partyCardUrl = message.match(LEGACY_PARTY_CARD_RE)?.[1] || '';
    if (!signedCardUrl) signedCardUrl = message.match(LEGACY_SIGNED_CARD_RE)?.[1] || '';

    if (!type && (LEGACY_PARTY_CARD_RE.test(message) || LEGACY_SIGNED_CARD_RE.test(message) || /🎂\s*Happy Birthday/iu.test(message))) {
        type = 'birthday';
    }

    const safePartyCardUrl = safeUrl(partyCardUrl);
    const safeCardViewUrl = resolvePartyUrl(cardViewUrl);
    const safeCardSignUrl = resolvePartyUrl(cardSignUrl);
    const safeVideoCinemaUrl = resolvePartyUrl(videoCinemaUrl);
    const safeVideoRecordUrl = resolvePartyUrl(videoRecordUrl);
    const safeSignedCardUrl = resolvePartyUrl(signedCardUrl);
    const safeGoodwillVideoUrl = resolvePartyUrl(goodwillVideoUrl);

    if (
        !kind
        && !type
        && !safePartyCardUrl
        && !safeCardViewUrl
        && !safeVideoCinemaUrl
        && !safeSignedCardUrl
        && !safeGoodwillVideoUrl
    ) {
        return null;
    }

    return {
        kind: kind || (type || 'celebration'),
        type: type || 'celebration',
        partyCardUrl: safePartyCardUrl,
        cardViewUrl: safeCardViewUrl,
        cardSignUrl: safeCardSignUrl,
        videoCinemaUrl: safeVideoCinemaUrl,
        videoRecordUrl: safeVideoRecordUrl,
        signedCardUrl: safeSignedCardUrl,
        goodwillVideoUrl: safeGoodwillVideoUrl,
        signatureCount: Number.isFinite(Number(meta?.signature_count)) && meta?.signature_count !== null ? Number(meta.signature_count) : null,
        videoCount: Number.isFinite(Number(meta?.video_count)) && meta?.video_count !== null ? Number(meta.video_count) : null,
    };
}

/** Remove legacy raw-URL lines from a historian caption. */
export function stripCelebrationLinks(text) {
    if (!text) return text;
    return String(text)
        .replace(new RegExp(LEGACY_PARTY_CARD_RE.source, 'gimu'), '')
        .replace(new RegExp(LEGACY_SIGNED_CARD_RE.source, 'gimu'), '')
        .replace(/\n{3,}/g, '\n\n')
        .trim();
}
