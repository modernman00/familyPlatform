<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\services\DailyArcadeChallengeService;
use App\services\FamilyArcadeService;
use Tests\Support\SocialFeedTestCase;

final class DailyArcadeChallengeServiceTest extends SocialFeedTestCase
{
    /** @var list<string> */
    private array $seededIds = [];

    private string $playedUserId = '';
    private string $testDate = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->testDate = date('Y-m-d');

        $this->playedUserId = 'arcade_played_' . bin2hex(random_bytes(4));
        $this->seededIds = [$this->authorId, $this->playedUserId];

        $personalStmt = $this->pdo->prepare(
            "INSERT INTO personal (id, firstName, lastName, famCode, day, month, year)
             VALUES (?, ?, 'Tester', ?, 10, 'June', 1992)"
        );
        $personalStmt->execute([$this->authorId, 'Tobi', $this->famCode]);
        $personalStmt->execute([$this->playedUserId, 'Amara', $this->famCode]);

        $accountStmt = $this->pdo->prepare(
            "INSERT INTO account (id, email, password, status)
             VALUES (?, ?, 'hash', 'approved')"
        );
        $accountStmt->execute([$this->authorId, $this->authorId . '@example.test']);
        $accountStmt->execute([$this->playedUserId, $this->playedUserId . '@example.test']);

        $scoreStmt = $this->pdo->prepare(
            "INSERT INTO family_arcade_scores
             (user_id, fam_code, game_slug, mode, puzzle_date, seed_key, difficulty, score, elapsed_ms, moves_count, challenge_token)
             VALUES (?, ?, 'kinzip', 'daily', ?, 'test-seed', 'medium', 950, 12000, 10, ?)"
        );
        $scoreStmt->execute([
            $this->playedUserId,
            $this->famCode,
            $this->testDate,
            'tok_' . bin2hex(random_bytes(6)),
        ]);
    }

    protected function tearDown(): void
    {
        if (!empty($this->seededIds)) {
            $in = implode(',', array_fill(0, count($this->seededIds), '?'));
            $this->pdo->prepare("DELETE FROM family_arcade_scores WHERE user_id IN ($in)")->execute($this->seededIds);
            $this->pdo->prepare("DELETE FROM notification WHERE receiver_id IN ($in)")->execute($this->seededIds);
            $this->pdo->prepare("DELETE FROM notification_orchestration WHERE user_id IN ($in)")->execute($this->seededIds);
            $this->pdo->prepare("DELETE FROM account WHERE id IN ($in)")->execute($this->seededIds);
            $this->pdo->prepare("DELETE FROM personal WHERE id IN ($in)")->execute($this->seededIds);
        }

        parent::tearDown();
    }

    public function testPickChallengeForUserUsesValidGameAndPersonalisedGreeting(): void
    {
        $service = new DailyArcadeChallengeService($this->pdo);
        $challenge = $service->pickChallengeForUser($this->authorId, 'Tobi', $this->testDate);

        $this->assertContains($challenge['slug'], FamilyArcadeService::VALID_GAMES);
        $this->assertSame('/arcade?game=' . $challenge['slug'], $challenge['action_url']);
        $this->assertStringStartsWith('Tobi, ', $challenge['body']);
    }

    public function testDispatchSkipsPlayedUsersAndIsIdempotent(): void
    {
        $service = new DailyArcadeChallengeService($this->pdo);
        $first = $service->dispatchDailyArcadeChallenges(false, 5000, $this->testDate);

        $this->assertSame('ok', $first['status']);
        $this->assertGreaterThanOrEqual(1, $first['sent']);
        $this->assertGreaterThanOrEqual(1, $first['skipped_already_played']);
        $this->assertSame(0, $first['errors']);

        // Verify eligible user received an Arcade_daily_challenge notification
        $stmt = $this->pdo->prepare(
            "SELECT action_url, notification_type
             FROM notification
             WHERE receiver_id = ? AND notification_type = 'Arcade_daily_challenge' AND DATE(notification_date) = ?
             LIMIT 1"
        );
        $stmt->execute([$this->authorId, $this->testDate]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        $this->assertIsArray($row);
        $this->assertStringStartsWith('/arcade?game=', (string) ($row['action_url'] ?? ''));

        // Verify user who already played today did NOT receive a nudge
        $stmt->execute([$this->playedUserId, $this->testDate]);
        $this->assertFalse($stmt->fetch(\PDO::FETCH_ASSOC));

        // Second run on the same date must skip the already-notified user
        $second = $service->dispatchDailyArcadeChallenges(false, 5000, $this->testDate);
        $this->assertGreaterThanOrEqual(1, $second['skipped_already_sent']);
    }
}
