<?php

declare(strict_types=1);

namespace App\services;

use PDO;
use Src\Db;

/**
 * Autonomous Inactivity & Engagement Depth Scoring Service
 *
 * Evaluates registered members against the Engagement Depth Score (EDS) metric:
 *   EDS = (family_nodes * 10) + (posts * 5) + (reactions * 3) + (logins_30d * 2)
 *
 * Categorises members into progressive dormancy tiers:
 * - Tier 1: Ghost Pioneer (Registered 48h–7d ago, EDS = 0, 0 nodes, 0 posts)
 * - Tier 2: Stalled Explorer (Registered 7d–14d ago, EDS <= 10, <= 1 node, 0 posts)
 * - Tier 3: Dormant Banter (Registered 14d–30d ago, no activity in last 14 days)
 * - Tier 4: Deep Hibernation (Registered 30d+ ago, no activity in last 30 days)
 *
 * (c) 2026 The Modernman Platform Group. All Rights Reserved.
 */
final class InactivityScoringService
{
    public const EVENT_TIER1_GHOST    = 'inactivity_tier1_one_name';
    public const EVENT_TIER2_DELEGATE = 'inactivity_tier2_delegate_copilot';
    public const EVENT_TIER3_BANTER   = 'inactivity_tier3_sunday_banter';
    public const EVENT_TIER4_DEEP     = 'inactivity_tier4_deep_dormant_magic';
    public const EVENT_WE_MISS_YOU    = 'inactivity_we_miss_you';

    /**
     * Compute comprehensive Engagement Depth Score (EDS) and inactivity metadata for a member.
     *
     * @param string $userId
     * @return array{
     *     user_id: string,
     *     eds: int,
     *     node_count: int,
     *     post_count: int,
     *     reaction_count: int,
     *     login_count_30d: int,
     *     days_since_registration: int,
     *     days_since_last_activity: int,
     *     tier: string
     * }
     */
    public static function calculateScore(string $userId, ?PDO $dbOverride = null): array
    {
        $db = $dbOverride ?? Db::connect2();

        // 1. Account created_at and status
        $accStmt = $db->prepare('SELECT id, created_at, status, deleted_at FROM account WHERE id = ? LIMIT 1');
        $accStmt->execute([$userId]);
        /** @var array<string, mixed>|false $acc */
        $acc = $accStmt->fetch(PDO::FETCH_ASSOC);

        if (!$acc) {
            return [
                'user_id'                  => $userId,
                'eds'                      => 0,
                'node_count'               => 0,
                'post_count'               => 0,
                'reaction_count'           => 0,
                'login_count_30d'          => 0,
                'days_since_registration'  => 0,
                'days_since_last_activity' => 0,
                'tier'                     => 'unknown',
            ];
        }

        $regTime = strtotime((string)($acc['created_at'] ?? 'now')) ?: time();
        $daysSinceReg = max(0, (int)floor((time() - $regTime) / 86400));

        // 2. Family Nodes Count & Latest Node Timestamp
        $nStmt = $db->prepare('SELECT COUNT(*), MAX(created_at) FROM family_nodes WHERE user_id = ?');
        $nStmt->execute([$userId]);
        /** @var array{0: int|string, 1: string|null} $nodeRow */
        $nodeRow = $nStmt->fetch(PDO::FETCH_NUM);
        $nodeCount = (int)$nodeRow[0];
        $lastNodeStr = $nodeRow[1] ?? null;

        // 3. Posts Count & Latest Post Timestamp
        $pStmt = $db->prepare('SELECT COUNT(*), MAX(date_created) FROM post WHERE id = ? AND date_deleted IS NULL');
        $pStmt->execute([$userId]);
        /** @var array{0: int|string, 1: string|null} $postRow */
        $postRow = $pStmt->fetch(PDO::FETCH_NUM);
        $postCount = (int)$postRow[0];
        $lastPostStr = $postRow[1] ?? null;

        // 4. Reactions Count
        $rStmt = $db->prepare('SELECT COUNT(*) FROM post_reactions WHERE user_id = ?');
        $rStmt->execute([$userId]);
        $reactionCount = (int)$rStmt->fetchColumn();

        // 5. Recent Logins (Last 30 Days) and Last Login Timestamp from both audit_logs (status/action) and login_events
        $thirtyDaysAgo = date('Y-m-d H:i:s', strtotime('-30 days'));
        $lStmt = $db->prepare('
            SELECT
                SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) AS logins_30d,
                MAX(created_at) AS last_login_at
            FROM audit_logs
            WHERE user_id = ?
              AND (status IN (?, ?) OR action IN (?, ?))
        ');
        $lStmt->execute([$thirtyDaysAgo, $userId, 'success', 'magic_login_success', 'success', 'magic_login_success']);
        /** @var array{0: int|string|null, 1: string|null} $logins */
        $logins = $lStmt->fetch(PDO::FETCH_NUM);
        $auditLogins30d = (int)($logins[0] ?? 0);
        $lastAuditLoginStr = $logins[1] ?? null;

        $leLogins30d = 0;
        $lastLoginEventStr = null;
        try {
            $leStmt = $db->prepare('
                SELECT
                    SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) AS logins_30d,
                    MAX(created_at) AS last_login_at
                FROM login_events
                WHERE user_id = ?
            ');
            $leStmt->execute([$thirtyDaysAgo, $userId]);
            /** @var array{0: int|string|null, 1: string|null} $leRow */
            $leRow = $leStmt->fetch(PDO::FETCH_NUM);
            $leLogins30d = (int)($leRow[0] ?? 0);
            $lastLoginEventStr = $leRow[1] ?? null;
        } catch (\Throwable $e) {
            // login_events table may not exist in isolated test fixtures
        }

        $loginCount30d = max($auditLogins30d, $leLogins30d);

        $lastActivityTime = $regTime;
        foreach ([$lastAuditLoginStr, $lastLoginEventStr, $lastPostStr, $lastNodeStr] as $tsStr) {
            if ($tsStr !== null && $tsStr !== '') {
                $parsed = strtotime($tsStr);
                if ($parsed !== false) {
                    $lastActivityTime = max($lastActivityTime, $parsed);
                }
            }
        }

        $daysSinceActivity = max(0, (int)floor((time() - $lastActivityTime) / 86400));

        // Calculate EDS
        $eds = ($nodeCount * 10) + ($postCount * 5) + ($reactionCount * 3) + ($loginCount30d * 2);

        // Determine Dormancy Tier
        $tier = 'active';
        if ($nodeCount === 0 && $postCount === 0) {
            if ($daysSinceReg >= 30) {
                $tier = 'deep_dormant_30d';
            } elseif ($daysSinceReg >= 14) {
                $tier = 'dormant_banter_14d';
            } elseif ($daysSinceReg >= 7) {
                $tier = 'stalled_starter_7d';
            } elseif ($daysSinceReg >= 2) {
                $tier = 'ghost_pioneer_48h';
            }
        } elseif ($daysSinceActivity >= 30) {
            $tier = 'deep_dormant_30d';
        } elseif ($daysSinceActivity >= 14) {
            $tier = 'dormant_banter_14d';
        }

        return [
            'user_id'                  => $userId,
            'eds'                      => $eds,
            'node_count'               => $nodeCount,
            'post_count'               => $postCount,
            'reaction_count'           => $reactionCount,
            'login_count_30d'          => $loginCount30d,
            'days_since_registration'  => $daysSinceReg,
            'days_since_last_activity' => $daysSinceActivity,
            'tier'                     => $tier,
        ];
    }

    /**
     * Fetch eligible candidates for a given dormancy tier.
     *
     * @param string $eventType One of self::EVENT_TIER* constants
     * @param ?string $forceUserId Optional override for targeted execution or testing
     * @param int $limit Max records to process per batch
     * @return array<int, array<string, mixed>>
     */
    public static function fetchCandidatesForTier(
        string $eventType,
        ?string $forceUserId = null,
        int $limit = 100
    ): array {
        $db = Db::connect2();

        if ($forceUserId !== null && $forceUserId !== '') {
            $sql = '
                SELECT a.id, COALESCE(c.email, a.email) AS email, p.firstName, p.lastName, p.famCode, a.created_at
                FROM account a
                JOIN personal p ON a.id = p.id
                LEFT JOIN contact c ON a.id = c.id
                LEFT JOIN user_lifecycle_events e ON a.id = e.user_id AND e.event_type = ?
                WHERE a.deleted_at IS NULL
                  AND a.status IN (\'active\', \'approved\', \'verified\')
                  AND a.id = ?
                  AND e.id IS NULL
                LIMIT 1
            ';
            $stmt = $db->prepare($sql);
            $stmt->execute([$eventType, $forceUserId]);
            /** @var array<int, array<string, mixed>> $res */
            $res = $stmt->fetchAll(PDO::FETCH_ASSOC);
            return $res;
        }

        // Tier-specific registration age ranges
        [$minAgeDate, $maxAgeDate] = match ($eventType) {
            self::EVENT_TIER1_GHOST => [
                date('Y-m-d H:i:s', strtotime('-48 hours')),
                date('Y-m-d H:i:s', strtotime('-7 days')),
            ],
            self::EVENT_TIER2_DELEGATE => [
                date('Y-m-d H:i:s', strtotime('-7 days')),
                date('Y-m-d H:i:s', strtotime('-14 days')),
            ],
            self::EVENT_TIER3_BANTER => [
                date('Y-m-d H:i:s', strtotime('-14 days')),
                date('Y-m-d H:i:s', strtotime('-30 days')),
            ],
            self::EVENT_TIER4_DEEP => [
                date('Y-m-d H:i:s', strtotime('-30 days')),
                null,
            ],
            default => [null, null],
        };

        if ($minAgeDate === null) {
            return [];
        }

        if ($maxAgeDate !== null) {
            $sql = '
                SELECT a.id, COALESCE(c.email, a.email) AS email, p.firstName, p.lastName, p.famCode, a.created_at
                FROM account a
                JOIN personal p ON a.id = p.id
                LEFT JOIN contact c ON a.id = c.id
                LEFT JOIN user_lifecycle_events e ON a.id = e.user_id AND e.event_type = ?
                WHERE a.deleted_at IS NULL
                  AND a.status IN (\'active\', \'approved\', \'verified\')
                  AND a.type != ?
                  AND a.type != ?
                  AND a.created_at <= ?
                  AND a.created_at >= ?
                  AND e.id IS NULL
                ORDER BY a.created_at DESC
                LIMIT ' . (int)$limit . '
            ';
            $stmt = $db->prepare($sql);
            $stmt->execute([$eventType, 'admin', 'super_admin', $minAgeDate, $maxAgeDate]);
        } else {
            // Tier 4 has no upper age bound
            $sql = '
                SELECT a.id, COALESCE(c.email, a.email) AS email, p.firstName, p.lastName, p.famCode, a.created_at
                FROM account a
                JOIN personal p ON a.id = p.id
                LEFT JOIN contact c ON a.id = c.id
                LEFT JOIN user_lifecycle_events e ON a.id = e.user_id AND e.event_type = ?
                WHERE a.deleted_at IS NULL
                  AND a.status IN (\'active\', \'approved\', \'verified\')
                  AND a.type != ?
                  AND a.type != ?
                  AND a.created_at <= ?
                  AND e.id IS NULL
                ORDER BY a.created_at DESC
                LIMIT ' . (int)$limit . '
            ';
            $stmt = $db->prepare($sql);
            $stmt->execute([$eventType, 'admin', 'super_admin', $minAgeDate]);
        }

        /** @var array<int, array<string, mixed>> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Filter out members who have active engagement (e.g. node_count > 1 or post_count > 0)
        $candidates = [];
        foreach ($rows as $row) {
            $uid = (string)$row['id'];
            $scoreData = self::calculateScore($uid);

            if ($eventType === self::EVENT_TIER1_GHOST && $scoreData['node_count'] === 0 && $scoreData['post_count'] === 0) {
                $row['score_data'] = $scoreData;
                $candidates[] = $row;
            } elseif ($eventType === self::EVENT_TIER2_DELEGATE && $scoreData['node_count'] <= 1 && $scoreData['post_count'] === 0) {
                $row['score_data'] = $scoreData;
                $candidates[] = $row;
            } elseif ($eventType === self::EVENT_TIER3_BANTER && $scoreData['post_count'] === 0) {
                $row['score_data'] = $scoreData;
                $candidates[] = $row;
            } elseif ($eventType === self::EVENT_TIER4_DEEP && $scoreData['days_since_last_activity'] >= 30) {
                $row['score_data'] = $scoreData;
                $candidates[] = $row;
            }
        }

        return $candidates;
    }

    /**
     * Fetch members who have not signed in or used the app for at least $inactiveDays
     * and have not received a "We miss you" email within $cooldownDays.
     *
     * @param int $inactiveDays Minimum days since last sign-in/activity (default 14)
     * @param int $cooldownDays Minimum days between "We miss you" emails (default 30)
     * @param ?string $forceUserId Optional override for targeted execution or testing
     * @param int $limit Max records to process per batch
     * @param ?PDO $dbOverride Optional PDO connection for isolated tests
     * @return array<int, array<string, mixed>>
     */
    public static function fetchWeMissYouCandidates(
        int $inactiveDays = 14,
        int $cooldownDays = 30,
        ?string $forceUserId = null,
        int $limit = 100,
        ?PDO $dbOverride = null
    ): array {
        $db = $dbOverride ?? Db::connect2();
        $inactiveDays = max(1, $inactiveDays);
        $cooldownDays = max(1, $cooldownDays);
        $safeLimit = max(1, $limit);

        $hasUnsubscribedCol = false;
        try {
            $driver = (string)$db->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $colCheck = $db->query('PRAGMA table_info(account)');
                if ($colCheck instanceof \PDOStatement) {
                    foreach ($colCheck->fetchAll(PDO::FETCH_ASSOC) as $colInfo) {
                        if (($colInfo['name'] ?? '') === 'email_unsubscribed') {
                            $hasUnsubscribedCol = true;
                            break;
                        }
                    }
                }
            } else {
                $colCheck = $db->query("SHOW COLUMNS FROM account LIKE 'email_unsubscribed'");
                $hasUnsubscribedCol = $colCheck instanceof \PDOStatement && (bool)$colCheck->fetch(PDO::FETCH_ASSOC);
            }
        } catch (\Throwable $e) {
            $hasUnsubscribedCol = false;
        }

        $unsubFilter = $hasUnsubscribedCol ? 'AND COALESCE(a.email_unsubscribed, 0) = 0' : '';
        $cooldownCutoff = date('Y-m-d H:i:s', strtotime('-' . $cooldownDays . ' days') ?: time());

        if ($forceUserId !== null && $forceUserId !== '') {
            $sql = sprintf(
                "SELECT a.id, COALESCE(c.email, a.email) AS email, p.firstName, p.lastName, p.famCode, a.created_at,
                        EXISTS (
                            SELECT 1 FROM user_lifecycle_events pwa
                            WHERE pwa.user_id = a.id AND pwa.event_type = ?
                        ) AS app_installed
                 FROM account a
                 JOIN personal p ON a.id = p.id
                 LEFT JOIN contact c ON a.id = c.id
                 WHERE a.deleted_at IS NULL
                   AND a.status IN ('active', 'approved', 'verified')
                   AND a.id = ?
                   %s
                   AND COALESCE(c.email_notifications, 'on') != 'off'
                   AND NOT EXISTS (
                       SELECT 1 FROM user_lifecycle_events e
                       WHERE e.user_id = a.id AND e.event_type = ? AND e.dispatched_at >= ?
                   )
                 LIMIT 1",
                $unsubFilter
            );
            $stmt = $db->prepare($sql);
            $stmt->execute(['pwa_app_installed', $forceUserId, self::EVENT_WE_MISS_YOU, $cooldownCutoff]);
            /** @var array<int, array<string, mixed>> $rows */
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as &$row) {
                $row['score_data'] = self::calculateScore((string)$row['id'], $db);
            }
            return $rows;
        }

        $regCutoff = date('Y-m-d H:i:s', strtotime('-' . $inactiveDays . ' days') ?: time());
        $sql = sprintf(
            "SELECT a.id, COALESCE(c.email, a.email) AS email, p.firstName, p.lastName, p.famCode, a.created_at,
                    EXISTS (
                        SELECT 1 FROM user_lifecycle_events pwa
                        WHERE pwa.user_id = a.id AND pwa.event_type = ?
                    ) AS app_installed
             FROM account a
             JOIN personal p ON a.id = p.id
             LEFT JOIN contact c ON a.id = c.id
             WHERE a.deleted_at IS NULL
               AND a.status IN ('active', 'approved', 'verified')
               AND a.type NOT IN (?, ?)
               AND a.created_at <= ?
               %s
               AND COALESCE(c.email_notifications, 'on') != 'off'
               AND NOT EXISTS (
                   SELECT 1 FROM user_lifecycle_events e
                   WHERE e.user_id = a.id AND e.event_type = ? AND e.dispatched_at >= ?
               )
             ORDER BY a.created_at DESC
             LIMIT %d",
            $unsubFilter,
            $safeLimit
        );

        $stmt = $db->prepare($sql);
        $stmt->execute([
            'pwa_app_installed',
            'admin',
            'super_admin',
            $regCutoff,
            self::EVENT_WE_MISS_YOU,
            $cooldownCutoff,
        ]);

        /** @var array<int, array<string, mixed>> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $candidates = [];
        foreach ($rows as $row) {
            $uid = (string)$row['id'];
            $scoreData = self::calculateScore($uid, $db);
            if ($scoreData['days_since_last_activity'] >= $inactiveDays) {
                $row['score_data'] = $scoreData;
                $candidates[] = $row;
            }
        }

        return $candidates;
    }
}
