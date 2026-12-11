@extends('layouts.profileBase')
@section('title', 'Family & Members')
@section('data-page-id', 'allMembers')
@push('styles')
    <link rel="stylesheet" href="/public/css/showMembers.css?v={{ time() }}">
@endpush
@section('content')
<div class="container py-4">

    @php
        $connectedCountLabel = isset($connectedMemberCount) && (int)$connectedMemberCount >= 0
            ? number_format((int)$connectedMemberCount)
            : '&mdash;';
        $sameFamilyCountLabel = isset($sameFamilyCount) && (int)$sameFamilyCount >= 0
            ? number_format((int)$sameFamilyCount)
            : '&mdash;';
        $connectedKinCountLabel = isset($connectedKinCount) && (int)$connectedKinCount >= 0
            ? number_format((int)$connectedKinCount)
            : '&mdash;';
    @endphp
    <!-- Google Stitch Hero Header -->
    <div class="members-header-stitch">
        <div class="row align-items-center">
            <div class="col-lg-7 mb-4 mb-lg-0">
                <div class="stitch-hero-badge mb-3">
                    <i class="bi bi-people-fill text-warning"></i> Global Kinship Network
                </div>
                <h1 class="display-6 fw-bold text-white mb-2" style="letter-spacing: -0.02em;">Family</h1>
                <p class="text-white-50 mb-4" style="font-size: 1.05rem; max-width: 520px; line-height: 1.5;">
                    Stay seamlessly connected with your household, extended lineage, and connected relatives across the globe.
                </p>
                <div class="d-flex flex-wrap gap-2">
                    <a href="/familyStudio" class="btn btn-light fw-bold text-primary px-3 px-sm-4 py-2" style="border-radius: 12px; min-height: 44px; font-size: 0.9rem; box-shadow: 0 4px 12px rgba(0,0,0,0.15);">
                        <i class="bi bi-stars text-warning me-1"></i> Tree Studio
                    </a>
                    <a href="/organogram?mode=canvas" class="btn btn-outline-light fw-bold px-3 px-sm-4 py-2" style="border-radius: 12px; min-height: 44px; font-size: 0.9rem;">
                        <i class="bi bi-diagram-3-fill me-1"></i> Interactive Tree
                    </a>
                </div>
            </div>

            <!-- Stats Grid -->
            <div class="col-lg-5">
                <div class="row g-2">
                    <div class="col-6">
                        <div class="stat-badge-card">
                            <div class="stat-badge-val" id="memberCountDisplay" aria-busy="true">{!! $connectedCountLabel !!}</div>
                            <div class="stat-badge-lbl">All Connected</div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="stat-badge-card">
                            <div class="stat-badge-val" id="sameFamilyStatDisplay" aria-busy="true">{!! $sameFamilyCountLabel !!}</div>
                            <div class="stat-badge-lbl">Family (Same Code)</div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="stat-badge-card">
                            <div class="stat-badge-val" id="connectedKinStatDisplay" aria-busy="true">{!! $connectedKinCountLabel !!}</div>
                            <div class="stat-badge-lbl">Connected Kin</div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="stat-badge-card">
                            <div class="stat-badge-val"><i class="bi bi-shield-lock-fill" style="color:#fff"></i> Code-Locked</div>
                            <div class="stat-badge-lbl">Tree &amp; Contacts</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Alert / Notification Loader -->
    @include('partials.loader', ['notificationId' => 'allMembers', 'loaderId' => 'allMembersGlobalLoader'])

    <!-- Google Stitch Filter & Search Toolbar -->
    <div class="members-toolbar-stitch">
        <div class="filter-nav-pills" id="memberFilterPills">
            <button type="button" class="filter-pill-btn active" data-filter="all">
                <i class="bi bi-grid-fill me-1"></i> All Connected (<span id="memberCount" aria-busy="true">{!! $connectedCountLabel !!}</span>)
            </button>
            <button type="button" class="filter-pill-btn" data-filter="family">
                <i class="bi bi-house-heart-fill me-1"></i> Same Family (<span id="sameFamilyCount" aria-busy="true">{!! $sameFamilyCountLabel !!}</span>)
            </button>
            <button type="button" class="filter-pill-btn" data-filter="connected">
                <i class="bi bi-link-45deg me-1"></i> Connected Kin (<span id="connectedKinCount" aria-busy="true">{!! $connectedKinCountLabel !!}</span>)
            </button>
            <button type="button" class="filter-pill-btn" data-filter="explore">
                <i class="bi bi-globe2 me-1"></i> Explore Network
            </button>
        </div>

        <div class="position-relative">
            <i class="bi bi-search position-absolute top-50 translate-middle-y text-muted ms-3" style="font-size: 0.85rem;"></i>
            <input class="search-input-stitch" type="search" placeholder="Search members by name, email or mobile..." aria-label="Search" id="searchFamily" name="searchFamily">
        </div>
    </div>

    <!-- Loading Indicator / Skeleton -->
    <div id="setLoader" class="loader my-5 mx-auto"></div>

    <!-- Connected Kin Privacy Transparency Callout -->
    <div id="connectedKinPrivacyBanner" class="alert d-none align-items-start gap-3 p-3 mb-4 rounded-4 shadow-sm border" style="background: rgba(238, 242, 255, 0.85); border-color: rgba(165, 180, 252, 0.6) !important; color: #1e1b4b;" role="status">
        <div class="d-flex align-items-center justify-content-center flex-shrink-0 rounded-circle text-primary" style="width: 36px; height: 36px; min-width: 36px; min-height: 36px; background: rgba(99, 102, 241, 0.15);">
            <i class="bi bi-shield-lock-fill fs-5"></i>
        </div>
        <div class="flex-grow-1" style="font-size: 0.85rem; line-height: 1.45;">
            <div class="fw-bold mb-0.5" style="font-size: 0.9rem;">What Connected Kin Can &amp; Cannot Access</div>
            <div>
                <strong>Connected Kin</strong> are approved relatives or in-laws holding a different family code. They can view your profile, send direct messages, and see general posts shared with <em>All Family Circles &amp; Connected Kin</em>. 
                Your <strong>Family Tree</strong>, confidential contact numbers, and lineage-specific posts (Birth or Married family only) remain strictly private and locked to members sharing your family code.
            </div>
        </div>
    </div>

    <p id="searchHidden" class="d-none"></p>

    <!-- Members Grid Container -->
    <div class="members-grid-stitch membersGrid" id="allMembers"></div>

</div>
@php
    $currentUserFamCodes = [];
    if (!empty($_SESSION['id'])) {
        try {
            $fcData = \App\model\AllMembersData::getFamCode((string)$_SESSION['id']);
            $rawCodes = $fcData['famCode'] ?? [];
            if (!is_array($rawCodes)) {
                $rawCodes = $rawCodes !== '' ? [$rawCodes] : [];
            }
            foreach ($rawCodes as $rc) {
                $clean = strtoupper(trim(ltrim((string)$rc, '#')));
                if ($clean !== '' && !in_array($clean, $currentUserFamCodes, true)) {
                    $currentUserFamCodes[] = $clean;
                }
            }
        } catch (\Throwable $e) {
            $currentUserFamCodes = [];
        }
    }
@endphp
<script nonce="{{ csp_nonce($nonce ?? null) }}">
    window.__FP_USER_FAM_CODES__ = @json($currentUserFamCodes);
</script>
@endsection
