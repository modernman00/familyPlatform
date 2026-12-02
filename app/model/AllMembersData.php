<?php

declare(strict_types=1);

namespace App\model;

use Exception;
use PDOException;
use PDO;

use Src\{
    InnerJoin,
    Select
};

class AllMembersData extends InnerJoin
{
    private const string ERR_MSG = "Member Data Error";

    // public function getAllMembers(): array
    // {
    //     $table = ['personal', 'otherFamily', 'profilePics', 'contact', 'requestMgt'];
    //     $firstTable = array_shift($table);
    //     $memberData = parent::joinAll2(firstTable: $firstTable, para: 'id', table: $table, orderBy: 'date_created');

    //     if (!$memberData) {

    //         throw new Exception(self::ERR_MSG, 400);
    //     }
    //     return $memberData;
    // }

    public function getAllMembers(int|string $id): array
    {
        try {
            $viewerId = (string)$id;
            $viewerCodes = $this->resolveViewerFamilyCodes($viewerId);
            $extraParams = [];
            $caseSharesFam = $this->buildMemberSharesFamilyClause('am_case', $viewerCodes, $extraParams);
            $whereSharesFam = $this->buildMemberSharesFamilyClause('am_where', $viewerCodes, $extraParams);

            $query = sprintf(
                "SELECT DISTINCT p.id, p.firstName, p.lastName, p.famCode, p.created_at, 
                       ofm.father_name AS fatherName, ofm.mother_name AS motherName, ofm.spouse_name AS spouseName, 
                       pp.img, c.email, c.country, c.mobile, 
                       CASE 
                           WHEN %s THEN 'family'
                           WHEN rm.requester_id = :id5 AND rm.approver_id = p.id AND LOWER(rm.status) IN ('approved', 'accepted') THEN 'approved_you'
                           WHEN rm.approver_id = :id6 AND rm.requester_id = p.id AND LOWER(rm.status) IN ('approved', 'accepted') THEN 'you_approved'
                           ELSE 'other'
                       END AS relationType,
                       rm.requester_id, rm.approver_id, rm.status, rm.requesterCode,
                       rm.relationship_category, rm.relationship_role, rm.relationship_note
                FROM personal AS p
                   LEFT JOIN otherFamily AS ofm ON p.id = ofm.id
                   LEFT JOIN profilePics AS pp ON p.id = pp.id
                   LEFT JOIN contact AS c ON p.id = c.id
                   LEFT JOIN requestMgt AS rm ON ((p.id = rm.approver_id AND rm.requester_id = :id2) 
                                               OR (p.id = rm.requester_id AND rm.approver_id = :id3))
                WHERE p.id != :id4 
                  AND p.deleted_at IS NULL
                  AND (%s OR LOWER(rm.status) IN ('approved', 'accepted'))",
                $caseSharesFam,
                $whereSharesFam
            );

            $result = self::connect2()->prepare($query);
            $execParams = array_merge([
                ':id2' => $viewerId,
                ':id3' => $viewerId,
                ':id4' => $viewerId,
                ':id5' => $viewerId,
                ':id6' => $viewerId,
            ], $extraParams);
            $result->execute($execParams);

            $rows = $result->fetchAll(PDO::FETCH_ASSOC);
            return $this->maskUnsharedFamilyCodes($this->uniqueById($rows), $viewerId);
        } catch (PDOException $e) {
            showError($e);
            return [];
        }
    }



    // this code picks all the famcode and those who accepted the request. 

    public static function getUnpublishedPostByFamCode($famCode, $id): array
    {
        try {
            $query = "SELECT post.*, rm.requester_id, rm.approver_id,  rm.status, rm.requesterCode
              FROM post
              LEFT JOIN (
                      SELECT requester_id, approver_id, status, requesterCode
                      FROM requestMgt
                      WHERE requester_id IS NOT NULL AND requester_id = :id
                  ) AS rm ON post.id = rm.approver_id
            WHERE ((post.postFamCode = :famCode || post.id = rm.approver_id) AND post.post_status = 'new')
            ORDER BY post.date_created DESC";
            $result = parent::connect2()->prepare($query);
            $result->execute(['famCode' => $famCode, 'id' => $id]);

            return $result->fetchAll();
        } catch (PDOException $e) {
            showError($e);
            return [];
        }
    }

    /**
     * Gets visible posts for multiple family codes, implementing the Unified Feed.
     * Delegated to FeedRepository (Single Source of Truth).
     */
    public static function getVisiblePosts(string $id, array $famCodes, int $limit, int $offset): array
    {
        return (new \App\repository\FeedRepository())->getFeedPostsAsArray($id, $famCodes, $limit, $offset);
    }

    /**
     * Gets posts from exactly one year ago today.
     * Delegated to FeedRepository (Single Source of Truth).
     */
    public static function getMemories(string $id, array $famCodes): array
    {
        $dtos = (new \App\repository\FeedRepository())->getMemories($id, $famCodes);
        return array_map(fn($d) => $d->toArray(), $dtos);
    }

    /**
     * Counts visible posts for multiple family codes.
     * Delegated to FeedRepository (Single Source of Truth).
     */
    public static function countVisiblePosts(string $id, array $famCodes): int
    {
        return (new \App\repository\FeedRepository())->countFeedPosts($id, $famCodes);
    }

    /**
     * Retrieves a list of all members' emails and details associated with a given family code.
     *
     * This function executes a database query to fetch email addresses, family codes, 
     * first names, last names, and IDs of members whose family code matches the provided 
     * parameter. If an error occurs during the database operation, it logs the error and 
     * returns an empty array.
     *
     * @param string $famCode The family code used to filter members.
     * @param array|null|string $id
     *
     * @return array An array containing the email, family code, first name, last name, and ID of each member.
     */
    public static function AllMembersEmailByFamCode($famCode, array|string|null $id = null, ?string $restrictionScope = null): array
    {
        try {
            $query = "SELECT DISTINCT a.email, COALESCE(NULLIF(p.famCode, ''), uf.family_code, fn.family_code, '') as famCode, COALESCE(NULLIF(p.firstName, ''), fn.first_name, '') as firstName, COALESCE(NULLIF(p.lastName, ''), fn.last_name, '') as lastName, a.id 
                      FROM account a
                      LEFT JOIN personal p ON a.id = p.id
                      LEFT JOIN user_families uf ON (a.id = uf.user_id AND uf.family_code = :famCode1 AND uf.status = 'approved')
                      LEFT JOIN family_nodes fn ON ((fn.user_id = a.id OR (fn.email = a.email AND fn.email != '')) AND fn.family_code = :famCode3 AND fn.is_erased = 0)
                      WHERE (p.famCode = :famCode2 OR uf.family_code IS NOT NULL OR fn.family_code IS NOT NULL)";
            
            $params = ['famCode1' => $famCode, 'famCode2' => $famCode, 'famCode3' => $famCode];

            if ($id !== null) {
                if (is_array($id) && !empty($id)) {
                    $idKeys = [];
                    foreach (array_values($id) as $i => $val) {
                        $key = "excl_id_$i";
                        $idKeys[] = ":$key";
                        $params[$key] = $val;
                    }
                    $query .= " AND a.id NOT IN (" . implode(', ', $idKeys) . ")";
                } elseif (is_scalar($id)) {
                    $query .= " AND a.id != :id";
                    $params['id'] = $id;
                }
            }

            $conn = parent::connect2();
            $result = $conn->prepare($query);
            $result->execute($params);
            $rows = $result->fetchAll();
            if ($restrictionScope !== null && is_scalar($id) && (string)$id !== '') {
                $rows = \App\services\MemberRestrictionService::filterRecipientRows($conn, (string)$id, $rows, $restrictionScope);
            }
            return $rows;
        } catch (PDOException $e) {
            showError($e);
            return [];
        }
    }

    /**
     * Retrieve email, famCode, firstName, lastName, and id for all approved Connected Kin
     * of $authorId in requestMgt, respecting MemberRestrictionService.
     *
     * @param string $authorId
     * @param string|null $restrictionScope
     * @return array<int, array<string, mixed>>
     */
    public static function ConnectedKinEmailByUserId(string $authorId, ?string $restrictionScope = 'posts'): array
    {
        $authorId = trim($authorId);
        if ($authorId === '') {
            return [];
        }
        try {
            $conn = parent::connect2();
            $query = "SELECT DISTINCT a.email, COALESCE(p.famCode, '') AS famCode, COALESCE(p.firstName, '') AS firstName, COALESCE(p.lastName, '') AS lastName, a.id
                      FROM requestMgt rm
                      INNER JOIN account a ON a.id = (CASE WHEN rm.requester_id = :uid1 THEN rm.approver_id ELSE rm.requester_id END)
                      LEFT JOIN personal p ON a.id = p.id
                      WHERE (rm.requester_id = :uid2 OR rm.approver_id = :uid3)
                        AND LOWER(rm.status) IN ('approved', 'accepted')
                        AND a.id != :uid4";
            $stmt = $conn->prepare($query);
            $stmt->execute([
                'uid1' => $authorId,
                'uid2' => $authorId,
                'uid3' => $authorId,
                'uid4' => $authorId,
            ]);
            $rows = $stmt->fetchAll();
            if ($restrictionScope !== null) {
                $rows = \App\services\MemberRestrictionService::filterRecipientRows($conn, $authorId, $rows, $restrictionScope);
            }
            return $rows;
        } catch (PDOException $e) {
            error_log('[AllMembersData::ConnectedKinEmailByUserId] ' . $e->getMessage());
            return [];
        }
    }

    public static function getAllMembersCodeAndEmail(): array
    {
        try {
            $query = "SELECT a.email, p.famCode AS famCode, a.id 
                      FROM account a
                      INNER JOIN personal p ON a.id = p.id";
            $statement = parent::connect2()->query($query);
            if ($statement === false) {
                return [];
            }
            return $statement->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            showError($e);
            return [];
        }
    }


    public function getAllMembersNoPics(): array
    {
        $table = ['personal', "contact", "profilePics", 'otherFamily'];
        $memberData = parent::joinAll2(para: 'id', table: $table, orderBy: 'date_created');

        if (!$memberData) {

            throw new Exception(self::ERR_MSG, 400);
        }


        return $memberData;
    }

    /**
     * Determines whether the given user/email/session holds Super Admin privileges.
     * Super Admins can see all members platform-wide irrespective of individual privacy preferences.
     *
     * @param string $userId
     * @param string $email
     * @return bool
     */
    public static function isSuperAdmin(string $userId = '', string $email = ''): bool
    {
        // 1. Live session check
        if (session_status() === PHP_SESSION_ACTIVE) {
            $sessEmail = strtolower(trim((string) ($_SESSION['auth']['email'] ?? $_SESSION['email'] ?? '')));
            $sessType = (string) ($_SESSION['auth']['type'] ?? $_SESSION['type'] ?? $_SESSION['role'] ?? '');
            if ($sessEmail === 'waleolaogunrac@gmail.com' || in_array($sessType, ['super_admin', 'superadmin'], true)) {
                return true;
            }
        }

        // 2. Direct email check
        $cleanEmail = strtolower(trim($email));
        if ($cleanEmail === 'waleolaogunrac@gmail.com') {
            return true;
        }

        // 3. Authoritative database lookup by ID or email
        $cleanId = trim($userId);
        if ($cleanId !== '' || $cleanEmail !== '') {
            try {
                $pdo = self::connect2();
                if ($cleanId !== '') {
                    $stmt = $pdo->prepare('SELECT type, email FROM account WHERE id = ? LIMIT 1');
                    $stmt->execute([$cleanId]);
                } else {
                    $stmt = $pdo->prepare('SELECT type, email FROM account WHERE LOWER(email) = ? LIMIT 1');
                    $stmt->execute([$cleanEmail]);
                }
                $row = $stmt->fetch(\PDO::FETCH_ASSOC);
                if (is_array($row)) {
                    $dbType = (string) ($row['type'] ?? '');
                    $dbEmail = strtolower(trim((string) ($row['email'] ?? '')));
                    if ($dbEmail === 'waleolaogunrac@gmail.com' || in_array($dbType, ['super_admin', 'superadmin'], true)) {
                        return true;
                    }
                }
            } catch (\Throwable) {
                // Defensive fallback
            }
        }

        return false;
    }

    /**
     * Retrieve all members outside the caller's family (directory members),
     * respecting the privacy opt-out invariant (show_my_profile != 'off')
     * unless the requester is a Super Admin.
     *
     * @param string $userId
     * @param string $famCode
     * @param int $limit
     * @param int $offset
     * @return array<int, array<string, mixed>>
     */
    public function getAllUsersData(string $userId, string $famCode, int $limit = 200, int $offset = 0): array
    {
        try {
            $isSuperAdmin = self::isSuperAdmin($userId) ? 1 : 0;
            $viewerCodes = $this->resolveViewerFamilyCodes($userId, $famCode);
            $famParams = [];
            $sharesFamClause = $this->buildMemberSharesFamilyClause('dir_fam', $viewerCodes, $famParams);

            $sql = sprintf(
                "
            SELECT DISTINCT 
                p.id,
                p.firstName,
                p.lastName,
                p.famCode,
                p.created_at,
                ofm.father_name AS fatherName,
                ofm.mother_name AS motherName,
                ofm.spouse_name AS spouseName,
                pp.img,
                COALESCE(c.email, acc.email, '') AS email,
                COALESCE(c.country, '') AS country,
                COALESCE(c.mobile, '') AS mobile,
                CASE 
                    WHEN rm.requester_id = :req_case_approved_you
                         AND rm.approver_id = p.id
                         AND LOWER(rm.status) IN ('approved', 'accepted')
                         THEN 'approved_you'
                    WHEN rm.approver_id = :req_case_you_approved
                         AND rm.requester_id = p.id
                         AND LOWER(rm.status) IN ('approved', 'accepted')
                         THEN 'you_approved'
                    ELSE 'other'
                END AS relationType,
                rm.requester_id,
                rm.approver_id,
                rm.status,
                rm.requesterCode,
                rm.relationship_category,
                rm.relationship_role,
                rm.relationship_note
            FROM personal AS p
            LEFT JOIN account AS acc ON p.id = acc.id
            LEFT JOIN otherFamily AS ofm ON p.id = ofm.id
            LEFT JOIN profilePics AS pp   ON p.id = pp.id
            LEFT JOIN contact AS c        ON p.id = c.id
            LEFT JOIN requestMgt AS rm
                ON (
                    (rm.requester_id = :req_join_outgoing AND rm.approver_id = p.id)
                    OR
                    (rm.approver_id = :req_join_incoming AND rm.requester_id = p.id)
                )
            WHERE 
                p.id != :userId_where_not_me
                AND NOT (%s)
                AND p.deleted_at IS NULL
                AND (:is_super_admin = 1 OR LOWER(TRIM(COALESCE(c.show_my_profile, 'on'))) != 'off')
            ORDER BY 
                p.firstName ASC, 
                p.lastName ASC
            LIMIT :limit_rows
            OFFSET :offset_rows
            ",
                $sharesFamClause
            );

            $stmt = self::connect2()->prepare($sql);
            $stmt->bindValue(':userId_where_not_me', $userId, \PDO::PARAM_STR);
            $stmt->bindValue(':req_case_approved_you', $userId, \PDO::PARAM_STR);
            $stmt->bindValue(':req_case_you_approved', $userId, \PDO::PARAM_STR);
            $stmt->bindValue(':req_join_outgoing', $userId, \PDO::PARAM_STR);
            $stmt->bindValue(':req_join_incoming', $userId, \PDO::PARAM_STR);
            $stmt->bindValue(':is_super_admin', $isSuperAdmin, \PDO::PARAM_INT);
            $stmt->bindValue(':limit_rows', $limit, \PDO::PARAM_INT);
            $stmt->bindValue(':offset_rows', $offset, \PDO::PARAM_INT);
            foreach ($famParams as $paramName => $paramVal) {
                $stmt->bindValue($paramName, $paramVal, \PDO::PARAM_STR);
            }

            $stmt->execute();
            $result = $stmt->fetchAll(\PDO::FETCH_ASSOC);

            /** @var array<int, array<string, mixed>> $result2 */
            $result2 = $this->maskUnsharedFamilyCodes($this->uniqueById($result), $userId);

            return $result2;
        } catch (\Throwable $e) {
            showError($e);
            return [];
        }
    }


    public function getAllMembersById(array|string|null $id): array|bool
    {
        $table = ['personal', 'otherFamily', 'profilePics', 'contact'];
        $singleCust = new SingleCustomerData();
        $idString = is_string($id) ? $id : '';
        return $singleCust->getCustomerData($idString, $table);
    }

    // show information of events within 7 days , 1 days and on the current date
    public static function getAllEventData(): array
    {
        try {
            $query = "SELECT events.no, events.id, events.eventCode, events.eventName, events.eventDate, events.eventType, events.eventFrequency, events.eventDescription, events.party_event_id, events.party_event_slug, events.party_rsvp_url, events.party_card_url, events.party_sync_status, personal.firstName, personal.lastName, personal.famCode 
            FROM events 
            INNER JOIN personal ON events.id = personal.id 
            WHERE events.eventDate BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
            OR events.eventDate = DATE_ADD(CURDATE(), INTERVAL 1 DAY)
            OR events.eventDate = CURDATE()
           
            ORDER BY events.eventDate ASC";
            $result = parent::connect2()->prepare($query);
            $result->execute();
            return $result->fetchAll();
        } catch (\Throwable $th) {
            showError($th);
            return [];
        }
    }

    // show information of events within 7 days , 1 days and on the current date
    /**
     * @param array|null|string $eventNo
     */
    public static function getEventDataByNo(array|string|null $eventNo): array
    {
        try {
            $query = "SELECT events.no, events.id, events.eventCode, events.eventName, events.eventDate, events.eventType, events.eventFrequency, events.eventDescription, events.party_event_id, events.party_event_slug, events.party_rsvp_url, events.party_card_url, events.party_sync_status, personal.firstName, personal.lastName, personal.famCode
        FROM events 
        INNER JOIN personal ON events.id = personal.id 
        WHERE (events.no = :eventNo)
        AND (
            events.eventDate BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
            OR events.eventDate = DATE_ADD(CURDATE(), INTERVAL 1 DAY)
            OR events.eventDate = CURDATE()
        )
        ORDER BY events.eventDate ASC";

            $conn = parent::connect2();
            $result = $conn->prepare($query);
            $result->execute(['eventNo' => $eventNo]);
            return $result->fetchAll();
        } catch (\Throwable $th) {
            showError($th);
            return [];
        }
    }

    /**
     * @param array<int, string>|string|null $famCode
     * @return array<int, array<string, mixed>>
     */
    public static function getEventDataByFamCode(array|string|null $famCode): array
    {
        try {
            $codes = is_array($famCode) ? $famCode : ($famCode !== null && $famCode !== '' ? [$famCode] : []);
            $cleanedCodes = array_values(array_filter(array_map('strval', $codes), fn($c) => $c !== ''));

            if (empty($cleanedCodes)) {
                return [];
            }

            $inPlaceholders = implode(',', array_fill(0, count($cleanedCodes), '?'));
            $query = sprintf(
                "SELECT events.no, events.id, events.eventCode, events.eventName, events.eventDate, events.eventType, events.eventFrequency, events.eventDescription, events.party_event_id, events.party_event_slug, events.party_rsvp_url, events.party_card_url, events.party_sync_status, personal.firstName, personal.lastName, personal.famCode, profilePics.img AS creatorImg
                FROM events
                INNER JOIN personal ON events.id = personal.id
                LEFT JOIN profilePics ON personal.id = profilePics.id
                WHERE (personal.famCode IN (%s) OR events.eventCode IN (%s))
                AND events.deleted_at IS NULL
                AND events.eventDate >= CURDATE()
                ORDER BY events.eventDate ASC
                LIMIT 30",
                $inPlaceholders,
                $inPlaceholders
            );

            $conn = parent::connect2();
            $result = $conn->prepare($query);
            $result->execute([...$cleanedCodes, ...$cleanedCodes]);
            $rows = $result->fetchAll();
            return self::filterEventsByViewerRestrictions($conn, $rows ?: []);
        } catch (\Throwable $th) {
            showError($th);
            return [];
        }
    }

    /**
     * Retrieves all scheduled events by family members within a given horizon (default: up to 3 months).
     *
     * @param array<int, string>|string|null $famCode
     * @param int $months
     * @return array<int, array<string, mixed>>
     */
    public static function getUpcomingEventsForMonths(array|string|null $famCode, int $months = 3): array
    {
        try {
            $codes = is_array($famCode) ? $famCode : ($famCode !== null && $famCode !== '' ? [$famCode] : []);
            $cleanedCodes = array_values(array_filter(array_map('strval', $codes), fn($c) => $c !== ''));

            if (empty($cleanedCodes)) {
                return [];
            }

            $monthsBounded = max(1, min(12, $months));
            $inPlaceholders = implode(',', array_fill(0, count($cleanedCodes), '?'));
            $query = sprintf(
                "SELECT events.no, events.id, events.eventCode, events.eventName, events.eventDate, events.eventType, events.eventFrequency, events.eventDescription, events.party_event_id, events.party_event_slug, events.party_rsvp_url, events.party_card_url, events.party_sync_status,
                        personal.firstName, personal.lastName, personal.famCode,
                        profilePics.img AS creatorImg
                FROM events
                INNER JOIN personal ON events.id = personal.id
                LEFT JOIN profilePics ON personal.id = profilePics.id
                WHERE (personal.famCode IN (%s) OR events.eventCode IN (%s))
                AND events.deleted_at IS NULL
                AND events.eventDate BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL %d MONTH)
                ORDER BY events.eventDate ASC
                LIMIT 100",
                $inPlaceholders,
                $inPlaceholders,
                $monthsBounded
            );

            $conn = parent::connect2();
            $result = $conn->prepare($query);
            $result->execute([...$cleanedCodes, ...$cleanedCodes]);
            $rows = $result->fetchAll() ?: [];
            return self::filterEventsByViewerRestrictions($conn, $rows);
        } catch (\Throwable $th) {
            showError($th);
            return [];
        }
    }

    /**
     * Filters events whose creator restricted the active session viewer.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private static function filterEventsByViewerRestrictions(\PDO $conn, array $rows): array
    {
        $viewerId = trim((string)($_SESSION['id'] ?? ''));
        if ($viewerId === '' || empty($rows)) {
            return $rows;
        }
        $restrictors = \App\services\MemberRestrictionService::getRestrictorIdsForViewer($conn, $viewerId, 'events');
        if (empty($restrictors)) {
            return $rows;
        }
        $blockedMap = array_flip($restrictors);
        return array_values(array_filter($rows, static function ($row) use ($blockedMap): bool {
            $ownerId = (string)($row['id'] ?? '');
            return $ownerId === '' || !isset($blockedMap[$ownerId]);
        }));
    }


    /**
     * Batch form of commentProfilePicByPostNo(): one query for a whole page of posts
     * instead of one per post. Same filters and ordering; grouped by post_no.
     *
     * @param array<int|string> $postNos
     * @return array<string, array<int, array<string, mixed>>> post_no => comments (newest first)
     */
    public static function commentProfilePicByPostNos(array $postNos, ?string $viewerId = null): array
    {
        $postNos = array_values(array_unique(array_map('strval', $postNos)));
        if ($postNos === []) {
            return [];
        }
        try {
            $conn = parent::connect2();
            $activeViewer = trim((string)($viewerId ?? ($_SESSION['id'] ?? '')));
            $blockedCommenters = $activeViewer !== ''
                ? array_flip(\App\services\MemberRestrictionService::getRestrictorIdsForViewer($conn, $activeViewer, 'comments'))
                : [];

            $placeholders = implode(',', array_fill(0, count($postNos), '?'));
            $query = sprintf(
                "SELECT comment.*, profilePics.img, comment.id AS id
                 FROM comment
                 LEFT JOIN profilePics ON profilePics.no = (
                     SELECT MAX(pp.no) FROM profilePics pp WHERE pp.id = comment.id
                 )
                 WHERE comment.post_no IN (%s)
                 AND comment.date_deleted IS NULL
                 ORDER BY comment.date_created DESC",
                $placeholders
            );
            $stmt = $conn->prepare($query);
            $stmt->execute($postNos);

            $grouped = [];
            foreach ($stmt->fetchAll() as $row) {
                $commentAuthorId = (string)($row['id'] ?? '');
                if ($commentAuthorId !== '' && isset($blockedCommenters[$commentAuthorId])) {
                    continue;
                }
                if (isset($row['comment']) && is_string($row['comment']) && $row['comment'] !== '') {
                    $row['comment'] = (string)preg_replace('/&amp;(#\d+|#x[0-9a-f]+|[a-z]+);/iu', '&$1;', $row['comment']);
                    $row['comment'] = html_entity_decode($row['comment'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $row['comment'] = (string)preg_replace('/&(?:#?0*39|#x0*27|apos);/iu', "'", $row['comment']);
                }
                $grouped[(string) ($row['post_no'] ?? '')][] = $row;
            }
            return $grouped;
        } catch (PDOException $e) {
            showError($e);
            return [];
        }
    }

    public static function commentProfilePicByPostNo($postNo, ?string $viewerId = null): array
    {
        try {
            $conn = parent::connect2();
            $activeViewer = trim((string)($viewerId ?? ($_SESSION['id'] ?? '')));
            $blockedCommenters = $activeViewer !== ''
                ? array_flip(\App\services\MemberRestrictionService::getRestrictorIdsForViewer($conn, $activeViewer, 'comments'))
                : [];

            $query = "SELECT comment.*, profilePics.img, profilePics.id 
              FROM comment
              INNER JOIN profilePics ON comment.id = profilePics.id
            WHERE (comment.post_no = :postNo)
            AND comment.date_deleted IS NULL
            ORDER BY comment.date_created DESC";
            $result = $conn->prepare($query);
            $result->execute(['postNo' => $postNo]);

            $rows = $result->fetchAll() ?: [];
            $filtered = [];
            foreach ($rows as $row) {
                $commentAuthorId = (string)($row['id'] ?? '');
                if ($commentAuthorId !== '' && isset($blockedCommenters[$commentAuthorId])) {
                    continue;
                }
                if (isset($row['comment']) && is_string($row['comment']) && $row['comment'] !== '') {
                    $row['comment'] = (string)preg_replace('/&amp;(#\d+|#x[0-9a-f]+|[a-z]+);/iu', '&$1;', $row['comment']);
                    $row['comment'] = html_entity_decode($row['comment'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $row['comment'] = (string)preg_replace('/&(?:#?0*39|#x0*27|apos);/iu', "'", $row['comment']);
                }
                $filtered[] = $row;
            }
            return $filtered;
        } catch (PDOException $e) {
            showError($e);
            return [];
        }
    }







    /**
     * @psalm-param 'Request sent' $status
     *
     * @return array[]|null|string
     *
     * @psalm-return ' No Requester Data'|list{0?: array,...}|null
     */
    public static function getFriendRequestData(string $id, string $status)
    {
        try {
            $result = [];
            $select = Select::formAndMatchQuery(selection: "SELECT_AND", table: "requestMgt", identifier1: "approver_id", identifier2: "status");
            $getRequesterDataById1 = Select::selectFn2(query: $select, bind: [$id, $status]);
            foreach ($getRequesterDataById1 as $getRequesterDataById) {

                if ($getRequesterDataById['requester_id']) {
                    $custData = new SingleCustomerData();
                    $data = $custData->getCustomerData($getRequesterDataById['requester_id'], ['personal', 'contact', 'profilePics']);
                    if (is_array($data)) {
                        $reqFamCode = (string)($data['famCode'] ?? '');
                        if ($reqFamCode !== '' && !\App\controller\BaseController::viewerCanSeeFamilyCode($reqFamCode, $id)) {
                            $data['famCode'] = '';
                            $data['otherFamCode'] = '';
                            $data['familyCode2'] = '';
                        }
                        $relCat = $getRequesterDataById['relationship_category'] ?? 'family_friend';
                        $relRole = $getRequesterDataById['relationship_role'] ?? 'Connected Kin';
                        $relNote = $getRequesterDataById['relationship_note'] ?? '';
                        $categoryLabels = [
                            'in_laws' => 'In-Laws',
                            'extended_lineage' => 'Extended Lineage',
                            'family_friend' => 'Family Friend'
                        ];
                        $data['relationship_category'] = $relCat;
                        $data['relationship_category_label'] = $categoryLabels[$relCat] ?? 'Connected Kin';
                        $data['relationship_role'] = $relRole;
                        $data['relationship_note'] = $relNote;
                        $data['relationship_full_label'] = ($relRole !== '' && $relRole !== ($categoryLabels[$relCat] ?? '')) ? ($categoryLabels[$relCat] ?? 'Connected Kin') . " ({$relRole})" : ($categoryLabels[$relCat] ?? 'Connected Kin');
                    }

                    array_push($result, $data);
                } else {
                    $result = " No Requester Data";
                }
            }
            return $result;
        } catch (\Throwable $th) {
            showError($th);
        }
    }

    // Just get the member's name

    public static function getFamCode($id): array
    {
        try {
            $userId = is_scalar($id) ? (string)$id : '';
            $famCodes = \App\controller\BaseController::getUserFamilyCodes($userId, false);

            return [
                'famCode' => $famCodes
            ];
        } catch (\Throwable $e) {
            showError($e);
            return ['famCode' => []];
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function searchMembers(
        string $requesterId,
        string $famCode,
        string $term,
        int $limit = 30,
        int $offset = 0
    ): array {
        // if search term is empty, just return empty and let controller / frontend
        // fall back to processApiData()
        $cleanTerm = trim($term);
        if ($cleanTerm === '') {
            return [];
        }

        try {
            $isSuperAdmin = self::isSuperAdmin($requesterId) ? 1 : 0;
            $like = '%' . $cleanTerm . '%';
            $cleanDigits = (string) preg_replace('/[^0-9]/', '', $cleanTerm);
            $digitsLike = ($cleanDigits !== '' && strlen($cleanDigits) >= 3) ? ('%' . $cleanDigits . '%') : $like;

            $viewerCodes = $this->resolveViewerFamilyCodes($requesterId, $famCode);
            $famParams = [];
            $caseSharesFam = $this->buildMemberSharesFamilyClause('srch_case', $viewerCodes, $famParams);
            $privacySharesFam = $this->buildMemberSharesFamilyClause('srch_priv', $viewerCodes, $famParams);
            $searchSharesFam = $this->buildMemberSharesFamilyClause('srch_code', $viewerCodes, $famParams);
            $orderSharesFam = $this->buildMemberSharesFamilyClause('srch_ord', $viewerCodes, $famParams);

            if ($viewerCodes !== []) {
                $ufSearchPlaceholders = [];
                foreach ($viewerCodes as $idx => $code) {
                    $uKey = ':srch_uf_code_' . $idx;
                    $ufSearchPlaceholders[] = $uKey;
                    $famParams[$uKey] = $code;
                }
                $ufSearchClause = sprintf(
                    "EXISTS (SELECT 1 FROM user_families AS uf_srch WHERE uf_srch.user_id = p.id AND LOWER(uf_srch.status) = 'approved' AND UPPER(TRIM(REPLACE(uf_srch.family_code, '#', ''))) LIKE :search_uf_famCode AND (:is_super_admin_uf = 1 OR UPPER(TRIM(REPLACE(uf_srch.family_code, '#', ''))) IN (%s)))",
                    implode(', ', $ufSearchPlaceholders)
                );
            } else {
                $ufSearchClause = "(:is_super_admin_uf = 1 AND EXISTS (SELECT 1 FROM user_families AS uf_srch WHERE uf_srch.user_id = p.id AND LOWER(uf_srch.status) = 'approved' AND UPPER(TRIM(REPLACE(uf_srch.family_code, '#', ''))) LIKE :search_uf_famCode))";
            }

            $sql = sprintf(
                "
            SELECT DISTINCT 
                p.id,
                p.firstName,
                p.lastName,
                p.famCode,
                p.created_at,
                ofm.father_name AS fatherName,
                ofm.mother_name AS motherName,
                ofm.spouse_name AS spouseName,
                pp.img,
                COALESCE(c.email, acc.email, '') AS email,
                COALESCE(c.country, '') AS country,
                COALESCE(c.mobile, '') AS mobile,
                CASE 
                    WHEN %s THEN 'family'
                    WHEN rm.requester_id = :req_case_approved_you
                         AND rm.approver_id = p.id
                         AND LOWER(rm.status) IN ('approved', 'accepted')
                         THEN 'approved_you'
                    WHEN rm.approver_id = :req_case_you_approved
                         AND rm.requester_id = p.id
                         AND LOWER(rm.status) IN ('approved', 'accepted')
                         THEN 'you_approved'
                    ELSE 'other'
                END AS relationType,
                rm.requester_id,
                rm.approver_id,
                rm.status,
                rm.requesterCode,
                rm.relationship_category,
                rm.relationship_role,
                rm.relationship_note
            FROM personal AS p
            LEFT JOIN account AS acc ON p.id = acc.id
            LEFT JOIN otherFamily AS ofm ON p.id = ofm.id
            LEFT JOIN profilePics AS pp   ON p.id = pp.id
            LEFT JOIN contact AS c        ON p.id = c.id
            LEFT JOIN requestMgt AS rm
                ON (
                    (rm.requester_id = :req_join_outgoing AND rm.approver_id = p.id)
                    OR
                    (rm.approver_id = :req_join_incoming AND rm.requester_id = p.id)
                )
            WHERE
                p.id != :req_where_not_me
                AND p.deleted_at IS NULL
                AND (
                    :is_super_admin = 1
                    OR LOWER(TRIM(COALESCE(c.show_my_profile, 'on'))) != 'off'
                    OR %s
                )
                AND (
                    p.firstName LIKE :search_firstName
                    OR p.lastName LIKE :search_lastName
                    OR CONCAT(p.firstName, ' ', p.lastName) LIKE :search_fullName
                    OR CONCAT(p.lastName, ' ', p.firstName) LIKE :search_fullNameRev
                    OR c.email LIKE :search_email
                    OR acc.email LIKE :search_acc_email
                    OR c.mobile LIKE :search_mobile
                    OR REPLACE(REPLACE(REPLACE(c.mobile, ' ', ''), '-', ''), '+', '') LIKE :search_mobile_digits
                    OR ((:is_super_admin_search = 1 OR %s) AND p.famCode LIKE :search_famCode)
                    OR %s
                    OR c.country LIKE :search_country
                )
            ORDER BY
                CASE 
                    WHEN %s THEN 1
                    WHEN rm.requester_id = :req_order_outgoing
                         AND rm.approver_id = p.id
                         AND LOWER(rm.status) IN ('approved', 'accepted')
                         THEN 2
                    WHEN rm.approver_id = :req_order_incoming
                         AND rm.requester_id = p.id
                         AND LOWER(rm.status) IN ('approved', 'accepted')
                         THEN 3
                    ELSE 4
                END,
                p.firstName ASC,
                p.lastName ASC
            LIMIT :limit_rows
            OFFSET :offset_rows
        ",
                $caseSharesFam,
                $privacySharesFam,
                $searchSharesFam,
                $ufSearchClause,
                $orderSharesFam
            );

            $stmt = self::connect2()->prepare($sql);

            // --- requesterId placeholders (strictly string IDs) ---
            $stmt->bindValue(':req_case_approved_you', $requesterId, PDO::PARAM_STR);
            $stmt->bindValue(':req_case_you_approved', $requesterId, PDO::PARAM_STR);
            $stmt->bindValue(':req_join_outgoing', $requesterId, PDO::PARAM_STR);
            $stmt->bindValue(':req_join_incoming', $requesterId, PDO::PARAM_STR);
            $stmt->bindValue(':req_where_not_me', $requesterId, PDO::PARAM_STR);
            $stmt->bindValue(':req_order_outgoing', $requesterId, PDO::PARAM_STR);
            $stmt->bindValue(':req_order_incoming', $requesterId, PDO::PARAM_STR);
            $stmt->bindValue(':is_super_admin', $isSuperAdmin, PDO::PARAM_INT);
            $stmt->bindValue(':is_super_admin_search', $isSuperAdmin, PDO::PARAM_INT);
            $stmt->bindValue(':is_super_admin_uf', $isSuperAdmin, PDO::PARAM_INT);

            foreach ($famParams as $paramName => $paramVal) {
                $stmt->bindValue($paramName, $paramVal, PDO::PARAM_STR);
            }

            // --- search term placeholders ---
            $stmt->bindValue(':search_firstName', $like, PDO::PARAM_STR);
            $stmt->bindValue(':search_lastName', $like, PDO::PARAM_STR);
            $stmt->bindValue(':search_fullName', $like, PDO::PARAM_STR);
            $stmt->bindValue(':search_fullNameRev', $like, PDO::PARAM_STR);
            $stmt->bindValue(':search_email', $like, PDO::PARAM_STR);
            $stmt->bindValue(':search_acc_email', $like, PDO::PARAM_STR);
            $stmt->bindValue(':search_mobile', $like, PDO::PARAM_STR);
            $stmt->bindValue(':search_mobile_digits', $digitsLike, PDO::PARAM_STR);
            $stmt->bindValue(':search_famCode', $like, PDO::PARAM_STR);
            $stmt->bindValue(':search_uf_famCode', $like, PDO::PARAM_STR);
            $stmt->bindValue(':search_country', $like, PDO::PARAM_STR);

            // --- pagination ---
            $stmt->bindValue(':limit_rows', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset_rows', $offset, PDO::PARAM_INT);

            $stmt->execute();

            $result = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Remove duplicate users by ID
            /** @var array<int, array<string, mixed>> $result2 */
            $result2 = $this->maskUnsharedFamilyCodes($this->uniqueById($result), $requesterId);

            return $result2;
        } catch (PDOException $e) {
            showError($e);
            return [];
        }
    }

    /**
     * Resolve all normalised, approved family codes for a viewer (primary + secondary/birth).
     *
     * @return list<string>
     */
    private function resolveViewerFamilyCodes(string $viewerId, string $fallbackFamCode = ''): array
    {
        $codes = \App\controller\BaseController::getUserFamilyCodes($viewerId);
        $normFallback = \App\controller\BaseController::normaliseFamilyCode($fallbackFamCode);
        if ($normFallback !== '' && !in_array($normFallback, $codes, true)) {
            $codes[] = $normFallback;
        }
        return array_values(array_unique($codes));
    }

    /**
     * Build a parameterised SQL predicate that matches members sharing ANY approved
     * family code with the viewer (via personal.famCode or approved user_families).
     *
     * @param list<string> $viewerCodes
     * @param array<string, string> $params
     */
    private function buildMemberSharesFamilyClause(string $paramPrefix, array $viewerCodes, array &$params): string
    {
        if ($viewerCodes === []) {
            return '0 = 1';
        }

        $pPlaceholders = [];
        $ufPlaceholders = [];
        foreach ($viewerCodes as $idx => $code) {
            $pKey = ':' . $paramPrefix . '_p_' . $idx;
            $ufKey = ':' . $paramPrefix . '_uf_' . $idx;
            $pPlaceholders[] = $pKey;
            $ufPlaceholders[] = $ufKey;
            $params[$pKey] = $code;
            $params[$ufKey] = $code;
        }

        $pIn = implode(', ', $pPlaceholders);
        $ufIn = implode(', ', $ufPlaceholders);

        return sprintf(
            "((p.famCode IS NOT NULL AND p.famCode != '' AND UPPER(TRIM(REPLACE(p.famCode, '#', ''))) IN (%s))
              OR EXISTS (
                  SELECT 1 FROM user_families AS uf_chk
                  WHERE uf_chk.user_id = p.id
                    AND LOWER(uf_chk.status) = 'approved'
                    AND UPPER(TRIM(REPLACE(uf_chk.family_code, '#', ''))) IN (%s)
              ))",
            $pIn,
            $ufIn
        );
    }

    /**
     * Ensure family codes are never exposed to users who do not belong to those families.
     * For dual-code family members whose primary personal.famCode differs from the shared
     * code (e.g. shared via birth code in user_families), surface the shared code instead
     * of leaking their private marital code.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function maskUnsharedFamilyCodes(array $rows, string $viewerId): array
    {
        if (empty($rows)) {
            return $rows;
        }

        $viewerCodes = \App\controller\BaseController::getUserFamilyCodes($viewerId);
        $allowedMap = array_fill_keys($viewerCodes, true);

        $needsSharedCodeLookup = [];
        foreach ($rows as $idx => $row) {
            $normCode = \App\controller\BaseController::normaliseFamilyCode((string)($row['famCode'] ?? ''));
            if (($row['relationType'] ?? '') === 'family' && ($normCode === '' || !isset($allowedMap[$normCode]))) {
                $memberId = (string)($row['id'] ?? '');
                if ($memberId !== '') {
                    $needsSharedCodeLookup[$idx] = $memberId;
                }
            }
        }

        $sharedCodeByUser = [];
        if (!empty($needsSharedCodeLookup) && !empty($viewerCodes)) {
            try {
                $uidList = array_values(array_unique(array_values($needsSharedCodeLookup)));
                $uPlaceholders = implode(', ', array_fill(0, count($uidList), '?'));
                $cPlaceholders = implode(', ', array_fill(0, count($viewerCodes), '?'));
                $sql = sprintf(
                    "SELECT user_id, UPPER(TRIM(REPLACE(family_code, '#', ''))) AS shared_code
                     FROM user_families
                     WHERE user_id IN (%s)
                       AND LOWER(status) = 'approved'
                       AND UPPER(TRIM(REPLACE(family_code, '#', ''))) IN (%s)",
                    $uPlaceholders,
                    $cPlaceholders
                );
                $stmt = self::connect2()->prepare($sql);
                $stmt->execute(array_merge($uidList, $viewerCodes));
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $ufRow) {
                    $uid = (string)($ufRow['user_id'] ?? '');
                    $sc = (string)($ufRow['shared_code'] ?? '');
                    if ($uid !== '' && $sc !== '' && !isset($sharedCodeByUser[$uid])) {
                        $sharedCodeByUser[$uid] = $sc;
                    }
                }
            } catch (\Throwable $e) {
                error_log('[AllMembersData::maskUnsharedFamilyCodes] Shared code lookup failed: ' . $e->getMessage());
            }
        }

        foreach ($rows as $idx => &$row) {
            $normCode = \App\controller\BaseController::normaliseFamilyCode((string)($row['famCode'] ?? ''));
            if ($normCode === '' || !isset($allowedMap[$normCode])) {
                $uid = (string)($row['id'] ?? '');
                if (($row['relationType'] ?? '') === 'family' && isset($sharedCodeByUser[$uid])) {
                    $row['famCode'] = $sharedCodeByUser[$uid];
                } else {
                    $row['famCode'] = '';
                }
                if (array_key_exists('requesterCode', $row)) {
                    $row['requesterCode'] = '';
                }
                if (array_key_exists('otherFamCode', $row)) {
                    $row['otherFamCode'] = '';
                }
                if (array_key_exists('familyCode2', $row)) {
                    $row['familyCode2'] = '';
                }
            }
        }
        unset($row);

        return $rows;
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function uniqueById(array $rows): array
    {
        $unique = [];

        foreach ($rows as $row) {
            $id = $row['id'];

            // Keep the first occurrence of each ID
            if (!isset($unique[$id])) {
                $unique[$id] = $row;
            }
        }

        return array_values($unique);
    }
}

