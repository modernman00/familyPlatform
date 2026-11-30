{{-- Creative Studio tab strip: shared by the hub, Tree Studio, Heirloom AI, 3D Avatar Studio, Flyers & Posters, Festive Cards, Living Archives Studio, and Family Arcade. $creativeTab = hub|tree|heirloom|avatar|flyers|cards|archives|arcade --}}
@php $creativeTab = $creativeTab ?? 'hub'; @endphp
<nav class="d-flex flex-nowrap gap-2 overflow-x-auto mb-3 mb-md-4 pb-1" aria-label="Creative Studio sections" style="overflow-x:auto;-webkit-overflow-scrolling:touch;scroll-snap-type:x proximity;">
    <a href="/creative-studio" class="btn {{ $creativeTab === 'hub' ? 'btn-dark' : 'btn-outline-secondary' }} fw-bold d-inline-flex align-items-center gap-2" style="white-space:nowrap;flex-shrink:0;min-height:44px;border-radius:12px;" title="Creative Studio — Tree Studio, Heirloom AI, 3D Avatar Studio, Flyers &amp; Posters, and Festive Greeting Cards" @if($creativeTab === 'hub') aria-current="page" @endif>
        <span class="creative-3d-icon-wrap" aria-hidden="true">
            <span class="creative-3d-gem">
                <span class="creative-3d-sheen"></span>
                <svg class="creative-3d-svg" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M12 2.5L14.4 7.8L20.1 8.5L15.8 12.4L17 18.1L12 15.2L7 18.1L8.2 12.4L3.9 8.5L9.6 7.8L12 2.5Z" fill="#fef08a" stroke="#ffffff" stroke-width="1.2" stroke-linejoin="round"/>
                </svg>
            </span>
            <span class="creative-3d-spark creative-3d-spark--1"></span>
            <span class="creative-3d-spark creative-3d-spark--2"></span>
        </span>
        <span>Creative Studio</span>
    </a>
    <a href="/familyStudio" class="btn {{ $creativeTab === 'tree' ? 'btn-primary' : 'btn-outline-primary' }} fw-bold d-inline-flex align-items-center" style="white-space:nowrap;flex-shrink:0;min-height:44px;border-radius:12px;" title="Tree Studio — Build &amp; curate your family lineage, unions and generations" @if($creativeTab === 'tree') aria-current="page" @endif>
        <i class="bi bi-diagram-3-fill me-2"></i>Tree Studio
    </a>
    <a href="/family/living-heirloom" class="btn {{ $creativeTab === 'heirloom' ? 'btn-warning text-dark' : 'btn-outline-warning' }} fw-bold d-inline-flex align-items-center" style="white-space:nowrap;flex-shrink:0;min-height:44px;border-radius:12px;" title="Heirloom AI — Living portraits, age progression &amp; ancestral synthesis" @if($creativeTab === 'heirloom') aria-current="page" @endif>
        <i class="bi bi-person-bounding-box me-2"></i>Heirloom AI
    </a>
    <a href="/member/emoji-studio" class="btn {{ $creativeTab === 'avatar' ? 'btn-warning text-dark' : 'btn-outline-warning' }} fw-bold d-inline-flex align-items-center" style="white-space:nowrap;flex-shrink:0;min-height:44px;border-radius:12px;" title="3D Avatar Studio — Build your living 3D persona, photo-to-avatar styles &amp; bespoke family emojis" @if($creativeTab === 'avatar') aria-current="page" @endif>
        <i class="bi bi-palette-fill me-2"></i>3D Avatar Studio
    </a>
    <a href="/poster-studio" class="btn {{ $creativeTab === 'flyers' ? 'btn-warning text-dark' : 'btn-outline-warning' }} fw-bold d-inline-flex align-items-center" style="white-space:nowrap;flex-shrink:0;min-height:44px;border-radius:12px;" title="Flyer Studio — Design reunion, jubilee &amp; milestone posters" @if($creativeTab === 'flyers') aria-current="page" @endif>
        <i class="bi bi-easel2-fill me-2"></i>Flyers &amp; Posters
    </a>
    <a href="/member/festive-cards" class="btn {{ $creativeTab === 'cards' ? 'btn-danger' : 'btn-outline-danger' }} fw-bold d-inline-flex align-items-center" style="white-space:nowrap;flex-shrink:0;min-height:44px;border-radius:12px;" title="Festive Cards — Send living 3D greeting envelopes for every occasion" @if($creativeTab === 'cards') aria-current="page" @endif>
        <i class="bi bi-envelope-heart-fill me-2"></i>Festive Cards
    </a>
    <a href="/family-studio" class="btn {{ $creativeTab === 'archives' ? 'btn-dark' : 'btn-outline-dark' }} fw-bold d-inline-flex align-items-center" style="white-space:nowrap;flex-shrink:0;min-height:44px;border-radius:12px;" title="Living Archives Studio — 4K Reel Studio &amp; Video Vault" @if($creativeTab === 'archives') aria-current="page" @endif>
        <i class="bi bi-film me-2"></i>Living Archives
    </a>
    <a href="/arcade" class="btn {{ $creativeTab === 'arcade' ? 'btn-danger' : 'btn-outline-danger' }} fw-bold d-inline-flex align-items-center" style="white-space:nowrap;flex-shrink:0;min-height:44px;border-radius:12px;" title="Family Arcade — KinZip, KinGrid, KinWord &amp; KinPulse Daily Puzzles &amp; Leagues" @if($creativeTab === 'arcade') aria-current="page" @endif>
        <i class="bi bi-trophy-fill me-2"></i>Family Arcade
    </a>
</nav>
