@extends('layouts.landing_layout')

@section('title', 'FamilyPlatform Interactive Playbook & Heritage Engine')
@section('og_image', rtrim((string) ($_ENV['APP_URL'] ?? getenv('APP_URL') ?: 'https://myfamilyplatform.com'), '/') . '/public/images/og-playbook.jpg?v=1')

@section('content')
<style>
    .playbook-canvas {
        background-color: #f8fafc;
        color: #0f172a;
        min-height: 100vh;
    }
    .card-white {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -2px rgba(0, 0, 0, 0.05);
    }
    .text-slate-900 { color: #0f172a; }
    .text-slate-600 { color: #475569; }
    .text-slate-500 { color: #64748b; }
    .bg-slate-50 { background-color: #f8fafc; }
    .bg-slate-100 { background-color: #f1f5f9; }
    .border-slate-200 { border-color: #e2e8f0 !important; }

    .step-pill {
        cursor: pointer;
        transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #475569;
        font-weight: 600;
        padding: 0.6rem 1rem;
        border-radius: 9999px;
        font-size: 0.875rem;
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        user-select: none;
    }
    .step-pill:hover {
        background: #f1f5f9;
        color: #a31621;
        border-color: #cbd5e1;
        transform: translateY(-1px);
    }
    .step-pill.active {
        background: #a31621;
        color: #ffffff;
        border-color: #a31621;
        box-shadow: 0 4px 12px rgba(163, 22, 33, 0.25);
    }

    .state-node {
        padding: 0.85rem 1.25rem;
        border-radius: 12px;
        font-weight: 700;
        font-size: 0.875rem;
        display: inline-flex;
        align-items: center;
        gap: 0.6rem;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #334155;
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
    }
    .state-node.active-node {
        border-color: #a31621;
        background: #fef2f2;
        color: #a31621;
        box-shadow: 0 0 0 3px rgba(163, 22, 33, 0.2);
    }

    .custom-range {
        height: 8px;
        border-radius: 9999px;
        accent-color: #a31621;
    }

    .touch-target-btn {
        min-height: 44px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
</style>

<div class="playbook-canvas py-4 py-lg-5">
    <div class="container-fluid px-lg-5">

        <!-- Top Header & User Guide Context -->
        <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4 pb-3 border-bottom border-slate-200">
            <div>
                <div class="d-flex align-items-center gap-2 mb-2 flex-wrap">
                    <span class="badge bg-primary text-white fw-bold px-3 py-2 rounded-pill">
                        <i class="fas fa-book-open me-1"></i> FamilyPlatform User Guide
                    </span>
                    <span class="badge bg-light text-secondary border border-slate-200 fw-bold px-3 py-2 rounded-pill">
                        <i class="fas fa-lock me-1"></i> Private Family Circles &bull; Zero Ads
                    </span>
                    <span class="badge bg-success-subtle text-success border border-success-subtle fw-bold px-3 py-2 rounded-pill">
                        <i class="fas fa-check-circle me-1"></i> Completely Free for Families
                    </span>
                </div>
                <h1 class="h2 fw-bold text-slate-900 mb-1">FamilyPlatform Interactive User Guide</h1>
                <p class="text-slate-600 mb-0">Learn how your private family feed, interactive family tree, shared albums, and privacy controls work.</p>
            </div>
            <div class="d-flex flex-wrap gap-2 align-items-center flex-shrink-0">
                <a href="/register" class="btn btn-outline-secondary rounded-pill px-4 touch-target-btn fw-semibold text-nowrap flex-shrink-0">
                    <i class="fas fa-user-plus me-2"></i>Join Family Tree
                </a>
                <a href="/login" class="btn btn-primary rounded-pill px-4 touch-target-btn fw-bold text-nowrap flex-shrink-0" style="background-color: #a31621; border-color: #a31621;">
                    <i class="fas fa-sign-in-alt me-2"></i>Family Portal
                </a>
            </div>
        </div>

        <div class="row g-4">

            <!-- QUADRANT 1: END-TO-END 8-STAGE FAMILY LIFECYCLE STEPPER -->
            <div class="col-12 col-xl-7">
                <div class="card-white p-4 p-lg-5 h-100">
                    <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-2">
                        <div class="d-flex align-items-center gap-3">
                            <span class="badge rounded-circle text-white d-inline-flex align-items-center justify-content-center fs-6" style="width: 36px; height: 36px; background-color: #a31621;">Q1</span>
                            <div>
                                <h2 class="h5 fw-bold text-slate-900 mb-0">End-to-End Family Lifecycle Explorer</h2>
                                <small class="text-slate-500">Step through the 8 chronological phases from family creation to heritage preservation</small>
                            </div>
                        </div>
                        <span id="currentStageBadge" class="badge bg-light text-primary border border-slate-200 fw-bold px-3 py-2 rounded-pill">
                            Stage 1 of 8
                        </span>
                    </div>

                    <!-- Step Selector Pills -->
                    <div class="d-flex flex-wrap gap-2 mb-4" id="stagePillsContainer">
                        <button class="step-pill active" onclick="selectStage(1)">1. Family Code</button>
                        <button class="step-pill" onclick="selectStage(2)">2. Kinship Match</button>
                        <button class="step-pill" onclick="selectStage(3)">3. Organogram Tree</button>
                        <button class="step-pill" onclick="selectStage(4)">4. Memory Feed</button>
                        <button class="step-pill" onclick="selectStage(5)">5. Family Events</button>
                        <button class="step-pill" onclick="selectStage(6)">6. Private Chat</button>
                        <button class="step-pill" onclick="selectStage(7)">7. Photo Vault</button>
                        <button class="step-pill" onclick="selectStage(8)">8. Heritage Archive</button>
                    </div>

                    <!-- Dynamic Stage Content Area -->
                    <div class="card bg-slate-50 border border-slate-200 rounded-4 p-4 mb-4">
                        <div class="d-flex align-items-center justify-content-between mb-3">
                            <h3 id="stageTitle" class="h5 fw-bold text-slate-900 mb-0">Stage 1: Family Code Provisioning &amp; Private Network Onboarding</h3>
                            <span id="stageRouteTag" class="badge bg-white text-slate-600 border border-slate-200 font-monospace px-3 py-1 rounded-pill">/register</span>
                        </div>
                        <p id="stageDescription" class="text-slate-600 mb-3">
                            Sign-up is three short steps. 1, Your family: choose “Join my family” (enter the code a relative gave you, then say who invited you so they can approve you) or “Start a new family” (enter the family surname; the server creates a code such as FAM1234 after sign-up). 2, About you: name, date of birth (13 or over), email and mobile. 3, Secure account: a password with a Show button and strength guide, plus the privacy consent. Invite links skip step 1 because the code is already confirmed, and a “Not joining this family? Start fresh” link lets you clear any earlier invite if you want to start your own family. If a code can't be found you can still sign up; you get your own code for now and link to your family later from All Members. Google, Apple and Facebook sign-up keep any invite. The page is available in English, French and Spanish from the globe button.
                        </p>
                        
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="p-3 bg-white border border-slate-200 rounded-3">
                                    <div class="text-slate-500 small fw-bold text-uppercase mb-1">Who Manages This</div>
                                    <span id="stageController" class="text-primary fw-bold">Family Founder / Circle Admin</span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="p-3 bg-white border border-slate-200 rounded-3">
                                    <div class="text-slate-500 small fw-bold text-uppercase mb-1">Step Outcome</div>
                                    <div id="stageState" class="fw-bold text-slate-900">Private Family Circle Created</div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="p-3 bg-white border border-slate-200 rounded-3">
                                    <div class="text-slate-500 small fw-bold text-uppercase mb-1">Where It Lives</div>
                                    <div id="stageDb" class="text-slate-700 small fw-semibold">Family Sanctuary &amp; Member Directory</div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="p-3 bg-white border border-slate-200 rounded-3">
                                    <div class="text-slate-500 small fw-bold text-uppercase mb-1">Privacy Guarantee</div>
                                    <div id="stageCompliance" class="text-success fw-bold small">
                                        <i class="fas fa-shield-alt me-1"></i> Private to Approved Relatives
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Navigation Controls -->
                    <div class="d-flex justify-content-between align-items-center">
                        <button id="prevStageBtn" class="btn btn-outline-secondary rounded-pill px-4 touch-target-btn fw-semibold" onclick="prevStage()" disabled>
                            <i class="fas fa-arrow-left me-2"></i>Previous Stage
                        </button>
                        <button id="nextStageBtn" class="btn btn-primary rounded-pill px-4 touch-target-btn fw-bold" style="background-color: #a31621; border-color: #a31621;" onclick="nextStage()">
                            Next Stage<i class="fas fa-arrow-right ms-2"></i>
                        </button>
                    </div>
                </div>
            </div>

            <!-- SECTION 2: WHAT'S INCLUDED FOR FAMILIES -->
            <div class="col-12 col-xl-5">
                <div class="card-white p-4 p-lg-5 h-100">
                    <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-2">
                        <div class="d-flex align-items-center gap-3">
                            <span class="badge rounded-circle bg-success text-white d-inline-flex align-items-center justify-content-center fs-6" style="width: 36px; height: 36px;">2</span>
                            <div>
                                <h2 class="h5 fw-bold text-slate-900 mb-0">What You Get &amp; Pricing</h2>
                                <small class="text-slate-500">Everything included in your private family space</small>
                            </div>
                        </div>
                        <span class="badge bg-success-subtle text-success border border-success-subtle fw-bold px-3 py-1 rounded-pill text-nowrap">
                            Free Forever
                        </span>
                    </div>

                    <div class="card bg-slate-50 border border-slate-200 rounded-4 p-4 mb-4">
                        <span class="text-slate-500 fw-bold small text-uppercase">Cost for Families</span>
                        <div class="d-flex align-items-baseline gap-2 my-2">
                            <span class="display-5 fw-bold text-success">&pound;0</span>
                            <span class="text-slate-600 fw-semibold">No subscriptions, no hidden fees, no ads</span>
                        </div>
                        <p class="text-slate-600 small mb-0">FamilyPlatform is free for families to create a private tree, share photos and stories, organise reunions, and preserve memories across generations.</p>
                    </div>

                    <div class="d-flex flex-column gap-3">
                        <div class="p-3 bg-slate-50 border border-slate-200 rounded-3">
                            <strong class="text-slate-900 small d-block mb-1"><i class="fas fa-sitemap text-primary me-2"></i>Interactive Family Tree</strong>
                            <span class="text-slate-600 small">Map parents, grandparents, children, and cousins across generations with panoramic, lineage, outline, and fan views.</span>
                        </div>
                        <div class="p-3 bg-slate-50 border border-slate-200 rounded-3">
                            <strong class="text-slate-900 small d-block mb-1"><i class="fas fa-lock text-success me-2"></i>Private Family Feed &amp; Albums</strong>
                            <span class="text-slate-600 small">Share updates, photos, voice notes, and time capsules strictly with approved relatives &mdash; never public by default.</span>
                        </div>
                        <div class="p-3 bg-slate-50 border border-slate-200 rounded-3">
                            <strong class="text-slate-900 small d-block mb-1"><i class="fas fa-calendar-check text-warning me-2"></i>Events &amp; Reunion Planning</strong>
                            <span class="text-slate-600 small">Coordinate birthdays, anniversaries, and multi-generational reunions with RSVPs and shared photo galleries.</span>
                        </div>
                        <div class="p-3 bg-slate-50 border border-slate-200 rounded-3">
                            <strong class="text-slate-900 small d-block mb-1"><i class="fas fa-child text-info me-2"></i>Age 13+ &amp; Supervised Family PIN</strong>
                            <span class="text-slate-600 small">Independent registration is for ages 13 and over. Parents can create supervised Family PIN accounts for younger children.</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- QUADRANT 3: DOMAIN STATE MACHINE & SCHEMA INSPECTOR -->
            <div class="col-12 col-xl-7">
                <div class="card-white p-4 p-lg-5 h-100">
                    <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-2">
                        <div class="d-flex align-items-center gap-3">
                            <span class="badge rounded-circle bg-warning text-dark d-inline-flex align-items-center justify-content-center fs-6" style="width: 36px; height: 36px;">3</span>
                            <div>
                                <h2 class="h5 fw-bold text-slate-900 mb-0">How Family Invites &amp; Events Flow</h2>
                                <small class="text-slate-500">Step-by-step lifecycle from invitation to shared memories</small>
                            </div>
                        </div>
                        <ul class="nav nav-pills" id="stateMachineTabs">
                            <li class="nav-item">
                                <button class="nav-link active rounded-pill px-3 py-1 fw-bold small" onclick="switchStateTab('kinship')">Joining &amp; Tree</button>
                            </li>
                            <li class="nav-item">
                                <button class="nav-link rounded-pill px-3 py-1 fw-bold small" onclick="switchStateTab('events')">Family Events</button>
                            </li>
                        </ul>
                    </div>

                    <!-- Kinship State Flow -->
                    <div id="kinshipStateFlow" class="d-flex flex-wrap align-items-center gap-2 mb-4">
                        <span class="state-node" id="node-INVITED"><i class="fas fa-envelope text-primary"></i> INVITED</span>
                        <i class="fas fa-arrow-right text-slate-500"></i>
                        <span class="state-node" id="node-CLAIM_PENDING"><i class="fas fa-search text-warning"></i> FUZZY MATCH</span>
                        <i class="fas fa-arrow-right text-slate-500"></i>
                        <span class="state-node active-node" id="node-TREE_LINKED"><i class="fas fa-sitemap text-success"></i> TREE LINKED</span>
                        <i class="fas fa-arrow-right text-slate-500"></i>
                        <span class="state-node" id="node-MEMORY_ACTIVE"><i class="fas fa-camera-retro text-info"></i> MEMORY ACTIVE</span>
                        <i class="fas fa-arrow-right text-slate-500"></i>
                        <span class="state-node" id="node-ELDER_ARCHIVE"><i class="fas fa-monument text-secondary"></i> ELDER ARCHIVE</span>
                    </div>

                    <!-- Event State Flow (Hidden by default) -->
                    <div id="eventStateFlow" class="d-none flex-wrap align-items-center gap-2 mb-4">
                        <span class="state-node active-node" id="node-DRAFT"><i class="fas fa-edit text-secondary"></i> CREATE EVENT</span>
                        <i class="fas fa-arrow-right text-slate-500"></i>
                        <span class="state-node" id="node-DISPATCHED"><i class="fas fa-paper-plane text-primary"></i> INVITE FAMILY</span>
                        <i class="fas fa-arrow-right text-slate-500"></i>
                        <span class="state-node" id="node-RSVP_ACTIVE"><i class="fas fa-check-double text-warning"></i> COLLECT RSVPS</span>
                        <i class="fas fa-arrow-right text-slate-500"></i>
                        <span class="state-node" id="node-EVENT_LIVE"><i class="fas fa-glass-cheers text-success"></i> CELEBRATE</span>
                        <i class="fas fa-arrow-right text-slate-500"></i>
                        <span class="state-node" id="node-ARCHIVED"><i class="fas fa-box-archive text-info"></i> SAVE ALBUM</span>
                    </div>

                    <!-- Interactive State Transition Simulator Card -->
                    <div class="card bg-slate-50 border border-slate-200 rounded-4 p-4">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <h4 class="h6 fw-bold text-slate-900 mb-0">Interactive Kinship Simulator</h4>
                            <span class="badge bg-primary text-white px-2 py-1 rounded">Simulate Event</span>
                        </div>
                        <p class="text-slate-600 small mb-3">Trigger operational events to observe dynamic updates to FamilyPlatform's tree structure and relative linking.</p>
                        <div class="d-flex flex-wrap gap-2">
                            <button class="btn btn-outline-primary btn-sm rounded-pill fw-semibold" onclick="simulateState('CLAIM_PENDING')">
                                <i class="fas fa-user-tag me-1"></i> Trigger Relative Match
                            </button>
                            <button class="btn btn-outline-success btn-sm rounded-pill fw-semibold" onclick="simulateState('TREE_LINKED')">
                                <i class="fas fa-sitemap me-1"></i> Claim &amp; Link to Tree
                            </button>
                            <button class="btn btn-outline-info btn-sm rounded-pill fw-semibold" onclick="simulateState('MEMORY_ACTIVE')">
                                <i class="fas fa-camera me-1"></i> Share Family Story
                            </button>
                            <button class="btn btn-outline-warning btn-sm rounded-pill fw-semibold" onclick="simulateState('RSVP_ACTIVE')">
                                <i class="fas fa-calendar-check me-1"></i> Plan Family Reunion
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- QUADRANT 4: CRYPTOGRAPHIC INVARIANTS & PRIVACY VAULT -->
            <div class="col-12 col-xl-5">
                <div class="card-white p-4 p-lg-5 h-100">
                    <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-2">
                        <div class="d-flex align-items-center gap-3">
                            <span class="badge rounded-circle bg-danger text-white d-inline-flex align-items-center justify-content-center fs-6" style="width: 36px; height: 36px;">Q4</span>
                            <div>
                                <h2 class="h5 fw-bold text-slate-900 mb-0">Cryptographic Anti-Tamper &amp; Privacy Guard</h2>
                                <small class="text-slate-500">Private-by-default privacy controls &amp; signed family invite protection</small>
                            </div>
                        </div>
                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle fw-bold px-3 py-1 rounded-pill">
                            Private Vault Active
                        </span>
                    </div>

                    <!-- Invariants List -->
                    <div class="d-flex flex-column gap-3 mb-4">
                        <div class="p-3 bg-slate-50 border border-slate-200 rounded-3">
                            <div class="d-flex align-items-center justify-content-between mb-1">
                                <strong class="text-slate-900 small">1. End-to-End Family Privacy Guarantee</strong>
                                <span class="badge bg-success text-white rounded-pill px-2 py-1"><i class="fas fa-check me-1"></i>ENFORCED</span>
                            </div>
                            <p class="text-slate-500 small mb-0">No third-party tracking beacons or public data commercialisation. Families own their data completely.</p>
                        </div>

                        <div class="p-3 bg-slate-50 border border-slate-200 rounded-3">
                            <div class="d-flex align-items-center justify-content-between mb-1">
                                <strong class="text-slate-900 small">2. Child &amp; Youth Online Protection Invariant</strong>
                                <span class="badge bg-success text-white rounded-pill px-2 py-1"><i class="fas fa-shield-alt me-1"></i>ACTIVE</span>
                            </div>
                            <p class="text-slate-500 small mb-0">Youth accounts are strictly linked to verified parent/guardian nodes in the tree with granular parental consent controls.</p>
                        </div>

                        <div class="p-3 bg-slate-50 border border-slate-200 rounded-3">
                            <div class="d-flex align-items-center justify-content-between mb-1">
                                <strong class="text-slate-900 small">3. AES-256 Memory Vault Encryption</strong>
                                <span class="badge bg-success text-white rounded-pill px-2 py-1"><i class="fas fa-lock me-1"></i>PROTECTED</span>
                            </div>
                            <p class="text-slate-500 small mb-0">Family photos, heritage recordings, and documents are encrypted at rest with dedicated per-file initialisation vectors.</p>
                        </div>

                        <div class="p-3 bg-slate-50 border border-slate-200 rounded-3">
                            <div class="d-flex align-items-center justify-content-between mb-1">
                                <strong class="text-slate-900 small">4. Instant-Save Account Settings, Adaptive 2FA &amp; Biometric Passkeys</strong>
                                <span class="badge bg-success text-white rounded-pill px-2 py-1"><i class="fas fa-fingerprint me-1"></i>CONFIGURABLE</span>
                            </div>
                            <p class="text-slate-500 small mb-0">Relatives manage their profile, dual-lineage Family Codes (birth and marital trees plus family-vote code renames), push diagnostics, six-character email 2FA, and 1-tap FaceID/TouchID passkeys inside a single zero-reload Account Settings hub with quick search and unsaved-change safeguards.</p>
                        </div>

                        <div class="p-3 bg-slate-50 border border-slate-200 rounded-3">
                            <div class="d-flex align-items-center justify-content-between mb-1">
                                <strong class="text-slate-900 small">5. Profile Visibility &amp; Directory Discovery Controls</strong>
                                <span class="badge bg-primary text-white rounded-pill px-2 py-1"><i class="fas fa-sliders-h me-1"></i>USER-CONTROLLED</span>
                            </div>
                            <p class="text-slate-500 small mb-0">Family trees, posts, and messages stay within your approved family circles. You control whether your profile is discoverable in Explore Network via Profile Visibility (Public, Family Only, or Private) and the Show My Profile toggle in Account Settings &rarr; Privacy &amp; Security. Personal email addresses and phone numbers are never shown to other members in the directory.</p>
                        </div>

                        <div class="p-3 bg-slate-50 border border-slate-200 rounded-3">
                            <div class="d-flex align-items-center justify-content-between mb-1">
                                <strong class="text-slate-900 small">6. Selective Member Visibility &amp; Notification Restrictions</strong>
                                <span class="badge bg-success text-white rounded-pill px-2 py-1"><i class="fas fa-user-slash me-1"></i>SILENT GUARD</span>
                            </div>
                            <p class="text-slate-500 small mb-0">Customise per-relative visibility silently from Privacy settings or any post menu. Restricted relatives are never notified and cannot view your restricted posts, comments, video reels, events, family journals, announcements, time capsules, search matches, or live alerts.</p>
                        </div>

                        <div class="p-3 bg-slate-50 border border-slate-200 rounded-3">
                            <div class="d-flex align-items-center justify-content-between mb-1">
                                <strong class="text-slate-900 small">7. Viewer-Relative Respectful Kinship Titles on @Mentions &amp; Post Tags</strong>
                                <span class="badge bg-success text-white rounded-pill px-2 py-1"><i class="fas fa-sitemap me-1"></i>EGO-CENTRIC</span>
                            </div>
                            <p class="text-slate-500 small mb-0">Authors mention relatives naturally by name while every reader sees the respectful kinship title matching their own place on the Family Tree — such as @Dad, @Mum, @Grandpa, @Grandma, @Great-Grandpa, @Uncle, or @Aunty (including elders by marriage) — across Feed posts, comments, "is with…" tags, Family Reels, and Daily Family Spark, with a personal toggle in Account Settings &rarr; Preferences.</p>
                        </div>

                        <div class="p-3 bg-slate-50 border border-slate-200 rounded-3">
                            <div class="d-flex align-items-center justify-content-between mb-1">
                                <strong class="text-slate-900 small">8. Sovereign External Share Identity &amp; App Handle (@handle)</strong>
                                <span class="badge bg-primary text-white rounded-pill px-2 py-1"><i class="fas fa-at me-1"></i>PRIVACY SHIELD</span>
                            </div>
                            <p class="text-slate-500 small mb-0">When sharing moments outside the private network to WhatsApp, Messages/SMS, or social channels, members' full legal names are protected by default using First Name &amp; Last Initial (e.g. Wally O.) or a custom App Handle (e.g. @modernman), with sovereign 1-click display preferences in Account Settings &rarr; Privacy &amp; Security.</p>
                        </div>
                    </div>

                    <!-- Plain-English Invite Security Summary -->
                    <div class="card bg-slate-50 border border-slate-200 rounded-4 p-4">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <strong class="text-slate-900 small text-uppercase">How Family Invites Work</strong>
                            <span class="badge bg-primary text-white rounded-pill px-2 py-1"><i class="fas fa-shield-alt me-1"></i>Invite-Only</span>
                        </div>
                        <p class="text-slate-600 small mb-0">When you invite a relative from All Members or the Family Tree, FamilyPlatform emails them a time-limited, single-use invitation link tied to your family code. Joining requests always require approval from an existing family member before full access is granted.</p>
                    </div>
                </div>
            </div>

        </div>

    </div>
</div>

<script nonce="{{ csp_nonce($nonce ?? null) }}">
    // Quadrant 1: Stages Definition
    const stages = [
        {
            num: 1,
            title: "Stage 1: Family Code Provisioning & Private Network Onboarding",
            route: "/register",
            desc: "Sign-up is three short steps. 1, Your family: choose \u201cJoin my family\u201d (enter the code a relative gave you, then say who invited you so they can approve you) or \u201cStart a new family\u201d (enter the family surname; the server creates a code such as FAM1234 after sign-up). 2, About you: name, date of birth (13 or over), email and mobile. 3, Secure account: a password with a Show button and strength guide, plus the privacy consent. Once inside, Invite Others organises \u201cWho are you inviting?\u201d into 1-tap All, Close, Extended, and Custom tabs — covering Mum, Dad, Sister, Brother, Spouse/Partner, Son/Daughter, Uncle, Aunt, Grandparent, Cousin, Niece/Nephew, and an Add your own personaliser (with custom titles, recipient names, and saved quick-picks) that auto-routes Marital vs Birth/Maiden family codes. Invite links skip step 1 because the code is already confirmed, and a \u201cNot joining this family? Start fresh\u201d link lets you clear any earlier invite if you want to start your own family. If a code can't be found you can still sign up; you get your own code for now and link to your family later from All Members. Google, Apple and Facebook sign-up keep any invite. The page is available in English, French and Spanish from the globe button.",
            controller: "Family Founder / Circle Admin",
            state: "NEW_GUEST \u2192 PROVISIONED_FAMILY",
            db: "Family Sanctuary & Member Directory",
            compliance: "End-to-End Family Privacy Guarantee"
        },
        {
            num: 2,
            title: "Stage 2: Smart Relatives Claim & Kinship Fuzzy Match Algorithm",
            route: "/kinship",
            desc: "When a new relative registers, FamilyPlatform runs a hybrid fuzzy match algorithm comparing surnames, diminutives, and generational hints to surface unclaimed kinship nodes, allowing 1-click claiming.",
            controller: "Kinship Matching Engine & Onboarding Lead",
            state: "PROVISIONED_FAMILY \u2192 NODE_MATCHED",
            db: "Kinship Node Registry & Match Queue",
            compliance: "UK GDPR Art. 6 (Consensual Family Linkage)"
        },
        {
            num: 3,
            title: "Stage 3: Multigenerational Organogram, Lineage Nudges & WhatsApp Status Flyers",
            route: "/organogram",
            desc: "Family members explore a Living Canvas SVG multigenerational tree with pointer-event pinch-to-zoom, Stage Manager ResizeObserver framing, semantic zoom simplification, generation depth lighting, soft family-unit halos, tapered gradient Bézier connectors with active-lineage pulses, subtle Adinkra-inspired heritage background textures, seeded initials-on-gradient fallback portraits, consent-gated Living Portraits (where members authorise their own photograph—or family owners/managers authorise deceased ancestors’ portraits—non-destructively in the Living Portrait Studio using cached 478-point facial landmarks, a Neutral-to-Smile slider, calm 350–500ms hover/Apple Pencil/tap expressions with gentle blinks, a subtle 'Enhanced' badge, before-and-after comparison, and automatic reduced-motion respect), lineage-role borders (Gold for You, Emerald-Indigo for direct bloodline, Slate-Rose for in-laws), a high-visibility 10px Heritage Ring, persistent tree-estimated Shared DNA % badges, and a dedicated DNA Lens mode. Tapping or double-tapping a relative centres and focuses on their branch, and selecting a node reveals 44×44px in-place Focus, + Parent, + Partner, and + Child handles alongside mobile Centre on Me and Show Whole Family pills. Blended families remain first-class: half-siblings, step/adopted siblings, and former unions (DIVORCED / SEPARATED / WIDOWED) are clearly mapped alongside 1-tap WhatsApp Quests and heraldic family flyers.",
            controller: "Family Genealogist & Visual Tree Architect",
            state: "NODE_MATCHED \u2192 TREE_CONNECTED",
            db: "Generational Lineage Tree, Lineage Quests & Multi-Channel Prompts",
            compliance: "Hierarchical Lineage Data Integrity Standard"
        },
        {
            num: 4,
            title: "Stage 4: Family Chronicles, 3D Futuristic Text Stage Studio, Dual-Lineage Post Audience Scope, 16:9 Rich Social Cards, Private Hashtags & Smart Memory Pills",
            route: "/profilepage",
            desc: "Relatives share multi-line celebration stories, milestone videos, and external event invites with Facebook/Instagram-grade velocity: universal family post sharing with author permission toggles and instant Web Push notifications (allowing any authorised relative to share a post across WhatsApp, social apps, or repost to the family feed while notifying the original author via Web Push, or letting the author lock sharing on any post in one tap; when shared on WhatsApp, posts with photos render a bespoke 1200x630 couture preview card displaying an arched portrait excerpt of the photo alongside the quote and author, while posts without images or with private sharing safely display the fanciful golden family heritage card rather than generic app icons), the Unified Daily Family Spark engine pinned at the top of the member feed (rotating playful polls, heritage prompts, and audience-safe archive flashbacks into a single Living Spark Card where all family votes and replies aggregate, with author-only reply edit & delete, @First Last tagging, a 1-tap 'Spark a Question' composer, and rich 1200x630 Open Graph WhatsApp/Messages preview sharing), instant parallel multi-link unfurling across up to 6 photo/video links (Instagram Reels & posts with native 720p HD playback, watermark-free uncropped posters, and real creator captions, plus YouTube, Vimeo, TikTok, Cloudflare Stream, Dropbox raw streams, Google Photos albums, and direct MP4/WebM), fast-start MP4 header optimisation and HLS adaptive streaming with viewport pre-buffering, off-screen memory eviction, biometric smart-framing (preventing cropped heads), 4:5 to 9:16 portrait expansion with ambient edge-bleed aura, desktop Theatre View, and orientation-aware duration tiers (up to 90 seconds for portrait reels and 5 minutes for landscape cinema), plus Closed Captions & Auto-Generated Subtitles (CC) on every feed and full-screen video player with Off / English (Auto-generated) toggles and customisable text size, background, and position options, optimistic 0ms comment submission with inline photo/GIF/video attachments, the Scenic Post Backdrops & 3D Text Stage Studio (13 animated atmospheric quote backdrops — Starlight Bokeh, Golden Fireflies, Sunset Horizon, Enchanted Forest, Deep Ocean, Rose Velvet, Aurora Sky, Royal Noir, and Solar Galaxy with orbiting planets, plus festive Xmas editions Snowfall, Cosy Hearth, Fairy Lights, and Winter Gold — alongside 6 curated 3D milestone stages — Dynasty Tree, 3D Holo Glass, Alert Trigger, Announcement, Aurora Prism, and Royal Velvet — with a 1-tap Backdrop pill on the feed composer, live WYSIWYG preview, smart keyword matching, contextual 'Add Your Branch to Family Tree' CTA buttons, and a 1-tap retroactive in-feed backdrop switcher so authors can style already-published text posts without deleting or reposting), dual-lineage post audience targeting (allowing members holding both birth and married family codes to decide whether their posts broadcast to All Families, Birth Family Only, or Married Household Only with strict relational indexing and IDOR boundary enforcement), automatic 16:9 rich OpenGraph social graphics unfurling (across both the Family Home Feed and every member's Personal Profile timeline, alongside full Me-sticker, Living 3D Emoji, and Scenic Backdrop parity), live composer previewing, self-healing URL reconstruction, private multi-tenant hashtags, inline People filtering (tapping the People button next to Topics to browse memories shared by or featuring any family member), smart memory pills, weekly Sunday Family Trivia, AES-256-GCM encrypted Family Vault chronicles and time capsules, automated Weekly Activity Video Montage & Family Fun Facts (\"Our Family Week in Numbers\") curation (Weekly Family Reels curating Sunday-anchored 7-day posts, top storytellers, liveliest golden hours, most-loved moments, photos, and milestones into a 60fps animated presentation in both 16:9 landscape and 9:16 vertical formats with Web Audio SFX, client-side video download, Sunday Sanctuary Digest summary, automatic publishing directly to the family feed & Reels tray once per Sunday–Saturday week, and 1-tap in-place refresh via the ✨ Fun Facts button in the Reels tray), and Then & Now before/after photo comparisons (featuring the Heirloom Frame Studio in the post composer with integrated Polaroid date-stamp headers, live year-apart delta badges, 1-tap Family Archive picking, Ghost-Pose Camera alignment, a unified 15-second Voice Story & Guess-the-Year challenge bar, auto-collapsing backdrop space, drag-to-compare slider, side-by-side view, 1-tap WhatsApp sharing with rich Then & Now Open Graph cards, 1-tap Repost to Feed preserving full interactive comparison state, 1-tap Time-Warp Reel publishing that plays the 60fps Time-Warp wipe & morph animation directly on the Family Reels stage, a one-tap \"Add your Then & Now\" reply loop, birthday and anniversary prompts, EXIF year suggestions, and a Then & Now timeline on profiles), author post and comment view inspection (tapping the view counter opens the Author Viewers Roster to see which relatives viewed your post or comment with relative timestamps and repeat view counts), a GIF button beside the emoji button in every comment box (delivering sovereign ATG Brand GIFs including Heritage Tree Bloom, Kinship Pulse, Reunion Toast, and dynamic Dynasty synthesiser, alongside curated family GIFs stored in comment.gif_url), a Reply button on every comment (one level of threading: a reply to a reply hangs under the top-level comment, stored in comment.parent_comment_no; the person replied to is notified), @First Last mentions with composer, comment, Spark, and Reel autocomplete and highlighted chips, progressive disclosure to collapse long comment threads, 1-tap WhatsApp sharing for Flashback memories, automated Family Historian \"Do You Know?\" timeline cards (celebrating upcoming birthdays and anniversaries with full-width 1200×1200 centred portrait spotlight cards and large mobile-first typography, monthly birthdays on the 1st with Day & Month only for privacy, alongside weekly rotating heritage graphics covering family occupations & skills, tree generations & global roots, enduring union anniversaries, and most-loved activity spotlights, plus 1-tap 🎬 Animate & ✨ Share to Feed on any feed photo or milestone card to record a 60fps living motion clip and publish it directly to the family timeline), and a Share on WhatsApp button on every family announcement, plus the Curated Video Content Engine (discovering family-safe funny, wholesome, and YouTube video spotlights and publishing them onto everyone's feed with engaging British English prompts to spark family laughs and conversation), plus the Multi-Festival Dynamic Design System (automatically dressing the platform for Christmas through 30 December, New Year from 31 December to 2 January, plus 2–3 day celebration windows for Lunar New Year, Valentine’s Day, Mother’s Day, Easter, Father’s Day, Eid al-Fitr, Eid al-Adha, and Diwali, with 1-tap Pause FX and Standard Look accessibility controls), and the In-Feed Feature Discovery Spotlight Engine (interleaving beautifully designed, witty British English feature cards inside the member feed — introducing tools like Family RoundTable, Creative Studio, Kinship Calculator, 3D Avatar Studio with the ATG Photo-to-Avatar Transformation Engine and Before/After split comparison across six art styles, and Gift Wishlists with 1-tap launch CTAs, \"Next Idea\" deck shuffling, and dismiss persistence).",
            controller: "Family Storyteller & Memory Contributor",
            state: "TREE_CONNECTED \u2192 MOMENT_PUBLISHED",
            db: "Family Feed, Encrypted Family Vault (AES-256-GCM + AAD), Auto-Curated Weekly Fun Facts Reels, Curated Video Content Engine, Family Historian Digest Cards, Then & Now Comparisons, OpenGraph 16:9 Preview Cache, Family Hashtags, Memory Links & Reels Sanctuary",
            compliance: "Private Family Architecture & AES-256-GCM Family Vault Isolation"
        },
        {
            num: 5,
            title: "Stage 5: 3-Gear Family Events, PartyPlatform Studio Escalation, Family Commitments & Kinship Guest Sync",
            route: "/events & /commitments",
            desc: "Organise family reunions, anniversaries, weddings, and birthdays using a progressive 3-Gear architecture with built-in UK Postcode & Venue Finder autocomplete (instant iconic venues, cities, postcodes via Postcodes.io & OpenStreetMap Photon, and proximity audience geofencing): Gear 1 provides fast native reminders and a comprehensive 3-month interactive schedule modal activated via 'See All' with category filters, monthly chapters, and 1-click calendar exports (.ics / Google Calendar); Gear 2 embeds interactive RSVP hubs and group celebration cards directly in the Upcoming Events sidebar; Gear 3 launches the full PartyPlatform Event Studio via one-click Single Sign-On, automatically pre-loading your Family Tree into Guest Builder tiered by kinship closeness (Close Family, Family, Extended Family) for capacity planning, table seating, QR check-in, and contribution registries. Alongside events, Family Commitments (/commitments) lets members set recurring fixed day/time promises (such as calling Dad twice a week on Wednesday and Sunday at 19:00) or flexible weekly/monthly quotas (such as going for a walk with the kids three times a week or dinner with your spouse) with tiered visibility (Private, Specific People, or Whole Family), real-time Web Push and exact-time in-app bell notifications (with Done/Dismiss actions, shared commitment alerts, check-in completion updates, and a one-tap Notify reminder button), a Rich Check-in Modal requiring a reflection note, shared completion, gentle weekly resets, and live projection onto the Family Calendar. On phones and smaller tablets, swipe through Family Highlights on the family feed to see memories, anniversaries and events. Look below each celebration for its date and countdown, or tap See all to open the family schedule. For the greeting itself, Creative Studio → Festive Cards offers 15 card styles across eight metal palettes. Open Style → Heirloom collection to find Birthday Ribbons, Botanical Letterpress, Moon & Lanterns, Festival of Lights, Winter Postcard, Little Beginnings, Family Photo Keepsake and Quiet Remembrance. Each design lets you change the colour, choose an illustration, photo or family monogram, and write your own greeting. These designs work for Christmas, Eid, Diwali, birthdays, weddings, new babies, graduations and remembrance — or 'Create your own celebration' with any name (e.g. Dad’s 25th Remembrance) and a mood (Joyful, Reverent, Grateful, Romantic) that sets the palette, verses and envelope. Add a photo (auto-oriented, location data removed) and the card is sealed in a living envelope: recipients tap the wax seal to open it. Send on WhatsApp shares the designed card image and a link whose preview is the card itself; cards can also be saved as images, re-edited or personalised anytime from the 'Your cards' archive on mobile or desktop, or posted to the family feed. Whenever an anniversary milestone arrives, in-app notifications and the Sunday family digest prominently surface a pre-filled 'Create Celebratory Card' button alongside quick links to any celebratory cards already created by the family, while the 3D Memories & Milestones stage displays full untruncated celebrant and couple names alongside secret 'Sign / Send a Card' and 'Record Goodwill Video' buttons (strictly hidden from the birthday celebrant and both anniversary partners) — once the first relative signs in or creates a standalone PartyPlatform account, every subsequent relative tapping either button is automatically routed straight into that same shared group card and 60-second goodwill video reel. For friendly daily competition, Creative Studio → Family Arcade (/arcade) hosts twelve mobile-optimised, responsive brain-teasing games — KinZip (connect numbered dots in order while filling every cell around walls), KinGrid (number deduction with inequality clues), KinWord (4x4 family & wordplay quartets), KinPulse (3D-tilted harmonic memory sequences), Wordie (5-letter daily word deduction with an adaptive virtual keyboard), Cheeseboard (LinkedIn 'Queens'-style territorial crown placement — clarified from traditional chess), Family Chess (classical 8x8 checkmate strategy with legal moves and bot play), Ayò Olópon (the revered Yorùbá intellectual board of kings with 12 hollows, 48 seeds, and authentic jẹ mẹ́rin captures), and Minesweeper (tactical 8x8 gem hunting &amp; safe pathfinding with mobile long-press flagging), KinMaths (timed mental arithmetic &amp; percentage sprints), KinGeo (geo-politics &amp; world affairs challenges with diplomatic briefs), and KinVault Royale (hybrid tactical vault game fusing 2× Power Shots, coordinate radar picks on a 6×6 Vault Grid, 5 Crown Collection Columns with row bonuses, a 7×7 Diamond Word Vault with 3-word Mega Lock, and an interactive 60fps physics orb-drop bonus round) — each backed by an always-accessible on-board 3-Step Quick Guide, symbol keys, live KinGrid row/column coaching & duplicate indicators, and interactive Prev/Next Step-by-Step Demos — with touch-first controls and responsive grids across phones, tablets, and desktops, shared daily seeds, live races against the ATG Algorithm Bot or a relative's ghost, Weekly & All-Time Family Cup league tables (with Connected Families toggle), 3D trophy showcases, automated victory replay videos, 'Beat My Score' share cards, and dynamic 'Best of the Family' crown badges displayed across the Family Tree, Feed, and Profile.",
            controller: "Reunion Organiser & Event Studio Lead",
            state: "MOMENT_PUBLISHED \u2192 EVENT_COORDINATED",
            db: "Reunion Schedule, Kinship Guest Tiers & Studio Sync Records",
            compliance: "Cross-Platform Cryptographic Handoff & Family Event Privacy"
        },
        {
            num: 6,
            title: "Stage 6: 3D Living FamChat, Voice/Video Calling & Real-Time Pusher Channels",
            route: "/kin-whispers",
            desc: "Private group and one-on-one artifact-anchored FamChat threads surfaced via an unmistakable 3D Spatial FamChat Pill in the top navigation bar, a 3D glowing mobile bottom-bar orb, an interactive 3D profile portal card, and an interactive WebGL 3D Heritage Cube inside the FamChat workspace — complete with grouped Instagram-style message bubbles, selectable chat backgrounds and colour themes, prominent Active now and Last seen status pills, 0ms optimistic message delivery, deferred background link preview hydration, inline video and multi-photo album rendering, instant read receipts, disappearing message timers, WebRTC voice and video calls with resilient signaling fallback, voice/media sharing, and a distinct FamChat alert experience.",
            controller: "Family Member / Circle Communicator",
            state: "EVENT_COORDINATED \u2192 REALTIME_CONNECTED",
            db: "Encrypted Family Messenger Channels",
            compliance: "Secure Web Push & Zero-Trace Ephemeral Caching"
        },
        {
            num: 7,
            title: "Stage 7: Cross-Generational Digital Photo Vault & Living Archives Studio",
            route: "/gallery",
            desc: "A centralised, high-resolution photo repository tagging relatives across generational albums, paired with Living Archives Studio (/family-studio) for stitching heirloom and reunion MP4 films, and Living Motion Photo-to-Video (directly inside the Family Post Feed, Photo Gallery cards & Lightbox, plus /family/living-heirloom & /member/emoji-studio) so solo portraits and family group photos genuinely come to life with subtle micro-expressions, slow cinematic push-in, silence-aware audio-envelope lip-sync, instant ~2s voice re-take & format reuse, 9:16 WhatsApp Story export (H.264 Main Level 3.1 + faststart), optional Warm Piano or Gentle Strings ambient music, burned-in captions, vintage photo colour restoration, and optional self-hosted GPU sidecar acceleration (ATG_VIDEO_SIDECAR_URL). Images are encrypted at rest (AES-256-CBC) to prevent unauthorised cloud exposure.",
            controller: "Family Archivist & Memory Custodian",
            state: "REALTIME_CONNECTED \u2192 MEMORY_SECURED",
            db: "Encrypted Media Vault & Heirloom Albums",
            compliance: "AES-256-CBC Memory Vault Cryptography"
        },
        {
            num: 8,
            title: "Stage 8: Autonomous Family Moderation, Kinship Tree Pruning & GDPR Vault",
            route: "/admin/members",
            desc: "Family elders and administrators manage access permissions, approve new member requests, prune tree duplicates, and execute full GDPR data export or right-to-be-forgotten requests.",
            controller: "Family Council Elder & Privacy Officer",
            state: "MEMORY_SECURED \u2192 HERITAGE_PRESERVED",
            db: "Member Permissions & GDPR Erasure Log",
            compliance: "UK GDPR Art. 17 Right to Erasure & Portability"
        }
    ];

    let currentStage = 1;

    function selectStage(num) {
        currentStage = num;
        updateStageUI();
    }

    function prevStage() {
        if (currentStage > 1) {
            currentStage--;
            updateStageUI();
        }
    }

    function nextStage() {
        if (currentStage < stages.length) {
            currentStage++;
            updateStageUI();
        }
    }

    function updateStageUI() {
        const s = stages[currentStage - 1];
        document.getElementById('currentStageBadge').innerText = `Stage ${s.num} of ${stages.length}`;
        document.getElementById('stageTitle').innerText = s.title;
        document.getElementById('stageRouteTag').innerText = s.route;
        document.getElementById('stageDescription').innerText = s.desc;
        document.getElementById('stageController').innerText = s.controller;
        document.getElementById('stageState').innerText = s.state;
        document.getElementById('stageDb').innerText = s.db;
        document.getElementById('stageCompliance').innerHTML = `<i class="fas fa-shield-alt me-1"></i> ${s.compliance}`;

        document.getElementById('prevStageBtn').disabled = (currentStage === 1);
        document.getElementById('nextStageBtn').disabled = (currentStage === stages.length);

        const pills = document.querySelectorAll('#stagePillsContainer .step-pill');
        pills.forEach((pill, idx) => {
            if (idx + 1 === currentStage) {
                pill.classList.add('active');
            } else {
                pill.classList.remove('active');
            }
        });
    }

    // Section 3: Journey Tab Switching
    function switchStateTab(tab) {
        document.querySelectorAll('#stateMachineTabs .nav-link').forEach(btn => btn.classList.remove('active'));
        const kinshipFlow = document.getElementById('kinshipStateFlow');
        const eventFlow = document.getElementById('eventStateFlow');
        if (tab === 'events') {
            document.querySelectorAll('#stateMachineTabs .nav-link')[1]?.classList.add('active');
            if (kinshipFlow) { kinshipFlow.classList.add('d-none'); kinshipFlow.classList.remove('d-flex'); }
            if (eventFlow) { eventFlow.classList.remove('d-none'); eventFlow.classList.add('d-flex'); }
        } else {
            document.querySelectorAll('#stateMachineTabs .nav-link')[0]?.classList.add('active');
            if (kinshipFlow) { kinshipFlow.classList.remove('d-none'); kinshipFlow.classList.add('d-flex'); }
            if (eventFlow) { eventFlow.classList.add('d-none'); eventFlow.classList.remove('d-flex'); }
        }
    }

    function simulateState(stateName) {
        document.querySelectorAll('.state-node').forEach(el => el.classList.remove('active-node'));
        if (stateName === 'RSVP_ACTIVE') {
            switchStateTab('events');
            const target = document.getElementById('node-RSVP_ACTIVE');
            if (target) target.classList.add('active-node');
        } else {
            switchStateTab('kinship');
            const target = document.getElementById('node-' + stateName);
            if (target) target.classList.add('active-node');
        }
    }
</script>
@endsection
