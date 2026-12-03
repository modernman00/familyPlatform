@extends('admin.layout')

@section('content')
<!-- Header -->
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-8">
    <div>
        <h1 class="text-2xl lg:text-3xl font-extrabold text-white tracking-tight flex items-center gap-3">
            <i class="fa-solid fa-users text-indigo-400"></i>
            <span>Universal User Registry & Access Control</span>
        </h1>
        <p class="text-sm text-gray-400 mt-1">Audit, search, and manage registered user accounts, security roles, and platform statuses.</p>
    </div>

    <!-- Search & Admin Provisioning Actions -->
    <div class="flex flex-wrap items-center gap-3">
        <form method="GET" action="{{ $adminPrefix ?? '/admin' }}/users" class="flex items-center gap-2">
            <div class="relative">
                <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-3.5 text-xs text-gray-400"></i>
                <input type="text" name="search" value="<?= htmlspecialchars($search ?? '') ?>" placeholder="Search by email..." class="bg-gray-900 border border-gray-700 text-xs text-white rounded-xl pl-9 pr-4 py-2 min-h-[44px] focus:outline-none focus:border-indigo-500 w-64">
            </div>
            <button type="submit" class="bg-gray-800 hover:bg-gray-700 text-gray-200 text-xs font-semibold px-4 py-2 min-h-[44px] whitespace-nowrap shrink-0 rounded-xl border border-gray-700 transition-colors">
                Search
            </button>
        </form>

        <button type="button" id="openCreateSuperAdminBtn" class="inline-flex items-center gap-2 bg-gradient-to-r from-[#a31621] to-indigo-600 hover:opacity-95 text-white text-xs font-semibold px-4 py-2 min-h-[44px] whitespace-nowrap shrink-0 rounded-xl shadow-lg shadow-[#a31621]/25 transition-all">
            <i class="fa-solid fa-user-shield text-xs"></i>
            <span>Create Super Admin</span>
        </button>
    </div>
</div>

<!-- Users Table -->
<div class="glass-panel p-6 rounded-2xl border border-gray-800">
    <div class="flex items-center justify-between mb-4">
        <div>
            <h2 class="text-base font-bold text-white">Registered Accounts (<?= number_format($totalUsers ?? 0) ?> total)</h2>
            <p class="text-xs text-gray-400">Manage account status and administrative privileges</p>
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-left text-xs">
            <thead>
                <tr class="border-b border-gray-800 text-gray-400">
                    <th class="pb-3 font-semibold">User ID</th>
                    <th class="pb-3 font-semibold">Email & Identity</th>
                    <th class="pb-3 font-semibold">Role</th>
                    <th class="pb-3 font-semibold">Status</th>
                    <th class="pb-3 font-semibold">Joined At</th>
                    <th class="pb-3 font-semibold text-right">Admin Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-800/60">
                <?php if (empty($users)): ?>
                    <tr>
                        <td colspan="6" class="py-8 text-center text-gray-500">
                            <i class="fa-solid fa-user-slash text-3xl mb-2 text-gray-600"></i>
                            <div>No users found matching query.</div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($users as $u): ?>
                        <?php 
                            $status = $u['status'] ?? 'active';
                            $isAdmin = !empty($u['is_admin']);
                        ?>
                        <tr class="hover:bg-gray-900/40 transition-colors">
                            <td class="py-3.5 font-mono text-gray-400">#<?= htmlspecialchars((string)$u['id']) ?></td>
                            <td class="py-3.5">
                                <div class="font-bold text-white text-sm"><?= htmlspecialchars((string)$u['email']) ?></div>
                                <div class="text-[10px] text-gray-400">Ecosystem Access Active</div>
                            </td>
                            <td class="py-3.5">
                                <?php if ($isAdmin): ?>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-purple-500/20 text-purple-300 border border-purple-500/30">
                                        SuperAdmin
                                    </span>
                                <?php else: ?>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-medium bg-gray-800 text-gray-300 border border-gray-700">
                                        Member
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="py-3.5">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold uppercase <?= $status === 'active' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30' : 'bg-rose-500/20 text-rose-300 border border-rose-500/30' ?>">
                                    <?= htmlspecialchars($status) ?>
                                </span>
                            </td>
                            <td class="py-3.5 text-gray-400"><?= htmlspecialchars((string)($u['created_at'] ?? 'N/A')) ?></td>
                            <td class="py-3.5 text-right space-x-2">
                                <?php if ($status === 'active'): ?>
                                    <button onclick="changeUserStatus(<?= (int)$u['id'] ?>, 'suspended')" class="px-2.5 py-1 rounded bg-rose-500/10 hover:bg-rose-500/20 border border-rose-500/30 text-rose-300 text-[11px] font-semibold transition-colors">
                                        Suspend
                                    </button>
                                <?php else: ?>
                                    <button onclick="changeUserStatus(<?= (int)$u['id'] ?>, 'active')" class="px-2.5 py-1 rounded bg-emerald-500/10 hover:bg-emerald-500/20 border border-emerald-500/30 text-emerald-300 text-[11px] font-semibold transition-colors">
                                        Activate
                                    </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Create Super Admin Modal -->
<dialog id="createSuperAdminDialog" aria-labelledby="createSuperAdminTitle" class="bg-transparent p-0 backdrop:bg-black/70 backdrop:backdrop-blur-sm max-w-md w-full rounded-2xl m-auto">
    <div class="glass-panel rounded-2xl border border-gray-700/80 p-6 text-gray-100 shadow-2xl">
        <div class="flex items-center justify-between gap-3 border-b border-gray-800 pb-4 mb-5">
            <div class="flex items-center gap-2.5">
                <span class="w-9 h-9 rounded-xl bg-[#a31621]/20 border border-[#a31621]/40 flex items-center justify-center text-[#f87171]">
                    <i class="fa-solid fa-user-shield text-sm"></i>
                </span>
                <div>
                    <h2 id="createSuperAdminTitle" class="text-base font-bold text-white">Create Super Admin</h2>
                    <p class="text-[11px] text-gray-400">Provision a new privileged portal administrator</p>
                </div>
            </div>
            <button type="button" id="closeCreateSuperAdminBtn" aria-label="Close modal" class="min-h-[44px] min-w-[44px] inline-flex items-center justify-center rounded-xl text-gray-400 hover:text-white hover:bg-gray-800 transition-colors text-lg">
                &times;
            </button>
        </div>

        <form id="createSuperAdminForm" method="POST" action="{{ $adminPrefix ?? '/admin' }}/create-admin" autocomplete="off" class="space-y-4">
            @include('csrf')

            <div>
                <label for="admin_name" class="block text-xs font-semibold text-gray-300 mb-1.5">Full Name</label>
                <input
                    type="text"
                    id="admin_name"
                    name="name"
                    required
                    maxlength="120"
                    placeholder="e.g. Alex Morgan"
                    class="w-full min-h-[44px] bg-gray-900/90 border border-gray-700 rounded-xl px-3.5 py-2.5 text-sm text-white placeholder-gray-500 focus:outline-none focus:border-[#a31621]"
                >
            </div>

            <div>
                <label for="admin_email" class="block text-xs font-semibold text-gray-300 mb-1.5">Admin Email Address</label>
                <input
                    type="email"
                    id="admin_email"
                    name="email"
                    required
                    maxlength="50"
                    placeholder="admin@myfamilyplatform.com"
                    class="w-full min-h-[44px] bg-gray-900/90 border border-gray-700 rounded-xl px-3.5 py-2.5 text-sm text-white placeholder-gray-500 focus:outline-none focus:border-[#a31621]"
                >
                <p class="text-[11px] text-gray-400 mt-1">Use a dedicated admin-only email address.</p>
            </div>

            <div>
                <label for="admin_password" class="block text-xs font-semibold text-gray-300 mb-1.5">Temporary Password</label>
                <input
                    type="password"
                    id="admin_password"
                    name="password"
                    required
                    minlength="8"
                    placeholder="Minimum 8 characters"
                    class="w-full min-h-[44px] bg-gray-900/90 border border-gray-700 rounded-xl px-3.5 py-2.5 text-sm text-white placeholder-gray-500 focus:outline-none focus:border-[#a31621]"
                >
                <p class="text-[11px] text-gray-400 mt-1">Google Authenticator 2FA pairing will be enforced on first sign-in.</p>
            </div>

            <div class="flex items-center justify-end gap-3 pt-2">
                <button type="button" id="cancelCreateSuperAdminBtn" class="min-h-[44px] px-4 py-2 rounded-xl bg-gray-800 hover:bg-gray-700 text-gray-200 text-xs font-semibold border border-gray-700 whitespace-nowrap shrink-0 transition-colors">
                    Cancel
                </button>
                <button type="submit" id="submitCreateSuperAdminBtn" data-loading-text="Creating Super Admin…" class="min-h-[44px] px-5 py-2 rounded-xl bg-[#a31621] hover:bg-[#88121b] text-white text-xs font-semibold whitespace-nowrap shrink-0 transition-colors disabled:opacity-70 disabled:cursor-not-allowed">
                    Create Super Admin
                </button>
            </div>
        </form>
    </div>
</dialog>

<script nonce="{{ csp_nonce($nonce ?? null) }}">
(function () {
    const dialog = document.getElementById('createSuperAdminDialog');
    const openBtn = document.getElementById('openCreateSuperAdminBtn');
    const closeBtn = document.getElementById('closeCreateSuperAdminBtn');
    const cancelBtn = document.getElementById('cancelCreateSuperAdminBtn');
    const form = document.getElementById('createSuperAdminForm');
    const submitBtn = document.getElementById('submitCreateSuperAdminBtn');

    if (dialog && openBtn && typeof dialog.showModal === 'function') {
        openBtn.addEventListener('click', () => {
            dialog.showModal();
            document.getElementById('admin_name')?.focus();
        });
        closeBtn?.addEventListener('click', () => dialog.close());
        cancelBtn?.addEventListener('click', () => dialog.close());
        dialog.addEventListener('click', (e) => {
            if (e.target === dialog) {
                dialog.close();
            }
        });
    }

    if (form && submitBtn) {
        form.addEventListener('submit', () => {
            if (submitBtn.disabled) return;
            submitBtn.disabled = true;
            submitBtn.setAttribute('aria-busy', 'true');
            if (submitBtn.dataset.loadingText) {
                submitBtn.textContent = submitBtn.dataset.loadingText;
            }
        });
    }
})();

async function changeUserStatus(userId, newStatus) {
    if (!confirm(`Are you sure you want to change User #${userId} status to "${newStatus}"?`)) {
        return;
    }

    try {
        const prefix = @json(rtrim((string)($adminPrefix ?? '/admin'), '/'));
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
        const res = await fetch(prefix + '/api/users/status', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
            body: JSON.stringify({ user_id: userId, status: newStatus })
        });
        const data = await res.json();
        if (data.status === 'success') {
            showAdminToast(data.message || 'Status updated');
            setTimeout(() => { window.location.reload(); }, 800);
        } else {
            showAdminToast(data.message || 'Failed to update status', true);
        }
    } catch (e) {
        showAdminToast('Error: ' + e.message, true);
    }
}
</script>
@endsection
