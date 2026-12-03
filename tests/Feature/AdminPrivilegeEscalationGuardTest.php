<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\controller\admin\AdminAuthController;
use App\controller\admin\AdminBlogController;
use App\controller\admin\AdminErasureController;
use App\controller\admin\AdminMembersController;
use App\controller\admin\AdminTelemetryController;
use App\controller\admin\Dashboard;
use App\controller\admin\ReviewApps;
use App\controller\admin\TotpSetupController;
use App\controller\CronController;
use App\controller\PlaybookController;
use App\middleware\SuperAdminGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Src\Exceptions\UnauthorisedException;

/**
 * Regression guard for the stabilisation Wave 1 P0 fixes:
 *  - a plain member session must never reach an /admin/* controller
 *  - ?vapid-public-key must never bypass router-level auth
 *  - the social cron must require CRON_SECRET and must not leak job payloads
 */
final class AdminPrivilegeEscalationGuardTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $sessionBackup = [];
    private mixed $cronSecretBackup = null;
    private bool $hadCronSecret = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sessionBackup = $_SESSION ?? [];
        $this->hadCronSecret = array_key_exists('CRON_SECRET', $_ENV);
        $this->cronSecretBackup = $_ENV['CRON_SECRET'] ?? null;
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->sessionBackup;
        unset($_REQUEST['secret'], $_SERVER['HTTP_X_CRON_SECRET']);
        if ($this->hadCronSecret) {
            $_ENV['CRON_SECRET'] = $this->cronSecretBackup;
        } else {
            unset($_ENV['CRON_SECRET']);
        }
        parent::tearDown();
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function nonAdminSessions(): array
    {
        return [
            'empty session'                  => [[]],
            'regular member'                 => [['id' => '42', 'famCode' => 'FAM1']],
            'member with users role flag'    => [['id' => '42', 'role' => 'admin']],
            'super_admin before 2FA passed'  => [['auth' => ['id' => '7', 'type' => 'super_admin', '2fa_passed' => false]]],
            'truthy-string 2FA is not true'  => [['auth' => ['id' => '7', 'type' => 'super_admin', '2fa_passed' => '1']]],
            'wrong auth type'                => [['auth' => ['id' => '7', 'type' => 'member', '2fa_passed' => true]]],
            'super_admin without id'         => [['auth' => ['type' => 'super_admin', '2fa_passed' => true]]],
            'auth is not an array'           => [['auth' => 'super_admin']],
        ];
    }

    /**
     * @param array<string, mixed> $session
     */
    #[DataProvider('nonAdminSessions')]
    public function testGuardRejectsEverythingThatIsNotAFullyAuthenticatedSuperAdmin(array $session): void
    {
        $this->assertFalse(SuperAdminGuard::isSuperAdmin($session));

        $this->expectException(UnauthorisedException::class);
        SuperAdminGuard::assertSuperAdmin($session);
    }

    public function testGuardAcceptsFullyAuthenticatedSuperAdminAndKeepsIdAsString(): void
    {
        $session = ['auth' => ['id' => '007', 'type' => 'super_admin', '2fa_passed' => true]];

        $this->assertTrue(SuperAdminGuard::isSuperAdmin($session));
        SuperAdminGuard::assertSuperAdmin($session);
        $this->assertSame('007', SuperAdminGuard::adminId($session), 'IDs must never be cast to int (leading zeros).');
    }

    /**
     * @return array<string, array{0: class-string}>
     */
    public static function adminControllers(): array
    {
        return [
            'AdminErasureController (GDPR erasure)' => [AdminErasureController::class],
            'ReviewApps'                            => [ReviewApps::class],
            'Dashboard'                             => [Dashboard::class],
            'AdminBlogController'                   => [AdminBlogController::class],
            'AdminMembersController'                => [AdminMembersController::class],
            'AdminTelemetryController'              => [AdminTelemetryController::class],
            'TotpSetupController'                   => [TotpSetupController::class],
        ];
    }

    /**
     * @param class-string $controller
     */
    #[DataProvider('adminControllers')]
    public function testPlainMemberSessionCannotConstructAnAdminController(string $controller): void
    {
        $_SESSION = ['id' => '42', 'famCode' => 'FAM1'];

        $this->expectException(UnauthorisedException::class);
        new $controller();
    }

    public function testAdminPlaybookRejectsPlainMemberSession(): void
    {
        $_SESSION = ['id' => '42', 'famCode' => 'FAM1'];

        $this->expectException(UnauthorisedException::class);
        (new PlaybookController())->adminPlaybook();
    }

    public function testRouterNoLongerTrustsRequestUriSubstringForVapidBypass(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/app/router/RouteDispatch.php');

        $this->assertStringNotContainsString(
            "str_contains(\$_SERVER['REQUEST_URI'], 'vapid-public-key')",
            $source,
            'A REQUEST_URI substring match lets "?vapid-public-key" bypass router auth on any route.'
        );
        $this->assertStringContainsString("\$method === 'vapidPublicKey'", $source);
    }

    public function testSocialCronRejectsMissingOrWrongSecretWithoutLeakingQueue(): void
    {
        $_ENV['CRON_SECRET'] = 'unit-test-secret';
        unset($_REQUEST['secret'], $_SERVER['HTTP_X_CRON_SECRET']);

        ob_start();
        (new CronController())->publishSocial();
        $missing = (string) ob_get_clean();
        $this->assertSame(403, http_response_code());
        $this->assertStringContainsString('"status":"error"', $missing);
        $this->assertStringNotContainsString('"job"', $missing);

        $_REQUEST['secret'] = 'wrong-secret';
        ob_start();
        (new CronController())->publishSocial();
        $wrong = (string) ob_get_clean();
        $this->assertSame(403, http_response_code());
        $this->assertStringNotContainsString('"job"', $wrong);
    }

    public function testSocialCronFailsClosedWhenServerHasNoSecretConfigured(): void
    {
        $_ENV['CRON_SECRET'] = '';
        $_REQUEST['secret'] = '';

        ob_start();
        (new CronController())->publishSocial();
        $out = (string) ob_get_clean();

        $this->assertSame(403, http_response_code(), 'hash_equals("", "") must not authenticate an unconfigured server.');
        $this->assertStringContainsString('"status":"error"', $out);
    }

    public function testSocialCronHandlesArraySecretParameterWithoutWarning(): void
    {
        $_ENV['CRON_SECRET'] = 'unit-test-secret';
        $_REQUEST['secret'] = ['bypass'];

        ob_start();
        (new CronController())->publishSocial();
        $out = (string) ob_get_clean();

        $this->assertSame(403, http_response_code());
        $this->assertStringContainsString('"status":"error"', $out);
    }

    public function testCreateSuperAdminRejectsPre2faSuperAdminSession(): void
    {
        $_SESSION = ['auth' => ['id' => '7', 'type' => 'super_admin', '2fa_passed' => false]];

        $this->expectException(UnauthorisedException::class);
        (new AdminAuthController())->createSuperAdmin();
    }
}
