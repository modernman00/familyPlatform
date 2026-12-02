import { useState, useEffect, useRef, useCallback } from 'preact/hooks';
import { apiFetch } from '../shared/apiClient';
import { notifyToast } from '../shared/bootstrap';
import { parseVideoUrl } from '../../components/profilePage/videoParser';
import { RichTextTokens } from '../feed/RichTextTokens';
import { FeedVideoGallery } from '../feed/FeedVideoGallery';
import CosmicOrrery from '../feed/CosmicOrrery';
import ScenicMotionLayer, { LIVING_SCENIC_SLUGS } from '../feed/ScenicMotionLayer';
import {
    extractPreviewableUrls,
    formatRelativeTime,
    getArcadeChallengeMeta,
    getMediaCaption,
    getPollArenaMeta,
    getPollCleanIntro,
    getPostStageMeta,
    hasPollArena,
    normalizePost,
    stripStyleToken,
    unwrapFeedResponse,
} from '../feed/feedUtils';

function formatTimelineDateLabel(rawDate) {
    if (!rawDate) return '';
    const d = new Date(String(rawDate).replace(' ', 'T'));
    if (Number.isNaN(d.getTime())) return formatRelativeTime(rawDate);
    return d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
}

function TimelinePostItem({ post, bootstrap, defaultAuthorName, defaultAuthorAvatar, onSelectHashtag }) {
    const [brokenPreviewImgUrl, setBrokenPreviewImgUrl] = useState(null);
    const [brokenAvatar, setBrokenAvatar] = useState(false);
    const [arcadeThumbFailed, setArcadeThumbFailed] = useState(false);
    const [arcadeLinkCopied, setArcadeLinkCopied] = useState(false);

    const postNo = Number(post.post_no) || 0;
    const feedHref = postNo > 0 ? `/profilePage?post_no=${encodeURIComponent(String(postNo))}#post${encodeURIComponent(String(postNo))}` : '/profilePage';

    const authorName = String(defaultAuthorName || post.fullName || 'Family Member').trim();
    const authorAvatar = brokenAvatar
        ? '/resources/images/profile/avatarM.png'
        : (defaultAuthorAvatar || post.profileImg || '/resources/images/profile/avatarM.png');

    const images = Array.isArray(post.images) ? post.images : [];
    const videos = Array.isArray(post.videos) ? post.videos : [];
    const hasWeeklyReel = Boolean(post.weekly_reel && Array.isArray(post.weekly_reel.scenes) && post.weekly_reel.scenes.length > 0);
    const hasMedia = images.length > 0 || videos.length > 0 || Boolean(post.comparison) || hasWeeklyReel;
    const stageMeta = getPostStageMeta(post);
    const pollMeta = hasPollArena(post) ? getPollArenaMeta(post) : null;
    const arcadeMeta = !hasMedia && !pollMeta ? getArcadeChallengeMeta(post) : null;
    const hasLinkPreview = Boolean(
        post.link_preview
        && (post.link_preview.image || post.link_preview.title || post.link_preview.url)
        && !post.link_preview.is_photo_link
        && !post.link_preview.is_google_photo
    );

    const captionText = pollMeta
        ? getPollCleanIntro(post)
        : (getMediaCaption(post) || (hasMedia || hasLinkPreview ? '' : stripStyleToken(post.postMessage || '')));
    const hasLivingArEmoji = Boolean(post.ar_emoji && /^[a-z0-9_]+_3d$/i.test(String(post.ar_emoji).trim()));
    const hasRichBody = Boolean(captionText || hasLivingArEmoji);

    const reactionsCount = Number(
        post.reactions_count ?? (Array.isArray(post.reactions) ? post.reactions.length : (post.likes_count ?? post.post_likes ?? 0))
    ) || 0;
    const commentsCount = Number(
        post.comments_count ?? (Array.isArray(post.comments) ? post.comments.length : 0)
    ) || 0;
    const dateLabel = formatTimelineDateLabel(post.date_created || post.post_time);

    const renderTokens = (rawText, isStageMode = false) => (
        <RichTextTokens
            text={rawText}
            arEmoji={post.ar_emoji || null}
            onSelectHashtag={onSelectHashtag}
            isStage={isStageMode}
            bootstrap={bootstrap}
            postTags={post.post_tags}
        />
    );

    return (
        <div className="sp-timeline-item" data-timeline-post-no={postNo || undefined}>
            <span className="sp-timeline-node" aria-hidden="true" />
            <article className="sp-timeline-card">
                <div className="sp-timeline-header">
                    <div className="sp-timeline-author">
                        <img
                            src={authorAvatar}
                            alt={authorName}
                            className="sp-timeline-avatar"
                            onError={() => setBrokenAvatar(true)}
                        />
                        <div className="min-w-0">
                            <div className="sp-timeline-author-name text-truncate">{authorName}</div>
                        </div>
                    </div>
                    {dateLabel && (
                        <span className="sp-timeline-date-pill">
                            <i className="bi bi-calendar3" aria-hidden="true" />
                            <span>{dateLabel}</span>
                        </span>
                    )}
                </div>

                {/* Family Arcade Challenge Card (1:1 Feed Parity) */}
                {arcadeMeta ? (
                    <div
                        className="fp-arcade-card mb-3"
                        data-testid="timeline-arcade-challenge-card"
                        style={{
                            '--fp-arcade-accent': arcadeMeta.game.accent,
                            '--fp-arcade-accent-deep': arcadeMeta.game.accentDeep,
                            '--fp-arcade-glow': arcadeMeta.game.glow,
                        }}
                    >
                        <div className="fp-arcade-card__top">
                            <div className="fp-arcade-card__brand">
                                <span className="fp-arcade-card__eyebrow">
                                    <i className={`bi ${arcadeMeta.game.icon}`} aria-hidden="true" />
                                    <span>FAMILY ARCADE CHALLENGE</span>
                                </span>
                                <h4 className="fp-arcade-card__title">
                                    {arcadeMeta.game.name} &middot; {arcadeMeta.game.tag}
                                </h4>
                                <p className="fp-arcade-card__prompt">{arcadeMeta.promptText}</p>
                            </div>
                        </div>
                        {!arcadeThumbFailed && (
                            <a
                                href={arcadeMeta.shareUrl}
                                className="fp-arcade-card__preview-link"
                                aria-label={`Open ${arcadeMeta.game.name} challenge`}
                            >
                                <img
                                    src={arcadeMeta.cardImageUrl}
                                    alt={`${arcadeMeta.game.name} challenge card`}
                                    className="fp-arcade-card__preview-img"
                                    loading="lazy"
                                    onError={() => setArcadeThumbFailed(true)}
                                />
                            </a>
                        )}
                        <div className="fp-arcade-card__actions">
                            <a href={arcadeMeta.shareUrl} className="fp-arcade-card__cta">
                                <i className="bi bi-play-fill" aria-hidden="true" />
                                <span>Accept Challenge</span>
                            </a>
                            <button
                                type="button"
                                className="fp-arcade-card__secondary"
                                onClick={async () => {
                                    const fullUrl = typeof window !== 'undefined'
                                        ? `${window.location.origin}${arcadeMeta.shareUrl}`
                                        : arcadeMeta.shareUrl;
                                    try {
                                        await navigator.clipboard.writeText(fullUrl);
                                        setArcadeLinkCopied(true);
                                        notifyToast(`${arcadeMeta.game.name} challenge link copied!`, 'success');
                                        setTimeout(() => setArcadeLinkCopied(false), 2200);
                                    } catch {
                                        notifyToast('Could not copy challenge link.', 'error');
                                    }
                                }}
                            >
                                <i className={`bi ${arcadeLinkCopied ? 'bi-check2' : 'bi-link-45deg'}`} aria-hidden="true" />
                                <span>{arcadeLinkCopied ? 'Copied' : 'Copy Link'}</span>
                            </button>
                        </div>
                    </div>
                ) : (
                    hasRichBody && (
                        !hasMedia && !pollMeta && stageMeta ? (
                            <div className="post-content mb-3">
                                <div
                                    className={`fp-text-stage fp-text-stage--${stageMeta.slug}${stageMeta.category === 'scenic' ? ' fp-text-stage--scenic' : ''}`}
                                    data-testid="feed-text-stage-card"
                                >
                                    <div className="fp-text-stage__orb fp-text-stage__orb--a" aria-hidden="true" />
                                    <div className="fp-text-stage__orb fp-text-stage__orb--b" aria-hidden="true" />
                                    {stageMeta.category === 'scenic' ? (
                                        <div className="fp-text-stage__bokeh" aria-hidden="true" />
                                    ) : (
                                        <div className="fp-text-stage__grid" aria-hidden="true" />
                                    )}
                                    {['solar_galaxy', 'andromeda_nebula', 'binary_eclipse', 'supernova_crown', 'cosmic_rings'].includes(stageMeta.slug) && (
                                        <CosmicOrrery variant={stageMeta.slug} />
                                    )}
                                    {LIVING_SCENIC_SLUGS.includes(stageMeta.slug) && (
                                        <ScenicMotionLayer variant={stageMeta.slug} />
                                    )}
                                    {stageMeta.badge && (
                                        <div className="fp-text-stage__header">
                                            <span className="fp-stage-badge">
                                                {stageMeta.slug === 'alert_pulse' && (
                                                    <span className="fp-stage-badge__pulse" aria-hidden="true" />
                                                )}
                                                <span>{stageMeta.badge}</span>
                                            </span>
                                        </div>
                                    )}
                                    <div
                                        className={`fp-text-stage__body ${
                                            captionText.length <= 120
                                                ? 'fp-text-stage__body--hero'
                                                : captionText.length <= 260
                                                    ? 'fp-text-stage__body--prose'
                                                    : 'fp-text-stage__body--extended'
                                        }`}
                                    >
                                        {renderTokens(captionText, true)}
                                    </div>
                                </div>
                            </div>
                        ) : (
                            <div className="sp-timeline-body">
                                {renderTokens(captionText, false)}
                            </div>
                        )
                    )
                )}

                {/* Family Poll Summary Card */}
                {pollMeta && post.poll && (
                    <div
                        className="p-3 mb-3 rounded-3 border"
                        style={{
                            background: 'rgba(15, 23, 42, 0.04)',
                            borderColor: 'rgba(148, 163, 184, 0.28)',
                        }}
                    >
                        <div className="small fw-bold text-uppercase mb-1" style={{ letterSpacing: '0.05em', color: '#f59e0b' }}>
                            {pollMeta.badge}
                        </div>
                        {post.poll.question && (
                            <div className="fw-bold mb-1">{post.poll.question}</div>
                        )}
                        <div className="small opacity-75">
                            {Array.isArray(post.poll.options) ? `${post.poll.options.length} options` : 'Family poll'} &middot; Open in Home Feed to cast your vote
                        </div>
                    </div>
                )}

                {/* OpenGraph Link Preview Card (1:1 PostCard.jsx Parity) */}
                {hasLinkPreview && !hasMedia && !stageMeta && !arcadeMeta && (() => {
                    const lp = post.link_preview;
                    const cleanPreviewImg = String(lp.image || '').replace(/&amp;/g, '&').trim();
                    const showPreviewImg = cleanPreviewImg !== '' && brokenPreviewImgUrl !== lp.image;
                    const lpDomainLower = String(lp.domain || lp.url || '').toLowerCase();
                    const lpUrlLower = String(lp.url || lp.original_url || '').toLowerCase();
                    const isSocialVideo = Boolean(
                        lp.is_social_video
                        || lp.is_video
                        || lpUrlLower.includes('/reel/')
                        || lpUrlLower.includes('/stories/')
                        || lpUrlLower.includes('/share/v/')
                        || lpUrlLower.includes('/share/r/')
                        || lpUrlLower.includes('/videos/')
                        || lpUrlLower.includes('facebook.com/watch')
                        || lpUrlLower.includes('fb.watch')
                        || lpUrlLower.includes('tiktok.com/')
                        || lpUrlLower.includes('youtube.com/')
                        || lpUrlLower.includes('youtu.be/')
                    );
                    const platformIconClass = lpDomainLower.includes('facebook.com') || lpDomainLower.includes('fb.watch') || lpDomainLower.includes('fb.com')
                        ? 'bi-facebook text-primary'
                        : lpDomainLower.includes('youtube.com') || lpDomainLower.includes('youtu.be')
                            ? 'bi-youtube text-danger'
                            : lpDomainLower.includes('instagram.com') || lpDomainLower.includes('instagr.am')
                                ? 'bi-instagram text-danger'
                                : lpDomainLower.includes('tiktok.com')
                                    ? 'bi-tiktok'
                                    : lpDomainLower.includes('twitter.com') || lpDomainLower.includes('x.com')
                                        ? 'bi-twitter-x'
                                        : lpDomainLower.includes('linkedin.com') || lpDomainLower.includes('lnkd.in')
                                            ? 'bi-linkedin text-primary'
                                            : lp.is_party_event
                                                ? 'bi-balloon-fill text-warning'
                                                : 'bi-globe2';

                    const isInstagramPreview = Boolean(
                        lp.is_instagram
                        || lpDomainLower.includes('instagram.com')
                        || lpDomainLower.includes('instagr.am')
                    );
                    const parsedPreviewRatio = (() => {
                        if (typeof lp.aspect_ratio !== 'string') return null;
                        const parts = lp.aspect_ratio.split('/');
                        if (parts.length !== 2) return null;
                        const w = parseFloat(parts[0]);
                        const h = parseFloat(parts[1]);
                        return Number.isFinite(w) && Number.isFinite(h) && h > 0 ? (w / h) : null;
                    })();
                    const isPortraitPreview = parsedPreviewRatio !== null
                        ? parsedPreviewRatio < 0.96
                        : (isInstagramPreview && isSocialVideo);
                    const hasBakedWhatsappPlayBadge = cleanPreviewImg.includes('stp=cmp1_');
                    const targetHref = (typeof lp.url === 'string' && lp.url.includes('/login') && lp.original_url)
                        ? lp.original_url
                        : (lp.url || lp.original_url || '#');

                    return (
                        <div
                            className="link-preview-container mb-3"
                            data-render-mode={lp.render_mode || 'external_card'}
                        >
                            <a
                                href={targetHref}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="link-preview-card text-decoration-none rounded-3 overflow-hidden shadow-sm"
                            >
                                {showPreviewImg && (
                                    <div className={`link-preview-card__media ${isPortraitPreview ? 'link-preview-card__media--portrait' : ''}`}>
                                        <img
                                            src={cleanPreviewImg}
                                            alt={lp.title || 'Link preview'}
                                            className="w-100 h-100 object-fit-cover"
                                            style={isPortraitPreview ? { objectPosition: '50% 24%' } : undefined}
                                            loading="lazy"
                                            referrerPolicy="no-referrer"
                                            onError={() => setBrokenPreviewImgUrl(lp.image)}
                                        />
                                        <span className="link-preview-card__platform-pill">
                                            {lp.site_name || lp.domain || 'Web Link'}
                                        </span>
                                        {isSocialVideo && !hasBakedWhatsappPlayBadge && (
                                            <span className="link-preview-card__play-badge" aria-hidden="true">
                                                <i className="bi bi-play-fill" />
                                            </span>
                                        )}
                                    </div>
                                )}
                                <div className="p-3 link-preview-card__body">
                                    <div className="d-flex justify-content-between align-items-center mb-1 link-preview-card__eyebrow">
                                        <small className="text-uppercase fw-semibold">{lp.domain || lp.site_name || 'External Link'}</small>
                                        <small className="fw-medium link-preview-card__type">
                                            <i className="bi bi-lightning-charge-fill me-1" aria-hidden="true" /> Rich Preview
                                        </small>
                                    </div>
                                    <div className="d-flex align-items-start gap-3">
                                        {!showPreviewImg && (
                                            <div className="link-preview-card__icon-tile" aria-hidden="true">
                                                <i className={`bi ${platformIconClass}`} />
                                            </div>
                                        )}
                                        <div className="min-w-0 flex-grow-1">
                                            <h4 className="h6 fw-bold mb-1 link-preview-card__title">{lp.title || targetHref}</h4>
                                            {lp.description && (
                                                <p className="small mb-2 link-preview-card__desc">{lp.description}</p>
                                            )}
                                        </div>
                                    </div>
                                    <div className="pt-2 d-flex justify-content-between align-items-center link-preview-card__footer">
                                        <span className="small text-truncate link-preview-card__url" style={{ maxWidth: '58%' }}>
                                            {lp.site_name || lp.domain || 'Web Link'}
                                        </span>
                                        <span className="badge rounded-pill px-3 py-1 link-preview-card__cta d-inline-flex align-items-center">
                                            {lp.cta_label || 'Open Link →'}
                                        </span>
                                    </div>
                                </div>
                            </a>
                        </div>
                    );
                })()}

                {/* Native Video Gallery */}
                {videos.length > 0 && (
                    <div className="mb-3">
                        <FeedVideoGallery
                            videos={videos}
                            postNo={post.post_no}
                        />
                    </div>
                )}

                {/* Photo Grid */}
                {images.length > 0 && (
                    <div className={`sp-timeline-media-grid ${images.length === 1 ? 'is-single' : ''}`}>
                        {images.slice(0, 3).map((imgSrc, idx) => (
                            <a
                                key={`${postNo}-img-${idx}`}
                                href={feedHref}
                                className="sp-timeline-media-thumb"
                                title="Open post photo in Home Feed"
                            >
                                <img
                                    src={imgSrc}
                                    alt="Timeline post photo"
                                    loading="lazy"
                                />
                                {idx === 2 && images.length > 3 && (
                                    <span className="sp-timeline-media-more">+{images.length - 3}</span>
                                )}
                            </a>
                        ))}
                    </div>
                )}

                <div className="sp-timeline-footer">
                    <div className="sp-timeline-stats">
                        <span className="sp-timeline-stat-pill">
                            <i className="bi bi-heart-fill text-danger" aria-hidden="true" />
                            <span>{reactionsCount}</span>
                        </span>
                        <span className="sp-timeline-stat-pill">
                            <i className="bi bi-chat-dots-fill text-primary" aria-hidden="true" />
                            <span>{commentsCount}</span>
                        </span>
                    </div>
                    {postNo > 0 && (
                        <a
                            href={feedHref}
                            className="sp-timeline-view-btn"
                            data-spin="true"
                        >
                            <span>View in Feed</span>
                            <i className="bi bi-arrow-right-short" aria-hidden="true" />
                        </a>
                    )}
                </div>
            </article>
        </div>
    );
}

export function SeeProfileTimelineIsland({ bootstrap = {} }) {
    const [posts, setPosts] = useState(() => {
        const seed = Array.isArray(bootstrap.timelinePosts) ? bootstrap.timelinePosts : [];
        return seed.map(normalizePost).filter(Boolean);
    });
    const [hasMore, setHasMore] = useState(Boolean(bootstrap.timelineHasMore));
    const [nextCursor, setNextCursor] = useState(bootstrap.timelineNextCursor || null);
    const [page, setPage] = useState(1);
    const [loadingMore, setLoadingMore] = useState(false);
    const hydratedPreviewPostNosRef = useRef(new Set());

    const memberId = String(bootstrap.memberId || '').trim();
    const isOwnProfile = Boolean(bootstrap.isOwnProfile);

    // Lazy OpenGraph / Google Photos album hydration for any cold posts without pre-hydrated link_preview
    // (Matches FeedShell.jsx lines 417-488 1:1)
    useEffect(() => {
        if (posts.length === 0) return;

        posts.forEach((post) => {
            const pKey = String(post?.post_no || '');
            if (!pKey || hydratedPreviewPostNosRef.current.has(pKey)) return;
            if (post.link_preview || (Array.isArray(post.videos) && post.videos.length > 0)) return;
            const rawMsg = String(post.postMessage || '');
            if (!rawMsg) return;

            const allMatches = extractPreviewableUrls(rawMsg, 6);
            const candidateUrls = allMatches.filter((u) => {
                if (/\.(?:jpe?g|png|webp|avif|gif)(?:\?.*)?$/i.test(u)) return false;
                if (parseVideoUrl(u)) return false;
                return true;
            }).slice(0, 6);

            if (candidateUrls.length === 0) return;
            hydratedPreviewPostNosRef.current.add(pKey);

            Promise.all(
                candidateUrls.map((u) =>
                    apiFetch(`/api/link-preview?url=${encodeURIComponent(u)}`, { method: 'GET', timeoutMs: 20000 }, bootstrap)
                        .then((res) => (res?.status === 'success' && res?.data ? res.data : (res?.message?.data || null)))
                        .catch(() => null)
                )
            ).then((results) => {
                const valid = results.filter(Boolean);
                if (valid.length === 0) return;

                setPosts((prev) => prev.map((cur) => {
                    if (String(cur.post_no) !== pKey) return cur;
                    const mergedAlbumVideos = [];
                    const mergedProxiedVideos = [];
                    const mergedAlbumImages = [];

                    valid.forEach((d) => {
                        if (Array.isArray(d.album_videos)) {
                            d.album_videos.forEach((vUrl, vIdx) => {
                                if (!vUrl || mergedAlbumVideos.length >= 6) return;
                                mergedAlbumVideos.push(vUrl);
                                const proxied = Array.isArray(d.proxied_album_videos) && d.proxied_album_videos[vIdx]
                                    ? d.proxied_album_videos[vIdx]
                                    : vUrl;
                                mergedProxiedVideos.push(proxied);
                            });
                        }
                        if (Array.isArray(d.album_images)) {
                            d.album_images.forEach((img) => {
                                if (img && !mergedAlbumImages.includes(img) && mergedAlbumImages.length < 6) {
                                    mergedAlbumImages.push(img);
                                }
                            });
                        }
                    });

                    const primaryPreview = {
                        ...valid[0],
                        ...(mergedAlbumVideos.length > 0 ? { album_videos: mergedAlbumVideos, proxied_album_videos: mergedProxiedVideos } : {}),
                        ...(mergedAlbumImages.length > 0 ? { album_images: mergedAlbumImages } : {}),
                    };

                    return normalizePost({
                        ...cur,
                        link_preview: cur.link_preview || primaryPreview,
                        displayMessage: undefined,
                    });
                }));
            }).catch(() => {});
        });
    }, [posts, bootstrap]);

    const handleSelectHashtag = useCallback((tag) => {
        if (!tag || typeof window === 'undefined') return;
        window.location.href = `/profilePage?hashtag=${encodeURIComponent(tag)}`;
    }, []);

    const handleLoadMore = useCallback(async () => {
        if (loadingMore || !hasMore || !memberId) return;
        setLoadingMore(true);
        try {
            const nextPage = page + 1;
            const params = new URLSearchParams({
                limit: '10',
                page: String(nextPage),
                person_id: memberId,
            });
            if (nextCursor) {
                params.set('cursor', String(nextCursor));
            } else {
                params.set('offset', String((nextPage - 1) * 10));
            }
            const res = await apiFetch(`/post/getAllPostCommentByFamCode?${params.toString()}`, { method: 'GET', timeoutMs: 30000 }, bootstrap);
            const { items, pagination } = unwrapFeedResponse(res);
            const normalized = items.map(normalizePost).filter(Boolean);
            setPosts((prev) => {
                const seen = new Set(prev.map((p) => String(p.post_no)));
                const fresh = normalized.filter((p) => !seen.has(String(p.post_no)));
                return [...prev, ...fresh];
            });
            setPage(nextPage);
            setHasMore(Boolean(pagination?.hasMore ?? pagination?.has_more));
            setNextCursor(pagination?.nextCursor ?? pagination?.next_cursor ?? null);
        } catch {
            notifyToast('Unable to load older timeline posts right now.', 'error');
        } finally {
            setLoadingMore(false);
        }
    }, [loadingMore, hasMore, memberId, page, nextCursor, bootstrap]);

    if (posts.length === 0) {
        return (
            <div className="sp-empty-gallery-placeholder">
                <i className="bi bi-chat-square-text" aria-hidden="true" />
                <span>No timeline posts shared yet.</span>
                {isOwnProfile && (
                    <a
                        href="/profilePage"
                        className="btn btn-sm btn-primary rounded-pill px-3 ms-2"
                        style={{ minHeight: '44px', display: 'inline-flex', alignItems: 'center', whiteSpace: 'nowrap', flexShrink: 0 }}
                    >
                        Share a Moment
                    </a>
                )}
            </div>
        );
    }

    return (
        <>
            <div className="sp-timeline-feed">
                {posts.map((post) => (
                    <TimelinePostItem
                        key={post.post_no}
                        post={post}
                        bootstrap={bootstrap}
                        defaultAuthorName={bootstrap.memberName}
                        defaultAuthorAvatar={bootstrap.memberAvatar}
                        onSelectHashtag={handleSelectHashtag}
                    />
                ))}
            </div>
            {hasMore && (
                <div className="d-flex justify-content-center pt-3">
                    <button
                        type="button"
                        className="btn btn-outline-secondary rounded-pill px-4 fw-semibold d-inline-flex align-items-center gap-2"
                        style={{ minHeight: '44px', whiteSpace: 'nowrap', flexShrink: 0 }}
                        disabled={loadingMore}
                        onClick={handleLoadMore}
                    >
                        {loadingMore && (
                            <span className="spinner-border spinner-border-sm" role="status" aria-hidden="true" />
                        )}
                        <span>{loadingMore ? 'Loading more memories…' : 'Load More Memories'}</span>
                    </button>
                </div>
            )}
        </>
    );
}
