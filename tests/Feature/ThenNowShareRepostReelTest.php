<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\controller\members\PostMessage;
use App\controller\members\ReelsController;
use App\controller\PostShareController;
use App\model\PostComparison;
use App\model\Reel;
use PDO;
use PHPUnit\Framework\TestCase;
use Src\Db;

/**
 * Verifies Then & Now WhatsApp sharing (OG metadata), Feed reposting (cloning post_comparisons),
 * and Time-Warp Reel publishing (hydrating 60fps time_warp_comparison storyboard + adversarial IDOR/CSRF checks).
 */
final class ThenNowShareRepostReelTest extends TestCase
{
    private PDO $pdo;
    /** @var array<int> */
    private array $postNos = [];
    /** @var array<int> */
    private array $reelIds = [];
    /** @var array<string> */
    private array $userIds = ['PU_TN_AUTHOR', 'PU_TN_RELATIVE', 'PU_TN_OUTSIDER'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo = Db::connect2();

        // Provision test members across two isolated families
        $insPersonal = $this->pdo->prepare(
            "INSERT INTO personal (id, firstName, lastName, famCode)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE firstName = VALUES(firstName), lastName = VALUES(lastName), famCode = VALUES(famCode)"
        );
        $insPersonal->execute(['PU_TN_AUTHOR', 'Adaeze', 'Okafor', 'PU_TN_FAM_ALPHA']);
        $insPersonal->execute(['PU_TN_RELATIVE', 'Chinedu', 'Okafor', 'PU_TN_FAM_ALPHA']);
        $insPersonal->execute(['PU_TN_OUTSIDER', 'Stranger', 'User', 'PU_TN_FAM_OMEGA']);
    }

    protected function tearDown(): void
    {
        foreach ($this->reelIds as $rId) {
            $this->pdo->prepare('DELETE FROM family_reels WHERE id = ?')->execute([$rId]);
        }
        foreach ($this->postNos as $no) {
            $this->pdo->prepare('DELETE FROM post_comparisons WHERE post_no = ? OR parent_post_no = ?')->execute([$no, $no]);
            $this->pdo->prepare('DELETE FROM post WHERE post_no = ? OR repost_of_post_no = ?')->execute([$no, $no]);
        }
        foreach ($this->userIds as $uid) {
            $this->pdo->prepare('DELETE FROM family_reels WHERE user_id = ?')->execute([$uid]);
            $this->pdo->prepare('DELETE FROM personal WHERE id = ?')->execute([$uid]);
        }
        $_SESSION = [];
        $_POST = [];
        $_GET = [];
        unset($_SERVER['HTTP_X_CSRF_TOKEN'], $_SERVER['HTTP_ACCEPT'], $_SERVER['HTTP_USER_AGENT']);
        parent::tearDown();
    }

    private function createComparisonPost(
        string $authorId = 'PU_TN_AUTHOR',
        string $famCode = 'PU_TN_FAM_ALPHA',
        string $beforeLabel = '1998',
        string $afterLabel = '2026',
        bool $allowSharing = true
    ): int {
        $mediaMeta = json_encode(['allow_sharing' => $allowSharing]);
        $stmt = $this->pdo->prepare(
            "INSERT INTO post (id, fullName, postMessage, postFamCode, post_img0, post_img1, media_meta, post_status)
             VALUES (?, 'Adaeze Okafor', 'Look how much we have grown!', ?, 'vintage_1998.jpg', 'recreation_2026.jpg', ?, 'published')"
        );
        $stmt->execute([$authorId, $famCode, $mediaMeta]);
        $postNo = (int)$this->pdo->lastInsertId();
        $this->postNos[] = $postNo;

        PostComparison::createForPost($postNo, $beforeLabel, $afterLabel, null, 'classic', false, true);
        return $postNo;
    }

    public function testRepostingThenAndNowPostClonesComparisonRow(): void
    {
        $origPostNo = $this->createComparisonPost();

        $_SESSION = [
            'id' => 'PU_TN_RELATIVE',
            'famCode' => 'PU_TN_FAM_ALPHA',
            'token' => 'test_csrf_token_repost_123',
        ];
        $_POST = [
            'token' => 'test_csrf_token_repost_123',
            'reflection_message' => 'Still smiling 28 years later!',
        ];
        $_SERVER['HTTP_X_CSRF_TOKEN'] = 'test_csrf_token_repost_123';

        ob_start();
        PostMessage::repostPost($origPostNo);
        $raw = (string)ob_get_clean();

        $json = json_decode($raw, true);
        $this->assertIsArray($json, 'Expected JSON response from repostPost: ' . $raw);
        $this->assertSame('success', $json['status'] ?? '');
        $newPostNo = (int)($json['new_post_no'] ?? 0);
        $this->assertGreaterThan(0, $newPostNo);
        $this->postNos[] = $newPostNo;

        // Verify post_comparisons row was cloned onto the reposted post
        $hydrated = PostComparison::getForPosts([$newPostNo]);
        $this->assertArrayHasKey($newPostNo, $hydrated);
        $this->assertSame('vintage_1998.jpg', $hydrated[$newPostNo]['before_img']);
        $this->assertSame('recreation_2026.jpg', $hydrated[$newPostNo]['after_img']);
        $this->assertSame('1998', $hydrated[$newPostNo]['before_label']);
        $this->assertSame('2026', $hydrated[$newPostNo]['after_label']);
        $this->assertSame(28, $hydrated[$newPostNo]['years_delta']);
    }

    public function testCreateThenNowTimeWarpReelHydratesTimeWarpStoryboard(): void
    {
        $origPostNo = $this->createComparisonPost();

        $_SESSION = [
            'id' => 'PU_TN_RELATIVE',
            'famCode' => 'PU_TN_FAM_ALPHA',
            'token' => 'test_csrf_token_reel_456',
        ];
        $_POST = [
            'token' => 'test_csrf_token_reel_456',
            'post_no' => $origPostNo,
            'caption' => 'Our family Time-Warp!',
        ];
        $_SERVER['HTTP_X_CSRF_TOKEN'] = 'test_csrf_token_reel_456';

        $controller = new ReelsController();
        ob_start();
        $controller->createThenNowTimeWarpReel();
        $raw = (string)ob_get_clean();

        $json = json_decode($raw, true);
        $this->assertIsArray($json, 'Expected JSON response from createThenNowTimeWarpReel: ' . $raw);
        $this->assertSame('success', $json['status'] ?? '');
        $reelId = (int)($json['reel_id'] ?? 0);
        $this->assertGreaterThan(0, $reelId);
        $this->reelIds[] = $reelId;

        $reel = Reel::getReelById($reelId, 'PU_TN_RELATIVE');
        $this->assertNotNull($reel);
        $this->assertStringStartsWith('/api/reels/time-warp-player?', (string)$reel['video_url']);
        $this->assertIsArray($reel['weekly_storyboard'] ?? null);
        $this->assertTrue((bool)($reel['weekly_storyboard']['is_time_warp'] ?? false));

        $scenes = $reel['weekly_storyboard']['scenes'] ?? [];
        $this->assertNotEmpty($scenes);
        $this->assertSame('time_warp_comparison', $scenes[0]['type'] ?? '');
        $this->assertSame('/resources/images/post/vintage_1998.jpg', $scenes[0]['before_url'] ?? '');
        $this->assertSame('/resources/images/post/recreation_2026.jpg', $scenes[0]['after_url'] ?? '');
        $this->assertSame('1998', $scenes[0]['before_label'] ?? '');
        $this->assertSame('2026', $scenes[0]['after_label'] ?? '');
        $this->assertStringContainsString('28 Years Apart', (string)($scenes[0]['delta_badge'] ?? ''));
    }

    public function testAdversarialUnauthenticatedAndCrossFamilyIdorAndLockedSharingAreBlocked(): void
    {
        $origPostNo = $this->createComparisonPost();
        $lockedPostNo = $this->createComparisonPost('PU_TN_AUTHOR', 'PU_TN_FAM_ALPHA', '1995', '2026', false);

        // 1a. Unauthenticated controller instantiation -> throws UnauthorisedException via BaseController
        $_SESSION = [];
        $caughtUnauth = false;
        try {
            new ReelsController();
        } catch (\Src\Exceptions\UnauthorisedException) {
            $caughtUnauth = true;
        }
        $this->assertTrue($caughtUnauth, 'BaseController must block unauthenticated ReelsController instantiation');

        // 1b. Session dropped before action call -> 401 JSON
        $_SESSION = ['id' => 'PU_TN_OUTSIDER', 'famCode' => 'PU_TN_FAM_OMEGA'];
        $controller = new ReelsController();
        $_SESSION = [];
        $_POST = ['post_no' => $origPostNo];
        ob_start();
        $controller->createThenNowTimeWarpReel();
        $raw401 = (string)ob_get_clean();
        $this->assertSame(401, http_response_code());
        $this->assertStringContainsString('Unauthorised', $raw401);

        // 2. Cross-Family IDOR attempt by PU_TN_OUTSIDER -> 403
        $_SESSION = [
            'id' => 'PU_TN_OUTSIDER',
            'famCode' => 'PU_TN_FAM_OMEGA',
            'token' => 'csrf_outsider_789',
        ];
        $_POST = [
            'token' => 'csrf_outsider_789',
            'post_no' => $origPostNo,
        ];
        $_SERVER['HTTP_X_CSRF_TOKEN'] = 'csrf_outsider_789';
        ob_start();
        $controller->createThenNowTimeWarpReel();
        $raw403 = (string)ob_get_clean();
        $this->assertSame(403, http_response_code());
        $this->assertStringContainsString('permission', $raw403);

        // 3. Relative attempting to share a comparison when author turned off sharing -> 403
        $_SESSION = [
            'id' => 'PU_TN_RELATIVE',
            'famCode' => 'PU_TN_FAM_ALPHA',
            'token' => 'csrf_rel_789',
        ];
        $_POST = [
            'token' => 'csrf_rel_789',
            'post_no' => $lockedPostNo,
        ];
        $_SERVER['HTTP_X_CSRF_TOKEN'] = 'csrf_rel_789';
        ob_start();
        $controller->createThenNowTimeWarpReel();
        $rawLocked = (string)ob_get_clean();
        $this->assertSame(403, http_response_code());
        $this->assertStringContainsString('turned off sharing', $rawLocked);
    }

    public function testWhatsAppCrawlerReceivesThenAndNowOpenGraphMetadata(): void
    {
        $origPostNo = $this->createComparisonPost();

        $_GET = ['crawler' => '1'];
        $_SERVER['HTTP_ACCEPT'] = 'application/json';
        $_SERVER['HTTP_USER_AGENT'] = 'WhatsApp/2.24.10 i';

        $shareCtrl = new PostShareController();
        ob_start();
        $shareCtrl->handlePostLink($origPostNo);
        $raw = (string)ob_get_clean();

        $json = json_decode($raw, true);
        $this->assertIsArray($json);
        $this->assertSame('success', $json['status'] ?? '');
        $this->assertStringContainsString('Then & Now', (string)($json['ogTitle'] ?? ''));
        $this->assertStringContainsString('1998 → 2026', (string)($json['ogTitle'] ?? ''));
        $this->assertStringContainsString('Time-Warp', (string)($json['ogDescription'] ?? ''));
    }
}
