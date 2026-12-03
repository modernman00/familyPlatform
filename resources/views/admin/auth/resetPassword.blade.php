<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password | FamilyPlatform Admin</title>
    @include('partials.pwa-head')
    <style>
        :root {
            --bg-dark: #0f172a;
            --bg-card: #1e293b;
            --text-main: #f8fafc;
            --text-muted: #94a3b8;
            --accent: #a31621;
            --accent-hover: #88121b;
            --danger: #ef4444;
            --success: #10b981;
            --border: #334155;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            margin: 0;
            font-family: var(--font-sans, system-ui, -apple-system, sans-serif);
            background-color: var(--bg-dark);
            color: var(--text-main);
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            padding: 20px;
        }
        .auth-card {
            width: 100%;
            max-width: 440px;
            background: rgba(30,41,59,0.75);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border: 1px solid rgba(255,255,255,0.1);
            border-radius: 16px;
            padding: 40px;
            box-shadow: 0 20px 25px -5px rgba(0,0,0,0.5);
        }
        .brand {
            font-size: 20px;
            font-weight: 700;
            color: var(--text-main);
            margin-bottom: 8px;
        }
        .subtitle {
            font-size: 13px;
            color: var(--text-muted);
            margin-bottom: 28px;
            line-height: 1.6;
        }
        .form-group {
            margin-bottom: 18px;
        }
        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: 500;
            color: var(--text-muted);
            margin-bottom: 6px;
        }
        .form-group input {
            width: 100%;
            min-height: 44px;
            padding: 12px 14px;
            background: rgba(15,23,42,0.6);
            border: 1px solid var(--border);
            border-radius: 8px;
            color: var(--text-main);
            font-size: 14px;
            outline: none;
            transition: border-color 0.2s;
        }
        .form-group input:focus {
            border-color: var(--accent);
        }
        .form-group input::placeholder {
            color: #475569;
        }
        .password-hint {
            font-size: 11px;
            color: var(--text-muted);
            margin-top: 4px;
        }
        .btn-primary {
            width: 100%;
            min-height: 44px;
            padding: 13px;
            background: var(--accent);
            color: #fff;
            font-size: 15px;
            font-weight: 600;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            transition: background 0.2s, transform 0.1s;
            margin-top: 6px;
        }
        .btn-primary:hover {
            background: var(--accent-hover);
        }
        .btn-primary:active {
            transform: scale(0.99);
        }
        .btn-primary:disabled {
            opacity: 0.72;
            cursor: not-allowed;
        }
        .alert {
            border-radius: 8px;
            padding: 12px 14px;
            font-size: 13px;
            margin-bottom: 20px;
            border: 1px solid;
        }
        .alert-danger {
            background: rgba(239,68,68,0.12);
            border-color: rgba(239,68,68,0.35);
            color: #fca5a5;
        }
        .alert-success {
            background: rgba(16,185,129,0.12);
            border-color: rgba(16,185,129,0.35);
            color: #6ee7b7;
        }
    </style>
</head>
<body>
    <div class="auth-card">
        <div class="brand">Create New Master Password</div>
        <p class="subtitle">Choose a strong password for your FamilyPlatform admin account. Minimum 8 characters.</p>

        <?php if (!empty($formError)): ?>
        <div class="alert alert-danger" role="alert">
            <?= htmlspecialchars($formError, ENT_QUOTES, 'UTF-8') ?>
        </div>
        <?php endif; ?>

        <?php if (!empty($formSuccess)): ?>
        <div class="alert alert-success" role="status" aria-live="polite">
            <?= htmlspecialchars($formSuccess, ENT_QUOTES, 'UTF-8') ?>
        </div>
        <?php endif; ?>

        <form method="POST" action="{{ $adminPrefix }}/reset-password" autocomplete="off">
            <input type="hidden" name="_token" value="{{ $_SESSION['token'] ?? '' }}">
            <input type="hidden" name="token" value="{{ $token ?? '' }}">
            <input type="hidden" name="email" value="{{ $email ?? '' }}">

            <div class="form-group">
                <label for="password">New Password</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="••••••••••••"
                    minlength="8"
                    required
                    autofocus
                >
                <p class="password-hint">Minimum 8 characters</p>
            </div>

            <div class="form-group">
                <label for="password_confirm">Confirm New Password</label>
                <input
                    type="password"
                    id="password_confirm"
                    name="password_confirm"
                    placeholder="••••••••••••"
                    minlength="8"
                    required
                >
            </div>

            <button type="submit" class="btn-primary" data-loading-text="Updating password…">Update Password &amp; Sign In</button>
        </form>
    </div>
    <script nonce="{{ csp_nonce($nonce ?? null) }}">
    (function () {
        var form = document.querySelector('form');
        if (!form) return;
        form.addEventListener('submit', function () {
            var btn = form.querySelector('button[type="submit"]');
            if (!btn || btn.disabled) return;
            btn.disabled = true;
            btn.setAttribute('aria-busy', 'true');
            if (btn.dataset.loadingText) btn.textContent = btn.dataset.loadingText;
        });
    })();
    </script>
</body>
</html>
