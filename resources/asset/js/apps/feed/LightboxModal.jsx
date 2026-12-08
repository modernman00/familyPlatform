import { useState, useEffect, useRef } from 'preact/hooks';
import { LIVING_MOTION_MUSIC_MOODS } from '@modernman00/shared-js-lib/LivingMotionClient.js';
import { HEIRLOOM_REACTIONS, getHeirloomGlassSvg } from '../../components/profilePage/heirloomGlassReactions';
import { apiFetch } from '../shared/apiClient';
import { getCsrfToken, notifyToast } from '../shared/bootstrap';
import { Portal } from '../shared/Portal';
import styles from './FeedShell.module.css';

const QUICK_MEDIA_EMOJIS = ['❤️', '😂', '👏', '🙏', '🎉', '😍'];

const LIVING_MOTION_PRESETS = [
    { key: 'warm_smile', label: '😊 Warm Smile' },
    { key: 'wave_gesture', label: '👋 Wave & Gesture' },
    { key: 'joyful_laugh', label: '😂 Joyful Laugh' },
    { key: 'loving_blessing', label: '🙏 Gentle Nod' },
    { key: 'talk_tribute', label: '🗣️ Speak Tribute' },
    { key: 'group_celebration', label: '👨‍👩‍👧‍👦 Group Photo' },
    { key: 'warm_embrace', label: '🤗 Warm Lean-In' },
    { key: 'celebrate_kiss', label: '😘 Send Love / Celebrate' },
    { key: 'loving_gaze', label: '💛 Loving Gaze' },
    { key: 'vintage_heirloom', label: '🕰️ Vintage Portrait' },
];

export function LightboxModal({
    isOpen,
    images = [],
    initialIndex = 0,
    initialAnimate = false,
    post = null,
    bootstrap = {},
    onClose,
    onReactPost,
    onMutateComments,
}) {
    const [index, setIndex] = useState(initialIndex);
    const [commentDraft, setCommentDraft] = useState('');
    const [submitting, setSubmitting] = useState(false);
    const [animateHere, setAnimateHere] = useState(false);
    const [motionPreset, setMotionPreset] = useState('warm_smile');
    const [outputFormat, setOutputFormat] = useState('portrait');
    const [groupPhoto, setGroupPhoto] = useState(false);
    const [tributeText, setTributeText] = useState('');
    const [musicBed, setMusicBed] = useState('none');
    const [restoreVintage, setRestoreVintage] = useState(false);
    const [burnCaptions, setBurnCaptions] = useState(true);
    const [cinemaZoom, setCinemaZoom] = useState(true);
    const [ownVoiceBase64, setOwnVoiceBase64] = useState('');
    const [ownVoiceLabel, setOwnVoiceLabel] = useState('');
    const [ownVoicePreviewUrl, setOwnVoicePreviewUrl] = useState('');
    const [isRecording, setIsRecording] = useState(false);
    const [recordSec, setRecordSec] = useState(0);
    const [genStatus, setGenStatus] = useState('idle');
    const [genError, setGenError] = useState('');
    const [videoResult, setVideoResult] = useState(null);
    const [videoFingerprint, setVideoFingerprint] = useState('');
    const [postFeedBusy, setPostFeedBusy] = useState(false);
    const [waStoryBusy, setWaStoryBusy] = useState(false);
    const [showUnmutePill, setShowUnmutePill] = useState(false);
    const touchStartX = useRef(null);
    const sourceImgRef = useRef(null);
    const videoRef = useRef(null);
    const prefetchedShareFileRef = useRef(null);
    const audioPreviewRef = useRef(null);
    const fileVoiceInputRef = useRef(null);
    const mediaRecorderRef = useRef(null);
    const mediaStreamRef = useRef(null);
    const recordTimerRef = useRef(null);
    const recordChunksRef = useRef([]);
    const requestingMicRef = useRef(false);
    const recTokenRef = useRef(0);
    const genSeqRef = useRef(0);
    const pollTimerRef = useRef(null);
    const abortCtrlRef = useRef(null);

    const stopActiveRecording = (discard = true) => {
        if (discard) {
            recTokenRef.current += 1;
        }
        requestingMicRef.current = false;
        if (recordTimerRef.current) {
            clearInterval(recordTimerRef.current);
            recordTimerRef.current = null;
        }
        const rec = mediaRecorderRef.current;
        if (rec) {
            rec._lmDiscarded = Boolean(discard);
            if (rec.state === 'recording') {
                try { rec.stop(); } catch (_) {}
            }
        }
        if (mediaStreamRef.current) {
            try {
                mediaStreamRef.current.getTracks().forEach((t) => t.stop());
            } catch (_) {}
            mediaStreamRef.current = null;
        }
        mediaRecorderRef.current = null;
        setIsRecording(false);
        setRecordSec(0);
    };

    const cancelPendingGeneration = () => {
        genSeqRef.current += 1;
        if (pollTimerRef.current) {
            clearTimeout(pollTimerRef.current);
            pollTimerRef.current = null;
        }
        if (abortCtrlRef.current) {
            try { abortCtrlRef.current.abort(); } catch (_) {}
            abortCtrlRef.current = null;
        }
    };

    const stopMediaPlayback = () => {
        if (videoRef.current) {
            try { videoRef.current.pause(); } catch (_) {}
        }
        if (audioPreviewRef.current) {
            try { audioPreviewRef.current.pause(); } catch (_) {}
        }
    };

    const clearOwnVoice = () => {
        stopActiveRecording(true);
        setOwnVoiceBase64('');
        setOwnVoiceLabel('');
        setOwnVoicePreviewUrl((prev) => {
            if (prev && prev.startsWith('blob:')) {
                try { URL.revokeObjectURL(prev); } catch (_) {}
            }
            return '';
        });
        if (fileVoiceInputRef.current) {
            fileVoiceInputRef.current.value = '';
        }
    };

    useEffect(() => {
        setIndex(initialIndex);
        setAnimateHere(Boolean(initialAnimate));
    }, [initialIndex, initialAnimate, isOpen]);

    useEffect(() => {
        cancelPendingGeneration();
        stopMediaPlayback();
        stopActiveRecording(true);
        setVideoResult(null);
        setVideoFingerprint('');
        setGroupPhoto(false);
        setOutputFormat('portrait');
        setMotionPreset('warm_smile');
        setGenStatus('idle');
        setGenError('');
        return () => {
            cancelPendingGeneration();
            stopMediaPlayback();
            stopActiveRecording(true);
        };
    }, [isOpen, animateHere, index]);

    useEffect(() => () => {
        cancelPendingGeneration();
        stopActiveRecording(true);
        stopMediaPlayback();
        setOwnVoicePreviewUrl((prev) => {
            if (prev && prev.startsWith('blob:')) {
                try { URL.revokeObjectURL(prev); } catch (_) {}
            }
            return '';
        });
    }, []);

    useEffect(() => {
        if (!isOpen) return;
        const onKey = (e) => {
            if (e.key === 'Escape') onClose?.();
            if (e.key === 'ArrowRight' && images.length > 1) {
                setIndex((i) => (i + 1) % images.length);
            }
            if (e.key === 'ArrowLeft' && images.length > 1) {
                setIndex((i) => (i - 1 + images.length) % images.length);
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [isOpen, images.length, onClose]);

    if (!isOpen || images.length === 0) return null;

    const currentSrc = images[index] || images[0];
    const reactionList = Object.values(HEIRLOOM_REACTIONS).filter(
        (r, idx, arr) => arr.findIndex((x) => x.key === r.key) === idx
    );

    const assignOwnVoice = (label, blobOrFile) => {
        if (!blobOrFile) return;
        const reader = new FileReader();
        reader.onload = () => setOwnVoiceBase64(String(reader.result || ''));
        reader.readAsDataURL(blobOrFile);
        setOwnVoiceLabel(label);
        setOwnVoicePreviewUrl((prev) => {
            if (prev && prev.startsWith('blob:')) {
                try { URL.revokeObjectURL(prev); } catch (_) {}
            }
            return typeof URL.createObjectURL === 'function' ? URL.createObjectURL(blobOrFile) : '';
        });
        setMotionPreset('talk_tribute');
    };

    const handleToggleRecordVoice = async () => {
        if (isRecording) {
            const activeRec = mediaRecorderRef.current;
            if (activeRec && activeRec.state === 'recording') {
                activeRec._lmDiscarded = false;
                try { activeRec.stop(); } catch (_) {}
            } else {
                stopActiveRecording(true);
            }
            return;
        }
        if (requestingMicRef.current) return;
        if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function' || typeof MediaRecorder === 'undefined') {
            notifyToast('Microphone recording is unavailable in this browser. Please upload an audio file instead.', 'error');
            return;
        }
        requestingMicRef.current = true;
        const myRecToken = ++recTokenRef.current;
        try {
            const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
            requestingMicRef.current = false;
            if (myRecToken !== recTokenRef.current) {
                try { stream.getTracks().forEach((t) => t.stop()); } catch (_) {}
                return;
            }
            mediaStreamRef.current = stream;
            recordChunksRef.current = [];
            setRecordSec(0);
            const candidates = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg'];
            const mime = typeof MediaRecorder.isTypeSupported === 'function'
                ? (candidates.find((m) => MediaRecorder.isTypeSupported(m)) || '')
                : '';
            const rec = mime ? new MediaRecorder(stream, { mimeType: mime }) : new MediaRecorder(stream);
            rec._lmDiscarded = false;
            mediaRecorderRef.current = rec;
            rec.ondataavailable = (ev) => {
                if (ev.data && ev.data.size > 0) recordChunksRef.current.push(ev.data);
            };
            rec.onstop = () => {
                const capturedMime = rec.mimeType || mime || 'audio/webm';
                if (recordTimerRef.current) {
                    clearInterval(recordTimerRef.current);
                    recordTimerRef.current = null;
                }
                if (mediaStreamRef.current) {
                    try { mediaStreamRef.current.getTracks().forEach((t) => t.stop()); } catch (_) {}
                    mediaStreamRef.current = null;
                }
                mediaRecorderRef.current = null;
                setIsRecording(false);
                if (rec._lmDiscarded || myRecToken !== recTokenRef.current) {
                    recordChunksRef.current = [];
                    return;
                }
                const blob = new Blob(recordChunksRef.current, { type: capturedMime });
                recordChunksRef.current = [];
                if (blob.size > 0) {
                    assignOwnVoice('Recorded voice', blob);
                }
            };
            rec.start(250);
            setIsRecording(true);
            recordTimerRef.current = setInterval(() => {
                setRecordSec((sec) => {
                    const next = sec + 1;
                    if (next >= 30 && mediaRecorderRef.current && mediaRecorderRef.current.state === 'recording') {
                        mediaRecorderRef.current._lmDiscarded = false;
                        try { mediaRecorderRef.current.stop(); } catch (_) {}
                    }
                    return next;
                });
            }, 1000);
        } catch {
            requestingMicRef.current = false;
            notifyToast('Microphone permission is required to record your own voice.', 'error');
        }
    };

    const normaliseSourceToDataUri = (fallbackUrl, isGroup = false) => {
        try {
            const img = sourceImgRef.current;
            if (!img || !img.complete || !(img.naturalWidth > 0)) {
                return fallbackUrl;
            }
            const sw = img.naturalWidth;
            const sh = img.naturalHeight;
            const c = document.createElement('canvas');
            if (isGroup) {
                const aspect = sw / sh;
                if (aspect >= 1.0) {
                    c.width = 768;
                    c.height = Math.max(320, Math.min(768, Math.round((768 / aspect) / 16) * 16));
                } else {
                    c.height = 640;
                    c.width = Math.max(320, Math.min(768, Math.round((640 * aspect) / 16) * 16));
                }
            } else {
                c.width = 512;
                c.height = 576;
            }
            const ctx = c.getContext('2d');
            if (!ctx) return fallbackUrl;
            const scale = Math.max(c.width / sw, c.height / sh);
            const dw = sw * scale;
            const dh = sh * scale;
            const dx = (c.width - dw) / 2;
            const dy = Math.max(c.height - dh, Math.min(0, (c.height - dh) * 0.2));
            ctx.drawImage(img, dx, dy, dw, dh);
            return c.toDataURL('image/jpeg', 0.92);
        } catch {
            return fallbackUrl;
        }
    };

    const pollVideoJob = async (jobId, mySeq, signal) => {
        for (let i = 0; i < 48; i += 1) {
            await new Promise((resolve) => {
                pollTimerRef.current = setTimeout(resolve, 2500);
            });
            pollTimerRef.current = null;
            if (mySeq !== genSeqRef.current || signal?.aborted) {
                return null;
            }
            const statusRes = await apiFetch(
                `/api/heirloom/video-status/${encodeURIComponent(jobId)}`,
                { method: 'GET', timeoutMs: 30000, signal },
                bootstrap
            );
            if (mySeq !== genSeqRef.current || signal?.aborted) {
                return null;
            }
            if (statusRes?.status === 'completed') {
                return statusRes;
            }
            if (statusRes?.status === 'failed') {
                throw new Error(statusRes.error || 'Could not generate Living Motion video.');
            }
        }
        throw new Error('Timed out waiting for Living Motion video.');
    };

    const computeStoryFingerprint = (chosenFormat) => {
        const isGroup = Boolean(groupPhoto || motionPreset === 'group_celebration');
        return [
            currentSrc,
            motionPreset,
            isGroup ? 'g1' : 'g0',
            chosenFormat,
            tributeText.trim(),
            String(ownVoiceBase64.length),
            musicBed,
            restoreVintage ? 'r1' : 'r0',
            burnCaptions ? 'b1' : 'b0',
            cinemaZoom ? 'c1' : 'c0',
        ].join('|');
    };

    const handleGenerateVideo = async (overrideFormat = null) => {
        if (!currentSrc || genStatus === 'generating') return null;
        cancelPendingGeneration();
        const mySeq = genSeqRef.current;
        const ctrl = typeof AbortController !== 'undefined' ? new AbortController() : null;
        abortCtrlRef.current = ctrl;
        stopMediaPlayback();
        setGenStatus('generating');
        setGenError('');
        const chosenFormat = typeof overrideFormat === 'string' && overrideFormat ? overrideFormat : outputFormat;
        const isGroup = Boolean(groupPhoto || motionPreset === 'group_celebration');
        const reqFp = computeStoryFingerprint(chosenFormat);
        try {
            const csrf = getCsrfToken(bootstrap);
            const imagePayload = normaliseSourceToDataUri(currentSrc, isGroup);
            let res = await apiFetch(
                '/api/heirloom/generate-video',
                {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        token: csrf,
                        csrf_token: csrf,
                        image_source: imagePayload,
                        motion_preset: motionPreset,
                        group_photo: isGroup,
                        output_format: chosenFormat,
                        tribute_text: tributeText.trim(),
                        audio_base64: ownVoiceBase64,
                        music_bed: musicBed,
                        restore_vintage: restoreVintage,
                        burn_captions: burnCaptions,
                        cinematic_polish: cinemaZoom,
                    }),
                    timeoutMs: 90000,
                    signal: ctrl?.signal,
                },
                bootstrap
            );
            if (mySeq !== genSeqRef.current || ctrl?.signal?.aborted) {
                return null;
            }
            if (!res || res.success === false) {
                throw new Error(res?.error || res?.message || 'Unable to generate Living Motion video.');
            }
            if (res.status === 'processing' && res.job_id) {
                res = await pollVideoJob(res.job_id, mySeq, ctrl?.signal);
                if (!res || mySeq !== genSeqRef.current || ctrl?.signal?.aborted) {
                    return null;
                }
            }
            if (!res?.video_url) {
                throw new Error('Video compilation returned no playable MP4.');
            }
            setVideoResult(res);
            setVideoFingerprint(reqFp);
            setGenStatus('ready');
            setShowUnmutePill(false);
            prefetchedShareFileRef.current = null;
            const dlName = `living-motion-${(chosenFormat === 'story_9_16' ? 'story-9x16-' : '')}${motionPreset}.mp4`;
            const inlineProxyUrl = `/api/heirloom/download-video?url=${encodeURIComponent(res.video_url)}&filename=${encodeURIComponent(dlName)}&inline=1`;
            fetch(inlineProxyUrl, { credentials: 'same-origin' })
                .then((r) => (r.ok ? r.blob() : null))
                .then((b) => {
                    if (b) {
                        prefetchedShareFileRef.current = {
                            url: res.video_url,
                            file: new File([b], dlName, { type: 'video/mp4' }),
                        };
                    }
                })
                .catch(() => {});
            setTimeout(() => {
                if (mySeq !== genSeqRef.current) return;
                const el = videoRef.current;
                if (el) {
                    const hasAudio = Boolean(res.audio_url || res.has_audio);
                    el.playsInline = true;
                    el.loop = !hasAudio;
                    if (!hasAudio) {
                        el.muted = true;
                        el.defaultMuted = true;
                    } else {
                        el.muted = false;
                        el.defaultMuted = false;
                    }
                    const playPromise = typeof el.play === 'function' ? el.play() : null;
                    if (playPromise && typeof playPromise.catch === 'function') {
                        playPromise.catch(() => {
                            if (hasAudio) {
                                el.muted = true;
                                el.defaultMuted = true;
                                setShowUnmutePill(true);
                                const retry = el.play();
                                if (retry && typeof retry.catch === 'function') retry.catch(() => {});
                            }
                        });
                    }
                }
            }, 60);
            return res;
        } catch (err) {
            if (mySeq !== genSeqRef.current || err?.name === 'AbortError') {
                return null;
            }
            const msg = err?.message || 'Could not generate Living Motion video.';
            setGenStatus('error');
            setGenError(msg);
            notifyToast(msg, 'error');
            return null;
        }
    };

    const handleExportWhatsAppStory = async () => {
        if (waStoryBusy || genStatus === 'generating' || postFeedBusy) return;
        setWaStoryBusy(true);
        setOutputFormat('story_9_16');
        try {
            const wantedFp = computeStoryFingerprint('story_9_16');
            const activeResult = (videoResult?.video_url && videoResult?.output_format === 'story_9_16' && videoFingerprint === wantedFp)
                ? videoResult
                : await handleGenerateVideo('story_9_16');
            if (!activeResult || !activeResult.video_url) {
                return;
            }
            const filename = `family-story-9x16-${motionPreset}.mp4`;
            const caption = tributeText.trim() || `Living Motion family story (${activeResult.label || 'Warm Smile'}) — myfamilyplatform.com`;
            const buildProxyUrl = (inline) =>
                activeResult.video_url.startsWith('blob:')
                    ? activeResult.video_url
                    : `/api/heirloom/download-video?url=${encodeURIComponent(activeResult.video_url)}&filename=${encodeURIComponent(filename)}${inline ? '&inline=1' : ''}`;
            const triggerDownload = (blobOrUrl) => {
                const href = typeof blobOrUrl === 'string' ? buildProxyUrl(false) : URL.createObjectURL(blobOrUrl);
                const a = document.createElement('a');
                a.href = href;
                a.download = filename;
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
                if (typeof blobOrUrl !== 'string') {
                    setTimeout(() => URL.revokeObjectURL(href), 4000);
                }
                notifyToast('9:16 WhatsApp Story MP4 downloaded — ready to share!', 'success');
            };
            try {
                const cached = prefetchedShareFileRef.current;
                if (cached && cached.url === activeResult.video_url && typeof navigator !== 'undefined' && typeof navigator.share === 'function' && typeof navigator.canShare === 'function' && navigator.canShare({ files: [cached.file] })) {
                    await navigator.share({ files: [cached.file], title: 'Family Living Motion Story', text: caption });
                    return;
                }
                const resp = await fetch(buildProxyUrl(true), { credentials: 'same-origin' });
                const blob = await resp.blob();
                const file = new File([blob], filename, { type: 'video/mp4' });
                if (typeof navigator !== 'undefined' && typeof navigator.share === 'function' && typeof navigator.canShare === 'function' && navigator.canShare({ files: [file] })) {
                    await navigator.share({ files: [file], title: 'Family Living Motion Story', text: caption });
                } else {
                    triggerDownload(blob);
                }
            } catch (shareErr) {
                if (shareErr?.name !== 'AbortError') {
                    triggerDownload(activeResult.video_url);
                }
            }
        } finally {
            setWaStoryBusy(false);
        }
    };

    const handleShareToFeed = async () => {
        if (postFeedBusy || genStatus === 'generating') return;
        setPostFeedBusy(true);
        try {
            const activeResult = videoResult?.video_url ? videoResult : await handleGenerateVideo();
            if (!activeResult || !activeResult.video_url) {
                return;
            }
            const csrf = getCsrfToken(bootstrap);
            const authorLabel = post?.fullName && post.fullName !== 'Family Historian'
                ? ` from ${post.fullName}'s memory`
                : '';
            const caption = tributeText.trim()
                ? `🎬 "${tributeText.trim()}" — Living Motion${authorLabel} ✨`
                : `🎬 Living Motion memory${authorLabel} (${activeResult.label || 'Warm Smile'}) ✨`;

            const publishRes = await apiFetch(
                '/api/heirloom/publish-to-feed',
                {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        token: csrf,
                        csrf_token: csrf,
                        video_url: activeResult.video_url,
                        caption,
                        mode_label: activeResult.label || 'Living Motion Video',
                    }),
                    timeoutMs: 45000,
                },
                bootstrap
            );

            if (!publishRes || publishRes.success === false) {
                throw new Error(publishRes?.error || 'Could not share Living Motion video to the feed.');
            }
            const createdPost = publishRes.post || null;
            if (typeof window !== 'undefined' && createdPost) {
                window.dispatchEvent(new CustomEvent('post-created', { detail: createdPost }));
            }
            notifyToast('Living Motion video shared to your family feed!', 'success');
            stopMediaPlayback();
            onClose?.();
        } catch (err) {
            notifyToast(err?.message || 'Could not share Living Motion video to the feed.', 'error');
        } finally {
            setPostFeedBusy(false);
        }
    };

    const handleSubmitMediaComment = async (e) => {
        e.preventDefault();
        const text = commentDraft.trim();
        if (!text || !post?.post_no || submitting) return;
        setSubmitting(true);
        const prefix = images.length > 1 ? `[Photo ${index + 1}] ` : '';
        const fullText = `${prefix}${text}`;
        const prevComments = Array.isArray(post.comments) ? [...post.comments] : [];
        const tempId = `temp_${Date.now()}`;

        const optimisticComment = {
            comment_no: tempId,
            post_no: String(post.post_no),
            id: String(bootstrap?.userId || ''),
            firstName: bootstrap?.firstName || 'You',
            lastName: bootstrap?.lastName || '',
            comment: fullText,
            reactions: [],
            date_created: new Date().toISOString(),
            _optimistic: true,
        };

        onMutateComments?.(post.post_no, [...prevComments, optimisticComment]);
        setCommentDraft('');

        try {
            const fd = new FormData();
            fd.append('post_no', String(post.post_no));
            fd.append('comment', fullText);
            const res = await apiFetch('/postCommentProfile', { method: 'POST', body: fd }, bootstrap);
            const serverComment = res?.message && typeof res.message === 'object' ? res.message : null;
            if (serverComment) {
                onMutateComments?.(
                    post.post_no,
                    [
                        ...prevComments,
                        {
                            ...optimisticComment,
                            ...serverComment,
                            comment_no: String(serverComment.comment_no || tempId),
                            _optimistic: false,
                        },
                    ]
                );
            }
        } catch (err) {
            onMutateComments?.(post.post_no, prevComments);
            setCommentDraft(text);
            notifyToast(err?.message || 'Could not post photo comment.', 'error');
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <Portal>
        <div
            className={`${styles.modalBackdrop} lightbox-overlay`}
            style={{ position: 'fixed', zIndex: 99999 }}
            role="dialog"
            aria-modal="true"
            aria-label="Photo lightbox"
            onClick={(e) => {
                if (e.target === e.currentTarget) onClose?.();
            }}
        >
            <div className={styles.modalDialog}>
                <div className={styles.modalHeader}>
                    <span className="fw-bold">
                        Photo {index + 1} of {images.length}
                    </span>
                    <button
                        type="button"
                        className={styles.btnBase}
                        onClick={onClose}
                        aria-label="Close lightbox"
                        data-testid="close-photo-view"
                        title="Close photo view"
                    >
                        Close
                    </button>
                </div>

                <div
                    className={styles.modalBody}
                    onTouchStart={(e) => {
                        touchStartX.current = e.touches?.[0]?.clientX ?? null;
                    }}
                    onTouchEnd={(e) => {
                        if (touchStartX.current === null) return;
                        const endX = e.changedTouches?.[0]?.clientX ?? touchStartX.current;
                        const delta = endX - touchStartX.current;
                        if (delta < -40 && images.length > 1) {
                            setIndex((i) => (i + 1) % images.length);
                        } else if (delta > 40 && images.length > 1) {
                            setIndex((i) => (i - 1 + images.length) % images.length);
                        }
                        touchStartX.current = null;
                    }}
                >
                    {animateHere ? (
                        <div className="d-flex flex-column align-items-stretch gap-3 w-100">
                            <div
                                className="position-relative w-100 overflow-hidden d-flex align-items-center justify-content-center"
                                style={{
                                    width: '100%',
                                    height: '52vh',
                                    maxHeight: '56vh',
                                    borderRadius: 14,
                                    background: '#090d16',
                                    border: '1px solid rgba(251, 191, 36, 0.35)',
                                }}
                            >
                                {videoResult?.video_url ? (
                                    <video
                                        ref={videoRef}
                                        src={videoResult.video_url}
                                        poster={videoResult.poster_url || currentSrc}
                                        controls
                                        autoPlay
                                        muted
                                        playsInline
                                        preload="auto"
                                        loop={!(videoResult.audio_url || videoResult.has_audio)}
                                        className="w-100 h-100"
                                        style={{ objectFit: 'contain', display: 'block', background: '#090d16' }}
                                    />
                                ) : (
                                    <img
                                        ref={sourceImgRef}
                                        src={currentSrc}
                                        alt={`Photo ${index + 1} preview for Living Motion`}
                                        className="w-100 h-100"
                                        style={{ objectFit: 'contain', display: 'block', background: '#090d16' }}
                                    />
                                )}
                                {showUnmutePill && videoResult?.video_url && (
                                    <button
                                        type="button"
                                        className="btn btn-sm fw-bold rounded-pill px-3 position-absolute bottom-0 end-0 m-2"
                                        style={{ minHeight: '44px', minWidth: '44px', background: '#0f172a', color: '#fde68a', border: '1px solid #f59e0b', zIndex: 4, whiteSpace: 'nowrap' }}
                                        onClick={() => {
                                            if (videoRef.current) {
                                                videoRef.current.muted = false;
                                                videoRef.current.play().catch(() => {});
                                            }
                                            setShowUnmutePill(false);
                                        }}
                                    >
                                        🔇 Tap for Sound
                                    </button>
                                )}
                                {genStatus === 'generating' && (
                                    <div
                                        className="position-absolute top-0 start-0 w-100 h-100 d-flex flex-column align-items-center justify-content-center gap-2 px-3 text-center"
                                        style={{ background: 'rgba(15, 23, 42, 0.84)', color: '#ffffff' }}
                                        role="status"
                                        aria-live="polite"
                                    >
                                        <span className="spinner-border text-warning" role="status" aria-hidden="true" />
                                        <span className="fw-bold small">Generating Photo-to-Video frames…</span>
                                    </div>
                                )}
                            </div>

                            {genError && (
                                <div className="small text-warning fw-semibold text-center" role="alert">
                                    {genError}
                                </div>
                            )}

                            <div className="d-flex flex-wrap justify-content-center gap-2" role="radiogroup" aria-label="Living Motion presets">
                                {LIVING_MOTION_PRESETS.map((preset) => {
                                    const active = motionPreset === preset.key;
                                    return (
                                        <button
                                            key={preset.key}
                                            type="button"
                                            className={`btn btn-sm rounded-pill px-3 fw-semibold ${active ? 'btn-warning text-dark' : 'btn-outline-light'}`}
                                            style={{ minHeight: '44px', minWidth: '44px', whiteSpace: 'nowrap', flexShrink: 0 }}
                                            aria-pressed={active}
                                            onClick={() => {
                                                setMotionPreset(preset.key);
                                                if (preset.key === 'group_celebration') {
                                                    setGroupPhoto(true);
                                                }
                                            }}
                                        >
                                            {preset.label}
                                        </button>
                                    );
                                })}
                            </div>

                            <div className="w-100 d-flex flex-column gap-2 p-3 rounded-4" style={{ background: 'rgba(255, 255, 255, 0.06)', border: '1px solid rgba(148, 163, 184, 0.28)' }}>
                                <div className="d-flex flex-wrap align-items-center gap-2">
                                    <button
                                        type="button"
                                        className="btn btn-sm rounded-pill px-3 fw-bold"
                                        style={{ minHeight: '44px', minWidth: '44px', background: '#be123c', color: '#ffffff', border: 0, whiteSpace: 'nowrap', flexShrink: 0 }}
                                        onClick={handleToggleRecordVoice}
                                    >
                                        {isRecording
                                            ? `⏹️ Stop (0:${recordSec < 10 ? `0${recordSec}` : recordSec} / 0:30)`
                                            : '🎙️ Record My Voice'}
                                    </button>
                                    <label
                                        className="btn btn-sm btn-outline-light rounded-pill px-3 mb-0 d-inline-flex align-items-center fw-semibold"
                                        style={{ minHeight: '44px', minWidth: '44px', whiteSpace: 'nowrap', flexShrink: 0, cursor: 'pointer' }}
                                    >
                                        <span>📁 Upload Voice</span>
                                        <input
                                            ref={fileVoiceInputRef}
                                            type="file"
                                            accept="audio/wav,audio/mpeg,audio/mp3,audio/webm,audio/ogg,audio/mp4,.wav,.mp3,.m4a,.webm,.ogg"
                                            className="d-none"
                                            onChange={(e) => {
                                                const f = e.target?.files?.[0];
                                                if (f) assignOwnVoice(f.name, f);
                                            }}
                                        />
                                    </label>
                                    {ownVoiceLabel && (
                                        <button
                                            type="button"
                                            className="btn btn-sm btn-outline-warning rounded-pill px-3 fw-semibold"
                                            style={{ minHeight: '44px', minWidth: '44px', whiteSpace: 'nowrap', flexShrink: 0 }}
                                            onClick={clearOwnVoice}
                                        >
                                            ✕ Remove Voice
                                        </button>
                                    )}
                                </div>

                                {ownVoicePreviewUrl && (
                                    <div className="d-flex flex-column gap-1">
                                        <span className="small text-info fw-semibold">🎙️ {ownVoiceLabel}</span>
                                        <audio ref={audioPreviewRef} src={ownVoicePreviewUrl} controls className="w-100" />
                                    </div>
                                )}

                                <input
                                    type="text"
                                    className="form-control rounded-3"
                                    style={{ minHeight: 44, textTransform: 'none' }}
                                    maxLength={500}
                                    placeholder="Optional spoken message (AI voice)..."
                                    value={tributeText}
                                    onInput={(e) => setTributeText(e.target.value)}
                                    aria-label="Optional spoken tribute message"
                                />

                                <div className="d-flex flex-wrap align-items-center gap-2 pt-1">
                                    <select
                                        className="form-select form-select-sm lm-clean-select"
                                        aria-label="Video export format"
                                        data-testid="living-video-format-select"
                                        style={{ minHeight: '44px', flex: '1 1 155px' }}
                                        value={outputFormat}
                                        onChange={(e) => setOutputFormat(e.target.value)}
                                    >
                                        <option value="portrait">🖼️ Portrait (Feed)</option>
                                        <option value="story_9_16">📱 9:16 WhatsApp Story</option>
                                    </select>
                                    <select
                                        className="form-select form-select-sm lm-clean-select"
                                        aria-label="Optional background ambient music"
                                        style={{ minHeight: '44px', flex: '1 1 150px' }}
                                        value={musicBed}
                                        onChange={(e) => setMusicBed(e.target.value)}
                                    >
                                        {LIVING_MOTION_MUSIC_MOODS.map((m) => {
                                            const icons = {
                                                none: '🎵 ',
                                                warm_piano: '🎹 ',
                                                joyful_celebration: '🎉 ',
                                                nostalgic_acoustic: '🎸 ',
                                            };
                                            const lbl = m.id === 'none' ? 'No Music' : m.label;
                                            return <option key={m.id} value={m.id}>{(icons[m.id] || '') + lbl}</option>;
                                        })}
                                    </select>
                                    <label
                                        className="btn btn-sm btn-outline-light rounded-pill px-3 mb-0 d-inline-flex align-items-center gap-2 fw-semibold"
                                        style={{ minHeight: '44px', cursor: 'pointer', whiteSpace: 'nowrap', flexShrink: 0 }}
                                    >
                                        <input
                                            type="checkbox"
                                            data-testid="living-group-photo-toggle"
                                            checked={groupPhoto || motionPreset === 'group_celebration'}
                                            onChange={(e) => {
                                                const next = Boolean(e.target.checked);
                                                setGroupPhoto(next);
                                                if (!next && motionPreset === 'group_celebration') {
                                                    setMotionPreset('warm_smile');
                                                }
                                            }}
                                            style={{ width: 16, height: 16, accentColor: '#fbbf24' }}
                                        />
                                        <span>👨‍👩‍👧‍👦 Group Photo</span>
                                    </label>
                                    <label
                                        className="btn btn-sm btn-outline-light rounded-pill px-3 mb-0 d-inline-flex align-items-center gap-2 fw-semibold"
                                        style={{ minHeight: '44px', cursor: 'pointer', whiteSpace: 'nowrap', flexShrink: 0 }}
                                    >
                                        <input
                                            type="checkbox"
                                            checked={restoreVintage}
                                            onChange={(e) => setRestoreVintage(Boolean(e.target.checked))}
                                            style={{ width: 16, height: 16, accentColor: '#fbbf24' }}
                                        />
                                        <span>🕰️ Restore Old Photo</span>
                                    </label>
                                    <label
                                        className="btn btn-sm btn-outline-light rounded-pill px-3 mb-0 d-inline-flex align-items-center gap-2 fw-semibold"
                                        style={{ minHeight: '44px', cursor: 'pointer', whiteSpace: 'nowrap', flexShrink: 0 }}
                                    >
                                        <input
                                            type="checkbox"
                                            checked={burnCaptions}
                                            onChange={(e) => setBurnCaptions(Boolean(e.target.checked))}
                                            style={{ width: 16, height: 16, accentColor: '#fbbf24' }}
                                        />
                                        <span>💬 Burn Captions</span>
                                    </label>
                                    <label
                                        className="btn btn-sm btn-outline-light rounded-pill px-3 mb-0 d-inline-flex align-items-center gap-2 fw-semibold"
                                        style={{ minHeight: '44px', cursor: 'pointer', whiteSpace: 'nowrap', flexShrink: 0 }}
                                    >
                                        <input
                                            type="checkbox"
                                            checked={cinemaZoom}
                                            onChange={(e) => setCinemaZoom(Boolean(e.target.checked))}
                                            style={{ width: 16, height: 16, accentColor: '#fbbf24' }}
                                        />
                                        <span>🎥 Cinema Zoom</span>
                                    </label>
                                </div>
                            </div>

                            <div className="d-flex flex-wrap justify-content-center gap-2">
                                <button
                                    type="button"
                                    className="btn btn-sm btn-warning text-dark rounded-pill px-4 fw-bold d-inline-flex align-items-center gap-1"
                                    style={{ minHeight: '44px', minWidth: '44px', whiteSpace: 'nowrap', flexShrink: 0 }}
                                    data-spin="true"
                                    data-testid="generate-living-video-btn"
                                    disabled={genStatus === 'generating' || postFeedBusy || waStoryBusy}
                                    onClick={() => handleGenerateVideo()}
                                >
                                    {genStatus === 'generating' ? (
                                        <>
                                            <span className="spinner-border spinner-border-sm" role="status" aria-hidden="true" />
                                            <span>Generating Video…</span>
                                        </>
                                    ) : (
                                        <span>🎬 Generate Living Video</span>
                                    )}
                                </button>
                                <button
                                    type="button"
                                    className="btn btn-sm rounded-pill px-4 fw-bold d-inline-flex align-items-center gap-1"
                                    style={{ minHeight: '44px', minWidth: '44px', background: '#15803d', color: '#ffffff', border: 0, whiteSpace: 'nowrap', flexShrink: 0 }}
                                    data-spin="true"
                                    data-testid="whatsapp-story-export-btn"
                                    disabled={waStoryBusy || postFeedBusy || genStatus === 'generating'}
                                    onClick={handleExportWhatsAppStory}
                                >
                                    {waStoryBusy ? (
                                        <>
                                            <span className="spinner-border spinner-border-sm" role="status" aria-hidden="true" />
                                            <span>Preparing 9:16 Story…</span>
                                        </>
                                    ) : (
                                        <span>📲 9:16 WhatsApp Story</span>
                                    )}
                                </button>
                                <button
                                    type="button"
                                    className="btn btn-sm btn-success rounded-pill px-4 fw-bold d-inline-flex align-items-center gap-1"
                                    style={{ minHeight: '44px', minWidth: '44px', whiteSpace: 'nowrap', flexShrink: 0 }}
                                    data-spin="true"
                                    data-testid="share-animation-to-feed-btn"
                                    disabled={postFeedBusy || genStatus === 'generating' || waStoryBusy}
                                    onClick={handleShareToFeed}
                                >
                                    {postFeedBusy ? (
                                        <>
                                            <span className="spinner-border spinner-border-sm" role="status" aria-hidden="true" />
                                            <span>Sharing to Feed…</span>
                                        </>
                                    ) : (
                                        <span>✨ Share to Feed</span>
                                    )}
                                </button>
                                {videoResult?.video_url && (
                                    <>
                                        <button
                                            type="button"
                                            className="btn btn-sm rounded-pill px-4 fw-bold d-inline-flex align-items-center gap-2"
                                            style={{ minHeight: '44px', minWidth: '44px', background: '#0284c7', color: '#ffffff', border: 0, whiteSpace: 'nowrap', flexShrink: 0 }}
                                            aria-label="Share Living Motion video"
                                            onClick={async () => {
                                                const fname = `living-motion-${(videoResult.output_format === 'story_9_16' ? 'story-9x16-' : '')}${motionPreset}.mp4`;
                                                const cap = tributeText.trim() || 'myfamilyplatform.com';
                                                const cached = prefetchedShareFileRef.current;
                                                if (cached && cached.url === videoResult.video_url && typeof navigator !== 'undefined' && typeof navigator.share === 'function' && typeof navigator.canShare === 'function' && navigator.canShare({ files: [cached.file] })) {
                                                    try {
                                                        await navigator.share({ files: [cached.file], title: 'Living Motion Video — myfamilyplatform.com', text: cap });
                                                        return;
                                                    } catch (e) {
                                                        if (e?.name === 'AbortError') return;
                                                    }
                                                }
                                                if (window.AtgLivingMotionShare && typeof window.AtgLivingMotionShare.shareVideoFile === 'function') {
                                                    window.AtgLivingMotionShare.shareVideoFile(videoResult.video_url, {
                                                        filename: fname,
                                                        title: 'Living Motion Video — myfamilyplatform.com',
                                                        caption: cap,
                                                        notify: notifyToast,
                                                    });
                                                } else {
                                                    const dl = document.createElement('a');
                                                    dl.href = `/api/heirloom/download-video?url=${encodeURIComponent(videoResult.video_url)}&filename=${encodeURIComponent(fname)}`;
                                                    dl.download = fname;
                                                    dl.click();
                                                    notifyToast('MP4 downloaded to your device — ready to share!', 'success');
                                                }
                                            }}
                                        >
                                            <i className="bi bi-share-fill" aria-hidden="true" />
                                            <span>Share</span>
                                        </button>
                                        <a
                                            href={videoResult.video_url.startsWith('blob:')
                                                ? videoResult.video_url
                                                : `/api/heirloom/download-video?url=${encodeURIComponent(videoResult.video_url)}&filename=${encodeURIComponent(`living-motion-${(videoResult.output_format === 'story_9_16' ? 'story-9x16-' : '')}${motionPreset}.mp4`)}`}
                                            download={`living-motion-${(videoResult.output_format === 'story_9_16' ? 'story-9x16-' : '')}${motionPreset}.mp4`}
                                            className="btn btn-sm btn-outline-light rounded-pill px-3 fw-semibold d-inline-flex align-items-center gap-1"
                                            style={{ minHeight: '44px', minWidth: '44px', whiteSpace: 'nowrap', flexShrink: 0 }}
                                        >
                                            ⬇️ Download MP4
                                        </a>
                                    </>
                                )}
                            </div>
                        </div>
                    ) : (
                        <img
                            src={currentSrc}
                            alt={`Photo ${index + 1}`}
                            style={{ maxWidth: '100%', maxHeight: '58vh', objectFit: 'contain', borderRadius: 10 }}
                        />
                    )}

                    {images.length > 1 && (
                        <div className="d-flex align-items-center justify-content-center gap-3">
                            <button
                                type="button"
                                className={styles.btnBase}
                                onClick={() => setIndex((i) => (i - 1 + images.length) % images.length)}
                            >
                                Previous
                            </button>
                            <button
                                type="button"
                                className={styles.btnBase}
                                onClick={() => setIndex((i) => (i + 1) % images.length)}
                            >
                                Next
                            </button>
                        </div>
                    )}

                    {post && (
                        <div className="w-100 d-flex flex-column gap-2 mt-2" style={{ maxWidth: 680 }}>
                            <div className="d-flex align-items-center justify-content-between flex-wrap gap-2">
                                <div className="d-flex align-items-center flex-wrap gap-2" role="group" aria-label="Media reactions">
                                    {reactionList.map((r) => (
                                        <button
                                            key={r.key}
                                            type="button"
                                            className={`${styles.reactionChip} ${post.user_reaction === r.key ? styles.reactionChipActive : ''}`}
                                            style={{ background: '#1e293b', color: '#f8fafc', borderColor: post.user_reaction === r.key ? '#f43f5e' : '#334155', minHeight: '44px' }}
                                            onClick={() => onReactPost?.(post.post_no, r.key)}
                                        >
                                            <span dangerouslySetInnerHTML={{ __html: getHeirloomGlassSvg(r.key, 24) }} />
                                            <span>{r.label}</span>
                                        </button>
                                    ))}
                                </div>
                                <div className="d-flex align-items-center gap-2 flex-wrap">
                                    <button
                                        type="button"
                                        className={`btn btn-sm rounded-pill d-inline-flex align-items-center gap-1 ${animateHere ? 'btn-warning text-dark fw-semibold' : 'btn-outline-light'}`}
                                        style={{ minHeight: '44px', whiteSpace: 'nowrap', flexShrink: 0 }}
                                        aria-pressed={animateHere}
                                        onClick={() => setAnimateHere((v) => !v)}
                                        title="Animate this photo right here with 60fps mesh motion and video export"
                                    >
                                        <span aria-hidden="true">🎬</span>
                                        <span>{animateHere ? 'View Original' : 'Animate Here'}</span>
                                    </button>
                                    <a
                                        href={`/member/emojiStudio?tab=photo-avatar&photo_url=${encodeURIComponent(currentSrc)}`}
                                        className="btn btn-sm btn-outline-light rounded-pill d-inline-flex align-items-center gap-1"
                                        style={{ minHeight: '44px', whiteSpace: 'nowrap', flexShrink: 0 }}
                                        title="Transform this photo into a Stylised Living Avatar"
                                    >
                                        <span aria-hidden="true">✨</span>
                                        <span>Living Avatar</span>
                                    </a>
                                </div>
                            </div>

                            <div className="d-flex align-items-center flex-wrap gap-1" aria-label="Quick emojis">
                                {QUICK_MEDIA_EMOJIS.map((em) => (
                                    <button
                                        key={em}
                                        type="button"
                                        className="btn btn-sm btn-dark border-secondary rounded-pill"
                                        style={{ minWidth: '44px', minHeight: '44px', fontSize: '1.2rem' }}
                                        aria-label={`Insert ${em}`}
                                        onClick={() => setCommentDraft((prev) => `${prev}${em}`)}
                                    >
                                        {em}
                                    </button>
                                ))}
                            </div>

                            <form onSubmit={handleSubmitMediaComment} className="d-flex gap-2">
                                <input type="hidden" name="token" value={getCsrfToken(bootstrap)} />
                                <input
                                    type="text"
                                    className="form-control rounded-pill px-3 flex-grow-1"
                                    style={{ minHeight: 44 }}
                                    placeholder="Comment on this photo…"
                                    value={commentDraft}
                                    onInput={(e) => setCommentDraft(e.target.value)}
                                    aria-label="Comment on this photo"
                                />
                                <button
                                    type="submit"
                                    className={`${styles.btnBase} ${styles.btnPrimary}`}
                                    disabled={submitting || !commentDraft.trim()}
                                >
                                    {submitting ? 'Sending…' : 'Send'}
                                </button>
                            </form>
                        </div>
                    )}
                </div>
            </div>
        </div>
        </Portal>
    );
}
