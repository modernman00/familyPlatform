<?php
namespace App\controller;

use Src\Select;
use App\classes\Insert;
use Src\CheckToken;
use Src\Exceptions\NotFoundException;
use Src\Update;


final class NotificationController extends Select
{
    // get all the notifications and show on the profile page
    // TODO - Only show notification that are not already clicked on and associated with family member and code 
    /**
     * @return array|null
     */
    public static function index()
    {
        return self::notificationById();
    }

    /**
     * Returns the caller's own notification feed.
     *
     * `notification.receiver_id` holds either a user id or a family code, so the
     * allow-list is built from what the *session* holds — never from the URL
     * segments, which a member could otherwise swap for another family's id/code
     * to read their notifications (IDOR, SEC-1).
     *
     * @return array<int, mixed>|null
     */
    public static function notificationById($id = null, $famCode = null)
    {
        try {
            $userId = isset($_SESSION['id']) ? (string) $_SESSION['id'] : '';
            if ($userId === '') {
                msgException(401, 'Unauthorized');
                return null;
            }

            $approvals = self::getPendingApprovalNotifications($userId);
            $receivers = self::sessionReceiverIds($userId);

            // Trigger idempotent daily check for memories & milestones notifications (at most once per day per session)
            $todayKey = 'memories_notif_checked_' . date('Y-m-d');
            if (empty($_SESSION[$todayKey])) {
                $_SESSION[$todayKey] = true;
                try {
                    $memoryService = new \App\services\MemoryMilestoneService();
                    $primaryFam = is_string($_SESSION['famCode'] ?? null) ? $_SESSION['famCode'] : '';
                    $codes = $_SESSION['famCodes'] ?? ($primaryFam !== '' ? [$primaryFam] : []);
                    $memoryService->dispatchDailyMemoriesAndMilestonesForUser($userId, (array)$codes);
                } catch (\Throwable) {}
            }

            // Trigger idempotent per-minute check for due Family Commitment Web Push & in-app reminders
            $commitmentMinKey = 'commitments_notif_checked_' . date('Y-m-d_H:i');
            if (empty($_SESSION[$commitmentMinKey])) {
                $_SESSION[$commitmentMinKey] = true;
                try {
                    (new \App\services\FamilyCommitmentService())->dispatchDueReminders();
                } catch (\Throwable) {}
            }

            // Read-only: drop the session lock so this does not block the profile
            // page's other concurrent AJAX calls sharing the same session file.
            \releaseSessionLock();

            $placeholders = implode(',', array_fill(0, count($receivers), '?'));
            $query = "SELECT * FROM notification
                WHERE receiver_id IN ($placeholders)
                AND (sender_id IS NULL OR sender_id != ?)
                AND notification_status = ?
                ORDER BY created_at DESC, no DESC";
            $result = Select::selectFn2($query, [...$receivers, $userId, 'new']);
            $enriched = self::enrichWithActionUrls(is_array($result) ? $result : [], $userId);
            $merged = self::sortNotificationsNewestFirst(array_merge($approvals, $enriched));

            msgSuccess(200, $merged);

            return $merged;
        } catch (\Throwable $e) {
            showError($e);
            return null;
        }
    }

    /**
     * Unread notification feed for PwaManager badging sync and in-app bell counters.
     * Returns total unread count along with list of unread items.
     */
    public static function unread(): void
    {
        try {
            $userId = isset($_SESSION['id']) ? (string) $_SESSION['id'] : '';
            if ($userId === '') {
                msgSuccess(200, ['status' => 'success', 'unread_count' => 0, 'count' => 0, 'message' => []]);
                return;
            }

            $approvals = self::getPendingApprovalNotifications($userId);
            $receivers = self::sessionReceiverIds($userId);

            // Trigger idempotent daily check for memories & milestones notifications (at most once per day per session)
            $todayKey = 'memories_notif_checked_' . date('Y-m-d');
            if (empty($_SESSION[$todayKey])) {
                $_SESSION[$todayKey] = true;
                try {
                    $memoryService = new \App\services\MemoryMilestoneService();
                    $primaryFam = is_string($_SESSION['famCode'] ?? null) ? $_SESSION['famCode'] : '';
                    $codes = $_SESSION['famCodes'] ?? ($primaryFam !== '' ? [$primaryFam] : []);
                    $memoryService->dispatchDailyMemoriesAndMilestonesForUser($userId, (array)$codes);
                } catch (\Throwable) {}
            }

            // Trigger idempotent per-minute check for due Family Commitment Web Push & in-app reminders
            $commitmentMinKey = 'commitments_notif_checked_' . date('Y-m-d_H:i');
            if (empty($_SESSION[$commitmentMinKey])) {
                $_SESSION[$commitmentMinKey] = true;
                try {
                    (new \App\services\FamilyCommitmentService())->dispatchDueReminders();
                } catch (\Throwable) {}
            }

            \releaseSessionLock();

            $placeholders = implode(',', array_fill(0, count($receivers), '?'));
            $query = "SELECT * FROM notification
                WHERE receiver_id IN ($placeholders)
                AND (sender_id IS NULL OR sender_id != ?)
                AND notification_status = ?
                ORDER BY created_at DESC, no DESC";
            $result = Select::selectFn2($query, [...$receivers, $userId, 'new']);
            $enriched = self::enrichWithActionUrls(is_array($result) ? $result : [], $userId);
            $merged = self::sortNotificationsNewestFirst(array_merge($approvals, $enriched));
            $count = count($merged);

            msgSuccess(200, [
                'status' => 'success',
                'unread_count' => $count,
                'count' => $count,
                'notifications' => $merged,
                'message' => $merged
            ]);
        } catch (\Throwable $e) {
            msgSuccess(200, ['status' => 'success', 'unread_count' => 0, 'count' => 0, 'message' => []]);
        }
    }

    /**
     * Sort notifications from newest to oldest by created_at (fallback notification_date) and no DESC.
     *
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    private static function sortNotificationsNewestFirst(array $items): array
    {
        usort($items, static function (array $a, array $b): int {
            $timeA = strtotime((string)($a['created_at'] ?? $a['notification_date'] ?? '')) ?: 0;
            $timeB = strtotime((string)($b['created_at'] ?? $b['notification_date'] ?? '')) ?: 0;
            if ($timeA !== $timeB) {
                return $timeB <=> $timeA;
            }
            $noA = is_numeric($a['no'] ?? null) ? (int)$a['no'] : 0;
            $noB = is_numeric($b['no'] ?? null) ? (int)$b['no'] : 0;
            return $noB <=> $noA;
        });

        return $items;
    }

    /**
     * Enriches notification items with canonical, direct action URLs pointing to the exact items.
     *
     * @param array<int, array<string, mixed>> $items
     * @param string $userId
     * @return array<int, array<string, mixed>>
     */
    public static function enrichWithActionUrls(array $items, string $userId = ''): array
    {
        $enriched = [];
        $hasAnniversary = false;
        $staleNotifNos = [];

        foreach ($items as $item) {
            if (is_array($item) && self::isStaleFamilyJoinRequestNotification($item)) {
                if (!empty($item['no']) && is_numeric($item['no'])) {
                    $staleNotifNos[] = (int) $item['no'];
                }
                continue;
            }
            $item['action_url'] = self::resolveNotificationActionUrl($item, $userId);
            if (self::isAnniversaryNotification($item)) {
                $hasAnniversary = true;
                $item['celebration_card_url'] = self::buildAnniversaryCardUrl($item);
                $item['celebration_cards_archive_url'] = '/member/festive-cards#fsArchive';
            }
            $enriched[] = $item;
        }

        if ($hasAnniversary && $userId !== '') {
            $recentCards = self::fetchRecentAnniversaryCards($userId);
            foreach ($enriched as &$item) {
                if (self::isAnniversaryNotification($item)) {
                    $item['celebration_cards'] = $recentCards;
                }
            }
            unset($item);
        }

        if ($staleNotifNos !== []) {
            try {
                $db = \Src\Db::connect2();
                $ph = implode(',', array_fill(0, count($staleNotifNos), '?'));
                $upd = $db->prepare("UPDATE notification SET notification_status = 'deleted', updated_at = NOW() WHERE no IN ($ph)");
                $upd->execute($staleNotifNos);
            } catch (\Throwable) {}
        }

        return $enriched;
    }

    /**
     * Checks whether a persisted 'Family Join Request' notification is stale
     * (requester is already an approved member of the family code, or no
     * pending approval request remains).
     *
     * @param array<string, mixed> $item
     */
    private static function isStaleFamilyJoinRequestNotification(array $item): bool
    {
        $name = (string) ($item['notification_name'] ?? '');
        $content = (string) ($item['notification_content'] ?? '');
        if (stripos($name, 'Family Join Request') === false && stripos($content, 'wants to join your') === false) {
            return false;
        }

        $senderId = trim((string) ($item['sender_id'] ?? ''));
        if ($senderId === '' || $senderId === 'system') {
            return false;
        }

        $familyCode = '';
        if (preg_match('/wants to join your\s+([A-Za-z0-9_-]+)\s+family network/i', $content, $m)) {
            $familyCode = strtoupper(trim($m[1]));
        }

        try {
            $db = \Src\Db::connect2();
            if ($familyCode !== '') {
                $chkMember = $db->prepare(
                    "SELECT 1 FROM user_families WHERE user_id = ? AND UPPER(family_code) = ? AND status = 'approved' LIMIT 1"
                );
                $chkMember->execute([$senderId, $familyCode]);
                if ($chkMember->fetchColumn()) {
                    return true;
                }

                $chkPersonal = $db->prepare(
                    "SELECT 1 FROM personal WHERE id = ? AND UPPER(famCode) = ? AND deleted_at IS NULL LIMIT 1"
                );
                $chkPersonal->execute([$senderId, $familyCode]);
                if ($chkPersonal->fetchColumn()) {
                    return true;
                }

                $chkPending = $db->prepare(
                    "SELECT 1 FROM family_approval_requests
                     WHERE id = ? AND UPPER(family_code) = ? AND status = 'pending'
                       AND (request_expires_at IS NULL OR request_expires_at > NOW())
                     LIMIT 1"
                );
                $chkPending->execute([$senderId, $familyCode]);
                if (!$chkPending->fetchColumn()) {
                    return true;
                }
            }
        } catch (\Throwable) {
            return false;
        }

        return false;
    }

    /**
     * Determines whether a notification represents a wedding or family anniversary.
     *
     * @param array<string, mixed> $notif
     */
    public static function isAnniversaryNotification(array $notif): bool
    {
        $type = strtolower(trim((string)($notif['notification_type'] ?? '')));
        $name = (string)($notif['notification_name'] ?? '');
        $content = (string)($notif['notification_content'] ?? '');

        if ($type === 'anniversary') {
            return true;
        }

        $haystack = $name . ' ' . $content;
        return stripos($haystack, 'anniversary') !== false;
    }

    /**
     * Builds a pre-filled Festive Cards Studio URL for an anniversary notification.
     *
     * @param array<string, mixed> $notif
     */
    private static function buildAnniversaryCardUrl(array $notif): string
    {
        $rawName = trim((string)($notif['notification_name'] ?? ''));
        // Strip leading ring/champagne emojis and "'s Anniversary" suffix for clean recipient pre-fill
        $clean = preg_replace('/^[^\p{L}\p{N}]+/u', '', $rawName) ?? $rawName;
        $recipient = preg_replace("/'s\s+Anniversary$/i", '', trim($clean)) ?? trim($clean);

        $params = [
            'occasion' => 'wedding',
            'headline' => 'Happy Wedding Anniversary',
        ];
        if ($recipient !== '' && strcasecmp($recipient, 'Wedding Anniversary') !== 0 && stripos($recipient, 'Anniversary Milestone') === false) {
            $params['recipient'] = $recipient;
        }

        return '/member/festive-cards?' . http_build_query($params);
    }

    /**
     * Fetches recently created celebratory cards for anniversary occasions within the user's approved families.
     *
     * @return array<int, array{share_token: string, headline: string, sender_name: string, public_url: string}>
     */
    private static function fetchRecentAnniversaryCards(string $userId): array
    {
        try {
            $receivers = self::sessionReceiverIds($userId);
            $famCodes = array_values(array_filter($receivers, static fn(string $id): bool => $id !== $userId && $id !== ''));
            if ($famCodes === []) {
                return [];
            }

            $db = \Src\Db::connect2();
            $placeholders = implode(',', array_fill(0, count($famCodes), '?'));
            $sql = sprintf(
                "SELECT share_token, headline, sender_name
                 FROM festive_cards
                 WHERE fam_code IN (%s)
                   AND deleted_at IS NULL
                   AND occasion IN ('wedding', 'milestone')
                   AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                 ORDER BY id DESC
                 LIMIT 3",
                $placeholders
            );
            $stmt = $db->prepare($sql);
            $stmt->execute($famCodes);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

            $cards = [];
            foreach ($rows as $row) {
                $token = (string)($row['share_token'] ?? '');
                if ($token === '') {
                    continue;
                }
                $cards[] = [
                    'share_token' => $token,
                    'headline' => (string)($row['headline'] ?? 'Anniversary Card'),
                    'sender_name' => (string)($row['sender_name'] ?? 'Family'),
                    'public_url' => '/greetings/f/' . $token,
                ];
            }

            return $cards;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Resolves the canonical action URL for a notification item so that
     * clicking the notification takes the user directly to the item itself.
     *
     * @param array<string, mixed> $notif
     * @param string $userId
     * @return string
     */
    public static function resolveNotificationActionUrl(array $notif, string $userId = ''): string
    {
        // 1. If action_url is already present and non-empty (and more specific than bare / or /profilePage), normalize and return
        if (!empty($notif['action_url']) && is_string($notif['action_url'])) {
            $raw = trim($notif['action_url']);
            if (stripos($raw, 'familyStudio') !== false) {
                return '/organogram/' . ($userId !== '' ? $userId : '') . '?mode=canvas';
            }
            $parsed = parse_url($raw);
            $path = $parsed['path'] ?? '/profilePage';
            $query = isset($parsed['query']) && $parsed['query'] !== '' ? '?' . $parsed['query'] : '';
            $fragment = isset($parsed['fragment']) && $parsed['fragment'] !== '' ? '#' . $parsed['fragment'] : '';
            $isGenericFeedOnly = ($path === '' || $path === '/' || strcasecmp($path, '/profilePage') === 0)
                && $query === ''
                && $fragment === '';
            if (!$isGenericFeedOnly) {
                return ($path !== '' ? $path : '/profilePage') . $query . $fragment;
            }
        }

        $type = (string)($notif['notification_type'] ?? '');
        $name = (string)($notif['notification_name'] ?? '');
        $content = (string)($notif['notification_content'] ?? '');
        $senderId = (string)($notif['sender_id'] ?? '');

        // 2. Check notification_orchestration for pre-computed action_url or data_payload
        try {
            $db = \Src\Db::connect2();
            $stmt = $db->prepare("
                SELECT action_url, tag, data_payload 
                FROM notification_orchestration 
                WHERE (user_id = ? OR family_code = ?)
                  AND (title = ? OR body = ?)
                ORDER BY created_at DESC 
                LIMIT 1
            ");
            $receiverId = (string)($notif['receiver_id'] ?? $userId);
            $stmt->execute([$receiverId, $receiverId, $name, $content]);
            $orch = $stmt->fetch(\PDO::FETCH_ASSOC);
            if ($orch) {
                if (!empty($orch['action_url']) && is_string($orch['action_url'])) {
                    $url = trim($orch['action_url']);
                    if (stripos($url, 'familyStudio') !== false) {
                        return '/organogram/' . ($userId !== '' ? $userId : '') . '?mode=canvas';
                    }
                    if ($url !== '/' && $url !== '') {
                        return $url;
                    }
                }
                if (!empty($orch['data_payload'])) {
                    $payload = json_decode((string)$orch['data_payload'], true);
                    if (is_array($payload)) {
                        if (!empty($payload['event_no'])) {
                            return '/profilePage#linkNotification' . $payload['event_no'];
                        }
                        if (!empty($payload['post_no'])) {
                            $pNo = (int)$payload['post_no'];
                            if (!empty($payload['comment_no'])) {
                                $cNo = (int)$payload['comment_no'];
                                return "/profilePage?post_no={$pNo}&comment_no={$cNo}#comment{$cNo}";
                            }
                            return "/profilePage?post_no={$pNo}#post{$pNo}";
                        }
                    }
                }
            }
        } catch (\Throwable) {
            // Non-blocking fallback
        }

        // 3. Memories & Milestones ("On This Day" flashbacks & family milestone celebrations)
        if (strcasecmp($type, 'Memories') === 0 || strcasecmp($type, 'Milestones') === 0
            || stripos($name, 'Flashback') !== false || stripos($name, 'Memory') !== false
            || (stripos($name, 'Milestone') !== false && stripos($name, 'Event') === false)
            || stripos($content, 'flashback') !== false || stripos($content, 'cherished family memory') !== false || stripos($content, 'memory from') !== false) {
            return '/profilePage#memoriesCard';
        }

        // 3b. Weekly Family Trivia Challenges
        if (strcasecmp($type, 'Trivia') === 0
            || stripos($name, 'Trivia') !== false
            || stripos($content, 'trivia') !== false
            || stripos($content, 'Elder Wisdom') !== false) {
            try {
                $db = \Src\Db::connect2();
                $famCode = is_string($_SESSION['famCode'] ?? null) ? trim($_SESSION['famCode']) : '';
                if ($famCode !== '') {
                    $stmt = $db->prepare("SELECT post_no FROM post WHERE famCode = ? AND (postMessage LIKE '%Weekly Family Trivia%' OR postMessage LIKE '%Sunday Family Ritual%') ORDER BY post_no DESC LIMIT 1");
                    $stmt->execute([$famCode]);
                    $triviaPostNo = $stmt->fetchColumn();
                    if ($triviaPostNo) {
                        $pNo = (int)$triviaPostNo;
                        return "/profilePage?post_no={$pNo}#post{$pNo}";
                    }
                }
            } catch (\Throwable) {}
            return '/member/trivia';
        }

        // 3c. Family Commitments (reminders, shared commitments, check-ins)
        if (str_starts_with(strtolower($type), 'commitment')
            || stripos($name, 'Commitment') !== false
            || stripos($content, 'family commitment') !== false) {
            return '/commitments';
        }

        // 4. Events: Party, Birthday, Wedding, Anniversary, House Warming, Meeting, Reunion, etc.
        $eventTypes = [
            'Party', 'Birthday', 'Wedding', 'Anniversary', 'House Warming', 'House_warming',
            'Remembrance', 'Barbecue', 'Education', 'Naming', 'Meeting', 'Reunion',
            'Holidays', 'Others', 'Event'
        ];
        $isEvent = in_array($type, $eventTypes, true)
            || stripos($name, 'Event') !== false
            || stripos($content, 'added \'') !== false;

        if ($isEvent) {
            try {
                $cleanName = preg_replace('/^🎉\s*New\s+Event:\s*/i', '', $name);
                $cleanName = trim((string)$cleanName);
                if ($cleanName !== '') {
                    $db = \Src\Db::connect2();
                    $stmt = $db->prepare("SELECT no FROM events WHERE eventName = ? ORDER BY no DESC LIMIT 1");
                    $stmt->execute([$cleanName]);
                    $eventNo = $stmt->fetchColumn();
                    if ($eventNo) {
                        return '/profilePage#linkNotification' . $eventNo;
                    }
                }
            } catch (\Throwable) {}

            return '/profilePage#eventHeader';
        }

        // 5. Reels
        if (strcasecmp($type, 'Reel') === 0 || stripos($content, 'reel') !== false || stripos($name, 'reel') !== false || stripos($content, 'video') !== false) {
            if (!empty($notif['action_url']) && is_string($notif['action_url']) && str_contains($notif['action_url'], '/reels')) {
                return $notif['action_url'];
            }
            return '/reels';
        }

        // 6. Family Announcements
        if (strcasecmp($type, 'Announcement') === 0 || stripos($name, 'announcement') !== false || stripos($content, 'announcement') !== false) {
            return '/profilePage#familyAnnouncementsCard';
        }

        // 7. Family Journal / Chronicles
        if (strcasecmp($type, 'Journal') === 0 || strcasecmp($type, 'Chronicle') === 0 || stripos($content, 'chronicle') !== false || stripos($name, 'chronicle') !== false || stripos($content, 'journal') !== false) {
            if (!empty($notif['action_url']) && is_string($notif['action_url']) && str_contains($notif['action_url'], '/familyJournal')) {
                return $notif['action_url'];
            }
            return '/familyJournal';
        }

        // 8. Time Capsules
        if (strcasecmp($type, 'Capsule') === 0 || stripos($name, 'Time Capsule') !== false || stripos($content, 'time capsule') !== false) {
            return '/profilePage#timeCapsuleCard';
        }

        // 9. Posts, Comments and Post Tags
        if (strcasecmp($type, 'Post') === 0 || strcasecmp($type, 'Post Tag') === 0 || strcasecmp($type, 'Comment') === 0 || stripos($name, 'update') !== false || stripos($content, 'tagged you') !== false || stripos($content, 'comment') !== false || stripos($content, 'replied') !== false) {
            try {
                $db = \Src\Db::connect2();
                if ($senderId !== '' && $userId !== '') {
                    $stmt = $db->prepare("SELECT post_no FROM post_tags WHERE user_id = ? AND tagged_by = ? ORDER BY created_at DESC LIMIT 1");
                    $stmt->execute([$userId, $senderId]);
                    $postNo = $stmt->fetchColumn();
                    if ($postNo) {
                        return '/profilePage?post_no=' . (int)$postNo . '#post' . (int)$postNo;
                    }

                    $stmt = $db->prepare("SELECT post_no, comment_no FROM comment WHERE id = ? ORDER BY comment_no DESC LIMIT 1");
                    $stmt->execute([$senderId]);
                    $commentRow = $stmt->fetch(\PDO::FETCH_ASSOC);
                    if ($commentRow && !empty($commentRow['post_no'])) {
                        $pNo = (int)$commentRow['post_no'];
                        $cNo = (int)($commentRow['comment_no'] ?? 0);
                        return $cNo > 0 
                            ? "/profilePage?post_no={$pNo}&comment_no={$cNo}#comment{$cNo}" 
                            : "/profilePage?post_no={$pNo}#post{$pNo}";
                    }

                    $stmt = $db->prepare("SELECT post_no FROM post WHERE id = ? ORDER BY post_no DESC LIMIT 1");
                    $stmt->execute([$senderId]);
                    $postNo = $stmt->fetchColumn();
                    if ($postNo) {
                        return '/profilePage?post_no=' . (int)$postNo . '#post' . (int)$postNo;
                    }
                }
            } catch (\Throwable) {}

            return '/profilePage#middleColumn';
        }

        // 5. Family Join Requests and Approvals
        if (stripos($name, 'Family Join Request') !== false || stripos($content, 'wants to join your') !== false) {
            return '/profilePage#familyJoinRequests';
        }

        // 6. Migration Nudges & Requests
        if (stripos($name, 'Migration Join Request') !== false || stripos($content, 'requested to migrate') !== false) {
            return '/profilePage#migrationRequests';
        }
        if (stripos($name, 'Family Migration Nudge') !== false || stripos($content, 'invited you to migrate') !== false) {
            return '/profilePage#migrationNudges';
        }

        // 7. Friend / Connected Kin Requests
        if (
            strcasecmp($type, 'Friend Request') === 0
            || strcasecmp($type, 'Connected Kin Request') === 0
            || stripos($name, 'Friend Request') !== false
            || stripos($name, 'Connected Kin Request') !== false
        ) {
            return '/profilePage#friendRequestsCard';
        }

        // 8. Lineage / Family Tree / Dynasty Milestones / Onboarding
        if (strcasecmp($type, 'onboarding') === 0 || strcasecmp($type, 'Lineage') === 0 || stripos($content, 'family tree') !== false || stripos($content, 'family branch') !== false || stripos($content, 'dynasty') !== false) {
            return '/organogram/' . ($userId !== '' ? $userId : '') . '?mode=canvas';
        }

        return '/profilePage';
    }

    /**
     * Synthesize notification items for pending family approval requests so
     * that navbar bell, dropdown, and PWA counters seamlessly reflect them.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function getPendingApprovalNotifications(string $userId): array
    {
        try {
            $famCode = (string)($_SESSION['famCode'] ?? '');
            if ($famCode === '' && !empty($_SESSION['famCodes']) && is_array($_SESSION['famCodes'])) {
                $firstCode = reset($_SESSION['famCodes']);
                if (is_string($firstCode)) {
                    $famCode = $firstCode;
                }
            }

            $approvalService = new \App\service\FamilyCodeApprovalService(\Src\Db::connect2());
            $requests = $approvalService->getPendingApprovalsWithDetails($userId, $famCode !== '' ? $famCode : null);

            $dismissed = isset($_SESSION['dismissed_far']) && is_array($_SESSION['dismissed_far']) 
                ? $_SESSION['dismissed_far'] 
                : [];
            $notifications = [];

            foreach ($requests as $req) {
                $senderId = (string)($req['id'] ?? 'system');
                if ($senderId !== '' && $senderId === $userId) {
                    continue;
                }

                $farNo = 'far_' . ($req['no'] ?? '');
                if (in_array($farNo, $dismissed, true)) {
                    continue;
                }

                $requesterName = (string)($req['requesterName'] ?? 'New Member');
                $code = (string)($req['family_code'] ?? '');

                // Skip if the requester is already an approved member of this family code
                if ($senderId !== '' && $senderId !== 'system' && $code !== '') {
                    $db = \Src\Db::connect2();
                    $chkUf = $db->prepare("SELECT 1 FROM user_families WHERE user_id = ? AND UPPER(family_code) = UPPER(?) AND status = 'approved' LIMIT 1");
                    $chkUf->execute([$senderId, $code]);
                    if ($chkUf->fetchColumn()) {
                        continue;
                    }
                    $chkPers = $db->prepare("SELECT 1 FROM personal WHERE id = ? AND UPPER(famCode) = UPPER(?) AND deleted_at IS NULL LIMIT 1");
                    $chkPers->execute([$senderId, $code]);
                    if ($chkPers->fetchColumn()) {
                        continue;
                    }
                }

                $expiresSuffix = '';
                if (!empty($req['request_expires_at'])) {
                    $expTs = strtotime((string) $req['request_expires_at']);
                    if ($expTs !== false && $expTs > 0) {
                        $expiresSuffix = ' (Expires ' . date('j M Y', $expTs) . ')';
                    }
                }

                $notifications[] = [
                    'no' => $farNo,
                    'sender_id' => $senderId,
                    'sender_name' => $requesterName,
                    'notification_name' => 'Family Join Request',
                    'notification_type' => 'Family Request',
                    'notification_content' => "{$requesterName} wants to join your {$code} family network.{$expiresSuffix}",
                    'notification_status' => 'new',
                    'notification_date' => (string)($req['created_at'] ?? date('Y-m-d H:i:s')),
                    'created_at' => (string)($req['created_at'] ?? date('Y-m-d H:i:s')),
                    'action_url' => '/profilePage#familyJoinReq-' . ($req['no'] ?? ''),
                ];
            }

            return $notifications;
        } catch (\Throwable $e) {
            error_log('[NotificationController] Failed to get pending approval notifications: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * The set of receiver_id values the current session is entitled to read:
     * the user's own id plus every approved family code on the session.
     *
     * @return array<int, string>
     */
    private static function sessionReceiverIds(string $userId): array
    {
        $receivers = [$userId];

        $famCodes = $_SESSION['famCodes'] ?? [];
        if (is_string($famCodes)) {
            $famCodes = [$famCodes];
        }
        if (is_array($famCodes)) {
            foreach ($famCodes as $fc) {
                if (is_string($fc) && $fc !== '') {
                    $receivers[] = $fc;
                }
            }
        }

        if (!empty($_SESSION['famCode']) && is_string($_SESSION['famCode'])) {
            $receivers[] = $_SESSION['famCode'];
        }

        try {
            $db = \Src\Db::connect2();
            $stmt = $db->prepare("SELECT family_code FROM user_families WHERE user_id = ? AND status = 'approved'");
            $stmt->execute([$userId]);
            $dbCodes = $stmt->fetchAll(\PDO::FETCH_COLUMN);
            if ($dbCodes) {
                foreach ($dbCodes as $dbc) {
                    if (is_string($dbc) && $dbc !== '') {
                        $receivers[] = $dbc;
                    }
                }
            }
        } catch (\Throwable $e) {
            // fallback gracefully to session cache
        }

        return array_values(array_unique($receivers));
    }

    // make notification as read 
    /**
     * @return void
     */
    public static function notificationRead($no)
    {
        try {
            $no = checkInput($no) ?? null;

            if (!is_string($no)) {
                throw new NotFoundException('Notification No not found');
            }

            $userId = isset($_SESSION['id']) ? (string) $_SESSION['id'] : '';
            if ($userId === '') throw new NotFoundException('Unauthorized');

            \App\controller\BaseController::validateCsrf();

            if ($no === 'all' || $no === 'read-all') {
                self::markAllReadSync();
                return;
            }

            if (str_starts_with($no, 'far_')) {
                if (!isset($_SESSION['dismissed_far']) || !is_array($_SESSION['dismissed_far'])) {
                    $_SESSION['dismissed_far'] = [];
                }
                $_SESSION['dismissed_far'][] = $no;
                msgSuccess(200, 'Notification marked as read');
                return;
            }

            // Only dismiss a row the session is actually a recipient of — by
            // user id or by one of its approved family codes.
            $receivers = self::sessionReceiverIds($userId);
            $placeholders = implode(',', array_fill(0, count($receivers), '?'));
            $db = \Src\Db::connect2();
            $stmt = $db->prepare(
                "UPDATE notification SET notification_status = 'deleted', updated_at = NOW()
                 WHERE no = ? AND receiver_id IN ($placeholders)"
            );
            $stmt->execute([$no, ...$receivers]);

            try {
                $stmtOrch = $db->prepare("
                    UPDATE notification_orchestration 
                    SET status = 'read', read_at = NOW() 
                    WHERE id = ? AND (user_id = ? OR family_code IN ($placeholders))
                ");
                $stmtOrch->execute([$no, $userId, ...$receivers]);
            } catch (\Throwable) {}

            // Call msgSuccess after returning the result
            msgSuccess(200, 'Notification marked as read');

            // return $result;
        } catch (\Exception $e) {
            // Handle errors or log them
            showError($e);
        }
    }


    /**
     * Hands out the VAPID public key for browser PushManager subscription.
     * Provides parity with ExecMind's /push/vapid-public-key API endpoint.
     */
    public static function vapidPublicKey(): void
    {
        $publicKey = trim((string) ($_ENV['VAPID_PUBLIC_KEY'] ?? $_SERVER['VAPID_PUBLIC_KEY'] ?? (getenv('VAPID_PUBLIC_KEY') ?: ($_ENV['MIX_VAPID_PUBLIC_KEY'] ?? ''))), "'\"");
        http_response_code(200);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status' => 'success',
            'publicKey' => $publicKey,
            'message' => ['publicKey' => $publicKey]
        ]);
        if (!defined('TESTING_ENV')) {
            exit;
        }
    }

    /**
     * Defensively verify CSRF token across custom headers, JSON payload, and form posts.
     * Prevents false-positive drops on FastCGI environments, PWA background sync, and mobile browsers.
     *
     * @param array<string, mixed> $inputData Parsed JSON request payload
     * @return bool True if valid CSRF token is provided, false otherwise
     */
    private static function verifyCsrf(array $inputData = []): bool
    {
        $sessionToken = (string) ($_SESSION['token'] ?? '');
        $cookieToken = (string) ($_COOKIE['XSRF-TOKEN'] ?? '');

        // If session token is missing but valid 64-hex cookie token exists, re-anchor session token
        if ($sessionToken === '' && $cookieToken !== '' && preg_match('/^[0-9a-f]{64}$/Di', $cookieToken)) {
            $sessionToken = $cookieToken;
            $_SESSION['token'] = $cookieToken;
        }

        // 1. Extract token provided by the client (NEVER from $_COOKIE)
        $clientToken = (string) (
            $_SERVER['HTTP_X_XSRF_TOKEN'] 
            ?? $_SERVER['HTTP_X_CSRF_TOKEN'] 
            ?? $_SERVER['HTTP_CSRF_TOKEN'] 
            ?? ''
        );

        if ($clientToken === '' && function_exists('getallheaders')) {
            $headers = getallheaders();
            $clientToken = (string) (
                $headers['X-XSRF-TOKEN'] 
                ?? $headers['X-CSRF-TOKEN'] 
                ?? $headers['X-XSRF-Token'] 
                ?? $headers['X-CSRF-Token'] 
                ?? $headers['x-xsrf-token'] 
                ?? $headers['x-csrf-token'] 
                ?? ''
            );
        }

        // Fall back to JSON payload or form post data
        if ($clientToken === '') {
            $clientToken = (string) (
                $inputData['token'] 
                ?? ($inputData['csrf_token'] 
                ?? ($inputData['_token'] 
                ?? ($_POST['token'] 
                ?? ($_POST['csrf_token'] 
                ?? ($_POST['_token'] ?? '')))))
            );
        }

        if ($clientToken === '') {
            return false;
        }

        $decodedClientToken = urldecode($clientToken);

        // 2. Validate against session token using constant-time comparison
        if ($sessionToken !== '') {
            if (hash_equals($sessionToken, $clientToken) || hash_equals($sessionToken, $decodedClientToken)) {
                return true;
            }
        }

        // 3. Validate against double-submit XSRF-TOKEN cookie using constant-time comparison
        if ($cookieToken !== '') {
            if (hash_equals($cookieToken, $clientToken) || hash_equals($cookieToken, $decodedClientToken)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Posts subscriber data to the server.
     *
     * This function takes the request body as a JSON object and expects the following
     * properties: 'id', 'subscription' with properties 'endpoint', 'keys' with properties
     * 'p256dh', and 'auth'.
     *
     * It validates the input data and inserts a new subscription or updates an existing
     * one in the 'pushNotification' table.
     *
     * @throws \Exception
     */
    public static function postSubscriberData(): void
    {
        try {
            $rawInput = (string)file_get_contents("php://input");
            $inputData = json_decode($rawInput !== '' ? $rawInput : '', true);
            if (!is_array($inputData)) {
                $inputData = [];
            }

            if (empty($_SESSION['id'])) {
                try {
                    \Src\functionality\SignIn::rehydrateSession();
                } catch (\Throwable) {}
            }
            if (empty($_SESSION['id'])) {
                try {
                    $verify = \Src\functionality\SignIn::verify();
                    if (is_array($verify) && !empty($verify['id'])) {
                        $_SESSION['id'] = cleanSession((string)$verify['id']);
                    }
                } catch (\Throwable) {}
            }

            $sessionUserId = isset($_SESSION['id']) ? cleanSession((string)$_SESSION['id']) : '';
            if (empty($sessionUserId)) {
                msgException(401, 'User authentication required for push subscription');
                return;
            }
            $userId = $sessionUserId;

            // Robust CSRF verification across headers and JSON payload
            if (!self::verifyCsrf($inputData)) {
                msgException(401, 'Unauthorized CSRF Token');
                return;
            }

            // Validate subscription payload
            if (!isset(
                $inputData['endpoint'],
                $inputData['keys']['p256dh'],
                $inputData['keys']['auth']
            ) || empty($inputData['endpoint'])) {
                msgException(422, 'Invalid subscription data');
                return;
            }

            $endpoint = (string)$inputData['endpoint'];
            $p256dhKey = (string)$inputData['keys']['p256dh'];
            $authKey = (string)$inputData['keys']['auth'];

            // Red Team SSRF Safeguard
            if (!\App\classes\PushNotificationClass::isAllowedPushEndpoint($endpoint)) {
                msgException(422, 'Invalid or untrusted push endpoint host');
                return;
            }

            // Red Team Cryptographic Key Hygiene Gate (RFC 8291 / Dr. Viktor Kovács Gate)
            if (method_exists(\Src\PushNotificationService::class, 'isValidPushKeys')
                && !\Src\PushNotificationService::isValidPushKeys($p256dhKey, $authKey)) {
                msgException(422, 'Invalid cryptographic push subscription keys (p256dh / auth)');
                return;
            }

            // Extreme Flood Circuit-Breaker: Limit total subscription pings per session (max 60 / min)
            $floodKey = 'push_sub_total_rate_' . $userId;
            $currentTime = time();
            if (!isset($_SESSION[$floodKey]) || !is_array($_SESSION[$floodKey])) {
                $_SESSION[$floodKey] = [];
            }
            $_SESSION[$floodKey] = array_filter($_SESSION[$floodKey], static function($t) use ($currentTime) {
                return is_int($t) && ($currentTime - $t) < 60;
            });
            if (count($_SESSION[$floodKey]) >= 60) {
                msgException(429, 'Too many subscription requests. Please try again shortly.');
                return;
            }
            $_SESSION[$floodKey][] = $currentTime;

            // Check if subscription already exists for this endpoint and user (prevent cross-user endpoint hijacking)
            $existingSubscription = Select::selectFn2(
                'SELECT no, p256dhKey, authKey, updated_at FROM pushNotification WHERE endpoint = ? AND id = ?',
                [$endpoint, $userId]
            );

            if (!empty($existingSubscription)) {
                $currentSub = $existingSubscription[0];
                // Idempotent Keep-Alive: If endpoint and keys are completely identical, return 200 without lock churn
                if (
                    hash_equals((string)($currentSub['p256dhKey'] ?? ''), $p256dhKey) &&
                    hash_equals((string)($currentSub['authKey'] ?? ''), $authKey)
                ) {
                    $lastUpdated = !empty($currentSub['updated_at']) ? strtotime((string)$currentSub['updated_at']) : 0;
                    if ($lastUpdated === 0 || ($currentTime - $lastUpdated) > 21600) {
                        try {
                            $dbUpd = \Src\Db::connect2();
                            $updStmt = $dbUpd->prepare('UPDATE pushNotification SET updated_at = CURRENT_TIMESTAMP WHERE no = ?');
                            $updStmt->execute([(int)$currentSub['no']]);
                        } catch (\Throwable) {}
                    }
                    msgSuccess(200, 'Subscription already up to date');
                    return;
                }

                // Keys updated for existing endpoint
                $dbUpd = \Src\Db::connect2();
                $updStmt = $dbUpd->prepare('UPDATE pushNotification SET p256dhKey = ?, authKey = ?, updated_at = CURRENT_TIMESTAMP WHERE no = ?');
                $updStmt->execute([$p256dhKey, $authKey, (int)$currentSub['no']]);

                try {
                    \Src\PushNotificationService::registerSubscription($userId, $endpoint, $p256dhKey, $authKey, [
                        'user_agent' => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
                    ]);
                } catch (\Throwable) {}

                msgSuccess(200, 'Subscription updated successfully');
                return;
            }

            // Red Team Anti-Flooding: Rate-limit NEW subscription registration per user session (max 10 / min)
            $rateKey = 'push_sub_new_rate_' . $userId;
            if (!isset($_SESSION[$rateKey]) || !is_array($_SESSION[$rateKey])) {
                $_SESSION[$rateKey] = [];
            }
            $_SESSION[$rateKey] = array_filter($_SESSION[$rateKey], static function($t) use ($currentTime) {
                return is_int($t) && ($currentTime - $t) < 60;
            });
            if (count($_SESSION[$rateKey]) >= 10) {
                msgException(429, 'Too many subscription requests. Please try again shortly.');
                return;
            }
            $_SESSION[$rateKey][] = $currentTime;

            // Table Hygiene: Limit active registered devices per user to 10 by pruning oldest
            $userEndpoints = Select::selectFn2('SELECT no FROM pushNotification WHERE id = ? ORDER BY no ASC', [$userId]);
            if (count($userEndpoints) >= 10) {
                $excess = count($userEndpoints) - 9;
                $dbPrune = \Src\Db::connect2();
                for ($i = 0; $i < $excess; $i++) {
                    $delStmt = $dbPrune->prepare('DELETE FROM pushNotification WHERE no = ?');
                    $delStmt->execute([(int)$userEndpoints[$i]['no']]);
                }
            }

            $db = \Src\Db::connect2();
            $stmt = $db->prepare('INSERT INTO pushNotification (id, endpoint, p256dhKey, authKey) VALUES (?, ?, ?, ?)');
            $stmt->execute([$userId, $endpoint, $p256dhKey, $authKey]);

            // Also sync to centralized user_push_subscriptions table with device telemetry if available
            try {
                \Src\PushNotificationService::registerSubscription($userId, $endpoint, $p256dhKey, $authKey, [
                    'user_agent' => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
                ]);
            } catch (\Throwable) {}

            msgSuccess(200, 'Subscription saved successfully');
        } catch (\Src\Exceptions\HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            error_log('[Push] Subscription registration failed: ' . $e->getMessage());
            msgException(500, 'Failed to save push subscription');
        }
    }

    /**
     * Removes a push subscription for the current user (PUSH-1 — "turn off
     * browser notifications" in Settings, or an unsubscribe from the client).
     * Scoped to the session user so one member can't delete another's rows.
     */
    public static function deleteSubscriberData(): void
    {
        try {
            $rawInput = file_get_contents('php://input');
            $input = json_decode($rawInput !== false ? $rawInput : '', true);
            \App\controller\BaseController::validateCsrf(is_array($input) ? $input : null);

            $userId = isset($_SESSION['id']) ? cleanSession((string) $_SESSION['id']) : '';
            if ($userId === '') {
                msgException(401, 'Unauthorized');
                return;
            }

            $endpoint = is_array($input) && !empty($input['endpoint']) ? (string) $input['endpoint'] : '';

            $db = \Src\Db::connect2();
            if ($endpoint !== '') {
                $stmt = $db->prepare('DELETE FROM pushNotification WHERE id = ? AND endpoint = ?');
                $stmt->execute([$userId, $endpoint]);
            } else {
                // No endpoint given — drop every subscription this user has.
                $stmt = $db->prepare('DELETE FROM pushNotification WHERE id = ?');
                $stmt->execute([$userId]);
            }

            msgSuccess(200, 'Push notifications turned off');
        } catch (\Throwable $e) {
            showError($e);
        }
    }

    /**
     * Accurately calculates unread notification count across in-app notifications and pending approvals.
     */
    public static function getCalculatedUnreadCount(string $userId): int
    {
        if ($userId === '') {
            return 0;
        }

        try {
            $receivers = self::sessionReceiverIds($userId);
            $placeholders = implode(',', array_fill(0, count($receivers), '?'));
            $db = \Src\Db::connect2();
            $stmt = $db->prepare("
                SELECT COUNT(*) FROM notification 
                WHERE receiver_id IN ($placeholders) 
                  AND (sender_id IS NULL OR sender_id != ?) 
                  AND notification_status = 'new'
            ");
            $stmt->execute([...$receivers, $userId]);
            $notifCount = (int)$stmt->fetchColumn();

            $approvals = self::getPendingApprovalNotifications($userId);
            $approvalCount = count($approvals);

            return $notifCount + $approvalCount;
        } catch (\Throwable $e) {
            error_log('[NotificationController] getCalculatedUnreadCount error: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Synchronized Cross-Device Batch Mark All as Read.
     * Updates notification table, notification_orchestration, dismisses pending approvals in session,
     * and broadcasts Pusher sync event to active open tabs.
     */
    public static function markAllReadSync(): void
    {
        try {
            $userId = isset($_SESSION['id']) ? cleanSession((string) $_SESSION['id']) : '';
            if (!is_string($userId) || $userId === '') {
                msgException(401, 'Unauthorized');
                return;
            }

            \App\controller\BaseController::validateCsrf();

            $db = \Src\Db::connect2();
            $receivers = self::sessionReceiverIds($userId);
            $placeholders = implode(',', array_fill(0, count($receivers), '?'));

            // 1. Update in-app notification table for the user and their family receivers
            $stmt = $db->prepare("
                UPDATE notification 
                SET notification_status = 'deleted', updated_at = NOW() 
                WHERE receiver_id IN ($placeholders) 
                  AND notification_status = 'new'
            ");
            $stmt->execute($receivers);

            // 2. Update notification_orchestration table
            try {
                $orchStmt = $db->prepare("
                    UPDATE notification_orchestration 
                    SET status = 'read', read_at = NOW() 
                    WHERE (user_id = ? OR family_code IN ($placeholders)) 
                      AND status = 'pending'
                ");
                $orchStmt->execute([$userId, ...$receivers]);
            } catch (\Throwable $e) {
                error_log('[NotificationController] markAllReadSync orchestration error: ' . $e->getMessage());
            }

            // 3. Dismiss any pending family approval cards in session
            try {
                $approvals = self::getPendingApprovalNotifications($userId);
                if (!isset($_SESSION['dismissed_far']) || !is_array($_SESSION['dismissed_far'])) {
                    $_SESSION['dismissed_far'] = [];
                }
                foreach ($approvals as $appr) {
                    if (!empty($appr['no'])) {
                        $_SESSION['dismissed_far'][] = (string)$appr['no'];
                    }
                }
                $_SESSION['dismissed_far'] = array_values(array_unique($_SESSION['dismissed_far']));
            } catch (\Throwable $e) {}

            // 4. Broadcast Pusher sync event to active open tabs
            try {
                $pusher = \App\classes\Pusher::pusher();
                if ($pusher !== null) {
                    $cleanUid = preg_replace('/[^A-Za-z0-9_-]/', '', $userId);
                    $pusher->trigger("private-user-{$cleanUid}", 'notification-synced', [
                        'action' => 'MARK_ALL_READ',
                        'unread_count' => 0,
                    ]);
                }
            } catch (\Throwable) {}

            msgSuccess(200, 'All notifications marked as read', [
                'status' => 'success',
                'unread_count' => 0,
                'count' => 0
            ]);
        } catch (\Throwable $e) {
            error_log('[NotificationController] markAllReadSync error: ' . $e->getMessage());
            msgException(500, 'Failed to mark all notifications as read');
        }
    }

    /**
     * Synchronized cross-device mark-as-read API.
     * Marks notification read, emits Pusher sync event, and triggers silent push dismiss.
     */
    public static function markAsReadSync(?string $notifId = null): void
    {
        try {
            $userId = isset($_SESSION['id']) ? cleanSession((string) $_SESSION['id']) : '';
            if (!is_string($userId) || $userId === '') {
                msgException(401, 'Unauthorized');
                return;
            }

            if (empty($notifId)) {
                $rawInput = file_get_contents('php://input');
                $input = json_decode($rawInput !== false ? $rawInput : '', true);
                $notifId = is_array($input) && !empty($input['id']) ? (string)$input['id'] : '';
            }

            if (empty($notifId)) {
                msgException(422, 'Notification ID required');
                return;
            }

            if ($notifId === 'all' || $notifId === 'read-all') {
                self::markAllReadSync();
                return;
            }

            $success = \App\services\NotificationOrchestrator::markAsRead($notifId, $userId);

            // Also ensure in-app notification table is updated
            try {
                $receivers = self::sessionReceiverIds($userId);
                $placeholders = implode(',', array_fill(0, count($receivers), '?'));
                $db = \Src\Db::connect2();
                $stmt = $db->prepare(
                    "UPDATE notification SET notification_status = 'deleted', updated_at = NOW()
                     WHERE (no = ? OR notification_name = ?) AND receiver_id IN ($placeholders)"
                );
                $stmt->execute([$notifId, $notifId, ...$receivers]);
            } catch (\Throwable) {}

            if ($success) {
                msgSuccess(200, 'Notification marked as read across all devices');
            } else {
                msgException(400, 'Could not update notification state');
            }
        } catch (\Throwable $e) {
            error_log('[NotificationController] markAsReadSync error: ' . $e->getMessage());
            msgException(500, 'Server error syncing notification');
        }
    }

    /**
     * Lightweight client presence ping when PWA tab is active.
     */
    public static function recordClientPresence(): void
    {
        try {
            $userId = isset($_SESSION['id']) ? cleanSession((string) $_SESSION['id']) : '';
            if (!is_string($userId) || $userId === '') {
                msgException(401, 'Unauthorized');
                return;
            }

            $userChannel = \App\classes\Pusher::userChannel($userId);
            \App\services\NotificationOrchestrator::updatePresence($userId, $userChannel, true);

            $unreadCount = self::getCalculatedUnreadCount($userId);
            msgSuccess(200, 'Presence updated', ['unread_count' => $unreadCount, 'count' => $unreadCount]);
        } catch (\Throwable $e) {
            error_log('[NotificationController] presence error: ' . $e->getMessage());
            msgException(500, 'Failed to update presence');
        }
    }

    /**
     * Meta/Facebook Standard: Synchronises real-time unread count for OS app badging and tab counters.
     */
    public static function getUnreadCountSync(): void
    {
        try {
            $userId = isset($_SESSION['id']) ? cleanSession((string) $_SESSION['id']) : '';
            if (!is_string($userId) || $userId === '') {
                msgSuccess(200, 'Unread count', ['unread_count' => 0, 'count' => 0]);
                return;
            }

            $unreadCount = self::getCalculatedUnreadCount($userId);
            msgSuccess(200, 'Unread count', [
                'status' => 'success',
                'unread_count' => $unreadCount,
                'count' => $unreadCount
            ]);
        } catch (\Throwable $e) {
            error_log('[NotificationController] unread count error: ' . $e->getMessage());
            msgSuccess(200, 'Unread count fallback', ['unread_count' => 0, 'count' => 0]);
        }
    }

    /**
     * Pusher webhook receiver for channel_occupied / channel_vacated events.
     */
    public static function handlePusherWebhook(): void
    {
        try {
            $rawBody = (string)file_get_contents('php://input');
            $pusherSecret = trim((string)($_ENV['PUSHER_APP_SECRET'] ?? getenv('PUSHER_APP_SECRET') ?: ''));
            if ($pusherSecret !== '') {
                $signature = trim((string)($_SERVER['HTTP_X_PUSHER_SIGNATURE'] ?? ''));
                $expectedSig = hash_hmac('sha256', $rawBody, $pusherSecret);
                if ($signature === '' || !hash_equals($expectedSig, $signature)) {
                    http_response_code(401);
                    echo json_encode(['error' => 'Invalid webhook signature']);
                    return;
                }
            }

            $data = json_decode($rawBody, true);

            if (!is_array($data) || empty($data['events']) || !is_array($data['events'])) {
                http_response_code(400);
                echo json_encode(['error' => 'Invalid webhook payload']);
                return;
            }

            foreach ($data['events'] as $event) {
                $channel = $event['channel'] ?? '';
                $name = $event['name'] ?? ''; // 'channel_occupied' or 'channel_vacated'

                if (preg_match('/^private-user-(.+)$/', $channel, $matches)) {
                    $userId = $matches[1];
                    $isActive = ($name === 'channel_occupied');
                    \App\services\NotificationOrchestrator::updatePresence($userId, $channel, $isActive);
                }
            }

            http_response_code(200);
            echo json_encode(['status' => 'ok']);
        } catch (\Throwable $e) {
            error_log('[NotificationController] Webhook error: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['error' => 'Webhook processing failed']);
        }
    }

    /**
     * Dispatch an immediate live test notification across In-App, Socket, and PWA WebPush.
     * Accessible from Account Settings to verify device receipt.
     */
    public static function sendTestNotification(): void
    {
        try {
            $userId = isset($_SESSION['id']) ? cleanSession((string) $_SESSION['id']) : '';
            if (!is_string($userId) || $userId === '') {
                msgException(401, 'Unauthorized');
                return;
            }

            $rawInput = (string)file_get_contents('php://input');
            $input = json_decode($rawInput !== '' ? $rawInput : '', true);
            $inputData = is_array($input) ? $input : [];

            // CSRF validation
            if (!self::verifyCsrf($inputData)) {
                msgException(401, 'Unauthorized CSRF Token');
                return;
            }

            $db = \Src\Db::connect2();
            $stmt = $db->prepare('SELECT COUNT(*) FROM pushNotification WHERE id = ?');
            $stmt->execute([$userId]);
            $endpointCount = (int)$stmt->fetchColumn();

            $timestamp = date('H:i:s');
            $testTitle = 'FamilyPlatform Live Alert 🔔';
            $testBody = "Test notification received successfully at {$timestamp}! Push notifications are operating normally.";
            $actionUrl = '/profilePage';

            // Insert durable in-app notification row (defensive schema fallback)
            try {
                $insertStmt = $db->prepare("
                    INSERT INTO notification 
                    (sender_id, receiver_id, sender_name, notification_name, notification_type, notification_content, action_url, notification_status, notification_date)
                    VALUES ('system', ?, 'Family Platform', ?, 'Test', ?, ?, 'new', NOW())
                ");
                $insertStmt->execute([
                    $userId,
                    $testTitle,
                    $testBody,
                    $actionUrl
                ]);
            } catch (\Throwable $dbErr) {
                try {
                    $fallbackInsert = $db->prepare("
                        INSERT INTO notification 
                        (sender_id, receiver_id, sender_name, notification_name, notification_type, notification_content, notification_status, notification_date)
                        VALUES ('system', ?, 'Family Platform', ?, 'Test', ?, 'new', NOW())
                    ");
                    $fallbackInsert->execute([
                        $userId,
                        $testTitle,
                        $testBody
                    ]);
                } catch (\Throwable) {}
            }

            // Dispatch PWA Web Push if endpoints exist
            $pushSent = false;
            if ($endpointCount > 0) {
                $pushSent = \App\classes\PushNotificationClass::sendPushNotification(
                    userId: $userId,
                    message: $testBody,
                    url: $actionUrl,
                    title: $testTitle,
                    tag: 'test-notification-' . time(),
                    forceOutbound: true
                );
            }

            // Broadcast real-time Pusher event
            try {
                $pusher = \App\classes\Pusher::pusher();
                if ($pusher !== null) {
                    $pusher->trigger("private-user-{$userId}", 'new-notification', [
                        'title' => $testTitle,
                        'body' => $testBody,
                        'action_url' => $actionUrl,
                    ]);
                }
            } catch (\Throwable) {}

            $textMessage = $endpointCount > 0 
                ? "Test notification dispatched to {$endpointCount} registered device(s)." 
                : "In-app test notification created. Note: 0 push endpoints are registered on the server for your account. Please tap 'Enable Notifications' on this device.";

            http_response_code(200);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'status' => 'success',
                'endpoints_registered' => $endpointCount,
                'push_dispatched' => $pushSent,
                'message' => $textMessage
            ]);
            if (!defined('TESTING_ENV')) {
                exit;
            }
        } catch (\Src\Exceptions\HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            error_log('[NotificationController] sendTestNotification error: ' . $e->getMessage());
            msgException(500, 'Failed to send test notification');
        }
    }
}
