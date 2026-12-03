<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\controller\admin\AdminAuthController;
use PDO;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Src\Db;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AdminAuthRecoveryTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        parent::setUp();
        if (!defined('TESTING_ENV')) {
            define('TESTING_ENV', true);
        }

        $_ENV['APP_ENV'] = 'testing';
        $_ENV['APP_URL'] = 'https://myfamilyplatform.test';
        $_ENV['ADMIN_SECRET_PATH'] = '/manager_url';
        $_ENV['ADMIN_ALLOWED_IPS'] = '';
        $_ENV['ADMIN_TOTP_REQUIRED'] = 'true';
        $_SERVER['HTTP_USER_AGENT'] = 'PHPUnit-FamilyPlatform/1.0';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

        $_SESSION = [];
        $_POST = [];
        $_GET = [];
        $_COOKIE = [];
        $GLOBALS['__testView'] = null;
        $GLOBALS['__testRedirect'] = null;
        $GLOBALS['__testMail'] = [];

        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        $this->pdo->exec('
            CREATE TABLE account (
                no INTEGER PRIMARY KEY AUTOINCREMENT,
                id TEXT NOT NULL,
                email TEXT NOT NULL,
                password TEXT NOT NULL,
                firstName TEXT,
                lastName TEXT,
                type TEXT NOT NULL,
                status TEXT NOT NULL DEFAULT "active",
                totp_enabled INTEGER NOT NULL DEFAULT 0,
                totp_secret TEXT,
                totp_last_used_step INTEGER DEFAULT 0,
                reset_token TEXT,
                reset_token_expires_at TEXT
            )
        ');

        $this->pdo->exec('
            CREATE TABLE admin_login_attempts (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                email TEXT NOT NULL,
                ip_address TEXT NOT NULL,
                attempt_count INTEGER NOT NULL DEFAULT 0,
                locked_until TEXT,
                last_attempt_at TEXT
            )
        ');

        Db::setMockConnection($this->pdo);
    }

    protected function tearDown(): void
    {
        Db::clearMockConnection();
        parent::tearDown();
    }

    public function testMissingCsrfRedirectsGracefullyToAdminRoutesWithFlashError(): void
    {
        $controller = new AdminAuthController();
        $cases = [
            ['login', '/manager_url/login'],
            ['sendResetLink', '/manager_url/forgot-password'],
            ['updatePassword', '/manager_url/forgot-password'],
            ['verify2fa', '/manager_url/2fa'],
            ['save2faSetup', '/manager_url/2fa/setup'],
        ];

        foreach ($cases as [$method, $expectedRedirect]) {
            $_SESSION = ['token' => bin2hex(random_bytes(32))];
            $_POST = ['_token' => 'wrong-token'];
            $GLOBALS['__testRedirect'] = null;

            $controller->{$method}();

            $this->assertSame($expectedRedirect, $GLOBALS['__testRedirect'], "{$method} must redirect back to admin route on CSRF failure.");
            $this->assertSame('Your session expired. Please refresh and try again.', $_SESSION['formError'] ?? null);
        }
    }

    public function testSendResetLinkWithValidCsrfStoresHashedTokenAndEmailsResetLink(): void
    {
        $this->pdo->prepare(
            'INSERT INTO account (id, email, password, firstName, lastName, type, status) VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            'ADMIN_01',
            'general@myfamilyplatform.com',
            password_hash('OldAdminPass123!', PASSWORD_BCRYPT),
            'General',
            'Admin',
            'super_admin',
            'active',
        ]);

        $csrf = bin2hex(random_bytes(32));
        $_SESSION['token'] = $csrf;
        $_POST = [
            '_token' => $csrf,
            'email'  => 'general@myfamilyplatform.com',
        ];

        $controller = new AdminAuthController();
        $controller->sendResetLink();

        $this->assertSame('/manager_url/forgot-password', $GLOBALS['__testRedirect']);
        $this->assertNotEmpty($_SESSION['formSuccess'] ?? '');

        $row = $this->pdo->query("SELECT reset_token, reset_token_expires_at FROM account WHERE id = 'ADMIN_01'")->fetch();
        $this->assertNotEmpty($row['reset_token'] ?? '');
        $this->assertSame(64, strlen((string) $row['reset_token']), 'SHA-256 token hash must be 64 hex chars.');
        $this->assertNotEmpty($row['reset_token_expires_at'] ?? '');

        $this->assertCount(1, $GLOBALS['__testMail']);
        $this->assertSame('general@myfamilyplatform.com', $GLOBALS['__testMail'][0]['to']);
    }

    public function testShowForgotPasswordPopsAndPassesFlashBannerData(): void
    {
        $_SESSION['formSuccess'] = 'If that email belongs to a registered super admin, reset instructions have been sent.';

        (new AdminAuthController())->showForgotPassword();

        $this->assertSame('admin.auth.forgotPassword', $GLOBALS['__testView']['path'] ?? null);
        $this->assertSame(
            'If that email belongs to a registered super admin, reset instructions have been sent.',
            $GLOBALS['__testView']['data']['formSuccess'] ?? null
        );
        $this->assertArrayNotHasKey('formSuccess', $_SESSION);
    }

    public function testUpdatePasswordWithCsrfAndResetTokenResetsPasswordAndClearsLockout(): void
    {
        $rawToken = bin2hex(random_bytes(32));
        $this->pdo->prepare(
            'INSERT INTO account (id, email, password, type, status, reset_token, reset_token_expires_at) VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            'ADMIN_02',
            'wale@myfamilyplatform.com',
            password_hash('OldPassword123!', PASSWORD_BCRYPT),
            'super_admin',
            'active',
            hash('sha256', $rawToken),
            date('Y-m-d H:i:s', time() + 1800),
        ]);

        $this->pdo->prepare(
            'INSERT INTO admin_login_attempts (email, ip_address, attempt_count, locked_until) VALUES (?, ?, ?, ?)'
        )->execute(['wale@myfamilyplatform.com', '127.0.0.1', 3, date('Y-m-d H:i:s', time() + 900)]);

        $csrf = bin2hex(random_bytes(32));
        $_SESSION['token'] = $csrf;
        $_POST = [
            '_token'           => $csrf,
            'token'            => $rawToken,
            'email'            => 'wale@myfamilyplatform.com',
            'password'         => 'NewSecurePass2026!',
            'password_confirm' => 'NewSecurePass2026!',
        ];

        (new AdminAuthController())->updatePassword();

        $this->assertSame('/manager_url/login', $GLOBALS['__testRedirect']);
        $this->assertNotEmpty($_SESSION['formSuccess'] ?? '');

        $updated = $this->pdo->query("SELECT password, reset_token, reset_token_expires_at FROM account WHERE id = 'ADMIN_02'")->fetch();
        $this->assertTrue(password_verify('NewSecurePass2026!', (string) ($updated['password'] ?? '')));
        $this->assertNull($updated['reset_token']);
        $this->assertNull($updated['reset_token_expires_at']);

        $lockouts = (int) $this->pdo->query("SELECT COUNT(*) FROM admin_login_attempts WHERE email = 'wale@myfamilyplatform.com'")->fetchColumn();
        $this->assertSame(0, $lockouts);
    }

    public function testShowLoginIgnoresMemberRehydratedSession(): void
    {
        $_SESSION['id'] = '318422WALLY';
        $_SESSION['auth'] = [
            'identifyCust' => '318422WALLY',
            'email'        => 'waleolaogunrac@gmail.com',
            'flow'         => 'authenticated',
            'type'         => 'super_admin',
        ];

        (new AdminAuthController())->showLogin();

        $this->assertNull($GLOBALS['__testRedirect']);
        $this->assertSame('admin.auth.login', $GLOBALS['__testView']['path'] ?? null);
    }

    public function testCreateSuperAdminInsertsAccountWhenAuthenticatedWithCsrf(): void
    {
        $csrf = bin2hex(random_bytes(32));
        $_SESSION = [
            'token' => $csrf,
            'auth'  => [
                'id'         => 'ADMIN_ROOT',
                'email'      => 'root@myfamilyplatform.com',
                'type'       => 'super_admin',
                '2fa_passed' => true,
            ],
        ];
        $_POST = [
            '_token'   => $csrf,
            'name'     => 'Alex Morgan',
            'email'    => 'alex.admin@myfamilyplatform.com',
            'password' => 'StrongAdminPass2026!',
        ];

        (new AdminAuthController())->createSuperAdmin();

        $this->assertSame('/manager_url/dashboard', $GLOBALS['__testRedirect']);
        $this->assertStringContainsString('created successfully', (string) ($_SESSION['formSuccess'] ?? ''));

        $created = $this->pdo->query("SELECT id, email, password, firstName, lastName, type, status, totp_enabled FROM account WHERE email = 'alex.admin@myfamilyplatform.com'")->fetch();
        $this->assertIsArray($created);
        $this->assertSame('super_admin', $created['type']);
        $this->assertSame('active', $created['status']);
        $this->assertSame('Alex', $created['firstName']);
        $this->assertSame('Morgan', $created['lastName']);
        $this->assertSame(0, (int) $created['totp_enabled']);
        $this->assertTrue(password_verify('StrongAdminPass2026!', (string) $created['password']));
    }
}
