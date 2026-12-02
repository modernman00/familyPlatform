<?php
declare(strict_types=1);

namespace App\model;

use Src\Select;
use PDO;
use Exception;

final class Reel extends Select
{
    /**
     * Get the configured reel expiration lifespan in days.
     * 0 = no expiration (permanent retention). Default: 7 days.
     */
    public static function getExpirationDays(): int
    {
        $envVal = $_ENV['REELS_EXPIRATION_DAYS'] ?? null;
        if ($envVal === null) {
            $fromGetEnv = getenv('REELS_EXPIRATION_DAYS');
            if ($fromGetEnv !== false) {
                $envVal = $fromGetEnv;
            }
        }

        if ($envVal === null || $envVal === '') {
            return 7;
        }

        return max(0, (int)$envVal);
    }

    /**
     * Fetch paginated Family Reels feed for the current user and their family circle
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getReelsFeed(string|int $userId, string $famCode, int $limit = 30, int $offset = 0): array
    {
        try {
            $pdo = self::connect2();
            $expiryDays = self::getExpirationDays();
            $expiryClause = $expiryDays > 0 ? " AND r.created_at >= DATE_SUB(NOW(), INTERVAL :expiryDays DAY)" : "";

            $viewerId = (string)$userId;
            $viewerCodes = \App\controller\BaseController::getUserFamilyCodes($viewerId);
            $normFam = \App\controller\BaseController::normaliseFamilyCode($famCode);
            if ($normFam !== '' && !in_array($normFam, $viewerCodes, true) && \App\controller\BaseController::sessionSharesFamily($normFam)) {
                $viewerCodes[] = $normFam;
            }

            $famPlaceholders = [];
            $famBindings = [];
            foreach ($viewerCodes as $idx => $code) {
                $key = ':reel_fc_' . $idx;
                $famPlaceholders[] = $key;
                $famBindings[$key] = $code;
            }
            $famWhere = $famPlaceholders !== []
                ? sprintf("UPPER(TRIM(REPLACE(r.famCode, '#', ''))) IN (%s)", implode(', ', $famPlaceholders))
                : '0 = 1';

            // Join reels with personal profile and reactions
            $sql = sprintf(
                "SELECT r.id, r.user_id, r.famCode, r.caption, r.video_url, r.thumbnail_url, 
                           r.aspect_ratio, r.category, r.music_title, r.audio_url, r.video_volume, r.music_volume, r.audio_start_sec,
                           r.chrono_sync_cluster_id, r.chrono_sync_label, r.time_bridge_node_id, r.views_count, r.created_at,
                           p.firstName, p.lastName, pp.img AS profilePics,
                           (SELECT COUNT(*) FROM family_reel_reactions frr WHERE frr.reel_id = r.id) AS likes_count,
                           (SELECT COUNT(*) FROM family_reel_comments frc WHERE frc.reel_id = r.id) AS comments_count,
                           (SELECT frr2.reaction_type FROM family_reel_reactions frr2 WHERE frr2.reel_id = r.id AND frr2.user_id = :currUser LIMIT 1) AS user_reaction,
                           (SELECT COUNT(*) FROM family_reels fr_sync WHERE fr_sync.chrono_sync_cluster_id = r.chrono_sync_cluster_id AND fr_sync.chrono_sync_cluster_id IS NOT NULL AND fr_sync.famCode = r.famCode AND fr_sync.id != r.id) AS chrono_sync_count,
                           (SELECT CONCAT_WS(' ', p_tb.firstName, p_tb.lastName) FROM personal p_tb WHERE p_tb.id = r.time_bridge_node_id LIMIT 1) AS time_bridge_member_name
                    FROM family_reels AS r
                    LEFT JOIN personal AS p ON r.user_id = p.id
                    LEFT JOIN profilePics AS pp ON r.user_id = pp.id
                    WHERE (%s
                       OR r.user_id = :currUser2
                       OR r.user_id IN (
                           SELECT rm.approver_id FROM requestMgt rm WHERE rm.requester_id = :currUser3 AND LOWER(rm.status) IN ('approved', 'accepted')
                           UNION
                           SELECT rm2.requester_id FROM requestMgt rm2 WHERE rm2.approver_id = :currUser4 AND LOWER(rm2.status) IN ('approved', 'accepted')
                       ))%s
                    ORDER BY r.created_at DESC
                    LIMIT :limit OFFSET :offset",
                $famWhere,
                $expiryClause
            );

            $stmt = $pdo->prepare($sql);
            $stmt->bindValue(':currUser', $viewerId, PDO::PARAM_STR);
            $stmt->bindValue(':currUser2', $viewerId, PDO::PARAM_STR);
            $stmt->bindValue(':currUser3', $viewerId, PDO::PARAM_STR);
            $stmt->bindValue(':currUser4', $viewerId, PDO::PARAM_STR);
            foreach ($famBindings as $paramKey => $paramCode) {
                $stmt->bindValue($paramKey, $paramCode, PDO::PARAM_STR);
            }
            if ($expiryDays > 0) {
                $stmt->bindValue(':expiryDays', $expiryDays, PDO::PARAM_INT);
            }
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();

            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $rows = self::filterReelsForViewer($pdo, $rows, (string)$userId);
            /** @var array<int, array<string, mixed>> $rows */
            return array_map([self::class, 'normalizeMediaUrls'], $rows);
        } catch (\Throwable $e) {
            error_log("[Reel::getReelsFeed] " . $e->getMessage());
            return [];
        }
    }

    /**
     * Exclude reels whose creator restricted $viewerId on 'reels'.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private static function filterReelsForViewer(PDO $pdo, array $rows, ?string $viewerId = null): array
    {
        $viewerStr = trim((string)($viewerId ?? ($_SESSION['id'] ?? '')));
        if ($viewerStr === '' || empty($rows)) {
            return $rows;
        }
        $blockedCreators = array_flip(\App\services\MemberRestrictionService::getRestrictorIdsForViewer($pdo, $viewerStr, 'reels'));
        if (empty($blockedCreators)) {
            return $rows;
        }
        return array_values(array_filter($rows, static function (array $row) use ($blockedCreators): bool {
            $ownerId = (string)($row['user_id'] ?? '');
            return $ownerId === '' || !isset($blockedCreators[$ownerId]);
        }));
    }

    /**
     * Group an array of reels by creator (user_id) preserving chronological order.
     * Each creator group contains creator metadata, total reel count, and array of reels.
     *
     * @param array<int, array<string, mixed>> $reels
     * @return array<int, array<string, mixed>>
     */
    public static function groupReelsByCreator(array $reels): array
    {
        $grouped = [];
        foreach ($reels as $reel) {
            $userId = (string)($reel['user_id'] ?? '');
            if ($userId === '') {
                continue;
            }

            if (!isset($grouped[$userId])) {
                $grouped[$userId] = [
                    'user_id' => $userId,
                    'firstName' => (string)($reel['firstName'] ?? 'Family'),
                    'lastName' => (string)($reel['lastName'] ?? 'Member'),
                    'profilePics' => (string)($reel['profilePics'] ?? ''),
                    'famCode' => (string)($reel['famCode'] ?? ''),
                    'reels_count' => 0,
                    'latest_reel' => $reel,
                    'reels' => [],
                    'is_birthday' => false,
                    'categories' => [],
                ];
            }

            $grouped[$userId]['reels'][] = $reel;
            $grouped[$userId]['reels_count']++;
            if (strtolower((string)($reel['category'] ?? '')) === 'birthday') {
                $grouped[$userId]['is_birthday'] = true;
            }
            $cat = (string)($reel['category'] ?? '');
            if ($cat !== '' && !in_array($cat, $grouped[$userId]['categories'], true)) {
                $grouped[$userId]['categories'][] = $cat;
            }
        }

        return array_values($grouped);
    }

    /**
     * Arrange reels so that all moments from the same creator play consecutively (Instagram-style clustering).
     * If $priorityReelId is specified, that reel's creator cluster is moved to the head of the feed.
     *
     * @param array<int, array<string, mixed>> $reels
     * @param int|null $priorityReelId
     * @return array<int, array<string, mixed>>
     */
    public static function clusterReelsByCreator(array $reels, ?int $priorityReelId = null): array
    {
        if (empty($reels)) {
            return [];
        }

        $groups = self::groupReelsByCreator($reels);
        $priorityUserId = null;

        if ($priorityReelId !== null && $priorityReelId > 0) {
            foreach ($reels as $r) {
                if ((int)($r['id'] ?? 0) === $priorityReelId) {
                    $priorityUserId = (string)($r['user_id'] ?? '');
                    break;
                }
            }
        }

        $clustered = [];
        $priorityCluster = [];

        foreach ($groups as $group) {
            $userReels = $group['reels'];
            // If this is the priority creator and a specific reel was targeted, order their reels starting with the targeted reel
            if ($priorityUserId !== null && (string)$group['user_id'] === $priorityUserId) {
                if ($priorityReelId !== null && $priorityReelId > 0) {
                    $targetIdx = -1;
                    foreach ($userReels as $idx => $ur) {
                        if ((int)($ur['id'] ?? 0) === $priorityReelId) {
                            $targetIdx = $idx;
                            break;
                        }
                    }
                    if ($targetIdx > 0) {
                        $targetReel = array_splice($userReels, $targetIdx, 1);
                        array_unshift($userReels, $targetReel[0]);
                    }
                }
                $priorityCluster = $userReels;
            } else {
                foreach ($userReels as $ur) {
                    $clustered[] = $ur;
                }
            }
        }

        if (!empty($priorityCluster)) {
            array_unshift($clustered, ...$priorityCluster);
        }

        return $clustered;
    }

    /**
     * Create a new Family Reel
     *
     * @param array<string, mixed> $data
     */
    public static function createReel(array $data): int
    {
        $pdo = self::connect2();
        $sql = "INSERT INTO family_reels (user_id, famCode, caption, video_url, thumbnail_url, aspect_ratio, category, music_title, audio_url, video_volume, music_volume, audio_start_sec, chrono_sync_cluster_id, chrono_sync_label, time_bridge_node_id)
                VALUES (:user_id, :famCode, :caption, :video_url, :thumbnail_url, :aspect_ratio, :category, :music_title, :audio_url, :video_volume, :music_volume, :audio_start_sec, :chrono_sync_cluster_id, :chrono_sync_label, :time_bridge_node_id)";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':user_id' => (string)$data['user_id'],
            ':famCode' => (string)$data['famCode'],
            ':caption' => $data['caption'] ?? '',
            ':video_url' => (string)$data['video_url'],
            ':thumbnail_url' => $data['thumbnail_url'] ?? null,
            ':aspect_ratio' => $data['aspect_ratio'] ?? '9:16',
            ':category' => $data['category'] ?? 'milestone',
            ':music_title' => $data['music_title'] ?? 'Original Audio',
            ':audio_url' => !empty($data['audio_url']) ? (string)$data['audio_url'] : null,
            ':video_volume' => isset($data['video_volume']) ? max(0, min(100, (int)$data['video_volume'])) : 100,
            ':music_volume' => isset($data['music_volume']) ? max(0, min(100, (int)$data['music_volume'])) : 40,
            ':audio_start_sec' => isset($data['audio_start_sec']) ? max(0.0, (float)$data['audio_start_sec']) : 0.0,
            ':chrono_sync_cluster_id' => !empty($data['chrono_sync_cluster_id']) ? (string)$data['chrono_sync_cluster_id'] : null,
            ':chrono_sync_label' => !empty($data['chrono_sync_label']) ? (string)$data['chrono_sync_label'] : null,
            ':time_bridge_node_id' => !empty($data['time_bridge_node_id']) ? (int)$data['time_bridge_node_id'] : null,
        ]);

        return (int)$pdo->lastInsertId();
    }

    /**
     * Get a single reel by ID
     *
     * @return array<string, mixed>|null
     */
    public static function getReelById(int $reelId, int|string $currentUserId = '', bool $includeExpired = true): ?array
    {
        try {
            $pdo = self::connect2();
            $expiryDays = self::getExpirationDays();
            $expiryClause = (!$includeExpired && $expiryDays > 0) ? " AND r.created_at >= DATE_SUB(NOW(), INTERVAL :expiryDays DAY)" : "";

            $sql = "SELECT r.*, p.firstName, p.lastName, p.famCode AS authorFamCode, pp.img AS profilePics,
                           (SELECT COUNT(*) FROM family_reel_reactions frr WHERE frr.reel_id = r.id) AS likes_count,
                           (SELECT COUNT(*) FROM family_reel_comments frc WHERE frc.reel_id = r.id) AS comments_count,
                           (SELECT frr2.reaction_type FROM family_reel_reactions frr2 WHERE frr2.reel_id = r.id AND frr2.user_id = :currUser LIMIT 1) AS user_reaction,
                           (SELECT COUNT(*) FROM family_reels fr_sync WHERE fr_sync.chrono_sync_cluster_id = r.chrono_sync_cluster_id AND fr_sync.chrono_sync_cluster_id IS NOT NULL AND fr_sync.famCode = r.famCode AND fr_sync.id != r.id) AS chrono_sync_count,
                           (SELECT CONCAT_WS(' ', p_tb.firstName, p_tb.lastName) FROM personal p_tb WHERE p_tb.id = r.time_bridge_node_id LIMIT 1) AS time_bridge_member_name
                    FROM family_reels AS r
                    LEFT JOIN personal AS p ON r.user_id = p.id
                    LEFT JOIN profilePics AS pp ON r.user_id = pp.id
                    WHERE r.id = :reelId" . $expiryClause . " LIMIT 1";

            $stmt = $pdo->prepare($sql);
            $stmt->bindValue(':reelId', $reelId, PDO::PARAM_INT);
            $stmt->bindValue(':currUser', (string)$currentUserId, PDO::PARAM_STR);
            if (!$includeExpired && $expiryDays > 0) {
                $stmt->bindValue(':expiryDays', $expiryDays, PDO::PARAM_INT);
            }
            $stmt->execute();

            $res = $stmt->fetch(PDO::FETCH_ASSOC);
            return is_array($res) ? self::normalizeMediaUrls($res) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Fetch peer synchronized multi-angle family reels for a given cluster.
     * Enforces strict tenant isolation by matching famCode.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getChronoSyncAngles(string $clusterId, string $famCode, int $excludeReelId = 0): array
    {
        $cleanCluster = trim($clusterId);
        $cleanFam = trim($famCode);
        if ($cleanCluster === '' || $cleanFam === '') {
            return [];
        }

        try {
            $pdo = self::connect2();
            $expiryDays = self::getExpirationDays();
            $expiryClause = $expiryDays > 0 ? " AND r.created_at >= DATE_SUB(NOW(), INTERVAL :expiryDays DAY)" : "";

            $sql = "SELECT r.id, r.user_id, r.famCode, r.caption, r.video_url, r.thumbnail_url,
                           r.aspect_ratio, r.category, r.music_title, r.audio_url, r.video_volume,
                           r.music_volume, r.audio_start_sec, r.chrono_sync_cluster_id, r.chrono_sync_label,
                           r.time_bridge_node_id, r.views_count, r.created_at,
                           p.firstName, p.lastName, pp.img AS profilePics
                    FROM family_reels AS r
                    LEFT JOIN personal AS p ON r.user_id = p.id
                    LEFT JOIN profilePics AS pp ON r.user_id = pp.id
                    WHERE r.chrono_sync_cluster_id = :clusterId
                      AND r.famCode = :famCode
                      AND r.id != :excludeReelId" . $expiryClause . "
                    ORDER BY r.created_at ASC";

            $stmt = $pdo->prepare($sql);
            $stmt->bindValue(':clusterId', $cleanCluster, PDO::PARAM_STR);
            $stmt->bindValue(':famCode', $cleanFam, PDO::PARAM_STR);
            $stmt->bindValue(':excludeReelId', $excludeReelId, PDO::PARAM_INT);
            if ($expiryDays > 0) {
                $stmt->bindValue(':expiryDays', $expiryDays, PDO::PARAM_INT);
            }
            $stmt->execute();

            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $rows = self::filterReelsForViewer($pdo, $rows);
            /** @var array<int, array<string, mixed>> $rows */
            return array_map([self::class, 'normalizeMediaUrls'], $rows);
        } catch (\Throwable $e) {
            error_log("[Reel::getChronoSyncAngles] " . $e->getMessage());
            return [];
        }
    }

    /**
     * Get recent active family reels for multi-angle linking in the creation modal.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getRecentActiveReelsForCluster(string $famCode, int $limit = 15): array
    {
        try {
            $pdo = self::connect2();
            $expiryDays = self::getExpirationDays();
            $expiryClause = $expiryDays > 0 ? " AND r.created_at >= DATE_SUB(NOW(), INTERVAL :expiryDays DAY)" : "";

            $sql = "SELECT r.id, r.user_id, r.caption, r.thumbnail_url, r.video_url, r.chrono_sync_cluster_id, r.chrono_sync_label, r.created_at,
                           p.firstName, p.lastName
                    FROM family_reels AS r
                    LEFT JOIN personal AS p ON r.user_id = p.id
                    WHERE r.famCode = :famCode" . $expiryClause . "
                    ORDER BY r.created_at DESC
                    LIMIT :limit";

            $stmt = $pdo->prepare($sql);
            $stmt->bindValue(':famCode', $famCode, PDO::PARAM_STR);
            if ($expiryDays > 0) {
                $stmt->bindValue(':expiryDays', $expiryDays, PDO::PARAM_INT);
            }
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->execute();

            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $rows = self::filterReelsForViewer($pdo, $rows);
            /** @var array<int, array<string, mixed>> $rows */
            return array_map([self::class, 'normalizeMediaUrls'], $rows);
        } catch (\Throwable $e) {
            error_log("[Reel::getRecentActiveReelsForCluster] " . $e->getMessage());
            return [];
        }
    }

    /**
     * Toggle reaction on a Reel (like, love, celebrate, etc.)
     *
     * @return array{status: string, action: string, reaction: string, count: int}
     */
    public static function toggleReaction(int $reelId, string|int $userId, string $type = 'like'): array
    {
        $pdo = self::connect2();
        $strUserId = (string)$userId;

        // Check if reaction exists
        $checkStmt = $pdo->prepare("SELECT reaction_type FROM family_reel_reactions WHERE reel_id = :reelId AND user_id = :userId LIMIT 1");
        $checkStmt->execute([':reelId' => $reelId, ':userId' => $strUserId]);
        $existing = $checkStmt->fetch(PDO::FETCH_ASSOC);

        if ($existing) {
            if ($existing['reaction_type'] === $type) {
                // Remove reaction (unlike)
                $delStmt = $pdo->prepare("DELETE FROM family_reel_reactions WHERE reel_id = :reelId AND user_id = :userId");
                $delStmt->execute([':reelId' => $reelId, ':userId' => $strUserId]);
                $action = 'removed';
                $userReaction = null;
            } else {
                // Update to new reaction
                $upStmt = $pdo->prepare("UPDATE family_reel_reactions SET reaction_type = :type WHERE reel_id = :reelId AND user_id = :userId");
                $upStmt->execute([':type' => $type, ':reelId' => $reelId, ':userId' => $strUserId]);
                $action = 'updated';
                $userReaction = $type;
            }
        } else {
            // Insert reaction
            $inStmt = $pdo->prepare("INSERT INTO family_reel_reactions (reel_id, user_id, reaction_type) VALUES (:reelId, :userId, :type)");
            $inStmt->execute([':reelId' => $reelId, ':userId' => $strUserId, ':type' => $type]);
            $action = 'added';
            $userReaction = $type;
        }

        // Get total count
        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM family_reel_reactions WHERE reel_id = :reelId");
        $cntStmt->execute([':reelId' => $reelId]);
        $totalLikes = (int)$cntStmt->fetchColumn();

        return [
            'status' => 'success',
            'action' => $action,
            'reaction' => $userReaction ?? '',
            'count' => $totalLikes
        ];
    }

    /**
     * Sanitize and validate a GIF URL against the Giphy allowlist.
     */
    public static function sanitizeCommentGifUrl(mixed $raw): ?string
    {
        if (!is_string($raw)) {
            return null;
        }
        $url = trim($raw);
        if ($url === '' || strlen($url) > 2048) {
            return null;
        }

        // Allow internal sovereign ATG brand GIFs and dynasty GIFs
        if (str_starts_with($url, '/images/brand/gifs/')) {
            $basename = basename($url);
            if (preg_match('/^[a-z0-9_]+\.gif$/i', $basename)) {
                return '/images/brand/gifs/' . $basename;
            }
            return null;
        }
        if (str_starts_with($url, '/api/atg/gif/')) {
            $path = parse_url($url, PHP_URL_PATH);
            if (is_string($path) && preg_match('#^/api/atg/gif/(view/[a-z0-9_]+|custom)#i', $path)) {
                return $url;
            }
            return null;
        }

        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || isset($parts['user']) || isset($parts['pass'])
            || !preg_match('/^(media\d*\.)?giphy\.com$/', $host)
        ) {
            return null;
        }
        return $url;
    }

    /**
     * Get comments for a Reel (with reaction summary and threaded parent linkage)
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getComments(int $reelId, string|int $currentUserId = ''): array
    {
        try {
            $pdo = self::connect2();
            $strUserId = (string)$currentUserId;

            $sql = "SELECT c.id AS comment_id, c.reel_id, c.user_id, c.parent_comment_no, c.comment, c.gif_url, c.created_at, c.updated_at,
                           p.firstName, p.lastName, pp.img AS profilePics
                    FROM family_reel_comments AS c
                    LEFT JOIN personal AS p ON c.user_id = p.id
                    LEFT JOIN profilePics AS pp ON c.user_id = pp.id
                    WHERE c.reel_id = :reelId
                    ORDER BY c.created_at ASC";

            $stmt = $pdo->prepare($sql);
            $stmt->execute([':reelId' => $reelId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            if (empty($rows)) {
                return [];
            }

            // Extract comment IDs
            $commentIds = array_map(fn($r) => (int)$r['comment_id'], $rows);
            $placeholders = implode(',', array_fill(0, count($commentIds), '?'));

            // Batch fetch reactions summary
            $reactionsSql = sprintf(
                'SELECT comment_id, reaction_type, COUNT(*) AS cnt FROM family_reel_comment_reactions WHERE comment_id IN (%s) GROUP BY comment_id, reaction_type',
                $placeholders
            );
            $reactStmt = $pdo->prepare($reactionsSql);
            $reactStmt->execute($commentIds);
            $reactionRows = $reactStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $reactionMap = [];
            foreach ($reactionRows as $rr) {
                $cId = (int)$rr['comment_id'];
                $rType = (string)$rr['reaction_type'];
                if ($rType === 'shock') {
                    $rType = 'wow';
                }
                $cnt = (int)$rr['cnt'];
                if (!isset($reactionMap[$cId])) {
                    $reactionMap[$cId] = ['like' => 0, 'love' => 0, 'haha' => 0, 'wow' => 0, 'sad' => 0, 'angry' => 0, 'celebrate' => 0, 'total' => 0];
                }
                $reactionMap[$cId][$rType] = ($reactionMap[$cId][$rType] ?? 0) + $cnt;
                $reactionMap[$cId]['total'] += $cnt;
            }

            // Batch fetch user active reaction
            $userReactions = [];
            if ($strUserId !== '') {
                $userReactSql = sprintf(
                    'SELECT comment_id, reaction_type FROM family_reel_comment_reactions WHERE comment_id IN (%s) AND user_id = ?',
                    $placeholders
                );
                $userStmt = $pdo->prepare($userReactSql);
                $execParams = array_merge($commentIds, [$strUserId]);
                $userStmt->execute($execParams);
                $uRows = $userStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
                foreach ($uRows as $ur) {
                    $uType = (string)$ur['reaction_type'];
                    $userReactions[(int)$ur['comment_id']] = ($uType === 'shock') ? 'wow' : $uType;
                }
            }

            // Merge reactions and normalize media URLs
            foreach ($rows as &$comment) {
                $cId = (int)$comment['comment_id'];
                $comment['reactions'] = $reactionMap[$cId] ?? ['like' => 0, 'love' => 0, 'haha' => 0, 'wow' => 0, 'sad' => 0, 'angry' => 0, 'celebrate' => 0, 'total' => 0];
                $comment['total_reactions'] = $comment['reactions']['total'] ?? 0;
                $comment['user_reaction'] = $userReactions[$cId] ?? null;
            }
            unset($comment);

            return array_map([self::class, 'normalizeMediaUrls'], $rows);
        } catch (\Throwable $e) {
            error_log('[Reel::getComments] ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Add comment to a Reel (supports 1-level threaded reply and curated GIFs)
     *
     * @return array<string, mixed>
     */
    public static function addComment(
        int $reelId,
        string|int $userId,
        string $comment,
        ?int $parentCommentNo = null,
        ?string $gifUrl = null
    ): array {
        $pdo = self::connect2();
        $strUserId = (string)$userId;
        $sanitizedGif = self::sanitizeCommentGifUrl($gifUrl);
        $cleanComment = trim(html_entity_decode((string)preg_replace('/&amp;(#\d+|#x[0-9a-f]+|[a-z]+);/iu', '&$1;', $comment), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        if ($cleanComment === '' && $sanitizedGif === null) {
            throw new \InvalidArgumentException('Write a comment or pick a GIF.');
        }

        $resolvedParentNo = null;
        if ($parentCommentNo !== null && $parentCommentNo > 0) {
            $pStmt = $pdo->prepare("SELECT id, reel_id, parent_comment_no FROM family_reel_comments WHERE id = :pid LIMIT 1");
            $pStmt->execute([':pid' => $parentCommentNo]);
            $parentRow = $pStmt->fetch(PDO::FETCH_ASSOC);

            if (!$parentRow || (int)$parentRow['reel_id'] !== $reelId) {
                throw new \InvalidArgumentException('The comment you are replying to is no longer available on this reel.');
            }

            // 1-level thread invariant: reply to a reply attaches to root parent
            $resolvedParentNo = !empty($parentRow['parent_comment_no']) ? (int)$parentRow['parent_comment_no'] : (int)$parentRow['id'];
        }

        $sql = "INSERT INTO family_reel_comments (reel_id, user_id, parent_comment_no, comment, gif_url) 
                VALUES (:reelId, :userId, :parentCommentNo, :comment, :gifUrl)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':reelId' => $reelId,
            ':userId' => $strUserId,
            ':parentCommentNo' => $resolvedParentNo,
            ':comment' => $cleanComment,
            ':gifUrl' => $sanitizedGif
        ]);

        $commentId = (int)$pdo->lastInsertId();

        // Return the full comment object for instant optimistic DOM insertion
        $fetchStmt = $pdo->prepare("SELECT c.id AS comment_id, c.reel_id, c.user_id, c.parent_comment_no, c.comment, c.gif_url, c.created_at, c.updated_at,
                                           p.firstName, p.lastName, pp.img AS profilePics
                                    FROM family_reel_comments AS c
                                    INNER JOIN personal AS p ON c.user_id = p.id
                                    LEFT JOIN profilePics AS pp ON c.user_id = pp.id
                                    WHERE c.id = :id LIMIT 1");
        $fetchStmt->execute([':id' => $commentId]);
        $res = $fetchStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        if (!empty($res)) {
            $res = self::normalizeMediaUrls($res);
            $res['reactions'] = ['like' => 0, 'love' => 0, 'haha' => 0, 'wow' => 0, 'sad' => 0, 'angry' => 0, 'total' => 0];
            $res['total_reactions'] = 0;
            $res['user_reaction'] = null;
        }
        return $res;
    }

    /**
     * Update an existing Reel comment (Author-only, IDOR protected).
     *
     * @return array{success: bool, code: int, message: string, data?: array<string, mixed>}
     */
    public static function updateComment(int $commentId, string|int $userId, string $newComment): array
    {
        try {
            $pdo = self::connect2();
            $strUserId = (string)$userId;
            $cleanText = trim(html_entity_decode((string)preg_replace('/&amp;(#\d+|#x[0-9a-f]+|[a-z]+);/iu', '&$1;', $newComment), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            if ($cleanText === '') {
                return ['success' => false, 'code' => 400, 'message' => 'Comment text cannot be empty.'];
            }

            $stmt = $pdo->prepare("SELECT id, user_id, reel_id FROM family_reel_comments WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => $commentId]);
            $comment = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$comment) {
                return ['success' => false, 'code' => 404, 'message' => 'Comment not found.'];
            }

            if ((string)$comment['user_id'] !== $strUserId) {
                return ['success' => false, 'code' => 403, 'message' => 'You can only edit your own comments.'];
            }

            $upd = $pdo->prepare("UPDATE family_reel_comments SET comment = :comment WHERE id = :id");
            $upd->execute([':comment' => $cleanText, ':id' => $commentId]);

            $fetchStmt = $pdo->prepare(
                "SELECT c.id AS comment_id, c.reel_id, c.user_id, c.parent_comment_no, c.comment, c.gif_url, c.created_at, c.updated_at,
                        p.firstName, p.lastName, pp.img AS profilePics
                 FROM family_reel_comments AS c
                 INNER JOIN personal AS p ON c.user_id = p.id
                 LEFT JOIN profilePics AS pp ON c.user_id = pp.id
                 WHERE c.id = :id LIMIT 1"
            );
            $fetchStmt->execute([':id' => $commentId]);
            $updated = $fetchStmt->fetch(PDO::FETCH_ASSOC) ?: [];

            return [
                'success' => true,
                'code' => 200,
                'message' => 'Comment updated successfully.',
                'data' => self::normalizeMediaUrls($updated)
            ];
        } catch (\Throwable $e) {
            error_log('[Reel::updateComment] ' . $e->getMessage());
            return ['success' => false, 'code' => 500, 'message' => 'Internal server error.'];
        }
    }

    /**
     * Toggle reaction on a Reel comment (like, love, haha, wow, sad, angry).
     *
     * @return array{status: string, action: string, reaction: string, count: int, reactions: array<string, int>, commentAuthorId: string, reelId: int}
     */
    public static function toggleCommentReaction(int $commentId, string|int $userId, string $type = 'like'): array
    {
        $pdo = self::connect2();
        $strUserId = (string)$userId;
        if ($type === 'shock') {
            $type = 'wow';
        }
        $allowed = ['like', 'love', 'haha', 'wow', 'sad', 'angry', 'celebrate'];
        $reactionType = in_array($type, $allowed, true) ? $type : 'like';

        // Check if comment exists
        $checkComm = $pdo->prepare("SELECT id, reel_id, user_id FROM family_reel_comments WHERE id = :cid LIMIT 1");
        $checkComm->execute([':cid' => $commentId]);
        $comm = $checkComm->fetch(PDO::FETCH_ASSOC);
        if (!$comm) {
            throw new \InvalidArgumentException('Comment not found.');
        }

        // Check if user already reacted
        $checkStmt = $pdo->prepare("SELECT reaction_type FROM family_reel_comment_reactions WHERE comment_id = :cid AND user_id = :uid LIMIT 1");
        $checkStmt->execute([':cid' => $commentId, ':uid' => $strUserId]);
        $existing = $checkStmt->fetch(PDO::FETCH_ASSOC);

        $action = 'added';
        $userReaction = $reactionType;

        if ($existing) {
            if ($existing['reaction_type'] === $reactionType) {
                // Same reaction clicked -> remove (toggle off)
                $delStmt = $pdo->prepare("DELETE FROM family_reel_comment_reactions WHERE comment_id = :cid AND user_id = :uid");
                $delStmt->execute([':cid' => $commentId, ':uid' => $strUserId]);
                $action = 'removed';
                $userReaction = '';
            } else {
                // Different reaction -> update
                $updStmt = $pdo->prepare("UPDATE family_reel_comment_reactions SET reaction_type = :type WHERE comment_id = :cid AND user_id = :uid");
                $updStmt->execute([':type' => $reactionType, ':cid' => $commentId, ':uid' => $strUserId]);
                $action = 'updated';
            }
        } else {
            // New reaction -> insert
            $insStmt = $pdo->prepare("INSERT INTO family_reel_comment_reactions (comment_id, user_id, reaction_type) VALUES (:cid, :uid, :type)");
            $insStmt->execute([':cid' => $commentId, ':uid' => $strUserId, ':type' => $reactionType]);
            $action = 'added';
        }

        // Fetch refreshed reaction counts
        $countStmt = $pdo->prepare("SELECT reaction_type, COUNT(*) AS cnt FROM family_reel_comment_reactions WHERE comment_id = :cid GROUP BY reaction_type");
        $countStmt->execute([':cid' => $commentId]);
        $cRows = $countStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $counts = ['like' => 0, 'love' => 0, 'haha' => 0, 'wow' => 0, 'sad' => 0, 'angry' => 0, 'celebrate' => 0];
        $total = 0;
        foreach ($cRows as $r) {
            $t = (string)$r['reaction_type'];
            if ($t === 'shock') {
                $t = 'wow';
            }
            $c = (int)$r['cnt'];
            if (isset($counts[$t])) {
                $counts[$t] += $c;
            }
            $total += $c;
        }

        return [
            'status' => 'success',
            'action' => $action,
            'reaction' => $userReaction,
            'count' => $total,
            'reactions' => $counts,
            'commentAuthorId' => (string)($comm['user_id'] ?? ''),
            'reelId' => (int)($comm['reel_id'] ?? 0)
        ];
    }

    /**
     * Delete a Reel comment (IDOR protected: author of comment OR account holder of reel)
     * Cascades deletion of all child replies and reactions.
     *
     * @param int $commentId
     * @param string|int $userId
     * @return array{success: bool, code: int, message: string}
     */
    public static function deleteComment(int $commentId, string|int $userId): array
    {
        try {
            $pdo = self::connect2();
            $strUserId = (string)$userId;

            $stmt = $pdo->prepare(
                "SELECT c.id, c.reel_id, c.user_id AS comment_user_id, r.user_id AS reel_user_id
                 FROM family_reel_comments c
                 INNER JOIN family_reels r ON c.reel_id = r.id
                 WHERE c.id = :commentId LIMIT 1"
            );
            $stmt->execute([':commentId' => $commentId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                return ['success' => false, 'code' => 404, 'message' => 'Comment not found or already deleted.'];
            }

            $commentUserId = (string)($row['comment_user_id'] ?? '');
            $reelUserId = (string)($row['reel_user_id'] ?? '');

            if ($strUserId !== $commentUserId && $strUserId !== $reelUserId) {
                return ['success' => false, 'code' => 403, 'message' => 'You are not authorised to delete this comment.'];
            }

            // Cascade delete reactions for child replies and the comment itself
            $delChildReactions = $pdo->prepare(
                "DELETE cr FROM family_reel_comment_reactions cr 
                 INNER JOIN family_reel_comments c ON cr.comment_id = c.id 
                 WHERE c.parent_comment_no = :pid"
            );
            $delChildReactions->execute([':pid' => $commentId]);

            $delReactions = $pdo->prepare("DELETE FROM family_reel_comment_reactions WHERE comment_id = :commentId");
            $delReactions->execute([':commentId' => $commentId]);

            // Cascade delete child replies
            $delReplies = $pdo->prepare("DELETE FROM family_reel_comments WHERE parent_comment_no = :pid");
            $delReplies->execute([':pid' => $commentId]);

            // Delete the comment
            $delStmt = $pdo->prepare("DELETE FROM family_reel_comments WHERE id = :commentId");
            $delStmt->execute([':commentId' => $commentId]);

            return ['success' => true, 'code' => 200, 'message' => 'Comment deleted successfully.'];
        } catch (\Throwable $e) {
            error_log('[Reel::deleteComment] ' . $e->getMessage());
            return ['success' => false, 'code' => 500, 'message' => 'Internal server error.'];
        }
    }

    /**
     * Increment view counter
     */
    public static function incrementViews(int $reelId): void
    {
        try {
            $pdo = self::connect2();
            $stmt = $pdo->prepare("UPDATE family_reels SET views_count = views_count + 1 WHERE id = :id");
            $stmt->execute([':id' => $reelId]);
        } catch (\Throwable $e) {
            // Silently ignore view counter increments
        }
    }

    /**
     * Update a reel's thumbnail URL and detected aspect ratio (Owner-only, IDOR guarded).
     */
    public static function updateThumbnailAndAspect(int $reelId, string|int $userId, string $thumbnailUrl, string $aspectRatio = '9:16'): bool
    {
        try {
            $pdo = self::connect2();
            $allowedAspects = ['9:16', '16:9', '1:1', '4:5', 'cinema'];
            $safeAspect = in_array($aspectRatio, $allowedAspects, true) ? $aspectRatio : '9:16';

            $stmt = $pdo->prepare("UPDATE family_reels SET thumbnail_url = :thumb, aspect_ratio = :aspect WHERE id = :id AND user_id = :userId");
            $stmt->execute([
                ':thumb' => $thumbnailUrl,
                ':aspect' => $safeAspect,
                ':id' => $reelId,
                ':userId' => (string)$userId,
            ]);

            return $stmt->rowCount() > 0;
        } catch (\Throwable $e) {
            error_log("[Reel::updateThumbnailAndAspect] " . $e->getMessage());
            return false;
        }
    }


    /**
     * Delete a Reel (Author or Manager only)
     */
    public static function deleteReel(int $reelId, string|int $userId): bool
    {
        try {
            $pdo = self::connect2();

            // Fetch reel data first to locate files on disk and verify ownership
            $fetchStmt = $pdo->prepare("SELECT id, video_url, thumbnail_url FROM family_reels WHERE id = :id AND user_id = :userId LIMIT 1");
            $fetchStmt->execute([':id' => $reelId, ':userId' => (string)$userId]);
            $reel = $fetchStmt->fetch(PDO::FETCH_ASSOC);

            if (!is_array($reel)) {
                return false;
            }

            $basePath = defined('BASE_PATH') ? (string)BASE_PATH : (realpath(__DIR__ . '/../../') ?: '');
            if ($basePath !== '') {
                self::deleteMediaFiles((string)($reel['video_url'] ?? ''), (string)($reel['thumbnail_url'] ?? ''), $basePath);
            }

            // Delete child reactions, comment reactions, and comments
            $delReact = $pdo->prepare("DELETE FROM family_reel_reactions WHERE reel_id = :id");
            $delReact->execute([':id' => $reelId]);

            $delCommReact = $pdo->prepare("DELETE cr FROM family_reel_comment_reactions cr INNER JOIN family_reel_comments c ON cr.comment_id = c.id WHERE c.reel_id = :id");
            $delCommReact->execute([':id' => $reelId]);

            $delComm = $pdo->prepare("DELETE FROM family_reel_comments WHERE reel_id = :id");
            $delComm->execute([':id' => $reelId]);

            // Delete the reel
            $stmt = $pdo->prepare("DELETE FROM family_reels WHERE id = :id AND user_id = :userId");
            $stmt->execute([':id' => $reelId, ':userId' => (string)$userId]);

            return $stmt->rowCount() > 0;
        } catch (\Throwable $e) {
            error_log("[Reel::deleteReel] " . $e->getMessage());
            return false;
        }
    }

    /**
     * Purge expired reels from the database and delete associated physical video/thumbnail files.
     *
     * @param int|null $overrideDays Optional custom lifespan in days. If null, uses getExpirationDays().
     * @return int Number of purged reels.
     */
    public static function purgeExpiredReels(?int $overrideDays = null): int
    {
        $days = $overrideDays !== null ? max(0, $overrideDays) : self::getExpirationDays();
        if ($days <= 0) {
            return 0; // Expiration disabled (permanent retention)
        }

        try {
            $pdo = self::connect2();

            // Find all expired reels to clean up media files
            $findStmt = $pdo->prepare("SELECT id, video_url, thumbnail_url FROM family_reels WHERE created_at < DATE_SUB(NOW(), INTERVAL :days DAY)");
            $findStmt->bindValue(':days', $days, PDO::PARAM_INT);
            $findStmt->execute();
            $expiredReels = $findStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            if (empty($expiredReels)) {
                return 0;
            }

            $purgedCount = 0;
            $basePath = defined('BASE_PATH') ? (string)BASE_PATH : (realpath(__DIR__ . '/../../') ?: '');

            foreach ($expiredReels as $reel) {
                if (!is_array($reel)) {
                    continue;
                }
                $reelId = (int)$reel['id'];

                // Safely delete associated physical video and thumbnail files
                if ($basePath !== '') {
                    self::deleteMediaFiles((string)($reel['video_url'] ?? ''), (string)($reel['thumbnail_url'] ?? ''), $basePath);
                }

                // Delete reactions
                $delReact = $pdo->prepare("DELETE FROM family_reel_reactions WHERE reel_id = :id");
                $delReact->execute([':id' => $reelId]);

                $delCommReact = $pdo->prepare("DELETE cr FROM family_reel_comment_reactions cr INNER JOIN family_reel_comments c ON cr.comment_id = c.id WHERE c.reel_id = :id");
                $delCommReact->execute([':id' => $reelId]);

                // Delete comments
                $delComm = $pdo->prepare("DELETE FROM family_reel_comments WHERE reel_id = :id");
                $delComm->execute([':id' => $reelId]);

                // Delete reel record
                $delReel = $pdo->prepare("DELETE FROM family_reels WHERE id = :id");
                $delReel->execute([':id' => $reelId]);

                if ($delReel->rowCount() > 0) {
                    $purgedCount++;
                }
            }

            return $purgedCount;
        } catch (\Throwable $e) {
            error_log("[Reel::purgeExpiredReels] " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Safely delete physical video and thumbnail files on local storage.
     */
    private static function deleteMediaFiles(string $videoUrl, string $thumbnailUrl, string $basePath): void
    {
        $allowedPrefixes = [
            '/resources/videos/reels/',
            '/resources/images/reels/thumbs/',
            '/public/resources/videos/reels/',
            '/public/resources/images/reels/thumbs/'
        ];

        $canonicalBase = realpath($basePath);
        if ($canonicalBase === false) {
            return;
        }

        foreach ([$videoUrl, $thumbnailUrl] as $url) {
            if ($url === '') {
                continue;
            }

            // Only delete local relative paths, never external URLs
            $isLocal = false;
            foreach ($allowedPrefixes as $prefix) {
                if (str_starts_with($url, $prefix)) {
                    $isLocal = true;
                    break;
                }
            }

            if (!$isLocal) {
                continue;
            }

            // Clean path and prevent directory traversal
            $relPath = ltrim((string)(parse_url($url, PHP_URL_PATH) ?: $url), '/');
            $fullPath = rtrim($canonicalBase, '/') . '/' . $relPath;
            $realPath = realpath($fullPath);

            if ($realPath !== false && is_file($realPath)) {
                // Ensure real path is inside canonicalBase
                if (str_starts_with($realPath, $canonicalBase)) {
                    // nosemgrep: php.lang.security.unlink-use.unlink-use
                    @unlink($realPath);
                }
            }
        }
    }

    /**
     * Normalize legacy /public/ path prefixes for video and thumbnail URLs.
     *
     * @param array<string, mixed> $reel
     * @return array<string, mixed>
     */
    private static function normalizeMediaUrls(array $reel): array
    {
        if (isset($reel['video_url']) && is_string($reel['video_url'])) {
            $reel['video_url'] = str_replace('/public/resources/videos/reels/', '/resources/videos/reels/', $reel['video_url']);
        }
        if (isset($reel['thumbnail_url']) && is_string($reel['thumbnail_url'])) {
            $reel['thumbnail_url'] = str_replace('/public/resources/images/reels/thumbs/', '/resources/images/reels/thumbs/', $reel['thumbnail_url']);
        }
        if (isset($reel['audio_url']) && is_string($reel['audio_url'])) {
            $reel['audio_url'] = str_replace('/public/audio/reels/', '/audio/reels/', $reel['audio_url']);
        }
        // Self-heal audio_url if it was omitted but a curated library track was chosen
        if (empty($reel['audio_url']) && !empty($reel['music_title']) && $reel['music_title'] !== 'Original Family Audio' && $reel['music_title'] !== 'Original Audio') {
            foreach (self::getAudioLibrary() as $libTrack) {
                if (strcasecmp((string)$libTrack['title'], (string)$reel['music_title']) === 0 || str_contains(strtolower((string)$reel['music_title']), strtolower( explode(' ', (string)$libTrack['title'])[0] . ' ' . (explode(' ', (string)$libTrack['title'])[1] ?? '') ))) {
                    $reel['audio_url'] = $libTrack['url'];
                    break;
                }
            }
        }
        // Hydrate 60fps Weekly Fun Facts storyboard when video_url targets the canvas-player endpoint
        $videoUrl = (string)($reel['video_url'] ?? '');
        if (str_starts_with($videoUrl, '/api/weekly-reel/canvas-player') && empty($reel['weekly_storyboard'])) {
            $reel['weekly_storyboard'] = self::resolveWeeklyStoryboardForReel($reel);
        } elseif (str_starts_with($videoUrl, '/api/reels/time-warp-player') && empty($reel['weekly_storyboard'])) {
            $reel['weekly_storyboard'] = self::resolveTimeWarpStoryboardForReel($reel);
        }
        return $reel;
    }

    /**
     * Resolve the 60fps Time-Warp Comparison storyboard for a Then & Now Reel.
     *
     * @param array<string, mixed> $reel
     * @return array<string, mixed>
     */
    private static function resolveTimeWarpStoryboardForReel(array $reel): array
    {
        $videoUrl = (string)($reel['video_url'] ?? '');
        $queryStr = (string)(parse_url($videoUrl, PHP_URL_QUERY) ?? '');
        $q = [];
        parse_str($queryStr, $q);

        $postNo = isset($q['post_no']) ? (int)$q['post_no'] : 0;
        $beforeFile = isset($q['before']) && is_string($q['before']) ? basename($q['before']) : '';
        $afterFile = isset($q['after']) && is_string($q['after']) ? basename($q['after']) : '';
        $beforeLabel = isset($q['before_label']) && is_string($q['before_label']) ? trim($q['before_label']) : 'Then';
        $afterLabel = isset($q['after_label']) && is_string($q['after_label']) ? trim($q['after_label']) : 'Now';
        $mode = isset($q['mode']) && is_string($q['mode']) ? PostComparison::cleanMode($q['mode']) : 'classic';

        if ($postNo > 0) {
            try {
                $cmpMap = PostComparison::getForPosts([$postNo]);
                if (isset($cmpMap[$postNo])) {
                    $c = $cmpMap[$postNo];
                    $beforeFile = basename((string)($c['before_img'] ?? $beforeFile));
                    $afterFile = basename((string)($c['after_img'] ?? $afterFile));
                    $beforeLabel = trim((string)($c['before_label'] ?? $beforeLabel)) ?: 'Then';
                    $afterLabel = trim((string)($c['after_label'] ?? $afterLabel)) ?: 'Now';
                    $mode = PostComparison::cleanMode($c['comparison_mode'] ?? $mode);
                }
            } catch (\Throwable $e) {
                error_log('[Reel::resolveTimeWarpStoryboardForReel] ' . $e->getMessage());
            }
        }

        $yearsDelta = PostComparison::computeYearsDelta($beforeLabel, $afterLabel);
        $deltaBadge = $mode === 'echo'
            ? '🧬 Like Parent, Like Child'
            : ($yearsDelta !== null && $yearsDelta > 0
                ? ($yearsDelta === 1 ? '⏳ 1 Year Apart' : "⏳ {$yearsDelta} Years Apart")
                : '⏳ TIME-WARP COMPARISON');

        $beforeUrl = $beforeFile !== '' ? '/resources/images/post/' . rawurlencode($beforeFile) : '';
        $afterUrl = $afterFile !== '' ? '/resources/images/post/' . rawurlencode($afterFile) : '';
        $creatorName = trim(((string)($reel['firstName'] ?? 'Family')) . ' ' . ((string)($reel['lastName'] ?? '')));
        if ($creatorName === '') {
            $creatorName = 'Family Member';
        }
        $caption = trim((string)($reel['caption'] ?? "Then & Now Time-Warp ({$beforeLabel} → {$afterLabel})"));

        return [
            'title' => $caption,
            'is_time_warp' => true,
            'post_no' => $postNo,
            'duration_seconds' => 14,
            'audio_url' => (string)($reel['audio_url'] ?? '/audio/reels/library/acoustic_warmth.wav'),
            'music_title' => (string)($reel['music_title'] ?? 'Acoustic Warmth & Memories'),
            'aspect_ratio' => (string)($reel['aspect_ratio'] ?? '9:16'),
            'scenes' => [
                [
                    'type' => 'time_warp_comparison',
                    'duration' => 14,
                    'before_url' => $beforeUrl,
                    'after_url' => $afterUrl,
                    'before_label' => $beforeLabel !== '' ? $beforeLabel : 'Then',
                    'after_label' => $afterLabel !== '' ? $afterLabel : 'Now',
                    'delta_badge' => $deltaBadge,
                    'comparison_mode' => $mode,
                    'author' => $creatorName,
                    'caption' => $caption,
                    'accent' => '#f59e0b',
                ],
            ],
            'fun_facts' => [],
        ];
    }

    /**
     * Resolve or synthesise the 60fps Weekly Fun Facts storyboard for a canvas-player reel.
     *
     * @param array<string, mixed> $reel
     * @return array<string, mixed>
     */
    private static function resolveWeeklyStoryboardForReel(array $reel): array
    {
        $userId = (string)($reel['user_id'] ?? '');
        $famCode = (string)($reel['famCode'] ?? '');
        $videoUrl = (string)($reel['video_url'] ?? '');
        $caption = trim((string)($reel['caption'] ?? 'Our Family Fun Facts'));
        $thumbUrl = (string)($reel['thumbnail_url'] ?? '');
        $creatorName = trim(((string)($reel['firstName'] ?? 'Family')) . ' ' . ((string)($reel['lastName'] ?? '')));
        if ($creatorName === '') {
            $creatorName = 'Family Member';
        }

        try {
            $pdo = self::connect2();
            $stmt = $pdo->prepare(
                "SELECT storyboard_json, duration_seconds, audio_url, music_title, title
                 FROM weekly_activity_reels
                 WHERE (user_id = :uid AND video_url = :vurl)
                    OR (famCode = :fam AND video_url = :vurl2)
                    OR (user_id = :uid2 AND status = 'approved')
                    OR (famCode = :fam2 AND status = 'approved')
                 ORDER BY (user_id = :uid3 AND video_url = :vurl3) DESC,
                          (famCode = :fam3 AND video_url = :vurl4) DESC,
                          (user_id = :uid4) DESC,
                          id DESC
                 LIMIT 1"
            );
            $stmt->execute([
                ':uid' => $userId,
                ':vurl' => $videoUrl,
                ':fam' => $famCode,
                ':vurl2' => $videoUrl,
                ':uid2' => $userId,
                ':fam2' => $famCode,
                ':uid3' => $userId,
                ':vurl3' => $videoUrl,
                ':fam3' => $famCode,
                ':vurl4' => $videoUrl,
                ':uid4' => $userId,
            ]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($row) && !empty($row['storyboard_json']) && is_string($row['storyboard_json'])) {
                $decoded = json_decode($row['storyboard_json'], true);
                if (is_array($decoded) && !empty($decoded['scenes']) && is_array($decoded['scenes'])) {
                    return [
                        'title' => (string)($decoded['title'] ?? $row['title'] ?? $caption),
                        'duration_seconds' => (int)($decoded['duration_seconds'] ?? $row['duration_seconds'] ?? 30),
                        'audio_url' => str_replace('/public/audio/reels/', '/audio/reels/', (string)($decoded['audio_url'] ?? $row['audio_url'] ?? '')),
                        'music_title' => (string)($decoded['music_title'] ?? $row['music_title'] ?? 'Acoustic Warmth'),
                        'aspect_ratio' => (string)($decoded['approved_aspect_ratio'] ?? ($reel['aspect_ratio'] ?? '9:16')),
                        'scenes' => $decoded['scenes'],
                        'fun_facts' => is_array($decoded['fun_facts'] ?? null) ? $decoded['fun_facts'] : [],
                    ];
                }
            }
        } catch (\Throwable $e) {
            error_log('[Reel::resolveWeeklyStoryboardForReel] ' . $e->getMessage());
        }

        // Deterministic fallback storyboard if weekly_activity_reels record is absent
        $fallbackScenes = [
            [
                'type' => 'fun_fact_intro',
                'duration' => 5,
                'badge' => 'WEEKLY FAMILY FUN FACTS',
                'title' => $caption !== '' ? $caption : 'Our Family Week in Numbers',
                'stat_value' => 1,
                'caption' => 'Cherishing our favourite shared moments, milestones, and family memories.',
                'accent' => '#38bdf8',
            ],
            [
                'type' => 'fun_fact_leaderboard',
                'duration' => 6,
                'badge' => 'FUN FACT #1  •  TOP STORYTELLER',
                'title' => $creatorName . ' led the family circle!',
                'subtitle' => 'Keeping our family connected across generations.',
                'leaderboard' => [
                    ['name' => $creatorName, 'posts' => 1, 'likes' => 1],
                ],
                'accent' => '#0ea5e9',
            ],
        ];
        if ($thumbUrl !== '') {
            $fallbackScenes[] = [
                'type' => 'milestone',
                'duration' => 6,
                'author' => $creatorName,
                'title' => $caption !== '' ? $caption : 'Family Milestone Highlight',
                'caption' => 'Captured in our private family sanctuary.',
                'image_url' => $thumbUrl,
                'accent' => '#f59e0b',
            ];
        }
        $fallbackScenes[] = [
            'type' => 'outro',
            'duration' => 5,
            'badge' => 'FAMILY SANCTUARY REELS',
            'title' => 'One Family. Endless Love.',
            'subtitle' => 'Private heritage highlights curated for your family circle.',
            'accent' => '#10b981',
        ];

        return [
            'title' => $caption !== '' ? $caption : 'Weekly Family Fun Facts',
            'duration_seconds' => 22,
            'audio_url' => '/audio/reels/library/acoustic_warmth.wav',
            'music_title' => (string)($reel['music_title'] ?? 'Acoustic Warmth'),
            'aspect_ratio' => (string)($reel['aspect_ratio'] ?? '9:16'),
            'scenes' => $fallbackScenes,
            'fun_facts' => [],
        ];
    }

    /**
     * Curated starter collection of royalty-free, high-vibe family celebration audio tracks.
     *
     * @return array<int, array{id: string, title: string, genre: string, duration: string, url: string, description: string}>
     */
    public static function getAudioLibrary(): array
    {
        return [
            [
                'id' => 'birthday_fanfare',
                'title' => 'Birthday Fanfare & Joy',
                'genre' => 'Celebration',
                'duration' => '0:12',
                'url' => '/audio/reels/library/birthday_fanfare.wav',
                'description' => 'Festive arpeggios and celebratory energy for milestone birthdays',
            ],
            [
                'id' => 'acoustic_warmth',
                'title' => 'Acoustic Warmth & Memories',
                'genre' => 'Acoustic Folk',
                'duration' => '0:12',
                'url' => '/audio/reels/library/acoustic_warmth.wav',
                'description' => 'Gentle fingerpicked guitar for heartfelt family nostalgia',
            ],
            [
                'id' => 'gospel_faith',
                'title' => 'Gospel Faith & Praise',
                'genre' => 'Gospel',
                'duration' => '0:12',
                'url' => '/audio/reels/library/gospel_faith.wav',
                'description' => 'Uplifting church organ chords and choir warmth',
            ],
            [
                'id' => 'afrobeats_groove',
                'title' => 'Afrobeats Heritage Groove',
                'genre' => 'Afrobeats',
                'duration' => '0:12',
                'url' => '/audio/reels/library/afrobeats_groove.wav',
                'description' => 'Energetic syncopated percussion for lively family gatherings',
            ],
            [
                'id' => 'lofi_nostalgia',
                'title' => 'Lofi Nostalgia Chill',
                'genre' => 'Lofi / Chill',
                'duration' => '0:12',
                'url' => '/audio/reels/library/lofi_nostalgia.wav',
                'description' => 'Warm vintage electric piano chords with gentle vinyl tone',
            ],
            [
                'id' => 'wedding_reunion',
                'title' => 'Wedding & Grand Reunion',
                'genre' => 'Orchestral',
                'duration' => '0:12',
                'url' => '/audio/reels/library/wedding_reunion.wav',
                'description' => 'Triumphant orchestral bells and strings for major milestones',
            ],
        ];
    }

    /**
     * Fetch peer reels within the family tenant sharing the same audio/soundtrack title.
     * Enforces strict tenant isolation by famCode.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getReelsBySound(string $musicTitle, string $famCode, int $limit = 24): array
    {
        $cleanMusic = trim($musicTitle);
        $cleanFam = trim($famCode);
        if ($cleanMusic === '' || $cleanFam === '') {
            return [];
        }

        try {
            $pdo = self::connect2();
            $expiryDays = self::getExpirationDays();
            $expiryClause = $expiryDays > 0 ? " AND r.created_at >= DATE_SUB(NOW(), INTERVAL :expiryDays DAY)" : "";

            $sql = "SELECT r.id, r.user_id, r.famCode, r.caption, r.video_url, r.thumbnail_url,
                           r.aspect_ratio, r.category, r.music_title, r.audio_url, r.video_volume,
                           r.music_volume, r.audio_start_sec, r.views_count, r.created_at,
                           p.firstName, p.lastName, pp.img AS profilePics,
                           (SELECT COUNT(*) FROM family_reel_reactions frr WHERE frr.reel_id = r.id) AS likes_count,
                           (SELECT COUNT(*) FROM family_reel_comments frc WHERE frc.reel_id = r.id) AS comments_count
                    FROM family_reels AS r
                    LEFT JOIN personal AS p ON r.user_id = p.id
                    LEFT JOIN profilePics AS pp ON r.user_id = pp.id
                    WHERE r.famCode = :famCode
                      AND r.music_title = :musicTitle" . $expiryClause . "
                    ORDER BY r.created_at DESC
                    LIMIT :limit";

            $stmt = $pdo->prepare($sql);
            $stmt->bindValue(':famCode', $cleanFam, PDO::PARAM_STR);
            $stmt->bindValue(':musicTitle', $cleanMusic, PDO::PARAM_STR);
            if ($expiryDays > 0) {
                $stmt->bindValue(':expiryDays', $expiryDays, PDO::PARAM_INT);
            }
            $stmt->bindValue(':limit', max(1, min(60, $limit)), PDO::PARAM_INT);
            $stmt->execute();

            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $rows = self::filterReelsForViewer($pdo, $rows);
            /** @var array<int, array<string, mixed>> $rows */
            return array_map([self::class, 'normalizeMediaUrls'], $rows);
        } catch (\Throwable $e) {
            error_log("[Reel::getReelsBySound] " . $e->getMessage());
            return [];
        }
    }
}
