/**
 * Unified Personal Profile (seeProfile) — Lightbox, Cover Photo & Self-Edit Avatar Module
 * Extracted from getProfile.blade.php into Vite for long-term caching.
 */
import {
    clampCoverPos,
    getCoverCsrfToken,
    measureCoverOverflow,
    notifyCoverStatus,
    readCoverPos,
} from './coverPhotoShared';

export function initSeeProfile() {
    if (typeof document === 'undefined') return;
    if (!document.getElementById('see-profile-bootstrap')) return;

        const _spEl = document.getElementById('see-profile-bootstrap');
let _spBoot = {};
if (_spEl) {
    try { _spBoot = JSON.parse(_spEl.textContent || '{}'); } catch (_) { _spBoot = {}; }
}
const seeProfilePublicPhotos = Array.isArray(_spBoot.publicPhotos) ? _spBoot.publicPhotos : [];

        function getSafeSeeProfileImgUrl(img) {
            if (!img || typeof img !== 'string') return '';
            let clean = img.trim();
            if (clean.startsWith('http://') || clean.startsWith('https://') || clean.startsWith('blob:') || clean.startsWith('data:')) {
                return clean;
            }
            const parts = clean.split(/[/\\]/);
            const basename = parts[parts.length - 1];
            return '/resources/images/post/' + encodeURIComponent(basename);
        }

        window.openSeeProfileLightbox = function openSeeProfileLightbox(index) {
            if (!seeProfilePublicPhotos || index < 0 || index >= seeProfilePublicPhotos.length) return;
            const photo = seeProfilePublicPhotos[index];
            const modal = document.getElementById('seeProfileLightbox');
            const img = document.getElementById('seeProfileLightboxImg');
            const caption = document.getElementById('seeProfileLightboxCaption');

            if (modal && img) {
                img.src = getSafeSeeProfileImgUrl(photo.img);
                if (caption) {
                    caption.textContent = photo.caption || (photo.created_at ? 'Posted on ' + photo.created_at : '');
                }
                modal.classList.add('active');
            }
        }

        window.closeSeeProfileLightbox = function closeSeeProfileLightbox(e) {
            if (e && e.target && e.target.tagName === 'IMG') return;
            const modal = document.getElementById('seeProfileLightbox');
            if (modal) modal.classList.remove('active');
        }

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                const modal = document.getElementById('seeProfileLightbox');
                if (modal) modal.classList.remove('active');
            }
        });

        /* ── seeProfile Cover Photo Management & Adjustment ── */
        (function() {
            const memberId = String(_spBoot.memberId || '');
            const canEdit = Boolean(_spBoot.canEditCover);
            if (!canEdit) return;

            let adjust = null;
            const seeCoverCsrf = getCoverCsrfToken;
            const seeCoverNotify = notifyCoverStatus;
            const readPos = readCoverPos;
            const measureOverflow = measureCoverOverflow;

            function applySeeCover(url, pos) {
                const hero = document.getElementById('seeProfileHero');
                const heroBg = document.getElementById('seeProfileHeroBg');
                const hasUrl = Boolean(url);
                if (hero) {
                    hero.classList.toggle('has-cover', hasUrl);
                    hero.style.backgroundImage = hasUrl ? `url("${url}")` : '';
                    hero.style.backgroundPosition = hasUrl ? (pos ? `${pos.x}% ${pos.y}%` : '50% 50%') : '';
                }
                if (heroBg) {
                    heroBg.style.backgroundImage = hasUrl ? `url("${url}")` : '';
                    heroBg.style.backgroundPosition = hasUrl ? (pos ? `${pos.x}% ${pos.y}%` : '50% 50%') : '';
                }

                // Update controls dynamically
                const controls = document.getElementById('seeProfileCoverControls');
                if (controls) {
                    if (hasUrl) {
                        controls.innerHTML = `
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
                        `;
                    } else {
                        controls.innerHTML = `
                            <button type="button" class="btn-see-cover-control" id="seeProfileCoverAddBtn" onclick="seeProfileCoverAction('change', event)" title="Add cover photo">
                                <i class="bi bi-image me-1"></i> Add Cover Photo
                            </button>
                        `;
                    }
                }
            }

            function setPos(el, x, y) {
                const c = clampCoverPos(x, y);
                const posStr = `${c.x.toFixed(1)}% ${c.y.toFixed(1)}%`;
                el.style.backgroundPosition = posStr;
                const hero = document.getElementById('seeProfileHero');
                if (hero) hero.style.backgroundPosition = posStr;
            }

            function onPointerDown(e) {
                if (!adjust || e.target.closest('button')) return;
                e.preventDefault();
                adjust.drag = {
                    startX: e.clientX,
                    startY: e.clientY,
                    from: readPos(adjust.target)
                };
                adjust.hero.setPointerCapture(e.pointerId);
                adjust.hero.classList.add('is-dragging');
            }

            function onPointerMove(e) {
                if (!adjust || !adjust.drag) return;
                const o = adjust.overflow;
                const d = adjust.drag;
                const x = o.x > 0 ? d.from.x - ((e.clientX - d.startX) / o.x) * 100 : 50;
                const y = o.y > 0 ? d.from.y - ((e.clientY - d.startY) / o.y) * 100 : 50;
                setPos(adjust.target, x, y);
            }

            function onPointerUp(e) {
                if (!adjust || !adjust.drag) return;
                adjust.drag = null;
                adjust.hero.classList.remove('is-dragging');
                try { adjust.hero.releasePointerCapture(e.pointerId); } catch (_) {}
            }

            function onKey(e) {
                if (!adjust) return;
                const step = e.shiftKey ? 10 : 2;
                const p = readPos(adjust.target);
                const map = {
                    ArrowUp: [0, step],
                    ArrowDown: [0, -step],
                    ArrowLeft: [step, 0],
                    ArrowRight: [-step, 0]
                };
                if (e.key === 'Escape') {
                    e.preventDefault();
                    window.endSeeProfileCoverAdjust(false);
                    return;
                }
                if (e.key === 'Enter') {
                    e.preventDefault();
                    window.endSeeProfileCoverAdjust(true);
                    return;
                }
                if (!map[e.key]) return;
                e.preventDefault();
                setPos(adjust.target, p.x + map[e.key][0], p.y + map[e.key][1]);
            }

            function closeCoverMenu() {
                const menu = document.getElementById('seeProfileCoverDropdown');
                if (menu) menu.classList.add('d-none');
                document.removeEventListener('pointerdown', onOutsideMenu, true);
                document.removeEventListener('keydown', onMenuKey, true);
            }

            function onOutsideMenu(e) {
                if (!e.target.closest('#seeProfileCoverDropdown') && !e.target.closest('#seeProfileCoverMenuBtn')) {
                    closeCoverMenu();
                }
            }

            function onMenuKey(e) {
                if (e.key === 'Escape') closeCoverMenu();
            }

            window.toggleSeeProfileCoverMenu = function(e) {
                if (e) { e.preventDefault(); e.stopPropagation(); }
                const menu = document.getElementById('seeProfileCoverDropdown');
                if (!menu) return;
                if (!menu.classList.contains('d-none')) {
                    closeCoverMenu();
                    return;
                }
                menu.classList.remove('d-none');
                setTimeout(() => {
                    document.addEventListener('pointerdown', onOutsideMenu, true);
                    document.addEventListener('keydown', onMenuKey, true);
                }, 0);
            };

            window.seeProfileCoverAction = function(action, e) {
                if (e) { e.preventDefault(); e.stopPropagation(); }
                closeCoverMenu();
                if (action === 'adjust') {
                    window.startSeeProfileCoverAdjust();
                } else if (action === 'change') {
                    document.getElementById('seeCoverInput')?.click();
                } else if (action === 'remove') {
                    window.removeSeeProfileCover();
                }
            };

            window.startSeeProfileCoverAdjust = function(e) {
                if (e) { e.preventDefault(); e.stopPropagation(); }
                closeCoverMenu();
                const hero = document.getElementById('seeProfileHero');
                const heroBg = document.getElementById('seeProfileHeroBg');
                if (!hero || !heroBg || adjust) return;

                const bgStyle = heroBg.style.backgroundImage || hero.style.backgroundImage || '';
                const match = bgStyle.match(/url\(["']?(.*?)["']?\)/);
                const src = match ? match[1] : '';
                if (!src) return;

                const img = new Image();
                img.onload = function() {
                    adjust = {
                        hero: hero,
                        target: heroBg,
                        original: heroBg.style.backgroundPosition || hero.style.backgroundPosition || '50% 50%',
                        overflow: measureOverflow(hero, img),
                        drag: null
                    };

                    hero.classList.add('is-adjusting');
                    document.getElementById('seeProfileCoverControls')?.classList.add('d-none');
                    document.getElementById('seeProfileCoverAdjustBar')?.classList.remove('d-none');

                    hero.addEventListener('pointerdown', onPointerDown);
                    hero.addEventListener('pointermove', onPointerMove);
                    hero.addEventListener('pointerup', onPointerUp);
                    hero.addEventListener('pointercancel', onPointerUp);
                    window.addEventListener('keydown', onKey);
                };
                img.src = src;
            };

            window.endSeeProfileCoverAdjust = async function(save) {
                if (!adjust) return;
                const hero = adjust.hero;
                const heroBg = adjust.target;
                const original = adjust.original;

                hero.removeEventListener('pointerdown', onPointerDown);
                hero.removeEventListener('pointermove', onPointerMove);
                hero.removeEventListener('pointerup', onPointerUp);
                hero.removeEventListener('pointercancel', onPointerUp);
                window.removeEventListener('keydown', onKey);

                hero.classList.remove('is-adjusting', 'is-dragging');
                document.getElementById('seeProfileCoverAdjustBar')?.classList.add('d-none');
                document.getElementById('seeProfileCoverControls')?.classList.remove('d-none');

                const saveBtn = document.getElementById('seeCoverSaveBtn');

                if (!save) {
                    heroBg.style.backgroundPosition = original;
                    hero.style.backgroundPosition = original;
                    adjust = null;
                    return;
                }

                const pos = readPos(heroBg);
                adjust = null;

                if (saveBtn) {
                    saveBtn.disabled = true;
                    saveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Saving...';
                }

                try {
                    const token = seeCoverCsrf();
                    const body = new FormData();
                    body.append('x', String(Math.round(pos.x)));
                    body.append('y', String(Math.round(pos.y)));
                    body.append('memberId', memberId);
                    if (token) body.append('token', token);

                    const res = await fetch('/member/profilePage/coverImg/position', {
                        method: 'POST',
                        body: body,
                        headers: Object.assign({ 'X-Requested-With': 'XMLHttpRequest' }, token ? { 'X-CSRF-TOKEN': token } : {})
                    });
                    const json = await res.json().catch(() => ({}));
                    if (!res.ok) throw new Error(json.message || json.error || 'Could not save cover position.');

                    seeCoverNotify('success', 'Cover position saved');
                } catch (err) {
                    heroBg.style.backgroundPosition = original;
                    hero.style.backgroundPosition = original;
                    seeCoverNotify('error', 'Could not save position', err.message);
                } finally {
                    if (saveBtn) {
                        saveBtn.disabled = false;
                        saveBtn.innerHTML = 'Save';
                    }
                }
            };

            window.handleSeeProfileCoverUpload = async function(input) {
                const file = input && input.files && input.files[0];
                if (!file) return;

                if (!/^image\/(jpeg|png|webp|heic|heif)$/.test(file.type) && !/\.(jpe?g|png|webp|heic)$/i.test(file.name)) {
                    seeCoverNotify('warning', 'Unsupported file', 'Please choose a JPG, PNG, WebP or HEIC photo.');
                    input.value = '';
                    return;
                }
                if (file.size > 10 * 1024 * 1024) {
                    seeCoverNotify('warning', 'File too large', 'Cover photos must be 10 MB or smaller.');
                    input.value = '';
                    return;
                }

                const hero = document.getElementById('seeProfileHero');
                const previousBg = hero ? hero.style.backgroundImage : '';
                const previewUrl = URL.createObjectURL(file);
                applySeeCover(previewUrl);

                if (hero) hero.classList.add('is-uploading');

                try {
                    const token = seeCoverCsrf();
                    const body = new FormData();
                    body.append('coverImageFile', file);
                    body.append('memberId', memberId);
                    if (token) body.append('token', token);

                    const res = await fetch('/member/profilePage/coverImg', {
                        method: 'POST',
                        body: body,
                        headers: Object.assign({ 'X-Requested-With': 'XMLHttpRequest' }, token ? { 'X-CSRF-TOKEN': token } : {})
                    });
                    const json = await res.json().catch(() => ({}));
                    if (!res.ok) throw new Error(json.message || json.error || 'Cover photo upload failed.');

                    const data = json.message || {};
                    const finalUrl = data.coverUrl || previewUrl;
                    applySeeCover(finalUrl);
                    seeCoverNotify('success', 'Cover photo updated');

                    setTimeout(() => {
                        window.startSeeProfileCoverAdjust();
                    }, 200);
                } catch (err) {
                    applySeeCover(previousBg.replace(/^url\(["']?/, '').replace(/["']?\)$/, ''));
                    seeCoverNotify('error', 'Upload failed', err.message);
                } finally {
                    if (hero) hero.classList.remove('is-uploading');
                    URL.revokeObjectURL(previewUrl);
                    input.value = '';
                }
            };

            window.removeSeeProfileCover = async function() {
                if (!confirm('Are you sure you want to remove your cover photo?')) return;
                try {
                    const token = seeCoverCsrf();
                    const body = new FormData();
                    body.append('memberId', memberId);
                    if (token) body.append('token', token);

                    const res = await fetch('/member/profilePage/coverImg/remove', {
                        method: 'POST',
                        body: body,
                        headers: Object.assign({ 'X-Requested-With': 'XMLHttpRequest' }, token ? { 'X-CSRF-TOKEN': token } : {})
                    });
                    const json = await res.json().catch(() => ({}));
                    if (!res.ok) throw new Error(json.message || json.error || 'Could not remove cover photo.');

                    applySeeCover('');
                    seeCoverNotify('success', 'Cover photo removed');
                } catch (err) {
                    seeCoverNotify('error', 'Could not remove cover', err.message);
                }
            };
        })();

window.triggerDirectAvatarFileSelect = window.triggerDirectAvatarFileSelect || function(e) {
    if (e) {
        e.preventDefault();
        e.stopPropagation();
    }
    const input = document.getElementById('directAvatarUploadInput');
    if (input) input.click();
};

window.handleDirectAvatarUpload = window.handleDirectAvatarUpload || async function(input) {
    if (!input || !input.files || input.files.length === 0) return;
    const file = input.files[0];
    if (!file || !file.type.startsWith('image/')) {
        input.value = '';
        return;
    }
    if (file.size > 10 * 1024 * 1024) {
        input.value = '';
        return;
    }

    const reader = new FileReader();
    reader.onload = function(e) {
        const previewUrl = e.target.result;
        document.querySelectorAll('.avatar.profileImg, .profile-avatar, #profilePreview, #pfViewerThumb, #pfViewerMainImg').forEach((img) => {
            img.src = previewUrl;
        });
    };
    reader.readAsDataURL(file);

    const formData = new FormData();
    formData.append('img', file);
    const uid = document.querySelector('meta[name="user-id"]')?.content || '';
    if (uid) formData.append('id', uid);
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    if (csrfToken) formData.append('token', csrfToken);

    try {
        const response = await fetch('/member/profilePage/editProfile', {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {})
            }
        });
        const result = await response.json().catch(() => ({}));
        if (response.ok) {
            const nextAvatar = result.avatar || result.img || '';
            if (nextAvatar) {
                window.dispatchEvent(new CustomEvent('fp:profile-updated', { detail: { avatar: nextAvatar } }));
            }
        }
    } finally {
        input.value = '';
    }
};


}

if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initSeeProfile);
    } else {
        initSeeProfile();
    }
}
