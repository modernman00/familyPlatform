@extends ('layouts.profileBase')
@section('title', ($data['fullName'] ?? 'Member') . ' — Personal Profile')
@section('data-page-id', 'seeProfile')
{{-- custom css --}}
@push('styles')
    <link rel="preload" href="/public/css/outfit.css" as="style" onload="this.onload=null;this.rel='stylesheet'">
    <noscript><link rel="stylesheet" href="/public/css/outfit.css"></noscript>
    <link rel="stylesheet" href="/public/css/feed-cards.css?v={{ assetVersion('css/feed-cards.css') }}">
    <link rel="stylesheet" href="/public/css/seeProfile.css?v={{ assetVersion('css/seeProfile.css') }}">
@endpush

@section('content')

    <div class="profile-container">
        @php
            $hasCover = !empty($cover['url']);
            $canEdit = !empty($canEditCover);
            $coverUrl = $cover['url'] ?? '';
            $coverX = isset($cover['x']) ? (int)$cover['x'] : 50;
            $coverY = isset($cover['y']) ? (int)$cover['y'] : 50;
            $targetMemberId = (string)($viewedMemberId ?? ($data['id'] ?? ''));
            $viewerIdForProfile = (string)($_SESSION['auth']['id'] ?? ($_SESSION['id'] ?? ''));
            $ownProfile = !empty($isOwnProfile) || ($viewerIdForProfile !== '' && $viewerIdForProfile === $targetMemberId);
            $canSeeProfileFamCode = ($viewerIdForProfile !== '' && $viewerIdForProfile === $targetMemberId)
                || \App\controller\BaseController::viewerCanSeeFamilyCode((string)($data['primaryFamCode'] ?? ($data['famCode'] ?? '')), $viewerIdForProfile)
                || \App\controller\BaseController::viewerCanSeeFamilyCode((string)($data['maternalFamCode'] ?? ($data['otherFamCode'] ?? '')), $viewerIdForProfile);
            $heroRawPrimary = ltrim((string)($data['primaryFamCode'] ?? ($data['famCode'] ?? '')), '#');
            $heroRawBirth = ltrim((string)($data['maternalFamCode'] ?? ($data['otherFamCode'] ?? '')), '#');
            $heroPrimaryCode = ($viewerIdForProfile === $targetMemberId || \App\controller\BaseController::viewerCanSeeFamilyCode($heroRawPrimary, $viewerIdForProfile)) ? $heroRawPrimary : '';
            $heroBirthCode = ($viewerIdForProfile === $targetMemberId || \App\controller\BaseController::viewerCanSeeFamilyCode($heroRawBirth, $viewerIdForProfile)) ? $heroRawBirth : '';
            $heroHasDualCodes = ($heroPrimaryCode !== '' && $heroBirthCode !== '' && strtoupper($heroBirthCode) !== strtoupper($heroPrimaryCode));
            $heroMarriedCode = $heroHasDualCodes ? $heroPrimaryCode : '';
            $heroEffectiveBirthCode = $heroHasDualCodes ? $heroBirthCode : ($heroPrimaryCode !== '' ? $heroPrimaryCode : $heroBirthCode);
            $relationshipChipLabel = !empty($data['relationship_to_viewer'])
                ? (string)$data['relationship_to_viewer']
                : ($viewerIdForProfile === $targetMemberId ? 'Your profile' : 'Connected kin · family branch');
        @endphp

        <!-- Profile Header Card (Artboards 13 & 14: Cover Banner + Identity Row + 4 Profile Tabs) -->
        <div class="sp-header-card">
            <div class="profile-hero {{ $hasCover ? 'has-cover' : '' }} {{ $canEdit ? 'can-edit-cover' : '' }}" id="seeProfileHero"
                 @if($hasCover) style="background-image: url('{{ $coverUrl }}'); background-position: {{ $coverX }}% {{ $coverY }}%;" @endif>
                <div class="hero-background" id="seeProfileHeroBg"
                     @if($hasCover) style="background-image: url('{{ $coverUrl }}'); background-position: {{ $coverX }}% {{ $coverY }}%;" @endif></div>
                <div class="hero-scrim"></div>

                @if(!$hasCover)
                    <div class="sp-cover-placeholder-label">
                        <i class="bi bi-image"></i>
                        <span>Family cover photo</span>
                    </div>
                @endif

                @if($canEdit)
                    <!-- Hidden file upload input for cover photo -->
                    <input type="file" id="seeCoverInput" accept="image/jpeg,image/png,image/webp,image/heic" hidden onchange="handleSeeProfileCoverUpload(this)">

                    <!-- Controls on top right -->
                    <div class="see-profile-cover-controls" id="seeProfileCoverControls">
                        @if($hasCover)
                            <button type="button" class="btn-see-cover-control" id="seeProfileCoverRepositionBtn" onclick="startSeeProfileCoverAdjust(event)" title="Reposition cover photo">
                                <i class="bi bi-arrows-move me-1"></i> Reposition
                            </button>
                            <button type="button" class="btn-see-cover-control btn-icon-only" id="seeProfileCoverMenuBtn" onclick="toggleSeeProfileCoverMenu(event)" title="Cover options" aria-label="Cover photo options">
                                <i class="bi bi-three-dots-vertical"></i>
                            </button>
                            <div class="see-cover-dropdown d-none" id="seeProfileCoverDropdown" role="menu">
                                <button type="button" role="menuitem" onclick="seeProfileCoverAction('change', event)"><i class="bi bi-image"></i> Change photo</button>
                                <button type="button" role="menuitem" onclick="seeProfileCoverAction('adjust', event)"><i class="bi bi-arrows-move"></i> Reposition</button>
                                <button type="button" role="menuitem" class="is-danger" onclick="seeProfileCoverAction('remove', event)"><i class="bi bi-trash3"></i> Remove</button>
                            </div>
                        @else
                            <button type="button" class="btn-see-cover-control" id="seeProfileCoverAddBtn" onclick="seeProfileCoverAction('change', event)" title="Add cover photo">
                                <i class="bi bi-image me-1"></i> Add Cover Photo
                            </button>
                        @endif
                    </div>

                    <!-- Adjust Mode Bar (Drag or Arrow Keys) -->
                    <div class="see-cover-adjust-bar d-none" id="seeProfileCoverAdjustBar">
                        <span class="see-cover-adjust-hint">
                            <i class="bi bi-arrows-move me-2"></i> Drag to reposition &bull; Arrow keys also move
                        </span>
                        <div class="d-flex align-items-center gap-2">
                            <button type="button" class="btn-cover-pill btn-cover-cancel" id="seeCoverCancelBtn" onclick="endSeeProfileCoverAdjust(false)">Cancel</button>
                            <button type="button" class="btn-cover-pill btn-cover-save" id="seeCoverSaveBtn" onclick="endSeeProfileCoverAdjust(true)">Save</button>
                        </div>
                    </div>
                @endif
            </div>

            <!-- White Identity & Action Strip -->
            <div class="sp-identity-strip">
                <div class="hero-content">
                    <div class="profile-avatar-wrapper position-relative" style="cursor: pointer;" title="Click to enlarge profile photo" role="button" tabindex="0" aria-label="View {{ $data['fullName'] }}'s profile photo in full size">
                        @php
                            $rawProfilePic = (string)($data['profilePics'] ?? 'avatarM.png');
                            $isCustomProfilePic = $rawProfilePic !== '' && !str_contains($rawProfilePic, 'avatarM.png') && !str_contains($rawProfilePic, 'avatarF.png');
                            $seeProfileLivingVideo = trim((string)($data['living_avatar_url'] ?? ''));
                        @endphp
                        @if($seeProfileLivingVideo !== '')
                            <video src="{{ $seeProfileLivingVideo }}"
                                   poster="/resources/images/profile/{{ $data['profilePics'] ?? 'avatarM.png' }}"
                                   id="seeProfileLivingVideo"
                                   class="profile-avatar profile-avatar-interactive"
                                   autoplay
                                   muted
                                   loop
                                   playsinline
                                   webkit-playsinline
                                   preload="auto"
                                   aria-label="{{ $data['fullName'] }} living profile video"
                                   onerror="this.style.display='none'; var i=this.parentNode.querySelector('img.profile-avatar'); if(i) i.style.display='block';"
                                   style="object-fit: cover; background: #0f172a; border: 3px solid #f59e0b;"></video>
                        @endif
                        <img src="/resources/images/profile/{{ $data['profilePics'] ?? 'avatarM.png' }}" 
                             alt="{{ $data['fullName'] }}" 
                             class="profile-avatar profile-avatar-interactive"
                             @if($isCustomProfilePic) data-smart-portrait="1" @endif
                             style="object-position: {{ $isCustomProfilePic ? 'center 35%' : 'center center' }}; transition: object-position 0.25s ease-out; {{ $seeProfileLivingVideo !== '' ? 'display: none;' : '' }}"
                             data-profile-expand="true"
                             data-profile-name="{{ $data['fullName'] }}"
                             data-profile-subtitle="{{ $canSeeProfileFamCode && !empty($data['famCode']) ? ('Family Member • ' . $data['famCode']) : 'Connected Kin' }}"
                             data-can-edit="{{ $ownProfile ? 'true' : 'false' }}"
                             onerror="this.src='/resources/images/profile/avatarM.png'">
                        <div class="avatar-ring d-none"></div>
                        @if($ownProfile)
                            <button type="button"
                                    class="avatar-camera-btn shadow-sm"
                                    id="directAvatarChangeBtn"
                                    title="Change profile photo"
                                    aria-label="Change profile photo"
                                    onclick="triggerDirectAvatarFileSelect(event)">
                                <i class="bi bi-camera-fill" aria-hidden="true"></i>
                            </button>
                            <a href="/member/emoji-studio"
                               class="avatar-emoji-btn shadow-sm"
                               id="avatarStudioShortcut"
                               title="Create your living 3D avatar"
                               aria-label="Create your living 3D avatar"
                               onclick="event.stopPropagation()">
                                <i class="bi bi-stars" aria-hidden="true"></i>
                            </a>
                            <input type="file"
                                   id="directAvatarUploadInput"
                                   name="direct_img"
                                   accept="image/*"
                                   style="display: none;"
                                   onchange="handleDirectAvatarUpload(this)">
                        @endif
                    </div>

                    <div class="profile-main-info flex-grow-1 min-w-0">
                        <div class="d-flex align-items-center flex-wrap gap-2 mb-1">
                            <h1 class="profile-name mb-0">{{ $data['fullName'] }}</h1>
                            <span class="sp-relation-chip">{{ $relationshipChipLabel }}</span>
                            @foreach(($profileArcadeBadges ?? []) as $ab)
                                <a href="/arcade" class="badge rounded-pill text-decoration-none d-inline-flex align-items-center gap-1 px-2 py-1" style="background: linear-gradient(135deg, #78350f 0%, #b45309 100%); color: #ffffff !important; font-size: 0.75rem; font-weight: 700; white-space: nowrap; flex-shrink: 0;" title="Family Arcade Champion">
                                    <i class="bi bi-trophy-fill" style="color: #fde68a;" aria-hidden="true"></i>
                                    <span>{{ $ab['badgeTitle'] }}</span>
                                </a>
                            @endforeach
                        </div>
                        <div class="profile-meta flex-wrap">
                            <div class="meta-item">
                                <i class="bi bi-geo-alt"></i>
                                <span>Lives in {{ $data['country'] ?? 'Not Specified' }}</span>
                            </div>
                            <span class="sp-meta-dot">&middot;</span>
                            <div class="meta-item d-inline-flex align-items-center gap-2 flex-wrap">
                                @if($heroMarriedCode !== '')
                                    <span class="family-code-badge" title="{{ __('profile.married_family_code', 'Married Code') }}">{{ __('profile.married_family_code', 'Married Code') }}: {{ $heroMarriedCode }}</span>
                                @endif
                                @if($heroEffectiveBirthCode !== '')
                                    <span class="family-code-badge" title="{{ __('profile.birth_family_code', 'Birth Code') }}">{{ __('profile.birth_family_code', 'Birth Code') }}: {{ $heroEffectiveBirthCode }}</span>
                                @endif
                                @if($heroMarriedCode === '' && $heroEffectiveBirthCode === '')
                                    <span class="family-code-badge" title="Connected Kin"><i class="bi bi-people me-1"></i>Connected Kin</span>
                                @endif
                            </div>
                            <span class="sp-meta-dot">&middot;</span>
                            <span class="sp-meta-stat">{{ count($relativesWithImgs ?? []) }} immediate family &middot; {{ count($publicPhotos ?? []) }} {{ count($publicPhotos ?? []) === 1 ? 'public photo' : 'public photos' }}</span>
                        </div>
                    </div>

                    <!-- Right-Aligned Action Pills (Artboards 13 & 14) -->
                    <div class="sp-header-actions">
                        @if($ownProfile)
                            <button type="button"
                                    class="sp-action-pill sp-action-pill--primary"
                                    data-bs-toggle="modal"
                                    data-bs-target="#editProfileModal"
                                    title="Edit your personal details, bio and photo">
                                <i class="bi bi-pencil-square" aria-hidden="true"></i>
                                <span>Edit Profile</span>
                            </button>
                            <a href="/kin-whispers" class="sp-action-pill sp-action-pill--outline" title="Open FamChat — Private family messages and voice dedications">
                                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" style="flex-shrink: 0;">
                                    <path d="M12 3C6.48 3 2 6.82 2 11.5C2 13.68 2.98 15.66 4.6 17.16L3.4 21L7.72 19.3C9.07 19.75 10.51 20 12 20C17.52 20 22 16.18 22 11.5C22 6.82 17.52 3 12 3Z" fill="#a31621"/>
                                    <path d="M12 15.4C12 15.4 8.2 13.1 8.2 10.6C8.2 9.4 9.15 8.5 10.25 8.5C10.95 8.5 11.58 8.85 12 9.45C12.42 8.85 13.05 8.5 13.75 8.5C14.85 8.5 15.8 9.4 15.8 10.6C15.8 13.1 12 15.4 12 15.4Z" fill="#ffffff"/>
                                </svg>
                                <span>FamChat</span>
                            </a>
                            <a href="/profilepage/gallery" class="sp-action-pill sp-action-pill--outline" title="Manage your personal photo gallery">
                                <i class="bi bi-images" aria-hidden="true"></i>
                                <span>Photo Gallery</span>
                            </a>
                            <a href="/organogram/{{ urlencode($targetMemberId) }}" class="sp-action-pill sp-action-pill--outline" title="Locate yourself on the interactive family tree">
                                <i class="bi bi-diagram-3" aria-hidden="true"></i>
                                <span>Show in tree</span>
                            </a>
                        @else
                            <a href="/kin-whispers?recipient_id={{ urlencode($targetMemberId) }}" class="sp-action-pill sp-action-pill--primary" title="Send a private FamChat message to {{ $data['fullName'] }}">
                                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" style="flex-shrink: 0;">
                                    <path d="M12 3C6.48 3 2 6.82 2 11.5C2 13.68 2.98 15.66 4.6 17.16L3.4 21L7.72 19.3C9.07 19.75 10.51 20 12 20C17.52 20 22 16.18 22 11.5C22 6.82 17.52 3 12 3Z" fill="currentColor"/>
                                    <path d="M12 15.4C12 15.4 8.2 13.1 8.2 10.6C8.2 9.4 9.15 8.5 10.25 8.5C10.95 8.5 11.58 8.85 12 9.45C12.42 8.85 13.05 8.5 13.75 8.5C14.85 8.5 15.8 9.4 15.8 10.6C15.8 13.1 12 15.4 12 15.4Z" fill="#a31621"/>
                                </svg>
                                <span>FamChat</span>
                            </a>
                            <span class="sp-action-pill sp-action-pill--connected" title="Connected family member">
                                <i class="bi bi-check2"></i>
                                <span>Connected kin</span>
                            </span>
                            <a href="/organogram/{{ urlencode($targetMemberId) }}" class="sp-action-pill sp-action-pill--outline" title="Locate {{ $data['fullName'] }} on the interactive family tree">
                                <i class="bi bi-diagram-3"></i>
                                <span>Show in tree</span>
                            </a>
                        @endif
                    </div>
                </div>

                <!-- 4 Profile Section Tabs (About | Photos | Family | Timeline) -->
                <div class="sp-tabs-bar" role="tablist" aria-label="Profile sections">
                    <a href="#spSectionAbout" class="sp-tab-link active" data-sp-tab="about">About</a>
                    <a href="#spSectionPhotos" class="sp-tab-link" data-sp-tab="photos">Photos ({{ count($publicPhotos ?? []) }})</a>
                    <a href="#spSectionFamily" class="sp-tab-link" data-sp-tab="family">Family ({{ count($relativesWithImgs ?? []) }})</a>
                    <a href="#spSectionTimeline" class="sp-tab-link" data-sp-tab="timeline">Timeline ({{ count($timelinePosts ?? []) }})</a>
                </div>
            </div>
        </div>

        <div class="profile-content">
            <!-- Left Column (Basic info, Family info, Kin-only Contact, Public photo gallery, Timeline) -->
            <div class="left-column">
                <!-- Basic Information Card -->
                <div class="info-card" id="spSectionAbout">
                    <h3>Basic information</h3>
                    <div class="sp-kv-grid">
                        <div class="sp-kv-cell">
                            <div class="detail-label">Gender</div>
                            <div class="detail-value">{{ $data['gender'] ?? 'Not Specified' }}</div>
                        </div>
                        <div class="sp-kv-cell">
                            <div class="detail-label">Date of Birth</div>
                            <div class="detail-value">{{ !empty($data['day']) ? ($data['day'] . ' / ' . ($data['month'] ?? '') . ((($data['show_birth_year'] ?? 'off') === 'on' && !empty($data['year'])) ? ' / ' . $data['year'] : '')) : 'Not Specified' }}</div>
                        </div>
                        <div class="sp-kv-cell">
                            <div class="detail-label">Relationship status</div>
                            <div class="detail-value">{{ $data['maritalStatus'] ?? 'Not Specified' }}</div>
                        </div>
                        <div class="sp-kv-cell">
                            <div class="detail-label">Lives in</div>
                            <div class="detail-value">{{ $data['country'] ?? 'Not Specified' }}</div>
                        </div>
                        <div class="sp-kv-cell">
                            <div class="detail-label">Occupation</div>
                            <div class="detail-value">{{ $data['occupation'] ?? 'Not Specified' }}</div>
                        </div>
                        <div class="sp-kv-cell">
                            <div class="detail-label">Education</div>
                            <div class="detail-value">{{ $data['education'] ?? 'Not Specified' }}</div>
                        </div>
                        <div class="sp-kv-cell sp-kv-cell--full">
                            <div class="detail-label">Interests</div>
                            <div class="detail-value">{{ $data['interests'] ?? 'Not Specified' }}</div>
                        </div>
                    </div>
                </div>

                <!-- Family Information Card -->
                <div class="info-card">
                    <h3>Family information</h3>
                    <div class="sp-kv-grid">
                        <div class="sp-kv-cell">
                            <div class="detail-label">Father</div>
                            <div class="detail-value">{{ !empty($data['father_name']) ? $data['father_name'] : ($data['father']['fullName'] ?? 'Not Provided') }}</div>
                        </div>
                        <div class="sp-kv-cell">
                            <div class="detail-label">Mother</div>
                            <div class="detail-value">{{ !empty($data['mother_name']) ? $data['mother_name'] : ($data['mother']['fullName'] ?? 'Not Provided') }}</div>
                        </div>
                        <div class="sp-kv-cell">
                            <div class="detail-label">Spouse / partner</div>
                            <div class="detail-value">{{ !empty($data['spouse_name']) ? $data['spouse_name'] : ($data['spouse']['fullName'] ?? 'Not Provided') }}</div>
                        </div>
                        @if($heroMarriedCode !== '')
                            <div class="sp-kv-cell">
                                <div class="detail-label">{{ __('profile.married_family_code', 'Married Code') }}</div>
                                <div class="detail-value"><span class="sp-code-pill">{{ $heroMarriedCode }}</span></div>
                            </div>
                        @endif
                        @if($heroEffectiveBirthCode !== '')
                            <div class="sp-kv-cell">
                                <div class="detail-label">{{ __('profile.birth_family_code', 'Birth Code') }}</div>
                                <div class="detail-value"><span class="sp-code-pill">{{ $heroEffectiveBirthCode }}</span></div>
                            </div>
                        @endif
                    </div>
                </div>

                <!-- Contact Card (Artboards 13 & 14: Marked as kin-only) -->
                <div class="info-card">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                        <h3 class="mb-0">Contact</h3>
                        <span class="sp-kin-lock-badge">
                            <i class="bi bi-lock"></i>
                            <span>Only connected kin can see this</span>
                        </span>
                    </div>
                    <div class="sp-contact-grid">
                        <div class="sp-contact-box">
                            <div class="sp-contact-icon"><i class="bi bi-telephone"></i></div>
                            <div class="min-w-0">
                                <div class="sp-contact-label">Mobile</div>
                                <div class="sp-contact-val text-truncate">{{ $data['mobile'] ?? 'Not Provided' }}</div>
                            </div>
                        </div>
                        <div class="sp-contact-box">
                            <div class="sp-contact-icon"><i class="bi bi-envelope"></i></div>
                            <div class="min-w-0">
                                <div class="sp-contact-label">Email</div>
                                <div class="sp-contact-val text-truncate" title="{{ $data['email'] ?? 'Not Provided' }}">{{ $data['email'] ?? 'Not Provided' }}</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Public Photo Gallery Card -->
                <div class="info-card" id="spSectionPhotos">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                        <h3 class="mb-0">Public photo gallery</h3>
                        <span class="sp-gallery-count-link">{{ count($publicPhotos ?? []) }} {{ count($publicPhotos ?? []) === 1 ? 'photo' : 'photos' }}</span>
                    </div>

                    @if(!empty($publicPhotos))
                        <div class="public-gallery-grid">
                            @foreach ($publicPhotos as $idx => $photo)
                                <div class="public-gallery-item" onclick="openSeeProfileLightbox({{ $idx }})">
                                    <img 
                                        src="/resources/images/post/{{ rawurlencode($photo['img']) }}" 
                                        alt="{{ $photo['caption'] ?? $photo['img'] }}" 
                                        class="public-gallery-img"
                                        loading="lazy"
                                        onerror="this.closest('.public-gallery-item').style.display='none';"
                                    >
                                    <div class="public-gallery-meta">
                                        <p class="public-gallery-caption" title="{{ $photo['caption'] ?? 'Shared memory' }}">
                                            {{ !empty($photo['caption']) ? $photo['caption'] : 'Shared memory' }}
                                        </p>
                                        @if(!empty($photo['created_at']))
                                            <span class="public-gallery-date">
                                                {{ date('j M Y', strtotime($photo['created_at'])) }}
                                            </span>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="sp-empty-gallery-placeholder">
                            <i class="bi bi-images"></i>
                            <span>No public gallery photos shared yet.</span>
                        </div>
                    @endif
                </div>

                <!-- Then & Now Timeline Section -->
                <div id="spSectionTimeline">
                    @includeIf('member.includes.thenNowTimeline', ['memberId' => $targetMemberId, 'memberName' => (string)($data['fullName'] ?? ''), 'tnSuffix' => 'seen'])

                    <div class="info-card mt-3" id="spTimelinePostsCard">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                            <h3 class="mb-0">Timeline posts</h3>
                            <span class="sp-gallery-count-link">{{ count($timelinePosts ?? []) }} {{ count($timelinePosts ?? []) === 1 ? 'post' : 'posts' }}</span>
                        </div>

                        <div id="sp-timeline-island-root" x-ignore>
                        @if(!empty($timelinePosts))
                            <div class="sp-timeline-feed">
                                @foreach($timelinePosts as $tPost)
                                    @php
                                        $tPostNo = (int)($tPost['post_no'] ?? 0);
                                        $tWillRenderPreview = \App\services\ProfileTimelinePostPresenter::shouldRenderLinkPreview($tPost);
                                        $tStageMeta = \App\services\ProfileTimelinePostPresenter::resolveStageMeta($tPost);
                                        $tCleanCaption = \App\services\ProfileTimelinePostPresenter::getCleanCaption($tPost, $tWillRenderPreview);
                                        $tArEmoji = isset($tPost['ar_emoji']) && is_string($tPost['ar_emoji']) ? $tPost['ar_emoji'] : null;
                                        $tRichHtml = \App\services\ProfileTimelinePostPresenter::renderRichPostHtml($tCleanCaption, $tArEmoji, $tStageMeta !== null);
                                        $tDate = (string)($tPost['date_created'] ?? '');
                                        $tImages = is_array($tPost['images'] ?? null) ? $tPost['images'] : [];
                                        $tImageCount = count($tImages);
                                        $tReactionsCount = (int)($tPost['reactions_count'] ?? (is_array($tPost['reactions'] ?? null) ? count($tPost['reactions']) : 0));
                                        $tCommentsCount = (int)($tPost['comments_count'] ?? 0);
                                        $tAuthorAvatar = '/resources/images/profile/' . ($data['profilePics'] ?? 'avatarM.png');
                                        $tLinkPreview = ($tWillRenderPreview && is_array($tPost['link_preview'] ?? null)) ? $tPost['link_preview'] : null;
                                    @endphp
                                    <div class="sp-timeline-item" data-timeline-post-no="{{ $tPostNo }}">
                                        <span class="sp-timeline-node" aria-hidden="true"></span>
                                        <article class="sp-timeline-card">
                                            <div class="sp-timeline-header">
                                                <div class="sp-timeline-author">
                                                    <img src="{{ $tAuthorAvatar }}"
                                                         alt="{{ $data['fullName'] ?? 'Member' }}"
                                                         class="sp-timeline-avatar"
                                                         onerror="this.src='/resources/images/profile/avatarM.png'">
                                                    <div class="min-w-0">
                                                        <div class="sp-timeline-author-name text-truncate">{{ $data['fullName'] ?? 'Member' }}</div>
                                                    </div>
                                                </div>
                                                @if($tDate !== '')
                                                    <span class="sp-timeline-date-pill">
                                                        <i class="bi bi-calendar3" aria-hidden="true"></i>
                                                        <span>{{ date('j M Y', strtotime($tDate)) }}</span>
                                                    </span>
                                                @endif
                                            </div>

                                            @if($tRichHtml !== '')
                                                @if($tImageCount === 0 && $tStageMeta !== null)
                                                    @php
                                                        $tStageLen = mb_strlen($tCleanCaption);
                                                        $tStageBodyCls = $tStageLen <= 120 ? 'fp-text-stage__body--hero' : ($tStageLen <= 260 ? 'fp-text-stage__body--prose' : 'fp-text-stage__body--extended');
                                                    @endphp
                                                    <div class="post-content mb-3">
                                                        <div class="fp-text-stage fp-text-stage--{{ $tStageMeta['slug'] }}{{ $tStageMeta['category'] === 'scenic' ? ' fp-text-stage--scenic' : '' }}" data-testid="feed-text-stage-card">
                                                            <div class="fp-text-stage__orb fp-text-stage__orb--a" aria-hidden="true"></div>
                                                            <div class="fp-text-stage__orb fp-text-stage__orb--b" aria-hidden="true"></div>
                                                            @if($tStageMeta['category'] === 'scenic')
                                                                <div class="fp-text-stage__bokeh" aria-hidden="true"></div>
                                                            @else
                                                                <div class="fp-text-stage__grid" aria-hidden="true"></div>
                                                            @endif
                                                            @if(!empty($tStageMeta['badge']))
                                                                <div class="fp-text-stage__header">
                                                                    <span class="fp-stage-badge"><span>{{ $tStageMeta['badge'] }}</span></span>
                                                                </div>
                                                            @endif
                                                            <div class="fp-text-stage__body {{ $tStageBodyCls }}">{!! $tRichHtml !!}</div>
                                                        </div>
                                                    </div>
                                                @else
                                                    <div class="sp-timeline-body">{!! $tRichHtml !!}</div>
                                                @endif
                                            @endif

                                            @if($tLinkPreview !== null)
                                                @php
                                                    $lpUrlRaw = (string)($tLinkPreview['url'] ?? '');
                                                    $lpOrigRaw = (string)($tLinkPreview['original_url'] ?? '');
                                                    $lpHref = (str_contains($lpUrlRaw, '/login') && $lpOrigRaw !== '') ? $lpOrigRaw : ($lpUrlRaw !== '' ? $lpUrlRaw : ($lpOrigRaw !== '' ? $lpOrigRaw : '#'));
                                                    $lpImg = trim(str_replace('&amp;', '&', (string)($tLinkPreview['image'] ?? '')));
                                                    $lpTitle = (string)($tLinkPreview['title'] ?? $lpHref);
                                                    $lpDesc = (string)($tLinkPreview['description'] ?? '');
                                                    $lpSite = (string)($tLinkPreview['site_name'] ?? ($tLinkPreview['domain'] ?? 'Web Link'));
                                                    $lpDomain = (string)($tLinkPreview['domain'] ?? $lpSite);
                                                    $lpCta = (string)($tLinkPreview['cta_label'] ?? 'Open Link →');
                                                    $lpIcon = \App\services\ProfileTimelinePostPresenter::resolvePlatformIconClass($tLinkPreview);
                                                @endphp
                                                <div class="link-preview-container mb-3" data-render-mode="{{ $tLinkPreview['render_mode'] ?? 'external_card' }}">
                                                    <a href="{{ $lpHref }}" target="_blank" rel="noopener noreferrer" class="link-preview-card text-decoration-none rounded-3 overflow-hidden shadow-sm">
                                                        @if($lpImg !== '')
                                                            <div class="link-preview-card__media">
                                                                <img src="{{ $lpImg }}" alt="{{ $lpTitle }}" class="w-100 h-100 object-fit-cover" loading="lazy" referrerpolicy="no-referrer">
                                                                <span class="link-preview-card__platform-pill">{{ $lpSite }}</span>
                                                            </div>
                                                        @endif
                                                        <div class="p-3 link-preview-card__body">
                                                            <div class="d-flex justify-content-between align-items-center mb-1 link-preview-card__eyebrow">
                                                                <small class="text-uppercase fw-semibold">{{ $lpDomain }}</small>
                                                                <small class="fw-medium link-preview-card__type">
                                                                    <i class="bi bi-lightning-charge-fill me-1" aria-hidden="true"></i> Rich Preview
                                                                </small>
                                                            </div>
                                                            <div class="d-flex align-items-start gap-3">
                                                                @if($lpImg === '')
                                                                    <div class="link-preview-card__icon-tile" aria-hidden="true">
                                                                        <i class="bi {{ $lpIcon }}"></i>
                                                                    </div>
                                                                @endif
                                                                <div class="min-w-0 flex-grow-1">
                                                                    <h4 class="h6 fw-bold mb-1 link-preview-card__title">{{ $lpTitle }}</h4>
                                                                    @if($lpDesc !== '')
                                                                        <p class="small mb-2 link-preview-card__desc">{{ $lpDesc }}</p>
                                                                    @endif
                                                                </div>
                                                            </div>
                                                            <div class="pt-2 d-flex justify-content-between align-items-center link-preview-card__footer">
                                                                <span class="small text-truncate link-preview-card__url" style="max-width: 58%;">{{ $lpSite }}</span>
                                                                <span class="badge rounded-pill px-3 py-1 link-preview-card__cta d-inline-flex align-items-center">{{ $lpCta }}</span>
                                                            </div>
                                                        </div>
                                                    </a>
                                                </div>
                                            @endif

                                            @if($tImageCount > 0)
                                                <div class="sp-timeline-media-grid {{ $tImageCount === 1 ? 'is-single' : '' }}">
                                                    @foreach(array_slice($tImages, 0, 3) as $tImgIdx => $tImg)
                                                        @php
                                                            $imgStr = (string)$tImg;
                                                            $imgSrc = (str_starts_with($imgStr, '/') || str_starts_with($imgStr, 'http'))
                                                                ? $imgStr
                                                                : '/resources/images/post/' . rawurlencode($imgStr);
                                                        @endphp
                                                        <a href="/profilePage?post_no={{ $tPostNo }}#post{{ $tPostNo }}"
                                                           class="sp-timeline-media-thumb"
                                                           title="Open post photo in Home Feed">
                                                            <img src="{{ $imgSrc }}"
                                                                 alt="Timeline post photo"
                                                                 loading="lazy">
                                                            @if($tImgIdx === 2 && $tImageCount > 3)
                                                                <span class="sp-timeline-media-more">+{{ $tImageCount - 3 }}</span>
                                                            @endif
                                                        </a>
                                                    @endforeach
                                                </div>
                                            @endif

                                            <div class="sp-timeline-footer">
                                                <div class="sp-timeline-stats">
                                                    <span class="sp-timeline-stat-pill">
                                                        <i class="bi bi-heart-fill text-danger" aria-hidden="true"></i>
                                                        <span>{{ $tReactionsCount }}</span>
                                                    </span>
                                                    <span class="sp-timeline-stat-pill">
                                                        <i class="bi bi-chat-dots-fill text-primary" aria-hidden="true"></i>
                                                        <span>{{ $tCommentsCount }}</span>
                                                    </span>
                                                </div>
                                                @if($tPostNo > 0)
                                                    <a href="/profilePage?post_no={{ $tPostNo }}#post{{ $tPostNo }}"
                                                       class="sp-timeline-view-btn"
                                                       data-spin="true">
                                                        <span>View in Feed</span>
                                                        <i class="bi bi-arrow-right-short" aria-hidden="true"></i>
                                                    </a>
                                                @endif
                                            </div>
                                        </article>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div class="sp-empty-gallery-placeholder">
                                <i class="bi bi-chat-square-text"></i>
                                <span>No timeline posts shared yet.</span>
                                @if($ownProfile)
                                    <a href="/profilePage" class="btn btn-sm btn-primary rounded-pill px-3 ms-2" style="min-height: 44px; display: inline-flex; align-items: center;">
                                        Share a Moment
                                    </a>
                                @endif
                            </div>
                        @endif
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Column (How you're related + Immediate family + Coming up) -->
            <div class="right-column">
                @if($ownProfile)
                    <div class="sp-kinship-path-card">
                        <div class="sp-kinship-eyebrow">PERSONAL PROFILE</div>
                        <div class="d-flex flex-column gap-2 mt-2">
                            <a href="/profilePage" class="btn btn-light btn-sm fw-bold rounded-pill d-inline-flex align-items-center justify-content-center gap-2" style="min-height: 44px;">
                                <i class="bi bi-house-heart-fill text-danger" aria-hidden="true"></i>
                                <span>Back to Home Feed</span>
                            </a>
                            <a href="/profilepage/gallery" class="btn btn-outline-light btn-sm fw-semibold rounded-pill d-inline-flex align-items-center justify-content-center gap-2" style="min-height: 44px;">
                                <i class="bi bi-images" aria-hidden="true"></i>
                                <span>Manage Photo Gallery</span>
                            </a>
                            <a href="/accountSetting" class="btn btn-outline-light btn-sm fw-semibold rounded-pill d-inline-flex align-items-center justify-content-center gap-2" style="min-height: 44px;">
                                <i class="bi bi-gear-fill" aria-hidden="true"></i>
                                <span>Account Settings</span>
                            </a>
                        </div>
                    </div>
                @else
                    <!-- Deep Burgundy "How you're related" Path Card (Artboards 13 & 14) -->
                    <div class="sp-kinship-path-card">
                    <div class="sp-kinship-eyebrow">HOW YOU'RE RELATED</div>
                    @php
                        $viewerDisplayName = trim((string)($_SESSION['fullName'] ?? ($_SESSION['firstName'] ?? 'You')));
                        $viewerInitials = strtoupper(substr($viewerDisplayName, 0, 1)) ?: 'Y';
                        $targetInitials = strtoupper(substr((string)($data['firstName'] ?? ($data['fullName'] ?? 'K')), 0, 1)) ?: 'K';
                        $bridgeParentName = !empty($data['father_name'])
                            ? (string)$data['father_name']
                            : (!empty($data['mother_name']) ? (string)$data['mother_name'] : 'Shared family branch');
                        $bridgeInitials = strtoupper(substr($bridgeParentName, 0, 1)) ?: 'F';
                    @endphp
                    <div class="sp-kinship-steps">
                        <div class="sp-kinship-step">
                            <div class="sp-kinship-node">{{ $viewerInitials }}</div>
                            <div class="min-w-0">
                                <div class="sp-kinship-name text-truncate">You ({{ $viewerDisplayName }})</div>
                            </div>
                        </div>
                        <div class="sp-kinship-connector"></div>
                        <div class="sp-kinship-step">
                            <div class="sp-kinship-node">{{ $bridgeInitials }}</div>
                            <div class="min-w-0">
                                <div class="sp-kinship-name text-truncate">{{ $bridgeParentName }}</div>
                                <div class="sp-kinship-sub">Family branch connection</div>
                            </div>
                        </div>
                        <div class="sp-kinship-connector"></div>
                        <div class="sp-kinship-step">
                            <div class="sp-kinship-node sp-kinship-node--active">{{ $targetInitials }}</div>
                            <div class="min-w-0">
                                <div class="sp-kinship-name text-truncate">{{ $data['fullName'] }}</div>
                                <div class="sp-kinship-sub sp-kinship-sub--highlight">{{ $relationshipChipLabel }}</div>
                            </div>
                        </div>
                    </div>
                    </div>
                @endif

                <!-- Immediate Family Card -->
                <div class="info-card" id="spSectionFamily">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h3 class="mb-0">Immediate family <span class="sp-muted-count">&middot; {{ count($relativesWithImgs ?? []) }}</span></h3>
                        <a href="/organogram/{{ urlencode($targetMemberId) }}" class="sp-card-action-link">Full tree</a>
                    </div>
                    @if(!empty($relativesWithImgs))
                        <div class="sp-family-list">
                            @foreach ($relativesWithImgs as $relative)
                                @if(!empty($relative['isLinked']) && !empty($relative['id']))
                                    <a href="/allMembers/seeProfile/{{ $relative['id'] }}" class="family-member-link sp-family-row text-decoration-none" title="View {{ $relative['fullName'] }}'s profile">
                                        <img src="{{ $relative['img'] }}" alt="{{ $relative['fullName'] }}" class="sp-family-avatar" onerror="this.src='/resources/images/profile/avatarM.png'">
                                        <div class="flex-grow-1 min-w-0">
                                            <div class="sp-family-name text-truncate" title="{{ $relative['fullName'] }}">{{ $relative['fullName'] }}</div>
                                            <div class="sp-family-rel">{{ $relative['relationship'] }}</div>
                                        </div>
                                        <i class="bi bi-chevron-right sp-family-chevron"></i>
                                    </a>
                                @else
                                    <div class="sp-family-row unlinked-member" title="{{ $relative['fullName'] }} (Not yet on FamilyPlatform)">
                                        <img src="{{ $relative['img'] }}" alt="{{ $relative['fullName'] }}" class="sp-family-avatar" onerror="this.src='/resources/images/profile/avatarM.png'">
                                        <div class="flex-grow-1 min-w-0">
                                            <div class="sp-family-name text-truncate" title="{{ $relative['fullName'] }}">{{ $relative['fullName'] }}</div>
                                            <div class="sp-family-rel">{{ $relative['relationship'] }}</div>
                                        </div>
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    @else
                        <p class="text-muted small mb-0 py-2">No immediate family members listed yet.</p>
                    @endif
                </div>

                <!-- Coming Up Card (Artboard 13) -->
                <div class="info-card">
                    <h3 class="mb-3">Coming up</h3>
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <div class="sp-date-badge">
                            <span class="sp-date-day">{{ !empty($data['day']) ? $data['day'] : '🎉' }}</span>
                            <span class="sp-date-mon">{{ !empty($data['month']) ? strtoupper(substr((string)$data['month'], 0, 3)) : 'CEL' }}</span>
                        </div>
                        <div class="min-w-0">
                            <div class="fw-bold sp-birthday-title">{{ $data['firstName'] ?? $data['fullName'] }}'s birthday</div>
                            <div class="text-muted small">Celebrate with a custom family keepsake</div>
                        </div>
                    </div>
                    <a href="/poster-studio?app=familyplatform" class="sp-poster-cta-btn">
                        <i class="bi bi-stars"></i>
                        <span>Create a birthday poster</span>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Lightbox for seeProfile Public Photos -->
    <div id="seeProfileLightbox" class="see-profile-lightbox" onclick="closeSeeProfileLightbox(event)">
        <span class="see-profile-lightbox-close" onclick="closeSeeProfileLightbox()">&times;</span>
        <img class="see-profile-lightbox-content" id="seeProfileLightboxImg" alt="Enlarged Photo">
        <div id="seeProfileLightboxCaption" class="see-profile-lightbox-caption"></div>
    </div>

    @php
        $seeProfileBootstrapJson = json_encode([
            'publicPhotos' => array_values($publicPhotos ?? []),
            'memberId' => (string)($viewedMemberId ?? ($data['id'] ?? '')),
            'memberName' => (string)($data['fullName'] ?? 'Family Member'),
            'memberAvatar' => '/resources/images/profile/' . ($data['profilePics'] ?? 'avatarM.png'),
            'userId' => $viewerIdForProfile,
            'famCode' => (string)($_SESSION['famCode'] ?? ''),
            'csrfToken' => (string)($_SESSION['token'] ?? ''),
            'canEditCover' => !empty($canEditCover),
            'isOwnProfile' => !empty($ownProfile),
            'timelinePosts' => array_values($timelinePosts ?? []),
            'timelineHasMore' => !empty($timelineHasMore),
            'timelineNextCursor' => $timelineNextCursor ?? null,
        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?: '{}';
    @endphp
    <script type="application/json" id="see-profile-bootstrap">{!! $seeProfileBootstrapJson !!}</script>
    @push('pre_alpine_scripts')
        <script type="module" src="/public/js/profile-app.js?v={{ assetVersion('js/profile-app.js') }}" nonce="{{ csp_nonce($nonce ?? null) }}"></script>
    @endpush

    @includeIf('member.modals.thenNowComparisonModal')

@endsection