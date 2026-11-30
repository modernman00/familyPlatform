<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\controller\members\ProfileWidgetsController;
use PHPUnit\Framework\TestCase;
use Src\Exceptions\UnauthorisedException;

final class ProfileWidgetsSummaryTest extends TestCase
{
    public function testUnauthenticatedSummaryRequestThrowsUnauthorisedException(): void
    {
        $prevSession = $_SESSION ?? [];
        $_SESSION = [];

        try {
            $this->expectException(UnauthorisedException::class);
            (new ProfileWidgetsController())->summary();
        } finally {
            $_SESSION = $prevSession;
        }
    }

    public function testLeftColumnCuratedActionsAndSingleKinshipSource(): void
    {
        $rootDir = dirname(__DIR__, 2);
        $leftCol = (string) file_get_contents($rootDir . '/resources/views/member/includes/leftColumn.blade.php');
        $router = (string) file_get_contents($rootDir . '/app/router/engagementRoute.php');

        self::assertStringContainsString('Family Goals', $leftCol);
        self::assertStringContainsString('More Tools &amp; Shortcuts', $leftCol);
        self::assertStringContainsString('Family RoundTable', $leftCol);
        self::assertStringContainsString('Gift Wishlists', $leftCol);
        self::assertStringNotContainsString('<i class="bi bi-palette-fill me-1.5" style="color: #f59e0b;"></i> 3D Avatar Studio', $leftCol);
        self::assertStringNotContainsString('id="kin-requests-root"', $leftCol);

        self::assertStringContainsString('/api/profile/widgets-summary', $router);
        self::assertStringContainsString('ProfileWidgetsController@summary', $router);
    }

    public function testHomeFeedAndUnifiedPersonalProfileSeparation(): void
    {
        $rootDir = dirname(__DIR__, 2);
        $profileBase = (string) file_get_contents($rootDir . '/resources/views/layouts/profileBase.blade.php');
        $profilePage = (string) file_get_contents($rootDir . '/resources/views/member/profilePage.blade.php');
        $navbar = (string) file_get_contents($rootDir . '/resources/views/layouts/navbar.blade.php');
        $leftCol = (string) file_get_contents($rootDir . '/resources/views/member/includes/leftColumn.blade.php');
        $rightCol = (string) file_get_contents($rootDir . '/resources/views/member/includes/rightColumn.blade.php');
        $middleCol = (string) file_get_contents($rootDir . '/resources/views/member/includes/middleColumn.blade.php');
        $getProfile = (string) file_get_contents($rootDir . '/resources/views/member/getProfile.blade.php');

        self::assertSame(1, substr_count($profileBase, '<title>'));
        self::assertStringNotContainsString("'PROFILE_PAGE'", $profilePage);
        self::assertStringContainsString("__('nav.home', 'Home Feed')", $navbar);
        self::assertStringContainsString('/allMembers/seeProfile/', $leftCol);
        self::assertStringNotContainsString('member.includes.thenNowTimeline', $rightCol);
        self::assertStringNotContainsString('getAllMembers', $rightCol);
        self::assertStringContainsString('Family Highlights, Checklists &amp; Suggested Kin', $middleCol);
        self::assertStringContainsString('id="see-profile-bootstrap"', $getProfile);
        self::assertStringContainsString('member.includes.thenNowTimeline', $getProfile);
        self::assertStringContainsString('id="spTimelinePostsCard"', $getProfile);
        self::assertStringContainsString('data-bs-target="#editProfileModal"', $getProfile);
        self::assertTrue(class_exists(\App\services\PostCreationService::class));
    }
}
