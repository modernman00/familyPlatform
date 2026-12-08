import { describe, expect, it, vi, beforeEach, afterEach } from 'vitest';

const { axiosPostMock, swalFireMock } = vi.hoisted(() => ({
    axiosPostMock: vi.fn(),
    swalFireMock: vi.fn(),
}));

vi.mock('axios', () => ({
    default: {
        post: axiosPostMock,
    },
}));

vi.mock('sweetalert2', () => ({
    default: {
        fire: swalFireMock,
    },
}));

import { handleSave, resetEditProfileModalState } from '../../components/profilePage/editProfile';

function mountEditProfileDom({ withPreactRoot = true } = {}) {
    document.body.innerHTML = `
        ${withPreactRoot ? '<div id="feed-root"></div>' : ''}
        <div class="modal fade show" id="editProfileModal" style="display: block;">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-body">
                        <div id="editProfileStatus" class="edit-profile-status">
                            <div id="setLoader" class="text-center mb-2"></div>
                            <div id="editProfileFormModal_notification"></div>
                        </div>
                        <form id="editProfileFormModal">
                            <img id="profilePreview" src="/resources/images/profile/avatarM.png" alt="Profile">
                            <input type="text" id="firstName" name="firstName" value="Grandpa Oluyomi">
                            <input type="text" id="lastName" name="lastName" value="Oluyomi">
                            <select id="country" name="country">
                                <option value="United Kingdom" selected>United Kingdom</option>
                            </select>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-cancel" data-bs-dismiss="modal">Cancel</button>
                                <button type="button" id="editProfileBtnModal" name="submit" class="btn btn-save">Save Changes</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    `;
}

describe('Edit Profile Modal Save & Spinner Lifecycle', () => {
    let modalHideMock;

    beforeEach(() => {
        vi.useFakeTimers();
        axiosPostMock.mockReset();
        swalFireMock.mockReset();
        modalHideMock = vi.fn();
        window.bootstrap = {
            Modal: {
                getOrCreateInstance: vi.fn(() => ({
                    hide: modalHideMock,
                })),
            },
        };
    });

    afterEach(() => {
        resetEditProfileModalState(true);
        vi.useRealTimers();
        vi.restoreAllMocks();
        delete window.bootstrap;
        document.body.innerHTML = '';
    });

    it('resets loader and save button after Preact profile save and allows immediate re-save', async () => {
        mountEditProfileDom({ withPreactRoot: true });
        axiosPostMock.mockResolvedValue({
            status: 200,
            data: { status: 'success', message: 'Changes successfully saved.' },
        });

        const profileUpdatedEvents = [];
        const listener = (e) => profileUpdatedEvents.push(e.detail);
        window.addEventListener('fp:profile-updated', listener);

        const btn = document.getElementById('editProfileBtnModal');
        const loader = document.getElementById('setLoader');

        await handleSave(btn);

        expect(axiosPostMock).toHaveBeenCalledTimes(1);
        expect(loader.innerHTML).toBe('');
        expect(loader.style.display).toBe('none');
        expect(btn.disabled).toBe(false);
        expect(btn.innerHTML).toBe('Save Changes');
        expect(profileUpdatedEvents).toHaveLength(1);
        expect(profileUpdatedEvents[0]).toMatchObject({
            firstName: 'Grandpa Oluyomi',
            lastName: 'Oluyomi',
            country: 'United Kingdom',
            avatar: '/resources/images/profile/avatarM.png',
        });
        expect(modalHideMock).toHaveBeenCalledTimes(1);

        // Immediately trigger a second save without page reload to verify submitting lock was released.
        await handleSave(btn);
        expect(axiosPostMock).toHaveBeenCalledTimes(2);
        expect(loader.style.display).toBe('none');
        expect(btn.disabled).toBe(false);
        expect(btn.innerHTML).toBe('Save Changes');

        window.removeEventListener('fp:profile-updated', listener);
    });

    it('clears notification, loader, and button state on show.bs.modal and hidden.bs.modal', () => {
        mountEditProfileDom({ withPreactRoot: true });
        const modal = document.getElementById('editProfileModal');
        const loader = document.getElementById('setLoader');
        const notif = document.getElementById('editProfileFormModal_notification');
        const btn = document.getElementById('editProfileBtnModal');

        loader.innerHTML = '<div class="spinner-border"></div> Saving your changes…';
        loader.style.display = 'block';
        notif.className = 'notification alert alert-success bg-success text-white';
        notif.textContent = 'Stale message';
        notif.style.display = 'block';
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border"></span> Saving…';

        modal.dispatchEvent(new CustomEvent('hidden.bs.modal', { bubbles: true }));

        expect(loader.innerHTML).toBe('');
        expect(loader.style.display).toBe('none');
        expect(notif.textContent).toBe('');
        expect(notif.className).toBe('');
        expect(notif.style.display).toBe('none');
        expect(btn.disabled).toBe(false);
        expect(btn.innerHTML).toBe('Save Changes');

        // Also verify show.bs.modal resets dirty state
        loader.innerHTML = '<div class="spinner-border"></div>';
        loader.style.display = 'block';
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border"></span> Saving…';

        modal.dispatchEvent(new CustomEvent('show.bs.modal', { bubbles: true }));

        expect(loader.innerHTML).toBe('');
        expect(loader.style.display).toBe('none');
        expect(btn.disabled).toBe(false);
        expect(btn.innerHTML).toBe('Save Changes');
    });

    it('displays danger notification and resets spinners on 500 error and HTTP 200 HTML redirect', async () => {
        mountEditProfileDom({ withPreactRoot: true });
        const btn = document.getElementById('editProfileBtnModal');
        const loader = document.getElementById('setLoader');
        const notif = document.getElementById('editProfileFormModal_notification');

        vi.spyOn(console, 'error').mockImplementation(() => {});

        axiosPostMock.mockRejectedValueOnce({
            response: { status: 500, data: { message: 'Failed to update profile.' } },
        });

        await handleSave(btn);

        expect(notif.className).toContain('alert-danger');
        expect(notif.textContent).toContain('Failed to update profile.');
        expect(loader.innerHTML).toBe('');
        expect(loader.style.display).toBe('none');
        expect(btn.disabled).toBe(false);
        expect(btn.innerHTML).toBe('Save Changes');

        // HTTP 200 HTML payload (e.g. session timeout login page) must be treated as error
        axiosPostMock.mockResolvedValueOnce({
            status: 200,
            data: '<!doctype html><html><body>Login</body></html>',
        });

        await handleSave(btn);

        expect(notif.className).toContain('alert-danger');
        expect(notif.textContent).toContain('session may have expired');
        expect(loader.innerHTML).toBe('');
        expect(loader.style.display).toBe('none');
        expect(btn.disabled).toBe(false);
        expect(btn.innerHTML).toBe('Save Changes');
    });

    it('resets spinners and schedules /profilePage redirect on non-Preact views', async () => {
        mountEditProfileDom({ withPreactRoot: false });
        axiosPostMock.mockResolvedValueOnce({
            status: 200,
            data: { status: 'success', message: 'Changes successfully saved.' },
        });

        const timeoutSpy = vi.spyOn(globalThis, 'setTimeout');

        const btn = document.getElementById('editProfileBtnModal');
        const loader = document.getElementById('setLoader');

        await handleSave(btn);

        expect(loader.innerHTML).toBe('');
        expect(loader.style.display).toBe('none');
        expect(btn.disabled).toBe(false);
        expect(btn.innerHTML).toBe('Save Changes');
        expect(modalHideMock).not.toHaveBeenCalled();

        const redirectCall = timeoutSpy.mock.calls.find(([, delay]) => delay === 800);
        expect(redirectCall).toBeTruthy();
        expect(String(redirectCall[0])).toContain('/profilePage');
    });
});
