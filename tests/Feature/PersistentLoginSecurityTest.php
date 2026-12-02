<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\controller\BaseController;
use App\controller\login\Code;
use PDO;
use PHPUnit\Framework\TestCase;
use Src\Db;
use Src\JwtHandler;

/**
 * Regression suite for persistent login integrity across:
 *  - Code::buildAuthoritativeLoginPayload() & Code::verify() (token_version > 1 preservation)
 *  - BaseController::rehydrateSession() (token_version validation, revocation, suspension)
 *  - Private session.save_path isolation in app/config/init.php
 */
final class PersistentLoginSecurityTest extends TestCase
{
    private PDO $pdo;
    private string $userId;
    private string $email;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo = Db::connect2();
        $suffix = bin2hex(random_bytes(5));
        $this->userId = 'PU_PERSIST_' . $suffix;
        $this->email = 'persist_' . $suffix . '@myfamilyplatform.com';

        $_SESSION = [];
        $_POST = [];
        $_GET = [];
        $_COOKIE = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REMOTE_ADDR'] = '203.0.113.42';
        $_SERVER['HTTP_USER_AGENT'] = 'PHPUnit/PersistentLoginTest';
        unset($_SERVER['CONTENT_TYPE'], $_SERVER['HTTP_ACCEPT']);
    }

    protected function tearDown(): void
    {
        $this->pdo->prepare('DELETE FROM code_mgt WHERE id = ? OR email = ?')->execute([$this->userId, $this->email]);
        $this->pdo->prepare('DELETE FROM login_events WHERE user_id = ?')->execute([$this->userId]);
        $this->pdo->prepare('DELETE FROM account WHERE id = ? OR email = ?')->execute([$this->userId, $this->email]);

        $_SESSION = [];
        $_POST = [];
        $_COOKIE = [];
        parent::tearDown();
    }

    private function seedAccount(int $tokenVersion = 7, string $status = 'approved', string $type = 'member'): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO account (id, email, password, type, status, token_version, deleted_at) VALUES (?, ?, ?, ?, ?, ?, NULL)'
        );
        $stmt->execute([
            $this->userId,
            $this->email,
            password_hash('ValidPass123!', PASSWORD_DEFAULT),
            $type,
            $status,
            $tokenVersion,
        ]);
    }

    public function test_build_authoritative_login_payload_preserves_db_token_version_when_pending_user_was_unset(): void
    {
        $payload = Code::buildAuthoritativeLoginPayload(
            $this->userId,
            null,
            [
                'id' => $this->userId,
                'email' => $this->email,
                'type' => 'member',
                'token_version' => 7,
                'password' => 'should-be-stripped',
            ]
        );

        $this->assertSame($this->userId, $payload['id']);
        $this->assertSame($this->email, $payload['email']);
        $this->assertSame('member', $payload['type']);
        $this->assertSame('users', $payload['role']);
        $this->assertSame(7, $payload['token_version']);
        $this->assertArrayNotHasKey('password', $payload);
        $this->assertArrayNotHasKey('password_hash', $payload);
    }

    public function test_code_verify_preserves_high_token_version_and_rehydrates_after_session_wipe(): void
    {
        $this->seedAccount(7, 'approved', 'member');

        $otp = strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
        $stmtCode = $this->pdo->prepare('INSERT INTO code_mgt (id, email, code) VALUES (?, ?, ?)');
        $stmtCode->execute([$this->userId, $this->email, $otp]);

        $csrf = bin2hex(random_bytes(32));
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['CONTENT_TYPE'] = 'application/x-www-form-urlencoded';
        $_SESSION = [
            'token' => $csrf,
            'auth' => [
                'identifyCust' => $this->userId,
                'email' => $this->email,
                '2FA_token_ts' => time(),
                'flow' => 'login',
                'pendingUser' => [
                    'id' => $this->userId,
                    'email' => $this->email,
                    'type' => 'member',
                    'role' => 'users',
                    'token_version' => 7,
                ],
            ],
        ];
        $_POST = [
            'token' => $csrf,
            'code' => $otp,
        ];

        ob_start();
        (new Code())->verify();
        $out = (string) ob_get_clean();

        $this->assertStringContainsString('Code verified successfully', $out);
        $this->assertSame($this->userId, $_SESSION['id'] ?? null);
        $this->assertTrue((bool) ($_SESSION['loggedIn'] ?? false));
        $this->assertSame('authenticated', $_SESSION['auth']['flow'] ?? null);
        $this->assertArrayNotHasKey('pendingUser', $_SESSION['auth']);

        // Confirm the authoritative payload produces a JWT that survives session wipe
        $stmtAcct = $this->pdo->prepare(
            'SELECT id, email, type, COALESCE(token_version, 1) AS token_version FROM account WHERE id = ? LIMIT 1'
        );
        $stmtAcct->execute([$this->userId]);
        $acctRow = $stmtAcct->fetch(PDO::FETCH_ASSOC);
        $this->assertIsArray($acctRow);

        $authPayload = Code::buildAuthoritativeLoginPayload($this->userId, null, $acctRow);
        $jwt = JwtHandler::jwtEncodeData($authPayload);

        $_SESSION = [];
        $cookieName = (string) ($_ENV['COOKIE_TOKEN_LOGIN'] ?? 'familyCookie');
        $_COOKIE[$cookieName] = $jwt;

        BaseController::rehydrateSession();

        $this->assertSame($this->userId, $_SESSION['id'] ?? null);
        $this->assertTrue((bool) ($_SESSION['loggedIn'] ?? false));
        $this->assertSame('authenticated', $_SESSION['auth']['flow'] ?? null);
    }

    public function test_rehydrate_session_rejects_stale_token_version_after_logout_revocation(): void
    {
        $this->seedAccount(8, 'approved', 'member');

        $jwt = JwtHandler::jwtEncodeData([
            'id' => $this->userId,
            'email' => $this->email,
            'role' => 'users',
            'token_version' => 7,
        ]);

        $cookieName = (string) ($_ENV['COOKIE_TOKEN_LOGIN'] ?? 'familyCookie');
        $_COOKIE[$cookieName] = $jwt;
        $_SESSION = [];

        BaseController::rehydrateSession();

        $this->assertArrayNotHasKey('id', $_SESSION);
        $this->assertArrayNotHasKey('loggedIn', $_SESSION);
    }

    public function test_rehydrate_session_rejects_poisoned_token_version_1_for_returning_user(): void
    {
        $this->seedAccount(7, 'approved', 'member');

        $jwt = JwtHandler::jwtEncodeData([
            'id' => $this->userId,
            'role' => 'users',
            'token_version' => 1,
        ]);

        $cookieName = (string) ($_ENV['COOKIE_TOKEN_LOGIN'] ?? 'familyCookie');
        $_COOKIE[$cookieName] = $jwt;
        $_SESSION = [];

        BaseController::rehydrateSession();

        $this->assertArrayNotHasKey('id', $_SESSION);
        $this->assertArrayNotHasKey('loggedIn', $_SESSION);
    }

    public function test_rehydrate_session_rejects_suspended_account_even_with_matching_token_version(): void
    {
        $this->seedAccount(7, 'suspended', 'member');

        $jwt = JwtHandler::jwtEncodeData([
            'id' => $this->userId,
            'email' => $this->email,
            'role' => 'users',
            'token_version' => 7,
        ]);

        $cookieName = (string) ($_ENV['COOKIE_TOKEN_LOGIN'] ?? 'familyCookie');
        $_COOKIE[$cookieName] = $jwt;
        $_SESSION = [];

        BaseController::rehydrateSession();

        $this->assertArrayNotHasKey('id', $_SESSION);
        $this->assertArrayNotHasKey('loggedIn', $_SESSION);
    }

    public function test_init_configures_private_session_storage_directory(): void
    {
        $sessionSaveDir = dirname(__DIR__, 2) . '/storage/framework/sessions';
        $this->assertDirectoryExists($sessionSaveDir);
        $this->assertTrue(is_writable($sessionSaveDir));

        $cmd = sprintf(
            'PATH=%s php -r %s',
            escapeshellarg('/opt/homebrew/bin:/usr/local/bin:' . (string) getenv('PATH')),
            escapeshellarg('require "vendor/autoload.php"; require "app/config/init.php"; echo json_encode(["save_path" => session_save_path(), "gc_maxlifetime" => (int) ini_get("session.gc_maxlifetime"), "gc_probability" => ini_get("session.gc_probability"), "gc_divisor" => ini_get("session.gc_divisor")]);')
        );
        $raw = (string) shell_exec($cmd);
        $info = json_decode($raw, true);

        $this->assertIsArray($info);
        $this->assertSame(realpath($sessionSaveDir), realpath((string) ($info['save_path'] ?? '')));
        $this->assertGreaterThanOrEqual(2592000, (int) ($info['gc_maxlifetime'] ?? 0));
    }
}
