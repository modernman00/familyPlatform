<?php

declare(strict_types=1);

namespace App\services;

use App\services\FamilyTriviaService;
use App\services\LineageQuestService;
use App\services\MemoryMilestoneService;
use App\services\UserTimezoneService;
use App\services\WeeklyActivityVideoCuratorService;
use DateTimeImmutable;
use Src\Db;
use Src\functionality\SendEmailFunctionality;
use PDO;

/**
 * FamilyDigestService
 *
 * Powers the Sunday Family Sanctuary Digest.
 * Aggregates Sunday Trivia, upcoming birthdays/anniversaries in the next 7 days,
 * and lineage quests into a personalized weekly dispatch that brings inactive
 * family members back to the platform.
 *
 * (c) 2026 The Modernman Platform Group. All Rights Reserved.
 */
final class FamilyDigestService
{
    /**
     * Build the personalized digest payload for a family member.
     *
     * @param string $familyCode
     * @param string $userId
     * @return array{
     *     trivia: array<string, mixed>|null,
     *     milestones: array<int, array<string, mixed>>,
     *     quest: array<string, mixed>|null,
     *     recent_posts: array<int, array<string, mixed>>,
     *     week_in_numbers: array<string, mixed>|null
     * }
     */
    public static function buildDigestForMember(string $familyCode, string $userId, bool $dryRun = false): array
    {
        // 1. Ensure Sunday Trivia exists for this week (skip generation side-effects on dryRun)
        if (!$dryRun && !FamilyTriviaService::hasActiveWeeklyTrivia($familyCode)) {
            FamilyTriviaService::generateWeeklyHeritageTrivia($familyCode, $userId);
        }

        $db = Db::connect2();
        $stmt = $db->prepare(
            "SELECT p.post_no, pp.question
             FROM post p
             JOIN post_polls pp ON pp.post_no = p.post_no
             WHERE (p.postFamCode = ? OR REPLACE(p.postFamCode, '#', '') = REPLACE(?, '#', ''))
               AND p.postMessage LIKE '%Weekly Family Trivia%'
               AND p.date_created >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             ORDER BY p.post_no DESC
             LIMIT 1"
        );
        $stmt->execute([$familyCode, $familyCode]);
        /** @var array<string, mixed>|false $triviaRow */
        $triviaRow = $stmt->fetch(PDO::FETCH_ASSOC);

        $trivia = $triviaRow ? [
            'post_no'  => (int)$triviaRow['post_no'],
            'question' => (string)$triviaRow['question'],
        ] : null;

        // 2. Fetch upcoming celebrations (next 7 days)
        $memoryService = new MemoryMilestoneService();
        $milestones = $memoryService->getUpcomingMilestones($userId, [$familyCode], 7);

        // 3. Fetch top lineage quest
        $questsData = LineageQuestService::getFamilyQuests($familyCode, $userId);
        $topQuest = !empty($questsData['quests']) ? $questsData['quests'][0] : null;

        // 4. Fetch recent family posts from the past 7 days (digest fallback for per-post emails)
        $recentPosts = [];
        try {
            $postStmt = $db->prepare(
                "SELECT p.post_no, p.id, p.fullName, p.postMessage, p.date_created
                 FROM post p
                 WHERE p.date_deleted IS NULL
                   AND (p.postFamCode = ? OR REPLACE(p.postFamCode, '#', '') = REPLACE(?, '#', ''))
                   AND p.id != ?
                   AND p.postMessage NOT LIKE '%Weekly Family Trivia%'
                   AND p.date_created >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                 ORDER BY p.post_no DESC
                 LIMIT 5"
            );
            $postStmt->execute([$familyCode, $familyCode, $userId]);
            /** @var array<int, array<string, mixed>> $rawPosts */
            $rawPosts = $postStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($rawPosts as $rp) {
                $authorId = (string)($rp['id'] ?? '');
                if ($authorId !== '' && MemberRestrictionService::isRestricted($db, $authorId, $userId, 'posts')) {
                    continue;
                }
                $msgText = trim(strip_tags(\App\model\Post::cleanDisplayCaption((string)($rp['postMessage'] ?? ''))));
                $excerpt = mb_strlen($msgText) > 120 ? mb_substr($msgText, 0, 117) . '...' : $msgText;
                $recentPosts[] = [
                    'post_no' => (int)$rp['post_no'],
                    'author'  => (string)($rp['fullName'] ?? 'A family member'),
                    'excerpt' => $excerpt !== '' ? $excerpt : 'Shared a photo or video update',
                ];
                if (count($recentPosts) >= 3) {
                    break;
                }
            }
        } catch (\Throwable $e) {
            error_log('[FamilyDigestService::buildDigestForMember] recent_posts error: ' . $e->getMessage());
        }

        // 5. Fetch or auto-curate "Our Family Week in Numbers" summary for the family
        $weekInNumbers = WeeklyActivityVideoCuratorService::getLatestWeekInNumbersSummary($familyCode, $userId, !$dryRun);

        return [
            'trivia'          => $trivia,
            'milestones'      => array_slice($milestones, 0, 3),
            'quest'           => $topQuest,
            'recent_posts'    => $recentPosts,
            'week_in_numbers' => $weekInNumbers,
        ];
    }

    /**
     * Dispatch the Sunday Digest across all eligible registered members whose
     * local clock is currently in the Sunday afternoon window (12:00–17:59),
     * deduplicated once per ISO week per member.
     *
     * @param bool $dryRun If true, computes matches without firing outbound SMTP
     * @param DateTimeImmutable|null $now Optional reference clock (for deterministic testing)
     * @param bool $respectTimezone When true, only dispatches during each user's local Sunday afternoon
     * @return array{
     *     families_scanned: int,
     *     members_notified: int,
     *     skipped_timezone: int,
     *     skipped_already_sent: int,
     *     dry_run: bool
     * }
     */
    public static function dispatchSundayDigest(
        bool $dryRun = false,
        ?DateTimeImmutable $now = null,
        bool $respectTimezone = true
    ): array {
        $db = Db::connect2();

        $hasUnsubscribedCol = false;
        try {
            $colCheck = $db->query("SHOW COLUMNS FROM account LIKE 'email_unsubscribed'");
            $hasUnsubscribedCol = ($colCheck instanceof \PDOStatement) && (bool)$colCheck->fetch();
        } catch (\Throwable) {
            $hasUnsubscribedCol = false;
        }

        if ($hasUnsubscribedCol) {
            $stmt = $db->query(
                "SELECT DISTINCT a.email, p.famCode, p.firstName, p.lastName, a.id,
                                 c.timezone AS user_timezone, c.country AS user_country,
                                 c.last_sunday_digest_week
                 FROM account a
                 INNER JOIN personal p ON a.id = p.id
                 LEFT JOIN contact c ON a.id = c.id
                 WHERE a.email IS NOT NULL 
                   AND a.email != '' 
                   AND p.famCode IS NOT NULL 
                   AND p.famCode != ''
                   AND COALESCE(a.email_unsubscribed, 0) = 0
                   AND COALESCE(c.email_notifications, 'on') != 'off'"
            );
        } else {
            $stmt = $db->query(
                "SELECT DISTINCT a.email, p.famCode, p.firstName, p.lastName, a.id,
                                 c.timezone AS user_timezone, c.country AS user_country,
                                 c.last_sunday_digest_week
                 FROM account a
                 INNER JOIN personal p ON a.id = p.id
                 LEFT JOIN contact c ON a.id = c.id
                 WHERE a.email IS NOT NULL 
                   AND a.email != '' 
                   AND p.famCode IS NOT NULL 
                   AND p.famCode != ''
                   AND COALESCE(c.email_notifications, 'on') != 'off'"
            );
        }
        /** @var array<int, array<string, mixed>> $members */
        $members = ($stmt instanceof \PDOStatement) ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

        $sentCount = 0;
        $skippedTimezone = 0;
        $skippedAlreadySent = 0;
        $familiesSeen = [];
        $updateWeekStmt = $db->prepare('UPDATE contact SET last_sunday_digest_week = ? WHERE id = ?');

        foreach ($members as $member) {
            $userId = (string)($member['id'] ?? '');
            $famCode = (string)($member['famCode'] ?? '');
            $email = trim((string)($member['email'] ?? ''));

            if ($userId === '' || $famCode === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }

            $userTz = UserTimezoneService::resolveTimezoneName(
                isset($member['user_timezone']) ? (string)$member['user_timezone'] : null,
                isset($member['user_country']) ? (string)$member['user_country'] : null
            );
            $localIsoWeek = UserTimezoneService::getLocalIsoWeek($userTz, $now);

            if ($respectTimezone) {
                if (!UserTimezoneService::isSundayAfternoonWindow($userTz, $now)) {
                    $skippedTimezone++;
                    continue;
                }
                $lastSentWeek = trim((string)($member['last_sunday_digest_week'] ?? ''));
                if ($lastSentWeek === $localIsoWeek) {
                    $skippedAlreadySent++;
                    continue;
                }
            }

            $familiesSeen[$famCode] = true;
            if ($dryRun) {
                $sentCount++;
                continue;
            }
            $digest = self::buildDigestForMember($famCode, $userId, false);

            $payload = [
                'id'              => $userId,
                'firstName'       => (string)($member['firstName'] ?? 'Family Member'),
                'lastName'        => (string)($member['lastName'] ?? ''),
                'email'           => $email,
                'famCode'         => $famCode,
                'trivia'          => $digest['trivia'],
                'milestones'      => $digest['milestones'],
                'quest'           => $digest['quest'],
                'recent_posts'    => $digest['recent_posts'],
                'week_in_numbers' => $digest['week_in_numbers'],
            ];

            try {
                SendEmailFunctionality::email(
                    'msg/lifecycle/sunday_family_digest',
                    'Your Sunday Family Sanctuary Digest & Trivia',
                    $payload,
                    'member'
                );
                $updateWeekStmt->execute([$localIsoWeek, $userId]);
                $sentCount++;
            } catch (\Throwable $e) {
                error_log('[FamilyDigestService] Email send failed for ' . $userId . ': ' . $e->getMessage());
            }
        }

        return [
            'families_scanned'     => count($familiesSeen),
            'members_notified'     => $sentCount,
            'skipped_timezone'     => $skippedTimezone,
            'skipped_already_sent' => $skippedAlreadySent,
            'dry_run'              => $dryRun,
        ];
    }
}
