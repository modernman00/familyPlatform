@php
    $switcherUid = isset($_SESSION['id']) && is_scalar($_SESSION['id']) ? trim((string) $_SESSION['id']) : '';
    $switcherItems = [];
    $switcherActive = '';
    if ($switcherUid !== '') {
        try {
            $aud = (new \App\services\FamilyPostAudienceService())->resolveUserAudiences($switcherUid);
            $switcherItems = is_array($aud['items'] ?? null) ? $aud['items'] : [];
            $switcherActive = \App\controller\BaseController::getActiveFamilyCode($switcherUid);
        } catch (\Throwable) {
            $switcherItems = [];
        }
    }
@endphp
@if(count($switcherItems) > 1)
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-2 mb-3 rounded-4 border"
     style="background: #f8fafc; border-color: #e2e8f0 !important;"
     role="region"
     aria-label="Switch Active Family View">
    <span class="fw-semibold text-slate-700" style="font-size: 0.85rem; color: #334155;">
        <i class="bi bi-arrow-left-right me-1" aria-hidden="true"></i> Family View:
    </span>
    <div class="d-flex flex-nowrap align-items-center gap-2 overflow-x-auto">
        @foreach($switcherItems as $item)
            @php
                $itemCode = \App\controller\BaseController::normaliseFamilyCode((string) ($item['code'] ?? ''));
                $isActive = ($itemCode !== '' && $itemCode === $switcherActive);
                $itemLabel = (string) ($item['label'] ?? $itemCode);
            @endphp
            @if($itemCode !== '')
                <button type="button"
                        class="btn btn-sm fw-semibold px-3 rounded-pill d-inline-flex align-items-center gap-1 js-dual-family-switch"
                        data-family-code="{{ $itemCode }}"
                        data-spin="true"
                        aria-pressed="{{ $isActive ? 'true' : 'false' }}"
                        style="min-height: 44px; white-space: nowrap; flex-shrink: 0; transition: transform 0.15s ease; {{ $isActive ? 'background: #1e293b; color: #ffffff; border: 1px solid #1e293b;' : 'background: #ffffff; color: #1e293b; border: 1px solid #cbd5e1;' }}">
                    <span>{{ $itemLabel }}</span>
                    <span class="opacity-75">(#{{ $itemCode }})</span>
                </button>
            @endif
        @endforeach
    </div>
</div>
<script nonce="{{ csp_nonce($nonce ?? null) }}">
(function () {
    if (window.__fpDualFamilySwitcherBound) return;
    window.__fpDualFamilySwitcherBound = true;
    document.addEventListener('click', async function (e) {
        var btn = e.target.closest('.js-dual-family-switch');
        if (!btn || btn.getAttribute('aria-pressed') === 'true') return;
        var code = btn.getAttribute('data-family-code') || '';
        if (!code) return;
        if (window.ScoreTenantSpinner && typeof window.ScoreTenantSpinner.start === 'function') {
            window.ScoreTenantSpinner.start(btn);
        }
        btn.disabled = true;
        try {
            var csrfMeta = document.querySelector('meta[name="csrf-token"]');
            var csrf = (csrfMeta && csrfMeta.getAttribute('content')) || (@json((string)($_SESSION['token'] ?? '')));
            var res = await fetch('/api/family-code/switch-active', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf
                },
                body: JSON.stringify({ family_code: code, token: csrf })
            });
            if (res.ok) {
                window.location.reload();
                return;
            }
        } catch (err) {
            // Fall through to restore button state
        }
        btn.disabled = false;
        if (window.ScoreTenantSpinner && typeof window.ScoreTenantSpinner.stop === 'function') {
            window.ScoreTenantSpinner.stop(btn);
        }
    });
})();
</script>
@endif
