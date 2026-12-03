<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\controller\members\AtgGifController;
use App\controller\members\PosterStudioController;
use App\controller\members\TelemetryController;
use App\controller\ServeImgController;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Regression guard for Wave 1 (ReviewApps POST+CSRF) and Wave 2 P1 hardening:
 *  - ReviewApps mutations are POST-only with CSRF checks
 *  - TelemetryController::getStats requires super-admin & recordEvent caps body size
 *  - /api/poster-studio/render requires member auth (no router closure bypass)
 *  - AtgGifController::synthesize enforces CSRF
 *  - ServeImgController enforces image MIME allowlist and SSRF host/IP guards
 */
final class Wave2SecurityHardeningTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $sessionBackup = [];

    /** @var array<string, mixed> */
    private array $postBackup = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->sessionBackup = $_SESSION ?? [];
        $this->postBackup = $_POST;
        $_SESSION = [];
        $_POST = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->sessionBackup;
        $_POST = $this->postBackup;
        parent::tearDown();
    }

    public function testReviewAppsMutationsUsePostRoutesAndCsrfInController(): void
    {
        $root = dirname(__DIR__, 2);
        $adminRoutes = (string) file_get_contents($root . '/app/router/admin.php');
        foreach (['approval', 'delete', 'decline', 'cancel'] as $action) {
            $this->assertStringNotContainsString(
                "\$router->map('GET', '/admin/reviewApps/{$action}'",
                $adminRoutes,
                "GET mutation route for /admin/reviewApps/{$action} must not exist."
            );
            $this->assertStringContainsString(
                "\$router->map('POST', '/admin/reviewApps/{$action}'",
                $adminRoutes
            );
        }

        $controllerSource = (string) file_get_contents($root . '/app/controller/admin/ReviewApps.php');
        $this->assertSame(4, substr_count($controllerSource, 'CheckToken::tokenCheck()'));
        $this->assertStringNotContainsString("\$_GET['id']", $controllerSource);
    }

    public function testTelemetryStatsRejectsAnonymousAndPlainMemberSessions(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $controller = new TelemetryController($pdo);

        $_SESSION = [];
        ob_start();
        $controller->getStats();
        $anonBody = (string) ob_get_clean();
        $this->assertSame(403, http_response_code());
        $this->assertStringContainsString('Forbidden', $anonBody);

        $_SESSION = ['id' => 'member_42', 'famCode' => 'FAM1'];
        ob_start();
        $controller->getStats();
        $memberBody = (string) ob_get_clean();
        $this->assertSame(403, http_response_code());
        $this->assertStringContainsString('Forbidden', $memberBody);
    }

    public function testTelemetryRecordEventRejectsOversizedPayload(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $controller = new TelemetryController($pdo);

        $_POST = ['blob' => str_repeat('A', 70000)];
        ob_start();
        $controller->recordEvent();
        $body = (string) ob_get_clean();

        $this->assertSame(413, http_response_code());
        $this->assertStringContainsString('too large', $body);
    }

    public function testPosterStudioRenderRequiresAuthAndRouterUsesControllerMethod(): void
    {
        $routerSource = (string) file_get_contents(dirname(__DIR__, 2) . '/app/router/router.php');
        $this->assertStringContainsString(
            "PosterStudioController@render",
            $routerSource,
            '/api/poster-studio/render must route through PosterStudioController@render, not an unauthenticated closure.'
        );

        $_SESSION = [];
        ob_start();
        (new PosterStudioController())->render();
        $out = (string) ob_get_clean();
        $this->assertSame(401, http_response_code());
        $this->assertStringContainsString('Authentication required', $out);
    }

    public function testAtgGifSynthesizeRejectsMissingAuthAndMissingCsrf(): void
    {
        $_SESSION = [];
        ob_start();
        (new AtgGifController())->synthesize();
        $unauth = (string) ob_get_clean();
        $this->assertSame(401, http_response_code());
        $this->assertStringContainsString('Authentication required', $unauth);

        $_SESSION = ['id' => 'member_42', 'token' => bin2hex(random_bytes(32))];
        $_POST = ['family_name' => 'Test'];
        ob_start();
        (new AtgGifController())->synthesize();
        $noCsrf = (string) ob_get_clean();
        $this->assertSame(403, http_response_code());
        $this->assertStringContainsString('session token', $noCsrf);
    }

    public function testServeImgMimeAllowlistBlocksSvgHtmlAndPhp(): void
    {
        $this->assertTrue(ServeImgController::isAllowedImageMime('image/jpeg'));
        $this->assertTrue(ServeImgController::isAllowedImageMime('image/png'));
        $this->assertTrue(ServeImgController::isAllowedImageMime('image/webp'));
        $this->assertTrue(ServeImgController::isAllowedImageMime('image/avif'));
        $this->assertTrue(ServeImgController::isAllowedImageMime('image/gif'));

        $this->assertFalse(ServeImgController::isAllowedImageMime('image/svg+xml'));
        $this->assertFalse(ServeImgController::isAllowedImageMime('text/html'));
        $this->assertFalse(ServeImgController::isAllowedImageMime('application/x-php'));
        $this->assertFalse(ServeImgController::isAllowedImageMime('application/javascript'));
    }

    public function testServeImgExternalStreamGuardRejectsUnsafeSchemesIpLiteralsAndUntrustedHosts(): void
    {
        $this->assertFalse(ServeImgController::isSafeExternalStreamUrl('http://lh3.googleusercontent.com/video.mp4'));
        $this->assertFalse(ServeImgController::isSafeExternalStreamUrl('https://127.0.0.1/video.mp4'));
        $this->assertFalse(ServeImgController::isSafeExternalStreamUrl('https://169.254.169.254/latest/meta-data'));
        $this->assertFalse(ServeImgController::isSafeExternalStreamUrl('https://localhost/video.mp4'));
        $this->assertFalse(ServeImgController::isSafeExternalStreamUrl('https://evil.internal/video.mp4'));
        $this->assertFalse(ServeImgController::isSafeExternalStreamUrl('file:///etc/passwd'));
    }

    public function testServeImgReelThumbEnforcesMimeAllowlistAndDnsPinningFailClosed(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/app/controller/ServeImgController.php');

        $this->assertStringContainsString('CURLOPT_RESOLVE', $source);
        $this->assertStringNotContainsString('finfo_close(', $source);
        $this->assertStringNotContainsString('curl_close(', $source);
        $this->assertSame(3, substr_count($source, '$this->assertSafeImageMime('));
    }

    public function testAtgGifControllerUsesRealLimiterNotNoOpAnalyticsCount(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/app/controller/members/AtgGifController.php');
        $this->assertStringNotContainsString('AnalyticsService::isRateLimited', $source);
        $this->assertSame(2, substr_count($source, 'Limiter::limit('));
    }
}
