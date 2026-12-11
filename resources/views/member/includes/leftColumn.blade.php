<div class="profile-column">

    <!-- Profile Overview Card -->
    <div class="card profile-card text-center border-0 shadow-sm" style="border-radius: 20px; overflow: hidden; background-color: var(--card-bg); color: var(--text-color);">
        <div class="card-header position-relative p-0 border-0">
            <!-- Modern Brand Radial Mesh Cover -->
            <!-- Member cover photo (falls back to the brand gradient). Nothing sits on top of the photo:
                 tapping the cover opens a small edit menu; the focal point is adjustable. -->
            @php $hasCover = !empty($cover['url']); @endphp
            <!-- Kept outside the band so its programmatic click can't bubble back into openCoverMenu -->
            <input type="file" id="coverPhotoInput" accept="image/jpeg,image/png,image/webp,image/heic" hidden onchange="handleProfileCoverUpload(this)">
            <div class="cover-photo {{ $hasCover ? 'has-cover' : '' }}"
                id="profileCoverPhoto"
                role="button" tabindex="0"
                aria-label="{{ $hasCover ? 'Edit cover photo' : 'Add cover photo' }}"
                aria-haspopup="menu"
                onclick="openCoverMenu(event)"
                onkeydown="if (event.key === 'Enter' || event.key === ' ') { openCoverMenu(event); }"
                @if($hasCover) style="background-image: url('{{ optimiseLocalImageUrl((string) $cover['url'], 960) }}'); background-position: {{ (int) $cover['x'] }}% {{ (int) $cover['y'] }}%;" @endif>
                <!-- Only shown on the empty gradient (never over a photo) so members can discover the feature -->
                <span class="cover-photo__add {{ $hasCover ? 'd-none' : '' }}" id="coverPhotoAddHint" aria-hidden="true">
                    <i class="bi bi-image"></i> Add cover photo
                </span>

                <!-- Tap menu (appears on demand, closes on outside tap / Escape) -->
                <div class="cover-photo__menu d-none" id="coverPhotoMenu" role="menu" aria-label="Cover photo options">
                    <button type="button" role="menuitem" onclick="coverMenuAction('change', event)"><i class="bi bi-image"></i> Change photo</button>
                    <button type="button" role="menuitem" onclick="coverMenuAction('adjust', event)"><i class="bi bi-arrows-move"></i> Reposition</button>
                    <button type="button" role="menuitem" class="is-danger" onclick="coverMenuAction('remove', event)"><i class="bi bi-trash3"></i> Remove</button>
                </div>

                <!-- Reposition mode (drag or arrow keys) — only visible while adjusting -->
                <div class="cover-photo__adjust-bar d-none" id="coverAdjustBar">
                    <span class="cover-photo__adjust-hint"><i class="bi bi-arrows-move"></i> Drag to reposition</span>
                    <button type="button" class="cover-photo__btn" id="coverAdjustCancelBtn" onclick="endCoverAdjust(false)">Cancel</button>
                    <button type="button" class="cover-photo__btn cover-photo__btn--primary" id="coverAdjustSaveBtn" onclick="endCoverAdjust(true)">Save</button>
                </div>
            </div>
            @php
                $leftPrimaryCode = ltrim((string)($primaryFamCode ?? ($data['primaryFamCode'] ?? ($data['famCode'] ?? ''))), '#');
                $leftBirthCode = ltrim((string)($maternalFamCode ?? ($data['maternalFamCode'] ?? ($data['otherFamCode'] ?? ''))), '#');
                $leftHasDualCodes = (!empty($hasMaternalCode) || !empty($data['hasMaternalCode']) || ($leftBirthCode !== '' && strtoupper($leftBirthCode) !== strtoupper($leftPrimaryCode)));
                // When the user holds two distinct codes (primary + birth), primary is their Married Code and secondary is their Birth Code.
                // When the user only holds one code (no separate birth/married split), their single code is their Birth Code and Married Code is hidden.
                $leftMarriedCode = ($leftHasDualCodes && $leftBirthCode !== '') ? $leftPrimaryCode : '';
                $leftEffectiveBirthCode = ($leftHasDualCodes && $leftBirthCode !== '') ? $leftBirthCode : $leftPrimaryCode;
                $leftAvatarSubtitle = $leftMarriedCode !== ''
                    ? __('profile.family_member', 'Family Member') . ' • ' . __('profile.married_family_code', 'Married Code') . ': ' . $leftMarriedCode . ' • ' . __('profile.birth_family_code', 'Birth Code') . ': ' . $leftEffectiveBirthCode
                    : __('profile.family_member', 'Family Member') . ' • ' . __('profile.birth_family_code', 'Birth Code') . ': ' . $leftEffectiveBirthCode;
            @endphp
            <div class="avatar-container position-absolute w-100" title="Click to enlarge profile photo" role="button" tabindex="0" aria-label="View {{ ucwords(strtolower($data['firstName'] ?? '')) }}'s profile photo in full size">
                <div class="position-relative d-inline-block">
                    @php
                        $rawLeftAvatar = (string) ($data['img'] ?? $data['profilePics'] ?? 'avatarM.png');
                        $isCustomLeftAvatar = $rawLeftAvatar !== '' && !str_contains($rawLeftAvatar, 'avatarM.png') && !str_contains($rawLeftAvatar, 'avatarF.png');
                        $leftAvatarSrc = optimiseLocalImageUrl(
                            str_starts_with($rawLeftAvatar, '/') || str_starts_with($rawLeftAvatar, 'http')
                                ? $rawLeftAvatar
                                : '/resources/images/profile/' . $rawLeftAvatar,
                            240
                        );
                        $leftLivingVideo = trim((string)($data['living_avatar_url'] ?? ''));
                    @endphp
                    @if($leftLivingVideo !== '')
                        <video src="{{ $leftLivingVideo }}"
                               poster="{{ $leftAvatarSrc }}"
                               class="avatar profileImg profile-avatar-interactive shadow-sm"
                               id="leftColProfileLivingVideo"
                               width="105"
                               height="105"
                               autoplay
                               muted
                               loop
                               playsinline
                               webkit-playsinline
                               preload="auto"
                               aria-label="{{ ucwords(strtolower($data['firstName'] ?? '')) }} living profile video"
                               onerror="this.style.display='none'; var imgEl=document.getElementById('leftColProfileAvatar'); if(imgEl) imgEl.style.display='block';"
                               style="width: 105px; height: 105px; border-radius: 50%; border: 4px solid #f59e0b; object-fit: cover; background: #0f172a; margin: 0 auto; display: block;"></video>
                    @endif
                    <img src="{{ $leftAvatarSrc }}" 
                         alt="{{ ucwords(strtolower($data['firstName'] ?? '')) }} {{ ucwords(strtolower($data['lastName'] ?? '')) }}" 
                         class="avatar profileImg profile-avatar-interactive shadow-sm" 
                         id="leftColProfileAvatar"
                         width="105"
                         height="105"
                         fetchpriority="high"
                         @if($isCustomLeftAvatar) data-smart-portrait="1" @endif
                         data-profile-expand="true"
                         data-profile-name="{{ ucwords(strtolower($data['firstName'] ?? '')) }} {{ ucwords(strtolower($data['lastName'] ?? '')) }}"
                         data-profile-subtitle="{{ $leftAvatarSubtitle }}"
                         data-can-edit="true"
                         style="width: 105px; height: 105px; border-radius: 50%; border: 4px solid var(--card-bg); object-fit: cover; object-position: {{ $isCustomLeftAvatar ? 'center 35%' : 'center center' }}; transition: object-position 0.25s ease-out; background: var(--card-bg); margin: 0 auto; display: {{ $leftLivingVideo !== '' ? 'none' : 'block' }};">
                    
                    <!-- Zoom Cue (subtle on hover only) -->
                    <div class="avatar-zoom-cue" aria-hidden="true" title="Enlarge photo">
                        <i class="bi bi-arrows-angle-expand"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="card-body pt-5 mt-3 d-flex flex-column align-items-center">

            <h2 class="h4 card-title fw-bold mb-1" id="leftColProfileName" style="color: var(--text-color); font-size: 1.25rem; letter-spacing: -0.01em;">
                <a href="/allMembers/seeProfile/{{ urlencode((string)($data['id'] ?? '')) }}"
                   class="text-decoration-none js-profile-name-text"
                   style="color: inherit;"
                   title="Open your Personal Profile">
                    {{ ucwords(strtolower($data['firstName'])) }} {{ ucwords(strtolower($data['lastName'])) }}
                </a>
                @if(empty($isPendingApproval))
                <i class="bi bi-patch-check-fill profile-verified-tick" role="img" title="{{ __('profile.verified', 'Verified') }}" aria-label="{{ __('profile.verified', 'Verified') }}"></i>
                @endif
            </h2>
            <a href="/allMembers/seeProfile/{{ urlencode((string)($data['id'] ?? '')) }}"
               class="small fw-semibold text-decoration-none mb-2 d-inline-flex align-items-center gap-1"
               style="color: #a31621; font-size: 0.78rem;">
                <span>View Personal Profile</span>
                <i class="bi bi-arrow-right-short" aria-hidden="true"></i>
            </a>
            @if(!empty($isPendingApproval))
            <span class="badge bg-warning text-dark fw-bold px-2.5 py-1 rounded-pill mb-2" style="font-size: 0.72rem; letter-spacing: 0.04em;">
                <i class="bi bi-hourglass-split me-1"></i> PENDING APPROVAL
            </span>
            @endif

            @php
                $leftUserCountry = trim((string)($data['country'] ?? ''));
            @endphp
            <p class="card-text mb-3 d-inline-flex align-items-center justify-content-center gap-1" style="color: var(--text-muted); font-size: 0.85rem;">
                <span style="font-size: 1.05rem;">{{ \App\classes\CountryCatalog::getFlag($leftUserCountry) }}</span>
                <span id="leftColProfileCountry">{{ $leftUserCountry !== '' ? $leftUserCountry : __('profile.global', 'Global') }}</span>
            </p>

            <!-- Family Code Headline & Tonal Pill(s) (Headline with Married - XXX and Birth - XXX badges) -->
            <div class="family-code-container d-flex flex-column align-items-center gap-1 mb-2 w-100" style="background:#faf6f0;border:1px solid #e6dfd5;border-radius:14px;padding:8px 12px;" id="leftColumnDualFamilyCodes" role="group" aria-label="{{ __('profile.family_codes', 'Married and Birth Family Codes') }}">
                <span class="family-code-headline text-uppercase fw-bold mb-1" style="font-size: 0.72rem; letter-spacing: 0.08em; color: var(--text-muted-aa, #475569);">
                    <i class="bi bi-qr-code me-1 opacity-75"></i>{{ $leftMarriedCode !== '' ? __('profile.family_codes_headline', 'Family Codes') : __('profile.family_code_headline', 'Family Code') }}
                </span>
                <div class="d-flex flex-row flex-wrap justify-content-center align-items-center gap-1.5 w-100">
                    @if($leftMarriedCode !== '')
                        <a href="/organogram/{{ $data['id'] ?? '' }}?mode=canvas&amp;family_code={{ urlencode($leftMarriedCode) }}&amp;lineage=primary"
                           class="family-code-pill family-code-pill--married text-decoration-none"
                           id="marriedFamCodePill"
                           title="{{ __('profile.view_married_tree_tooltip', 'View Married / Household Family Tree') }} (#{{ $leftMarriedCode }})">
                            <span class="family-code-label me-1">{{ __('profile.married_code_short', 'M') }} -</span>
                            <span class="family-code-value">{{ $leftMarriedCode }}</span>
                        </a>
                    @endif
                    @if($leftEffectiveBirthCode !== '')
                        <a href="/organogram/{{ $data['id'] ?? '' }}?mode=canvas&amp;family_code={{ urlencode($leftEffectiveBirthCode) }}&amp;lineage={{ $leftMarriedCode !== '' ? 'birth' : 'primary' }}"
                           class="family-code-pill {{ $leftMarriedCode !== '' ? 'family-code-pill--birth' : '' }} text-decoration-none"
                           id="birthFamCodePill"
                           title="{{ __('profile.view_birth_tree_tooltip', 'View Birth / Maiden Family Tree') }} (#{{ $leftEffectiveBirthCode }})">
                            <span class="family-code-label {{ $leftMarriedCode !== '' ? 'family-code-label--birth' : '' }} me-1">{{ __('profile.birth_code_short', 'B') }} -</span>
                            <span class="family-code-value {{ $leftMarriedCode !== '' ? 'family-code-value--birth' : '' }}">{{ $leftEffectiveBirthCode }}</span>
                        </a>
                    @endif
                </div>
            </div>

            {{-- Whisper Direct Portal (Under Family Codes, Above Quick Actions — 3D Spatial Portal Card) --}}
            @php
                $leftWhisperUnreadCount = isset($navWhisperUnreadCount)
                    ? (int)$navWhisperUnreadCount
                    : (!empty($_SESSION['id']) ? \App\services\KinWhisperService::getUnreadWhisperCount((string)$_SESSION['id']) : 0);
            @endphp
            <div class="w-100 px-2 mb-2" id="leftColumnKinWhispersPortal" style="perspective: 640px;">
                <a href="/kin-whispers" class="btn w-100 d-inline-flex align-items-center justify-content-between text-decoration-none position-relative famchat-3d-portal-card"
                   title="{{ __('nav.whisper', 'FamChat — Private, artifact-anchored family messages and voice dedications') }}">
                    <span class="famchat-3d-portal-sheen" aria-hidden="true"></span>
                    <div class="d-inline-flex align-items-center gap-2.5 min-w-0 position-relative" style="z-index: 2;">
                        <span class="whisper-3d-icon d-inline-flex align-items-center justify-content-center flex-shrink-0 position-relative" aria-hidden="true">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" style="filter: drop-shadow(0 2px 3px rgba(0,0,0,0.4));">
                                <path d="M12 3C6.48 3 2 6.82 2 11.5C2 13.68 2.98 15.66 4.6 17.16L3.4 21L7.72 19.3C9.07 19.75 10.51 20 12 20C17.52 20 22 16.18 22 11.5C22 6.82 17.52 3 12 3Z" fill="#ffffff"/>
                                <path d="M12 15.4C12 15.4 8.2 13.1 8.2 10.6C8.2 9.4 9.15 8.5 10.25 8.5C10.95 8.5 11.58 8.85 12 9.45C12.42 8.85 13.05 8.5 13.75 8.5C14.85 8.5 15.8 9.4 15.8 10.6C15.8 13.1 12 15.4 12 15.4Z" fill="#e11d48"/>
                            </svg>
                            <span class="whisper-portal-bell-dot position-absolute top-0 end-0 translate-middle p-1 bg-warning border border-light rounded-circle {{ $leftWhisperUnreadCount > 0 ? '' : 'd-none' }}" style="width: 9px; height: 9px;" title="New incoming FamChat messages"></span>
                        </span>
                        <div class="d-flex flex-column align-items-start text-start min-w-0">
                            <div class="d-inline-flex align-items-center gap-1.5">
                                <span class="fw-extrabold" style="font-size: 0.98rem; color: #ffffff !important; letter-spacing: 0.01em; text-shadow: 0 1px 2px rgba(0,0,0,0.45);">FamChat</span>
                                <span class="famchat-portal-live-pill">LIVE 3D</span>
                            </div>
                            <span style="font-size: 0.72rem; color: #fef3c7 !important; font-weight: 600; opacity: 0.95;">Voice notes, calls &amp; kin chat</span>
                        </div>
                    </div>
                    <div class="d-inline-flex align-items-center gap-1.5 flex-shrink-0 position-relative" style="z-index: 2;">
                        <i class="bi bi-bell-fill whisper-portal-bell-icon {{ $leftWhisperUnreadCount > 0 ? '' : 'd-none' }}" style="font-size: 0.85rem; color: #ffd700;" title="Unread FamChat messages available"></i>
                        <span class="badge rounded-pill whisper-portal-unread-badge {{ $leftWhisperUnreadCount > 0 ? '' : 'd-none' }}" style="background: #ffd700; color: #1e1b4b; font-size: 0.74rem; padding: 3px 8px; font-weight: 800; box-shadow: 0 2px 6px rgba(0,0,0,0.28);">
                            <span class="whisper-portal-unread-count">{{ $leftWhisperUnreadCount > 0 ? $leftWhisperUnreadCount : '' }}</span>
                        </span>
                        <span class="famchat-portal-arrow" aria-hidden="true">
                            <i class="bi bi-chevron-right"></i>
                        </span>
                    </div>
                </a>
            </div>

            {{-- Always-available Profile Tour Trigger (visible on all viewports & states) --}}
            <div class="w-100 px-2 mb-2">
                <button type="button"
                        id="profileTourCardBtn"
                        data-profile-tour-trigger="true"
                        class="btn btn-surface-action w-100 fw-bold d-inline-flex align-items-center justify-content-center gap-2 shadow-xs"
                        style="border-radius: 12px; padding: 9px 14px; font-size: 0.9rem; min-height: 44px; min-width: 44px; white-space: nowrap; flex-shrink: 0; border: 1.5px solid rgba(163, 22, 33, 0.25);"
                        title="Take an interactive guided tour of your Profile Page and all its features">
                    <i class="bi bi-compass-fill" style="color: #a31621;"></i>
                    <span>{{ __('profile.take_profile_tour', 'Profile Tour') }}</span>
                </button>
            </div>

            {{-- Mobile/tablet only: collapsible Quick actions toggle (desktop >=1200px always shows the buttons) --}}
            <button type="button" id="profileQuickActionsToggle" class="profile-quick-toggle d-xl-none btn fw-bold w-100 mb-2 d-inline-flex align-items-center justify-content-between" aria-expanded="false" aria-controls="profileQuickActions" onclick="var p=document.getElementById('profileQuickActions');var o=p.classList.toggle('is-open');this.setAttribute('aria-expanded',o?'true':'false');">
                <span><i class="bi bi-lightning-charge-fill me-1.5 text-warning"></i> {{ __('profile.quick_actions', 'Quick actions') }}</span>
                <i class="bi bi-chevron-down profile-quick-chevron" aria-hidden="true"></i>
            </button>

            @if(empty($isPendingApproval))
            <div id="profileQuickActions" class="profile-quick-actions d-flex flex-row flex-wrap flex-lg-column gap-2 px-2 w-100">
                <a href="/family/hub" class="btn fw-bold flex-fill text-decoration-none text-center shadow-sm" style="background: linear-gradient(135deg, #6d28d9 0%, #db2777 100%); color: #ffffff !important; border: none; border-radius: 12px; padding: 10px 12px; font-size: 0.92rem; box-shadow: 0 4px 14px rgba(109, 40, 217, 0.3); min-height: 44px; display: inline-flex; align-items: center; justify-content: center; white-space: nowrap; flex-shrink: 0;" title="Family Hub - Access shared family applications and tools">
                    <i class="bi bi-grid-fill me-1.5 text-warning"></i> {{ __('profile.family_hub', 'Family Hub') }}
                </a>

                <a href="/family-studio" class="btn btn-surface-action fw-semibold flex-fill text-decoration-none text-center d-inline-flex align-items-center justify-content-center" style="border-radius: 12px; padding: 9px 12px; font-size: 0.9rem; min-height: 44px; white-space: nowrap; flex-shrink: 0;" title="Living Archives Studio — 4K Reel Studio &amp; Video Vault">
                    <i class="bi bi-film me-1.5" style="color: #e11d48;"></i> Living Archives
                </a>

                <a href="/family/roundtable" class="btn fw-semibold flex-fill text-decoration-none text-center shadow-xs" style="background: linear-gradient(135deg, #1e1b4b 0%, #312e81 100%); color: #ffffff !important; border: 1.5px solid #d4af37; border-radius: 12px; padding: 9px 12px; font-size: 0.9rem; min-height: 44px; display: inline-flex; align-items: center; justify-content: center; white-space: nowrap; flex-shrink: 0;">
                    <i class="bi bi-shield-shaded me-1.5 text-warning"></i> Family RoundTable
                </a>

                <a href="/wishlists" class="btn btn-surface-action fw-semibold flex-fill text-decoration-none text-center d-inline-flex align-items-center justify-content: center;" style="border-radius: 12px; padding: 9px 12px; font-size: 0.9rem; min-height: 44px; white-space: nowrap; flex-shrink: 0;" title="Gift Wishlists — Post Christmas & Birthday gift ideas pinned for your chosen days">
                    <i class="bi bi-gift-fill me-1.5" style="color: #d97706;"></i> Gift Wishlists
                </a>

                <a href="/commitments" class="btn btn-surface-action fw-semibold flex-fill text-decoration-none text-center d-inline-flex align-items-center justify-content-center" style="border-radius: 12px; padding: 9px 12px; font-size: 0.9rem; min-height: 44px; white-space: nowrap; flex-shrink: 0;" title="Family Goals — Set recurring targets, view on Family Calendar, and log check-ins">
                    <i class="bi bi-calendar2-heart-fill me-1.5" style="color: #a31621;"></i> Family Goals
                </a>

                <button type="button" class="btn btn-surface-action fw-semibold flex-fill d-inline-flex align-items-center justify-content-center" style="border-radius: 12px; padding: 9px 12px; font-size: 0.9rem; min-height: 44px; white-space: nowrap; flex-shrink: 0;" data-bs-toggle="modal" data-bs-target="#createEventModal">
                    <i class="bi bi-calendar-plus me-1.5" style="color: #2563eb;"></i> {{ __('profile.create_event', 'Create Event') }}
                </button>

                <button type="button" class="btn btn-primary text-white fw-bold shadow-sm flex-fill" style="background-color: var(--primary-color, #a31621); border-radius: 12px; padding: 9px 12px; font-size: 0.9rem; min-height: 44px; white-space: nowrap; flex-shrink: 0;" data-bs-toggle="modal" data-bs-target="#editProfileModal" title="Edit Profile - Update your personal bio, photo, and details">
                    <i class="bi bi-pencil-square me-1.5"></i> {{ __('profile.edit_profile', 'Edit Profile') }}
                </button>

                <a href="/accountSetting#family-connections" class="btn btn-surface-action fw-semibold flex-fill text-decoration-none text-center d-inline-flex align-items-center justify-content-center" style="border-radius: 12px; padding: 9px 12px; font-size: 0.9rem; min-height: 44px; white-space: nowrap; flex-shrink: 0;" title="Family Connections - Manage friends, requests, and kin links">
                    <i class="bi bi-people-fill me-1.5" style="color: #2563eb;"></i> {{ __('profile.family_connections', 'Family Connections') }}
                </a>

                <a href="/accountSetting#v-pills-familycode" class="btn btn-surface-action fw-semibold flex-fill text-decoration-none text-center d-inline-flex align-items-center justify-content-center" style="border-radius: 12px; padding: 9px 12px; font-size: 0.9rem; min-height: 44px; white-space: nowrap; flex-shrink: 0;" title="Family Code Management - Manage and share your unique family codes">
                    <i class="bi bi-qr-code me-1.5" style="color: #8b5cf6;"></i> {{ __('profile.family_code_mgt', 'Family Code Mgt') }}
                </a>

                <button type="button"
                        id="profileTourQuickBtn"
                        data-profile-tour-trigger="true"
                        class="btn btn-surface-action fw-semibold flex-fill d-inline-flex align-items-center justify-content-center"
                        style="border-radius: 12px; padding: 9px 12px; font-size: 0.9rem; min-height: 44px; min-width: 44px; white-space: nowrap; flex-shrink: 0;"
                        title="Take an interactive guided tour of your Profile Page">
                    <i class="bi bi-compass-fill me-1.5" style="color: #a31621;"></i> {{ __('profile.take_tour', 'Page Tour') }}
                </button>

                <button type="button"
                        id="moreToolsLauncherBtn"
                        class="btn btn-surface-action fw-semibold flex-fill d-inline-flex align-items-center justify-content-center"
                        style="border-radius: 12px; padding: 9px 12px; font-size: 0.9rem; min-height: 44px; white-space: nowrap; flex-shrink: 0; border-style: dashed;"
                        onclick="if (typeof window.openOmniSearchTools === 'function') { window.openOmniSearchTools(); } else if (typeof window.openOmniSearch === 'function') { window.openOmniSearch(); }"
                        title="Open More Tools & Shortcuts (Family Tree, Creative Studio, 3D Avatar Studio, Photo Gallery, Journal, Kinship Calculator & more)">
                    <i class="bi bi-grid-3x3-gap-fill me-1.5" style="color: #059669;"></i> More Tools &amp; Shortcuts (⌘K)
                </button>
            </div>
            @else
            <div id="profileQuickActions" class="profile-quick-actions d-flex flex-row flex-wrap flex-lg-column gap-2 px-2 w-100">
                <button type="button" class="btn btn-primary text-white fw-bold shadow-sm flex-fill" style="background-color: var(--primary-color, #a31621); border-radius: 12px; padding: 10px 12px; font-size: 0.92rem; min-height: 44px; white-space: nowrap; flex-shrink: 0;" data-bs-toggle="modal" data-bs-target="#editProfileModal" title="Edit Profile - Update your personal bio, photo, and details">
                    <i class="bi bi-pencil-square me-1.5"></i> {{ __('profile.edit_profile', 'Edit Profile') }}
                </button>

                <div class="p-3 text-center rounded-3 mt-1" style="background: rgba(163, 22, 33, 0.05); border: 1px dashed rgba(163, 22, 33, 0.25);">
                    <i class="bi bi-shield-lock-fill text-muted fs-4"></i>
                    <p class="text-muted small mb-0 mt-1" style="font-size: 0.82rem;">
                        Lineage tree, photo gallery, and journal unlock upon approval.
                    </p>
                </div>
            </div>
            @endif

            <style>
            /* Whisper 3D Spatial Portal Card & Glossy 3D Chat Orb */
            .famchat-3d-portal-card {
                background: linear-gradient(135deg, #7f1019 0%, #a31621 48%, #be123c 100%) !important;
                color: #ffffff !important;
                border: 1.5px solid rgba(251, 191, 36, 0.85) !important;
                border-radius: 14px !important;
                padding: 10px 14px !important;
                min-height: 56px !important;
                white-space: nowrap;
                flex-shrink: 0;
                overflow: hidden;
                transform-style: preserve-3d;
                box-shadow:
                    0 4px 0 #4c0519,
                    0 10px 22px rgba(163, 22, 33, 0.38),
                    inset 0 1px 2px rgba(255, 255, 255, 0.45) !important;
                transition: transform 0.2s cubic-bezier(0.16, 1, 0.3, 1), box-shadow 0.2s ease, filter 0.2s ease !important;
            }
            @media (hover: hover) {
                .famchat-3d-portal-card:hover {
                    transform: translateY(-2px) rotateX(5deg) rotateY(-3deg);
                    filter: brightness(1.06);
                    box-shadow:
                        0 6px 0 #4c0519,
                        0 14px 28px rgba(190, 18, 60, 0.5),
                        0 0 0 3px rgba(251, 191, 36, 0.28),
                        inset 0 1.5px 2px rgba(255, 255, 255, 0.65) !important;
                }
            }
            .famchat-3d-portal-card:active {
                transform: scale(0.98) translateY(1px) !important;
                box-shadow:
                    0 2px 0 #4c0519,
                    0 5px 12px rgba(163, 22, 33, 0.35) !important;
            }
            .famchat-3d-portal-sheen {
                position: absolute;
                inset: -40%;
                background: linear-gradient(115deg, transparent 36%, rgba(255, 255, 255, 0.35) 50%, transparent 64%);
                transform: translateX(-120%) rotate(15deg);
                animation: famchatPortalSheen 4.4s ease-in-out infinite;
                pointer-events: none;
                z-index: 1;
            }
            .famchat-portal-live-pill {
                display: inline-flex;
                align-items: center;
                padding: 1px 6px;
                border-radius: 999px;
                font-size: 0.62rem;
                font-weight: 800;
                letter-spacing: 0.04em;
                background: rgba(254, 240, 138, 0.22);
                color: #fef08a !important;
                border: 1px solid rgba(254, 240, 138, 0.6);
            }
            .famchat-portal-arrow {
                width: 26px;
                height: 26px;
                border-radius: 50%;
                background: rgba(255, 255, 255, 0.16);
                color: #fef3c7 !important;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                font-size: 0.85rem;
            }
            .whisper-3d-icon {
                width: 38px; height: 38px; border-radius: 12px;
                font-size: 1.1rem;
                background:
                    radial-gradient(circle at 30% 24%, rgba(255,255,255,0.85) 0%, rgba(255,255,255,0) 40%),
                    linear-gradient(135deg, #fde047 0%, #f59e0b 45%, #e11d48 90%, #881337 100%);
                box-shadow:
                    inset 0 -3px 5px rgba(120,53,15,0.45),
                    inset 0 1.5px 2px rgba(255,255,255,0.85),
                    0 4px 10px rgba(0,0,0,0.32),
                    0 2.5px 0 #78350f;
                text-shadow: 0 2px 3px rgba(0,0,0,0.35);
                animation: whisper3dFloat 3.2s ease-in-out infinite;
                transform-style: preserve-3d;
            }
            .whisper-3d-icon::after {
                content: ''; position: absolute; inset: -4px; border-radius: 14px;
                border: 1.5px solid rgba(254,240,138,0.65);
                animation: whisper3dRing 2.4s ease-out infinite;
                pointer-events: none;
            }
            @keyframes whisper3dFloat {
                0%, 100% { transform: translateY(0) rotateX(12deg) rotateY(-12deg); }
                50% { transform: translateY(-2px) rotateX(-10deg) rotateY(14deg) scale(1.05); }
            }
            @keyframes whisper3dRing {
                0% { transform: scale(0.92); opacity: 0.85; }
                100% { transform: scale(1.32); opacity: 0; }
            }
            @keyframes famchatPortalSheen {
                0%, 25% { transform: translateX(-120%) rotate(15deg); }
                65%, 100% { transform: translateX(140%) rotate(15deg); }
            }
            @media (prefers-reduced-motion: reduce) {
                .whisper-3d-icon, .whisper-3d-icon::after, .famchat-3d-portal-sheen { animation: none !important; }
            }
            .highlight-section-pulse {
                animation: profileWidgetPulse 2.5s ease-out;
                scroll-margin-top: 80px;
            }
            @keyframes profileWidgetPulse {
                0% { box-shadow: 0 0 0 6px rgba(163, 22, 33, 0.7); }
                50% { box-shadow: 0 0 0 3px rgba(163, 22, 33, 0.35); }
                100% { box-shadow: 0 0 0 0 rgba(163, 22, 33, 0); }
            }
            </style>

        </div>
    </div>
</div>
