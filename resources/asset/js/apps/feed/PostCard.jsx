import { useState, useEffect, useRef } from 'preact/hooks';
import { memo } from 'preact/compat';
import { apiFetch } from '../shared/apiClient';
import { notifyToast } from '../shared/bootstrap';
import { HEIRLOOM_REACTIONS, getHeirloomGlassSvg } from '../../components/profilePage/heirloomGlassReactions';
import { CommentThread } from './CommentThread';
import { FeedVideoGallery } from './FeedVideoGallery';
import { RichTextTokens } from './RichTextTokens';
import { formatPostTagForViewer } from './kinshipMentions';
import CosmicOrrery from './CosmicOrrery';
import ScenicMotionLayer, { LIVING_SCENIC_SLUGS } from './ScenicMotionLayer';
import { createLazyModal } from '../shared/lazyIslandModal';
import { CelebrationActions } from './CelebrationActions';
import { getCelebration, stripCelebrationLinks } from './celebrationMeta';

const LazyWeeklyFunFactsPlayer = createLazyModal(
    () => import(/* webpackChunkName: "feed-weekly-reel" */ './WeeklyFunFactsPlayer'),
    'WeeklyFunFactsPlayer'
);
import {
    TEXT_STAGE_CATALOG,
    formatRelativeTime,
    getArcadeChallengeMeta,
    getAvatarUrl,
    getInitials,
    getMediaCaption,
    getPollArenaMeta,
    getPollCleanIntro,
    getPostImageUrl,
    getPostStageMeta,
    hasPollArena,
    isGifMedia,
    isOwnPost,
    stripLocalVideoPaths,
    stripStyleToken,
} from './feedUtils';

const OPTION_LETTERS = ['A', 'B', 'C', 'D', 'E', 'F'];

export const PostCard = memo(function PostCard({
    post,
    bootstrap,
    isFirstPost = false,
    isHighlighted = false,
    onReactPost,
    onVotePoll,
    onMutateComments,
    onUpdatePost,
    onDeletePost,
    onSelectHashtag,
    onOpenLightbox,
    onOpenVideo,
    onOpenPostViewers,
    onOpenCommentViewers,
    onOpenSharePortal,
}) {
    const currentUserId = String(bootstrap?.userId || '');
    const ownPost = isOwnPost(post, currentUserId);
    const [brokenAvatar, setBrokenAvatar] = useState(false);
    const [brokenLivingAvatar, setBrokenLivingAvatar] = useState(false);
    const [showReactionPicker, setShowReactionPicker] = useState(false);
    const [commentsExpanded, setCommentsExpanded] = useState(false);
    const [isEditing, setIsEditing] = useState(false);
    const [editDraft, setEditDraft] = useState('');
    const [savingEdit, setSavingEdit] = useState(false);
    const [confirmingDelete, setConfirmingDelete] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [votingPoll, setVotingPoll] = useState(false);
    const [savedMemory, setSavedMemory] = useState(() => {
        if (post._saved) return true;
        try {
            const list = JSON.parse(localStorage.getItem('fp_saved_memories') || '[]');
            return Array.isArray(list) && list.includes(String(post.post_no));
        } catch {
            return false;
        }
    });
    const [sliderPos, setSliderPos] = useState(50);
    const [thenNowSide, setThenNowSide] = useState(false);
    const [playingTimeWarp, setPlayingTimeWarp] = useState(false);
    const [repostingThenNow, setRepostingThenNow] = useState(false);
    const [postingTimeWarpReel, setPostingTimeWarpReel] = useState(false);
    const warpRafRef = useRef(null);

    useEffect(() => {
        if (!playingTimeWarp) {
            if (warpRafRef.current) {
                cancelAnimationFrame(warpRafRef.current);
                warpRafRef.current = null;
            }
            return undefined;
        }
        const t0 = performance.now();
        const duration = 3600;
        const tick = (now) => {
            const elapsed = (now - t0) % duration;
            const pct = Math.round(((1 - Math.cos((elapsed / duration) * 2 * Math.PI)) / 2) * 100);
            setSliderPos(pct);
            warpRafRef.current = requestAnimationFrame(tick);
        };
        warpRafRef.current = requestAnimationFrame(tick);
        return () => {
            if (warpRafRef.current) {
                cancelAnimationFrame(warpRafRef.current);
                warpRafRef.current = null;
            }
        };
    }, [playingTimeWarp]);
    const [brokenPreviewImgUrl, setBrokenPreviewImgUrl] = useState(null);
    const [brokenPhotoUrls, setBrokenPhotoUrls] = useState({});
    const [singleImgLoaded, setSingleImgLoaded] = useState(false);
    const [carouselMediaLoaded, setCarouselMediaLoaded] = useState(false);
    const [carouselIdx, setCarouselIdx] = useState(0);
    const [carouselAspect, setCarouselAspect] = useState('4 / 3');
    const [slideAspects, setSlideAspects] = useState({});
    const [slideFocals, setSlideFocals] = useState({});
    const carouselTrackRef = useRef(null);
    const [convertingStage, setConvertingStage] = useState(false);
    const [arcadeThumbFailed, setArcadeThumbFailed] = useState(false);
    const [arcadeLinkCopied, setArcadeLinkCopied] = useState(false);
    const reactionCloseTimerRef = useRef(null);
    const reactionLongPressTimerRef = useRef(null);
    const reactionWrapperRef = useRef(null);
    const longPressedRef = useRef(false);

    const openReactionPicker = () => {
        if (reactionCloseTimerRef.current) {
            clearTimeout(reactionCloseTimerRef.current);
            reactionCloseTimerRef.current = null;
        }
        setShowReactionPicker(true);
    };

    const scheduleCloseReactionPicker = () => {
        if (reactionCloseTimerRef.current) {
            clearTimeout(reactionCloseTimerRef.current);
        }
        reactionCloseTimerRef.current = setTimeout(() => {
            setShowReactionPicker(false);
        }, 180);
    };

    useEffect(() => {
        if (!showReactionPicker) return undefined;
        const onDocClick = (e) => {
            if (reactionWrapperRef.current && !reactionWrapperRef.current.contains(e.target)) {
                setShowReactionPicker(false);
            }
        };
        const onKey = (e) => {
            if (e.key === 'Escape') setShowReactionPicker(false);
        };
        document.addEventListener('pointerdown', onDocClick);
        document.addEventListener('keydown', onKey);
        return () => {
            document.removeEventListener('pointerdown', onDocClick);
            document.removeEventListener('keydown', onKey);
        };
    }, [showReactionPicker]);

    useEffect(() => () => {
        if (reactionCloseTimerRef.current) clearTimeout(reactionCloseTimerRef.current);
        if (reactionLongPressTimerRef.current) clearTimeout(reactionLongPressTimerRef.current);
    }, []);

    const rawFullName = String(post.fullName || '').trim();
    const fallbackName = `${post.firstName || ''} ${post.lastName || ''}`.trim();
    const authorName = (rawFullName && (!post.id || rawFullName.toLowerCase() !== String(post.id).toLowerCase()))
        ? rawFullName
        : (fallbackName || 'Family Member');
    const authorIdStr = String(post.id || '').trim();
    const authorProfileHref = authorIdStr ? `/allMembers/seeProfile/${encodeURIComponent(authorIdStr)}` : null;
    const stageMeta = getPostStageMeta(post);
    const pollMeta = hasPollArena(post) ? getPollArenaMeta(post) : null;
    const reactionList = Object.values(HEIRLOOM_REACTIONS).filter(
        (r, idx, arr) => arr.findIndex((x) => x.key === r.key) === idx
    );

    const isOfficial = Boolean(post.is_official || post.id === 'FAMILY_PLATFORM_OFFICIAL');
    const isHistorian = Boolean(post.is_historian || post.id === 'FAMILY_HISTORIAN');
    const allowSharing = post.allow_sharing !== false && post.allow_sharing !== 0 && post.allow_sharing !== '0';
    const canSharePost = ownPost || isHistorian || isOfficial || allowSharing;
    const [togglingSharePref, setTogglingSharePref] = useState(false);
    const isTaggedSelf = Array.isArray(post.post_tags)
        && post.post_tags.some((t) => String(t.user_id || t.id) === currentUserId);

    const images = Array.isArray(post.images) ? post.images : [];
    const videos = Array.isArray(post.videos) ? post.videos : [];
    const hasWeeklyReel = Boolean(post.weekly_reel && Array.isArray(post.weekly_reel.scenes) && post.weekly_reel.scenes.length > 0);
    const hasMedia = images.length > 0 || videos.length > 0 || Boolean(post.comparison) || hasWeeklyReel;
    const hasLinkPreview = Boolean(
        post.link_preview && (post.link_preview.image || post.link_preview.title || post.link_preview.url)
    );
    const rawCaptionText = getMediaCaption(post) || (hasMedia || hasLinkPreview ? '' : stripStyleToken(post.postMessage || ''));
    const celebration = isHistorian ? getCelebration(post) : null;
    const captionText = celebration ? stripCelebrationLinks(rawCaptionText) : rawCaptionText;
    const handleCelebrationWish = (e) => {
        const article = e?.currentTarget?.closest('article');
        setCommentsExpanded(true);
        window.setTimeout(() => {
            article?.querySelector('.comment-composer__input')?.focus();
        }, 60);
    };
    const hasLivingArEmoji = Boolean(post.ar_emoji && /^[a-z0-9_]+_3d$/i.test(String(post.ar_emoji).trim()));
    const hasRichBody = Boolean(captionText || hasLivingArEmoji);
    const arcadeMeta = !hasMedia && !pollMeta ? getArcadeChallengeMeta(post) : null;

    const cardAccentStyle = {
        borderRadius: isOfficial || isHistorian || isTaggedSelf ? '12px' : '8px',
        backgroundColor: 'var(--card-bg, #ffffff)',
        ...(isOfficial
            ? { borderLeft: '4px solid #059669' }
            : isHistorian
                ? { borderLeft: '4px solid #4338ca' }
                : isTaggedSelf
                    ? { borderLeft: '4px solid #a31621' }
                    : {}),
    };

    const renderTokens = (rawText) => (
        <RichTextTokens
            text={rawText}
            arEmoji={post.ar_emoji || null}
            onSelectHashtag={onSelectHashtag}
            isStage={Boolean(stageMeta)}
            bootstrap={bootstrap}
            postTags={post.post_tags}
        />
    );

    const handleEditClick = () => {
        const postNoInput = document.getElementById('editPostNo');
        const textarea = document.getElementById('postMessage');
        const editor = document.getElementById('postMessageEditor');
        const modalEl = document.getElementById('postModal');
        const notice = document.getElementById('editPostNotice');

        if (postNoInput && textarea && modalEl && window.bootstrap?.Modal) {
            const currentStyle = post?.post_style || '';
            const styleInput = document.getElementById('composerPostStyleInput');
            const cleanText = stripLocalVideoPaths(stripStyleToken(post.postMessage || ''));
            const applyEditModalState = () => {
                if (styleInput) styleInput.value = currentStyle;
                if (typeof window.__setComposerTextStage === 'function') {
                    window.__setComposerTextStage(currentStyle);
                }
                postNoInput.value = String(post.post_no);
                textarea.value = cleanText;
                if (typeof window.syncTextareaToEditor === 'function') {
                    window.syncTextareaToEditor(true);
                } else if (editor) {
                    editor.textContent = cleanText;
                    editor.dispatchEvent(new Event('input', { bubbles: true }));
                }
                if (notice) notice.classList.remove('d-none');
                const modalTitle = document.getElementById('postModalLabel');
                if (modalTitle) modalTitle.textContent = 'Edit Post';
            };
            applyEditModalState();
            modalEl.addEventListener('shown.bs.modal', applyEditModalState, { once: true });
            window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
            return;
        }

        setEditDraft(stripLocalVideoPaths(stripStyleToken(post.postMessage)));
        setIsEditing(true);
    };

    const handleSaveEdit = async () => {
        const clean = editDraft.trim();
        if ((!clean && !hasMedia) || savingEdit) return;
        setSavingEdit(true);
        const previousMsg = post.postMessage;
        const previousDisplay = post.displayMessage;
        const localVideoMatches = String(previousMsg || '').match(/\/resources\/videos\/posts\/[^\s"'<>]+/gi) || [];
        let optimisticMsg = clean;
        localVideoMatches.forEach((vUrl) => {
            if (!optimisticMsg.includes(vUrl)) {
                optimisticMsg = optimisticMsg ? `${optimisticMsg}\n\n${vUrl}` : vUrl;
            }
        });
        onUpdatePost?.(post.post_no, { postMessage: optimisticMsg, displayMessage: clean });
        try {
            const res = await apiFetch(`/post/${encodeURIComponent(post.post_no)}`, {
                method: 'PUT',
                body: { postMessage: clean },
                timeoutMs: 45000,
            }, bootstrap);
            if (res?.message && typeof res.message === 'object') {
                onUpdatePost?.(post.post_no, res.message);
            }
            setIsEditing(false);
            notifyToast('Post updated', 'success');
        } catch (err) {
            onUpdatePost?.(post.post_no, { postMessage: previousMsg, displayMessage: previousDisplay });
            notifyToast(err?.message || 'Could not update post.', 'error');
        } finally {
            setSavingEdit(false);
        }
    };

    const handleRepost = async () => {
        if (!canSharePost) {
            notifyToast('The author has turned off sharing for this post.', 'warning');
            return;
        }
        try {
            const res = await apiFetch(`/post/${encodeURIComponent(post.post_no)}/repost`, {
                method: 'POST',
                body: { reflection_message: '' },
                timeoutMs: 30000,
            }, bootstrap);
            notifyToast(
                ownPost
                    ? 'Reposted to your family feed'
                    : (res?.author_notified ? `Shared to family feed (${authorName} notified)` : 'Shared to your family feed'),
                'success'
            );
        } catch (err) {
            notifyToast(err?.message || 'Unable to repost.', 'error');
        }
    };

    const handleToggleAllowSharing = async () => {
        if (!ownPost || togglingSharePref) return;
        const nextAllow = !allowSharing;
        setTogglingSharePref(true);
        onUpdatePost?.(post.post_no, { allow_sharing: nextAllow });
        try {
            await apiFetch(`/post/${encodeURIComponent(post.post_no)}`, {
                method: 'PUT',
                body: { allow_sharing: nextAllow },
                timeoutMs: 30000,
            }, bootstrap);
            notifyToast(
                nextAllow
                    ? 'Family members can now share this post (you will be notified)'
                    : 'Sharing locked — only you can share this post',
                'success'
            );
        } catch (err) {
            onUpdatePost?.(post.post_no, { allow_sharing: !nextAllow });
            notifyToast(err?.message || 'Could not update sharing preference.', 'error');
        } finally {
            setTogglingSharePref(false);
        }
    };

    const handleConfirmDelete = async () => {
        if (deleting) return;
        setDeleting(true);
        const encodedPostNo = encodeURIComponent(post.post_no);
        try {
            try {
                await apiFetch(`/post/${encodedPostNo}`, {
                    method: 'DELETE',
                    timeoutMs: 45000,
                }, bootstrap);
            } catch (deleteErr) {
                if (deleteErr?.status === 405) {
                    await apiFetch(`/post/${encodedPostNo}/delete`, {
                        method: 'POST',
                        body: {},
                        timeoutMs: 45000,
                    }, bootstrap);
                } else {
                    throw deleteErr;
                }
            }
            onDeletePost?.(post.post_no);
            notifyToast('Post deleted', 'success');
        } catch (err) {
            notifyToast(err?.message || 'Unable to delete post.', 'error');
        } finally {
            setDeleting(false);
            setConfirmingDelete(false);
        }
    };

    const handleUntagSelf = async () => {
        try {
            await apiFetch(`/api/posts/${encodeURIComponent(post.post_no)}/untag`, {
                method: 'POST',
            }, bootstrap);
            const filteredTags = (post.post_tags || []).filter(
                (t) => String(t.user_id || t.id) !== currentUserId
            );
            onUpdatePost?.(post.post_no, { post_tags: filteredTags });
            notifyToast('Tag removed from post', 'success');
        } catch (err) {
            notifyToast(err?.message || 'Could not remove tag.', 'error');
        }
    };

    const handleVoteOption = async (optionId) => {
        if (votingPoll) return;
        setVotingPoll(true);
        try {
            await onVotePoll?.(post.post_no, optionId);
        } finally {
            setVotingPoll(false);
        }
    };

    const handleSetPostStage = async (styleSlug) => {
        if (!post?.post_no || convertingStage) return;
        const prevStyle = post.post_style || null;
        const prevMsg = post.postMessage || '';
        const prevDisplay = post.displayMessage;
        const cleanSlug = !styleSlug || styleSlug === 'none' ? null : String(styleSlug).toLowerCase();
        const stripped = stripStyleToken(prevMsg);
        const nextMsg = cleanSlug ? `[style:${cleanSlug}] ${stripped}` : stripped;

        setConvertingStage(true);
        onUpdatePost?.(post.post_no, {
            post_style: cleanSlug,
            postMessage: nextMsg,
            displayMessage: stripped,
        });

        try {
            const res = await apiFetch(
                `/post/${encodeURIComponent(post.post_no)}`,
                {
                    method: 'PUT',
                    body: { post_style: cleanSlug || 'none' },
                },
                bootstrap
            );
            const payload = res?.message && typeof res.message === 'object' ? res.message : res;
            if (payload && typeof payload === 'object' && (payload.post_style !== undefined || payload.postMessage)) {
                onUpdatePost?.(post.post_no, {
                    post_style: payload.post_style !== undefined ? (payload.post_style || null) : cleanSlug,
                    postMessage: payload.postMessage || nextMsg,
                });
            }
            const stageObj = TEXT_STAGE_CATALOG.find((s) => s.slug === cleanSlug);
            notifyToast(stageObj ? `Converted to ${stageObj.label}` : 'Reverted to standard text post', 'success');
        } catch (err) {
            onUpdatePost?.(post.post_no, {
                post_style: prevStyle,
                postMessage: prevMsg,
                displayMessage: prevDisplay,
            });
            notifyToast(err?.message || 'Unable to update post design right now.', 'error');
        } finally {
            setConvertingStage(false);
        }
    };

    const handleCyclePostStage = () => {
        if (!post?.post_no || convertingStage) return;
        const order = TEXT_STAGE_CATALOG.map((s) => s.slug);
        const current = post.post_style || null;
        const idx = current ? order.indexOf(current) : -1;
        const nextSlug = order[(idx + 1) % order.length];
        handleSetPostStage(nextSlug);
    };

    const handleShare = async () => {
        if (!canSharePost) {
            notifyToast('The author has turned off sharing for this post.', 'warning');
            return;
        }
        if (typeof onOpenSharePortal === 'function') {
            onOpenSharePortal(post);
            return;
        }
        try {
            await apiFetch(`/api/posts/${encodeURIComponent(post.post_no)}/share`, {
                method: 'POST',
                body: { channel: 'copy' },
            }, bootstrap);
        } catch {
            // Non-blocking notification
        }
        const shareUrl = `${window.location.origin}/post/${encodeURIComponent(post.post_no)}`;
        if (typeof window !== 'undefined' && typeof window.$clipboard === 'function') {
            window.$clipboard(shareUrl, ownPost ? 'Post link copied!' : `Post link copied (${authorName} notified)!`);
        } else if (typeof navigator !== 'undefined' && navigator.clipboard) {
            await navigator.clipboard.writeText(shareUrl).catch(() => {});
            notifyToast(ownPost ? 'Post link copied!' : `Post link copied (${authorName} notified)!`, 'success');
        }
    };

    const pollOptions = post?.poll?.options || [];
    const totalPollVotes = Number(post?.poll?.total_votes)
        || pollOptions.reduce((sum, o) => sum + Number(o.vote_count || 0), 0);
    const votedIds = Array.isArray(post?.poll?.user_voted_option_id)
        ? post.poll.user_voted_option_id.map(String)
        : (post?.poll?.user_voted_option_id ? [String(post.poll.user_voted_option_id)] : []);
    let leadingOptionId = null;
    if (totalPollVotes > 0 && pollOptions.length > 0) {
        const maxVotes = Math.max(...pollOptions.map((o) => Number(o.vote_count || 0)));
        if (maxVotes > 0) {
            const leader = pollOptions.find((o) => Number(o.vote_count || 0) === maxVotes);
            if (leader) leadingOptionId = String(leader.option_id);
        }
    }

    const activeReactionMeta = post.user_reaction ? HEIRLOOM_REACTIONS[post.user_reaction] : null;
    const commentCount = Array.isArray(post.comments) ? post.comments.length : 0;
    const viewCount = Number(post.views_count ?? post.view_count ?? 0);
    const famBadgeStyle = post.target_scope === 'birth'
        ? { color: '#7f1d1d', backgroundColor: '#fee2e2', borderColor: '#fca5a5', fontSize: '0.78rem', fontWeight: 'normal', padding: '2px 8px', whiteSpace: 'nowrap', flexShrink: 0 }
        : post.target_scope === 'married'
            ? { color: '#14532d', backgroundColor: '#dcfce7', borderColor: '#86efac', fontSize: '0.78rem', fontWeight: 'normal', padding: '2px 8px', whiteSpace: 'nowrap', flexShrink: 0 }
            : { fontSize: '0.78rem', fontWeight: 'normal', padding: '2px 8px', whiteSpace: 'nowrap', flexShrink: 0 };

    return (
        <article
            id={`post${post.post_no}`}
            data-post-no={post.post_no}
            className={`card border-0 shadow-sm mb-4 p-3 feed-post-card ${isHighlighted ? 'highlighted-post' : ''}`}
            style={cardAccentStyle}
        >
            {/* Tagged with You Heritage Ribbon */}
            {isTaggedSelf && (
                <div
                    className="d-flex align-items-center justify-content-between mb-2 py-1 px-2 rounded-2 shadow-2xs"
                    style={{ background: 'rgba(163,22,33,0.06)', border: '1px solid rgba(163,22,33,0.18)' }}
                >
                    <div className="d-flex align-items-center gap-1" style={{ color: '#8a1019', fontSize: '0.78rem', fontWeight: 600 }}>
                        <i className="bi bi-tag-fill" style={{ fontSize: '0.82rem' }} aria-hidden="true" />
                        <span>You are tagged in this family memory</span>
                    </div>
                    <span className="badge rounded-pill bg-white text-muted border px-2 py-1 shadow-2xs" style={{ fontSize: '0.7rem', fontWeight: 500 }}>
                        Living Memory
                    </span>
                </div>
            )}

            {/* Classic Post Author Header */}
            <div className="d-flex align-items-center mb-3">
                {(() => {
                    const livingVideoSrc = typeof post.livingAvatarUrl === 'string' && post.livingAvatarUrl
                        ? post.livingAvatarUrl
                        : (typeof post.living_avatar_url === 'string' && post.living_avatar_url ? post.living_avatar_url : '');
                    const avatarNode = (livingVideoSrc && !brokenLivingAvatar) ? (
                        <div className="position-relative d-inline-flex flex-shrink-0" style={{ width: '42px', height: '42px' }}>
                            <video
                                src={livingVideoSrc}
                                poster={getAvatarUrl(post)}
                                width="42"
                                height="42"
                                autoPlay
                                muted
                                loop
                                playsInline
                                preload="metadata"
                                aria-label={`${authorName} living profile picture`}
                                className="rounded-circle flex-shrink-0"
                                style={{ width: '42px', height: '42px', objectFit: 'cover', border: '2px solid #f59e0b', background: '#0f172a' }}
                                onError={() => setBrokenLivingAvatar(true)}
                            />
                            <span
                                aria-hidden="true"
                                style={{
                                    position: 'absolute',
                                    right: '-2px',
                                    bottom: '-2px',
                                    width: '16px',
                                    height: '16px',
                                    borderRadius: '999px',
                                    background: '#f59e0b',
                                    color: '#0f172a',
                                    fontSize: '9px',
                                    fontWeight: 800,
                                    display: 'flex',
                                    alignItems: 'center',
                                    justifyContent: 'center',
                                    border: '1.5px solid #ffffff',
                                }}
                            >
                                ▶
                            </span>
                        </div>
                    ) : brokenAvatar ? (
                        <div
                            className="rounded-circle d-inline-flex align-items-center justify-content-center fw-bold text-white flex-shrink-0"
                            style={{ width: '40px', height: '40px', backgroundColor: '#a31621', fontSize: '0.85rem' }}
                        >
                            {getInitials(post.firstName, post.lastName)}
                        </div>
                    ) : (
                        <img
                            src={getAvatarUrl(post)}
                            alt={authorName}
                            width="40"
                            height="40"
                            className="rounded-circle flex-shrink-0"
                            style={{ width: '40px', height: '40px', objectFit: 'cover' }}
                            onError={() => setBrokenAvatar(true)}
                        />
                    );

                    return authorProfileHref ? (
                        <a
                            href={authorProfileHref}
                            className="me-3 flex-shrink-0 text-decoration-none d-inline-flex align-items-center justify-content-center"
                            style={{ minWidth: '44px', minHeight: '44px' }}
                            title={`View ${authorName}'s profile`}
                            aria-label={`View ${authorName}'s profile`}
                        >
                            {avatarNode}
                        </a>
                    ) : (
                        <div className="me-3 flex-shrink-0 d-inline-flex align-items-center justify-content-center">
                            {avatarNode}
                        </div>
                    );
                })()}

                <div className="flex-grow-1 min-w-0">
                    <div className="d-flex justify-content-between align-items-center gap-2">
                        <div className="min-w-0">
                            <div className="d-flex align-items-center flex-wrap gap-1">
                                <h3 className="h6 mb-0 fw-semibold" style={{ fontSize: '1.05rem', color: 'var(--text-main, #0f172a)' }}>
                                    {authorProfileHref ? (
                                        <a
                                            href={authorProfileHref}
                                            className="text-decoration-none"
                                            style={{ color: 'inherit' }}
                                            title={`View ${authorName}'s profile`}
                                        >
                                            {authorName}
                                        </a>
                                    ) : authorName}
                                </h3>
                                {isOfficial && (
                                    <span
                                        className="badge rounded-pill text-white ms-1 px-2 py-1 d-inline-flex align-items-center gap-1 shadow-2xs"
                                        style={{ background: 'linear-gradient(135deg, #059669 0%, #10b981 100%)', fontSize: '0.72rem', fontWeight: 600 }}
                                        title="Verified FamilyPlatform Account"
                                    >
                                        <i className="bi bi-patch-check-fill" style={{ color: '#ffffff', fontSize: '0.75rem' }} aria-hidden="true" />
                                        <span>Official Update</span>
                                    </span>
                                )}
                                {isHistorian && (() => {
                                    const badgeCfg = celebration?.kind === 'group_card'
                                        ? { bg: 'linear-gradient(135deg, #9f1239 0%, #b45309 100%)', title: 'Signed PartyPlatform Group Card', emoji: '💌', text: 'Group Card' }
                                        : celebration?.kind === 'goodwill_video'
                                            ? { bg: 'linear-gradient(135deg, #4338ca 0%, #db2777 100%)', title: 'PartyPlatform Goodwill Video Tributes', emoji: '🎬', text: 'Video Tributes' }
                                            : celebration?.type === 'birthday'
                                                ? { bg: 'linear-gradient(135deg, #db2777 0%, #7c3aed 100%)', title: 'Family birthday celebration', emoji: '🎈', text: 'Birthday!' }
                                                : { bg: 'linear-gradient(135deg, #312e81 0%, #4338ca 100%)', title: 'Automated Family Historian Digest', emoji: null, text: 'Do You Know?' };
                                    return (
                                        <span
                                            className="badge rounded-pill text-white ms-1 px-2 py-1 d-inline-flex align-items-center gap-1 shadow-2xs"
                                            style={{ background: badgeCfg.bg, color: '#ffffff', fontSize: '0.72rem', fontWeight: 600, whiteSpace: 'nowrap', flexShrink: 0 }}
                                            title={badgeCfg.title}
                                        >
                                            {badgeCfg.emoji
                                                ? <span aria-hidden="true">{badgeCfg.emoji}</span>
                                                : <i className="bi bi-journal-richtext" style={{ color: '#fde68a', fontSize: '0.75rem' }} aria-hidden="true" />}
                                            <span>{badgeCfg.text}</span>
                                        </span>
                                    );
                                })()}
                                {(() => {
                                    const badges = Array.isArray(post.arcadeBadges)
                                        ? post.arcadeBadges
                                        : (typeof window !== 'undefined' && window.__FP_ARCADE_BADGES__?.[String(post.id)]) || [];
                                    return badges.slice(0, 1).map((title) => (
                                        <a
                                            key={title}
                                            href="/arcade"
                                            className="badge rounded-pill text-white ms-1 px-2 py-1 d-inline-flex align-items-center gap-1 text-decoration-none"
                                            style={{ background: 'linear-gradient(135deg, #78350f 0%, #b45309 100%)', color: '#ffffff', fontSize: '0.72rem', fontWeight: 700, whiteSpace: 'nowrap', flexShrink: 0 }}
                                            title={`Family Arcade Title: ${title}`}
                                        >
                                            <i className="bi bi-trophy-fill" style={{ color: '#fde68a', fontSize: '0.72rem' }} aria-hidden="true" />
                                            <span>{title}</span>
                                        </a>
                                    ));
                                })()}
                                {Array.isArray(post.post_tags) && post.post_tags.length > 0 && (
                                    <span className="text-secondary small fw-normal ms-1">
                                        is with{' '}
                                        {post.post_tags.slice(0, 2).map((tag, idx) => {
                                            const formattedTag = formatPostTagForViewer(tag, bootstrap);
                                            return (
                                                <span key={String(formattedTag.id || tag.user_id || idx)}>
                                                    <a
                                                        href={formattedTag.href || `/member/profilePage?id=${encodeURIComponent(tag.user_id || tag.id || '')}`}
                                                        className="fw-semibold text-decoration-underline"
                                                        style={{ color: 'var(--text-main, #0f172a)' }}
                                                        title={formattedTag.tooltip}
                                                    >
                                                        {formattedTag.label}
                                                    </a>
                                                    {idx === 0 && post.post_tags.length === 2 ? ' and ' : (idx === 0 && post.post_tags.length > 2 ? ', ' : '')}
                                                </span>
                                            );
                                        })}
                                        {post.post_tags.length > 2 && ` and ${post.post_tags.length - 2} others`}
                                    </span>
                                )}
                            </div>
                            <div className="d-flex align-items-center gap-2 mt-1 flex-wrap">
                                <small className="text-muted" style={{ fontSize: '0.85rem' }}>
                                    {post._optimistic ? 'Sharing…' : formatRelativeTime(post.post_time || post.date_created)}
                                </small>
                                {!isOfficial && post.postFamCode && (
                                    <span
                                        className={`badge rounded-pill ${post.target_scope === 'birth' ? 'bg-danger-subtle text-danger-emphasis border border-danger-subtle' : (post.target_scope === 'married' ? 'bg-success-subtle text-success-emphasis border border-success-subtle' : 'bg-secondary-subtle text-secondary-emphasis')}`}
                                        style={famBadgeStyle}
                                    >
                                        <i className={`bi me-1 ${post.target_scope === 'birth' ? 'bi-heart-pulse-fill' : (post.target_scope === 'married' ? 'bi-house-heart-fill' : 'bi-people')}`} aria-hidden="true" />
                                        #{String(post.postFamCode).replace(/^#+/, '')}
                                    </span>
                                )}
                                {!isOfficial && !post.postFamCode && !ownPost && (
                                    <span className="badge rounded-pill bg-secondary-subtle text-secondary-emphasis" style={famBadgeStyle}>
                                        <i className="bi bi-people me-1" aria-hidden="true" /> Connected Kin
                                    </span>
                                )}
                                {!allowSharing && (
                                    <span
                                        className="badge rounded-pill bg-light text-secondary border d-inline-flex align-items-center gap-1"
                                        style={{ fontSize: '0.75rem', fontWeight: 600, padding: '2px 8px', whiteSpace: 'nowrap', flexShrink: 0 }}
                                        title={ownPost ? 'You turned off sharing for this post' : 'The author has turned off sharing for this post'}
                                        data-testid="post-sharing-locked-badge"
                                    >
                                        <i className="bi bi-lock-fill" aria-hidden="true" />
                                        <span>Sharing off</span>
                                    </span>
                                )}
                            </div>
                        </div>

                        {/* Classic Three-Dots Kebab Dropdown */}
                        <div className="dropdown flex-shrink-0">
                            <button
                                className="btn btn-sm btn-link text-muted p-1 rounded-circle d-inline-flex align-items-center justify-content-center"
                                type="button"
                                id={`kebab${post.post_no}`}
                                data-bs-toggle="dropdown"
                                aria-expanded="false"
                                style={{ textDecoration: 'none', minWidth: '44px', minHeight: '44px' }}
                                title="Post options"
                                aria-label="Post options"
                            >
                                <i className="bi bi-three-dots" style={{ fontSize: '1.25rem' }} aria-hidden="true" />
                            </button>
                            <ul
                                className="dropdown-menu dropdown-menu-end shadow-sm border-0"
                                aria-labelledby={`kebab${post.post_no}`}
                                style={{ borderRadius: '12px', fontSize: '0.9rem', minWidth: '180px' }}
                            >
                                {ownPost ? (
                                    <>
                                        <li>
                                            <button
                                                type="button"
                                                className="dropdown-item py-2 d-flex align-items-center gap-2"
                                                style={{ minHeight: '44px' }}
                                                onClick={handleEditClick}
                                            >
                                                <i className="bi bi-pencil-square text-primary" aria-hidden="true" />
                                                <span>Edit Post</span>
                                            </button>
                                        </li>
                                        <li>
                                            <button
                                                type="button"
                                                className="dropdown-item py-2 d-flex align-items-center gap-2"
                                                style={{ minHeight: '44px' }}
                                                onClick={handleRepost}
                                            >
                                                <i className="bi bi-arrow-repeat text-success" aria-hidden="true" />
                                                <span>Repost</span>
                                            </button>
                                        </li>
                                        <li>
                                            <button
                                                type="button"
                                                className="dropdown-item py-2 d-flex align-items-center gap-2"
                                                style={{ minHeight: '44px' }}
                                                onClick={handleShare}
                                            >
                                                <i className="bi bi-send-fill text-success" style={{ transform: 'rotate(-15deg)', display: 'inline-block' }} aria-hidden="true" />
                                                <span>Share Post</span>
                                            </button>
                                        </li>
                                        <li>
                                            <button
                                                type="button"
                                                className="dropdown-item py-2 d-flex align-items-center gap-2"
                                                style={{ minHeight: '44px', whiteSpace: 'nowrap' }}
                                                disabled={togglingSharePref}
                                                data-testid="toggle-post-share-pref-btn"
                                                onClick={handleToggleAllowSharing}
                                            >
                                                <i className={`bi ${allowSharing ? 'bi-lock-fill text-warning' : 'bi-unlock-fill text-success'}`} aria-hidden="true" />
                                                <span>{allowSharing ? 'Turn Off Sharing' : 'Allow Family Sharing'}</span>
                                            </button>
                                        </li>
                                        <li>
                                            <button
                                                type="button"
                                                className="dropdown-item py-2 d-flex align-items-center gap-2 text-danger"
                                                style={{ minHeight: '44px' }}
                                                onClick={() => setConfirmingDelete(true)}
                                            >
                                                <i className="bi bi-trash3" aria-hidden="true" />
                                                <span>Delete Post</span>
                                            </button>
                                        </li>
                                    </>
                                ) : (
                                    <>
                                        {canSharePost && (
                                            <>
                                                <li>
                                                    <button
                                                        type="button"
                                                        className="dropdown-item py-2 d-flex align-items-center gap-2"
                                                        style={{ minHeight: '44px', whiteSpace: 'nowrap' }}
                                                        onClick={handleShare}
                                                    >
                                                        <i className="bi bi-send-fill text-success" style={{ transform: 'rotate(-15deg)', display: 'inline-block' }} aria-hidden="true" />
                                                        <span>Share Post</span>
                                                    </button>
                                                </li>
                                                <li>
                                                    <button
                                                        type="button"
                                                        className="dropdown-item py-2 d-flex align-items-center gap-2"
                                                        style={{ minHeight: '44px', whiteSpace: 'nowrap' }}
                                                        onClick={handleRepost}
                                                    >
                                                        <i className="bi bi-arrow-repeat text-primary" aria-hidden="true" />
                                                        <span>Repost to Feed</span>
                                                    </button>
                                                </li>
                                            </>
                                        )}
                                        <li>
                                            <button
                                                type="button"
                                                className="dropdown-item py-2 d-flex align-items-center gap-2 text-danger"
                                                style={{ minHeight: '44px', whiteSpace: 'nowrap' }}
                                                onClick={async () => {
                                                    if (typeof window.openReportModal === 'function') {
                                                        window.openReportModal('post', post.post_no);
                                                        return;
                                                    }
                                                    try {
                                                        await apiFetch('/member/content/report', {
                                                            method: 'POST',
                                                            body: {
                                                                target_type: 'post',
                                                                target_id: post.post_no,
                                                                reason: 'inappropriate',
                                                                details: 'Flagged from family feed',
                                                            },
                                                        }, bootstrap);
                                                        notifyToast('Report submitted to family moderators', 'success');
                                                    } catch (err) {
                                                        notifyToast(err?.message || 'Unable to submit report.', 'error');
                                                    }
                                                }}
                                            >
                                                <i className="bi bi-flag-fill" aria-hidden="true" />
                                                <span>Report Post</span>
                                            </button>
                                        </li>
                                    </>
                                )}
                                {isTaggedSelf && (
                                    <li>
                                        <button
                                            type="button"
                                            className="dropdown-item py-2 d-flex align-items-center gap-2 text-warning"
                                            style={{ minHeight: '44px' }}
                                            onClick={handleUntagSelf}
                                        >
                                            <i className="bi bi-tag-fill" aria-hidden="true" />
                                            <span>Remove Tag from Post</span>
                                        </button>
                                    </li>
                                )}
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            {/* Delete Confirmation Banner */}
            {confirmingDelete && (
                <div
                    className="p-3 mb-3 rounded-3 border d-flex align-items-center justify-content-between flex-wrap gap-2"
                    style={{ background: '#fff1f2', borderColor: '#fecdd3', color: '#881337' }}
                >
                    <span className="fw-semibold">Delete this post?</span>
                    <div className="d-flex gap-2">
                        <button
                            type="button"
                            className="btn btn-danger btn-sm rounded-pill px-3 fw-semibold d-inline-flex align-items-center justify-content-center"
                            style={{ minHeight: '44px', whiteSpace: 'nowrap', flexShrink: 0 }}
                            data-spin="true"
                            disabled={deleting}
                            onClick={handleConfirmDelete}
                        >
                            {deleting ? (
                                <>
                                    <span className="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true" />
                                    Deleting…
                                </>
                            ) : (
                                'Confirm Delete'
                            )}
                        </button>
                        <button
                            type="button"
                            className="btn btn-outline-secondary btn-sm rounded-pill px-3 fw-semibold"
                            style={{ minHeight: '44px', whiteSpace: 'nowrap', flexShrink: 0 }}
                            disabled={deleting}
                            onClick={() => setConfirmingDelete(false)}
                        >
                            Cancel
                        </button>
                    </div>
                </div>
            )}

            {/* Inline Edit Fallback (used when #postModal is not mounted, e.g. unit tests) */}
            {isEditing ? (
                <div className="mb-3">
                    <textarea
                        className="form-control"
                        rows={3}
                        value={editDraft}
                        onInput={(e) => setEditDraft(e.target.value)}
                        aria-label="Edit post message"
                    />
                    <div className="d-flex gap-2 mt-2">
                        <button
                            type="button"
                            className="btn btn-primary btn-sm rounded-pill px-3 fw-semibold"
                            style={{ minHeight: '44px' }}
                            disabled={savingEdit || !editDraft.trim()}
                            onClick={handleSaveEdit}
                        >
                            {savingEdit ? 'Saving…' : 'Save Changes'}
                        </button>
                        <button
                            type="button"
                            className="btn btn-outline-secondary btn-sm rounded-pill px-3 fw-semibold"
                            style={{ minHeight: '44px' }}
                            onClick={() => setIsEditing(false)}
                        >
                            Cancel
                        </button>
                    </div>
                </div>
            ) : arcadeMeta ? (
                <div
                    className="fp-arcade-card mx-1 mb-3"
                    data-testid="feed-arcade-challenge-card"
                    style={{
                        '--fp-arcade-accent': arcadeMeta.game.accent,
                        '--fp-arcade-accent-deep': arcadeMeta.game.accentDeep,
                        '--fp-arcade-glow': arcadeMeta.game.glow,
                    }}
                >
                    <div className="fp-arcade-card__glow" aria-hidden="true" />
                    <div className="fp-arcade-card__grid" aria-hidden="true" />

                    <div className="fp-arcade-card__top">
                        <span className="fp-arcade-card__eyebrow">
                            <i className="bi bi-trophy-fill" aria-hidden="true" />
                            <span>FAMILY ARCADE CHALLENGE</span>
                        </span>
                        <span className="fp-arcade-card__tag">{arcadeMeta.game.tag}</span>
                    </div>

                    <div className="fp-arcade-card__hero">
                        <div className="fp-arcade-card__identity">
                            <div className="fp-arcade-card__emblem" aria-hidden="true">
                                <i className={`bi ${arcadeMeta.game.icon}`} />
                            </div>
                            <div className="fp-arcade-card__titles">
                                <h4 className="h6 fp-arcade-card__game" title={arcadeMeta.game.name}>
                                    {arcadeMeta.game.name}
                                </h4>
                                <p className="fp-arcade-card__prompt">{arcadeMeta.promptText}</p>
                            </div>
                        </div>

                        {(arcadeMeta.scoreFormatted || arcadeMeta.timeLabel) && (
                            <div className="fp-arcade-card__stats">
                                {arcadeMeta.scoreFormatted && (
                                    <div className="fp-arcade-card__stat">
                                        <span className="fp-arcade-card__stat-label">SCORE</span>
                                        <span className="fp-arcade-card__stat-value">
                                            {arcadeMeta.scoreFormatted}
                                            <small className="fp-arcade-card__stat-unit">pts</small>
                                        </span>
                                    </div>
                                )}
                                {arcadeMeta.timeLabel && (
                                    <div className="fp-arcade-card__stat">
                                        <span className="fp-arcade-card__stat-label">TIME</span>
                                        <span className="fp-arcade-card__stat-value">
                                            {arcadeMeta.timeLabel}
                                        </span>
                                    </div>
                                )}
                            </div>
                        )}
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
                        <a
                            href={arcadeMeta.shareUrl}
                            className="fp-arcade-card__cta"
                            data-testid="feed-arcade-accept-btn"
                        >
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
                !hasMedia && !pollMeta && hasRichBody && (
                    <div className="post-content px-1 mb-3">
                        {stageMeta ? (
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
                                    {renderTokens(captionText)}
                                </div>
                            </div>
                        ) : (
                            <div
                                className="post-text-body"
                                style={{
                                    fontSize: '0.975rem',
                                    lineHeight: 1.55,
                                    whiteSpace: 'pre-line',
                                    wordBreak: 'break-word',
                                    color: 'var(--text-main, #0f172a)',
                                }}
                            >
                                {renderTokens(captionText)}
                            </div>
                        )}

                        {ownPost && (
                            <div className="fp-stage-converter mt-2" data-testid="infeed-stage-converter">
                                <div className="fp-stage-converter__row has-scroll-affordance" data-scroll-affordance="true">
                                    <button
                                        type="button"
                                        className="fp-stage-converter__trigger"
                                        disabled={convertingStage}
                                        onClick={handleCyclePostStage}
                                        title="Cycle through scenic post backdrops and 3D stages"
                                    >
                                        {convertingStage ? (
                                            <span
                                                className="spinner-border spinner-border-sm"
                                                role="status"
                                                style={{ width: '13px', height: '13px', borderWidth: '2px' }}
                                            />
                                        ) : (
                                            <i className="bi bi-stars" aria-hidden="true" />
                                        )}
                                        <span>{post.post_style ? '✨ Next Backdrop' : '✨ Add Backdrop'}</span>
                                    </button>

                                    {TEXT_STAGE_CATALOG.map((st) => (
                                        <button
                                            key={st.slug}
                                            type="button"
                                            className={`fp-stage-converter__chip ${post.post_style === st.slug ? 'is-active' : ''}`}
                                            disabled={convertingStage}
                                            onClick={() => handleSetPostStage(st.slug)}
                                            title={`Apply ${st.label} post backdrop`}
                                        >
                                            {st.swatch && (
                                                <span
                                                    className="fp-stage-converter__dot"
                                                    style={{ background: st.swatch }}
                                                    aria-hidden="true"
                                                />
                                            )}
                                            <span>{st.label}</span>
                                        </button>
                                    ))}

                                    {post.post_style && (
                                        <button
                                            type="button"
                                            className="fp-stage-converter__chip fp-stage-converter__chip--reset"
                                            disabled={convertingStage}
                                            onClick={() => handleSetPostStage('none')}
                                            title="Revert to plain text"
                                        >
                                            <span>Plain</span>
                                        </button>
                                    )}
                                </div>
                            </div>
                        )}
                    </div>
                )
            )}

            {/* OpenGraph Link Preview (for text posts without native media) */}
            {post.link_preview && (post.link_preview.image || post.link_preview.title || post.link_preview.url) && !hasMedia && !stageMeta && !arcadeMeta && (() => {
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

                return (
                    <div
                        className="link-preview-container mb-3 px-1"
                        data-render-mode={lp.render_mode || (lp.frame_blocked ? 'external_card' : 'external_card')}
                    >
                        <a
                            href={lp.url}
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
                                        <h4 className="h6 fw-bold mb-1 link-preview-card__title">{lp.title || lp.url}</h4>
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

            {/* Then & Now Comparison Slider */}
            {post.comparison && (
                <div className="then-now px-1 mb-3">
                    {!thenNowSide ? (
                        <div className="then-now__stage vse-skeleton-surface position-relative" style={{ aspectRatio: '4 / 5', maxHeight: '520px' }}>
                            <img
                                className="then-now__img w-100 h-100 object-fit-cover"
                                src={getPostImageUrl(post.comparison.after_img)}
                                alt={post.comparison.after_label || 'Now'}
                                loading="lazy"
                                style={playingTimeWarp ? { transform: `scale(${(1 + sliderPos / 1200).toFixed(3)})`, transition: 'transform 0.12s linear' } : undefined}
                            />
                            <div
                                className="then-now__img then-now__img--then"
                                style={playingTimeWarp
                                    ? { opacity: ((100 - sliderPos) / 100).toFixed(3), clipPath: 'none' }
                                    : { clipPath: `inset(0 ${100 - sliderPos}% 0 0)` }}
                            >
                                <img
                                    className="w-100 h-100 object-fit-cover"
                                    src={getPostImageUrl(post.comparison.before_img)}
                                    alt={post.comparison.before_label || 'Then'}
                                    loading="lazy"
                                />
                            </div>
                            <span className="then-now__tag then-now__tag--then">{post.comparison.before_label || 'Then'}</span>
                            {post.comparison.delta_badge && (
                                <span className="then-now__delta-pill">{post.comparison.delta_badge}</span>
                            )}
                            <span className="then-now__tag then-now__tag--now">{post.comparison.after_label || 'Now'}</span>
                            {!playingTimeWarp && (
                                <div className="then-now__handle" style={{ left: `${sliderPos}%` }} aria-hidden="true">
                                    <i className="bi bi-arrows-expand-vertical" />
                                </div>
                            )}
                            <input
                                type="range"
                                min="0"
                                max="100"
                                value={sliderPos}
                                onInput={(e) => {
                                    setPlayingTimeWarp(false);
                                    setSliderPos(Number(e.target.value));
                                }}
                                className="then-now__range"
                                aria-label="Slide to compare Then and Now"
                            />
                        </div>
                    ) : (
                        <div className="then-now__side">
                            <figure>
                                <img src={getPostImageUrl(post.comparison.before_img)} alt={post.comparison.before_label || 'Then'} loading="lazy" />
                                <figcaption>{post.comparison.before_label || 'Then'}</figcaption>
                            </figure>
                            <figure>
                                <img src={getPostImageUrl(post.comparison.after_img)} alt={post.comparison.after_label || 'Now'} loading="lazy" />
                                <figcaption>{post.comparison.after_label || 'Now'}</figcaption>
                            </figure>
                        </div>
                    )}

                    {/* Action Dock: Side-by-Side / Time-Warp / Expand / WhatsApp / Repost to Feed / Time-Warp Reel / Add Yours */}
                    <div className="then-now__actions d-flex align-items-center flex-wrap gap-2 mt-2">
                        <button
                            type="button"
                            className="btn btn-sm btn-light border rounded-pill"
                            style={{ minHeight: '44px', minWidth: '44px', whiteSpace: 'nowrap', flexShrink: 0 }}
                            onClick={() => {
                                setPlayingTimeWarp(false);
                                setThenNowSide((v) => !v);
                            }}
                        >
                            {thenNowSide ? 'Slide to compare' : 'Side by side'}
                        </button>

                        <button
                            type="button"
                            className={`btn btn-sm border rounded-pill d-inline-flex align-items-center gap-1 ${playingTimeWarp ? 'btn-dark text-white' : 'btn-light'}`}
                            style={{ minHeight: '44px', minWidth: '44px', whiteSpace: 'nowrap', flexShrink: 0 }}
                            onClick={() => {
                                setThenNowSide(false);
                                setPlayingTimeWarp((v) => !v);
                            }}
                            aria-label="Play Time-Warp morph animation"
                        >
                            <i className={`bi ${playingTimeWarp ? 'bi-pause-circle-fill text-warning' : 'bi-magic text-danger'}`} aria-hidden="true" />
                            <span>{playingTimeWarp ? 'Pause Warp' : 'Time-Warp'}</span>
                        </button>

                        <button
                            type="button"
                            className="btn btn-sm btn-light border rounded-pill d-inline-flex align-items-center gap-1"
                            style={{ minHeight: '44px', minWidth: '44px', whiteSpace: 'nowrap', flexShrink: 0 }}
                            onClick={() => {
                                if (typeof window !== 'undefined' && typeof window.__expandThenNow === 'function') {
                                    window.__expandThenNow(post.comparison, {
                                        fullName: post.fullName,
                                        post_desc: post.post_desc || post.postMessage,
                                        date_created: post.date_created,
                                        post_no: post.post_no,
                                        voice_capsule_url: post.voice_capsule_url,
                                    });
                                }
                            }}
                            aria-label="Expand Then and Now comparison"
                        >
                            <i className="bi bi-arrows-angle-expand" aria-hidden="true" />
                            <span>Expand</span>
                        </button>

                        {canSharePost && (
                            <button
                                type="button"
                                className="btn btn-sm rounded-pill d-inline-flex align-items-center gap-1 shadow-2xs"
                                style={{ minHeight: '44px', minWidth: '44px', whiteSpace: 'nowrap', flexShrink: 0, backgroundColor: '#15803d', color: '#ffffff', border: 'none' }}
                                data-spin="true"
                                onClick={(e) => {
                                    if (typeof window !== 'undefined' && typeof window.__shareThenNowToWhatsApp === 'function') {
                                        window.__shareThenNowToWhatsApp(post, e.currentTarget);
                                    } else {
                                        handleShare();
                                    }
                                }}
                                aria-label="Share Then and Now comparison to WhatsApp"
                            >
                                <i className="bi bi-whatsapp" aria-hidden="true" />
                                <span>WhatsApp</span>
                            </button>
                        )}

                        {canSharePost && (
                            <button
                                type="button"
                                className="btn btn-sm btn-light border rounded-pill d-inline-flex align-items-center gap-1"
                                style={{ minHeight: '44px', minWidth: '44px', whiteSpace: 'nowrap', flexShrink: 0 }}
                                data-spin="true"
                                disabled={repostingThenNow}
                                onClick={async (e) => {
                                    if (typeof window !== 'undefined' && typeof window.__repostThenNowToFeed === 'function') {
                                        window.__repostThenNowToFeed(post, e.currentTarget);
                                        return;
                                    }
                                    setRepostingThenNow(true);
                                    try {
                                        await handleRepost();
                                    } finally {
                                        setRepostingThenNow(false);
                                    }
                                }}
                                aria-label="Repost Then and Now comparison to family feed"
                            >
                                {repostingThenNow ? (
                                    <span className="spinner-border spinner-border-sm text-success" role="status" aria-hidden="true" />
                                ) : (
                                    <i className="bi bi-arrow-repeat text-success" aria-hidden="true" />
                                )}
                                <span>Repost to Feed</span>
                            </button>
                        )}

                        {canSharePost && (
                            <button
                                type="button"
                                className="btn btn-sm btn-dark rounded-pill d-inline-flex align-items-center gap-1"
                                style={{ minHeight: '44px', minWidth: '44px', whiteSpace: 'nowrap', flexShrink: 0, color: '#ffffff' }}
                                data-spin="true"
                                disabled={postingTimeWarpReel}
                                onClick={async (e) => {
                                    if (typeof window !== 'undefined' && typeof window.__postThenNowToReel === 'function') {
                                        window.__postThenNowToReel(post, e.currentTarget);
                                        return;
                                    }
                                    setPostingTimeWarpReel(true);
                                    try {
                                        const res = await apiFetch('/api/reels/then-now-time-warp', {
                                            method: 'POST',
                                            body: { post_no: Number(post.post_no), caption: String(post.postMessage || '').trim() },
                                            timeoutMs: 30000,
                                        }, bootstrap);
                                        notifyToast(res?.message || 'Time-Warp Reel published to Family Reels!', 'success');
                                    } catch (err) {
                                        notifyToast(err?.message || 'Unable to publish Time-Warp Reel.', 'error');
                                    } finally {
                                        setPostingTimeWarpReel(false);
                                    }
                                }}
                                aria-label="Publish Then and Now comparison as a Time-Warp Reel"
                            >
                                {postingTimeWarpReel ? (
                                    <span className="spinner-border spinner-border-sm text-warning" role="status" aria-hidden="true" />
                                ) : (
                                    <i className="bi bi-camera-reels-fill text-warning" aria-hidden="true" />
                                )}
                                <span>Time-Warp Reel</span>
                            </button>
                        )}

                        <button
                            type="button"
                            className="btn btn-sm btn-primary rounded-pill d-inline-flex align-items-center gap-1"
                            style={{ minHeight: '44px', minWidth: '44px', whiteSpace: 'nowrap', flexShrink: 0, color: '#ffffff' }}
                            onClick={() => {
                                if (typeof window !== 'undefined' && typeof window.__openThenNow === 'function') {
                                    window.__openThenNow(post.post_no);
                                }
                            }}
                        >
                            <i className="bi bi-hourglass-split" aria-hidden="true" />
                            <span>Add your Then &amp; Now</span>
                        </button>
                    </div>
                </div>
            )}

            {/* Approved Weekly Fun Facts 60fps Motion Presentation (lazy-loaded chunk) */}
            {hasWeeklyReel && (
                <LazyWeeklyFunFactsPlayer isOpen={hasWeeklyReel} reel={post.weekly_reel} />
            )}

            {/* Single Photo (Full-Width Natural Aspect — zero sidebars, uncropped) */}
            {images.length === 1 && !post.comparison && !hasWeeklyReel && (() => {
                const singleImgUrl = getPostImageUrl(images[0]) || images[0];
                const isSingleBroken = Boolean(brokenPhotoUrls[images[0]] || brokenPhotoUrls[singleImgUrl]);
                return (
                <div className="mb-3 px-1">
                    {isSingleBroken ? (
                        <div className="post-media-stage__fallback d-flex align-items-center justify-content-between gap-2 px-3 py-2 rounded-3 border" style={{ minHeight: '56px', background: 'rgba(148, 163, 184, 0.08)' }}>
                            <span className="small text-muted d-inline-flex align-items-center gap-2">
                                <i className="bi bi-image" aria-hidden="true" />
                                <span>Photo unavailable</span>
                            </span>
                            <button
                                type="button"
                                className="btn btn-sm btn-outline-secondary rounded-pill px-3"
                                style={{ minHeight: '36px', whiteSpace: 'nowrap', flexShrink: 0 }}
                                onClick={() => setBrokenPhotoUrls((prev) => {
                                    const next = { ...prev };
                                    delete next[images[0]];
                                    delete next[singleImgUrl];
                                    return next;
                                })}
                            >
                                Retry
                            </button>
                        </div>
                    ) : (
                        <div
                            className="position-relative feed-media-aura-container"
                            style={{ width: '100%' }}
                        >
                            <div className="feed-media-aura-backdrop" aria-hidden="true">
                                <img src={singleImgUrl} alt="" loading="lazy" referrerPolicy="no-referrer" />
                            </div>
                            <div
                                className={`position-relative overflow-hidden post-media-stage vse-skeleton-surface ${singleImgLoaded ? 'is-media-loaded' : ''}`}
                                style={{
                                    borderRadius: '12px',
                                    width: '100%',
                                    aspectRatio: 'auto',
                                    minHeight: '220px',
                                    background: 'rgba(0,0,0,0.03)',
                                    display: 'flex',
                                    alignItems: 'center',
                                    justifyContent: 'center',
                                }}
                            >
                                <button
                                    type="button"
                                    className="border-0 p-0 bg-transparent w-100 h-100 d-flex align-items-center justify-content-center"
                                    onClick={() => onOpenLightbox?.([singleImgUrl], 0, post)}
                                    onDblClick={() => onReactPost?.(post.post_no, 'love')}
                                    aria-label="View photo 1 of 1"
                                    style={{ borderRadius: '12px', overflow: 'hidden', cursor: 'pointer', minHeight: '44px', width: '100%' }}
                                >
                                    <img
                                        src={singleImgUrl}
                                        alt="Post photo 1"
                                        width="800"
                                        height="600"
                                        className="post-media-first-img"
                                        referrerPolicy="no-referrer"
                                        onLoad={() => setSingleImgLoaded(true)}
                                        onError={() => setBrokenPhotoUrls((prev) => ({ ...prev, [images[0]]: true, [singleImgUrl]: true }))}
                                        style={{
                                            borderRadius: '12px',
                                            width: '100%',
                                            height: 'auto',
                                            maxHeight: '1100px',
                                            objectFit: 'contain',
                                            display: 'block',
                                        }}
                                        loading={isFirstPost ? 'eager' : 'lazy'}
                                        fetchPriority={isFirstPost ? 'high' : 'auto'}
                                        decoding={isFirstPost ? 'sync' : 'async'}
                                    />
                                </button>
                                <button
                                    type="button"
                                    className="btn btn-sm rounded-pill d-inline-flex align-items-center gap-1"
                                    onClick={(e) => {
                                        e.stopPropagation();
                                        onOpenLightbox?.([singleImgUrl], 0, post, true);
                                    }}
                                    style={{
                                        position: 'absolute',
                                        right: 12,
                                        bottom: 12,
                                        zIndex: 5,
                                        minHeight: '44px',
                                        padding: '6px 14px',
                                        background: 'rgba(15, 23, 42, 0.86)',
                                        color: '#ffffff',
                                        border: '1px solid rgba(251, 191, 36, 0.65)',
                                        fontWeight: 600,
                                        whiteSpace: 'nowrap',
                                        flexShrink: 0,
                                        backdropFilter: 'blur(6px)',
                                    }}
                                    title="Animate this photo with 60fps living motion and video export"
                                >
                                    <span aria-hidden="true">🎬</span>
                                    <span>Animate</span>
                                </button>
                            </div>
                        </div>
                    )}
                </div>
                );
            })()}

            {/* Multi-Photo Hero Carousel & Quick-Select Filmstrip (> 1 images) */}
            {images.length > 1 && !post.comparison && (() => {
                const resolvedImages = images.map((u) => getPostImageUrl(u) || u);
                const safeIdx = Math.min(Math.max(0, carouselIdx), images.length - 1);
                const activeResolvedSrc = resolvedImages[safeIdx] || resolvedImages[0];
                const activeRawSrc = images[safeIdx] || images[0];
                const isActiveBroken = Boolean(brokenPhotoUrls[activeRawSrc] || brokenPhotoUrls[activeResolvedSrc]);
                const activeAspect = slideAspects[safeIdx] || carouselAspect || '4 / 3';

                const handleCarouselImageLoad = (el, idx) => {
                    if (!el) return;
                    if (idx === 0 || idx === safeIdx) {
                        setCarouselMediaLoaded(true);
                    }
                    // Fast geometric aspect estimate without GPU->CPU pixel readback during active scroll
                    if (el.naturalWidth && el.naturalHeight) {
                        const r = el.naturalWidth / el.naturalHeight;
                        const clamped = Math.min(1.91, Math.max(0.80, r));
                        const aspectStr = `${clamped.toFixed(4)} / 1`;
                        const quickFocal = r < 0.92 ? '50% 28%' : '50% 38%';
                        setSlideAspects((prev) => (prev[idx] === aspectStr ? prev : { ...prev, [idx]: aspectStr }));
                        setSlideFocals((prev) => (prev[idx] ? prev : { ...prev, [idx]: quickFocal }));
                        if (idx === 0 || idx === safeIdx) {
                            setCarouselAspect((prev) => (prev === aspectStr ? prev : aspectStr));
                        }
                    }
                    // Defer saliency canvas pixel readback (getImageData) to browser idle window so scrolling stays 60fps
                    if (typeof window !== 'undefined' && window.AtgMediaSupremacy && typeof window.AtgMediaSupremacy.analyzeImage === 'function') {
                        const runIdleSaliency = () => {
                            if (!el.isConnected) return;
                            const info = window.AtgMediaSupremacy.analyzeImage(el);
                            if (info?.focalPosition) {
                                setSlideFocals((prev) => (prev[idx] === info.focalPosition ? prev : { ...prev, [idx]: info.focalPosition }));
                            }
                        };
                        if (typeof window.requestIdleCallback === 'function') {
                            window.requestIdleCallback(runIdleSaliency, { timeout: 600 });
                        } else {
                            setTimeout(runIdleSaliency, 90);
                        }
                    }
                };

                const goToSlide = (targetIdx) => {
                    const bounded = Math.max(0, Math.min(images.length - 1, targetIdx));
                    setCarouselIdx(bounded);
                    if (slideAspects[bounded]) {
                        setCarouselAspect(slideAspects[bounded]);
                    }
                    const track = carouselTrackRef.current;
                    if (track && typeof track.scrollTo === 'function') {
                        track.scrollTo({ left: bounded * (track.clientWidth || 1), behavior: 'smooth' });
                    }
                };

                const handleTrackScroll = (e) => {
                    const track = e.currentTarget;
                    if (!track || !track.clientWidth) return;
                    const nextIdx = Math.max(0, Math.min(images.length - 1, Math.round(track.scrollLeft / track.clientWidth)));
                    if (nextIdx !== safeIdx) {
                        setCarouselIdx(nextIdx);
                        if (slideAspects[nextIdx]) {
                            setCarouselAspect(slideAspects[nextIdx]);
                        }
                    }
                };

                return (
                    <div className="mb-3 px-1 post-carousel-wrapper" data-testid="feed-multi-photo-carousel">
                        <div className="position-relative feed-media-aura-container">
                            {/* Ambient Dynamic Backlight Glow for Carousel (Synchronised to Active Slide) */}
                            {!isActiveBroken && (
                                <div className="feed-media-aura-backdrop" aria-hidden="true">
                                    <img
                                        src={activeResolvedSrc}
                                        alt=""
                                        loading="lazy"
                                        decoding="async"
                                        referrerPolicy="no-referrer"
                                        aria-hidden="true"
                                    />
                                </div>
                            )}

                            <div
                                className={`position-relative overflow-hidden post-media-stage vse-skeleton-surface ${carouselMediaLoaded ? 'is-media-loaded' : ''}`}
                                style={{
                                    borderRadius: '12px',
                                    aspectRatio: activeAspect,
                                    minHeight: '340px',
                                    maxHeight: '640px',
                                    width: '100%',
                                    background: '#0b0f19',
                                }}
                            >
                                {/* Fanciful Multi-Photo 3-Layer Luxury Stacked Badge */}
                                <div
                                    className="position-absolute top-0 end-0 m-3 carousel-fanciful-badge"
                                    title="Multiple photos in carousel — swipe or tap arrows to view all"
                                    aria-label="Multiple photos in post"
                                >
                                    <svg className="carousel-cards-icon" viewBox="0 0 26 26" width="18" height="18" fill="none" aria-hidden="true">
                                        <rect x="9" y="2" width="14" height="14" rx="3.2" fill="rgba(255, 215, 0, 0.22)" stroke="#ffd700" strokeWidth="1.3" opacity="0.85" />
                                        <rect x="5.5" y="5.5" width="14" height="14" rx="3.2" fill="rgba(30, 41, 59, 0.9)" stroke="#fde047" strokeWidth="1.4" />
                                        <rect x="2" y="9" width="14.5" height="14.5" rx="3.4" fill="#0f172a" stroke="#ffffff" strokeWidth="1.7" />
                                        <circle cx="6.8" cy="13.8" r="1.6" fill="#ffd700" />
                                        <path d="M3.6 20.8l3.8-4.6 2.7 3.1 2.2-2.3 2.8 3.8H3.6z" fill="#ffffff" opacity="0.95" />
                                    </svg>
                                    <span className="carousel-badge-dot" aria-hidden="true" />
                                    <span className="carousel-counter-text">{`${safeIdx + 1} / ${images.length}`}</span>
                                </div>

                                {/* Desktop / Touch Navigation Chevrons (44x44px hit targets) */}
                                {safeIdx > 0 && (
                                    <button
                                        type="button"
                                        className="carousel-nav-btn carousel-nav-prev"
                                        onClick={(e) => {
                                            e.stopPropagation();
                                            goToSlide(safeIdx - 1);
                                        }}
                                        aria-label="Previous photo in carousel"
                                    >
                                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                            <polyline points="15 18 9 12 15 6" />
                                        </svg>
                                    </button>
                                )}

                                {safeIdx < images.length - 1 && (
                                    <button
                                        type="button"
                                        className="carousel-nav-btn carousel-nav-next"
                                        onClick={(e) => {
                                            e.stopPropagation();
                                            goToSlide(safeIdx + 1);
                                        }}
                                        aria-label="Next photo in carousel"
                                    >
                                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                            <polyline points="9 18 15 12 9 6" />
                                        </svg>
                                    </button>
                                )}

                                {/* Full-Width Snap-Scroll Hero Track */}
                                <div
                                    ref={carouselTrackRef}
                                    className="d-flex overflow-auto post-carousel-track"
                                    style={{
                                        scrollSnapType: 'x mandatory',
                                        scrollbarWidth: 'none',
                                        WebkitOverflowScrolling: 'touch',
                                        height: '100%',
                                        width: '100%',
                                    }}
                                    onScroll={handleTrackScroll}
                                >
                                    {images.map((src, idx) => {
                                        const resolvedSrc = resolvedImages[idx];
                                        const isBroken = Boolean(brokenPhotoUrls[src] || brokenPhotoUrls[resolvedSrc]);
                                        const isGif = isGifMedia(src) || isGifMedia(resolvedSrc);
                                        return (
                                            <div
                                                key={`${src}_${idx}`}
                                                className={`flex-shrink-0 w-100 position-relative carousel-slide-item ${safeIdx === idx ? 'is-slide-active' : ''}`}
                                                style={{
                                                    scrollSnapAlign: 'start',
                                                    minWidth: '100%',
                                                    height: '100%',
                                                    display: 'flex',
                                                    alignItems: 'center',
                                                    justifyContent: 'center',
                                                }}
                                            >
                                                <button
                                                    type="button"
                                                    className="border-0 p-0 bg-transparent w-100 h-100 d-flex align-items-center justify-content-center"
                                                    style={{
                                                        borderRadius: '12px',
                                                        overflow: 'hidden',
                                                        position: 'relative',
                                                        cursor: 'pointer',
                                                        minHeight: '340px',
                                                    }}
                                                    onClick={() => onOpenLightbox?.(resolvedImages, idx, post)}
                                                    onDblClick={() => onReactPost?.(post.post_no, 'love')}
                                                    aria-label={`View photo ${idx + 1} of ${images.length}`}
                                                >
                                                    {isBroken ? (
                                                        <div className="post-media-stage__fallback d-flex align-items-center justify-content-between gap-2 px-3 py-2 rounded-3 border" style={{ minHeight: '56px', background: 'rgba(148, 163, 184, 0.08)' }}>
                                                            <span className="small text-muted d-inline-flex align-items-center gap-2">
                                                                <i className="bi bi-image" aria-hidden="true" />
                                                                <span>Photo unavailable</span>
                                                            </span>
                                                            <button
                                                                type="button"
                                                                className="btn btn-sm btn-outline-secondary rounded-pill px-3"
                                                                style={{ minHeight: '36px', whiteSpace: 'nowrap', flexShrink: 0 }}
                                                                onClick={() => setBrokenPhotoUrls((prev) => {
                                                                    const next = { ...prev };
                                                                    delete next[src];
                                                                    delete next[resolvedSrc];
                                                                    return next;
                                                                })}
                                                            >
                                                                Retry
                                                            </button>
                                                        </div>
                                                    ) : (
                                                        <img
                                                            src={resolvedSrc}
                                                            alt={`Post photo ${idx + 1}`}
                                                            className="post-media-first-img living-canvas-img w-100 h-100 d-block atg-4k-image-render"
                                                            style={{
                                                                borderRadius: '12px',
                                                                width: '100%',
                                                                height: '100%',
                                                                maxHeight: '640px',
                                                                objectFit: isGif ? 'contain' : 'cover',
                                                                objectPosition: slideFocals[idx] || '50% 34%',
                                                                cursor: 'pointer',
                                                                imageRendering: 'auto',
                                                            }}
                                                            referrerPolicy="no-referrer"
                                                            onLoad={(e) => handleCarouselImageLoad(e.currentTarget, idx)}
                                                            onError={() => setBrokenPhotoUrls((prev) => ({ ...prev, [src]: true, [resolvedSrc]: true }))}
                                                            loading={isFirstPost && idx === 0 ? 'eager' : 'lazy'}
                                                            fetchPriority={isFirstPost && idx === 0 ? 'high' : 'auto'}
                                                            decoding={isFirstPost && idx === 0 ? 'sync' : 'async'}
                                                        />
                                                    )}
                                                </button>
                                            </div>
                                        );
                                    })}
                                </div>

                                {/* Animate Active Photo Pill on Carousel */}
                                <button
                                    type="button"
                                    className="btn btn-sm rounded-pill d-inline-flex align-items-center gap-1"
                                    onClick={(e) => {
                                        e.stopPropagation();
                                        onOpenLightbox?.(resolvedImages, safeIdx, post, true);
                                    }}
                                    style={{
                                        position: 'absolute',
                                        right: 12,
                                        bottom: 12,
                                        zIndex: 5,
                                        minHeight: '44px',
                                        padding: '6px 14px',
                                        background: 'rgba(15, 23, 42, 0.86)',
                                        color: '#ffffff',
                                        border: '1px solid rgba(251, 191, 36, 0.65)',
                                        fontWeight: 600,
                                        whiteSpace: 'nowrap',
                                        flexShrink: 0,
                                        backdropFilter: 'blur(6px)',
                                    }}
                                    title="Animate this photo with 60fps living motion and share to feed"
                                >
                                    <span aria-hidden="true">🎬</span>
                                    <span>Animate</span>
                                </button>

                                {/* Holographic Dynasty Specular Foil Shimmer Sheen */}
                                <div className="vse-holo-foil-glint" aria-hidden="true" />
                            </div>
                        </div>

                        {/* Interactive Pagination Dots & Filmstrip Thumbnails */}
                        <div className="d-flex flex-column align-items-center gap-2 mt-2">
                            <div
                                className="d-flex justify-content-center align-items-center gap-2 post-carousel-dots"
                                aria-label="Photo carousel pagination"
                            >
                                {images.map((_, dIdx) => (
                                    <button
                                        key={`dot_${dIdx}`}
                                        type="button"
                                        className={`carousel-dot border-0 p-0 ${safeIdx === dIdx ? 'is-active' : ''}`}
                                        onClick={() => goToSlide(dIdx)}
                                        aria-label={`Go to photo ${dIdx + 1}`}
                                        style={{ cursor: 'pointer', minWidth: '44px', minHeight: '44px', width: '44px', height: '44px' }}
                                    />
                                ))}
                            </div>

                            <div
                                className="d-flex align-items-center justify-content-center gap-2 overflow-x-auto w-100 py-1 post-carousel-filmstrip"
                                data-testid="feed-multi-photo-filmstrip"
                                style={{ scrollbarWidth: 'none', WebkitOverflowScrolling: 'touch' }}
                            >
                                {images.map((thumbSrc, tIdx) => {
                                    const resolvedThumb = resolvedImages[tIdx];
                                    const isThumbBroken = Boolean(brokenPhotoUrls[thumbSrc] || brokenPhotoUrls[resolvedThumb]);
                                    const isThumbActive = safeIdx === tIdx;
                                    return (
                                        <button
                                            key={`thumb_${thumbSrc}_${tIdx}`}
                                            type="button"
                                            onClick={() => goToSlide(tIdx)}
                                            aria-label={`Select photo ${tIdx + 1} of ${images.length}`}
                                            aria-pressed={isThumbActive}
                                            className="p-0 position-relative overflow-hidden flex-shrink-0"
                                            style={{
                                                width: '56px',
                                                height: '56px',
                                                minWidth: '44px',
                                                minHeight: '44px',
                                                borderRadius: '10px',
                                                border: isThumbActive ? '2px solid #a31621' : '1.5px solid rgba(148, 163, 184, 0.35)',
                                                opacity: isThumbActive ? 1 : 0.68,
                                                transform: isThumbActive ? 'scale(1.04)' : 'scale(1)',
                                                transition: 'transform 0.2s ease, opacity 0.2s ease, border-color 0.2s ease',
                                                background: '#0f172a',
                                                cursor: 'pointer',
                                            }}
                                        >
                                            {isThumbBroken ? (
                                                <span className="d-flex align-items-center justify-content-center w-100 h-100 text-secondary">
                                                    <i className="bi bi-image" aria-hidden="true" />
                                                </span>
                                            ) : (
                                                <img
                                                    src={resolvedThumb}
                                                    alt=""
                                                    aria-hidden="true"
                                                    className="w-100 h-100 object-fit-cover d-block"
                                                    referrerPolicy="no-referrer"
                                                    loading="lazy"
                                                />
                                            )}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>
                    </div>
                );
            })()}

            {/* Videos (Classic Horizontal Multi-Video Carousel or Single Video Aura Stage) */}
            {videos.length > 0 && (
                <>
                    <FeedVideoGallery
                        videos={videos}
                        postNo={post.post_no}
                        normalizedMedia={post.normalized_media}
                        onOpenVideo={onOpenVideo}
                    />
                    {(post.link_preview?.is_instagram || post.link_preview?.is_facebook) && post.link_preview?.url && (() => {
                        const isIgBar = Boolean(post.link_preview?.is_instagram);
                        const barBrand = isIgBar ? 'Instagram' : 'Facebook';
                        const barIcon = isIgBar ? 'bi-instagram' : 'bi-facebook';
                        const barTestId = isIgBar ? 'instagram-native-source-bar' : 'facebook-native-source-bar';
                        const descText = post.link_preview.description;
                        const isGenericDesc = !descText
                            || descText === `Watch this reel on ${barBrand}`
                            || descText === `Watch this video on ${barBrand}`
                            || descText === `View this post on ${barBrand}`;
                        return (
                            <div
                                className="instagram-native-source-bar mx-1 mb-3 p-2.5 rounded-3 d-flex align-items-center justify-content-between gap-2"
                                data-testid={barTestId}
                            >
                                <div className="d-flex align-items-start gap-2.5 min-w-0 flex-grow-1">
                                    <span className="instagram-native-source-bar__icon" aria-hidden="true">
                                        <i className={`bi ${barIcon}`} />
                                    </span>
                                    <div className="min-w-0 flex-grow-1">
                                        <div className="fw-bold instagram-native-source-bar__title" title={post.link_preview.title || `${barBrand} Reel`}>
                                            {post.link_preview.title || `${barBrand} Reel`}
                                        </div>
                                        {!isGenericDesc && (
                                            <p className="mb-0 instagram-native-source-bar__desc" title={descText}>
                                                {descText}
                                            </p>
                                        )}
                                    </div>
                                </div>
                                <a
                                    href={post.link_preview.url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="instagram-native-source-bar__cta text-decoration-none"
                                >
                                    <span>Open Reel</span>
                                    <i className="bi bi-box-arrow-up-right" style={{ fontSize: '0.72rem' }} aria-hidden="true" />
                                </a>
                            </div>
                        );
                    })()}
                </>
            )}

            {/* Classic 3D Poll Arena */}
            {pollMeta && (
                <div
                    className={`fp-poll-arena fp-poll-arena--${pollMeta.theme} mx-1 mb-3`}
                    data-testid="feed-poll-arena-card"
                >
                    <div className="fp-poll-arena__orb fp-poll-arena__orb--a" aria-hidden="true" />
                    <div className="fp-poll-arena__orb fp-poll-arena__orb--b" aria-hidden="true" />
                    <div className="fp-poll-arena__grid" aria-hidden="true" />

                    <div className="fp-poll-arena__top">
                        <span className="fp-poll-arena__badge">{pollMeta.badge}</span>
                        <span className="fp-poll-arena__votes-pill">
                            <i className="bi bi-people-fill" aria-hidden="true" />
                            <span>{totalPollVotes} {totalPollVotes === 1 ? 'vote' : 'votes'}</span>
                        </span>
                    </div>

                    {getPollCleanIntro(post) && (
                        <div className="fp-poll-arena__intro">{renderTokens(getPollCleanIntro(post))}</div>
                    )}

                    {post.poll?.question && (
                        <h6 className="fp-poll-arena__question">{post.poll.question}</h6>
                    )}

                    <p className="fp-poll-arena__subtitle mb-3">{pollMeta.subtitle}</p>

                    <div className="fp-poll-arena__options">
                        {pollOptions.map((opt, optIdx) => {
                            const optVotes = Number(opt.vote_count || 0);
                            const pct = opt.percentage !== undefined
                                ? Number(opt.percentage)
                                : (totalPollVotes > 0 ? Math.round((optVotes / totalPollVotes) * 100) : 0);
                            const isVoted = votedIds.includes(String(opt.option_id));
                            const isLeading = leadingOptionId !== null && String(opt.option_id) === leadingOptionId;
                            return (
                                <button
                                    key={opt.option_id}
                                    type="button"
                                    disabled={votingPoll}
                                    onClick={() => handleVoteOption(opt.option_id)}
                                    className={`fp-poll-opt poll-option-btn ${isVoted ? 'is-voted' : ''} ${isLeading ? 'is-leading' : ''}`}
                                    style={{ minHeight: '44px' }}
                                >
                                    <div className="fp-poll-opt__fill" style={{ width: `${pct}%` }} />
                                    <span className="fp-poll-opt__letter">{OPTION_LETTERS[optIdx] || optIdx + 1}</span>
                                    <span className="fp-poll-opt__label">
                                        <span>{opt.option_text || opt.label}</span>
                                        {isVoted && <i className="bi bi-check-circle-fill fp-poll-opt__check" title="Your vote" />}
                                        {isLeading && <span className="fp-poll-opt__crown" title="Leading choice">👑</span>}
                                    </span>
                                    <span className="fp-poll-opt__pct">{pct}%</span>
                                </button>
                            );
                        })}
                    </div>
                </div>
            )}

            {/* Classic Actions Bar */}
            <div className="d-flex align-items-center justify-content-between pt-2 pb-1 mb-1 feed-actions-row">
                <div className="d-flex align-items-center gap-2">
                    <div
                        ref={reactionWrapperRef}
                        className="position-relative"
                        onMouseEnter={openReactionPicker}
                        onMouseLeave={scheduleCloseReactionPicker}
                    >
                        {showReactionPicker && (
                            <div
                                style={{
                                    position: 'absolute',
                                    bottom: '100%',
                                    left: 0,
                                    paddingBottom: '8px',
                                    zIndex: 100,
                                }}
                                onMouseEnter={openReactionPicker}
                                onMouseLeave={scheduleCloseReactionPicker}
                            >
                                <div
                                    className="reaction-bar-float heirloom-glass-dock"
                                    style={{
                                        display: 'flex',
                                        gap: '6px',
                                        whiteSpace: 'nowrap',
                                    }}
                                    role="group"
                                    aria-label="Choose a reaction"
                                >
                                    {reactionList.map((r) => (
                                        <button
                                            key={r.key}
                                            type="button"
                                            title={r.label}
                                            aria-label={r.label}
                                            className={`heirloom-reaction-btn ${post.user_reaction === r.key ? 'active' : ''}`}
                                            style={{ minWidth: '44px', minHeight: '44px' }}
                                            onClick={() => {
                                                setShowReactionPicker(false);
                                                onReactPost?.(post.post_no, r.key);
                                            }}
                                        >
                                            <span
                                                className="heirloom-glass-glyph d-inline-flex align-items-center justify-content-center"
                                                dangerouslySetInnerHTML={{ __html: getHeirloomGlassSvg(r.key, 32) }}
                                            />
                                            <span className="heirloom-tooltip-pill">{r.label}</span>
                                        </button>
                                    ))}
                                </div>
                            </div>
                        )}

                        <button
                            type="button"
                            className={`btn btn-action-glyph btn-action-like rounded-circle position-relative heirloom-trigger-btn ${activeReactionMeta ? `is-liked reaction-${activeReactionMeta.key}` : ''}`}
                            style={{ minWidth: '44px', minHeight: '44px' }}
                            aria-expanded={showReactionPicker}
                            aria-label={activeReactionMeta ? `Reacted ${activeReactionMeta.label}` : 'React to this post'}
                            title={activeReactionMeta ? `Reacted: ${activeReactionMeta.label}` : 'React with heirloom glass love and appreciation'}
                            onMouseEnter={openReactionPicker}
                            onTouchStart={() => {
                                longPressedRef.current = false;
                                if (reactionLongPressTimerRef.current) clearTimeout(reactionLongPressTimerRef.current);
                                reactionLongPressTimerRef.current = setTimeout(() => {
                                    longPressedRef.current = true;
                                    openReactionPicker();
                                }, 400);
                            }}
                            onTouchMove={() => {
                                if (reactionLongPressTimerRef.current) {
                                    clearTimeout(reactionLongPressTimerRef.current);
                                    reactionLongPressTimerRef.current = null;
                                }
                            }}
                            onTouchEnd={() => {
                                if (reactionLongPressTimerRef.current) {
                                    clearTimeout(reactionLongPressTimerRef.current);
                                    reactionLongPressTimerRef.current = null;
                                }
                            }}
                            onClick={() => {
                                if (longPressedRef.current) {
                                    longPressedRef.current = false;
                                    return;
                                }
                                setShowReactionPicker((v) => !v);
                            }}
                        >
                            {activeReactionMeta ? (
                                <span
                                    className="d-inline-flex align-items-center justify-content-center heirloom-active-icon"
                                    dangerouslySetInnerHTML={{ __html: getHeirloomGlassSvg(activeReactionMeta.key, 24) }}
                                />
                            ) : (
                                <i className="bi bi-heart" style={{ fontSize: '1.35rem', lineHeight: 1 }} aria-hidden="true" />
                            )}
                        </button>
                    </div>

                    <button
                        type="button"
                        className="btn btn-action-glyph btn-action-comment rounded-circle"
                        style={{ minWidth: '44px', minHeight: '44px' }}
                        aria-expanded={commentsExpanded}
                        aria-label="Comment on this post"
                        title="Write or view family comments on this post"
                        onClick={() => setCommentsExpanded((v) => !v)}
                    >
                        <i className="bi bi-chat-quote-fill" style={{ fontSize: '1.3rem', lineHeight: 1 }} aria-hidden="true" />
                    </button>

                    {canSharePost ? (
                        <button
                            type="button"
                            className="btn btn-action-glyph btn-action-share rounded-circle"
                            style={{ minWidth: '44px', minHeight: '44px' }}
                            aria-label="Share this memory"
                            title={ownPost ? 'Share your post with family or via social apps' : `Share ${authorName}'s post (${authorName} will be notified via Web Push)`}
                            data-testid="post-share-action-btn"
                            onPointerDown={() => {
                                if (typeof window !== 'undefined' && typeof window.__fpPreloadSharePortal === 'function') {
                                    window.__fpPreloadSharePortal();
                                }
                            }}
                            onClick={handleShare}
                        >
                            <i className="bi bi-send-fill" style={{ fontSize: '1.15rem', lineHeight: 1, transform: 'rotate(-15deg)', display: 'inline-block' }} aria-hidden="true" />
                        </button>
                    ) : (
                        <span
                            className="d-inline-flex align-items-center justify-content-center text-muted rounded-circle"
                            style={{ minWidth: '44px', minHeight: '44px', opacity: 0.55 }}
                            title="The author has turned off sharing for this post"
                            aria-label="Sharing turned off by author"
                        >
                            <i className="bi bi-lock-fill" style={{ fontSize: '1.1rem', lineHeight: 1 }} aria-hidden="true" />
                        </span>
                    )}
                </div>

                <div className="d-flex align-items-center gap-2">
                    {ownPost ? (
                        <button
                            type="button"
                            className="btn btn-link btn-sm px-1 py-0 text-muted text-decoration-none d-inline-flex align-items-center justify-content-center gap-1 post-views-count"
                            style={{ fontSize: '0.825rem', minWidth: '44px', minHeight: '44px', whiteSpace: 'nowrap', flexShrink: 0 }}
                            title="Click to see who viewed your post"
                            onClick={() => onOpenPostViewers?.(post)}
                        >
                            <i className="bi bi-eye text-primary" aria-hidden="true" />
                            <span>{viewCount} {viewCount === 1 ? 'view' : 'views'}</span>
                        </button>
                    ) : (
                        <span
                            className="d-inline-flex align-items-center gap-1 text-muted post-views-count"
                            style={{ fontSize: '0.825rem', whiteSpace: 'nowrap', flexShrink: 0 }}
                            title={`${viewCount} family views`}
                        >
                            <i className="bi bi-eye text-secondary" aria-hidden="true" />
                            <span>{viewCount} {viewCount === 1 ? 'view' : 'views'}</span>
                        </span>
                    )}
                    <button
                        type="button"
                        className={`btn btn-action-glyph btn-action-bookmark rounded-circle ${savedMemory ? 'is-saved' : ''}`}
                        style={{ minWidth: '44px', minHeight: '44px' }}
                        aria-label="Save this family memory"
                        title="Save memory to family collection"
                        onClick={() => {
                            if (typeof window.__saveMemory === 'function') {
                                window.__saveMemory(post.post_no);
                            }
                            setSavedMemory((prev) => {
                                const next = !prev;
                                try {
                                    const raw = JSON.parse(localStorage.getItem('fp_saved_memories') || '[]');
                                    const set = new Set(Array.isArray(raw) ? raw.map(String) : []);
                                    if (next) set.add(String(post.post_no));
                                    else set.delete(String(post.post_no));
                                    localStorage.setItem('fp_saved_memories', JSON.stringify(Array.from(set)));
                                } catch { /* ignore storage errors */ }
                                notifyToast(next ? 'Saved to your family memories' : 'Removed from saved memories', 'success');
                                return next;
                            });
                        }}
                    >
                        <i className={savedMemory ? 'bi bi-bookmark-fill' : 'bi bi-bookmark'} style={{ fontSize: '1.25rem', lineHeight: 1 }} aria-hidden="true" />
                    </button>
                </div>
            </div>

            {/* Social Proof & Engagement Meta (only shown when likes or comments exist) */}
            {(post.post_likes > 0 || commentCount > 0) && (
                <div className="d-flex justify-content-between align-items-center px-1 pb-1 pt-1" style={{ fontSize: '0.85rem' }}>
                    <div>
                        {post.post_likes > 0 && (
                            <span className="d-inline-flex align-items-center gap-1 fw-bold" style={{ fontSize: '0.88rem', color: 'var(--text-main, #0f172a)' }}>
                                <span
                                    className="d-inline-flex align-items-center justify-content-center"
                                    style={{ lineHeight: 1 }}
                                    dangerouslySetInnerHTML={{ __html: getHeirloomGlassSvg(post.user_reaction || 'love', 18) }}
                                />
                                <span>{post.post_likes}</span>
                            </span>
                        )}
                    </div>
                    <div className="d-flex align-items-center gap-2 text-muted" style={{ fontSize: '0.825rem' }}>
                        {commentCount > 0 && (
                            <button
                                type="button"
                                className="btn btn-link btn-sm p-0 text-muted text-decoration-none"
                                style={{ fontSize: '0.825rem', minHeight: '44px' }}
                                onClick={() => setCommentsExpanded((v) => !v)}
                            >
                                {commentCount} {commentCount === 1 ? 'comment' : 'comments'}
                            </button>
                        )}
                    </div>
                </div>
            )}

            {/* Family Historian celebration CTAs (wish / party card / signed card) */}
            {celebration && <CelebrationActions celebration={celebration} onWish={handleCelebrationWish} />}

            {/* Instagram Inline Caption (for media posts without poll arena) */}
            {hasMedia && !pollMeta && hasRichBody && (
                <div className="post-caption-block px-1 mb-2 pt-1" style={{ fontSize: '0.95rem', lineHeight: 1.5 }}>
                    <a
                        href={`/member/profilePage?id=${encodeURIComponent(post.id || '')}`}
                        className="fw-bold text-decoration-none me-1"
                        style={{ color: 'var(--text-main, #0f172a)', fontWeight: 600 }}
                    >
                        {authorName}
                    </a>
                    <span className="post-caption-text" style={{ whiteSpace: 'pre-line', color: 'var(--text-main, #0f172a)' }}>
                        {renderTokens(captionText)}
                    </span>
                </div>
            )}

            {/* Comments Section */}
            <CommentThread
                post={post}
                bootstrap={bootstrap}
                isExpanded={commentsExpanded}
                onMutateComments={onMutateComments}
                onSelectHashtag={onSelectHashtag}
                onOpenCommentViewers={onOpenCommentViewers}
            />
        </article>
    );
});
