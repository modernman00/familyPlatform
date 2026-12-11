<?php
declare(strict_types=1);

namespace App\repository;

use App\dto\PostDto;
use App\model\PollData;
use App\model\ReactionData;
use PDO;
use PDOException;
use Src\Db;

/**
 * FeedRepository
 *
 * Single source of truth repository for all post and feed queries.
 * Unifies feed generation across Profile, Home, and API endpoints,
 * ensuring immutable PostDto contracts and consistent engagement hydration.
 */
class FeedRepository
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Db::connect2();
    }

    /**
     * Retrieve paginated feed posts as typed PostDto instances.
     *
     * @param string $userId
     * @param array<string> $famCodes
     * @param int $limit
     * @param int $offset
     * @param string $filter 'all'|'tagged'
     * @return array<PostDto>
     */
    public function getFeedPosts(string $userId, array $famCodes, int $limit = 50, int $offset = 0, string $filter = ''): array
    {
        $rows = $this->fetchFeedRows($userId, $famCodes, $limit, $offset, $filter);
        if (empty($rows)) {
            return [];
        }

        $this->hydrateEngagement($rows, $userId);

        return array_map(
            fn(array $row) => PostDto::fromDatabaseRow($row, $userId),
            $rows
        );
    }

    /**
     * Encode an opaque keyset pagination cursor from (date_created, post_no).
     */
    public static function encodeCursor(string $dateCreated, int $postNo): string
    {
        $json = json_encode(['d' => $dateCreated, 'p' => $postNo]) ?: '';
        return rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }

    /**
     * Decode an opaque keyset pagination cursor. Returns null on invalid input.
     *
     * @return array{date_created: string, post_no: int}|null
     */
    public static function decodeCursor(?string $cursor): ?array
    {
        if ($cursor === null || $cursor === '') {
            return null;
        }
        $padded = strtr($cursor, '-_', '+/');
        $mod = strlen($padded) % 4;
        if ($mod !== 0) {
            $padded .= str_repeat('=', 4 - $mod);
        }
        $raw = base64_decode($padded, true);
        if ($raw === false || $raw === '') {
            return null;
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || empty($data['d']) || !is_string($data['d']) || empty($data['p'])) {
            return null;
        }
        $postNo = (int)$data['p'];
        if ($postNo <= 0) {
            return null;
        }
        return [
            'date_created' => $data['d'],
            'post_no' => $postNo,
        ];
    }

    /**
     * Retrieve a paginated feed slice using limit+1 lookahead (eliminates COUNT(*))
     * and optional keyset cursor pagination.
     *
     * @param string $userId
     * @param array<string> $famCodes
     * @param int $limit
     * @param int $offset
     * @param string $filter
     * @param string|null $cursor
     * @return array{posts: array<array<string, mixed>>, has_more: bool, next_cursor: string|null}
     */
    public function getFeedPostsPage(
        string $userId,
        array $famCodes,
        int $limit = 15,
        int $offset = 0,
        string $filter = '',
        ?string $cursor = null,
        ?string $personId = null,
        bool $allowNetworkPreviewFetch = false
    ): array {
        $safeLimit = max(1, min(50, $limit));
        $decodedCursor = self::decodeCursor($cursor);
        $effectiveOffset = $decodedCursor !== null ? 0 : max(0, $offset);

        $isFirstUnfilteredPage = ($effectiveOffset === 0 && $decodedCursor === null && $filter === '' && ($personId === null || $personId === ''));
        $fetchCount = $isFirstUnfilteredPage ? max($safeLimit + 1, 80) : ($safeLimit + 1);

        $candidates = $this->fetchFeedRows($userId, $famCodes, $fetchCount, $effectiveOffset, $filter, $decodedCursor, $personId);
        $hasMore = count($candidates) > $safeLimit;
        $chronologicalPage = $hasMore ? array_slice($candidates, 0, $safeLimit) : $candidates;

        if (empty($chronologicalPage)) {
            return [
                'posts' => [],
                'has_more' => false,
                'next_cursor' => null,
            ];
        }

        $nextCursor = null;
        if ($hasMore) {
            $lastRow = $chronologicalPage[count($chronologicalPage) - 1];
            $lastDate = (string)($lastRow['date_created'] ?? '');
            $lastPostNo = (int)($lastRow['post_no'] ?? 0);
            if ($lastDate !== '' && $lastPostNo > 0) {
                $nextCursor = self::encodeCursor($lastDate, $lastPostNo);
            }
        }

        $rows = $isFirstUnfilteredPage
            ? self::diversifyFirstPage($candidates, 3, $safeLimit)
            : $chronologicalPage;

        $this->hydrateEngagement($rows, $userId, $allowNetworkPreviewFetch);
        $posts = array_map(
            fn(array $row) => PostDto::fromDatabaseRow($row, $userId)->toArray(),
            $rows
        );

        return [
            'posts' => $posts,
            'has_more' => $hasMore,
            'next_cursor' => $nextCursor,
        ];
    }

    /**
     * Deterministic author-diversity pass for the first feed page.
     * Caps consecutive posts by the same author at $maxConsecutive while
     * interleaving other authors from the recent candidate pool and preserving
     * newest-first order within each author.
     *
     * @param array<int, array<string, mixed>> $candidates
     * @return array<int, array<string, mixed>>
     */
    public static function diversifyFirstPage(array $candidates, int $maxConsecutive = 3, int $targetLimit = 15): array
    {
        if (count($candidates) <= $maxConsecutive || $maxConsecutive < 1) {
            return array_slice($candidates, 0, $targetLimit);
        }

        $remaining = array_values($candidates);
        $result = [];
        $lastAuthor = null;
        $runLength = 0;

        while (count($result) < $targetLimit && !empty($remaining)) {
            $pickedIdx = null;
            foreach ($remaining as $idx => $row) {
                $authorId = (string)($row['id'] ?? '');
                if ($authorId !== '' && $authorId === $lastAuthor && $runLength >= $maxConsecutive) {
                    continue;
                }
                $pickedIdx = $idx;
                break;
            }

            if ($pickedIdx === null) {
                $pickedIdx = 0;
            }

            $picked = $remaining[$pickedIdx];
            array_splice($remaining, $pickedIdx, 1);
            $result[] = $picked;

            $pickedAuthor = (string)($picked['id'] ?? '');
            if ($pickedAuthor !== '' && $pickedAuthor === $lastAuthor) {
                $runLength++;
            } else {
                $lastAuthor = $pickedAuthor;
                $runLength = 1;
            }
        }

        return $result;
    }

    /**
     * Retrieve paginated feed posts as backwards-compatible arrays.
     *
     * @param string $userId
     * @param array<string> $famCodes
     * @param int $limit
     * @param int $offset
     * @param string $filter 'all'|'tagged'
     * @return array<array<string, mixed>>
     */
    public function getFeedPostsAsArray(string $userId, array $famCodes, int $limit = 50, int $offset = 0, string $filter = ''): array
    {
        $dtos = $this->getFeedPosts($userId, $famCodes, $limit, $offset, $filter);
        return array_map(fn(PostDto $dto) => $dto->toArray(), $dtos);
    }

    /**
     * Pre-fetch approved/accepted connected kin IDs for $userId once per query
     * to avoid correlated range scans on requestMgt for every row in post.
     *
     * @return list<string>
     */
    private function getApprovedConnectedKinIds(string $userId): array
    {
        if ($userId === '') {
            return [];
        }

        try {
            $stmt = $this->db->prepare(
                "SELECT CASE WHEN requester_id = ? THEN approver_id ELSE requester_id END AS kin_id
                 FROM requestMgt
                 WHERE (requester_id = ? OR approver_id = ?)
                   AND LOWER(status) IN ('approved', 'accepted')"
            );
            $stmt->execute([$userId, $userId, $userId]);
            $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
            return array_values(array_unique(array_filter(array_map('strval', $ids), static fn(string $v): bool => $v !== '')));
        } catch (PDOException $e) {
            return [];
        }
    }

    /**
     * Count total visible posts matching user and family codes.
     *
     * @param string $userId
     * @param array<string> $famCodes
     * @param string $filter
     * @return int
     */
    public function countFeedPosts(string $userId, array $famCodes, string $filter = '', ?string $personId = null): int
    {
        try {
            $cleanedCodes = array_values(array_filter(array_map('strval', $famCodes), fn($c) => $c !== ''));
            $hasFamCodes = !empty($cleanedCodes);
            $inQuery = $hasFamCodes ? implode(',', array_fill(0, count($cleanedCodes), '?')) : "''";

            $targetCheck = $hasFamCodes
                ? "EXISTS (SELECT 1 FROM post_family_targets pft WHERE pft.post_no = post.post_no AND pft.family_code IN ($inQuery))"
                : "1 = 0";

            $legacyCodeCheck = $hasFamCodes
                ? "post.postFamCode IN ($inQuery)"
                : "1 = 0";

            $kinIds = $this->getApprovedConnectedKinIds($userId);
            $approvedConn = !empty($kinIds)
                ? sprintf("post.id IN (%s)", implode(',', array_fill(0, count($kinIds), '?')))
                : "1 = 0";

            $query = "SELECT COUNT(*) as total
                FROM post
                WHERE (
                    post.id = ?
                    OR EXISTS (SELECT 1 FROM post_tags pt WHERE pt.post_no = post.post_no AND pt.user_id = ?)
                    OR post.id = ?
                    OR {$targetCheck}
                    OR (
                        NOT EXISTS (SELECT 1 FROM post_family_targets pft_none WHERE pft_none.post_no = post.post_no)
                        AND {$legacyCodeCheck}
                    )
                    OR (
                        {$approvedConn}
                        AND (
                            NOT EXISTS (SELECT 1 FROM post_family_targets pft_none2 WHERE pft_none2.post_no = post.post_no)
                            OR COALESCE(post.target_scope, 'all') = 'all'
                        )
                    )
                )
                AND post.post_status = 'published'
                AND post.date_deleted IS NULL";

            $params = [
                $userId,
                $userId,
                \App\services\FamilyPlatformAccountService::getAccountId()
            ];
            if ($hasFamCodes) {
                $params = array_merge($params, $cleanedCodes, $cleanedCodes);
            }
            if (!empty($kinIds)) {
                $params = array_merge($params, $kinIds);
            }

            if ($filter === 'tagged') {
                $query .= " AND EXISTS (SELECT 1 FROM post_tags pt_filter WHERE pt_filter.post_no = post.post_no AND pt_filter.user_id = ?)";
                $params[] = $userId;
            } elseif ($filter === 'events') {
                $query .= " AND (post.postMessage LIKE '%#event%' OR post.postMessage LIKE '%#birthday%' OR post.postMessage LIKE '%#anniversary%' OR post.postMessage LIKE '%#reunion%' OR post.postMessage LIKE '%#celebration%' OR post.postMessage LIKE '%#party%' OR post.postMessage LIKE '%Family Event%')";
            }

            if ($personId !== null && $personId !== '') {
                $query .= " AND (post.id = ? OR EXISTS (SELECT 1 FROM post_tags pt_person WHERE pt_person.post_no = post.post_no AND pt_person.user_id = ?))";
                $params[] = $personId;
                $params[] = $personId;
            }

            $restrictorIds = \App\services\MemberRestrictionService::getRestrictorIdsForViewer($this->db, $userId, 'posts');
            if (!empty($restrictorIds)) {
                $restrictClause = \App\services\MemberRestrictionService::buildNotInClause('post.id', $restrictorIds);
                $query .= $restrictClause['sql'];
                $params = array_merge($params, $restrictClause['params']);
            }

            $stmt = $this->db->prepare($query);
            foreach ($params as $key => $val) {
                $stmt->bindValue($key + 1, $val, PDO::PARAM_STR);
            }

            $stmt->execute();
            return (int)$stmt->fetchColumn();
        } catch (PDOException $e) {
            \showError($e);
            throw $e;
        }
    }

    /**
     * Fetch a single post by post number with engagement state.
     *
     * @param int $postNo
     * @param string|null $currentUserId
     * @return PostDto|null
     */
    public function getPostByNo(int $postNo, ?string $currentUserId = null): ?PostDto
    {
        try {
            $query = "SELECT post.*,
                    (SELECT pp.img FROM profilePics pp WHERE pp.id = post.id ORDER BY pp.no DESC LIMIT 1) AS img,
                    NULLIF(TRIM(CONCAT(COALESCE(p_author.firstName, ''), ' ', COALESCE(p_author.lastName, ''))), '') AS personalFullName
                FROM post
                LEFT JOIN personal p_author ON post.id = p_author.id
                WHERE post.post_no = ?
                AND post.date_deleted IS NULL
                LIMIT 1";

            $stmt = $this->db->prepare($query);
            $stmt->bindValue(1, $postNo, PDO::PARAM_INT);
            $stmt->execute();

            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return null;
            }

            $rows = [$row];
            if ($currentUserId !== null) {
                $audienceSvc = new \App\services\FamilyPostAudienceService($this->db);
                if (!$audienceSvc->canUserAccessPost($postNo, $currentUserId)) {
                    return null;
                }
                $this->hydrateEngagement($rows, $currentUserId);
            }

            return PostDto::fromDatabaseRow($rows[0], $currentUserId);
        } catch (PDOException $e) {
            \showError($e);
            throw $e;
        }
    }

    /**
     * Fetch anniversary / flashback memories from exactly one year ago.
     *
     * @param string $userId
     * @param array<string> $famCodes
     * @return array<PostDto>
     */
    public function getMemories(string $userId, array $famCodes): array
    {
        try {
            $cleanedCodes = array_values(array_filter(array_map('strval', $famCodes), fn($c) => $c !== ''));
            $hasFamCodes = !empty($cleanedCodes);
            $inQuery = $hasFamCodes ? implode(',', array_fill(0, count($cleanedCodes), '?')) : "''";

            $targetCheck = $hasFamCodes
                ? "EXISTS (SELECT 1 FROM post_family_targets pft WHERE pft.post_no = post.post_no AND pft.family_code IN ($inQuery))"
                : "1 = 0";

            $legacyCodeCheck = $hasFamCodes
                ? "post.postFamCode IN ($inQuery)"
                : "1 = 0";

            $kinIds = $this->getApprovedConnectedKinIds($userId);
            $approvedConn = !empty($kinIds)
                ? sprintf("post.id IN (%s)", implode(',', array_fill(0, count($kinIds), '?')))
                : "1 = 0";

            $query = "SELECT post.*,
                    (SELECT pp.img FROM profilePics pp WHERE pp.id = post.id ORDER BY pp.no DESC LIMIT 1) AS img,
                    NULLIF(TRIM(CONCAT(COALESCE(p_author.firstName, ''), ' ', COALESCE(p_author.lastName, ''))), '') AS personalFullName
                FROM post
                LEFT JOIN personal p_author ON post.id = p_author.id
                WHERE (
                    post.id = ?
                    OR post.id = ?
                    OR {$targetCheck}
                    OR (
                        NOT EXISTS (SELECT 1 FROM post_family_targets pft_none WHERE pft_none.post_no = post.post_no)
                        AND {$legacyCodeCheck}
                    )
                    OR (
                        {$approvedConn}
                        AND (
                            NOT EXISTS (SELECT 1 FROM post_family_targets pft_none2 WHERE pft_none2.post_no = post.post_no)
                            OR COALESCE(post.target_scope, 'all') = 'all'
                        )
                    )
                ) 
                AND post.post_status = 'published'
                AND post.date_created >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR)
                AND post.date_created < DATE_ADD(DATE_SUB(CURDATE(), INTERVAL 1 YEAR), INTERVAL 1 DAY)";

            $params = [
                $userId,
                \App\services\FamilyPlatformAccountService::getAccountId()
            ];
            if ($hasFamCodes) {
                $params = array_merge($params, $cleanedCodes, $cleanedCodes);
            }
            if (!empty($kinIds)) {
                $params = array_merge($params, $kinIds);
            }

            $memRestrictors = \App\services\MemberRestrictionService::getRestrictorIdsForViewer($this->db, $userId, 'posts');
            if (!empty($memRestrictors)) {
                $memClause = \App\services\MemberRestrictionService::buildNotInClause('post.id', $memRestrictors);
                $query .= $memClause['sql'];
                $params = array_merge($params, $memClause['params']);
            }

            $query .= " ORDER BY post.date_created DESC";

            $stmt = $this->db->prepare($query);
            foreach ($params as $key => $val) {
                $stmt->bindValue($key + 1, $val, PDO::PARAM_STR);
            }

            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (empty($rows)) {
                return [];
            }

            $this->hydrateEngagement($rows, $userId);

            return array_map(
                fn(array $row) => PostDto::fromDatabaseRow($row, $userId),
                $rows
            );
        } catch (PDOException $e) {
            \showError($e);
            throw $e;
        }
    }

    /**
     * Internal raw row query builder.
     *
     * @param string $userId
     * @param array<string> $famCodes
     * @param int $limit
     * @param int $offset
     * @param string $filter
     * @param array{date_created: string, post_no: int}|null $cursor
     * @return array<array<string, mixed>>
     */
    private function fetchFeedRows(string $userId, array $famCodes, int $limit, int $offset, string $filter = '', ?array $cursor = null, ?string $personId = null): array
    {
        try {
            $cleanedCodes = array_values(array_filter(array_map('strval', $famCodes), fn($c) => $c !== ''));
            $hasFamCodes = !empty($cleanedCodes);
            $inQuery = $hasFamCodes ? implode(',', array_fill(0, count($cleanedCodes), '?')) : "''";

            $targetCheck = $hasFamCodes
                ? "EXISTS (SELECT 1 FROM post_family_targets pft WHERE pft.post_no = post.post_no AND pft.family_code IN ($inQuery))"
                : "1 = 0";

            $legacyCodeCheck = $hasFamCodes
                ? "post.postFamCode IN ($inQuery)"
                : "1 = 0";

            $kinIds = $this->getApprovedConnectedKinIds($userId);
            $approvedConn = !empty($kinIds)
                ? sprintf("post.id IN (%s)", implode(',', array_fill(0, count($kinIds), '?')))
                : "1 = 0";

            $query = "SELECT post.*,
                    (SELECT pp.img FROM profilePics pp WHERE pp.id = post.id ORDER BY pp.no DESC LIMIT 1) AS img,
                    NULLIF(TRIM(CONCAT(COALESCE(p_author.firstName, ''), ' ', COALESCE(p_author.lastName, ''))), '') AS personalFullName
                FROM post
                LEFT JOIN personal p_author ON post.id = p_author.id
                WHERE (
                    post.id = ?
                    OR EXISTS (SELECT 1 FROM post_tags pt WHERE pt.post_no = post.post_no AND pt.user_id = ?)
                    OR post.id = ?
                    OR {$targetCheck}
                    OR (
                        NOT EXISTS (SELECT 1 FROM post_family_targets pft_none WHERE pft_none.post_no = post.post_no)
                        AND {$legacyCodeCheck}
                    )
                    OR (
                        {$approvedConn}
                        AND (
                            NOT EXISTS (SELECT 1 FROM post_family_targets pft_none2 WHERE pft_none2.post_no = post.post_no)
                            OR COALESCE(post.target_scope, 'all') = 'all'
                        )
                    )
                )
                AND post.post_status = 'published'
                AND post.date_deleted IS NULL";

            $params = [
                $userId,
                $userId,
                \App\services\FamilyPlatformAccountService::getAccountId()
            ];
            if ($hasFamCodes) {
                $params = array_merge($params, $cleanedCodes, $cleanedCodes);
            }
            if (!empty($kinIds)) {
                $params = array_merge($params, $kinIds);
            }

            if ($filter === 'tagged') {
                $query .= " AND EXISTS (SELECT 1 FROM post_tags pt_filter WHERE pt_filter.post_no = post.post_no AND pt_filter.user_id = ?)";
                $params[] = $userId;
            } elseif ($filter === 'events') {
                $query .= " AND (post.postMessage LIKE '%#event%' OR post.postMessage LIKE '%#birthday%' OR post.postMessage LIKE '%#anniversary%' OR post.postMessage LIKE '%#reunion%' OR post.postMessage LIKE '%#celebration%' OR post.postMessage LIKE '%#party%' OR post.postMessage LIKE '%Family Event%')";
            }

            if ($personId !== null && $personId !== '') {
                $query .= " AND (post.id = ? OR EXISTS (SELECT 1 FROM post_tags pt_person WHERE pt_person.post_no = post.post_no AND pt_person.user_id = ?))";
                $params[] = $personId;
                $params[] = $personId;
            }

            $feedRestrictors = \App\services\MemberRestrictionService::getRestrictorIdsForViewer($this->db, $userId, 'posts');
            if (!empty($feedRestrictors)) {
                $feedClause = \App\services\MemberRestrictionService::buildNotInClause('post.id', $feedRestrictors);
                $query .= $feedClause['sql'];
                $params = array_merge($params, $feedClause['params']);
            }

            if ($cursor !== null) {
                $query .= " AND (post.date_created < ? OR (post.date_created = ? AND post.post_no < ?))";
                $params[] = $cursor['date_created'];
                $params[] = $cursor['date_created'];
                $params[] = $cursor['post_no'];
            }

            $query .= " ORDER BY post.date_created DESC, post.post_no DESC LIMIT ?";
            $params[] = $limit;
            if ($cursor === null && $offset > 0) {
                $query .= " OFFSET ?";
                $params[] = $offset;
            }

            $stmt = $this->db->prepare($query);
            foreach ($params as $key => $val) {
                if (is_int($val)) {
                    $stmt->bindValue($key + 1, $val, PDO::PARAM_INT);
                } else {
                    $stmt->bindValue($key + 1, $val, PDO::PARAM_STR);
                }
            }

            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            \showError($e);
            throw $e;
        }
    }

    /**
     * Batch hydrate polls, reactions, and user-specific reactions onto raw rows.
     *
     * @param array<array<string, mixed>> &$rows
     * @param string $userId
     */
    private function hydrateEngagement(array &$rows, string $userId, bool $allowNetworkPreviewFetch = true): void
    {
        if (empty($rows)) {
            return;
        }

        $postIds = array_map(fn($r) => (int)($r['post_no'] ?? 0), $rows);
        $postIds = array_values(array_filter($postIds, fn($id) => $id > 0));

        if (empty($postIds)) {
            return;
        }

        // Mask unshared family codes so Connected Kin never see another family's code
        if ($userId !== '') {
            $viewerCodes = \App\controller\BaseController::getUserFamilyCodes($userId);
            $viewerCodeSet = array_fill_keys($viewerCodes, true);
            $postTargetCodes = [];
            try {
                $targetPlaceholders = implode(',', array_fill(0, count($postIds), '?'));
                $targetSql = sprintf(
                    'SELECT post_no, family_code FROM post_family_targets WHERE post_no IN (%s)',
                    $targetPlaceholders
                );
                $targetStmt = $this->db->prepare($targetSql);
                $targetStmt->execute($postIds);
                while ($tRow = $targetStmt->fetch(PDO::FETCH_ASSOC)) {
                    $tPostNo = (int)($tRow['post_no'] ?? 0);
                    $tCode = \App\controller\BaseController::normaliseFamilyCode((string)($tRow['family_code'] ?? ''));
                    if ($tPostNo > 0 && $tCode !== '') {
                        $postTargetCodes[$tPostNo][] = $tCode;
                    }
                }
            } catch (\Throwable $targetEx) {
                $postTargetCodes = [];
            }

            foreach ($rows as &$maskRow) {
                if ((string)($maskRow['id'] ?? '') === $userId) {
                    continue;
                }
                $rawPostCode = \App\controller\BaseController::normaliseFamilyCode((string)($maskRow['postFamCode'] ?? ($maskRow['famCode'] ?? '')));
                if ($rawPostCode !== '' && isset($viewerCodeSet[$rawPostCode])) {
                    continue;
                }
                $pNoMask = (int)($maskRow['post_no'] ?? 0);
                $matchedShared = '';
                foreach ($postTargetCodes[$pNoMask] ?? [] as $candCode) {
                    if (isset($viewerCodeSet[$candCode])) {
                        $matchedShared = $candCode;
                        break;
                    }
                }
                $maskRow['postFamCode'] = $matchedShared;
                if (isset($maskRow['famCode'])) {
                    $maskRow['famCode'] = $matchedShared;
                }
            }
            unset($maskRow);
        }

        $polls = PollData::getPollsForPosts($postIds, $userId);
        try {
            $comparisons = \App\model\PostComparison::getForPosts($postIds);
        } catch (\Throwable $cmpEx) {
            $comparisons = [];
            \error_log('[FeedRepository::hydrateEngagement comparisons] ' . $cmpEx->getMessage());
        }
        $reactions = ReactionData::getReactionsForPosts($postIds);
        $userReactions = ReactionData::getUserReactionsForPosts($userId, $postIds);

        // Batch hydrate post tags
        $postTagsByPostNo = [];
        try {
            $tagPlaceholders = implode(',', array_fill(0, count($postIds), '?'));
            $tagSql = sprintf(
                "SELECT pt.post_no, pt.user_id, pt.tagged_by, p.firstName, p.lastName,
                    (SELECT pp.img FROM profilePics pp WHERE pp.id = pt.user_id ORDER BY pp.no DESC LIMIT 1) AS img
                FROM post_tags pt 
                JOIN personal p ON pt.user_id = p.id 
                WHERE pt.post_no IN (%s)
                ORDER BY pt.id ASC",
                $tagPlaceholders
            );
            $tagStmt = $this->db->prepare($tagSql);
            $tagStmt->execute($postIds);
            $tagRows = $tagStmt->fetchAll(PDO::FETCH_ASSOC);

            // Collect all unique tagged user IDs for batch kinship resolution
            $taggedUserIds = array_values(array_unique(array_filter(array_map('strval', array_column($tagRows, 'user_id')))));
            $kinshipMap = $this->batchResolveKinship($userId, $taggedUserIds);
            $honorificsEnabled = \App\services\KinshipHonorificService::isEnabledForViewer($userId, $this->db);

            foreach ($tagRows as $tRow) {
                $pNo = (int)$tRow['post_no'];
                $uId = (string)$tRow['user_id'];
                $img = $tRow['img'] ?? null;
                $profImg = '/resources/images/profile/avatarM.png';
                if (!empty($img)) {
                    $profImg = (str_starts_with((string)$img, '/') || str_starts_with((string)$img, 'http'))
                        ? (string)$img
                        : "/resources/images/profile/{$img}";
                }
                $rawFull = trim(($tRow['firstName'] ?? '') . ' ' . ($tRow['lastName'] ?? ''));
                $formattedParts = \App\services\NameFormatterService::formatFirstAndLast(
                    (string)($tRow['firstName'] ?? ''),
                    (string)($tRow['lastName'] ?? '')
                );
                $cleanFull = $formattedParts['full_name'] !== 'Relative' ? $formattedParts['full_name'] : $rawFull;
                $kinLabel = $kinshipMap[$uId] ?? 'Family Member';
                $honorific = $honorificsEnabled
                    ? \App\services\KinshipHonorificService::mapRelationToHonorific($kinLabel, $userId, $uId)
                    : null;

                $postTagsByPostNo[$pNo][] = [
                    'user_id' => $uId,
                    'fullName' => $cleanFull,
                    'firstName' => (string)($tRow['firstName'] ?? ''),
                    'lastName' => (string)($tRow['lastName'] ?? ''),
                    'profileImg' => $profImg,
                    'tagged_by' => (string)$tRow['tagged_by'],
                    'kinship' => $kinLabel,
                    'honorific' => $honorific,
                    'displayFullName' => \App\services\KinshipHonorificService::formatDisplayName($cleanFull, $honorific),
                ];
            }
        } catch (\Throwable $tagEx) {
            \error_log('[FeedRepository::hydrateEngagement tags] ' . $tagEx->getMessage());
        }

        // Batch hydrate voice capsules & active Living Motion profile avatars
        $authorIds = array_values(array_unique(array_filter(array_map('strval', array_column($rows, 'id')))));
        $nodeVoiceMap = [];
        $livingAvatarsMap = !empty($authorIds)
            ? \App\services\LivingMotionVideoService::getLivingAvatarsForUsers($this->db, $authorIds)
            : [];
        if (!empty($authorIds)) {
            try {
                $voicePlaceholders = implode(',', array_fill(0, count($authorIds), '?'));
                $vSql = sprintf(
                    "SELECT user_id, voice_capsule_url 
                     FROM family_nodes 
                     WHERE user_id IN (%s) 
                       AND voice_capsule_url IS NOT NULL 
                       AND voice_capsule_url != ''",
                    $voicePlaceholders
                );
                $vStmt = $this->db->prepare($vSql);
                $vStmt->execute($authorIds);
                while ($vRow = $vStmt->fetch(PDO::FETCH_ASSOC)) {
                    $nodeVoiceMap[(string)$vRow['user_id']] = (string)$vRow['voice_capsule_url'];
                }
            } catch (\Throwable $ve) {
                \error_log('[FeedRepository::hydrateEngagement voice] ' . $ve->getMessage());
            }
        }

        // Batch hydrate Two Truths & a Lie games
        $twoTruthsGames = [];
        try {
            $twoTruthsGames = \App\services\TwoTruthsGameService::getGamesForPosts($postIds, $userId);
        } catch (\Throwable $ttEx) {
            \error_log('[FeedRepository::hydrateEngagement twoTruths] ' . $ttEx->getMessage());
        }

        // Batch hydrate approved Weekly Fun Facts 60fps presentations
        $weeklyReelsByPostNo = [];
        try {
            $wrPlaceholders = implode(',', array_fill(0, count($postIds), '?'));
            $wrSql = sprintf(
                'SELECT id, post_no, title, duration_seconds, audio_url, music_title, storyboard_json
                 FROM weekly_activity_reels
                 WHERE post_no IN (%s)
                   AND status = "approved"',
                $wrPlaceholders
            );
            $wrStmt = $this->db->prepare($wrSql);
            $wrStmt->execute($postIds);
            while ($wrRow = $wrStmt->fetch(PDO::FETCH_ASSOC)) {
                $wrPostNo = (int)($wrRow['post_no'] ?? 0);
                if ($wrPostNo <= 0) {
                    continue;
                }
                $sb = !empty($wrRow['storyboard_json']) && is_string($wrRow['storyboard_json'])
                    ? (json_decode($wrRow['storyboard_json'], true) ?: [])
                    : [];
                $weeklyReelsByPostNo[$wrPostNo] = [
                    'id' => (int)$wrRow['id'],
                    'title' => (string)($wrRow['title'] ?? 'Weekly Family Fun Facts'),
                    'duration_seconds' => (int)($wrRow['duration_seconds'] ?? 30),
                    'audio_url' => (string)($wrRow['audio_url'] ?? ''),
                    'music_title' => (string)($wrRow['music_title'] ?? ''),
                    'aspect_ratio' => (string)($sb['approved_aspect_ratio'] ?? ($sb['default_aspect_ratio'] ?? '16:9')),
                    'scenes' => is_array($sb['scenes'] ?? null) ? $sb['scenes'] : [],
                    'fun_facts' => is_array($sb['fun_facts'] ?? null) ? $sb['fun_facts'] : [],
                ];
            }
        } catch (\Throwable $wrEx) {
            \error_log('[FeedRepository::hydrateEngagement weeklyReels] ' . $wrEx->getMessage());
        }

        // Batch prefetch any uncached external URLs across the feed page in parallel
        // (Skipped on fast paginated feed slices where FeedShell hydrates cold URLs asynchronously via /api/link-preview)
        if ($allowNetworkPreviewFetch) {
            $batchExternalUrls = [];
            foreach ($rows as $rItem) {
                $rMsg = (string)($rItem['postMessage'] ?? ($rItem['content'] ?? ''));
                if (\App\services\LinkPreviewService::containsPotentialUrl($rMsg)) {
                    foreach (\App\services\LinkPreviewService::extractAllPreviewableUrls($rMsg, 6) as $extU) {
                        $batchExternalUrls[] = \App\services\LinkPreviewService::recoverTruncatedPartyPlatformUrl($extU, $rMsg);
                    }
                }
            }
            if (!empty($batchExternalUrls)) {
                \App\services\LinkPreviewService::prefetchUncachedUrlsParallel($batchExternalUrls);
            }
        }

        foreach ($rows as &$post) {
            $pNo = (int)($post['post_no'] ?? 0);
            $post['poll'] = $polls[$pNo] ?? null;
            $post['comparison'] = $comparisons[$pNo] ?? null;
            $post['two_truths'] = $twoTruthsGames[$pNo] ?? null;
            $post['weekly_reel'] = $weeklyReelsByPostNo[$pNo] ?? null;
            $post['post_tags'] = $postTagsByPostNo[$pNo] ?? [];

            // Fallback to author's family tree voice capsule + Living Motion profile video if active
            $postAuthorId = (string)($post['id'] ?? '');
            if (empty($post['voice_capsule_url']) && isset($nodeVoiceMap[$postAuthorId])) {
                $post['voice_capsule_url'] = $nodeVoiceMap[$postAuthorId];
            }
            if (isset($livingAvatarsMap[$postAuthorId]['video_url'])) {
                $post['living_avatar_url'] = $livingAvatarsMap[$postAuthorId]['video_url'];
            }

            $post['reactions'] = array_values(array_filter($reactions, function ($r) use ($pNo) {
                return (int)($r['post_no'] ?? 0) === $pNo;
            }));

            $post['user_reaction'] = null;
            foreach ($userReactions as $ur) {
                if ((int)($ur['post_no'] ?? 0) === $pNo) {
                    $post['user_reaction'] = (string)($ur['reaction_type'] ?? '');
                    break;
                }
            }

            // Hydrate OpenGraph link preview (from fast cache; live network unfurl only when $allowNetworkPreviewFetch is true)
            $msg = (string)($post['postMessage'] ?? ($post['content'] ?? ''));
            $hasExternalUrl = \App\services\LinkPreviewService::containsPotentialUrl($msg);
            $post['link_preview'] = $hasExternalUrl ? \App\services\LinkPreviewService::getPreviewForPostText($msg, $allowNetworkPreviewFetch) : null;

            // Promote linked photos (Google Photos, iCloud, direct image links) to native post images (Multi-Image Support)
            $hasLocalImg = false;
            $existingExternalImages = [];
            $existingExternalVideos = [];
            for ($i = 0; $i < 6; $i++) {
                $imgVal = (string)($post['post_img' . $i] ?? '');
                if (!empty($imgVal)) {
                    if (!str_starts_with($imgVal, 'http://') && !str_starts_with($imgVal, 'https://')) {
                        $hasLocalImg = true;
                    } else {
                        if (\App\classes\VideoParser::isVideoUrl($imgVal)) {
                            $existingExternalVideos[] = $imgVal;
                        } elseif (\App\classes\VideoParser::isNonImageShareUrl($imgVal)) {
                            if (empty($post['link_preview'])) {
                                $post['link_preview'] = \App\services\LinkPreviewService::fetchPreview($imgVal, $allowNetworkPreviewFetch);
                            }
                        } else {
                            $existingExternalImages[] = $imgVal;
                        }
                    }
                }
            }

            $alreadyHasExtractedMedia = !empty($existingExternalImages) || !empty($existingExternalVideos);
            if (!$hasLocalImg && !$alreadyHasExtractedMedia && $hasExternalUrl) {
                $extractedAssets = \App\services\LinkPreviewService::extractPhotoAssetsFromText($msg, 6, $allowNetworkPreviewFetch);
                $finalImages = !empty($extractedAssets['images']) ? $extractedAssets['images'] : $existingExternalImages;
                $finalVideos = !empty($extractedAssets['videos']) ? $extractedAssets['videos'] : $existingExternalVideos;

                if (!empty($finalImages)) {
                    $post['images'] = $finalImages;
                    foreach ($finalImages as $slotIdx => $imgUrl) {
                        $post['post_img' . $slotIdx] = $imgUrl;
                    }
                }

                if (!empty($finalVideos)) {
                    $hook = \App\dto\PostDto::deriveHookFromMessage($msg ?? ($post['postMessage'] ?? ''));
                    $formattedVideos = [];
                    foreach ($finalVideos as $vUrl) {
                        $desc = \App\classes\VideoParser::formatVideoDescriptor((string)$vUrl, $hook, $msg);
                        if ($desc['type'] === 'direct' && preg_match('#^https://(?:[a-zA-Z0-9_-]+\.)?(?:googleusercontent\.com|googlevideo\.com)/#i', $desc['originalUrl'])) {
                            $desc['embedUrl'] = \App\services\LinkPreviewService::getProxiedVideoUrl($desc['originalUrl']);
                        }
                        $desc['hookText'] = $hook;
                        $desc['aspectMode'] = 'reel';
                        $formattedVideos[] = $desc;
                    }
                    $post['videos'] = $formattedVideos;
                    $post['video'] = $formattedVideos[0];
                }

                if (!empty($finalImages) || !empty($finalVideos)) {
                    if (!empty($post['link_preview']['is_google_photo']) || !empty($post['link_preview']['is_photo_link'])) {
                        $post['link_preview'] = null;
                    }
                } elseif ($post['link_preview'] === null && ($extractedAssets['preview'] ?? null) !== null) {
                    $post['link_preview'] = $extractedAssets['preview'];
                }

                if (!empty($extractedAssets['cleaned_message'])) {
                    $post['displayMessage'] = $extractedAssets['cleaned_message'];
                } elseif (!empty($finalImages) || !empty($finalVideos)) {
                    $post['displayMessage'] = \App\services\LinkPreviewService::cleanPhotoLinkFromMessage(
                        $msg,
                        array_merge($finalImages, $finalVideos)
                    );
                }
            } elseif (!$hasLocalImg && $alreadyHasExtractedMedia) {
                if (!empty($existingExternalImages)) {
                    $post['images'] = $existingExternalImages;
                }
                $allVideoUrls = $existingExternalVideos;
                if ($hasExternalUrl) {
                    foreach (\App\classes\VideoParser::extractAllVideosFromText($msg, 6) as $parsedVid) {
                        if (!in_array($parsedVid['originalUrl'], $allVideoUrls, true) && count($allVideoUrls) < 6) {
                            $allVideoUrls[] = $parsedVid['originalUrl'];
                        }
                    }
                }
                if (!empty($allVideoUrls) && empty($post['videos'])) {
                    $hook = \App\dto\PostDto::deriveHookFromMessage($msg ?? ($post['postMessage'] ?? ''));
                    $formattedVideos = [];
                    foreach ($allVideoUrls as $vUrl) {
                        $desc = \App\classes\VideoParser::formatVideoDescriptor((string)$vUrl, $hook, $msg);
                        if ($desc['type'] === 'direct' && preg_match('#^https://(?:[a-zA-Z0-9_-]+\.)?(?:googleusercontent\.com|googlevideo\.com)/#i', $desc['originalUrl'])) {
                            $desc['embedUrl'] = \App\services\LinkPreviewService::getProxiedVideoUrl($desc['originalUrl']);
                        }
                        $desc['hookText'] = $hook;
                        $desc['aspectMode'] = 'reel';
                        $formattedVideos[] = $desc;
                    }
                    $post['videos'] = $formattedVideos;
                    $post['video'] = $formattedVideos[0];
                }
            } elseif ((!empty($existingExternalVideos) || $hasExternalUrl) && empty($post['videos'])) {
                $allVideoUrls = $existingExternalVideos;
                if ($hasExternalUrl) {
                    foreach (\App\classes\VideoParser::extractAllVideosFromText($msg, 6) as $parsedVid) {
                        if (!in_array($parsedVid['originalUrl'], $allVideoUrls, true) && count($allVideoUrls) < 6) {
                            $allVideoUrls[] = $parsedVid['originalUrl'];
                        }
                    }
                }
                if (!empty($allVideoUrls)) {
                    $hook = \App\dto\PostDto::deriveHookFromMessage($msg ?? ($post['postMessage'] ?? ''));
                    $formattedVideos = [];
                    foreach ($allVideoUrls as $vUrl) {
                        $desc = \App\classes\VideoParser::formatVideoDescriptor((string)$vUrl, $hook, $msg);
                        if ($desc['type'] === 'direct' && preg_match('#^https://(?:[a-zA-Z0-9_-]+\.)?(?:googleusercontent\.com|googlevideo\.com)/#i', $desc['originalUrl'])) {
                            $desc['embedUrl'] = \App\services\LinkPreviewService::getProxiedVideoUrl($desc['originalUrl']);
                        }
                        $desc['hookText'] = $hook;
                        $desc['aspectMode'] = 'reel';
                        $formattedVideos[] = $desc;
                    }
                    $post['videos'] = $formattedVideos;
                    $post['video'] = $formattedVideos[0];
                }
            }

            // Merge persisted media_meta (focal_x, focal_y, aspect_ratio, duration_sec, hls_url) into hydrated video descriptors
            $parsedMediaMeta = \App\classes\VideoParser::normaliseMediaMeta($post['media_meta'] ?? null);
            if ($parsedMediaMeta !== null) {
                $post['media_meta'] = $parsedMediaMeta;
                if (!empty($post['videos']) && is_array($post['videos'])) {
                    $post['videos'] = array_map(
                        static fn($v) => is_array($v) ? \App\classes\VideoParser::mergeMediaMetaIntoDescriptor($v, $parsedMediaMeta) : $v,
                        $post['videos']
                    );
                    $post['video'] = $post['videos'][0] ?? ($post['video'] ?? null);
                } elseif (!empty($post['video']) && is_array($post['video'])) {
                    $post['video'] = \App\classes\VideoParser::mergeMediaMetaIntoDescriptor($post['video'], $parsedMediaMeta);
                }
            }
        }
        unset($post);
    }

    /**
     * Efficiently batch-resolves kinship labels between viewer and tagged relatives.
     *
     * @param string $currentUserId
     * @param array<string> $targetUserIds
     * @return array<string, string> Map of userId => kinship title
     */
    public function batchResolveKinship(string $currentUserId, array $targetUserIds): array
    {
        if (empty($targetUserIds) || $currentUserId === '') {
            return [];
        }

        $results = [];
        $unresolved = [];

        foreach ($targetUserIds as $tid) {
            $tidStr = (string)$tid;
            if ($tidStr === $currentUserId) {
                $results[$tidStr] = 'You';
            } else {
                $unresolved[] = $tidStr;
            }
        }

        if (empty($unresolved)) {
            return $results;
        }

        try {
            // 1. Primary Authoritative Resolution: DAG BFS Traversal via KinshipCalculatorService
            // Matches the exact genealogical calculation used by the interactive Family Tree.
            $egoNodesStmt = $this->db->prepare(
                "SELECT id, family_code, generation_level FROM family_nodes WHERE user_id = ? AND COALESCE(is_erased, 0) = 0 ORDER BY id ASC"
            );
            $egoNodesStmt->execute([$currentUserId]);
            $egoNodes = $egoNodesStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            // Defensive Ego fallback: if user_id was not yet linked on family_nodes, match by viewer's famCode + name
            if (empty($egoNodes)) {
                $vStmt = $this->db->prepare("SELECT firstName, lastName, famCode FROM personal WHERE id = ? LIMIT 1");
                $vStmt->execute([$currentUserId]);
                $vRow = $vStmt->fetch(PDO::FETCH_ASSOC);
                $vFirst = trim((string)($vRow['firstName'] ?? ''));
                $vLast = trim((string)($vRow['lastName'] ?? ''));
                $vFam = strtoupper(ltrim(trim((string)($vRow['famCode'] ?? '')), '#'));
                if ($vFirst !== '' && $vFam !== '') {
                    $fbStmt = $this->db->prepare(
                        "SELECT id, family_code, generation_level FROM family_nodes
                         WHERE UPPER(TRIM(REPLACE(family_code, '#', ''))) = ?
                           AND LOWER(TRIM(first_name)) = LOWER(?)
                           AND (? = '' OR LOWER(TRIM(COALESCE(last_name, ''))) = LOWER(?))
                           AND COALESCE(is_erased, 0) = 0
                         ORDER BY id ASC LIMIT 1"
                    );
                    $fbStmt->execute([$vFam, $vFirst, $vLast, $vLast]);
                    $egoNodes = $fbStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
                }
            }

            // Fetch personal names of target users for secondary name-matching if a tree node is unlinked
            $inTarget = implode(',', array_fill(0, count($unresolved), '?'));
            $personalSql = sprintf(
                "SELECT id, firstName, lastName, gender FROM personal WHERE id IN (%s)",
                $inTarget
            );
            $personalStmt = $this->db->prepare($personalSql);
            $personalStmt->execute($unresolved);
            $targetPersonalMap = [];
            while ($pRow = $personalStmt->fetch(PDO::FETCH_ASSOC)) {
                $pId = (string)($pRow['id'] ?? '');
                if ($pId !== '') {
                    $targetPersonalMap[$pId] = [
                        'first' => strtolower(trim((string)($pRow['firstName'] ?? ''))),
                        'last'  => strtolower(trim((string)($pRow['lastName'] ?? ''))),
                        'gender' => strtolower(trim((string)($pRow['gender'] ?? ''))),
                    ];
                }
            }

            $visitedFamCodes = [];
            foreach ($egoNodes as $egoRow) {
                $egoNodeId = (int)($egoRow['id'] ?? 0);
                $famCode = trim((string)($egoRow['family_code'] ?? ''));
                if ($egoNodeId <= 0 || $famCode === '' || isset($visitedFamCodes[$famCode])) {
                    continue;
                }
                $visitedFamCodes[$famCode] = true;

                $nodesStmt = $this->db->prepare(
                    "SELECT id, user_id, first_name, last_name, gender, generation_level, is_deceased, is_placeholder
                     FROM family_nodes
                     WHERE family_code = ? AND COALESCE(is_erased, 0) = 0
                     ORDER BY generation_level ASC, id ASC"
                );
                $nodesStmt->execute([$famCode]);
                $rawNodes = $nodesStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
                if (empty($rawNodes)) {
                    continue;
                }

                $unionsStmt = $this->db->prepare(
                    "SELECT id, partner_1_id, partner_2_id, union_type, is_current FROM family_unions WHERE family_code = ?"
                );
                $unionsStmt->execute([$famCode]);
                $rawUnions = $unionsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

                $childrenStmt = $this->db->prepare(
                    "SELECT fnc.union_id, fnc.child_id, fnc.relationship_type
                     FROM family_node_children fnc
                     INNER JOIN family_unions fu ON fu.id = fnc.union_id
                     WHERE fu.family_code = ?"
                );
                $childrenStmt->execute([$famCode]);
                $rawChildren = $childrenStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

                $decorated = \App\services\KinshipCalculatorService::calculateEgoKinship([
                    'nodes'    => $rawNodes,
                    'unions'   => $rawUnions,
                    'children' => $rawChildren,
                ], $egoNodeId);

                // Pass A: Direct user_id match on the calculated family graph
                foreach ($decorated as $dNode) {
                    $dUid = trim((string)($dNode['user_id'] ?? ''));
                    if ($dUid === '' || !in_array($dUid, $unresolved, true)) {
                        continue;
                    }
                    $rel = trim((string)($dNode['ego_relation'] ?? ''));
                    if ($rel !== '' && !in_array($rel, ['Relative', 'Extended Relative', 'You (Primary Member)'], true)) {
                        $results[$dUid] = $rel;
                    }
                }

                // Pass B: Name match within the same family graph for nodes whose user_id is not yet linked
                foreach ($unresolved as $uId) {
                    if (isset($results[$uId]) || !isset($targetPersonalMap[$uId])) {
                        continue;
                    }
                    $tFirst = $targetPersonalMap[$uId]['first'];
                    $tLast  = $targetPersonalMap[$uId]['last'];
                    if ($tFirst === '') {
                        continue;
                    }
                    foreach ($decorated as $dNode) {
                        $nFirst = strtolower(trim((string)($dNode['first_name'] ?? '')));
                        $nLast  = strtolower(trim((string)($dNode['last_name'] ?? '')));
                        if ($nFirst === $tFirst && ($tLast === '' || $nLast === '' || $nLast === $tLast)) {
                            $rel = trim((string)($dNode['ego_relation'] ?? ''));
                            if ($rel !== '' && !in_array($rel, ['Relative', 'Extended Relative', 'You (Primary Member)'], true)) {
                                $results[$uId] = $rel;
                                break;
                            }
                        }
                    }
                }
            }

            // 2. Secondary Fallback: Check legacy tables for any remaining unresolved targets
            $stillUnresolved = array_values(array_filter($unresolved, fn($id) => !isset($results[$id])));
            if (!empty($stillUnresolved)) {
                $inSib = implode(',', array_fill(0, count($stillUnresolved), '?'));
                $sibSql = sprintf(
                    "SELECT sibling_linked FROM sibling WHERE id = ? AND sibling_linked IN (%s)",
                    $inSib
                );
                $sibStmt = $this->db->prepare($sibSql);
                $sibStmt->execute(array_merge([$currentUserId], $stillUnresolved));
                while ($row = $sibStmt->fetch(PDO::FETCH_ASSOC)) {
                    $linkedId = (string)($row['sibling_linked'] ?? '');
                    if ($linkedId !== '') {
                        $g = $targetPersonalMap[$linkedId]['gender'] ?? '';
                        $results[$linkedId] = $g === 'male' ? 'Brother' : ($g === 'female' ? 'Sister' : 'Sibling');
                    }
                }

                $childSql = sprintf(
                    "SELECT children_linked FROM children WHERE id = ? AND children_linked IN (%s)",
                    $inSib
                );
                $childStmt = $this->db->prepare($childSql);
                $childStmt->execute(array_merge([$currentUserId], $stillUnresolved));
                while ($row = $childStmt->fetch(PDO::FETCH_ASSOC)) {
                    $linkedId = (string)($row['children_linked'] ?? '');
                    if ($linkedId !== '' && !isset($results[$linkedId])) {
                        $g = $targetPersonalMap[$linkedId]['gender'] ?? '';
                        $results[$linkedId] = $g === 'male' ? 'Son' : ($g === 'female' ? 'Daughter' : 'Child');
                    }
                }

                $parentSql = sprintf(
                    "SELECT id FROM children WHERE id IN (%s) AND children_linked = ?",
                    $inSib
                );
                $parentStmt = $this->db->prepare($parentSql);
                $parentStmt->execute(array_merge($stillUnresolved, [$currentUserId]));
                while ($row = $parentStmt->fetch(PDO::FETCH_ASSOC)) {
                    $parentId = (string)($row['id'] ?? '');
                    if ($parentId !== '' && !isset($results[$parentId])) {
                        $g = $targetPersonalMap[$parentId]['gender'] ?? '';
                        $results[$parentId] = $g === 'male' ? 'Father' : ($g === 'female' ? 'Mother' : 'Parent');
                    }
                }
            }

            // 3. Tertiary Fallback: Same-family generation_level delta (Note: -1 is parent/older, +1 is child/younger)
            $stillUnresolved = array_values(array_filter($unresolved, fn($id) => !isset($results[$id])));
            if (!empty($stillUnresolved) && !empty($egoNodes)) {
                $viewerFamCode = trim((string)($egoNodes[0]['family_code'] ?? ''));
                $viewerGenInt  = (int)($egoNodes[0]['generation_level'] ?? 0);
                if ($viewerFamCode !== '') {
                    $inNode = implode(',', array_fill(0, count($stillUnresolved), '?'));
                    $targetNodeSql = sprintf(
                        "SELECT user_id, generation_level, gender FROM family_nodes WHERE family_code = ? AND user_id IN (%s) AND COALESCE(is_erased, 0) = 0",
                        $inNode
                    );
                    $targetNodeStmt = $this->db->prepare($targetNodeSql);
                    $targetNodeStmt->execute(array_merge([$viewerFamCode], $stillUnresolved));
                    while ($tNode = $targetNodeStmt->fetch(PDO::FETCH_ASSOC)) {
                        $tUid = (string)($tNode['user_id'] ?? '');
                        $tGen = (int)($tNode['generation_level'] ?? 0);
                        $gender = strtolower((string)($tNode['gender'] ?? ''));
                        // In family_nodes: lower generation_level = older generation (-1 = Parent, 0 = Ego, +1 = Child/Nephew)
                        $diff = $tGen - $viewerGenInt;

                        if ($diff === -1) {
                            $results[$tUid] = $gender === 'female' ? 'Aunt' : ($gender === 'male' ? 'Uncle' : 'Elder Kin');
                        } elseif ($diff <= -2) {
                            $results[$tUid] = $gender === 'female' ? 'Grandmother' : ($gender === 'male' ? 'Grandfather' : 'Grandparent');
                        } elseif ($diff === 1) {
                            $results[$tUid] = $gender === 'female' ? 'Niece' : ($gender === 'male' ? 'Nephew' : 'Niece/Nephew');
                        } elseif ($diff >= 2) {
                            $results[$tUid] = $gender === 'female' ? 'Granddaughter' : ($gender === 'male' ? 'Grandson' : 'Grandchild');
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            \error_log('[FeedRepository::batchResolveKinship] ' . $e->getMessage());
        }

        // Fill remaining with 'Family Member'
        foreach ($targetUserIds as $tid) {
            $tidStr = (string)$tid;
            if (!isset($results[$tidStr])) {
                $results[$tidStr] = 'Family Member';
            }
        }

        return $results;
    }
}
