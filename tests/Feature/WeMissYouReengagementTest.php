<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\services\InactivityScoringService;
use PDO;
use PHPUnit\Framework\TestCase;
use Src\Utility;

final class WeMissYouReengagementTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $this->pdo->exec('CREATE TABLE account (
            id TEXT PRIMARY KEY,
            email TEXT NOT NULL,
            type TEXT NOT NULL DEFAULT "member",
            status TEXT NOT NULL DEFAULT "approved",
            created_at TEXT NOT NULL,
            deleted_at TEXT NULL,
            email_unsubscribed INTEGER NOT NULL DEFAULT 0
        )');

        $this->pdo->exec('CREATE TABLE personal (
            id TEXT PRIMARY KEY,
            firstName TEXT NOT NULL,
            lastName TEXT NOT NULL,
            famCode TEXT NOT NULL
        )');

        $this->pdo->exec('CREATE TABLE contact (
            id TEXT PRIMARY KEY,
            email TEXT NULL,
            email_notifications TEXT NULL DEFAULT "on"
        )');

        $this->pdo->exec('CREATE TABLE family_nodes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id TEXT NOT NULL,
            created_at TEXT NOT NULL
        )');

        $this->pdo->exec('CREATE TABLE post (
            post_no INTEGER PRIMARY KEY AUTOINCREMENT,
            id TEXT NOT NULL,
            date_created TEXT NOT NULL,
            date_deleted TEXT NULL
        )');

        $this->pdo->exec('CREATE TABLE post_reactions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id TEXT NOT NULL
        )');

        $this->pdo->exec('CREATE TABLE audit_logs (
            no INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id TEXT NOT NULL,
            action TEXT NULL,
            status TEXT NULL,
            created_at TEXT NOT NULL
        )');

        $this->pdo->exec('CREATE TABLE login_events (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id TEXT NOT NULL,
            created_at TEXT NOT NULL
        )');

        $this->pdo->exec('CREATE TABLE user_lifecycle_events (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id TEXT NOT NULL,
            event_type TEXT NOT NULL,
            channel TEXT NOT NULL,
            metadata TEXT NULL,
            dispatched_at TEXT NOT NULL
        )');
    }

    public function testCalculateScoreRecognisesAuditStatusAndLoginEvents(): void
    {
        $oldReg = date('Y-m-d H:i:s', strtotime('-45 days'));
        $recentLogin = date('Y-m-d H:i:s', strtotime('-2 days'));

        $this->pdo->prepare('INSERT INTO account (id, email, status, created_at) VALUES (?, ?, ?, ?)')
            ->execute(['USR_ACTIVE', 'active@example.com', 'approved', $oldReg]);
        $this->pdo->prepare('INSERT INTO personal (id, firstName, lastName, famCode) VALUES (?, ?, ?, ?)')
            ->execute(['USR_ACTIVE', 'Ada', 'Okafor', 'OKAFOR01']);
        $this->pdo->prepare('INSERT INTO family_nodes (user_id, created_at) VALUES (?, ?)')
            ->execute(['USR_ACTIVE', $oldReg]);
        $this->pdo->prepare('INSERT INTO audit_logs (user_id, action, status, created_at) VALUES (?, ?, ?, ?)')
            ->execute(['USR_ACTIVE', '', 'success', $recentLogin]);

        $score = InactivityScoringService::calculateScore('USR_ACTIVE', $this->pdo);

        $this->assertGreaterThanOrEqual(1, $score['login_count_30d']);
        $this->assertLessThanOrEqual(3, $score['days_since_last_activity']);
        $this->assertSame('active', $score['tier']);
    }

    public function testFetchWeMissYouCandidatesFiltersActiveAndRespectsCooldown(): void
    {
        $oldReg = date('Y-m-d H:i:s', strtotime('-40 days'));
        $recentLogin = date('Y-m-d H:i:s', strtotime('-3 days'));
        $staleLogin = date('Y-m-d H:i:s', strtotime('-20 days'));
        $recentDispatch = date('Y-m-d H:i:s', strtotime('-5 days'));

        // 1. Active user (signed in 3 days ago) -> excluded
        $this->pdo->prepare('INSERT INTO account (id, email, status, created_at) VALUES (?, ?, ?, ?)')
            ->execute(['USR_1', 'u1@example.com', 'approved', $oldReg]);
        $this->pdo->prepare('INSERT INTO personal (id, firstName, lastName, famCode) VALUES (?, ?, ?, ?)')
            ->execute(['USR_1', 'Active', 'User', 'FAM1']);
        $this->pdo->prepare('INSERT INTO login_events (user_id, created_at) VALUES (?, ?)')
            ->execute(['USR_1', $recentLogin]);

        // 2. Inactive user (signed in 20 days ago, no recent we-miss-you) -> included
        $this->pdo->prepare('INSERT INTO account (id, email, status, created_at) VALUES (?, ?, ?, ?)')
            ->execute(['USR_2', 'u2@example.com', 'approved', $oldReg]);
        $this->pdo->prepare('INSERT INTO personal (id, firstName, lastName, famCode) VALUES (?, ?, ?, ?)')
            ->execute(['USR_2', 'Lapsed', 'User', 'FAM1']);
        $this->pdo->prepare('INSERT INTO login_events (user_id, created_at) VALUES (?, ?)')
            ->execute(['USR_2', $staleLogin]);

        // 3. Inactive user already emailed 5 days ago -> excluded by 30-day cooldown
        $this->pdo->prepare('INSERT INTO account (id, email, status, created_at) VALUES (?, ?, ?, ?)')
            ->execute(['USR_3', 'u3@example.com', 'approved', $oldReg]);
        $this->pdo->prepare('INSERT INTO personal (id, firstName, lastName, famCode) VALUES (?, ?, ?, ?)')
            ->execute(['USR_3', 'Cooled', 'User', 'FAM1']);
        $this->pdo->prepare('INSERT INTO login_events (user_id, created_at) VALUES (?, ?)')
            ->execute(['USR_3', $staleLogin]);
        $this->pdo->prepare('INSERT INTO user_lifecycle_events (user_id, event_type, channel, dispatched_at) VALUES (?, ?, ?, ?)')
            ->execute(['USR_3', InactivityScoringService::EVENT_WE_MISS_YOU, 'omni', $recentDispatch]);

        // 4. Unsubscribed inactive user -> excluded
        $this->pdo->prepare('INSERT INTO account (id, email, status, created_at, email_unsubscribed) VALUES (?, ?, ?, ?, 1)')
            ->execute(['USR_4', 'u4@example.com', 'approved', $oldReg]);
        $this->pdo->prepare('INSERT INTO personal (id, firstName, lastName, famCode) VALUES (?, ?, ?, ?)')
            ->execute(['USR_4', 'Unsub', 'User', 'FAM1']);

        $candidates = InactivityScoringService::fetchWeMissYouCandidates(14, 30, null, 100, $this->pdo);
        $ids = array_column($candidates, 'id');

        $this->assertSame(['USR_2'], $ids);
    }

    public function testWeMissYouEmailTemplateRendersBritishEnglishAndUnsubscribeLink(): void
    {
        $html = Utility::viewTemplateEmail('msg/lifecycle/inactivity_we_miss_you', [
            'data' => [
                'id'           => 'USR_2',
                'firstName'    => 'Tunde',
                'lastName'     => 'Adeyemi',
                'email'        => 'tunde@example.com',
                'famCode'      => 'ADEYEMI01',
                'magicUrl'     => 'https://olaogun.test/magic-login?token=abc',
                'daysInactive' => 21,
                'appInstalled' => false,
            ],
        ]);

        $this->assertIsString($html);
        $this->assertStringContainsString('We miss you!', $html);
        $this->assertStringContainsString('21 days', $html);
        $this->assertStringContainsString('Catch Up With Your Family (1-Click Sign In)', $html);
        $this->assertStringContainsString('Add to Home Screen', $html);
        $this->assertStringContainsString('/email/unsubscribe?', $html);
    }

    public function testPwaInstallStatusRouteAndControllerEnforceAuthAndCsrf(): void
    {
        $routes = (string) file_get_contents(dirname(__DIR__, 2) . '/app/router/engagementRoute.php');
        $this->assertStringContainsString('/api/pwa/install-status', $routes);

        $controller = (string) file_get_contents(dirname(__DIR__, 2) . '/app/controller/members/OnboardingController.php');
        $this->assertStringContainsString('public function recordPwaInstallStatus', $controller);
        $this->assertStringContainsString('CheckToken::tokenCheck()', $controller);
        $this->assertStringContainsString('pwa_app_installed', $controller);
    }
}
