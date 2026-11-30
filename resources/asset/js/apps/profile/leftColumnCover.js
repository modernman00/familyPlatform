/**
 * Left Column Cover Photo & Scroll Helpers (extracted from leftColumn.blade.php into Vite)
 */
import {
    clampCoverPos,
    measureCoverOverflow,
    notifyCoverStatus,
    postCoverRequest,
    readCoverPos,
    validateCoverImageFile,
} from './coverPhotoShared';
            window.scrollToProfileWidget = function(targetId, modalFallbackId) {
                var target = document.getElementById(targetId);
                if (target && target.classList.contains('d-none')) {
                    target.classList.remove('d-none');
                }
                if (target && target.offsetParent !== null) {
                    target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    target.classList.add('highlight-section-pulse');
                    setTimeout(function() {
                        target.classList.remove('highlight-section-pulse');
                    }, 2500);
                    return false;
                }
                if (modalFallbackId) {
                    var modalEl = document.getElementById(modalFallbackId);
                    if (modalEl && window.bootstrap && window.bootstrap.Modal) {
                        var bsModal = window.bootstrap.Modal.getOrCreateInstance(modalEl);
                        bsModal.show();
                        return false;
                    }
                }
                if (target) {
                    target.classList.remove('d-none');
                    target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    target.classList.add('highlight-section-pulse');
                    setTimeout(function() {
                        target.classList.remove('highlight-section-pulse');
                    }, 2500);
                }
                return false;
            };

            // ── Cover photo (shared-lib FileUploader pipeline via /member/profilePage/coverImg) ──
            (function() {
                const coverNotify = notifyCoverStatus;
                const readPos = readCoverPos;
                const measureOverflow = measureCoverOverflow;
                const postCover = postCoverRequest;
                function applyCover(url, pos) {
                    var band = document.getElementById('profileCoverPhoto');
                    if (!band) return;
                    band.classList.toggle('has-cover', !!url);
                    band.style.backgroundImage = url ? 'url("' + url + '")' : '';
                    band.style.backgroundPosition = url ? (pos ? pos.x + '% ' + pos.y + '%' : '50% 50%') : '';
                    document.getElementById('coverPhotoAddHint')?.classList.toggle('d-none', !!url);
                    band.setAttribute('aria-label', url ? 'Edit cover photo' : 'Add cover photo');
                }
                // ── Reposition: drag (pointer) or arrow keys moves background-position; Save persists it ──
                var adjust = null;
                function setPos(band, x, y) {
                    const c = clampCoverPos(x, y);
                    band.style.backgroundPosition = c.x.toFixed(1) + '% ' + c.y.toFixed(1) + '%';
                }
                function onPointerDown(e) {
                    if (!adjust || e.target.closest('button')) return;
                    e.preventDefault();
                    adjust.drag = { startX: e.clientX, startY: e.clientY, from: readPos(adjust.band) };
                    adjust.band.setPointerCapture(e.pointerId);
                    adjust.band.classList.add('is-dragging');
                }
                function onPointerMove(e) {
                    if (!adjust || !adjust.drag) return;
                    var o = adjust.overflow, d = adjust.drag;
                    // Dragging the photo down reveals more of its top → percentage goes down
                    var x = o.x > 0 ? d.from.x - ((e.clientX - d.startX) / o.x) * 100 : 50;
                    var y = o.y > 0 ? d.from.y - ((e.clientY - d.startY) / o.y) * 100 : 50;
                    setPos(adjust.band, x, y);
                }
                function onPointerUp(e) {
                    if (!adjust || !adjust.drag) return;
                    adjust.drag = null;
                    adjust.band.classList.remove('is-dragging');
                    try { adjust.band.releasePointerCapture(e.pointerId); } catch (_) {}
                }
                function onKey(e) {
                    if (!adjust) return;
                    var step = e.shiftKey ? 10 : 2, p = readPos(adjust.band);
                    var map = { ArrowUp: [0, step], ArrowDown: [0, -step], ArrowLeft: [step, 0], ArrowRight: [-step, 0] };
                    if (e.key === 'Escape') { e.preventDefault(); window.endCoverAdjust(false); return; }
                    if (e.key === 'Enter') { e.preventDefault(); window.endCoverAdjust(true); return; }
                    if (!map[e.key]) return;
                    e.preventDefault();
                    setPos(adjust.band, p.x + map[e.key][0], p.y + map[e.key][1]);
                }

                // ── Tap-to-edit menu (keeps the photo itself free of overlays) ──
                function closeCoverMenu() {
                    document.getElementById('coverPhotoMenu')?.classList.add('d-none');
                    document.removeEventListener('pointerdown', onOutsideMenu, true);
                    document.removeEventListener('keydown', onMenuKey, true);
                }
                function onOutsideMenu(e) {
                    if (!e.target.closest('#coverPhotoMenu')) closeCoverMenu();
                }
                function onMenuKey(e) {
                    if (e.key === 'Escape') { closeCoverMenu(); document.getElementById('profileCoverPhoto')?.focus(); }
                }
                window.openCoverMenu = function(e) {
                    var band = document.getElementById('profileCoverPhoto');
                    if (!band || adjust) return;
                    if (e && e.target && e.target.closest && e.target.closest('#coverPhotoMenu, #coverAdjustBar')) return;
                    if (e) e.preventDefault();
                    if (!band.classList.contains('has-cover')) {
                        document.getElementById('coverPhotoInput')?.click();
                        return;
                    }
                    var menu = document.getElementById('coverPhotoMenu');
                    if (!menu) return;
                    if (!menu.classList.contains('d-none')) { closeCoverMenu(); return; }
                    menu.classList.remove('d-none');
                    menu.querySelector('button')?.focus({ preventScroll: true });
                    // Defer so the opening tap doesn't immediately close it
                    setTimeout(function() {
                        document.addEventListener('pointerdown', onOutsideMenu, true);
                        document.addEventListener('keydown', onMenuKey, true);
                    }, 0);
                };
                window.coverMenuAction = function(action, e) {
                    if (e) { e.preventDefault(); e.stopPropagation(); }
                    closeCoverMenu();
                    if (action === 'change') document.getElementById('coverPhotoInput')?.click();
                    if (action === 'adjust') window.startCoverAdjust();
                    if (action === 'remove') window.removeProfileCover();
                };

                window.startCoverAdjust = function() {
                    var band = document.getElementById('profileCoverPhoto');
                    if (!band || !band.classList.contains('has-cover') || adjust) return;
                    var src = (band.style.backgroundImage.match(/url\(["']?(.*?)["']?\)/) || [])[1];
                    if (!src) return;
                    var img = new Image();
                    img.onload = function() {
                        adjust = { band: band, original: band.style.backgroundPosition, overflow: measureOverflow(band, img), drag: null };
                        band.classList.add('is-adjusting');
                        band.setAttribute('tabindex', '0');
                        band.setAttribute('aria-label', 'Cover photo position. Use arrow keys to move, Enter to save, Escape to cancel.');
                        document.getElementById('coverAdjustBar')?.classList.remove('d-none');
                        band.addEventListener('pointerdown', onPointerDown);
                        band.addEventListener('pointermove', onPointerMove);
                        band.addEventListener('pointerup', onPointerUp);
                        band.addEventListener('pointercancel', onPointerUp);
                        band.addEventListener('keydown', onKey);
                        band.focus({ preventScroll: true });
                    };
                    img.src = src;
                };

                window.endCoverAdjust = async function(save) {
                    if (!adjust) return;
                    var band = adjust.band, original = adjust.original;
                    band.removeEventListener('pointerdown', onPointerDown);
                    band.removeEventListener('pointermove', onPointerMove);
                    band.removeEventListener('pointerup', onPointerUp);
                    band.removeEventListener('pointercancel', onPointerUp);
                    band.removeEventListener('keydown', onKey);
                    band.classList.remove('is-adjusting', 'is-dragging');
                    band.removeAttribute('tabindex');
                    band.removeAttribute('aria-label');
                    document.getElementById('coverAdjustBar')?.classList.add('d-none');
                    adjust = null;

                    if (!save) { band.style.backgroundPosition = original; return; }
                    var p = readPos(band);
                    try {
                        var body = new FormData();
                        body.append('x', String(Math.round(p.x)));
                        body.append('y', String(Math.round(p.y)));
                        await postCover('/member/profilePage/coverImg/position', body);
                        coverNotify('success', 'Cover position saved');
                    } catch (err) {
                        band.style.backgroundPosition = original;
                        coverNotify('error', 'Could not save position', err.message);
                    }
                };

                window.handleProfileCoverUpload = async function(input) {
                    var file = input && input.files && input.files[0];
                    if (!file) return;
                    var band = document.getElementById('profileCoverPhoto');
                    var previousBg = band ? band.style.backgroundImage : '';
                    var hadCover = band ? band.classList.contains('has-cover') : false;

                    var check = validateCoverImageFile(file);
                    if (!check.valid) {
                        coverNotify('warning', check.title, check.text);
                        input.value = '';
                        return;
                    }

                    // Optimistic local preview while the upload runs
                    var previewUrl = URL.createObjectURL(file);
                    applyCover(previewUrl);
                    if (band) band.classList.add('is-uploading');

                    try {
                        var body = new FormData();
                        body.append('coverImageFile', file);
                        var data = await postCover('/member/profilePage/coverImg', body);
                        applyCover(data.coverUrl || previewUrl);
                        coverNotify('success', 'Cover photo updated', '');
                        // Let the member frame the new photo straight away
                        if (data.coverUrl) window.startCoverAdjust();
                    } catch (err) {
                        if (band) {
                            band.style.backgroundImage = previousBg;
                            band.classList.toggle('has-cover', hadCover);
                        }
                        document.getElementById('coverPhotoAddHint')?.classList.toggle('d-none', hadCover);
                        coverNotify('error', 'Upload failed', err.message);
                    } finally {
                        if (band) band.classList.remove('is-uploading');
                        URL.revokeObjectURL(previewUrl);
                        input.value = '';
                    }
                };

                window.removeProfileCover = async function() {
                    try {
                        await postCover('/member/profilePage/coverImg/remove', new FormData());
                        applyCover(null);
                        coverNotify('success', 'Cover photo removed');
                    } catch (err) {
                        coverNotify('error', 'Could not remove cover', err.message);
                    }
                };
            })();

            window.triggerDirectAvatarFileSelect = function(e) {
                if (e) {
                    e.preventDefault();
                    e.stopPropagation();
                }
                var input = document.getElementById('directAvatarUploadInput');
                if (input) {
                    input.click();
                }
            };

            window.handleDirectAvatarUpload = async function(input) {
                if (!input || !input.files || input.files.length === 0) return;
                var file = input.files[0];
                if (!file) return;

                if (!file.type.startsWith('image/')) {
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Invalid File',
                            text: 'Please select a valid image file (JPG, PNG, GIF, WebP).',
                            confirmButtonColor: '#a31621'
                        });
                    } else {
                        alert('Please select a valid image file.');
                    }
                    input.value = '';
                    return;
                }

                if (file.size > 10 * 1024 * 1024) {
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            icon: 'warning',
                            title: 'File Too Large',
                            text: 'Profile image size must not exceed 10 MB.',
                            confirmButtonColor: '#a31621'
                        });
                    } else {
                        alert('Profile image size must not exceed 10 MB.');
                    }
                    input.value = '';
                    return;
                }

                // Instant client preview across all avatars
                var reader = new FileReader();
                reader.onload = function(e) {
                    var previewUrl = e.target.result;
                    document.querySelectorAll('.avatar.profileImg, #profilePreview, #pfViewerThumb, #pfViewerMainImg').forEach(function(img) {
                        img.src = previewUrl;
                    });
                };
                reader.readAsDataURL(file);

                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        title: 'Updating Profile Picture...',
                        text: 'Uploading and saving your new photo.',
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                        didOpen: function() {
                            Swal.showLoading();
                        }
                    });
                }

                var formData = new FormData();
                formData.append('img', file);
                formData.append('id', document.querySelector('meta[name="user-id"]')?.content || '');

                var csrfToken = document.querySelector('meta[name="csrf-token"]')?.content 
                    || document.querySelector('input[name="token"]')?.value 
                    || '';
                if (csrfToken) {
                    formData.append('token', csrfToken);
                }

                try {
                    var response = await fetch('/member/profilePage/editProfile', {
                        method: 'POST',
                        body: formData,
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {})
                        }
                    });

                    var result = await response.json().catch(function() { return {}; });

                    if (response.ok) {
                        var previewEl = document.getElementById('profilePreview');
                        var nextAvatar = result.avatar || result.img || (previewEl ? previewEl.getAttribute('src') : '');
                        if (nextAvatar) {
                            window.dispatchEvent(new CustomEvent('fp:profile-updated', {
                                detail: { avatar: nextAvatar }
                            }));
                        }
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({
                                toast: true,
                                position: 'top-end',
                                icon: 'success',
                                title: 'Profile picture updated successfully!',
                                showConfirmButton: false,
                                timer: 1500,
                                timerProgressBar: true
                            });
                        }
                    } else {
                        var errMsg = result.message || result.error || 'Failed to update profile picture. Please try again.';
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({
                                icon: 'error',
                                title: 'Upload Failed',
                                text: errMsg,
                                confirmButtonColor: '#a31621',
                                showCancelButton: true,
                                confirmButtonText: 'Open Edit Profile',
                                cancelButtonText: 'Dismiss'
                            }).then(function(res) {
                                if (res.isConfirmed) {
                                    var modalEl = document.getElementById('editProfileModal');
                                    if (modalEl && window.bootstrap && window.bootstrap.Modal) {
                                        window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
                                    }
                                }
                            });
                        } else {
                            alert(errMsg);
                        }
                    }
                } catch (err) {
                    console.error('Direct Avatar Upload Error:', err);
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            icon: 'error',
                            title: 'Network Error',
                            text: 'Could not connect to the server. Please try again.',
                            confirmButtonColor: '#a31621'
                        });
                    } else {
                        alert('Network error while updating profile picture.');
                    }
                } finally {
                    input.value = '';
                }
            };
