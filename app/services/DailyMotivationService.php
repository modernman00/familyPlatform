<?php

declare(strict_types=1);

namespace App\services;

use PDO;
use Src\Db;
use Throwable;

/**
 * DailyMotivationService
 *
 * Delivers varied, personalised daily motivational messages (British English)
 * to all active users — ensuring different users receive different messages on
 * the same day — and dispatches the family-invite reminder notification.
 */
final class DailyMotivationService
{
    /** @var array<int, array{title: string, body: string}> */
    private const MOTIVATION_BANK = [
        [
            'title' => 'Morning Spark ✨',
            'body' => 'Small, steady steps today build the story your family will be proud of tomorrow.',
        ],
        [
            'title' => 'Keep Going 🌟',
            'body' => 'You do not have to have everything figured out today — just take the next kind, courageous step.',
        ],
        [
            'title' => 'Rooted & Rising 🌱',
            'body' => 'Remember how far you have already come. Give yourself credit for every quiet victory.',
        ],
        [
            'title' => 'Warmth & Connection 💛',
            'body' => 'A two-minute message to someone you love can brighten their entire week. Who comes to mind today?',
        ],
        [
            'title' => 'Quiet Strength 💪',
            'body' => 'Progress is rarely loud. Consistency in the ordinary moments is where real greatness lives.',
        ],
        [
            'title' => 'Fresh Perspective ☀️',
            'body' => 'Let go of yesterday’s stress. Today is a clean page full of opportunity and grace.',
        ],
        [
            'title' => 'Gratitude Note 🙏',
            'body' => 'Pause for ten seconds and name one thing you are grateful for today — it shifts everything.',
        ],
        [
            'title' => 'Focus & Calm 🌿',
            'body' => 'Protect your peace today. Do what matters most, and leave the noise behind.',
        ],
        [
            'title' => 'Kindness Matters 🤝',
            'body' => 'Lead with patience and warmth today — you never know whose load you are lightening.',
        ],
        [
            'title' => 'Family Legacy 🌳',
            'body' => 'Every memory you share and every effort you make strengthens the roots of your family.',
        ],
        [
            'title' => 'Courageous Today 🚀',
            'body' => 'Do not shrink your goals to fit your doubts. You are far more capable than you realise.',
        ],
        [
            'title' => 'Joy in the Little Things ☕',
            'body' => 'Celebrate the small wins today — a good laugh, a finished task, a moment of calm.',
        ],
        [
            'title' => 'Clarity & Purpose 🎯',
            'body' => 'Pick one meaningful priority today and give it your full heart. That is more than enough.',
        ],
        [
            'title' => 'Resilience Reminder 🛡️',
            'body' => 'Tough days do not last, but the character and wisdom you gain from them stay with you.',
        ],
        [
            'title' => 'Be Present 🕰️',
            'body' => 'Give the people around you your undivided attention today — presence is the greatest gift.',
        ],
        [
            'title' => 'Steady Momentum 🔥',
            'body' => 'Even a 1% improvement today compounds into something extraordinary over time.',
        ],
    ];

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Db::connect2();
    }

    /**
     * Pick a personalised motivational message for a specific user on a given date.
     * Different users receive different messages on the same day.
     *
     * @return array{title: string, body: string}
     */
    public function pickMessageForUser(string $userId, string $firstName, string $date): array
    {
        $index = abs(crc32($userId . '|' . $date)) % count(self::MOTIVATION_BANK);
        $entry = self::MOTIVATION_BANK[$index];
        $cleanName = trim($firstName);
        $greeting = $cleanName !== '' ? "{$cleanName}, " : '';

        return [
            'title' => $entry['title'],
            'body' => $greeting . lcfirst($entry['body']),
        ];
    }

    /**
     * Dispatch daily personalised motivational notifications to all active users.
     *
     * @return array{status: string, date: string, dry_run: bool, eligible: int, sent: int, skipped_already_sent: int, errors: int}
     */
    public function dispatchDailyMotivations(bool $dryRun = false, int $limit = 2000, ?string $todayDate = null): array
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
                if ($this->hasNotificationOnDate($userId, 'Daily_motivation', $today)) {
                    $stats['skipped_already_sent']++;
                    continue;
                }

                $msg = $this->pickMessageForUser($userId, $firstName, $today);

                if (!$dryRun) {
                    NotificationOrchestrator::dispatch(
                        userId: $userId,
                        category: 'engagement',
                        priority: 'normal',
                        title: $msg['title'],
                        body: $msg['body'],
                        actionUrl: '/profilePage',
                        tag: 'daily_motivation_' . $today,
                        familyCode: $famCode !== '' ? $famCode : null,
                        metadata: [
                            'type' => 'daily_motivation',
                            'date' => $today,
                        ]
                    );
                }
                $stats['sent']++;
            } catch (Throwable $e) {
                $stats['errors']++;
                error_log('[DailyMotivationService] Failed for user ' . $userId . ': ' . $e->getMessage());
            }
        }

        return $stats;
    }

    /**
     * Dispatch the family-invite app notification:
     * "It's your family app — have you invited other family members to join?"
     *
     * @return array{status: string, dry_run: bool, eligible: int, sent: int, skipped_recent: int, errors: int}
     */
    public function dispatchFamilyInviteReminder(bool $dryRun = false, int $limit = 2000, int $cooldownDays = 7): array
    {
        $limit = max(1, min($limit, 5000));
        $cooldownDays = max(1, $cooldownDays);
        $users = $this->fetchActiveUsers($limit);

        $stats = [
            'status' => 'ok',
            'dry_run' => $dryRun,
            'eligible' => count($users),
            'sent' => 0,
            'skipped_recent' => 0,
            'errors' => 0,
        ];

        foreach ($users as $user) {
            $userId = $user['id'];
            $famCode = $user['famCode'];

            if ($userId === '') {
                continue;
            }

            try {
                if ($this->hasRecentNotification($userId, 'Family_invite_nudge', $cooldownDays)) {
                    $stats['skipped_recent']++;
                    continue;
                }

                if (!$dryRun) {
                    NotificationOrchestrator::dispatch(
                        userId: $userId,
                        category: 'family',
                        priority: 'normal',
                        title: 'Grow Your Family Circle 🌳',
                        body: "It's your family app — have you invited other family members to join?",
                        actionUrl: '/allMembers',
                        tag: 'family_invite_nudge',
                        familyCode: $famCode !== '' ? $famCode : null,
                        metadata: [
                            'type' => 'family_invite_nudge',
                        ]
                    );
                }
                $stats['sent']++;
            } catch (Throwable $e) {
                $stats['errors']++;
                error_log('[DailyMotivationService::dispatchFamilyInviteReminder] Failed for user ' . $userId . ': ' . $e->getMessage());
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

    private function hasRecentNotification(string $userId, string $notifType, int $days): bool
    {
        $stmt = $this->db->prepare(
            'SELECT 1 FROM notification
             WHERE receiver_id = ? AND notification_type = ? AND notification_date >= (NOW() - INTERVAL ? DAY)
             LIMIT 1'
        );
        $stmt->bindValue(1, $userId, PDO::PARAM_STR);
        $stmt->bindValue(2, $notifType, PDO::PARAM_STR);
        $stmt->bindValue(3, $days, PDO::PARAM_INT);
        $stmt->execute();
        return (bool) $stmt->fetchColumn();
    }
}
