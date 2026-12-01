<?php

namespace App\service;

use PDO;

class FamilyCodeApprovalService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->ensureSchema();
    }

    /**
     * Ensure the family_approval_requests table exists
     */
    private function ensureSchema(): void
    {
        try {
            $this->pdo->exec(
                "CREATE TABLE IF NOT EXISTS `family_approval_requests` (
                  `no` int NOT NULL AUTO_INCREMENT,
                  `id` varchar(255) NOT NULL,
                  `family_code` varchar(50) NOT NULL,
                  `inviter_first_name` varchar(100) NOT NULL,
                  `inviter_last_name` varchar(100) NOT NULL,
                  `inviter_email_or_mobile` varchar(100) NOT NULL,
                  `approver_id` varchar(255) NULL,
                  `temporary_code` varchar(50) NOT NULL,
                  `status` enum('pending','approved','denied','expired') DEFAULT 'pending',
                  `request_expires_at` timestamp NULL,
                  `reminder_sent_at` timestamp NULL,
                  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
                  `approved_at` timestamp NULL,
                  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                  `deleted_at` timestamp NULL,
                  PRIMARY KEY (`no`),
                  KEY `family_code_idx` (`family_code`),
                  KEY `status_expires_idx` (`status`, `request_expires_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;"
            );
        } catch (\Throwable $e) {
            // Non-blocking in case of restricted permissions
        }

        $this->ensureBirthFamilySchema();
        $this->ensureEscalationSchema();
    }

    /**
     * Ensure broadcasted_at, last_nudged_at, and nudge_count columns exist for 20-min escalation & nudging.
     */
    private function ensureEscalationSchema(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        try {
            $has = $this->pdo->query(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'family_approval_requests' AND COLUMN_NAME = 'broadcasted_at'"
            );
            if ($has !== false && (int)$has->fetchColumn() === 0) {
                $this->pdo->exec("ALTER TABLE `family_approval_requests` ADD COLUMN `broadcasted_at` TIMESTAMP NULL DEFAULT NULL AFTER `reminder_sent_at`");
            }

            $hasNudge = $this->pdo->query(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'family_approval_requests' AND COLUMN_NAME = 'last_nudged_at'"
            );
            if ($hasNudge !== false && (int)$hasNudge->fetchColumn() === 0) {
                $this->pdo->exec("ALTER TABLE `family_approval_requests` ADD COLUMN `last_nudged_at` TIMESTAMP NULL DEFAULT NULL AFTER `broadcasted_at`");
            }

            $hasCount = $this->pdo->query(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'family_approval_requests' AND COLUMN_NAME = 'nudge_count'"
            );
            if ($hasCount !== false && (int)$hasCount->fetchColumn() === 0) {
                $this->pdo->exec("ALTER TABLE `family_approval_requests` ADD COLUMN `nudge_count` INT NOT NULL DEFAULT 0 AFTER `last_nudged_at`");
            }
        } catch (\Throwable $e) {
            error_log('[FamilyCodeApprovalService] escalation schema warning: ' . $e->getMessage());
        }
    }

    /**
     * RFC-0004: family_codes registry + family_approval_requests.purpose.
     * Mirrors migrations/2026_10_24_family_codes_registry.sql; runs once per process.
     */
    private function ensureBirthFamilySchema(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        try {
            $this->pdo->exec(
                "CREATE TABLE IF NOT EXISTS `family_codes` (
                  `code` VARCHAR(50) NOT NULL PRIMARY KEY,
                  `kind` ENUM('primary','birth') NOT NULL DEFAULT 'primary',
                  `created_by` VARCHAR(255) NULL,
                  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );

            $has = $this->pdo->query(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'family_approval_requests' AND COLUMN_NAME = 'purpose'"
            );
            if ($has !== false && (int)$has->fetchColumn() === 0) {
                $this->pdo->exec(
                    "ALTER TABLE `family_approval_requests`
                     ADD COLUMN `purpose` ENUM('join','birth_link') NOT NULL DEFAULT 'join'"
                );
            }
        } catch (\Throwable $e) {
            error_log('[FamilyCodeApprovalService] birth-family schema warning: ' . $e->getMessage());
        }
    }

    /**
     * Check if a family code exists and is valid (resilient to #, case, and O vs 0 typos)
     */
    public function familyCodeExists(string $code): bool
    {
        $clean = strtoupper(trim(str_replace('#', '', $code)));
        if ($clean === '') {
            return false;
        }

        $variations = array_values(array_unique([
            $clean,
            $code,
            (strlen($clean) >= 4) ? substr($clean, 0, 3) . 'O' . substr($clean, 4) : $clean,
            (strlen($clean) >= 4) ? substr($clean, 0, 3) . '0' . substr($clean, 4) : $clean,
            str_replace('0', 'O', $clean),
            str_replace('O', '0', $clean)
        ]));

        $placeholders = implode(',', array_fill(0, count($variations), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM personal 
             WHERE UPPER(TRIM(REPLACE(famCode, '#', ''))) IN ($placeholders) 
                OR UPPER(TRIM(famCode)) IN ($placeholders)"
        );
        $params = array_merge($variations, $variations);
        $stmt->execute($params);
        if (((int)$stmt->fetchColumn()) > 0) {
            return true;
        }

        // RFC-0004: minted birth/maiden codes live in the registry before anyone holds them as famCode.
        try {
            $reg = $this->pdo->prepare('SELECT COUNT(*) FROM family_codes WHERE code = ?');
            $reg->execute([$clean]);
            return ((int)$reg->fetchColumn()) > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Get family members for a code (to find who to send approval notification to)
     * @return array<int, array<string, mixed>>
     */
    public function getFamilyMembersForCode(string $code): array
    {
        $clean = strtoupper(trim(str_replace('#', '', $code)));
        if ($clean === '') {
            return [];
        }

        $variations = array_values(array_unique([
            $clean,
            $code,
            (strlen($clean) >= 4) ? substr($clean, 0, 3) . 'O' . substr($clean, 4) : $clean,
            (strlen($clean) >= 4) ? substr($clean, 0, 3) . '0' . substr($clean, 4) : $clean,
            str_replace('0', 'O', $clean),
            str_replace('O', '0', $clean)
        ]));

        $placeholders = implode(',', array_fill(0, count($variations), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT DISTINCT a.id, p.firstName, p.lastName, c.email, c.mobile
             FROM personal p
             JOIN account a ON a.id = p.id
             LEFT JOIN contact c ON c.id = p.id
             LEFT JOIN user_families uf ON uf.user_id = p.id AND uf.status = 'approved'
             WHERE (UPPER(TRIM(REPLACE(p.famCode, '#', ''))) IN ($placeholders)
                 OR UPPER(TRIM(p.famCode)) IN ($placeholders)
                 OR UPPER(TRIM(REPLACE(uf.family_code, '#', ''))) IN ($placeholders)
                 OR UPPER(TRIM(uf.family_code)) IN ($placeholders))
               AND COALESCE(a.status, '') NOT IN ('erased', 'pending_deletion')"
        );
        $params = array_merge($variations, $variations, $variations, $variations);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Generate a temporary family code
     */
    public function generateTemporaryCode(): string
    {
        do {
            $tempCode = 'TEMP_' . strtoupper(bin2hex(random_bytes(4)));
        } while ($this->familyCodeExists($tempCode));

        return $tempCode;
    }

    /**
     * Create a pending approval request with signed token
     * @return array<string, mixed>
     */
    public function createApprovalRequest(
        string $userId,
        string $familyCode,
        string $inviterFirstName,
        string $inviterLastName,
        string $inviterEmailOrMobile,
        string $purpose = 'join'
    ): array {
        $cleanCode = trim(str_replace('#', '', $familyCode));
        $tempCode = $this->generateTemporaryCode();
        $expiresAt = date('Y-m-d H:i:s', strtotime('+7 days'));

        $stmt = $this->pdo->prepare(
            'INSERT INTO family_approval_requests
             (id, family_code, inviter_first_name, inviter_last_name, inviter_email_or_mobile, temporary_code, status, request_expires_at)
             VALUES (?, ?, ?, ?, ?, ?, "pending", ?)'
        );

        $stmt->execute([
            $userId,
            $cleanCode,
            $inviterFirstName,
            $inviterLastName,
            $inviterEmailOrMobile,
            $tempCode,
            $expiresAt
        ]);

        $requestId = (int)$this->pdo->lastInsertId();

        // Only touch the `purpose` column for non-default requests so the legacy join flow
        // keeps working even if the column could not be added (restricted DB permissions).
        if ($purpose === 'birth_link') {
            $this->pdo->prepare('UPDATE family_approval_requests SET purpose = "birth_link" WHERE no = ?')
                ->execute([$requestId]);
        }
        $approvalToken = $this->generateApprovalToken($requestId);

        return [
            'request_id' => $requestId,
            'temporary_code' => $tempCode,
            'expires_at' => $expiresAt,
            'approval_token' => $approvalToken
        ];
    }

    /**
     * Generate HMAC-signed token for approval link (prevents request ID enumeration)
     */
    public function generateApprovalToken(int $requestId): string
    {
        $secret = $_ENV['APP_KEY'] ?? 'default-secret-key';
        return hash_hmac('sha256', (string)$requestId, $secret);
    }

    /**
     * Verify approval token matches request ID and check request expiration
     */
    public function verifyApprovalToken(int $requestId, string $token): bool
    {
        $expectedToken = $this->generateApprovalToken($requestId);
        if (!hash_equals($expectedToken, $token)) {
            return false;
        }

        $request = $this->getApprovalRequest($requestId);
        if (!$request) {
            return false;
        }

        // Enforce 7-day expiration check
        if (!empty($request['request_expires_at'])) {
            $expiresAt = strtotime((string)$request['request_expires_at']);
            if ($expiresAt !== false && $expiresAt < time()) {
                return false;
            }
        }

        return true;
    }

    /**
     * Find matching family member for inviter details
     * Matches by name and email/mobile
     * @return array<string, mixed>|null
     */
    public function findMatchingInviter(
        string $familyCode,
        string $firstName,
        string $lastName,
        string $emailOrMobile
    ): ?array {
        $cleanCode = trim(str_replace('#', '', $familyCode));
        $cleanContact = trim($emailOrMobile);
        $cleanPhoneDigits = preg_replace('/[^0-9]/', '', $cleanContact);

        // Match by email/mobile in the family (primary famCode or approved user_families)
        $stmt = $this->pdo->prepare(
            'SELECT a.id, p.firstName, p.lastName, c.email, c.mobile
             FROM personal p
             JOIN account a ON a.id = p.id
             LEFT JOIN contact c ON c.id = p.id
             LEFT JOIN user_families uf ON uf.user_id = p.id AND uf.status = "approved"
             WHERE (
                 LOWER(TRIM(REPLACE(p.famCode, "#", ""))) = LOWER(?)
                 OR LOWER(TRIM(p.famCode)) = LOWER(?)
                 OR LOWER(TRIM(REPLACE(COALESCE(uf.family_code, ""), "#", ""))) = LOWER(?)
             )
             AND (
                 (c.email IS NOT NULL AND LOWER(TRIM(c.email)) = LOWER(?))
                 OR (a.email IS NOT NULL AND LOWER(TRIM(a.email)) = LOWER(?))
                 OR (c.mobile IS NOT NULL AND LOWER(TRIM(c.mobile)) = LOWER(?))
                 OR (c.mobile IS NOT NULL AND REPLACE(REPLACE(REPLACE(REPLACE(c.mobile, " ", ""), "-", ""), "+", ""), "(", "") LIKE ?)
             )
             AND COALESCE(a.status, "") NOT IN ("erased", "pending_deletion")
             LIMIT 1'
        );

        $phonePattern = '%' . ($cleanPhoneDigits !== '' ? $cleanPhoneDigits : $cleanContact) . '%';
        $stmt->execute([$cleanCode, $familyCode, $cleanCode, $cleanContact, $cleanContact, $cleanContact, $phonePattern]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($result) {
            // Verify names match (fuzzy match to handle typos)
            if ($this->namesMatch($firstName, $lastName, (string)($result['firstName'] ?? ''), (string)($result['lastName'] ?? ''))) {
                return $result;
            }
        }

        return null;
    }

    /**
     * Simple fuzzy name matching (case-insensitive, ignore minor typos)
     * If database names are empty, consider it a match (user may have incomplete profile)
     */
    private function namesMatch(string $fname1, string $lname1, string $fname2, string $lname2): bool
    {
        // Null or empty database names - skip name validation (email already matched)
        if (empty($fname2) && empty($lname2)) {
            return true;
        }

        $fname1Lower = strtolower(trim($fname1));
        $lname1Lower = strtolower(trim($lname1));
        $fname2Lower = strtolower(trim($fname2));
        $lname2Lower = strtolower(trim($lname2));

        // Exact match
        if ($fname1Lower === $fname2Lower && $lname1Lower === $lname2Lower) {
            return true;
        }

        // Levenshtein distance for minor typos (within 2 characters)
        $fnameDistance = levenshtein($fname1Lower, $fname2Lower);
        $lnameDistance = levenshtein($lname1Lower, $lname2Lower);

        return $fnameDistance <= 2 && $lnameDistance <= 2;
    }

    /**
     * Check if user already has a pending approval from the same inviter
     */
    public function hasPendingApprovalFromInviter(
        string $userId,
        string $approverId
    ): bool {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM family_approval_requests
             WHERE id = ? AND approver_id = ? AND status = "pending"'
        );
        $stmt->execute([$userId, $approverId]);
        return $stmt->fetchColumn() > 0;
    }

    /**
     * Set the approver ID on an approval request
     */
    public function setApproverId(int $requestId, string $approverId): bool
    {
        $stmt = $this->pdo->prepare('UPDATE family_approval_requests SET approver_id = ? WHERE no = ?');
        return $stmt->execute([$approverId, $requestId]);
    }

    /**
     * Get approval requests for a user (for the inviter to approve)
     * @return array<int, array<string, mixed>>
     */
    public function getPendingApprovalsForUser(string $userId, ?string $familyCode = null): array
    {
        if ($familyCode) {
            $stmt = $this->pdo->prepare(
                'SELECT * FROM family_approval_requests
                 WHERE (approver_id = ? OR (approver_id IS NULL AND UPPER(TRIM(REPLACE(family_code, "#", ""))) = UPPER(TRIM(REPLACE(?, "#", "")))))
                 AND status = "pending"
                 ORDER BY created_at DESC'
            );
            $stmt->execute([$userId, $familyCode]);
        } else {
            $stmt = $this->pdo->prepare(
                'SELECT * FROM family_approval_requests
                 WHERE approver_id = ? AND status = "pending"
                 ORDER BY created_at DESC'
            );
            $stmt->execute([$userId]);
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Get the active pending join request for a specific user.
     * Used to render their holding dashboard, time status, and nudge controls.
     * @return array<string, mixed>|null
     */
    public function getUserPendingRequest(string $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT far.*, p.firstName, p.lastName, c.email, c.mobile
             FROM family_approval_requests far
             LEFT JOIN personal p ON p.id = far.id
             LEFT JOIN contact c ON c.id = far.id
             WHERE far.id = ? AND far.status = "pending"
             ORDER BY far.created_at DESC
             LIMIT 1'
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }

        $createdAtTs = strtotime((string)$row['created_at']) ?: time();
        $secondsSinceCreated = max(0, time() - $createdAtTs);
        $isBroadcasted = !empty($row['broadcasted_at']) || ($secondsSinceCreated >= 1200);
        $secondsUntilBroadcast = max(0, 1200 - $secondsSinceCreated);
        $minutesUntilBroadcast = (int)ceil($secondsUntilBroadcast / 60);

        $lastNudgedTs = !empty($row['last_nudged_at']) ? (strtotime((string)$row['last_nudged_at']) ?: 0) : 0;
        $secondsSinceNudge = $lastNudgedTs > 0 ? (time() - $lastNudgedTs) : 999999;
        $cooldownRemaining = max(0, 300 - $secondsSinceNudge); // 5 minutes cooldown (300s)

        $inviterName = trim(($row['inviter_first_name'] ?? '') . ' ' . ($row['inviter_last_name'] ?? ''));
        if ($inviterName === '') {
            $inviterName = 'Family Administrator';
        }

        $row['seconds_since_created'] = $secondsSinceCreated;
        $row['is_broadcasted'] = $isBroadcasted;
        $row['seconds_until_broadcast'] = $secondsUntilBroadcast;
        $row['minutes_until_broadcast'] = $minutesUntilBroadcast;
        $row['seconds_since_nudge'] = $secondsSinceNudge;
        $row['nudge_cooldown_remaining'] = $cooldownRemaining;
        $row['can_nudge'] = ($cooldownRemaining === 0);
        $row['inviter_name'] = $inviterName;

        return $row;
    }

    /**
     * Get pending approval requests with requester details (for display on Profile Page)
     * If request is >= 20 mins old or has broadcasted_at, ANY member of that family code can view and approve.
     * Excludes the viewer themselves (far.id != $userId).
     * @return array<int, array<string, mixed>>
     */
    public function getPendingApprovalsWithDetails(string $userId, ?string $familyCode = null): array
    {
        $cleanSessionFam = $familyCode !== null ? strtoupper(trim(str_replace('#', '', $familyCode))) : '';
        if ($cleanSessionFam !== '') {
            $stmt = $this->pdo->prepare(
                'SELECT far.*, p.firstName AS reqFirstName, p.lastName AS reqLastName, pp.img AS reqImg
                 FROM family_approval_requests far
                 LEFT JOIN personal p ON p.id = far.id
                 LEFT JOIN profilePics pp ON pp.id = far.id
                 WHERE far.status = "pending"
                   AND far.id != ?
                   AND (
                       far.approver_id = ?
                       OR (
                           (far.approver_id IS NULL OR far.approver_id = "" OR far.created_at <= DATE_SUB(NOW(), INTERVAL 20 MINUTE) OR far.broadcasted_at IS NOT NULL)
                           AND (
                               UPPER(TRIM(REPLACE(far.family_code, "#", ""))) = ?
                               OR EXISTS (
                                   SELECT 1 FROM user_families uf
                                   WHERE uf.user_id = ? AND uf.status = "approved"
                                     AND CONVERT(UPPER(TRIM(REPLACE(uf.family_code, "#", ""))) USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(UPPER(TRIM(REPLACE(far.family_code, "#", ""))) USING utf8mb4) COLLATE utf8mb4_unicode_ci
                               )
                               OR EXISTS (
                                   SELECT 1 FROM personal pm
                                   WHERE pm.id = ?
                                     AND pm.famCode IS NOT NULL
                                     AND pm.famCode != ""
                                     AND CONVERT(UPPER(TRIM(REPLACE(pm.famCode, "#", ""))) USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(UPPER(TRIM(REPLACE(far.family_code, "#", ""))) USING utf8mb4) COLLATE utf8mb4_unicode_ci
                               )
                           )
                       )
                   )
                 ORDER BY far.created_at DESC'
            );
            $stmt->execute([$userId, $userId, $cleanSessionFam, $userId, $userId]);
        } else {
            $stmt = $this->pdo->prepare(
                'SELECT far.*, p.firstName AS reqFirstName, p.lastName AS reqLastName, pp.img AS reqImg
                 FROM family_approval_requests far
                 LEFT JOIN personal p ON p.id = far.id
                 LEFT JOIN profilePics pp ON pp.id = far.id
                 WHERE far.status = "pending"
                   AND far.id != ?
                   AND (
                       far.approver_id = ?
                       OR (
                           (far.approver_id IS NULL OR far.approver_id = "" OR far.created_at <= DATE_SUB(NOW(), INTERVAL 20 MINUTE) OR far.broadcasted_at IS NOT NULL)
                           AND (
                               EXISTS (
                                   SELECT 1 FROM user_families uf
                                   WHERE uf.user_id = ? AND uf.status = "approved"
                                     AND UPPER(TRIM(REPLACE(uf.family_code, "#", ""))) = UPPER(TRIM(REPLACE(far.family_code, "#", "")))
                               )
                               OR EXISTS (
                                   SELECT 1 FROM personal pm
                                   WHERE pm.id = ?
                                     AND COALESCE(pm.familyStatus, "approved") != "pending"
                                     AND (
                                         UPPER(TRIM(REPLACE(COALESCE(pm.famCode, ""), "#", ""))) = UPPER(TRIM(REPLACE(far.family_code, "#", "")))
                                         OR UPPER(TRIM(REPLACE(COALESCE(pm.maternal_family_code, ""), "#", ""))) = UPPER(TRIM(REPLACE(far.family_code, "#", "")))
                                     )
                               )
                           )
                       )
                   )
                 ORDER BY far.created_at DESC'
            );
            $stmt->execute([$userId, $userId, $userId, $userId]);
        }

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $results = [];

        foreach ($rows as $row) {
            $reqName = trim(($row['reqFirstName'] ?? '') . ' ' . ($row['reqLastName'] ?? ''));
            if ($reqName === '') {
                $reqName = 'New Member';
            }
            $row['requesterName'] = $reqName;
            $row['img'] = $row['reqImg'] ?? 'avatarM.png';
            $row['approval_token'] = $this->generateApprovalToken((int)$row['no']);

            $createdAtTs = strtotime((string)$row['created_at']) ?: time();
            $row['is_escalated'] = (time() - $createdAtTs >= 1200) || !empty($row['broadcasted_at']);

            $results[] = $row;
        }

        return $results;
    }

    /**
     * Nudge approver or entire family if >= 20 mins have elapsed.
     * Enforces a 5-minute cooldown between nudges.
     * @return array{success: bool, message: string, broadcasted?: bool, next_nudge_in?: int}
     */
    public function nudgeApprover(int $requestId, string $requesterUserId): array
    {
        $request = $this->getApprovalRequest($requestId);
        if (!$request || (string)$request['id'] !== $requesterUserId || $request['status'] !== 'pending') {
            return ['success' => false, 'message' => 'Pending approval request not found.'];
        }

        $lastNudgedTs = !empty($request['last_nudged_at']) ? (strtotime((string)$request['last_nudged_at']) ?: 0) : 0;
        $secondsSinceNudge = $lastNudgedTs > 0 ? (time() - $lastNudgedTs) : 999999;
        if ($secondsSinceNudge < 300) {
            $wait = 300 - $secondsSinceNudge;
            $mins = (int)ceil($wait / 60);
            return [
                'success' => false,
                'message' => "Please wait {$mins} minute" . ($mins > 1 ? 's' : '') . " before nudging again.",
                'next_nudge_in' => $wait
            ];
        }

        $createdAtTs = strtotime((string)$request['created_at']) ?: time();
        $isOverdue = (time() - $createdAtTs) >= 1200 || !empty($request['broadcasted_at']);

        // Fetch requester details
        $stmtUser = $this->pdo->prepare('SELECT p.firstName, p.lastName, c.email FROM personal p LEFT JOIN contact c ON c.id = p.id WHERE p.id = ?');
        $stmtUser->execute([$requesterUserId]);
        $requesterData = $stmtUser->fetch(PDO::FETCH_ASSOC) ?: [];
        $requesterInfo = [
            'id' => $requesterUserId,
            'firstName' => $requesterData['firstName'] ?? '',
            'lastName' => $requesterData['lastName'] ?? '',
            'email' => $requesterData['email'] ?? ''
        ];

        $token = $this->generateApprovalToken($requestId);
        $familyCode = (string)$request['family_code'];

        $notificationService = new NotificationService($this->pdo);

        if ($isOverdue) {
            // Overdue (>= 20 mins): Broadcast to the entire family!
            if (empty($request['broadcasted_at'])) {
                $this->pdo->prepare('UPDATE family_approval_requests SET broadcasted_at = NOW() WHERE no = ?')->execute([$requestId]);
            }
            $notificationService->sendFamilyEscalationBroadcast($requestId, $familyCode, $requesterInfo, $token);
            $broadcasted = true;
            $msg = "Nudge broadcasted to all family members of #{$familyCode}! Any verified family member can now approve your request.";
        } else {
            // Under 20 mins: Nudge specific approver
            $effectiveApproverId = (string)($request['approver_id'] ?? '');
            if ($effectiveApproverId === '') {
                $inviter = $this->findMatchingInviter(
                    $familyCode,
                    (string)($request['inviter_first_name'] ?? ''),
                    (string)($request['inviter_last_name'] ?? ''),
                    (string)($request['inviter_email_or_mobile'] ?? '')
                );
                if ($inviter) {
                    $effectiveApproverId = (string)$inviter['id'];
                }
            }

            if ($effectiveApproverId !== '') {
                $notificationService->sendApproverNudgeNotification($effectiveApproverId, $requesterInfo, $requestId, $familyCode, $token);
            }
            $broadcasted = false;
            $inviterName = trim(($request['inviter_first_name'] ?? '') . ' ' . ($request['inviter_last_name'] ?? ''));
            $inviterLabel = $inviterName !== '' ? $inviterName : 'your inviter';
            $msg = "Friendly nudge sent to {$inviterLabel}! We have reminded them to approve your request.";
        }

        // Record nudge timestamp
        $this->pdo->prepare('UPDATE family_approval_requests SET last_nudged_at = NOW(), nudge_count = nudge_count + 1 WHERE no = ?')
            ->execute([$requestId]);

        return [
            'success' => true,
            'message' => $msg,
            'broadcasted' => $broadcasted,
            'next_nudge_in' => 300
        ];
    }

    /**
     * Find pending requests older than 20 minutes that haven't been broadcasted yet,
     * and broadcast them to all family members of the same code.
     * @return int Count of escalated requests
     */
    public function escalateOverdueRequests(?int $specificRequestId = null, int $limit = 50): int
    {
        if ($specificRequestId !== null) {
            $stmt = $this->pdo->prepare(
                'SELECT no, id, family_code, inviter_first_name, inviter_last_name
                 FROM family_approval_requests
                 WHERE no = ?
                   AND status = "pending"
                   AND (broadcasted_at IS NULL)
                   AND created_at <= DATE_SUB(NOW(), INTERVAL 20 MINUTE)
                 LIMIT 1'
            );
            $stmt->execute([$specificRequestId]);
        } else {
            $stmt = $this->pdo->prepare(
                'SELECT no, id, family_code, inviter_first_name, inviter_last_name
                 FROM family_approval_requests
                 WHERE status = "pending"
                   AND (broadcasted_at IS NULL)
                   AND created_at <= DATE_SUB(NOW(), INTERVAL 20 MINUTE)
                 ORDER BY no DESC
                 LIMIT ?'
            );
            $stmt->bindValue(1, max(1, min($limit, 100)), PDO::PARAM_INT);
            $stmt->execute();
        }
        $overdue = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        if (empty($overdue)) {
            return 0;
        }

        $notificationService = new NotificationService($this->pdo);
        $escalatedCount = 0;

        foreach ($overdue as $req) {
            $reqId = (int)$req['no'];
            $userId = (string)$req['id'];
            $famCode = (string)$req['family_code'];

            // Mark broadcasted_at
            $this->pdo->prepare('UPDATE family_approval_requests SET broadcasted_at = NOW() WHERE no = ?')
                ->execute([$reqId]);

            // Get requester info
            $stmtUser = $this->pdo->prepare('SELECT p.firstName, p.lastName, c.email FROM personal p LEFT JOIN contact c ON c.id = p.id WHERE p.id = ?');
            $stmtUser->execute([$userId]);
            $uRow = $stmtUser->fetch(PDO::FETCH_ASSOC) ?: [];
            $requesterInfo = [
                'id' => $userId,
                'firstName' => $uRow['firstName'] ?? '',
                'lastName' => $uRow['lastName'] ?? '',
                'email' => $uRow['email'] ?? ''
            ];

            $token = $this->generateApprovalToken($reqId);
            $notificationService->sendFamilyEscalationBroadcast($reqId, $famCode, $requesterInfo, $token);
            $escalatedCount++;
        }

        return $escalatedCount;
    }

    /**
     * Get approval request by ID
     * @return array<string, mixed>|null
     */
    public function getApprovalRequest(int $requestId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM family_approval_requests WHERE no = ?'
        );
        $stmt->execute([$requestId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Approve an approval request (link user to family code and grant access atomically)
     */
    public function approveRequest(int $requestId, ?string $approverId = null): bool
    {
        $request = $this->getApprovalRequest($requestId);
        if (!$request || $request['status'] !== 'pending') {
            return false;
        }

        // Resolve approver_id if not provided
        $effectiveApproverId = $approverId ?: ($request['approver_id'] ?? null);
        if (!$effectiveApproverId && !empty($request['family_code'])) {
            $inviter = $this->findMatchingInviter(
                (string)$request['family_code'],
                (string)($request['inviter_first_name'] ?? ''),
                (string)($request['inviter_last_name'] ?? ''),
                (string)($request['inviter_email_or_mobile'] ?? '')
            );
            if ($inviter) {
                $effectiveApproverId = (string)$inviter['id'];
            }
        }

        // If caller is specified and differs from the original inviter, check if 20-min escalation applies:
        // Any approved member of the family can approve once 20 minutes have passed or request was broadcasted.
        if ($approverId && $effectiveApproverId && $approverId !== $effectiveApproverId) {
            $cleanCode = strtoupper(trim(str_replace('#', '', (string)$request['family_code'])));
            $stmtChkFam = $this->pdo->prepare(
                'SELECT 1 FROM user_families WHERE user_id = ? AND UPPER(TRIM(REPLACE(family_code, "#", ""))) = ? AND status = "approved" LIMIT 1'
            );
            $stmtChkFam->execute([$approverId, $cleanCode]);
            $isApprovedFamilyMember = (bool)$stmtChkFam->fetchColumn();

            if (!$isApprovedFamilyMember) {
                $stmtChkPersonal = $this->pdo->prepare(
                    'SELECT 1 FROM personal
                     WHERE id = ?
                       AND famCode IS NOT NULL
                       AND famCode != ""
                       AND UPPER(TRIM(REPLACE(famCode, "#", ""))) = ?
                     LIMIT 1'
                );
                $stmtChkPersonal->execute([$approverId, $cleanCode]);
                $isApprovedFamilyMember = (bool)$stmtChkPersonal->fetchColumn();
            }

            if (!$isApprovedFamilyMember) {
                error_log("[FamilyCodeApprovalService] approveRequest denied: user {$approverId} is not an approved member of {$cleanCode}");
                return false;
            }

            // Approver is a verified family member
            $effectiveApproverId = $approverId;
        }

        try {
            $this->pdo->beginTransaction();

            // 1. Update family_approval_requests
            $stmt = $this->pdo->prepare(
                'UPDATE family_approval_requests
                 SET status = "approved", approver_id = ?, approved_at = NOW()
                 WHERE no = ? AND status = "pending"'
            );
            $stmt->execute([$effectiveApproverId, $requestId]);

            // RFC-0004: a birth/maiden-family link never moves the requester's primary family code.
            if (($request['purpose'] ?? 'join') === 'birth_link') {
                if (!$this->linkBirthFamily((string)$request['id'], (string)$request['family_code'])) {
                    throw new \RuntimeException('birth family link failed');
                }
                $this->pdo->commit();
                return true;
            }

            // 2. Link user in code_mgt, personal table, otherFamily, and user_families
            $userId = (string)$request['id'];
            $familyCode = (string)$request['family_code'];
            $cleanCode = strtoupper(trim(str_replace('#', '', $familyCode)));

            $stmtChkCode = $this->pdo->prepare('SELECT no FROM code_mgt WHERE id = ? LIMIT 1');
            $stmtChkCode->execute([$userId]);
            if ($stmtChkCode->fetch()) {
                $stmtCode = $this->pdo->prepare('UPDATE code_mgt SET code = ?, updated_at = NOW() WHERE id = ?');
                $stmtCode->execute([$cleanCode, $userId]);
            } else {
                $stmtCode = $this->pdo->prepare('INSERT INTO code_mgt (id, code) VALUES (?, ?)');
                $stmtCode->execute([$userId, $cleanCode]);
            }

            // 3. Update personal table (the primary source of truth for famCode across the platform)
            $stmtPersonal = $this->pdo->prepare('UPDATE personal SET famCode = ? WHERE id = ?');
            $stmtPersonal->execute([$cleanCode, $userId]);

            // 4. Ensure otherFamily record exists without overwriting maternal/maiden otherFamCode
            $stmtOther = $this->pdo->prepare('INSERT INTO otherFamily (id) VALUES (?) ON DUPLICATE KEY UPDATE id = id');
            $stmtOther->execute([$userId]);

            // 5. Update or insert into user_families
            $stmtFam = $this->pdo->prepare(
                'INSERT INTO user_families (user_id, family_code, status, role) VALUES (?, ?, "approved", "member")
                 ON DUPLICATE KEY UPDATE status = "approved"'
            );
            $stmtFam->execute([$userId, $cleanCode]);

            $this->pdo->commit();

            // 6. Refresh active session if the approved user is the current session user
            if (isset($_SESSION['id']) && (string)$_SESSION['id'] === $userId) {
                $_SESSION['famCode'] = $cleanCode;
                $currentCodes = $_SESSION['famCodes'] ?? [];
                if (!is_array($currentCodes)) {
                    $currentCodes = [$cleanCode];
                } elseif (!in_array($cleanCode, $currentCodes, true)) {
                    $currentCodes[] = $cleanCode;
                }
                $_SESSION['famCodes'] = $currentCodes;
            }

            // 7. Auto-claim or initialize tree node for the user in the new family
            try {
                $memberData = [];
                $stmtMember = $this->pdo->prepare('SELECT * FROM personal WHERE id = ?');
                $stmtMember->execute([$userId]);
                $pRow = $stmtMember->fetch(PDO::FETCH_ASSOC);
                if (is_array($pRow)) {
                    $memberData = $pRow;
                }
                \App\services\FamilyClaimService::claimOrInitializeNode($cleanCode, $userId, $memberData);
            } catch (\Throwable $nodeEx) {
                error_log('[FamilyCodeApprovalService] Node auto-claim warning: ' . $nodeEx->getMessage());
            }

            // 8. Broadcast family join announcement to all members with the same family code
            try {
                \App\services\FamilyJoinAnnouncementService::broadcastNewMemberAnnouncement(
                    $cleanCode,
                    $userId,
                    $effectiveApproverId
                );
            } catch (\Throwable $annEx) {
                error_log('[FamilyCodeApprovalService] Join announcement warning: ' . $annEx->getMessage());
            }

            // 9. Send welcome & approval confirmation notification to the newly approved member
            try {
                $notifService = new NotificationService($this->pdo);
                $notifService->sendApprovalConfirmationNotification($userId, $cleanCode);
            } catch (\Throwable $confEx) {
                error_log('[FamilyCodeApprovalService] Approval confirmation notification warning: ' . $confEx->getMessage());
            }

            return true;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('[FamilyCodeApprovalService] approveRequest transaction failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Deny an approval request atomically
     */
    public function denyRequest(int $requestId): bool
    {
        $request = $this->getApprovalRequest($requestId);
        if (!$request || $request['status'] !== 'pending') {
            return false;
        }

        try {
            $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare(
                'UPDATE family_approval_requests
                 SET status = "denied", approved_at = NOW()
                 WHERE no = ? AND status = "pending"'
            );
            $stmt->execute([$requestId]);

            // Remove pending record from user_families if present
            $stmtUserFam = $this->pdo->prepare(
                "DELETE FROM user_families WHERE user_id = ? AND family_code = ? AND status = 'pending'"
            );
            $stmtUserFam->execute([(string)$request['id'], (string)$request['family_code']]);

            $this->pdo->commit();
            return true;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('[FamilyCodeApprovalService] denyRequest transaction failed: ' . $e->getMessage());
            return false;
        }
    }


    /**
     * Get unapproved requests that need reminders (2 days old)
     * @return array<int, array<string, mixed>>
     */
    public function getRequestsNeedingReminders(): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM family_approval_requests
             WHERE status = "pending"
             AND reminder_sent_at IS NULL
             AND created_at <= DATE_SUB(NOW(), INTERVAL 2 DAY)
             ORDER BY created_at ASC'
        );
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Mark reminder as sent
     * @psalm-suppress PossiblyUnusedReturnValue
     */
    public function markReminderSent(int $requestId): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE family_approval_requests
             SET reminder_sent_at = NOW()
             WHERE no = ?'
        );

        return $stmt->execute([$requestId]);
    }

    /**
     * Expire old pending requests
     */
    public function expireOldRequests(): int
    {
        $stmt = $this->pdo->prepare(
            'UPDATE family_approval_requests
             SET status = "expired"
             WHERE status = "pending" AND request_expires_at < NOW()'
        );

        $stmt->execute();
        return $stmt->rowCount();
    }

    /**
     * Link approved user to family code (replace temp code with real code across all tables)
     * @psalm-suppress PossiblyUnusedReturnValue
     */
    public function linkUserToFamily(string $userId, string $familyCode): bool
    {
        $cleanCode = strtoupper(trim(str_replace('#', '', $familyCode)));

        // 1. Update code_mgt
        $stmtChkCode = $this->pdo->prepare('SELECT no FROM code_mgt WHERE id = ? LIMIT 1');
        $stmtChkCode->execute([$userId]);
        if ($stmtChkCode->fetch()) {
            $stmtCode = $this->pdo->prepare('UPDATE code_mgt SET code = ?, updated_at = NOW() WHERE id = ?');
            $stmtCode->execute([$cleanCode, $userId]);
        } else {
            $stmtCode = $this->pdo->prepare('INSERT INTO code_mgt (id, code) VALUES (?, ?)');
            $stmtCode->execute([$userId, $cleanCode]);
        }

        // 2. Update personal table
        $stmtPersonal = $this->pdo->prepare('UPDATE personal SET famCode = ? WHERE id = ?');
        $stmtPersonal->execute([$cleanCode, $userId]);

        // 3. Ensure otherFamily record exists without overwriting maternal/maiden otherFamCode
        $stmtOther = $this->pdo->prepare('INSERT INTO otherFamily (id) VALUES (?) ON DUPLICATE KEY UPDATE id = id');
        $stmtOther->execute([$userId]);

        // 4. Update or insert into user_families
        $stmtFam = $this->pdo->prepare(
            'INSERT INTO user_families (user_id, family_code, status, role) VALUES (?, ?, "approved", "member")
             ON DUPLICATE KEY UPDATE status = "approved"'
        );
        $stmtFam->execute([$userId, $cleanCode]);

        // 5. Refresh active session if the linked user is the current session user
        if (isset($_SESSION['id']) && (string)$_SESSION['id'] === $userId) {
            $_SESSION['famCode'] = $cleanCode;
            $currentCodes = $_SESSION['famCodes'] ?? [];
            if (!is_array($currentCodes)) {
                $currentCodes = [$cleanCode];
            } elseif (!in_array($cleanCode, $currentCodes, true)) {
                $currentCodes[] = $cleanCode;
            }
            $_SESSION['famCodes'] = $currentCodes;
        }

        // 6. Auto-claim or initialize tree node for the user in the new family
        try {
            $memberData = [];
            $stmtMember = $this->pdo->prepare('SELECT * FROM personal WHERE id = ?');
            $stmtMember->execute([$userId]);
            $pRow = $stmtMember->fetch(PDO::FETCH_ASSOC);
            if (is_array($pRow)) {
                $memberData = $pRow;
            }
            \App\services\FamilyClaimService::claimOrInitializeNode($cleanCode, $userId, $memberData);
        } catch (\Throwable $nodeEx) {
            error_log('[FamilyCodeApprovalService] Node auto-claim warning: ' . $nodeEx->getMessage());
        }

        // 7. Broadcast family join announcement to all members with the same family code
        try {
            \App\services\FamilyJoinAnnouncementService::broadcastNewMemberAnnouncement(
                $cleanCode,
                $userId
            );
        } catch (\Throwable $annEx) {
            error_log('[FamilyCodeApprovalService::linkUserToFamily] Join announcement warning: ' . $annEx->getMessage());
        }

        return true;
    }

    /**
     * Generate a unique solo family code based on the surname (exactly 6 characters: 3 letters + 3 digits, e.g. OLA345)
     */
    public function generateUniqueSoloFamilyCode(string $surname): string
    {
        $cleanedSurname = preg_replace('/[^A-Za-z]/', '', $surname);
        if (empty($cleanedSurname)) {
            $cleanedSurname = 'FAM';
        }
        $prefix = strtoupper(substr($cleanedSurname, 0, 3));
        if (strlen($prefix) < 3) {
            $prefix = str_pad($prefix, 3, 'X');
        }

        // Generate and verify uniqueness with bounded retry (e.g. OLA345)
        $attempts = 0;
        do {
            $uniqueNumber = mt_rand(100, 999);
            $candidateCode = $prefix . $uniqueNumber;
            $attempts++;
        } while ($this->familyCodeExists($candidateCode) && $attempts < 10);

        if ($this->familyCodeExists($candidateCode)) {
            $candidateCode = $prefix . mt_rand(100, 999);
        }

        return $candidateCode;
    }

    /**
     * Switch user to a newly generated solo family code in an ACID transaction
     * @param string $userId
     * @param string $surname
     * @param array<string, mixed> $memberData
     * @return string The newly generated family code
     */
    public function switchUserToSoloFamily(string $userId, string $surname, array $memberData = []): string
    {
        $newCode = $this->generateUniqueSoloFamilyCode($surname);

        $wasInTransaction = $this->pdo->inTransaction();
        if (!$wasInTransaction) {
            $this->pdo->beginTransaction();
        }

        try {
            // 1. Update personal table
            $stmtPersonal = $this->pdo->prepare('UPDATE personal SET famCode = ? WHERE id = ?');
            $stmtPersonal->execute([$newCode, $userId]);

            // 2. Update code_mgt table
            $stmtChkCode = $this->pdo->prepare('SELECT no FROM code_mgt WHERE id = ? LIMIT 1');
            $stmtChkCode->execute([$userId]);
            if ($stmtChkCode->fetch()) {
                $stmtCodeMgt = $this->pdo->prepare('UPDATE code_mgt SET code = ?, updated_at = NOW() WHERE id = ?');
                $stmtCodeMgt->execute([$newCode, $userId]);
            } else {
                $stmtCodeMgt = $this->pdo->prepare('INSERT INTO code_mgt (id, code) VALUES (?, ?)');
                $stmtCodeMgt->execute([$userId, $newCode]);
            }

            // 3. Ensure otherFamily record exists without overwriting maternal/maiden otherFamCode
            $stmtOther = $this->pdo->prepare('INSERT INTO otherFamily (id) VALUES (?) ON DUPLICATE KEY UPDATE id = id');
            $stmtOther->execute([$userId]);

            // 4. Update user_families and family_codes registry
            $stmtFam = $this->pdo->prepare(
                'INSERT INTO user_families (user_id, family_code, status, role) VALUES (?, ?, "approved", "admin")
                 ON DUPLICATE KEY UPDATE status = "approved", role = "admin"'
            );
            $stmtFam->execute([$userId, $newCode]);

            $stmtReg = $this->pdo->prepare(
                "INSERT INTO family_codes (code, kind, created_by) VALUES (?, 'primary', ?)
                 ON DUPLICATE KEY UPDATE created_by = IF(created_by IS NULL OR created_by = '', VALUES(created_by), created_by)"
            );
            $stmtReg->execute([$newCode, $userId]);

            // 5. Initialize fresh tree root node in family_nodes for the new code
            try {
                \App\services\FamilyClaimService::claimOrInitializeNode($newCode, $userId, $memberData);
            } catch (\Throwable $nodeEx) {
                error_log('[FamilyCodeApprovalService] Node init warning: ' . $nodeEx->getMessage());
            }

            if (!$wasInTransaction) {
                $this->pdo->commit();
            }

            return $newCode;
        } catch (\Throwable $e) {
            if (!$wasInTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * RFC-0004: attach a user to a birth/maiden family as a verified member WITHOUT touching
     * personal.famCode / code_mgt / session famCode. Joins an open transaction if one exists.
     */
    public function linkBirthFamily(string $userId, string $familyCode): bool
    {
        $clean = strtoupper(trim(str_replace('#', '', $familyCode)));
        if ($userId === '' || $clean === '') {
            return false;
        }

        $own = !$this->pdo->inTransaction();
        if ($own) {
            $this->pdo->beginTransaction();
        }

        try {
            $this->pdo->prepare(
                'INSERT INTO user_families (user_id, family_code, status, role) VALUES (?, ?, "approved", "member")
                 ON DUPLICATE KEY UPDATE status = "approved"'
            )->execute([$userId, $clean]);

            $chk = $this->pdo->prepare('SELECT no FROM otherFamily WHERE id = ? ORDER BY no ASC LIMIT 1');
            $chk->execute([$userId]);
            $rowNo = $chk->fetchColumn();
            if ($rowNo !== false) {
                $this->pdo->prepare('UPDATE otherFamily SET otherFamCode = ?, updated_at = NOW() WHERE no = ?')
                    ->execute([$clean, $rowNo]);
            } else {
                $this->pdo->prepare('INSERT INTO otherFamily (id, otherFamCode) VALUES (?, ?)')
                    ->execute([$userId, $clean]);
            }

            if ($own) {
                $this->pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($own) {
                try {
                    $this->pdo->rollBack();
                } catch (\PDOException) {
                    // no active transaction left to roll back
                }
            }
            error_log((string)json_encode(['event' => 'birth_code.link_failed', 'user_id' => $userId, 'code' => $clean, 'error' => $e->getMessage()]));
            return false;
        }

        if (isset($_SESSION['id']) && (string)$_SESSION['id'] === $userId) {
            $codes = $_SESSION['famCodes'] ?? [];
            $codes = is_array($codes) ? $codes : [$codes];
            if (!in_array($clean, $codes, true)) {
                $codes[] = $clean;
            }
            $_SESSION['famCodes'] = $codes;
        }

        try {
            $stmtMember = $this->pdo->prepare('SELECT * FROM personal WHERE id = ?');
            $stmtMember->execute([$userId]);
            $pRow = $stmtMember->fetch(PDO::FETCH_ASSOC);
            \App\services\FamilyClaimService::claimOrInitializeNode($clean, $userId, is_array($pRow) ? $pRow : []);
        } catch (\Throwable $nodeEx) {
            error_log('[FamilyCodeApprovalService] Birth-link node claim warning: ' . $nodeEx->getMessage());
        }

        // Broadcast family join announcement to all members of the birth family circle
        try {
            \App\services\FamilyJoinAnnouncementService::broadcastNewMemberAnnouncement(
                $clean,
                $userId
            );
        } catch (\Throwable $annEx) {
            error_log('[FamilyCodeApprovalService::linkBirthFamily] Join announcement warning: ' . $annEx->getMessage());
        }

        error_log((string)json_encode(['event' => 'birth_code.linked', 'user_id' => $userId, 'code' => $clean]));
        return true;
    }

    /**
     * Get active pending request for a user
     * @return array<string, mixed>|null
     */
    public function getPendingRequestForUser(string $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM family_approval_requests
             WHERE id = ? AND status = "pending" AND (request_expires_at IS NULL OR request_expires_at > NOW())
             ORDER BY created_at DESC LIMIT 1'
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * Cancel an active pending request for a user
     */
    public function cancelPendingRequest(string $userId): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE family_approval_requests
             SET status = "denied", updated_at = NOW()
             WHERE id = ? AND status = "pending"'
        );
        return $stmt->execute([$userId]);
    }
}
