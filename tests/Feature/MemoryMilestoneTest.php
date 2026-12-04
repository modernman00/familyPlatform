<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\controller\members\MemoryMilestoneController;
use App\services\MemoryMilestoneService;
use PDO;
use Tests\Support\SocialFeedTestCase;

/**
 * MemoryMilestoneTest
 *
 * Verifies the nostalgia memory lookup, milestone anniversary calculations,
 * IDOR security boundaries, and 1-click feed resharing.
 */
final class MemoryMilestoneTest extends SocialFeedTestCase
{
    private MemoryMilestoneService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new MemoryMilestoneService($this->pdo);

        // Seed personal table entry for author
        $stmt = $this->pdo->prepare("INSERT INTO personal (id, firstName, lastName, famCode, day, month, year) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $this->authorId,
            'TestFirstName',
            'TestLastName',
            $this->famCode,
            (int)date('j'),
            (string)date('F'),
            (int)date('Y') - 30,
        ]);
    }

    protected function tearDown(): void
    {
        $this->pdo->prepare("DELETE FROM personal WHERE id = ?")->execute([$this->authorId]);
        parent::tearDown();
    }

    public function testNostalgiaMemoriesSurfacesPastYearPostsOnSameDay(): void
    {
        // Seed post from exactly 2 years ago today
        $pastDate = date('Y-m-d H:i:s', strtotime('-2 years'));
        $stmt = $this->pdo->prepare(
            "INSERT INTO post (id, fullName, postMessage, postFamCode, post_status, date_created)
             VALUES (?, ?, ?, ?, 'published', ?)"
        );
        $stmt->execute([
            $this->authorId,
            'Nostalgia Author',
            'Cherished memories from 2 years ago at the beach!',
            $this->famCode,
            $pastDate,
        ]);
        $postNo = (int)$this->pdo->lastInsertId();

        $memories = $this->service->getNostalgiaMemories($this->authorId, [$this->famCode]);

        $this->assertNotEmpty($memories);
        $found = false;
        foreach ($memories as $m) {
            if ($m['post_no'] === $postNo) {
                $found = true;
                $this->assertSame(2, $m['years_ago']);
                $this->assertSame('2 years ago today', $m['years_ago_label']);
                $this->assertSame('Cherished memories from 2 years ago at the beach!', $m['postMessage']);
            }
        }
        $this->assertTrue($found, 'Past year post was not returned in nostalgia memories');

        // Cleanup
        $this->pdo->prepare("DELETE FROM post WHERE post_no = ?")->execute([$postNo]);
    }

    public function testNostalgiaMemoriesEnforcesFamilyIsolation(): void
    {
        $otherFamCode = 'OTHER_FAM_' . bin2hex(random_bytes(4));
        $pastDate = date('Y-m-d H:i:s', strtotime('-1 year'));

        $stmt = $this->pdo->prepare(
            "INSERT INTO post (id, fullName, postMessage, postFamCode, post_status, date_created)
             VALUES (?, ?, ?, ?, 'published', ?)"
        );
        $stmt->execute([
            'other_user_' . bin2hex(random_bytes(4)),
            'Other Family Person',
            'Secret other family memory',
            $otherFamCode,
            $pastDate,
        ]);
        $postNo = (int)$this->pdo->lastInsertId();

        // Current user should NOT see other family's memory
        $memories = $this->service->getNostalgiaMemories($this->authorId, [$this->famCode]);
        $postNos = array_column($memories, 'post_no');

        $this->assertNotContains($postNo, $postNos, 'IDOR violation: Cross-family memory leaked');

        // Cleanup
        $this->pdo->prepare("DELETE FROM post WHERE post_no = ?")->execute([$postNo]);
    }

    public function testUpcomingMilestonesDetectsBirthdays(): void
    {
        $milestones = $this->service->getUpcomingMilestones($this->authorId, [$this->famCode], 7);

        $this->assertNotEmpty($milestones);
        $found = false;
        foreach ($milestones as $m) {
            if ($m['user_id'] === $this->authorId && $m['type'] === 'birthday') {
                $found = true;
                $this->assertStringContainsString("TestFirstName", $m['title']);
                $this->assertSame('Today! 🎉', $m['date_badge']);
                $this->assertStringContainsString('30th Milestone', $m['subtitle']);
            }
        }
        $this->assertTrue($found, 'Birthday milestone for active user was not calculated');
    }

    public function testShareMemoryToFeedCreatesNewReflectionPost(): void
    {
        // 1. Seed original post
        $postNo = $this->seedPost('Original memory caption from our picnic');

        // 2. Reshare memory
        $result = $this->service->shareMemoryToFeed(
            userId: $this->authorId,
            postNo: $postNo,
            reflectionMessage: 'Can not believe how fast time flies!',
            famCode: $this->famCode
        );

        $this->assertSame('success', $result['status']);
        $newPostNo = (int)($result['new_post_no'] ?? 0);
        $this->assertGreaterThan(0, $newPostNo);

        // 3. Verify in database
        $stmt = $this->pdo->prepare("SELECT * FROM post WHERE post_no = ?");
        $stmt->execute([$newPostNo]);
        $newPost = $stmt->fetch(PDO::FETCH_ASSOC);

        $this->assertIsArray($newPost);
        $this->assertStringContainsString('Memory Flashback', (string)($newPost['postMessage'] ?? ''));
        $this->assertStringContainsString('Can not believe how fast time flies!', (string)($newPost['postMessage'] ?? ''));
        $this->assertStringContainsString('Original memory caption from our picnic', (string)($newPost['postMessage'] ?? ''));

        // Cleanup
        $this->pdo->prepare("DELETE FROM post WHERE post_no = ?")->execute([$newPostNo]);
    }

    public function testControllerGetMemoriesAndMilestonesOutput(): void
    {
        $controller = new MemoryMilestoneController($this->service);

        ob_start();
        $controller->getMemoriesAndMilestones();
        $output = ob_get_clean();

        $this->assertNotFalse($output);
        $json = json_decode((string)$output, true);

        $this->assertSame('success', $json['status'] ?? null);
        $this->assertArrayHasKey('data', $json);
        $this->assertArrayHasKey('memories', $json['data']);
        $this->assertArrayHasKey('milestones', $json['data']);
    }

    public function testAnniversaryCardCreateUrlPreFillsOccasionAndRecipient(): void
    {
        $url = $this->service->buildAnniversaryCardCreateUrl("Ada & Tunde's Anniversary", '10th Tin Anniversary 🔔');
        $this->assertStringStartsWith('/member/festive-cards?', $url);
        $this->assertStringContainsString('occasion=wedding', $url);
        $this->assertStringContainsString('recipient=Ada+%26+Tunde', $url);
        $this->assertStringContainsString('headline=Happy+10th+Tin+Anniversary', $url);
    }

    public function testNotificationEnrichmentAttachesCelebratoryCardContextForAnniversaries(): void
    {
        $_SESSION['id'] = $this->authorId;
        $_SESSION['famCode'] = $this->famCode;
        $_SESSION['famCodes'] = [$this->famCode];

        $tokenOwn = bin2hex(random_bytes(8));
        $tokenOther = bin2hex(random_bytes(8));
        $otherFamCode = 'OTHER_FAM_' . bin2hex(random_bytes(4));

        $insertCard = $this->pdo->prepare(
            "INSERT INTO festive_cards (uuid, share_token, user_id, fam_code, occasion, template_style, theme, headline, verse, sign_off, sender_name)
             VALUES (?, ?, ?, ?, 'wedding', 'classic', 'onyx_gold', ?, 'Happy anniversary!', 'With love', ?)"
        );
        $insertCard->execute([bin2hex(random_bytes(16)), $tokenOwn, $this->authorId, $this->famCode, 'Golden Anniversary Card', 'Ada']);
        $insertCard->execute([bin2hex(random_bytes(16)), $tokenOther, 'other_user', $otherFamCode, 'Secret Other Family Card', 'Stranger']);

        $items = [
            [
                'no' => 101,
                'notification_type' => 'Milestones',
                'notification_name' => "💍 Ada & Tunde's Anniversary",
                'notification_content' => "Happy Anniversary! Ada & Tunde's Anniversary is today (10th Tin Anniversary).",
                'action_url' => '/profilePage#memoriesCard',
            ],
            [
                'no' => 102,
                'notification_type' => 'Comment',
                'notification_name' => 'New comment',
                'notification_content' => 'Someone commented on your post.',
                'action_url' => '/profilePage',
            ],
        ];

        $enriched = \App\controller\NotificationController::enrichWithActionUrls($items, $this->authorId);

        // Anniversary notification has prominent card CTA + only own family's created card
        $this->assertArrayHasKey('celebration_card_url', $enriched[0]);
        $this->assertStringContainsString('/member/festive-cards?occasion=wedding', (string)$enriched[0]['celebration_card_url']);
        $this->assertArrayHasKey('celebration_cards', $enriched[0]);
        $tokens = array_column($enriched[0]['celebration_cards'], 'share_token');
        $this->assertContains($tokenOwn, $tokens);
        $this->assertNotContains($tokenOther, $tokens, 'IDOR violation: Cross-family celebratory card leaked');

        // Non-anniversary notification does NOT receive celebratory card metadata
        $this->assertArrayNotHasKey('celebration_card_url', $enriched[1]);
        $this->assertArrayNotHasKey('celebration_cards', $enriched[1]);

        // Cleanup
        $this->pdo->prepare("DELETE FROM festive_cards WHERE share_token IN (?, ?)")->execute([$tokenOwn, $tokenOther]);
    }

    public function testAdvanceMilestoneNotificationsAndFeedPostsDispatched(): void
    {
        // Seed an upcoming family event in 6 days
        $targetDate = date('Y-m-d', strtotime('+6 days'));
        $stmtEvent = $this->pdo->prepare(
            "INSERT INTO events (id, eventName, eventDate, eventType, eventFrequency, eventCode)
             VALUES (?, ?, ?, 'Birthday', 'Annually', ?)"
        );
        $stmtEvent->execute([$this->authorId, 'Advance Test Birthday', $targetDate, $this->famCode]);
        $eventId = (int)$this->pdo->lastInsertId();

        // 1. Dispatch notifications for author
        $res = $this->service->dispatchDailyMemoriesAndMilestonesForUser($this->authorId, [$this->famCode]);
        $this->assertGreaterThanOrEqual(1, $res['milestones_dispatched']);

        // Verify notification in orchestration table with canonical 7d tag
        $stmtNotif = $this->pdo->prepare(
            "SELECT * FROM notification_orchestration WHERE user_id = ? AND tag LIKE 'milestone-event-%-7d-%'"
        );
        $stmtNotif->execute([$this->authorId]);
        $notifRow = $stmtNotif->fetch(PDO::FETCH_ASSOC);
        $this->assertIsArray($notifRow);
        $this->assertStringContainsString('Advance Test Birthday', (string)($notifRow['title'] ?? ''));

        // 2. Dispatch feed announcement for family
        $feedRes = $this->service->dispatchMilestoneFeedPostsForFamily($this->famCode, 7);
        $this->assertGreaterThanOrEqual(1, $feedRes['published_count']);

        // Verify timeline feed post created
        $stmtPost = $this->pdo->prepare(
            "SELECT * FROM post WHERE postFamCode = ? AND id = 'FAMILY_HISTORIAN' AND postMessage LIKE '%Advance Test Birthday%'"
        );
        $stmtPost->execute([$this->famCode]);
        $postRow = $stmtPost->fetch(PDO::FETCH_ASSOC);
        $this->assertIsArray($postRow);
        $this->assertNotEmpty($postRow);

        if (extension_loaded('gd') && function_exists('imagettftext')) {
            $this->assertNotEmpty($postRow['post_img0']);
            $this->assertStringStartsWith('historian_milestone_spotlight_', (string)$postRow['post_img0']);
        }

        // 3. Verify Idempotency - second run must not duplicate
        $resRerun = $this->service->dispatchDailyMemoriesAndMilestonesForUser($this->authorId, [$this->famCode]);
        $this->assertSame(0, $resRerun['milestones_dispatched']);

        $feedResRerun = $this->service->dispatchMilestoneFeedPostsForFamily($this->famCode, 7);
        $this->assertSame(0, $feedResRerun['published_count']);

        // Cleanup
        $cleanEventStmt = $this->pdo->prepare("DELETE FROM events WHERE no = ?");
        $cleanEventStmt->execute([$eventId]);

        if (!empty($postRow['post_no'])) {
            $cleanPostNo = (int)$postRow['post_no'];
            $cleanPostStmt = $this->pdo->prepare("DELETE FROM post WHERE post_no = ?");
            $cleanPostStmt->execute([$cleanPostNo]);
        }

        $cleanRunStmt = $this->pdo->prepare("DELETE FROM family_milestone_feed_runs WHERE family_code = ?");
        $cleanRunStmt->execute([$this->famCode]);
    }

    public function testBirthdayMilestoneFeedPostOmitsAge(): void
    {
        $targetDate = new \DateTimeImmutable('+5 days');
        $birthYear = (int)$targetDate->format('Y') - 44;
        $bdayUserId = 'bday_no_age_' . bin2hex(random_bytes(4));

        $stmt = $this->pdo->prepare(
            "INSERT INTO personal (id, firstName, lastName, famCode, day, month, year) VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            $bdayUserId,
            'Temitope',
            'Olaogun',
            $this->famCode,
            (int)$targetDate->format('j'),
            $targetDate->format('F'),
            $birthYear,
        ]);

        $milestones = $this->service->getUpcomingMilestones($this->authorId, [$this->famCode], 7);
        $matched = null;
        foreach ($milestones as $m) {
            if (($m['user_id'] ?? '') === $bdayUserId && ($m['type'] ?? '') === 'birthday') {
                $matched = $m;
                break;
            }
        }
        $this->assertNotNull($matched);
        $this->assertSame('Birthday Celebration', $matched['subtitle']);
        $this->assertStringNotContainsString('Turning 44', (string)$matched['subtitle']);

        $feedRes = $this->service->dispatchMilestoneFeedPostsForFamily($this->famCode, 7);
        $this->assertGreaterThanOrEqual(1, $feedRes['published_count']);

        $stmtPost = $this->pdo->prepare(
            "SELECT post_no, postMessage FROM post WHERE postFamCode = ? AND id = 'FAMILY_HISTORIAN' AND postMessage LIKE '%Temitope Olaogun%' ORDER BY post_no DESC LIMIT 1"
        );
        $stmtPost->execute([$this->famCode]);
        $postRow = $stmtPost->fetch(PDO::FETCH_ASSOC);

        $this->assertIsArray($postRow);
        $postMessage = (string)($postRow['postMessage'] ?? '');
        $this->assertStringContainsString("Temitope Olaogun's Birthday!", $postMessage);
        $this->assertStringNotContainsString('Turning 44', $postMessage);
        $this->assertStringNotContainsString('44', $postMessage);

        // Cleanup
        $cleanPersonalStmt = $this->pdo->prepare("DELETE FROM personal WHERE id = ?");
        $cleanPersonalStmt->execute([$bdayUserId]);
        if (!empty($postRow['post_no'])) {
            $cleanPostNo = (int)$postRow['post_no'];
            $cleanPostStmt = $this->pdo->prepare("DELETE FROM post WHERE post_no = ?");
            $cleanPostStmt->execute([$cleanPostNo]);
        }
        $cleanRunStmt = $this->pdo->prepare("DELETE FROM family_milestone_feed_runs WHERE family_code = ?");
        $cleanRunStmt->execute([$this->famCode]);
    }

    public function testResolveRevealUrlsBuildsTrustedPartyPlatformLinks(): void
    {
        $urls = \App\services\MilestoneSurpriseBridgeService::resolveRevealUrls([
            'card_guest_url' => '/card/abc123def456/sign?invite=XYZ999',
            'goodwill_guest_url' => '/goodwill/video?event_id=EVT01&token=TOK999',
        ], 'https://mypartyplatform.com');

        $this->assertSame('https://mypartyplatform.com/card/abc123def456', $urls['card_view_url']);
        $this->assertSame('https://mypartyplatform.com/card/abc123def456/sign?invite=XYZ999', $urls['card_sign_url']);
        $this->assertSame('https://mypartyplatform.com/goodwill/cinema?event_id=EVT01&token=TOK999', $urls['video_cinema_url']);
        $this->assertSame('https://mypartyplatform.com/goodwill/video?event_id=EVT01&token=TOK999', $urls['video_record_url']);

        $blocked = \App\services\MilestoneSurpriseBridgeService::resolveRevealUrls([
            'card_guest_url' => '//evil.example/card/hack',
            'goodwill_guest_url' => "javascript:alert(1)\n",
        ], 'https://mypartyplatform.com');
        $this->assertSame('', $blocked['card_view_url']);
        $this->assertSame('', $blocked['card_sign_url']);
        $this->assertSame('', $blocked['video_cinema_url']);
        $this->assertSame('', $blocked['video_record_url']);
    }

    public function testDayZeroBirthdayPublishesSeparateTaggedGroupCardAndGoodwillVideoPosts(): void
    {
        $today = new \DateTimeImmutable('today');
        $year = (int)$today->format('Y');
        $celebrantId = 'bday_day0_' . bin2hex(random_bytes(4));

        $this->pdo->prepare(
            "INSERT INTO personal (id, firstName, lastName, famCode, day, month, year) VALUES (?, ?, ?, ?, ?, ?, ?)"
        )->execute([
            $celebrantId,
            'Kemi',
            'Olaogun',
            $this->famCode,
            (int)$today->format('j'),
            $today->format('F'),
            $year - 29,
        ]);

        $bridge = new \App\services\MilestoneSurpriseBridgeService(
            $this->pdo,
            static fn (array $row): array => ['signature_count' => 5, 'video_count' => 3]
        );
        $msKey = \App\services\MilestoneSurpriseBridgeService::buildMilestoneKey($this->famCode, 'birthday', $celebrantId, $year);
        $bridge->recordCallbackPayload([
            'milestone_key' => $msKey,
            'family_code' => $this->famCode,
            'milestone_type' => 'birthday',
            'entity_id' => $celebrantId,
            'celebration_year' => $year,
            'party_event_id' => 'EVT_DAY0_' . bin2hex(random_bytes(3)),
            'party_manager_id' => 'MGR1',
            'claimed_by_user_id' => $this->authorId,
            'card_guest_url' => '/card/hashdayzero123/sign?invite=CODE123',
            'goodwill_guest_url' => '/goodwill/video?event_id=EVT_DAY0&token=TOK123',
        ]);

        $svc = new MemoryMilestoneService($this->pdo, $bridge);
        $res = $svc->dispatchMilestoneFeedPostsForFamily($this->famCode, 7);

        $kemiPosts = array_values(array_filter(
            $res['posts'],
            static fn (array $p): bool => str_contains((string)($p['title'] ?? ''), 'Kemi Olaogun')
        ));
        $this->assertCount(3, $kemiPosts);

        $types = array_column($kemiPosts, 'milestone_type');
        $this->assertSame(['birthday', 'birthday_group_card', 'birthday_goodwill_video'], $types);

        $postNos = array_map(static fn (array $p): int => (int)$p['post_no'], $kemiPosts);
        $in = implode(',', array_fill(0, count($postNos), '?'));

        // Verify all 3 posts tagged the celebrant and avoided raw URLs / Remotion jargon
        $tagStmt = $this->pdo->prepare(sprintf("SELECT post_no, user_id, tagged_by FROM post_tags WHERE post_no IN (%s)", $in));
        $tagStmt->execute($postNos);
        $tagRows = $tagStmt->fetchAll(PDO::FETCH_ASSOC);
        $this->assertCount(3, $tagRows);
        foreach ($tagRows as $tr) {
            $this->assertSame($celebrantId, $tr['user_id']);
            $this->assertSame(\App\services\FamilyHistorianService::HISTORIAN_ID, $tr['tagged_by']);
        }

        $postStmt = $this->pdo->prepare(sprintf("SELECT post_no, postMessage, media_meta FROM post WHERE post_no IN (%s)", $in));
        $postStmt->execute($postNos);
        $dbPosts = $postStmt->fetchAll(PDO::FETCH_ASSOC);
        $kinds = [];
        foreach ($dbPosts as $dp) {
            $msg = (string)$dp['postMessage'];
            $this->assertStringNotContainsString('Remotion', $msg);
            $this->assertStringNotContainsString('/card/', $msg);
            $this->assertStringNotContainsString('/goodwill/', $msg);
            $meta = json_decode((string)$dp['media_meta'], true);
            $rem = is_array($meta) ? ($meta['celebratory_remotion'] ?? []) : [];
            $kinds[] = $rem['kind'] ?? '';
            if (($rem['kind'] ?? '') === 'group_card') {
                $this->assertStringContainsString('/card/hashdayzero123', (string)$rem['card_view_url']);
                $this->assertStringContainsString('/card/hashdayzero123/sign?invite=CODE123', (string)$rem['card_sign_url']);
                $this->assertSame(5, $rem['signature_count']);
            }
            if (($rem['kind'] ?? '') === 'goodwill_video') {
                $this->assertStringContainsString('/goodwill/cinema?event_id=EVT_DAY0&token=TOK123', (string)$rem['video_cinema_url']);
                $this->assertStringContainsString('/goodwill/video?event_id=EVT_DAY0&token=TOK123', (string)$rem['video_record_url']);
                $this->assertSame(3, $rem['video_count']);
            }
        }
        $this->assertEqualsCanonicalizing(['birthday', 'group_card', 'goodwill_video'], $kinds);

        // Idempotent on second run
        $secondRes = $svc->dispatchMilestoneFeedPostsForFamily($this->famCode, 7);
        $secondKemi = array_values(array_filter(
            $secondRes['posts'],
            static fn (array $p): bool => str_contains((string)($p['title'] ?? ''), 'Kemi Olaogun')
        ));
        $this->assertCount(0, $secondKemi);

        // Cleanup
        $this->pdo->prepare(sprintf("DELETE FROM post_tags WHERE post_no IN (%s)", $in))->execute($postNos);
        $this->pdo->prepare(sprintf("DELETE FROM post WHERE post_no IN (%s)", $in))->execute($postNos);
        $this->pdo->prepare("DELETE FROM notification WHERE receiver_id = ?")->execute([$celebrantId]);
        $this->pdo->prepare("DELETE FROM milestone_party_links WHERE milestone_key = ?")->execute([$msKey]);
        $this->pdo->prepare("DELETE FROM family_milestone_feed_runs WHERE family_code = ?")->execute([$this->famCode]);
        $this->pdo->prepare("DELETE FROM personal WHERE id = ?")->execute([$celebrantId]);
    }

    public function testDayZeroBirthdaySkipsGoodwillVideoPostWhenZeroVideosRecorded(): void
    {
        $today = new \DateTimeImmutable('today');
        $year = (int)$today->format('Y');
        $celebrantId = 'bday_novid_' . bin2hex(random_bytes(4));

        $this->pdo->prepare(
            "INSERT INTO personal (id, firstName, lastName, famCode, day, month, year) VALUES (?, ?, ?, ?, ?, ?, ?)"
        )->execute([
            $celebrantId,
            'Bola',
            'Olaogun',
            $this->famCode,
            (int)$today->format('j'),
            $today->format('F'),
            $year - 32,
        ]);

        $bridge = new \App\services\MilestoneSurpriseBridgeService(
            $this->pdo,
            static fn (array $row): array => ['signature_count' => 2, 'video_count' => 0]
        );
        $msKey = \App\services\MilestoneSurpriseBridgeService::buildMilestoneKey($this->famCode, 'birthday', $celebrantId, $year);
        $bridge->recordCallbackPayload([
            'milestone_key' => $msKey,
            'family_code' => $this->famCode,
            'milestone_type' => 'birthday',
            'entity_id' => $celebrantId,
            'celebration_year' => $year,
            'party_event_id' => 'EVT_NOVID_' . bin2hex(random_bytes(3)),
            'party_manager_id' => 'MGR2',
            'claimed_by_user_id' => $this->authorId,
            'card_guest_url' => '/card/hashnovid999/sign?invite=CODE999',
            'goodwill_guest_url' => '/goodwill/video?event_id=EVT_NOVID&token=TOK999',
        ]);

        $svc = new MemoryMilestoneService($this->pdo, $bridge);
        $res = $svc->dispatchMilestoneFeedPostsForFamily($this->famCode, 7);

        $bolaPosts = array_values(array_filter(
            $res['posts'],
            static fn (array $p): bool => str_contains((string)($p['title'] ?? ''), 'Bola Olaogun')
        ));
        $this->assertCount(2, $bolaPosts);
        $this->assertSame(['birthday', 'birthday_group_card'], array_column($bolaPosts, 'milestone_type'));

        // Main post must not leak goodwill_video_url when video_count === 0
        $mainPostNo = (int)$bolaPosts[0]['post_no'];
        $mStmt = $this->pdo->prepare("SELECT media_meta FROM post WHERE post_no = ?");
        $mStmt->execute([$mainPostNo]);
        $mainMeta = json_decode((string)$mStmt->fetchColumn(), true);
        $this->assertSame('', (string)($mainMeta['celebratory_remotion']['goodwill_video_url'] ?? ''));

        // Cleanup
        $postNos = array_map(static fn (array $p): int => (int)$p['post_no'], $bolaPosts);
        $in = implode(',', array_fill(0, count($postNos), '?'));
        $this->pdo->prepare(sprintf("DELETE FROM post_tags WHERE post_no IN (%s)", $in))->execute($postNos);
        $this->pdo->prepare(sprintf("DELETE FROM post WHERE post_no IN (%s)", $in))->execute($postNos);
        $this->pdo->prepare("DELETE FROM notification WHERE receiver_id = ?")->execute([$celebrantId]);
        $this->pdo->prepare("DELETE FROM milestone_party_links WHERE milestone_key = ?")->execute([$msKey]);
        $this->pdo->prepare("DELETE FROM family_milestone_feed_runs WHERE family_code = ?")->execute([$this->famCode]);
        $this->pdo->prepare("DELETE FROM personal WHERE id = ?")->execute([$celebrantId]);
    }
}
