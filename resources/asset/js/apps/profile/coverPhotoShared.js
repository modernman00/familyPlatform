/**
 * Shared Cover Photo Helpers (CSRF, Toast, Position Math, Validation & Upload)
 * Used by both leftColumnCover.js (/profilePage) and seeProfile.js (/allMembers/seeProfile).
 */

export function getCoverCsrfToken() {
    if (typeof document === 'undefined') return '';
    return document.querySelector('meta[name="csrf-token"]')?.content
        || document.querySelector('input[name="token"]')?.value
        || '';
}

export function notifyCoverStatus(icon, title, text = '') {
    if (typeof Swal !== 'undefined' && typeof Swal.fire === 'function') {
        if (icon === 'success') {
            Swal.fire({ toast: true, position: 'top-end', icon, title, text, showConfirmButton: false, timer: 2000 });
        } else {
            Swal.fire({ icon, title, text, confirmButtonColor: '#a31621' });
        }
        return;
    }
    if (icon === 'error' && typeof alert === 'function') {
        alert(text || title);
    }
}

export function readCoverPos(el) {
    const parts = ((el && el.style && el.style.backgroundPosition) || '50% 50%').split(' ');
    return {
        x: parseFloat(parts[0]) || 50,
        y: parseFloat(parts[1] !== undefined ? parts[1] : parts[0]) || 50,
    };
}

export function clampCoverPos(x, y) {
    return {
        x: Math.max(0, Math.min(100, x)),
        y: Math.max(0, Math.min(100, y)),
    };
}

export function measureCoverOverflow(el, img) {
    const w = (el && el.clientWidth) || 800;
    const h = (el && el.clientHeight) || 300;
    const nw = (img && img.naturalWidth) || w;
    const nh = (img && img.naturalHeight) || h;
    const scale = Math.max(w / nw, h / nh);
    return {
        x: nw * scale - w,
        y: nh * scale - h,
    };
}

export function validateCoverImageFile(file) {
    if (!file) return { valid: false, title: 'No file', text: 'Please select an image file.' };
    if (!/^image\/(jpeg|png|webp|heic|heif)$/.test(file.type) && !/\.(jpe?g|png|webp|heic)$/i.test(file.name)) {
        return { valid: false, title: 'Unsupported file', text: 'Please choose a JPG, PNG, WebP or HEIC photo.' };
    }
    if (file.size > 10 * 1024 * 1024) {
        return { valid: false, title: 'File too large', text: 'Cover photos must be 10 MB or smaller.' };
    }
    return { valid: true };
}

export async function postCoverRequest(endpoint, body) {
    const token = getCoverCsrfToken();
    if (token && !body.has('token')) {
        body.append('token', token);
    }
    const res = await fetch(endpoint, {
        method: 'POST',
        body,
        headers: Object.assign(
            { 'X-Requested-With': 'XMLHttpRequest' },
            token ? { 'X-CSRF-TOKEN': token } : {}
        ),
    });
    const json = await res.json().catch(() => ({}));
    if (!res.ok) {
        throw new Error(json.message || json.error || 'Something went wrong. Please try again.');
    }
    return json.message || {};
}
