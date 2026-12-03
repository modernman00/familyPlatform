#!/usr/bin/env php
<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/config/_env.php';

use Src\AuditLogger;
use Src\Db;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Error: This script must be run from the command line.\n");
    exit(1);
}

$options = getopt('', ['email:', 'name::', 'password::', 'promote', 'reset-2fa', 'help']);

if (isset($options['help']) || empty($options['email'])) {
    echo "FamilyPlatform Super Admin Provisioning CLI Tool\n";
    echo "Usage:\n";
    echo "  php bin/create-super-admin.php --email=<EMAIL> [--name=\"<FULL NAME>\"] [--password=\"<PASS>\"] [--promote] [--reset-2fa]\n\n";
    echo "Options:\n";
    echo "  --email      Admin email address (required, max 50 chars)\n";
    echo "  --name       Display name (default: \"Platform Admin\")\n";
    echo "  --password   Account password (min 8 chars; prompted securely if omitted on creation)\n";
    echo "  --promote    Update an existing account row to super_admin/active instead of inserting a new row\n";
    echo "  --reset-2fa  With --promote, clear totp_secret and reset totp_enabled = 0 so 2FA can be re-paired\n";
    echo "  --help       Display this help message\n";
    exit(isset($options['help']) ? 0 : 1);
}

$rawEmail = is_string($options['email']) ? $options['email'] : (string) ($options['email'][0] ?? '');
$email = strtolower(trim($rawEmail));

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 50) {
    fwrite(STDERR, "Error: Please provide a valid email address (maximum 50 characters).\n");
    exit(1);
}

$rawName = $options['name'] ?? 'Platform Admin';
$name = trim(is_string($rawName) ? $rawName : (string) ($rawName[0] ?? 'Platform Admin'));
if ($name === '') {
    $name = 'Platform Admin';
}
$nameParts = explode(' ', $name, 2);
$firstName = $nameParts[0];
$lastName  = $nameParts[1] ?? '';

$promote = array_key_exists('promote', $options);
$reset2fa = array_key_exists('reset-2fa', $options);

$password = null;
if (isset($options['password']) && $options['password'] !== false) {
    $password = is_string($options['password']) ? $options['password'] : (string) ($options['password'][0] ?? '');
}

/**
 * Prompt interactively for a password on STDIN without echoing characters.
 */
function promptHiddenPassword(string $prompt): string
{
    fwrite(STDOUT, $prompt);
    $isTty = function_exists('posix_isatty') && @posix_isatty(STDIN);
    if ($isTty) {
        @exec('stty -echo');
    }
    $line = fgets(STDIN);
    if ($isTty) {
        @exec('stty echo');
        fwrite(STDOUT, "\n");
    }
    return $line === false ? '' : rtrim($line, "\r\n");
}

try {
    $db = Db::connect2();

    $checkStmt = $db->prepare(
        "SELECT id, type, status FROM account WHERE email = ? ORDER BY (type = 'super_admin') DESC LIMIT 1"
    );
    $checkStmt->execute([$email]);
    $existing = $checkStmt->fetch(PDO::FETCH_ASSOC);

    if ($existing && !$promote) {
        fwrite(STDERR, "Error: An account for '{$email}' already exists (id={$existing['id']}, type={$existing['type']}). Re-run with --promote to update it instead of creating a duplicate row.\n");
        exit(1);
    }

    if (!$existing) {
        if ($password === null || $password === '') {
            $password = promptHiddenPassword('Enter password (min 8 characters): ');
        }
        if (strlen($password) < 8) {
            fwrite(STDERR, "Error: Password must be at least 8 characters long.\n");
            exit(1);
        }

        $adminId = 'ADMIN_' . bin2hex(random_bytes(8));
        $hash = password_hash($password, PASSWORD_BCRYPT);

        $insertStmt = $db->prepare(
            "INSERT INTO account (id, email, password, firstName, lastName, type, status, totp_enabled)
             VALUES (?, ?, ?, ?, ?, 'super_admin', 'active', 0)"
        );
        $insertStmt->execute([$adminId, $email, $hash, $firstName, $lastName]);

        try {
            $db->prepare('DELETE FROM admin_login_attempts WHERE email = ?')->execute([$email]);
        } catch (Throwable) {
        }

        try {
            AuditLogger::log('admin_auth_event', [
                'email'  => $email,
                'status' => 'Super admin created via CLI',
            ]);
        } catch (Throwable) {
        }

        echo "SUCCESS: Created super_admin '{$email}' (id={$adminId}). Pair Google Authenticator on first sign-in.\n";
        exit(0);
    }

    // --promote path for an existing account
    $setClauses = ["type = 'super_admin'", "status = 'active'"];
    $binds = [];

    if ($password !== null && $password !== '') {
        if (strlen($password) < 8) {
            fwrite(STDERR, "Error: Provided password must be at least 8 characters long.\n");
            exit(1);
        }
        $setClauses[] = 'password = ?';
        $binds[] = password_hash($password, PASSWORD_BCRYPT);
    }

    if ($reset2fa) {
        $setClauses[] = 'totp_enabled = 0';
        $setClauses[] = 'totp_secret = NULL';
    }

    $binds[] = (string) $existing['id'];
    $binds[] = $email;

    $updateSql = sprintf(
        'UPDATE account SET %s WHERE id = ? AND email = ?',
        implode(', ', $setClauses)
    );
    $db->prepare($updateSql)->execute($binds);

    try {
        $db->prepare('DELETE FROM admin_login_attempts WHERE email = ?')->execute([$email]);
    } catch (Throwable) {
    }

    try {
        AuditLogger::log('admin_auth_event', [
            'email'  => $email,
            'status' => 'Account promoted to super_admin via CLI' . ($reset2fa ? ' (2FA reset)' : ''),
        ]);
    } catch (Throwable) {
    }

    echo "SUCCESS: Updated '{$email}' (id={$existing['id']}) to super_admin/active" . ($reset2fa ? ' with 2FA reset' : '') . ".\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
    exit(1);
}
