@extends('layouts.profileBase')
@section('title', $celebrationTitle ?? 'Celebratory Card')
@section('data-page-id', 'celebrationCard')

@section('content')
<div class="container py-4" style="max-width: 920px;">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
        <div>
            <span class="badge rounded-pill px-3 py-2 fw-bold mb-2" style="background: #a31621; color: #ffffff;">
                <i class="bi bi-stars me-1"></i> Animated Celebration Card
            </span>
            <h1 class="h3 fw-bold mb-1">{{ $celebrationTitle }}</h1>
            <p class="text-muted small mb-0">
                Released on {{ $celebrationDate }} &middot; Wishing you joy, warmth, and cherished memories with your family.
            </p>
        </div>
        <a href="/profilePage" class="btn btn-outline-secondary rounded-3 fw-semibold" style="min-height: 44px; display: inline-flex; align-items: center;">
            <i class="bi bi-arrow-left me-1"></i> Back to Feed
        </a>
    </div>

    <!-- Remotion-Style Interactive 60fps Celebratory Stage -->
    <div class="card border-0 shadow-lg rounded-4 overflow-hidden mb-4" style="background: #0f172a;">
        <div class="position-relative" style="aspect-ratio: 16 / 9; min-height: 280px; background: radial-gradient(circle at 30% 25%, #8a1019 0%, #2a0a0d 55%, #0f172a 100%);">
            <canvas id="remotionCelebrationCanvas" class="w-100 h-100 d-block" aria-label="Animated celebratory birthday card"></canvas>
        </div>
        <div class="px-3 py-2 d-flex align-items-center justify-content-between flex-wrap gap-2" style="background: #0b1120; border-top: 1px solid rgba(255, 255, 255, 0.08);">
            <button type="button" id="replayRemotionBtn" class="btn btn-light btn-sm fw-bold rounded-pill px-3" style="min-height: 44px; min-width: 44px;">
                <i class="bi bi-play-fill me-1"></i> Replay Celebration
            </button>
            <span class="text-white-50 small fw-semibold">
                <i class="bi bi-film me-1"></i> FamilyPlatform Celebration Studio
            </span>
        </div>
    </div>

    <!-- Signed PartyPlatform Card Showcase -->
    <div class="card border shadow-sm rounded-4 p-4 mb-4">
        <div class="d-flex align-items-start justify-content-between flex-wrap gap-3">
            <div class="d-flex align-items-start gap-3">
                <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 52px; height: 52px; background: rgba(163, 22, 33, 0.12); color: #a31621;">
                    <i class="bi bi-envelope-paper-heart-fill fs-4"></i>
                </div>
                <div>
                    <h2 class="h5 fw-bold mb-1">Signed Card from PartyPlatform</h2>
                    @if(!empty($signedCardUrl))
                        <p class="text-muted small mb-0">
                            Your relatives have signed a group celebratory card on PartyPlatform. Open it below to read every personal message and signature.
                        </p>
                    @else
                        <p class="text-muted small mb-0">
                            No external PartyPlatform group card has been linked for this milestone yet — share your warm wishes directly on the family feed!
                        </p>
                    @endif
                </div>
            </div>

            @if(!empty($signedCardUrl))
                <a href="{{ $signedCardUrl }}"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="btn btn-danger fw-bold rounded-3 px-4"
                   style="min-height: 44px; display: inline-flex; align-items: center; background: #a31621; border-color: #a31621; color: #ffffff; white-space: nowrap;">
                    <i class="bi bi-box-arrow-up-right me-2"></i> Open Signed Card
                </a>
            @endif
        </div>
    </div>

    <!-- PartyPlatform Goodwill Videos Showcase -->
    <div class="card border shadow-sm rounded-4 p-4 mb-4">
        <div class="d-flex align-items-start justify-content-between flex-wrap gap-3">
            <div class="d-flex align-items-start gap-3">
                <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 52px; height: 52px; background: rgba(124, 58, 237, 0.12); color: #6d28d9;">
                    <i class="bi bi-camera-video-fill fs-4"></i>
                </div>
                <div>
                    <h2 class="h5 fw-bold mb-1">Goodwill Videos from PartyPlatform</h2>
                    @if(!empty($goodwillVideoUrl))
                        <p class="text-muted small mb-0">
                            Family and friends have recorded goodwill video messages on PartyPlatform. Watch the video tributes or add your own below.
                        </p>
                    @else
                        <p class="text-muted small mb-0">
                            No PartyPlatform goodwill video link has been created for this milestone yet.
                        </p>
                    @endif
                </div>
            </div>

            @if(!empty($goodwillVideoUrl))
                <a href="{{ $goodwillVideoUrl }}"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="btn fw-bold rounded-3 px-4"
                   style="min-height: 44px; display: inline-flex; align-items: center; background: #6d28d9; border-color: #6d28d9; color: #ffffff; white-space: nowrap;">
                    <i class="bi bi-play-circle-fill me-2"></i> Open Goodwill Videos
                </a>
            @endif
        </div>
    </div>
</div>

<script nonce="{{ csp_nonce($nonce ?? null) }}">
(function() {
    const canvas = document.getElementById('remotionCelebrationCanvas');
    if (!canvas) return;
    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    const title = @json($celebrationTitle);
    const type = @json($celebrationType);
    const avatarSrc = @json($avatarUrl);
    const headline = type === 'birthday' ? 'Happy Birthday!' : (type === 'anniversary' ? 'Happy Anniversary!' : 'Happy Celebration!');

    const avatarImg = new Image();
    let avatarReady = false;
    avatarImg.onload = () => { avatarReady = true; };
    avatarImg.src = avatarSrc;

    const particles = Array.from({ length: 65 }, (_, i) => ({
        x: Math.random(),
        y: Math.random(),
        vx: (Math.random() - 0.5) * 0.0018,
        vy: 0.0012 + Math.random() * 0.0025,
        size: 4 + (i % 5) * 2,
        rot: Math.random() * Math.PI * 2,
        vrot: (Math.random() - 0.5) * 0.08,
        color: ['#fbbf24', '#f43f5e', '#fde68a', '#38bdf8', '#a78bfa'][i % 5]
    }));

    let startTs = performance.now();
    const prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function resize() {
        const rect = canvas.getBoundingClientRect();
        const dpr = Math.min(window.devicePixelRatio || 1, 2);
        canvas.width = Math.max(320, Math.floor(rect.width * dpr));
        canvas.height = Math.max(200, Math.floor(rect.height * dpr));
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    }
    resize();
    window.addEventListener('resize', resize);

    function draw(now) {
        const rect = canvas.getBoundingClientRect();
        const w = rect.width || 640;
        const h = rect.height || 360;
        const t = Math.min(1, (now - startTs) / 1400);
        const ease = 1 - Math.pow(1 - t, 3);

        const grad = ctx.createRadialGradient(w * 0.3, h * 0.25, 20, w * 0.5, h * 0.5, w * 0.8);
        grad.addColorStop(0, '#9f1239');
        grad.addColorStop(0.55, '#3b0712');
        grad.addColorStop(1, '#0f172a');
        ctx.fillStyle = grad;
        ctx.fillRect(0, 0, w, h);

        // Confetti layer
        particles.forEach((p) => {
            if (!prefersReduced) {
                p.x = (p.x + p.vx + 1) % 1;
                p.y = (p.y + p.vy) % 1;
                p.rot += p.vrot;
            }
            ctx.save();
            ctx.translate(p.x * w, p.y * h);
            ctx.rotate(p.rot);
            ctx.fillStyle = p.color;
            ctx.globalAlpha = 0.85;
            ctx.fillRect(-p.size / 2, -p.size / 4, p.size, p.size / 2);
            ctx.restore();
        });

        // Celebrant Portrait Medallion
        const cx = w / 2;
        const cy = h * 0.38;
        const radius = Math.min(w, h) * 0.16 * (0.7 + 0.3 * ease);
        ctx.save();
        ctx.beginPath();
        ctx.arc(cx, cy, radius + 5, 0, Math.PI * 2);
        ctx.fillStyle = '#fbbf24';
        ctx.fill();
        ctx.beginPath();
        ctx.arc(cx, cy, radius, 0, Math.PI * 2);
        ctx.clip();
        if (avatarReady) {
            ctx.drawImage(avatarImg, cx - radius, cy - radius, radius * 2, radius * 2);
        } else {
            ctx.fillStyle = '#1e293b';
            ctx.fillRect(cx - radius, cy - radius, radius * 2, radius * 2);
        }
        ctx.restore();

        // Typography
        ctx.textAlign = 'center';
        ctx.fillStyle = '#fde68a';
        ctx.font = `800 ${Math.max(20, Math.floor(w * 0.045))}px system-ui, -apple-system, sans-serif`;
        ctx.fillText(headline, cx, cy + radius + 38);

        ctx.fillStyle = '#ffffff';
        ctx.font = `700 ${Math.max(15, Math.floor(w * 0.028))}px system-ui, -apple-system, sans-serif`;
        ctx.fillText(title, cx, cy + radius + 68);

        requestAnimationFrame(draw);
    }

    requestAnimationFrame(draw);

    document.getElementById('replayRemotionBtn')?.addEventListener('click', () => {
        startTs = performance.now();
    });
})();
</script>
@endsection
