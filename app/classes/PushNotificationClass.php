<?php
declare(strict_types=1);

namespace App\classes;

use Minishlink\WebPush\WebPush;
use Minishlink\WebPush\Subscription;
use Src\Select;
use Src\Delete;

class PushNotificationClass extends VapidClass
{
    /**
     * Red Team Allowlist for Push Service Endpoints (SSRF Mitigation)
     */
    public static function isAllowedPushEndpoint(string $endpoint): bool
    {
        $parsed = parse_url($endpoint);
        if (!$parsed || empty($parsed['host']) || empty($parsed['scheme']) || $parsed['scheme'] !== 'https') {
            return false;
        }

        $host = strtolower($parsed['host']);
        $allowedSuffixes = [
            'push.apple.com',
            'fcm.googleapis.com',
            'googleapis.com',
            'push.services.mozilla.com',
            'notify.windows.com',
            'push.amazon.com',
        ];

        foreach ($allowedSuffixes as $suffix) {
            if ($host === $suffix || str_ends_with($host, '.' . $suffix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Strip a redundant leading actor/title prefix from the notification body when the
     * push title already displays it (e.g. title "💬 Ajibike Olaogun" + body
     * "Ajibike Olaogun posted a new comment" -> "Posted a new comment").
     */
    public static function deduplicateTitlePrefix(string $title, string $message): string
    {
        $trimmedTitle = trim($title);
        $trimmedMsg = trim($message);
        if ($trimmedTitle === '' || $trimmedMsg === '') {
            return $message;
        }

        // Strip leading emojis/symbols/whitespace from title to isolate the actor or label.
        $cleanTitle = preg_replace('/^[^\p{L}\p{N}]+/u', '', $trimmedTitle);
        $cleanTitle = trim(is_string($cleanTitle) ? $cleanTitle : $trimmedTitle);
        if ($cleanTitle === '') {
            return $message;
        }

        if (mb_stripos($trimmedMsg, $cleanTitle, 0, 'UTF-8') !== 0) {
            return $message;
        }

        $rest = mb_substr($trimmedMsg, mb_strlen($cleanTitle, 'UTF-8'), null, 'UTF-8');
        if (preg_match('/^(?:[:\s—–-]+)(.+)$/us', $rest, $matches) !== 1) {
            return $message;
        }

        $remainder = trim($matches[1]);
        if ($remainder === '') {
            return $message;
        }

        return mb_strtoupper(mb_substr($remainder, 0, 1, 'UTF-8'), 'UTF-8')
            . mb_substr($remainder, 1, null, 'UTF-8');
    }

    /**
     * Send push notifications to a user or list of users
     *
     * @param string|int|array<int, string|int>|null $userId
     * @param string $message
     * @param string|null $url
     * @param string $title
     * @param string $tag
     * @param int|null $badgeCount
     * @param bool $isSilent
     * @param string|null $syncAction
     * @param string|null $targetNotificationId
     * @return bool
     */
    public static function sendPushNotification(
        string|int|array|null $userId,
        string $message,
        ?string $url = null,
        string $title = 'Family Platform',
        string $tag = 'general',
        ?int $badgeCount = null,
        bool $isSilent = false,
        ?string $syncAction = null,
        ?string $targetNotificationId = null,
        bool $forceOutbound = false
    ): bool {
        if (empty($userId)) {
            return false;
        }

        // Emoji / Me-sticker tokens become glyphs (OS notifications are plain text).
        $message = \App\services\EmojiPlainText::humanize($message);
        $title = \App\services\EmojiPlainText::humanize($title);
        $message = self::deduplicateTitlePrefix($title, $message);

        // Never push to real devices during automated test suites.
        // For development/local environments, allow push if forceOutbound is true OR ALLOW_OUTBOUND_NOTIFICATIONS/ALLOW_OUTBOUND_PUSH is set.
        $allowPush = strtolower(trim((string) ($_ENV['ALLOW_OUTBOUND_PUSH'] ?? $_ENV['ALLOW_OUTBOUND_NOTIFICATIONS'] ?? (getenv('ALLOW_OUTBOUND_PUSH') ?: (getenv('ALLOW_OUTBOUND_NOTIFICATIONS') ?: ''))), "'\""));
        if (defined('TESTING_ENV') || (!$forceOutbound && $allowPush !== 'true' && $allowPush !== '1' && Pusher::outboundBlocked())) {
            return false;
        }

        $userIds = is_array($userId) ? $userId : [$userId];
        $publicKey = trim((string) ($_ENV['VAPID_PUBLIC_KEY'] ?? $_SERVER['VAPID_PUBLIC_KEY'] ?? (getenv('VAPID_PUBLIC_KEY') ?: ($_ENV['MIX_VAPID_PUBLIC_KEY'] ?? ''))), "'\"");
        $privateKey = trim((string) ($_ENV['VAPID_PRIVATE_KEY'] ?? $_SERVER['VAPID_PRIVATE_KEY'] ?? (getenv('VAPID_PRIVATE_KEY') ?: ($_ENV['MIX_VAPID_PRIVATE_KEY'] ?? ''))), "'\"");
        $subject = trim((string) ($_ENV['VAPID_SUBJECT'] ?? $_SERVER['VAPID_SUBJECT'] ?? (getenv('VAPID_SUBJECT') ?: 'mailto:support@myfamilyplatform.com')), "'\"");
        $appLogo = trim((string) ($_ENV['APP_LOGO'] ?? $_SERVER['APP_LOGO'] ?? (getenv('APP_LOGO') ?: '/public/img/favicon/android-chrome-192x192.png')), "'\"");

        if (empty($publicKey) || empty($privateKey)) {
            error_log('[PushNotification] VAPID keys not configured in environment.');
            return false;
        }

        $auth = [
            'VAPID' => [
                'subject' => $subject,
                'publicKey' => $publicKey,
                'privateKey' => $privateKey,
            ],
        ];

        try {
            $defaultOptions = [
                'TTL' => $isSilent ? 300 : 86400,
                'urgency' => $isSilent ? 'low' : 'high',
            ];
            $sanitizedTopic = preg_replace('/[^A-Za-z0-9_-]/', '', $tag) ?: 'general';
            $timeout = 3; // Bounded 3-second timeout (Gate 4)
            $clientOptions = [
                'timeout' => 3.0,
                'connect_timeout' => 2.0,
                'allow_redirects' => false,
                'http_errors' => false,
            ];
            $webPush = new WebPush($auth, $defaultOptions, $timeout, $clientOptions);
            $webPush->setReuseVAPIDHeaders(true);

            $payloadArray = [
                'title'                => $title,
                'body'                 => $message,
                'url'                  => $url ?: '/profilePage',
                'icon'                 => $appLogo,
                'badge'                => '/public/img/favicon/favicon-32x32.png',
                'tag'                  => $tag,
                'badgeCount'           => $badgeCount,
                'isSilent'             => $isSilent,
                'syncAction'           => $syncAction,
                'targetNotificationId' => $targetNotificationId,
                'timestamp'            => time() * 1000,
            ];

            $payload = json_encode($payloadArray, JSON_UNESCAPED_SLASHES);
            $hasSubscriptions = false;
            $queuedInBatch = 0;
            $batchLimit = 10; // Bound concurrent cURL TLS buffers on shared hosting

            foreach ($userIds as $uid) {
                $uidStr = (string) $uid;
                $subscriptions = self::getUserPushSubscriptions($uidStr);

                foreach ($subscriptions as $sub) {
                    $endpoint = (string)($sub['endpoint'] ?? '');
                    $p256dh = (string)($sub['p256dhKey'] ?? $sub['p256dh'] ?? '');
                    $authKey = (string)($sub['authKey'] ?? $sub['auth'] ?? '');

                    if ($endpoint === '' || $p256dh === '' || $authKey === '') {
                        continue;
                    }

                    // Red Team SSRF Gatekeeper
                    if (!self::isAllowedPushEndpoint($endpoint)) {
                        error_log("[PushNotification] SSRF Blocked: Invalid push endpoint {$endpoint}");
                        continue;
                    }

                    $subscriptionObject = Subscription::create([
                        'endpoint' => $endpoint,
                        'keys' => [
                            'p256dh' => $p256dh,
                            'auth' => $authKey,
                        ],
                    ]);

                    $subOptions = $defaultOptions;
                    $subHost = strtolower((string) (parse_url($endpoint, PHP_URL_HOST) ?? ''));
                    if ($subHost !== 'push.apple.com' && !str_ends_with($subHost, '.push.apple.com')) {
                        $subOptions['topic'] = $sanitizedTopic;
                    }

                    $webPush->queueNotification($subscriptionObject, $payload ?: null, $subOptions);
                    $hasSubscriptions = true;
                    $queuedInBatch++;

                    if ($queuedInBatch >= $batchLimit) {
                        self::flushAndPrune($webPush);
                        $queuedInBatch = 0;
                    }
                }
            }

            if (!$hasSubscriptions) {
                return false;
            }

            if ($queuedInBatch > 0) {
                self::flushAndPrune($webPush);
            }

            return true;
        } catch (\Throwable $e) {
            error_log('[PushNotification] Exception: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Flush queued WebPush notifications and prune expired (410/404) endpoints.
     */
    private static function flushAndPrune(WebPush $webPush): void
    {
        foreach ($webPush->flush() as $report) {
            $endpoint = $report->getRequest()->getUri()->__toString();
            if ($report->isSuccess()) {
                continue;
            }
            $reason = $report->getReason();
            error_log("[PushNotification] Failed for {$endpoint}: {$reason}");

            // If subscription has expired (410 Gone / 404 Not Found), delete from DB
            if ($report->isSubscriptionExpired()) {
                try {
                    $delQuery = Delete::formAndMatchQuery(
                        selection: 'DELETE_ONE',
                        table: 'pushNotification',
                        identifier1: 'endpoint',
                    );
                    Delete::deleteFn($delQuery, [$endpoint]);
                } catch (\Throwable $e) {
                    error_log("[PushNotification] Prune error: " . $e->getMessage());
                }
            }
        }
    }

    /**
     * Fetch user's active push subscriptions from database
     *
     * @param string $userId
     * @return array<int, array<string, mixed>>
     */
    private static function getUserPushSubscriptions(string $userId): array
    {
        $merged = [];
        $seenEndpoints = [];

        try {
            $rows = Select::selectFn2(
                'SELECT endpoint, p256dhKey, authKey FROM pushNotification WHERE id = ?',
                [$userId]
            );
            $list = !empty($rows) ? (isset($rows[0]) && is_array($rows[0]) ? $rows : [$rows]) : [];
            foreach ($list as $row) {
                $ep = (string)($row['endpoint'] ?? '');
                if ($ep !== '' && !isset($seenEndpoints[$ep])) {
                    $seenEndpoints[$ep] = true;
                    $merged[] = $row;
                }
            }
        } catch (\Throwable $e) {
            error_log('[PushNotification] DB Fetch error (pushNotification): ' . $e->getMessage());
        }

        // Fallback/supplement with centralized user_push_subscriptions table
        try {
            $db = \Src\Db::connect2();
            $stmt = $db->prepare('SELECT endpoint, p256dh AS p256dhKey, auth_token AS authKey FROM user_push_subscriptions WHERE user_id = ?');
            $stmt->execute([$userId]);
            $extraRows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($extraRows as $row) {
                $ep = (string)($row['endpoint'] ?? '');
                if ($ep !== '' && !isset($seenEndpoints[$ep])) {
                    $seenEndpoints[$ep] = true;
                    $merged[] = $row;
                }
            }
        } catch (\Throwable) {
            // Optional table; ignore if absent
        }

        return $merged;
    }
}