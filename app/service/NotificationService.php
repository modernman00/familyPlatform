<?php

namespace App\service;

use PDO;
use Src\functionality\SendEmailFunctionality;

/**
 * Wrapper service for sending approval-related notifications
 * Integrates with PushNotificationClass for in-app + email
 */
class NotificationService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Send approval request notification to inviter (email + in-app push)
     * @param array<string, mixed>|null $newUserInfo
     */
    public function sendFamilyApprovalNotification(
        string $approverId,
        ?array $newUserInfo,
        int $requestId,
        string $familyCode,
        string $approvalToken = ''
    ): void {
        if (!$newUserInfo) {
            return;
        }

        $approverData = $this->getApproverInfo($approverId);
        if (!$approverData) {
            return;
        }

        $approverEmail = trim((string)($approverData['email'] ?? ''));
        $baseUrl = rtrim((string)($_ENV['APP_URL'] ?? getenv('APP_URL') ?: ''), '/');
        $approveUrl = $baseUrl . "/api/family-code/approve/{$requestId}?token={$approvalToken}";
        $denyUrl    = $baseUrl . "/api/family-code/deny/{$requestId}?token={$approvalToken}";

        $emailData = [
            'id'            => $approverId,
            'firstName'     => $approverData['firstName'] ?? 'Family Member',
            'lastName'      => $approverData['lastName'] ?? '',
            'email'         => $approverEmail,
            // New member details shown in the email
            'requesterName' => trim(($newUserInfo['firstName'] ?? '') . ' ' . ($newUserInfo['lastName'] ?? '')),
            'requesterEmail'=> $newUserInfo['email'] ?? '',
            'familyCode'    => $familyCode,
            'approveUrl'    => $approveUrl,
            'denyUrl'       => $denyUrl,
        ];

        try {
            if ($approverEmail !== '' && !\App\classes\Pusher::outboundBlocked()) {
                SendEmailFunctionality::email(
                    'msg/familyApprovalRequest',
                    "Someone wants to join your family network",
                    $emailData,
                    'member'
                );
            }
        } catch (\Throwable $e) {
            error_log('[NotificationService] Email send failed: ' . $e->getMessage());
        }

        // In-app push notification to the designated approver initially (escalates to whole family after 20 mins)
        try {
            // Write to durable notification table for in-app navbar bell & dropdown
            $requesterName = $emailData['requesterName'] ?: 'Someone';
            $cleanCode = strtoupper(trim(str_replace('#', '', $familyCode)));

            $targetRecipients = [$approverId];
            $targetRecipients = array_values(array_unique(array_filter($targetRecipients)));

            $stmt = $this->pdo->prepare("
                INSERT INTO notification 
                (sender_id, receiver_id, sender_name, notification_name, notification_type, notification_content, action_url, notification_status, notification_date)
                VALUES (?, ?, ?, ?, 'Family Request', ?, ?, 'new', NOW())
            ");

            $requesterId = isset($newUserInfo['id']) && is_scalar($newUserInfo['id']) ? (string)$newUserInfo['id'] : 'system';
            foreach ($targetRecipients as $recipientId) {
                if ($requesterId !== 'system' && $requesterId !== '' && (string)$recipientId === $requesterId) {
                    continue;
                }
                $stmt->execute([
                    $requesterId,
                    $recipientId,
                    $requesterName,
                    "Family Join Request",
                    "{$requesterName} wants to join your {$familyCode} family network.",
                    "/profilePage#familyJoinReq-{$requestId}"
                ]);
            }

            \App\classes\PushNotificationClass::sendPushNotification(
                userId: $approverId,
                message: ($emailData['requesterName'] ?: 'Someone') . " wants to join your {$familyCode} family network. Tap to approve or deny.",
                url: "/profilePage",
                title: "New Family Join Request",
                tag: "family-approval-request-{$requestId}"
            );
        } catch (\Throwable $e) {
            error_log('[NotificationService] Push notification failed: ' . $e->getMessage());
        }
    }


    /**
     * Send confirmation notification to the new member (requester) once approved.
     * Fires both an email and an in-app push notification.
     */
    public function sendApprovalConfirmationNotification(
        string $userId,
        string $familyCode
    ): void {
        $userData = $this->getApproverInfo($userId); // reuses the same query shape
        if (!$userData || empty($userData['email'])) {
            return;
        }

        $baseUrl     = rtrim((string)($_ENV['APP_URL'] ?? getenv('APP_URL') ?: ''), '/');
        $profileUrl  = $baseUrl . '/profilePage';

        $emailData = [
            'id'         => $userId,
            'firstName'  => $userData['firstName'] ?? 'Member',
            'lastName'   => $userData['lastName'] ?? '',
            'email'      => $userData['email'],
            'familyCode' => $familyCode,
            'profileUrl' => $profileUrl,
        ];

        try {
            if (!\App\classes\Pusher::outboundBlocked()) {
                SendEmailFunctionality::email(
                    'msg/familyApprovalConfirmed',
                    "You've been approved to join your family network!",
                    $emailData,
                    'member'
                );
            }
        } catch (\Throwable $e) {
            error_log('[NotificationService] Confirmation email failed: ' . $e->getMessage());
        }

        // In-app push & notification table write
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO notification 
                (sender_id, receiver_id, sender_name, notification_name, notification_type, notification_content, action_url, notification_status, notification_date)
                VALUES ('system', ?, 'Family Platform', 'Membership Approved', 'Family Request', ?, '/profilePage', 'new', NOW())
            ");
            $stmt->execute([
                $userId,
                "Great news! You've been approved to join the {$familyCode} family network."
            ]);

            \App\classes\PushNotificationClass::sendPushNotification(
                userId: $userId,
                message: "Great news! You've been approved to join the {$familyCode} family network. Visit your profile to get started.",
                url: '/profilePage',
                title: 'Family Membership Approved 🎉',
                tag: "family-code-confirmed-{$familyCode}"
            );
        } catch (\Throwable $e) {
            error_log('[NotificationService] Confirmation push failed: ' . $e->getMessage());
        }
    }

    /**
     * Send 2-day reminder to requester
     */
    public function sendApprovalReminderToRequester(
        string $userId,
        string $inviterName,
        string $expiresAt
    ): void {
        $email = $this->getEmailForUser($userId);
        if (!$email) {
            return;
        }

        error_log("Reminder sent to $email about pending approval from $inviterName (expires: $expiresAt)");
    }

    /**
     * Send 2-day reminder to approver
     */
    public function sendApprovalReminderToApprover(
        string $approverId,
        string $requesterName,
        int $requestId,
        string $expiresAt
    ): void {
        $email = $this->getEmailForUser($approverId);
        if (!$email) {
            return;
        }

        error_log("Reminder sent to $email about pending approval for $requesterName (request $requestId, expires: $expiresAt)");
    }

    /**
     * Get email for user ID
     */
    private function getEmailForUser(string $userId): ?string
    {
        $stmt = $this->pdo->prepare('SELECT email FROM account WHERE id = ?');
        $stmt->execute([$userId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result['email'] ?? null;
    }

    /**
     * Send a friendly nudge to the designated approver when prompted by a pending member.
     *
     * @param array{id?: string, firstName?: string, lastName?: string, email?: string} $requesterInfo
     */
    public function sendApproverNudgeNotification(
        string $approverId,
        array $requesterInfo,
        int $requestId,
        string $familyCode,
        string $approvalToken = ''
    ): void {
        $approverData = $this->getApproverInfo($approverId);
        if (!$approverData) {
            return;
        }

        $requesterName = trim(($requesterInfo['firstName'] ?? '') . ' ' . ($requesterInfo['lastName'] ?? ''));
        if ($requesterName === '') {
            $requesterName = 'A family member';
        }

        $baseUrl = rtrim((string)($_ENV['APP_URL'] ?? getenv('APP_URL') ?: ''), '/');
        $actionUrl = "/profilePage#familyJoinReq-{$requestId}";

        // 1. In-app notification
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO notification 
                (sender_id, receiver_id, sender_name, notification_name, notification_type, notification_content, action_url, notification_status, notification_date)
                VALUES (?, ?, ?, 'Approval Nudge', 'Family Request', ?, ?, 'new', NOW())
            ");
            $requesterId = !empty($requesterInfo['id']) ? (string)$requesterInfo['id'] : 'system';
            $stmt->execute([
                $requesterId,
                $approverId,
                $requesterName,
                "{$requesterName} sent you a friendly nudge to approve their request to join your {$familyCode} family network.",
                $actionUrl
            ]);
        } catch (\Throwable $e) {
            error_log('[NotificationService] In-app nudge failed: ' . $e->getMessage());
        }

        // 2. Mobile push notification
        try {
            \App\classes\PushNotificationClass::sendPushNotification(
                userId: $approverId,
                message: "👋 {$requesterName} sent you a friendly nudge to approve their family join request.",
                url: "/profilePage",
                title: "Family Approval Nudge",
                tag: "family-nudge-{$requestId}"
            );
        } catch (\Throwable $e) {
            error_log('[NotificationService] Push nudge failed: ' . $e->getMessage());
        }

        // 3. Email notification
        if (!empty($approverData['email'])) {
            try {
                if (!\App\classes\Pusher::outboundBlocked()) {
                    $emailData = [
                        'id' => $approverId,
                        'firstName' => $approverData['firstName'] ?? 'Family Member',
                        'requesterName' => $requesterName,
                        'familyCode' => $familyCode,
                        'approveUrl' => $baseUrl . "/api/family-code/approve/{$requestId}?token={$approvalToken}",
                        'denyUrl' => $baseUrl . "/api/family-code/deny/{$requestId}?token={$approvalToken}"
                    ];
                    \App\controller\email\SendEmailFunctionality::email(
                        'msg/familyApprovalRequest',
                        "Reminder: {$requesterName} is waiting for your approval",
                        $emailData,
                        'member'
                    );
                }
            } catch (\Throwable $e) {
                error_log('[NotificationService] Nudge email failed: ' . $e->getMessage());
            }
        }
    }

    /**
     * Broadcast an approval escalation to ALL approved members with the same family code
     * after 20 minutes have passed without the original inviter approving.
     *
     * @param array{id?: string, firstName?: string, lastName?: string, email?: string} $requesterInfo
     */
    public function sendFamilyEscalationBroadcast(
        int $requestId,
        string $familyCode,
        array $requesterInfo,
        string $approvalToken = ''
    ): void {
        $requesterName = trim(($requesterInfo['firstName'] ?? '') . ' ' . ($requesterInfo['lastName'] ?? ''));
        if ($requesterName === '') {
            $requesterName = 'A family member';
        }

        $cleanCode = strtoupper(trim(str_replace('#', '', $familyCode)));
        $approvalService = new \App\service\FamilyCodeApprovalService($this->pdo);
        $familyMembers = $approvalService->getFamilyMembersForCode($cleanCode);

        $requesterId = !empty($requesterInfo['id']) ? (string)$requesterInfo['id'] : '';
        $actionUrl = "/profilePage#familyJoinReq-{$requestId}";

        $stmt = $this->pdo->prepare("
            INSERT INTO notification 
            (sender_id, receiver_id, sender_name, notification_name, notification_type, notification_content, action_url, notification_status, notification_date)
            VALUES (?, ?, ?, 'Family Request Escalation', 'Family Request', ?, ?, 'new', NOW())
        ");

        foreach ($familyMembers as $member) {
            $recipientId = (string)($member['id'] ?? '');
            if ($recipientId === '' || $recipientId === $requesterId) {
                continue;
            }

            try {
                $stmt->execute([
                    $requesterId ?: 'system',
                    $recipientId,
                    $requesterName,
                    "{$requesterName} is waiting to join your {$cleanCode} family network. Any family member can now review and approve.",
                    $actionUrl
                ]);
            } catch (\Throwable $e) {
                error_log('[NotificationService] In-app escalation failed for ' . $recipientId . ': ' . $e->getMessage());
            }

            try {
                \App\classes\PushNotificationClass::sendPushNotification(
                    userId: $recipientId,
                    message: "🔔 {$requesterName} is waiting to join your family network ({$cleanCode}). Tap to approve or deny.",
                    url: "/profilePage",
                    title: "Family Join Request Broadcast",
                    tag: "family-escalation-{$requestId}"
                );
            } catch (\Throwable $e) {
                // non-blocking
            }
        }

        // Broadcast to Pusher family channel
        try {
            if (class_exists(\App\classes\Pusher::class)) {
                \App\classes\Pusher::broadcastToFamily($cleanCode, 'family-request-escalated', [
                    'requestId' => $requestId,
                    'requesterName' => $requesterName,
                    'familyCode' => $cleanCode,
                    'message' => "{$requesterName} is waiting to join your {$cleanCode} family network. Any family member can now approve."
                ]);
            }
        } catch (\Throwable $e) {
            // non-blocking
        }
    }

    /**
     * Get name + email for an approver
     * @return array<string, string>|null
     */
    private function getApproverInfo(string $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(NULLIF(TRIM(a.email), ''), c.email) AS email, p.firstName, p.lastName
             FROM account a
             LEFT JOIN personal p ON p.id = a.id
             LEFT JOIN contact c ON c.id = a.id
             WHERE a.id = ?
             LIMIT 1"
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}
