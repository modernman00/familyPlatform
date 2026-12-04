<?php

declare(strict_types=1);

namespace App\services;

use PDO;
use Src\Db;
use Throwable;

/**
 * DailyArcadeChallengeService
 *
 * Rotates a personalised daily Family Arcade game nudge (British English)
 * across all 12 Family Arcade games to drive daily play, skipping members who
 * have already logged an arcade score today or already received today's nudge.
 */
final class DailyArcadeChallengeService
{
    /** @var array<int, array{slug: string, title: string, body: string}> */
    private const GAME_PROMPTS = [
        [
            'slug' => 'kinzip',
            'title' => '🧩 Daily Number Path Puzzle',
            'body' => 'Can you connect the full number path in record time? Set today\'s family benchmark.',
        ],
        [
            'slug' => 'kingrid',
            'title' => '🔢 Daily Logic Grid Challenge',
            'body' => 'Sharpen your logic on today\'s grid puzzle and climb your family leaderboard.',
        ],
        [
            'slug' => 'kinword',
            'title' => '🔤 5-Letter Word Challenge',
            'body' => 'Guess today\'s 5-letter word in as few tries as possible before your relatives beat you to it.',
        ],
        [
            'slug' => 'kinpulse',
            'title' => '⚡ Memory Sequence Challenge',
            'body' => 'How sharp is your memory sequence today? Try a quick 60-second run.',
        ],
        [
            'slug' => 'wordie',
            'title' => '📝 Daily Word Warm-Up',
            'body' => 'Warm up your brain with today\'s word puzzle and share your score with the family.',
        ],
        [
            'slug' => 'cheeseboard',
            'title' => '🧀 Quick Board Strategy Break',
            'body' => 'Take a two-minute break with a fast board puzzle and see where you rank this week.',
        ],
        [
            'slug' => 'chess',
            'title' => '♟️ Strategy Match: Chess',
            'body' => 'Fancy a strategic match today? Open Chess and test your opening moves.',
        ],
        [
            'slug' => 'ayo',
            'title' => '🪨 Classic Heritage Ayo',
            'body' => 'Play a classic round of Ayo — honour tradition and outsmart the board today.',
        ],
        [
            'slug' => 'minesweeper',
            'title' => '🚩 Clear the Minefield Grid',
            'body' => 'One wrong click ends the run — can you clear today\'s grid cleanly?',
        ],
        [
            'slug' => 'kinmaths',
            'title' => '➕ Mental Arithmetic Sprint',
            'body' => 'Put your mental maths to the test with today\'s quick-fire number challenge.',
        ],
        [
            'slug' => 'kingeo',
            'title' => '🌍 Capitals & Flags Quiz',
            'body' => 'How well do you know world capitals, flags, and landmarks? Try today\'s geography round.',
        ],
        [
            'slug' => 'kinvault',
            'title' => '💎 Daily KinVault Royale Haul',
            'body' => 'Fire 2× Power Shots, unlock the Diamond Word Vault, and drop golden orbs for the family crown.',
        ],
    ];

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Db::connect2();
    }

    /**
     * Pick a personalised daily Family Arcade challenge for a user on a given date.
     *
     * @return array{slug: string, title: string, body: string, action_url: string}
     */
    public function pickChallengeForUser(string $userId, string $firstName, string $date): array
    {
        $index = abs(crc32($userId . '|arcade|' . $date)) % count(self::GAME_PROMPTS);
        $entry = self::GAME_PROMPTS[$index];
        $cleanName = trim($firstName);
        $greeting = $cleanName !== '' ? "{$cleanName}, " : '';
        $slug = $entry['slug'];

        return [
            'slug' => $slug,
            'title' => $entry['title'],
            'body' => $greeting . lcfirst($entry['body']),
            'action_url' => '/arcade?game=' . $slug,
        ];
    }

    /**
     * Dispatch daily Family Arcade game nudges to active users who haven't played today.
     *
     * @return array{
     *   status: string,
     *   date: string,
     *   dry_run: bool,
     *   eligible: int,
     *   sent: int,
     *   skipped_already_sent: int,
     *   skipped_already_played: int,
     *   errors: int
     * }
     */
    public function dispatchDailyArcadeChallenges(bool $dryRun = false, int $limit = 2000, ?string $todayDate = null): array
    {
        $today = $todayDate ?? date('Y-m-d');
        $limit = max(1, min($limit, 5000));
        $users = $this->fetchActiveUsers($limit);

        $stats = [
            'status' => 'ok',
            'date' => $today,
            'dry_run' => $dryRun,
            'eligible' => count($users),
            'sent' => 0,
            'skipped_already_sent' => 0,
            'skipped_already_played' => 0,
            'errors' => 0,
        ];

        foreach ($users as $user) {
            $userId = $user['id'];
            $firstName = $user['firstName'];
            $famCode = $user['famCode'];

            if ($userId === '') {
                continue;
            }

            try {
                if ($this->hasNotificationOnDate($userId, 'Arcade_daily_challenge', $today)) {
                    $stats['skipped_already_sent']++;
                    continue;
                }

                if ($this->hasPlayedArcadeOnDate($userId, $today)) {
                    $stats['skipped_already_played']++;
                    continue;
                }

                $challenge = $this->pickChallengeForUser($userId, $firstName, $today);

                if (!$dryRun) {
                    NotificationOrchestrator::dispatch(
                        userId: $userId,
                        category: 'social',
                        priority: 'normal',
                        title: $challenge['title'],
                        body: $challenge['body'],
                        actionUrl: $challenge['action_url'],
                        tag: 'daily_arcade_' . $today,
                        familyCode: $famCode !== '' ? $famCode : null,
                        metadata: [
                            'type' => 'arcade_daily_challenge',
                            'game' => $challenge['slug'],
                            'date' => $today,
                            'sender_id' => 'system',
                            'sender_name' => 'Family Arcade',
                        ]
                    );
                }

                $stats['sent']++;
            } catch (Throwable $e) {
                $stats['errors']++;
                error_log('[DailyArcadeChallengeService] Failed for user ' . $userId . ': ' . $e->getMessage());
            }
        }

        return $stats;
    }

    /**
     * @return array<int, array{id: string, firstName: string, famCode: string}>
     */
    private function fetchActiveUsers(int $limit): array
    {
        $stmt = $this->db->prepare(
            "SELECT DISTINCT p.id, COALESCE(p.firstName, '') AS firstName, COALESCE(p.famCode, '') AS famCode
             FROM personal p
             JOIN account a ON a.id = p.id
             WHERE p.deleted_at IS NULL
               AND a.deleted_at IS NULL
               AND COALESCE(a.status, 'approved') NOT IN ('suspended', 'banned', 'rejected', 'disabled', 'erased', 'pending_deletion')
             ORDER BY p.id ASC
             LIMIT ?"
        );
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();

        /** @var array<int, array{id: string, firstName: string, famCode: string}> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return $rows;
    }

    private function hasNotificationOnDate(string $userId, string $notifType, string $date): bool
    {
        $stmt = $this->db->prepare(
            'SELECT 1 FROM notification
             WHERE receiver_id = ? AND notification_type = ? AND DATE(notification_date) = ?
             LIMIT 1'
        );
        $stmt->execute([$userId, $notifType, $date]);
        return (bool) $stmt->fetchColumn();
    }

    private function hasPlayedArcadeOnDate(string $userId, string $date): bool
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT 1 FROM family_arcade_scores
                 WHERE user_id = ? AND puzzle_date = ?
                 LIMIT 1'
            );
            $stmt->execute([$userId, $date]);
            return (bool) $stmt->fetchColumn();
        } catch (Throwable) {
            return false;
        }
    }
}
