@php $data = $data ?? []; @endphp

    @php
        $token = $_SESSION['token'] ?? '';
        $_SESSION['EDIT_PROFILE_ID'] = $_SESSION['id'];
    @endphp

    <!-- Edit Profile Modal Style overrides -->
    <style>
        #editProfileModal .modal-content {
            border-radius: 20px;
            background-color: var(--card-bg, var(--bg-white, #ffffff));
            color: var(--text-main, #0f172a);
            border: 1px solid var(--border-color, rgba(0, 0, 0, 0.08));
            overflow: hidden;
            box-shadow: 0 12px 36px rgba(0, 0, 0, 0.15);
        }
        #editProfileModal .modal-header {
            border-bottom: 1px solid var(--border-color, rgba(0, 0, 0, 0.08));
            padding: 0.85rem 1.25rem;
            background-color: var(--card-bg, var(--bg-white, #ffffff));
        }
        #editProfileModal .modal-title {
            font-family: var(--font-family), sans-serif;
            font-weight: 700;
            color: var(--text-main, #0f172a);
            font-size: 1.25rem;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        #editProfileModal .modal-title .back-btn {
            color: var(--text-main, #0f172a);
            cursor: pointer;
            text-decoration: none;
            background: none;
            border: none;
            padding: 0;
            display: inline-flex;
            align-items: center;
            font-size: 1.25rem;
        }
        #editProfileModal .modal-body {
            padding: 0.85rem 1rem;
            background-color: var(--card-bg, var(--bg-white, #ffffff));
        }
        #editProfileModal .form-container-box {
            background-color: var(--bg-light, #f8fafc);
            border: 1px solid var(--border-color, rgba(0, 0, 0, 0.06));
            border-radius: 16px;
            padding: 0.85rem;
            margin-top: 0.5rem;
        }
        #editProfileModal .form-label {
            color: var(--text-muted, #64748b);
            font-size: 0.72rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 0.2rem;
        }
        #editProfileModal .form-control, 
        #editProfileModal .form-select {
            background-color: var(--bg-white, #ffffff);
            border: 1px solid var(--border-color, #cbd5e1);
            color: var(--text-main, #0f172a);
            border-radius: 10px;
            padding: 0.45rem 0.75rem;
            font-size: 0.9rem;
            transition: all 0.25s;
        }
        #editProfileModal .form-control:focus, 
        #editProfileModal .form-select:focus {
            border-color: var(--brand-primary, #a31621);
            box-shadow: 0 0 0 3px rgba(163,22,33, 0.15);
            background-color: var(--bg-white, #ffffff);
            color: var(--text-main, #0f172a);
            outline: none;
        }
        #editProfileModal select.form-select {
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%2364748b' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m2 5 6 6 6-6'/%3e%3c/svg%3e");
        }
        #editProfileModal .section-title {
            color: var(--text-main, #0f172a);
            font-size: 0.82rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            border-bottom: 1px solid var(--border-color, rgba(0, 0, 0, 0.08));
            padding-bottom: 0.35rem;
            margin-bottom: 0.6rem;
            margin-top: 0.6rem;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        #editProfileModal .section-title:first-child {
            margin-top: 0;
        }
        #editProfileModal .section-title i {
            color: var(--brand-primary, #a31621);
            font-size: 1rem;
        }
        #editProfileModal .profile-preview-container {
            width: 88px;
            height: 88px;
            position: relative;
            margin: 0 auto;
        }
        #editProfileModal .profile-preview-img {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            border: 2px solid var(--brand-primary, #a31621);
            box-shadow: 0 3px 8px rgba(0,0,0,0.12);
            object-fit: cover;
        }
        #editProfileModal .camera-btn {
            position: absolute;
            bottom: 0;
            right: 0;
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background-color: var(--brand-primary, #a31621);
            border: 2px solid var(--bg-white, #ffffff);
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            box-shadow: 0 2px 6px rgba(0,0,0,0.2);
            transition: transform 0.2s;
        }
        #editProfileModal .camera-btn:hover {
            transform: scale(1.1);
        }
        #editProfileModal .camera-btn i {
            color: #ffffff;
            font-size: 0.9rem;
        }
        #editProfileModal .modal-footer {
            border-top: 1px solid var(--border-color, rgba(0, 0, 0, 0.08));
            padding: 0.75rem 1rem calc(0.75rem + env(safe-area-inset-bottom, 0px));
            background-color: var(--card-bg, var(--bg-white, #ffffff));
            display: flex;
            justify-content: space-between;
            gap: 0.75rem;
            position: sticky;
            bottom: 0;
            z-index: 10;
            margin-top: 0.75rem;
        }
        #editProfileModal .btn-cancel {
            border-radius: 12px;
            padding: 0.5rem 1rem;
            min-height: 42px;
            font-size: 0.88rem;
            font-weight: 600;
            color: var(--text-main, #334155);
            border: 1px solid var(--border-color, #cbd5e1);
            background-color: transparent;
            transition: all 0.18s cubic-bezier(0.16, 1, 0.3, 1);
            flex: 1;
            touch-action: manipulation;
            -webkit-tap-highlight-color: transparent;
        }
        #editProfileModal .btn-cancel:hover {
            background-color: var(--bg-light, #f1f5f9);
            color: var(--text-main, #0f172a);
            transform: translateY(-1px);
        }
        #editProfileModal .btn-cancel:active {
            transform: scale(0.98);
        }
        #editProfileModal .btn-save {
            border-radius: 12px;
            padding: 0.5rem 1rem;
            min-height: 42px;
            font-size: 0.88rem;
            font-weight: 600;
            color: #ffffff !important;
            background: linear-gradient(135deg, var(--brand-primary, #a31621) 0%, var(--brand-primary-dark, #8a1019) 100%);
            border: none;
            box-shadow: 0 2px 8px rgba(163,22,33, 0.22);
            transition: all 0.18s cubic-bezier(0.16, 1, 0.3, 1);
            flex: 1;
            touch-action: manipulation;
            -webkit-tap-highlight-color: transparent;
        }
        #editProfileModal .btn-save:hover {
            background: linear-gradient(135deg, var(--brand-primary-light, #b8202c) 0%, var(--brand-primary, #a31621) 100%);
            box-shadow: 0 4px 14px rgba(163,22,33, 0.32);
            transform: translateY(-1px);
            opacity: 1;
        }
        #editProfileModal .btn-save:active {
            transform: scale(0.98);
        }
        #editProfileModal .btn-close {
            display: none;
        }
        #editProfileModal .hint-text {
            color: var(--text-muted, #64748b);
            font-size: 0.78rem;
            font-weight: 500;
        }
        #editProfileModal .edit-profile-status:empty,
        #editProfileModal .edit-profile-status > div:empty {
            margin: 0;
        }
        #editProfileModal .edit-profile-loader-text {
            color: var(--text-muted, #475569);
            font-weight: 500;
        }
        #editProfileFormModal_notification {
            border-radius: 12px;
            padding: 0.65rem 0.85rem;
            font-size: 0.88rem;
            font-weight: 500;
        }
        #editProfileFormModal_notification:empty {
            display: none !important;
            padding: 0 !important;
            margin: 0 !important;
            border: 0 !important;
        }
        #editProfileFormModal_notification.alert {
            display: block !important;
        }
        #editProfileFormModal_notification.alert-danger,
        #editProfileFormModal_notification.bg-danger {
            background-color: #ef4444 !important;
            color: #ffffff !important;
        }
        #editProfileFormModal_notification.alert-success,
        #editProfileFormModal_notification.bg-success {
            background-color: #22c55e !important;
            color: #ffffff !important;
        }

        /* Dark mode support */
        body.dark-mode #editProfileModal .modal-content,
        body.dark-mode #editProfileModal .modal-header,
        body.dark-mode #editProfileModal .modal-body,
        body.dark-mode #editProfileModal .modal-footer {
            background-color: #1e293b !important;
            color: #f1f5f9 !important;
            border-color: rgba(255, 255, 255, 0.1) !important;
        }
        body.dark-mode #editProfileModal .modal-title,
        body.dark-mode #editProfileModal .modal-title .back-btn,
        body.dark-mode #editProfileModal .section-title {
            color: #f8fafc !important;
        }
        body.dark-mode #editProfileModal .edit-profile-loader-text {
            color: #cbd5e1 !important;
        }
        body.dark-mode #editProfileModal .form-container-box {
            background-color: #0f172a !important;
            border-color: rgba(255, 255, 255, 0.1) !important;
        }
        body.dark-mode #editProfileModal .form-control,
        body.dark-mode #editProfileModal .form-select {
            background-color: #1e293b !important;
            border-color: #334155 !important;
            color: #f8fafc !important;
        }
        body.dark-mode #editProfileModal .btn-cancel {
            border-color: #334155 !important;
            color: #cbd5e1 !important;
        }
        body.dark-mode #editProfileModal .btn-cancel:hover {
            background-color: #334155 !important;
            color: #ffffff !important;
        }
    </style>

    <!-- Edit Profile Modal -->
    <div class="modal fade" id="editProfileModal" tabindex="-1" aria-labelledby="editProfileModalLabel" aria-hidden="true" x-data="{ isOpen: false }" x-init="$el.addEventListener('show.bs.modal', () => isOpen = true); $el.addEventListener('hidden.bs.modal', () => isOpen = false);">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" x-trap="isOpen">
            <div class="modal-content">

                <div class="modal-header">
                    <h5 class="modal-title" id="editProfileModalLabel">
                        <button type="button" class="back-btn" data-bs-dismiss="modal" aria-label="Close">
                            <i class="bi bi-arrow-left"></i>
                        </button>
                        Edit Profile
                    </h5>
                </div>

                <div class="modal-body">

                    {{-- Status area lives outside the form and stays pinned to the top of the
                         scroll area so a save result (spinner / success / error) is always in
                         view, no matter how far the form is scrolled. --}}
                    <div id="editProfileStatus" class="edit-profile-status">
                        <div id="setLoader" class="text-center mb-2"></div>
                        <div id="editProfileFormModal_notification"></div>
                    </div>

                    <form id="editProfileFormModal" class="editProfileFormModal" enctype="multipart/form-data">

                        <!-- Profile Pic Section -->
                        <div class="text-center mb-3">
                            <div class="profile-preview-container">
                                <img src="{{ str_starts_with($data['img'] ?? '', '/') ? $data['img'] : '/resources/images/profile/' . ($data['img'] ?? $data['profilePics'] ?? 'avatarM.png') }}" alt="Profile" class="profile-preview-img" id="profilePreview">
                                <label for="img" class="camera-btn" title="Change Profile Picture">
                                    <i class="bi bi-camera"></i>
                                </label>
                                <input type="file" class="form-control" id="img" name="img" style="display: none;" accept="image/*">
                            </div>
                            <p class="hint-text mt-2 mb-2">Tap the camera to change photo</p>
                            <div class="d-flex flex-wrap justify-content-center gap-2">
                                <a href="/member/emoji-studio" class="btn btn-sm fw-bold rounded-pill px-3 d-inline-flex align-items-center gap-1" style="min-height: 44px; min-width: 44px; background: #fef3c7; color: #92400e; border: 1px solid #f59e0b; white-space: nowrap;">
                                    <span>🎬 Animate Profile Picture</span>
                                </a>
                                @if(!empty($data['living_avatar_url']))
                                    <button type="button" id="clearLivingAvatarBtn" class="btn btn-sm btn-outline-secondary rounded-pill px-3 fw-semibold" style="min-height: 44px; min-width: 44px; white-space: nowrap;">
                                        Use Static Photo
                                    </button>
                                @endif
                            </div>
                        </div>
                        @if(!empty($data['living_avatar_url']))
                        <script nonce="{{ csp_nonce($nonce ?? null) }}">
                        document.getElementById('clearLivingAvatarBtn')?.addEventListener('click', function () {
                            var btn = this;
                            btn.disabled = true;
                            var tok = document.querySelector('input[name="token"]')?.value || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                            fetch('/api/heirloom/clear-profile-video', {
                                method: 'POST',
                                credentials: 'same-origin',
                                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': tok, 'X-Requested-With': 'XMLHttpRequest' },
                                body: JSON.stringify({ token: tok, csrf_token: tok })
                            }).then(function (r) { return r.json(); }).then(function (res) {
                                if (res && res.success) {
                                    window.location.reload();
                                } else {
                                    btn.disabled = false;
                                }
                            }).catch(function () { btn.disabled = false; });
                        });
                        </script>
                        @endif

                        <div class="form-container-box">
                            <!-- Personal Details -->
                            <div class="section-title">
                                <i class="bi bi-person"></i> Personal Details
                            </div>
                            
                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <label for="firstName" class="form-label">First Name</label>
                                    <input type="text" class="form-control" id="firstName" name="firstName" value="{{ $data['firstName'] ?? '' }}">
                                    <small id="firstName_error" class="text-danger ps-2 small"></small>
                                </div>

                                <div class="col-6">
                                    <label for="lastName" class="form-label">Last Name</label>
                                    <input type="text" class="form-control" id="lastName" name="lastName" value="{{ $data['lastName'] ?? '' }}">
                                    <small id="lastName_error" class="text-danger ps-2 small"></small>
                                </div>

                                <div class="col-12">
                                    <label for="marital_status" class="form-label">Relationship Status</label>
                                    <select class="form-select" id="marital_status" name="marital_status" onchange="toggleWeddingDatePrompt(this.value)">
                                        @foreach (['Single', 'Dating', 'Married', 'Divorced', 'Widowed'] as $option)
                                            <option value="{{ $option }}" {{ ($data['marital_status'] ?? '') === $option ? 'selected' : '' }}>{{ $option }}</option>
                                        @endforeach
                                    </select>
                                    <small id="marital_status_error" class="text-danger ps-2 small"></small>
                                </div>

                                <!-- Dynamic Wedding Anniversary Date Section -->
                                <div class="col-12 mt-2" id="weddingDateContainer" style="{{ ($data['marital_status'] ?? '') === 'Married' ? 'display: block;' : 'display: none;' }}">
                                    <div class="modal-sub-card-amber p-3 rounded-3">
                                        <label for="wedding_date" class="form-label fw-bold text-dark d-flex align-items-center justify-content-between mb-1">
                                            <span>💍 Wedding Date / Anniversary</span>
                                            <span class="badge bg-warning text-dark px-2 py-0.5 rounded-pill" style="font-size: 0.7rem; letter-spacing: 0.02em;">Anniversary Alerts</span>
                                        </label>
                                        <p class="text-muted small mb-2" style="font-size: 0.82rem; line-height: 1.4;">
                                            Add your wedding date so your family network can celebrate your anniversary milestones and send greetings every year.
                                        </p>
                                        <input type="date" class="form-control" id="wedding_date" name="wedding_date" value="{{ $data['wedding_date'] ?? $data['marriage_date'] ?? '' }}" max="{{ date('Y-m-d', strtotime('+1 year')) }}" style="min-height: 44px; border-radius: 8px;">
                                        <small id="wedding_date_error" class="text-danger ps-2 small"></small>
                                    </div>
                                </div>
                            </div>

                            <!-- Contact Details -->
                            <div class="section-title">
                                <i class="bi bi-envelope"></i> Contact Details
                            </div>

                            <div class="row g-2">
                                <div class="col-6">
                                    <label for="country" class="form-label">Country</label>
                                    @php
                                        $catalogCountries = \App\classes\CountryCatalog::getAll();
                                        $userCountry = $data['country'] ?? '';
                                    @endphp
                                    <select class="form-select form-control" id="country" name="country">
                                        <option value="">Select Country</option>
                                        @foreach ($catalogCountries as $cName => $cMeta)
                                            <option value="{{ $cName }}" @if(strcasecmp($userCountry, $cName) === 0 || strcasecmp($userCountry, $cMeta['code']) === 0) selected @endif>
                                                {{ $cMeta['flag'] }} {{ $cName }} ({{ $cMeta['dial_code'] }})
                                            </option>
                                        @endforeach
                                    </select>
                                    <small id="country_error" class="text-danger ps-2 small"></small>
                                </div>

                                <div class="col-6">
                                    <label for="mobile" class="form-label">Mobile</label>
                                    <input type="text" class="form-control" id="mobile" name="mobile" value="{{ $data['mobile'] ?? '' }}" placeholder="e.g. +44 7123 456789">
                                    <small id="mobile_error" class="text-danger ps-2 small"></small>
                                </div>

                                <div class="col-12">
                                    <label for="email" class="form-label">Email</label>
                                    <input type="email" class="form-control" id="email" name="email" value="{{ $data['email'] ?? '' }}">
                                    <small id="email_error" class="text-danger ps-2 small"></small>
                                </div>
                            </div>
                        </div>

                        @include('csrf')

                        <div class="modal-footer">
                            <button type="button" class="btn btn-cancel" data-bs-dismiss="modal">Cancel</button>
                            <button type="button" id="editProfileBtnModal" name="submit" class="btn btn-save">
                                Save Changes
                            </button>
                        </div>

                    </form>
                </div>
            </div>
        </div>
        <script nonce="{{ csp_nonce($nonce ?? null) }}">
            function toggleWeddingDatePrompt(status) {
                var container = document.getElementById('weddingDateContainer');
                if (!container) return;
                if (status === 'Married') {
                    container.style.display = 'block';
                } else {
                    container.style.display = 'none';
                }
            }
        </script>
    </div>
