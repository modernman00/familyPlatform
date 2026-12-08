"use strict";
import axios from 'axios';
import Swal from 'sweetalert2';

const MODAL_ID = 'editProfileModal';
const FORM_ID = 'editProfileFormModal';
const BTN_ID = 'editProfileBtnModal';
const NOTIFICATION_ID = `${FORM_ID}_notification`;
const DEFAULT_BTN_HTML = 'Save Changes';

const el = (elId) => document.getElementById(elId);
const getLoaderEl = () => el(MODAL_ID)?.querySelector('#setLoader') || el('setLoader');
const hasSpinnerMarkup = (html) => /spinner-border|st-spinner-border|mmlib-btn-spinner/i.test(String(html || ''));

let defaultBtnHtml = DEFAULT_BTN_HTML;

/**
 * Paint the inline notification bar inside the modal.
 * @param {'success'|'danger'} type
 * @param {string|string[]} message
 */
const setNotification = (type, message) => {
    const box = el(NOTIFICATION_ID);
    if (!box) return;

    const lines = (Array.isArray(message) ? message : [message])
        .map((line) => String(line ?? '').trim())
        .filter(Boolean);

    if (lines.length === 0) {
        clearNotification();
        return;
    }

    box.className = `notification alert ${type === 'success' ? 'alert-success bg-success' : 'alert-danger bg-danger'} text-white`;
    box.textContent = '';
    lines.forEach((line, idx) => {
        if (idx > 0) {
            box.appendChild(document.createElement('br'));
        }
        box.appendChild(document.createTextNode(line));
    });
    box.style.display = 'block';
    box.style.setProperty('display', 'block', 'important');
    const body = box.closest('.modal-body');
    if (body) body.scrollTop = 0; // bring the (scrollable) modal body back to the top
};

const clearNotification = () => {
    const box = el(NOTIFICATION_ID);
    if (!box) return;
    box.style.removeProperty('display');
    box.style.display = 'none';
    box.textContent = '';
    box.className = '';
};

const setLoader = (show) => {
    const loader = getLoaderEl();
    if (!loader) return;
    loader.innerHTML = show
        ? `<div class="spinner-border spinner-border-sm text-success" role="status"><span class="visually-hidden">Saving…</span></div> <span class="edit-profile-loader-text small">Saving your changes…</span>`
        : '';
    loader.style.display = show ? 'block' : 'none';
};

const restoreButton = (btn, fallbackHtml = defaultBtnHtml) => {
    const target = btn || el(BTN_ID);
    if (!target) return;

    const safeHtml = fallbackHtml && !hasSpinnerMarkup(fallbackHtml) ? fallbackHtml : DEFAULT_BTN_HTML;
    if (target.getAttribute('aria-busy') === 'true' && window.FamilyPlatformSpinner?.stop) {
        window.FamilyPlatformSpinner.stop(target);
    }

    target.disabled = false;
    target.removeAttribute('aria-busy');
    target.style.pointerEvents = '';
    target.innerHTML = safeHtml;
};

export function resetEditProfileModalState(clearBanner = true) {
    submitting = false;
    setLoader(false);
    restoreButton(el(BTN_ID), defaultBtnHtml);
    if (clearBanner) {
        clearNotification();
    }
}

const hideEditProfileModal = () => {
    const modalEl = el(MODAL_ID);
    if (!modalEl) return;

    if (window.bootstrap?.Modal) {
        window.bootstrap.Modal.getOrCreateInstance(modalEl).hide();
    }

    setTimeout(() => {
        if (!modalEl.classList.contains('show')) return;
        const dismissBtn = modalEl.querySelector('[data-bs-dismiss="modal"]');
        if (dismissBtn instanceof HTMLElement) {
            dismissBtn.click();
        }
        if (modalEl.classList.contains('show')) {
            modalEl.classList.remove('show');
            modalEl.setAttribute('aria-hidden', 'true');
            modalEl.style.display = 'none';
            document.querySelectorAll('.modal-backdrop').forEach((bd) => bd.remove());
            document.body.classList.remove('modal-open');
            document.body.style.removeProperty('overflow');
            document.body.style.removeProperty('padding-right');
        }
    }, 150);
};

let submitting = false;

export async function handleSave(btn) {
    if (submitting) return;

    const form = el(FORM_ID);
    if (!form) return;

    submitting = true;
    const rawBtnHtml = btn ? btn.innerHTML.trim() : '';
    const originalBtnText = rawBtnHtml && !hasSpinnerMarkup(rawBtnHtml) ? rawBtnHtml : defaultBtnHtml;
    defaultBtnHtml = originalBtnText;

    clearNotification();
    setLoader(true);
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = `<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Saving…`;
    }

    const formData = new FormData(form);
    formData.delete('submit');

    try {
        const response = await axios.post('/member/profilePage/editProfile', formData, {
            withCredentials: true,
            xsrfCookieName: 'XSRF-TOKEN',
            xsrfHeaderName: 'X-XSRF-TOKEN',
            timeout: 30000,
        });

        if (typeof response?.data === 'string' && /<!doctype|<html\b/i.test(response.data)) {
            throw new Error('Your session may have expired. Please refresh and sign in again.');
        }

        if (
            response?.data
            && typeof response.data === 'object'
            && (response.data.status === 'error' || response.data.success === false)
        ) {
            throw new Error(
                response.data.message || response.data.error || 'Failed to update profile. Please try again.'
            );
        }

        const rawMsg = typeof response?.data?.message === 'string' ? response.data.message.trim() : '';
        const message = rawMsg || 'Your profile has been updated.';
        setNotification('success', message);

        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: 'Profile updated successfully',
            showConfirmButton: false,
            timer: 1500,
            timerProgressBar: true,
        });

        const isPreactProfile = Boolean(
            document.getElementById('feed-root') || document.getElementById('kin-requests-root')
        );

        if (isPreactProfile) {
            const previewImg = document.getElementById('profilePreview');
            const detail = {
                firstName: String(formData.get('firstName') || '').trim() || undefined,
                lastName: String(formData.get('lastName') || '').trim() || undefined,
                country: formData.has('country') ? String(formData.get('country') || '').trim() : undefined,
                avatar: previewImg && previewImg.getAttribute('src') ? previewImg.getAttribute('src') : undefined,
            };
            window.dispatchEvent(new CustomEvent('fp:profile-updated', { detail }));
            hideEditProfileModal();
        } else {
            // Reload so the rest of the page picks up the new values.
            setTimeout(() => window.location.assign('/profilePage'), 800);
        }
    } catch (error) {
        console.error('Edit Profile Submit Error:', error);

        const raw = error?.response?.data?.message
            || error?.response?.data?.error
            || error?.message
            || 'Failed to update profile. Please try again.';
        const message = Array.isArray(raw) ? raw : [raw];

        setNotification('danger', message);

        // Toast (not a blocking modal) so the inline notification stays uncovered.
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'error',
            title: 'Update failed',
            text: message.join(' '),
            showConfirmButton: false,
            timer: 4000,
            timerProgressBar: true,
        });
    } finally {
        submitting = false;
        setLoader(false);
        restoreButton(btn, originalBtnText);
    }
}

// Delegated: the "Create Post"/profile chunk can execute before the modal markup
// is parsed, so binding straight to #editProfileBtnModal at load time is racy.
if (typeof window !== 'undefined' && !window.__fpEditProfileBound) {
    window.__fpEditProfileBound = true;

    document.addEventListener('click', (e) => {
        const target = e.target instanceof Element ? e.target.closest(`#${BTN_ID}`) : null;
        if (!target) return;
        e.preventDefault();
        handleSave(target);
    });

    document.addEventListener('show.bs.modal', (e) => {
        if (e.target && e.target.id === MODAL_ID) {
            resetEditProfileModalState(true);
        }
    });

    document.addEventListener('hidden.bs.modal', (e) => {
        if (e.target && e.target.id === MODAL_ID) {
            resetEditProfileModalState(true);
        }
    });

    window.addEventListener('pageshow', () => {
        resetEditProfileModalState(true);
    });
}
