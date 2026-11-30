@php
    $tnId = 'thenNowTimeline_' . substr(md5((string)($memberId ?? '') . ($tnSuffix ?? '')), 0, 8);
@endphp
<section id="thenNowSection" data-tn-id="{{ $tnId }}" data-member-id="{{ e((string)($memberId ?? '')) }}" class="then-now-timeline card border-0 shadow-sm mb-4 d-none" aria-label="Then and Now photos"
         style="border-radius: 20px; background-color: var(--card-bg, #ffffff); scroll-margin-top: 80px;">
    <div class="card-body px-3 px-sm-4 py-3">
        <h3 class="h5 fw-bold mb-1" style="font-size: 1.05rem;"><i class="bi bi-hourglass-split me-1" style="color:#b8202c;"></i> {{ __('profile.then_and_now', 'Then & Now') }}</h3>
        <p class="mb-3" style="font-size: 0.875rem; color: var(--text-muted-aa, #475569); line-height: 1.5;">Before and after photos {{ !empty($memberName) ? 'of ' . e($memberName) : '' }} from the family feed.</p>
        <div class="then-now-timeline__list d-flex gap-3 overflow-auto pb-1" role="region" aria-label="Then and Now timeline"></div>
        <div class="then-now-empty-state text-center py-3 d-none" id="thenNowEmptyState">
            <p class="mb-2" style="font-size: 0.875rem; color: var(--text-muted-aa, #475569);">No Then &amp; Now comparisons yet.</p>
            <button type="button" class="btn btn-sm text-white rounded-pill px-3 py-1.5 fw-semibold d-inline-flex align-items-center gap-1 shadow-sm"
                    style="background-color: var(--primary-color, #a31621); color: #ffffff !important; border: none; font-size: 0.85rem; min-height: 44px;"
                    data-bs-toggle="modal" data-bs-target="#postModal"
                    onclick="setTimeout(function () { if (window.__openThenNow) window.__openThenNow(''); }, 0)">
                <i class="bi bi-plus-circle-fill text-warning"></i> Add Then &amp; Now
            </button>
        </div>
    </div>
</section>

@includeIf('member.modals.thenNowComparisonModal')

