<?php
declare(strict_types=1);

namespace App\controller\members;

use App\controller\BaseController;
use App\model\Reel;
use App\model\AllMembersData;
use App\classes\PushNotificationClass;
use App\classes\VideoParser;
use App\services\AnalyticsService;
use Src\Db;
use Src\functionality\SignIn;
use Exception;

final class ReelsController extends BaseController
{
    /**
     * Render the Full-Screen Immersive Family Reels View
     */
    public function index(): void
    {
        try {
            $targetReelId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
            $targetReel = null;
            if ($targetReelId > 0) {
                $targetReel = Reel::getReelById($targetReelId);
            }

            $baseUrl = rtrim((string)($_ENV['APP_URL'] ?? getenv('APP_URL') ?: 'https://myfamilyplatform.com'), '/');

            $ogMeta = null;
            if ($targetReel) {
                $reelAuthorId = (string)($targetReel['user_id'] ?? '');
                $sessionViewerId = trim((string)($_SESSION['id'] ?? ''));
                $dbReels = Db::connect2();

                if ($sessionViewerId !== '' && $reelAuthorId !== '' && \App\services\MemberRestrictionService::isRestricted($dbReels, $reelAuthorId, $sessionViewerId, 'reels')) {
                    $targetReel = null;
                } else {
                    $isAuthorRestricted = $reelAuthorId !== '' && \App\services\MemberRestrictionService::authorHasAnyRestriction($dbReels, $reelAuthorId, 'reels');
                    if ($isAuthorRestricted) {
                        $ogMeta = [
                            'title' => 'Family Reel on FamilyPlatform',
                            'description' => 'Sign in to FamilyPlatform to view moments shared with your family circle.',
                            'image' => $baseUrl . '/public/img/og-invite.jpg',
                            'url' => $baseUrl . '/reels',
                        ];
                    } else {
                        $creatorName = trim(($targetReel['firstName'] ?? 'Family') . ' ' . ($targetReel['lastName'] ?? ''));
                        $title = "Family Reel by {$creatorName}";
                        $description = !empty($targetReel['caption']) ? (string)$targetReel['caption'] : "Watch this family memory by {$creatorName} on Family Platform.";
                        $rawThumb = !empty($targetReel['thumbnail_url']) ? (string)$targetReel['thumbnail_url'] : '';

                        if (str_starts_with($rawThumb, 'http://') || str_starts_with($rawThumb, 'https://')) {
                            $image = $rawThumb;
                        } elseif (!empty($rawThumb)) {
                            $image = $baseUrl . '/' . ltrim($rawThumb, '/');
                        } elseif (!empty($targetReel['profilePics'])) {
                            $image = $baseUrl . '/resources/images/profile/' . basename((string)$targetReel['profilePics']);
                        } else {
                            $image = $baseUrl . '/public/img/og-invite.jpg';
                        }

                        $ogMeta = [
                            'title' => $title,
                            'description' => $description,
                            'image' => $image,
                            'url' => $baseUrl . '/reels?id=' . $targetReel['id'],
                        ];
                    }
                }
            }

            // Detect social bot/crawler scrapers for WhatsApp, iMessage, Facebook, Twitter, etc.
            $userAgent = strtolower((string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
            $isBot = false;
            $botSignatures = [
                'whatsapp', 'facebookexternalhit', 'facebot', 'twitterbot',
                'applebot', 'slackbot', 'telegrambot', 'skypeuripreview',
                'linkedinbot', 'discordbot', 'pinterest', 'googlebot', 'bingbot'
            ];
            foreach ($botSignatures as $sig) {
                if (str_contains($userAgent, $sig)) {
                    $isBot = true;
                    break;
                }
            }

            // If crawler bot, serve instant OG HTML markup without requiring login session
            if ($isBot && $ogMeta) {
                header('Content-Type: text/html; charset=utf-8');
                $escTitle = htmlspecialchars($ogMeta['title'], ENT_QUOTES, 'UTF-8');
                $escDesc = htmlspecialchars($ogMeta['description'], ENT_QUOTES, 'UTF-8');
                $escImg = htmlspecialchars($ogMeta['image'], ENT_QUOTES, 'UTF-8');
                $escUrl = htmlspecialchars($ogMeta['url'], ENT_QUOTES, 'UTF-8');

                echo "<!DOCTYPE html>\n<html lang=\"en\">\n<head>\n" .
                     "    <meta charset=\"UTF-8\">\n" .
                     "    <title>{$escTitle}</title>\n" .
                     "    <meta name=\"description\" content=\"{$escDesc}\">\n" .
                     "    <meta property=\"og:type\" content=\"video.other\">\n" .
                     "    <meta property=\"og:site_name\" content=\"Family Platform\">\n" .
                     "    <meta property=\"og:title\" content=\"{$escTitle}\">\n" .
                     "    <meta property=\"og:description\" content=\"{$escDesc}\">\n" .
                     "    <meta property=\"og:image\" content=\"{$escImg}\">\n" .
                     "    <meta property=\"og:image:secure_url\" content=\"{$escImg}\">\n" .
                     "    <meta property=\"og:image:type\" content=\"image/jpeg\">\n" .
                     "    <meta property=\"og:image:width\" content=\"720\">\n" .
                     "    <meta property=\"og:image:height\" content=\"1280\">\n" .
                     "    <meta property=\"og:url\" content=\"{$escUrl}\">\n" .
                     "    <meta name=\"twitter:card\" content=\"summary_large_image\">\n" .
                     "    <meta name=\"twitter:title\" content=\"{$escTitle}\">\n" .
                     "    <meta name=\"twitter:description\" content=\"{$escDesc}\">\n" .
                     "    <meta name=\"twitter:image\" content=\"{$escImg}\">\n" .
                     "</head>\n<body>\n" .
                     "    <h1>{$escTitle}</h1>\n" .
                     "    <p>{$escDesc}</p>\n" .
                     "    <img src=\"{$escImg}\" alt=\"Reel Thumbnail\">\n" .
                     "</body>\n</html>";
                exit;
            }

            if (empty($_SESSION['id'])) {
                SignIn::verify();
            }

            $userId = (string)($_SESSION['id'] ?? '');
            $famCode = (string)($_SESSION['famCode'] ?? '');
            if (empty($famCode) && !empty($userId)) {
                $pStmt = Db::connect2()->prepare("SELECT famCode FROM personal WHERE id = ? LIMIT 1");
                $pStmt->execute([$userId]);
                $famCode = trim((string)$pStmt->fetchColumn());
                if (!empty($famCode)) {
                    $_SESSION['famCode'] = $famCode;
                }
            }
            if (empty($famCode) && !empty($userId)) {
                $pStmt = Db::connect2()->prepare("SELECT famCode FROM personal WHERE id = ? LIMIT 1");
                $pStmt->execute([$userId]);
                $famCode = trim((string)$pStmt->fetchColumn());
                if (!empty($famCode)) {
                    $_SESSION['famCode'] = $famCode;
                }
            }

            $data = $this->membersData();
            $initialReels = Reel::getReelsFeed($userId, $famCode, 50, 0);

            if ($targetReel && !empty($targetReel['id'])) {
                $alreadyInFeed = false;
                foreach ($initialReels as $idx => $r) {
                    if ((int)$r['id'] === (int)$targetReel['id']) {
                        $alreadyInFeed = true;
                        break;
                    }
                }
                if (!$alreadyInFeed && self::canAccessReel($targetReel, $userId)) {
                    array_unshift($initialReels, $targetReel);
                }
                $initialReels = Reel::clusterReelsByCreator($initialReels, (int)$targetReel['id']);
            } else {
                $initialReels = Reel::clusterReelsByCreator($initialReels);
            }

            // Track reel theater view
            AnalyticsService::track($userId, 'reel_theater_view', null, ['count' => count($initialReels)]);

            $kinshipHonorifics = \App\services\KinshipHonorificService::getViewerPreference($userId);
            $kinshipDirectory = \App\services\KinshipHonorificService::buildViewerMentionDirectory($userId, $famCode);
            $reelsKinshipJson = json_encode([
                'honorifics' => $kinshipHonorifics,
                'directory' => $kinshipDirectory,
            ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?: '{}';

            view('member/reels', [
                'data' => $data,
                'initialReels' => $initialReels,
                'totalReels' => count($initialReels),
                'ogMeta' => $ogMeta,
                'kinshipHonorifics' => $kinshipHonorifics,
                'kinshipDirectory' => $kinshipDirectory,
                'reelsKinshipJson' => $reelsKinshipJson,
            ]);
        } catch (\Throwable $th) {
            showError($th);
        }
    }

    /**
     * Render the Browser-Native Family Cinematic Studio & Living Archives Editor
     */
    public function studio(): void
    {
        if (empty($_SESSION['id'])) {
            SignIn::verify();
        }

        try {
            $userId = (string)($_SESSION['id'] ?? '');
            $famCode = (string)($_SESSION['famCode'] ?? '');
            if (empty($famCode) && !empty($userId)) {
                $pStmt = Db::connect2()->prepare("SELECT famCode FROM personal WHERE id = ? LIMIT 1");
                $pStmt->execute([$userId]);
                $famCode = trim((string)$pStmt->fetchColumn());
                if (!empty($famCode)) {
                    $_SESSION['famCode'] = $famCode;
                }
            }

            $data = $this->membersData();
            $initialStudioClip = $this->resolveInitialStudioClip($famCode);
            $vParam = strtolower(trim((string)($_GET['v'] ?? '')));
            $envStudio = filter_var($_ENV['FEATURE_REACT_STUDIO'] ?? getenv('FEATURE_REACT_STUDIO') ?: false, FILTER_VALIDATE_BOOLEAN);
            $useReactStudio = $vParam === 'react' || ($vParam !== 'legacy' && $envStudio);
            $csrfToken = (string)($_SESSION['token'] ?? '');
            $studioBootstrapJson = json_encode([
                'userId' => $userId,
                'famCode' => $famCode,
                'csrfToken' => $csrfToken,
                'initialMode' => 'nle',
                'initialClip' => $initialStudioClip,
            ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?: '{}';

            view('member/family_studio', [
                'data' => $data,
                'userId' => $userId,
                'famCode' => $famCode,
                'useReactStudio' => $useReactStudio,
                'csrfToken' => $csrfToken,
                'initialStudioClip' => $initialStudioClip,
                'studioBootstrapJson' => $studioBootstrapJson,
                'pageTitle' => 'Family Living Archives Studio | 4K Reel Studio & Video Vault',
            ]);
        } catch (\Throwable $th) {
            showError($th);
        }
    }

    /**
     * Resolve an initial playable MP4 clip for Living Archives Studio so the viewport
     * and media element never boot in an empty "Unable to play media" state.
     *
     * @return array{url: string, title: string, isSample: bool, serverPath: string}
     */
    private function resolveInitialStudioClip(string $famCode): array
    {
        $fallback = [
            'url' => '/public/media/family-hero.mp4',
            'title' => 'Family Heritage Sample Reel',
            'isSample' => true,
            'serverPath' => '',
        ];

        $cleanCode = trim($famCode);
        if ($cleanCode === '') {
            return $fallback;
        }

        try {
            $stmt = Db::connect2()->prepare(
                "SELECT video_url, caption
                 FROM family_reels
                 WHERE famCode = ? AND video_url IS NOT NULL AND video_url != ''
                 ORDER BY id DESC
                 LIMIT 1"
            );
            $stmt->execute([$cleanCode]);
            /** @var array<string, mixed>|false $row */
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (is_array($row)) {
                $url = trim((string)($row['video_url'] ?? ''));
                $lower = strtolower($url);
                if ($url !== '' && !str_starts_with($lower, 'javascript:') && !str_starts_with($lower, 'data:')) {
                    $rawCaption = trim(strip_tags((string)($row['caption'] ?? '')));
                    $title = $rawCaption !== '' ? mb_substr($rawCaption, 0, 60) : 'Family Reel';
                    return [
                        'url' => $url,
                        'title' => $title,
                        'isSample' => false,
                        'serverPath' => $url,
                    ];
                }
            }
        } catch (\Throwable $e) {
            // Fall back safely to bundled sample reel
        }

        return $fallback;
    }

    /**
     * API: Get JSON Feed of Family Reels (Infinite Scroll)
     */
    public function getFeed(): void
    {
        if (empty($_SESSION['id'])) {
            SignIn::verify();
        }
        header('Content-Type: application/json');

        try {
            $userId = (string)($_SESSION['id'] ?? '');
            $famCode = (string)($_SESSION['famCode'] ?? '');
            if (empty($famCode) && !empty($userId)) {
                $pStmt = Db::connect2()->prepare("SELECT famCode FROM personal WHERE id = ? LIMIT 1");
                $pStmt->execute([$userId]);
                $famCode = trim((string)$pStmt->fetchColumn());
                if (!empty($famCode)) {
                    $_SESSION['famCode'] = $famCode;
                }
            }

            $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 20;
            $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;

            $reels = Reel::getReelsFeed($userId, $famCode, $limit, $offset);
            $clusteredReels = Reel::clusterReelsByCreator($reels);

            // nosemgrep: php.lang.security.injection.echoed-request.echoed-request -- JSON API response (Content-Type: application/json); json_encode escapes the payload, never HTML-rendered.
            echo json_encode([
                'status' => 'success',
                'data' => $clusteredReels,
                'count' => count($clusteredReels)
            ]);
        } catch (\Throwable $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * API: Generate Presigned Direct-to-R2 Upload URL for Family Reels & Living Archives
     */
    public function presignedUploadUrl(): void
    {
        if (empty($_SESSION['id'])) {
            SignIn::verify();
        }
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }

        try {
            $userId = (string)($_SESSION['id'] ?? '');
            $famCode = (string)($_SESSION['famCode'] ?? '');
            if (empty($famCode) && !empty($userId)) {
                $pStmt = Db::connect2()->prepare("SELECT famCode FROM personal WHERE id = ? LIMIT 1");
                $pStmt->execute([$userId]);
                $famCode = trim((string)$pStmt->fetchColumn());
                if (!empty($famCode)) {
                    $_SESSION['famCode'] = $famCode;
                }
            }

            if (empty($userId) || empty($famCode)) {
                http_response_code(401);
                // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
                echo json_encode(['status' => 401, 'message' => 'Unauthorised user session']);
                return;
            }

            $extension = strtolower(trim((string)($_GET['ext'] ?? 'mp4')));
            if (!in_array($extension, ['mp4', 'mov', 'webm', 'jpg', 'jpeg', 'png', 'webp', 'mp3', 'wav'], true)) {
                $extension = 'mp4';
            }

            $mime = match ($extension) {
                'mov'         => 'video/quicktime',
                'webm'        => 'video/webm',
                'jpg', 'jpeg' => 'image/jpeg',
                'png'         => 'image/png',
                'webp'        => 'image/webp',
                'mp3'         => 'audio/mpeg',
                'wav'         => 'audio/wav',
                default       => 'video/mp4',
            };

            $reelUuid = 'reel_' . bin2hex(random_bytes(12));
            $safeFamCode = preg_replace('/[^a-zA-Z0-9_-]/', '', $famCode) ?: 'general';
            $objectKey = 'family_vault/' . $safeFamCode . '/' . $reelUuid . '.' . $extension;

            if (!class_exists(\Src\Media\R2StorageService::class)) {
                $r2ServiceFile = __DIR__ . '/../../../vendor/modernman00/shared-lib/src/Media/R2StorageService.php';
                if (is_file($r2ServiceFile)) {
                    require_once $r2ServiceFile;
                }
            }

            $ticket = \Src\Media\R2StorageService::generatePresignedUploadUrl($objectKey, $mime, 3600);

            // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
            echo json_encode([
                'status'    => 200,
                'reel_uuid' => $reelUuid,
                'ticket'    => $ticket,
            ]);
        } catch (\Throwable $e) {
            http_response_code(500);
            // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
            echo json_encode(['status' => 500, 'message' => $e->getMessage()]);
        }
    }

    /**
     * API: Same-origin relay upload to Cloudflare R2 (or local vault fallback).
     * Used automatically when browser direct-to-R2 PUT is blocked by bucket CORS.
     */
    public function r2ProxyUpload(): void
    {
        if (empty($_SESSION['id'])) {
            SignIn::verify();
        }
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }

        try {
            $userId = (string)($_SESSION['id'] ?? '');
            $famCode = (string)($_SESSION['famCode'] ?? '');
            if (empty($famCode) && !empty($userId)) {
                $pStmt = Db::connect2()->prepare("SELECT famCode FROM personal WHERE id = ? LIMIT 1");
                $pStmt->execute([$userId]);
                $famCode = trim((string)$pStmt->fetchColumn());
                if (!empty($famCode)) {
                    $_SESSION['famCode'] = $famCode;
                }
            }

            if (empty($userId) || empty($famCode)) {
                http_response_code(401);
                echo json_encode(['status' => 401, 'message' => 'Unauthorised user session']);
                return;
            }

            self::validateCsrf();

            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }

            if (!isset($_FILES['video']) || $_FILES['video']['error'] !== UPLOAD_ERR_OK) {
                $errCode = $_FILES['video']['error'] ?? -1;
                http_response_code(400);
                echo json_encode(['status' => 400, 'message' => 'Video upload failed (code ' . $errCode . ').']);
                return;
            }

            $file = $_FILES['video'];
            $allowedMimes = [
                'video/mp4'       => 'mp4',
                'video/webm'      => 'webm',
                'video/quicktime' => 'mov',
                'video/ogg'       => 'ogv',
            ];

            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = $finfo !== false ? finfo_file($finfo, $file['tmp_name']) : false;
            if ($finfo !== false) {
                finfo_close($finfo);
            }

            if (!is_string($mimeType) || !isset($allowedMimes[$mimeType])) {
                http_response_code(400);
                echo json_encode(['status' => 400, 'message' => 'Invalid video format. Supported formats: MP4, WebM, MOV.']);
                return;
            }

            if ($file['size'] > 1024 * 1024 * 1024) {
                http_response_code(400);
                echo json_encode(['status' => 400, 'message' => 'Video file exceeds maximum allowed size (1GB).']);
                return;
            }

            $ext = $allowedMimes[$mimeType];
            $reelUuid = 'reel_' . bin2hex(random_bytes(12));
            $safeFamCode = preg_replace('/[^a-zA-Z0-9_-]/', '', $famCode) ?: 'general';
            $objectKey = 'family_vault/' . $safeFamCode . '/' . $reelUuid . '.' . $ext;

            if (!class_exists(\Src\Media\R2StorageService::class)) {
                $r2ServiceFile = __DIR__ . '/../../../vendor/modernman00/shared-lib/src/Media/R2StorageService.php';
                if (is_file($r2ServiceFile)) {
                    require_once $r2ServiceFile;
                }
            }

            if (class_exists(\Src\Media\R2StorageService::class) && \Src\Media\R2StorageService::isConfigured()) {
                $ticket = \Src\Media\R2StorageService::generatePresignedUploadUrl($objectKey, $mimeType, 3600);
                $fp = fopen($file['tmp_name'], 'rb');
                if ($fp !== false) {
                    $ch = curl_init((string)$ticket['upload_url']);
                    curl_setopt_array($ch, [
                        CURLOPT_PUT            => true,
                        CURLOPT_INFILE         => $fp,
                        CURLOPT_INFILESIZE     => (int)$file['size'],
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_TIMEOUT        => 300,
                        CURLOPT_HTTPHEADER     => ['Content-Type: ' . $mimeType],
                    ]);
                    curl_exec($ch);
                    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_close($ch);
                    fclose($fp);

                    if ($httpCode >= 200 && $httpCode < 300) {
                        @unlink($file['tmp_name']);
                        echo json_encode([
                            'status'     => 200,
                            'storage'    => 'r2',
                            'reel_uuid'  => $reelUuid,
                            'public_url' => $ticket['public_url'],
                            'object_key' => $objectKey,
                        ]);
                        return;
                    }
                }
            }

            // Local storage fallback (e.g. local dev or unconfigured R2)
            $uniqueName = 'reel_' . preg_replace('/[^a-zA-Z0-9_-]/', '', $userId) . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $targetDir = __DIR__ . '/../../../resources/videos/reels/';
            if (!is_dir($targetDir)) {
                mkdir($targetDir, 0755, true);
            }
            $targetPath = $targetDir . $uniqueName;
            if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
                throw new Exception('Failed to save uploaded video.', 500);
            }
            \App\services\VideoAutoTrimService::optimiseMp4FastStart($targetPath);

            echo json_encode([
                'status'     => 200,
                'storage'    => 'local',
                'reel_uuid'  => $reelUuid,
                'public_url' => '/resources/videos/reels/' . $uniqueName,
                'object_key' => $uniqueName,
            ]);
        } catch (\Throwable $e) {
            http_response_code(500);
            echo json_encode(['status' => 500, 'message' => $e->getMessage()]);
        }
    }

    /**
     * API: Upload & Publish a Family Reel
     */
    public function uploadReel(): void
    {
        if (empty($_SESSION['id'])) {
            SignIn::verify();
        }
        header('Content-Type: application/json');

        try {
            $userId = (string)($_SESSION['id'] ?? '');
            $famCode = (string)($_SESSION['famCode'] ?? '');
            if (empty($famCode) && !empty($userId)) {
                $pStmt = Db::connect2()->prepare("SELECT famCode FROM personal WHERE id = ? LIMIT 1");
                $pStmt->execute([$userId]);
                $famCode = trim((string)$pStmt->fetchColumn());
                if (!empty($famCode)) {
                    $_SESSION['famCode'] = $famCode;
                }
            }

            if (empty($userId)) {
                throw new Exception('Unauthorised user session', 401);
            }

            if (empty($famCode)) {
                $pStmt = Db::connect2()->prepare("SELECT famCode FROM personal WHERE id = ? LIMIT 1");
                $pStmt->execute([$userId]);
                $famCode = trim((string)$pStmt->fetchColumn());
                if (!empty($famCode)) {
                    $_SESSION['famCode'] = $famCode;
                }
            }

            if (empty($famCode)) {
                throw new Exception('Unauthorised user session: no family code found', 401);
            }

            // Capture session display names before releasing session lock
            $sessionFName = (string)($_SESSION['fName'] ?? '');
            $sessionLName = (string)($_SESSION['lName'] ?? '');

            // Fast-Response Decoupling: Release PHP session lock early so concurrent user requests are not stalled
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }

            $caption = isset($_POST['caption']) ? trim((string)$_POST['caption']) : '';
            $category = isset($_POST['category']) ? trim((string)$_POST['category']) : 'milestone';
            if ($category === 'custom') {
                $custom = strtolower(trim((string)($_POST['custom_category'] ?? '')));
                $custom = trim((string)preg_replace('/[^a-z0-9]+/', '_', $custom), '_');
                $category = $custom !== '' ? substr($custom, 0, 30) : 'milestone';
            }
            $musicTitle = isset($_POST['music_title']) ? trim((string)$_POST['music_title']) : 'Original Family Audio';
            $videoUrlInput = isset($_POST['video_url']) ? trim((string)$_POST['video_url']) : '';
            if (empty($videoUrlInput) && !empty($_POST['cloud_url'])) {
                $videoUrlInput = trim((string)$_POST['cloud_url']);
            }
            $videoPath = '';
            $thumbnailPath = !empty($_POST['thumbnail_url']) ? trim((string)$_POST['thumbnail_url']) : null;

            // Handle direct video file upload
            if (!empty($_FILES['video_file']['name'])) {
                $file = $_FILES['video_file'];
                // MIME => extension. The stored extension is derived from the
                // *sniffed* type only — never from the client-supplied filename
                // or $_FILES['type'] (both attacker-controlled), so an uploaded
                // .php can't land in the webroot with a .php name.
                $allowedMimes = [
                    'video/mp4'          => 'mp4',
                    'video/webm'         => 'webm',
                    'video/quicktime'    => 'mov',
                    'video/x-matroska'   => 'mkv',
                    'video/ogg'          => 'ogv',
                ];

                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mimeType = $finfo !== false ? finfo_file($finfo, $file['tmp_name']) : false;
                if ($finfo !== false) {
                    finfo_close($finfo);
                }

                if (!is_string($mimeType) || !isset($allowedMimes[$mimeType])) {
                    throw new Exception('Invalid video format. Supported formats: MP4, WebM, QuickTime (MOV).', 400);
                }

                if ($file['size'] > 1024 * 1024 * 1024) { // 1GB limit
                    throw new Exception('Video file exceeds maximum allowed size (1GB).', 400);
                }

                $ext = $allowedMimes[$mimeType];
                $uniqueName = 'reel_' . preg_replace('/[^a-zA-Z0-9_-]/', '', $userId) . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                $targetDir = __DIR__ . '/../../../resources/videos/reels/';

                if (!is_dir($targetDir)) {
                    mkdir($targetDir, 0755, true);
                }

                $targetPath = $targetDir . $uniqueName;
                if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
                    throw new Exception('Failed to save uploaded video on server.', 500);
                }

                // ATG Storage-Neutral 4K/QHD Video Enhancement + Pure-PHP FastStart
                \App\services\VideoAutoTrimService::enhanceVideoStorageNeutral($targetPath, $ext);
                if ($ext === 'mp4' || $ext === 'mov') {
                    \App\services\VideoAutoTrimService::optimiseMp4FastStart($targetPath);
                }

                $videoPath = '/resources/videos/reels/' . $uniqueName;
            } elseif (!empty($videoUrlInput)) {
                // Parse video URL (YouTube, Vimeo, Cloudflare Stream, TikTok, Facebook, OneDrive, Google Drive, Dropbox, or direct video)
                $videoData = VideoParser::parseVideoUrl($videoUrlInput);
                if ($videoData) {
                    $videoPath = $videoData['originalUrl'];
                    $thumbnailPath = $videoData['thumbnailUrl'];
                } else {
                    // Resolve Google Photos, OneDrive shortlinks, or generic og:video links via LinkPreviewService
                    $preview = \App\services\LinkPreviewService::getPreviewForPostText($videoUrlInput, true);
                    if (!empty($preview['video_url'])) {
                        $videoPath = (string)$preview['video_url'];
                        $thumbnailPath = !empty($preview['image']) ? (string)$preview['image'] : null;
                    } elseif (!empty($preview['embed_url'])) {
                        $videoPath = (string)($preview['url'] ?? $videoUrlInput);
                        $thumbnailPath = !empty($preview['image']) ? (string)$preview['image'] : null;
                    } else {
                        $videoPath = $videoUrlInput;
                    }
                }
            } else {
                throw new Exception('Please provide a video file or a supported video URL.', 400);
            }

            // Check for client-generated canvas video thumbnail (Base64 JPEG)
            $thumbnailData = isset($_POST['thumbnail_data']) ? (string)$_POST['thumbnail_data'] : '';
            if (!empty($thumbnailData) && str_contains($thumbnailData, 'base64,')) {
                $rawBase64 = explode('base64,', $thumbnailData)[1];
                $decodedImg = base64_decode($rawBase64, true);
                // Confirm the bytes really are a raster image before writing.
                $imgInfo = is_string($decodedImg) ? @getimagesizefromstring($decodedImg) : false;
                $okThumb = is_array($imgInfo)
                    && in_array($imgInfo[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
                    && strlen((string) $decodedImg) <= 5 * 1024 * 1024;
                if ($okThumb) {
                    $thumbDir = __DIR__ . '/../../../resources/images/reels/thumbs/';
                    if (!is_dir($thumbDir)) {
                        mkdir($thumbDir, 0755, true);
                    }
                    $thumbName = 'thumb_' . preg_replace('/[^a-zA-Z0-9_-]/', '', $userId) . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.jpg';
                    file_put_contents($thumbDir . $thumbName, $decodedImg);
                    $thumbnailPath = '/resources/images/reels/thumbs/' . $thumbName;
                }
            }

            // Multi-Angle Chrono-Sync Resolution (Tenant Isolated)
            $clusterId = null;
            $rawCluster = isset($_POST['chrono_sync_cluster_id']) ? trim((string)$_POST['chrono_sync_cluster_id']) : '';
            $linkReelId = isset($_POST['link_reel_id']) ? (int)$_POST['link_reel_id'] : 0;
            $isMultiAngle = !empty($_POST['is_multi_angle']);

            if (!empty($rawCluster) && preg_match('/^[a-zA-Z0-9_-]{8,64}$/', $rawCluster)) {
                $clusterId = $rawCluster;
            } elseif ($linkReelId > 0) {
                // Link to an existing reel strictly within the same family tenant
                $db = Db::connect2();
                $linkStmt = $db->prepare("SELECT id, chrono_sync_cluster_id FROM family_reels WHERE id = ? AND famCode = ? LIMIT 1");
                $linkStmt->execute([$linkReelId, $famCode]);
                $linkedReel = $linkStmt->fetch(\PDO::FETCH_ASSOC);
                if ($linkedReel) {
                    if (!empty($linkedReel['chrono_sync_cluster_id'])) {
                        $clusterId = (string)$linkedReel['chrono_sync_cluster_id'];
                    } else {
                        // Generate a new shared cluster ID and backfill the linked parent
                        $clusterId = 'cluster_' . time() . '_' . bin2hex(random_bytes(4));
                        $updLinked = $db->prepare("UPDATE family_reels SET chrono_sync_cluster_id = ? WHERE id = ?");
                        $updLinked->execute([$clusterId, $linkReelId]);
                    }
                }
            } elseif ($isMultiAngle) {
                $clusterId = 'cluster_' . time() . '_' . bin2hex(random_bytes(4));
            }

            $rawAngleLabel = isset($_POST['chrono_sync_label']) ? trim((string)$_POST['chrono_sync_label']) : '';
            $chronoSyncLabel = $rawAngleLabel !== '' ? mb_substr($rawAngleLabel, 0, 60) : ($clusterId ? 'Perspective' : null);

            $rawTimeBridge = isset($_POST['time_bridge_node_id']) ? (int)$_POST['time_bridge_node_id'] : 0;
            $timeBridgeNodeId = $rawTimeBridge > 0 ? $rawTimeBridge : null;

            // Audio soundtrack & dual-track volume handling
            $audioUrl = null;
            $videoVolume = isset($_POST['video_volume']) ? max(0, min(100, (int)$_POST['video_volume'])) : 100;
            $musicVolume = isset($_POST['music_volume']) ? max(0, min(100, (int)$_POST['music_volume'])) : 40;
            $audioStartSec = isset($_POST['audio_start_sec']) ? max(0.0, min(3600.0, (float)$_POST['audio_start_sec'])) : 0.0;

            // 1. Direct custom audio file upload (MP3, WAV, OGG, M4A, AAC)
            if (!empty($_FILES['audio_file']['name'])) {
                $audioFile = $_FILES['audio_file'];
                $allowedAudioMimes = [
                    'audio/mpeg'       => 'mp3',
                    'audio/mp3'        => 'mp3',
                    'audio/wav'        => 'wav',
                    'audio/x-wav'      => 'wav',
                    'audio/ogg'        => 'ogg',
                    'audio/mp4'        => 'm4a',
                    'audio/x-m4a'      => 'm4a',
                    'audio/aac'        => 'aac',
                ];

                $aFinfo = finfo_open(FILEINFO_MIME_TYPE);
                $aMimeType = $aFinfo !== false ? finfo_file($aFinfo, $audioFile['tmp_name']) : false;
                if ($aFinfo !== false) {
                    finfo_close($aFinfo);
                }

                if (!is_string($aMimeType) || !isset($allowedAudioMimes[$aMimeType])) {
                    throw new Exception('Invalid audio format. Supported formats: MP3, WAV, OGG, M4A, AAC.', 400);
                }

                if ($audioFile['size'] > 20 * 1024 * 1024) { // 20MB limit
                    throw new Exception('Audio file exceeds maximum allowed size (20MB).', 400);
                }

                $aExt = $allowedAudioMimes[$aMimeType];
                $uniqueAudioName = 'audio_' . preg_replace('/[^a-zA-Z0-9_-]/', '', $userId) . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $aExt;
                $audioTargetDir = __DIR__ . '/../../../public/audio/reels/custom/';

                if (!is_dir($audioTargetDir)) {
                    mkdir($audioTargetDir, 0755, true);
                }

                $audioTargetPath = $audioTargetDir . $uniqueAudioName;
                if (!move_uploaded_file($audioFile['tmp_name'], $audioTargetPath)) {
                    throw new Exception('Failed to save uploaded audio file on server.', 500);
                }

                $audioUrl = '/audio/reels/custom/' . $uniqueAudioName;
                if ($musicTitle === 'Original Family Audio' || $musicTitle === 'Original Audio') {
                    $origAudioName = pathinfo((string)$audioFile['name'], PATHINFO_FILENAME);
                    $musicTitle = !empty($origAudioName) ? mb_substr(trim($origAudioName), 0, 80) : 'Custom Family Soundtrack';
                }
            } elseif (!empty($_POST['audio_url'])) {
                // Curated library track OR "Use This Sound" track
                $candidateAudioUrl = trim((string)$_POST['audio_url']);
                // Strict validation: must be internal relative path starting with /audio/reels/ (with optional subdirectories like library/ or custom/) or /resources/videos/reels/
                if (preg_match('#^/(audio/reels/(library/|custom/)?|resources/videos/reels/)[a-zA-Z0-9_.-]+(\.[a-zA-Z0-9]{3,4})?$#', $candidateAudioUrl) && !str_contains($candidateAudioUrl, '..') && !str_contains($candidateAudioUrl, '\\')) {
                    $audioUrl = $candidateAudioUrl;
                }
            }

            // Create Reel Record
            $rawAspect = isset($_POST['aspect_ratio']) ? trim((string)$_POST['aspect_ratio']) : '9:16';
            $allowedAspects = ['9:16', '16:9', '1:1', '4:5', 'cinema'];
            $safeAspect = in_array($rawAspect, $allowedAspects, true) ? $rawAspect : '9:16';

            $reelId = Reel::createReel([
                'user_id' => $userId,
                'famCode' => $famCode,
                'caption' => $caption,
                'video_url' => $videoPath,
                'thumbnail_url' => $thumbnailPath,
                'aspect_ratio' => $safeAspect,
                'category' => $category,
                'music_title' => $musicTitle,
                'audio_url' => $audioUrl,
                'video_volume' => $videoVolume,
                'music_volume' => $musicVolume,
                'audio_start_sec' => $audioStartSec,
                'chrono_sync_cluster_id' => $clusterId,
                'chrono_sync_label' => $chronoSyncLabel,
                'time_bridge_node_id' => $timeBridgeNodeId,
            ]);

            $createdReel = Reel::getReelById($reelId, $userId);

            // Synchronise hashtags for family reel
            try {
                \App\services\HashtagService::syncHashtags(
                    $famCode,
                    'reel',
                    (string)$reelId,
                    $userId,
                    $caption
                );
            } catch (\Throwable $th) {
                error_log('[ReelsController::uploadReel hashtags] ' . $th->getMessage());
            }

            // Track reel creation
            AnalyticsService::track($userId, 'reel_create', (string)$reelId, [
                'category' => $category,
                'has_upload' => !empty($_FILES['video_file']['name']),
            ]);

            // Output HTTP 200 JSON success response immediately
            // nosemgrep: php.lang.security.injection.echoed-request.echoed-request -- JSON API response (Content-Type: application/json); json_encode escapes the payload.
            $responsePayload = json_encode([
                'status' => 'success',
                'message' => 'Family Reel published successfully!',
                'data' => $createdReel
            ], JSON_UNESCAPED_SLASHES);

            if (!headers_sent()) {
                header('Content-Type: application/json');
                header('Connection: close');
                if ($responsePayload !== false) {
                    header('Content-Length: ' . (string)strlen($responsePayload));
                }
            }
            http_response_code(200);
            echo $responsePayload;

            // Decouple client connection: flush buffers and disconnect HTTP request so the browser redirects instantly
            if (php_sapi_name() !== 'cli') {
                while (ob_get_level() > 0) {
                    ob_end_flush();
                }
                flush();
                if (function_exists('fastcgi_finish_request')) {
                    fastcgi_finish_request();
                }
            }
            ignore_user_abort(true);

            // ── DECOUPLED POST-RESPONSE NOTIFICATION PIPELINE ──
            try {
                $creatorName = trim(($createdReel['firstName'] ?? '') . ' ' . ($createdReel['lastName'] ?? ''));
                if ($creatorName === '') {
                    $creatorName = trim(($sessionFName !== '' ? $sessionFName : ($_SESSION['fName'] ?? '')) . ' ' . ($sessionLName !== '' ? $sessionLName : ($_SESSION['lName'] ?? '')));
                }
                if ($creatorName === '') {
                    $creatorName = 'A family member';
                }

                $members = AllMembersData::AllMembersEmailByFamCode($famCode, $userId, 'reels');
                $reelUrl = '/reels?id=' . (int)$reelId;
                $captionSnippet = $caption !== '' ? mb_substr($caption, 0, 70) : 'Watch the latest family memory!';
                $notifMsg = "{$creatorName} shared a new Family Reel: \"{$captionSnippet}\"";

                $db = Db::connect2();
                $stmt = $db->prepare("
                    INSERT INTO notification 
                    (sender_id, receiver_id, sender_name, notification_name, notification_type, notification_content, action_url, notification_status, notification_date)
                    VALUES (?, ?, ?, ?, 'Reel', ?, ?, 'new', NOW())
                ");

                $recipientIds = [];
                foreach ($members as $member) {
                    $targetId = (string)($member['id'] ?? '');
                    if ($targetId === '' || $targetId === $userId) {
                        continue;
                    }
                    $recipientIds[] = $targetId;

                    try {
                        $stmt->execute([
                            $userId,
                            $targetId,
                            $creatorName,
                            "🎬 New Reel from {$creatorName}",
                            $notifMsg,
                            $reelUrl
                        ]);
                    } catch (\Throwable) {}
                }

                // Batch WebPush dispatch across all verified recipients in a single multi-subscription flush
                if (!empty($recipientIds)) {
                    try {
                        PushNotificationClass::sendPushNotification(
                            userId: $recipientIds,
                            message: $notifMsg,
                            url: $reelUrl,
                            title: '🎬 New Family Reel',
                            tag: 'reel-' . $reelId
                        );
                    } catch (\Throwable $pushEx) {
                        error_log('[ReelsController::uploadReel batched push warning] ' . $pushEx->getMessage());
                    }
                }

                // Notify mentioned members in reel caption
                try {
                    $captionMentioned = \App\services\CommentThreadService::extractMentionedIds($caption, $members, $userId);
                    if (!empty($captionMentioned)) {
                        $cMentionTitle = '🎬 Tagged in a Family Reel';
                        $cMentionUrl = '/reels?id=' . (int)$reelId;
                        $cMentionMsg = "{$creatorName} tagged you in a Family Reel: \"{$captionSnippet}\"";
                        $cmStmt = $db->prepare("
                            INSERT INTO notification 
                            (sender_id, receiver_id, sender_name, notification_name, notification_type, notification_content, action_url, notification_status, notification_date)
                            VALUES (?, ?, ?, 'Reel Tag', 'Reel', ?, ?, 'new', NOW())
                        ");
                        $tagRecipientIds = [];
                        foreach ($captionMentioned as $cId) {
                            $tagRecipientIds[] = (string)$cId;
                            try {
                                $cmStmt->execute([
                                    $userId,
                                    $cId,
                                    $creatorName,
                                    $cMentionMsg,
                                    $cMentionUrl
                                ]);
                            } catch (\Throwable) {}
                        }

                        try {
                            PushNotificationClass::sendPushNotification(
                                userId: $tagRecipientIds,
                                message: $cMentionMsg,
                                url: $cMentionUrl,
                                title: $cMentionTitle,
                                tag: 'reel-tag-' . $reelId
                            );
                        } catch (\Throwable) {}
                    }
                } catch (\Throwable $capEx) {
                    error_log('[ReelsController::uploadReel caption mentions warning] ' . $capEx->getMessage());
                }
            } catch (\Throwable $notifEx) {
                error_log('[ReelsController::uploadReel notification error] ' . $notifEx->getMessage());
            }
        } catch (\Throwable $e) {
            http_response_code($e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 400);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * Determine whether the current authenticated user has permission to view,
     * react, or comment on a family reel.
     *
     * Grants access if:
     * 1. The user is the author/creator of the reel.
     * 2. The user holds Super Admin privileges.
     * 3. The user's active session or registered families share the reel's explicit famCode.
     * 4. The user and the reel author share the author's primary famCode.
     * 5. The user and the reel author share ANY approved family in personal or user_families.
     * 6. The user and the reel author are connected through approved kinship (requestMgt).
     *
     * @param array<string, mixed> $targetReel
     * @param string $userId
     * @return bool
     */
    public static function canAccessReel(array $targetReel, string $userId): bool
    {
        if ($userId === '') {
            return false;
        }

        $authorId = (string)($targetReel['user_id'] ?? '');
        if ($authorId !== '' && hash_equals($userId, $authorId)) {
            return true;
        }

        if (BaseController::isSuperAdmin($userId)) {
            return true;
        }

        if ($authorId !== '' && \App\services\MemberRestrictionService::isRestricted(Db::connect2(), $authorId, $userId, 'reels')) {
            return false;
        }

        $reelFamCode = trim((string)($targetReel['famCode'] ?? ''));

        // 1. Reel's own family code matches current user session/membership
        if ($reelFamCode !== '' && BaseController::sessionSharesFamily($reelFamCode)) {
            return true;
        }

        // 2. Reel author's primary family code matches current user session/membership
        $authorPrimaryFam = trim((string)($targetReel['authorFamCode'] ?? ''));
        if ($authorPrimaryFam === '' && $authorId !== '') {
            try {
                $stmt = Db::connect2()->prepare("SELECT famCode FROM personal WHERE id = ? LIMIT 1");
                $stmt->execute([$authorId]);
                $authorPrimaryFam = trim((string)$stmt->fetchColumn());
            } catch (\Throwable $e) {
                $authorPrimaryFam = '';
            }
        }
        if ($authorPrimaryFam !== '' && BaseController::sessionSharesFamily($authorPrimaryFam)) {
            return true;
        }

        if ($authorId === '') {
            return $reelFamCode === '';
        }

        // 3. User and author share ANY family code across personal or user_families
        try {
            $sharedStmt = Db::connect2()->prepare("
                SELECT 1 FROM (
                    SELECT UPPER(TRIM(REPLACE(famCode, '#', ''))) AS code FROM personal WHERE id = ? AND famCode IS NOT NULL AND famCode != ''
                    UNION
                    SELECT UPPER(TRIM(REPLACE(family_code, '#', ''))) AS code FROM user_families WHERE user_id = ? AND family_code IS NOT NULL AND family_code != ''
                ) viewer_fams
                INNER JOIN (
                    SELECT UPPER(TRIM(REPLACE(famCode, '#', ''))) AS code FROM personal WHERE id = ? AND famCode IS NOT NULL AND famCode != ''
                    UNION
                    SELECT UPPER(TRIM(REPLACE(family_code, '#', ''))) AS code FROM user_families WHERE user_id = ? AND family_code IS NOT NULL AND family_code != ''
                ) author_fams ON viewer_fams.code = author_fams.code
                LIMIT 1
            ");
            $sharedStmt->execute([$userId, $userId, $authorId, $authorId]);
            if ((bool)$sharedStmt->fetchColumn()) {
                return true;
            }
        } catch (\Throwable $e) {
            error_log('[canAccessReel] shared family check failed: ' . $e->getMessage());
        }

        // 4. Approved Kinship Circle link (requestMgt)
        try {
            $kinStmt = Db::connect2()->prepare("
                SELECT 1 FROM requestMgt
                WHERE LOWER(status) IN ('approved','accepted')
                  AND ((approver_id = ? AND requester_id = ?) OR (approver_id = ? AND requester_id = ?))
                LIMIT 1
            ");
            $kinStmt->execute([$userId, $authorId, $authorId, $userId]);
            if ((bool)$kinStmt->fetchColumn()) {
                return true;
            }
        } catch (\Throwable $e) {
            error_log('[canAccessReel] kinship check failed: ' . $e->getMessage());
        }

        // 5. Fallback session check
        if (BaseController::sessionCanViewMember($authorId, $reelFamCode !== '' ? $reelFamCode : $authorPrimaryFam)) {
            return true;
        }

        return false;
    }

    /**
     * API: Toggle Reaction on Reel (Like, Love, Celebrate)
     */
    public function toggleReaction(): void
    {
        if (empty($_SESSION['id'])) {
            SignIn::verify();
        }
        header('Content-Type: application/json');

        try {
            $userId = (string)($_SESSION['id'] ?? '');
            $raw = file_get_contents('php://input') ?: '';
            $payload = json_decode($raw, true) ?? $_POST;

            $reelId = (int)($payload['reel_id'] ?? 0);
            $type = (string)($payload['reaction_type'] ?? 'like');

            if (!$reelId || empty($userId)) {
                throw new Exception('Invalid reel ID or user session', 400);
            }

            $targetReel = Reel::getReelById($reelId, $userId);
            if (!$targetReel) {
                http_response_code(404);
                echo json_encode(['status' => 'error', 'message' => 'Reel not found']);
                return;
            }
            if (!self::canAccessReel($targetReel, $userId)) {
                http_response_code(403);
                echo json_encode(['status' => 'error', 'message' => 'Access denied to this family reel']);
                return;
            }

            $result = Reel::toggleReaction($reelId, $userId, $type);

            // Notify reel owner on added reaction
            if ($result['action'] === 'added') {
                try {
                    $targetReel = Reel::getReelById($reelId, $userId);
                    $ownerId = (string)($targetReel['user_id'] ?? '');
                    if ($ownerId !== '' && $ownerId !== $userId) {
                        $reactorName = trim(($_SESSION['fName'] ?? '') . ' ' . ($_SESSION['lName'] ?? ''));
                        if ($reactorName === '') {
                            $reactorName = 'A family member';
                        }
                        $reelUrl = '/reels?id=' . $reelId;
                        $notifMsg = "{$reactorName} reacted with {$type} to your Reel";

                        $db = Db::connect2();
                        $stmt = $db->prepare("
                            INSERT INTO notification 
                            (sender_id, receiver_id, sender_name, notification_name, notification_type, notification_content, action_url, notification_status, notification_date)
                            VALUES (?, ?, ?, 'Reel Reaction', 'Reel', ?, ?, 'new', NOW())
                        ");
                        $stmt->execute([
                            $userId,
                            $ownerId,
                            $reactorName,
                            $notifMsg,
                            $reelUrl
                        ]);

                        PushNotificationClass::sendPushNotification(
                            userId: $ownerId,
                            message: $notifMsg,
                            url: $reelUrl,
                            title: '🎬 New Reaction on your Reel',
                            tag: 'reel-reaction-' . $reelId
                        );
                    }
                } catch (\Throwable $notifEx) {
                    error_log('[ReelsController::toggleReaction notif warning] ' . $notifEx->getMessage());
                }
            }
            // nosemgrep: php.lang.security.injection.echoed-request.echoed-request -- JSON API response (Content-Type: application/json); json_encode escapes the payload.
            echo json_encode($result);
        } catch (\Throwable $e) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * API: Get Reel Comments
     */
    public function getComments(): void
    {
        if (empty($_SESSION['id'])) {
            SignIn::verify();
        }
        header('Content-Type: application/json');

        try {
            $reelId = isset($_GET['reel_id']) ? (int)$_GET['reel_id'] : 0;
            if (!$reelId) {
                throw new Exception('Invalid reel ID', 400);
            }

            $userId = (string)($_SESSION['id'] ?? '');
            $targetReel = Reel::getReelById($reelId, $userId);
            if (!$targetReel) {
                http_response_code(404);
                echo json_encode(['status' => 'error', 'message' => 'Reel not found']);
                return;
            }
            if (!self::canAccessReel($targetReel, $userId)) {
                http_response_code(403);
                echo json_encode(['status' => 'error', 'message' => 'Access denied to this family reel']);
                return;
            }

            $comments = Reel::getComments($reelId, $userId);
            // nosemgrep: php.lang.security.injection.echoed-request.echoed-request -- JSON API response (Content-Type: application/json); json_encode escapes the payload.
            echo json_encode([
                'status' => 'success',
                'data' => $comments,
                'count' => count($comments)
            ]);
        } catch (\Throwable $e) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * API: Add Reel Comment (supports 1-level threaded reply & curated GIFs)
     */
    public function addComment(): void
    {
        if (empty($_SESSION['id'])) {
            SignIn::verify();
        }
        header('Content-Type: application/json');

        try {
            $userId = (string)($_SESSION['id'] ?? '');
            $famCode = (string)($_SESSION['famCode'] ?? '');
            if (empty($famCode) && !empty($userId)) {
                $pStmt = Db::connect2()->prepare("SELECT famCode FROM personal WHERE id = ? LIMIT 1");
                $pStmt->execute([$userId]);
                $famCode = trim((string)$pStmt->fetchColumn());
                if (!empty($famCode)) {
                    $_SESSION['famCode'] = $famCode;
                }
            }
            $raw = file_get_contents('php://input') ?: '';
            $payload = json_decode($raw, true) ?? $_POST;

            $reelId = (int)($payload['reel_id'] ?? 0);
            $commentText = trim((string)($payload['comment'] ?? ''));
            $parentCommentNo = isset($payload['parent_comment_no']) && (int)$payload['parent_comment_no'] > 0 ? (int)$payload['parent_comment_no'] : null;
            $gifUrl = isset($payload['gif_url']) ? trim((string)$payload['gif_url']) : null;

            if (!$reelId || empty($userId) || ($commentText === '' && empty($gifUrl))) {
                throw new Exception('Comment content or GIF, user session and reel ID are required', 400);
            }

            $targetReelCheck = Reel::getReelById($reelId, $userId);
            if (!$targetReelCheck) {
                http_response_code(404);
                echo json_encode(['status' => 'error', 'message' => 'Reel not found']);
                return;
            }
            if (!self::canAccessReel($targetReelCheck, $userId)) {
                http_response_code(403);
                echo json_encode(['status' => 'error', 'message' => 'Access denied to this family reel']);
                return;
            }

            // Cap comment spam per user
            try {
                \Src\Limiter::limit($userId . ':reel_comment', 'post');
            } catch (\Throwable $limitEx) {
                // If limiter table not initialized, allow comment through gracefully
            }

            $newComment = Reel::addComment($reelId, $userId, $commentText, $parentCommentNo, $gifUrl);

            // Notify reel owner about the new comment
            try {
                $targetReel = Reel::getReelById($reelId, $userId);
                $ownerId = (string)($targetReel['user_id'] ?? '');

                $commenterName = trim(($newComment['firstName'] ?? '') . ' ' . ($newComment['lastName'] ?? ''));
                if ($commenterName === '') {
                    $commenterName = trim(($_SESSION['fName'] ?? '') . ' ' . ($_SESSION['lName'] ?? ''));
                }
                if ($commenterName === '') {
                    $commenterName = 'A family member';
                }

                $snippet = mb_substr($commentText, 0, 70);
                $reelUrl = '/reels?id=' . $reelId;
                $db = Db::connect2();

                if ($ownerId !== '' && $ownerId !== $userId) {
                    $notifMsg = "{$commenterName} commented: \"{$snippet}\"";

                    $stmt = $db->prepare("
                        INSERT INTO notification 
                        (sender_id, receiver_id, sender_name, notification_name, notification_type, notification_content, action_url, notification_status, notification_date)
                        VALUES (?, ?, ?, 'New Reel Comment', 'Reel', ?, ?, 'new', NOW())
                    ");
                    $stmt->execute([
                        $userId,
                        $ownerId,
                        $commenterName,
                        $notifMsg,
                        $reelUrl
                    ]);

                    PushNotificationClass::sendPushNotification(
                        userId: $ownerId,
                        message: $notifMsg,
                        url: $reelUrl,
                        title: '🎬 New Reel Comment',
                        tag: 'reel-comment-' . $reelId
                    );
                }

                // If this was a reply to another comment, notify the parent comment's author
                if ($parentCommentNo !== null) {
                    $pStmt = $db->prepare("SELECT user_id FROM family_reel_comments WHERE id = ? LIMIT 1");
                    $pStmt->execute([$parentCommentNo]);
                    $parentAuthorId = (string)$pStmt->fetchColumn();
                    if ($parentAuthorId !== '' && $parentAuthorId !== $userId && $parentAuthorId !== $ownerId) {
                        $replyMsg = "{$commenterName} replied to your comment on a Reel: \"{$snippet}\"";
                        $rStmt = $db->prepare("
                            INSERT INTO notification 
                            (sender_id, receiver_id, sender_name, notification_name, notification_type, notification_content, action_url, notification_status, notification_date)
                            VALUES (?, ?, ?, 'Reel Comment Reply', 'Reel', ?, ?, 'new', NOW())
                        ");
                        $rStmt->execute([
                            $userId,
                            $parentAuthorId,
                            $commenterName,
                            $replyMsg,
                            $reelUrl
                        ]);

                        PushNotificationClass::sendPushNotification(
                            userId: $parentAuthorId,
                            message: $replyMsg,
                            url: $reelUrl,
                            title: '💬 Reply to your comment',
                            tag: 'reel-comment-reply-' . $reelId
                        );
                    }
                }

                // Notify mentioned members in reel comment
                try {
                    $members = AllMembersData::AllMembersEmailByFamCode($famCode, $userId, 'comments');
                    if ($ownerId !== '') {
                        $members = \App\services\MemberRestrictionService::filterRecipientRows(Db::connect2(), $ownerId, $members, 'reels');
                    }
                    $mentionedIds = \App\services\CommentThreadService::extractMentionedIds($commentText, $members, $userId);
                    if (!empty($mentionedIds)) {
                        $mTitle = '💬 Mentioned in a Reel Comment';
                        $mUrl = '/reels?id=' . $reelId;
                        $mMsg = "{$commenterName} mentioned you in a comment on a Reel";
                        $db = Db::connect2();
                        $mStmt = $db->prepare("
                            INSERT INTO notification 
                            (sender_id, receiver_id, sender_name, notification_name, notification_type, notification_content, action_url, notification_status, notification_date)
                            VALUES (?, ?, ?, 'Reel Mention', 'Reel', ?, ?, 'new', NOW())
                        ");
                        foreach ($mentionedIds as $mId) {
                            if ($mId === $ownerId) {
                                continue; // Already notified as reel owner
                            }
                            try {
                                $mStmt->execute([
                                    $userId,
                                    $mId,
                                    $commenterName,
                                    $mMsg,
                                    $mUrl
                                ]);
                                PushNotificationClass::sendPushNotification(
                                    userId: $mId,
                                    message: $mMsg,
                                    url: $mUrl,
                                    title: $mTitle,
                                    tag: 'reel-mention-' . $reelId
                                );
                            } catch (\Throwable) {}
                        }
                    }
                } catch (\Throwable $menEx) {
                    error_log('[ReelsController::addComment mentions error] ' . $menEx->getMessage());
                }
            } catch (\Throwable $notifEx) {
                error_log('[ReelsController::addComment notif warning] ' . $notifEx->getMessage());
            }

            // nosemgrep: php.lang.security.injection.echoed-request.echoed-request -- JSON API response (Content-Type: application/json); json_encode escapes the payload.
            echo json_encode([
                'status' => 'success',
                'message' => 'Comment added',
                'data' => $newComment
            ]);
        } catch (\Throwable $e) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * API: Update Reel Comment (Author-only, IDOR guarded)
     */
    public function updateComment(int|string $commentId = 0): void
    {
        if (empty($_SESSION['id'])) {
            SignIn::verify();
        }
        header('Content-Type: application/json');

        try {
            $userId = (string)($_SESSION['id'] ?? '');
            $raw = file_get_contents('php://input') ?: '';
            $payload = json_decode($raw, true) ?? $_POST;

            $commId = (int)$commentId;
            if (!$commId && isset($payload['comment_id'])) {
                $commId = (int)$payload['comment_id'];
            }
            if (!$commId && isset($_GET['comment_id'])) {
                $commId = (int)$_GET['comment_id'];
            }

            $commentText = trim((string)($payload['comment'] ?? ''));

            if (!$commId || empty($userId) || empty($commentText)) {
                throw new Exception('Invalid comment ID or empty comment text', 400);
            }

            $result = Reel::updateComment($commId, $userId, $commentText);
            if (!$result['success']) {
                $errCode = in_array((int)$result['code'], [400, 401, 403, 404, 500], true) ? (int)$result['code'] : 400;
                throw new Exception($result['message'], $errCode);
            }

            // nosemgrep: php.lang.security.injection.echoed-request.echoed-request -- JSON API response (Content-Type: application/json); json_encode escapes the payload.
            echo json_encode([
                'status' => 'success',
                'message' => $result['message'],
                'data' => $result['data'] ?? null
            ]);
        } catch (\Throwable $e) {
            $code = in_array((int)$e->getCode(), [400, 401, 403, 404, 500], true) ? (int)$e->getCode() : 400;
            http_response_code($code);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * API: Toggle Reaction on Reel Comment (Like, Love, Haha, Wow, Sad, Angry)
     */
    public function toggleCommentReaction(): void
    {
        if (empty($_SESSION['id'])) {
            SignIn::verify();
        }
        header('Content-Type: application/json');

        try {
            $userId = (string)($_SESSION['id'] ?? '');
            $raw = file_get_contents('php://input') ?: '';
            $payload = json_decode($raw, true) ?? $_POST;

            $commentId = (int)($payload['comment_id'] ?? 0);
            $type = (string)($payload['reaction_type'] ?? 'like');

            if (!$commentId || empty($userId)) {
                throw new Exception('Invalid comment ID or user session', 400);
            }

            // Cap reaction spam per user
            try {
                \Src\Limiter::limit($userId . ':reel_comment_reaction', 'comment_reactions');
            } catch (\Throwable $limitEx) {
                // If limiter table not initialized, allow reaction gracefully
            }

            $result = Reel::toggleCommentReaction($commentId, $userId, $type);

            // Notify comment author on added reaction
            if ($result['action'] === 'added') {
                try {
                    $targetAuthorId = (string)$result['commentAuthorId'];
                    if ($targetAuthorId !== '' && $targetAuthorId !== $userId) {
                        $reactorName = trim(($_SESSION['fName'] ?? '') . ' ' . ($_SESSION['lName'] ?? ''));
                        if ($reactorName === '') {
                            $reactorName = 'A family member';
                        }
                        $reelId = (int)$result['reelId'];
                        $reelUrl = '/reels?id=' . $reelId;
                        $notifMsg = "{$reactorName} reacted with {$type} to your comment";

                        $db = Db::connect2();
                        $stmt = $db->prepare("
                            INSERT INTO notification 
                            (sender_id, receiver_id, sender_name, notification_name, notification_type, notification_content, action_url, notification_status, notification_date)
                            VALUES (?, ?, ?, 'Reel Comment Reaction', 'Reel', ?, ?, 'new', NOW())
                        ");
                        $stmt->execute([
                            $userId,
                            $targetAuthorId,
                            $reactorName,
                            $notifMsg,
                            $reelUrl
                        ]);

                        PushNotificationClass::sendPushNotification(
                            userId: $targetAuthorId,
                            message: $notifMsg,
                            url: $reelUrl,
                            title: '💬 New Reaction on your comment',
                            tag: 'reel-comment-reaction-' . $commentId
                        );
                    }
                } catch (\Throwable $notifEx) {
                    error_log('[ReelsController::toggleCommentReaction notif warning] ' . $notifEx->getMessage());
                }
            }

            // nosemgrep: php.lang.security.injection.echoed-request.echoed-request -- JSON API response (Content-Type: application/json); json_encode escapes the payload.
            echo json_encode($result);
        } catch (\Throwable $e) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * API: Delete Reel Comment (Author of comment OR account holder of reel)
     */
    public function deleteComment(int|string $commentId = 0): void
    {
        if (empty($_SESSION['id'])) {
            SignIn::verify();
        }
        header('Content-Type: application/json');

        try {
            $userId = (string)($_SESSION['id'] ?? '');
            $raw = file_get_contents('php://input') ?: '';
            $payload = json_decode($raw, true) ?? $_POST;
            $commId = (int)$commentId;
            if (!$commId && isset($payload['comment_id'])) {
                $commId = (int)$payload['comment_id'];
            }
            if (!$commId && isset($_GET['comment_id'])) {
                $commId = (int)$_GET['comment_id'];
            }

            if (!$commId || empty($userId)) {
                throw new Exception('Invalid comment ID or user session', 400);
            }

            $result = Reel::deleteComment($commId, $userId);
            if (!$result['success']) {
                $errCode = in_array((int)$result['code'], [400, 401, 403, 404, 500], true) ? (int)$result['code'] : 400;
                throw new Exception($result['message'], $errCode);
            }

            // nosemgrep: php.lang.security.injection.echoed-request.echoed-request -- JSON API response (Content-Type: application/json); json_encode escapes the payload.
            echo json_encode([
                'status' => 'success',
                'message' => $result['message']
            ]);
        } catch (\Throwable $e) {
            $code = in_array((int)$e->getCode(), [400, 401, 403, 404, 500], true) ? (int)$e->getCode() : 400;
            http_response_code($code);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * API: Delete Reel (IDOR protected)
     */
    public function deleteReel(): void
    {
        if (empty($_SESSION['id'])) {
            SignIn::verify();
        }
        header('Content-Type: application/json');

        try {
            $userId = (string)($_SESSION['id'] ?? '');
            $raw = file_get_contents('php://input') ?: '';
            $payload = json_decode($raw, true) ?? $_POST;
            $reelId = (int)($payload['reel_id'] ?? 0);

            if (!$reelId || empty($userId)) {
                throw new Exception('Invalid reel ID or user session', 400);
            }

            $deleted = Reel::deleteReel($reelId, $userId);
            if (!$deleted) {
                throw new Exception('You are not authorized to delete this reel or it does not exist.', 403);
            }

            // Clean up family hashtag links for deleted reel
            try {
                \App\services\HashtagService::deleteLinksForTarget('reel', (string)$reelId);
            } catch (\Throwable $th) {
                error_log('[ReelsController::deleteReel hashtags] ' . $th->getMessage());
            }

            echo json_encode([
                'status' => 'success',
                'message' => 'Reel deleted successfully.'
            ]);
        } catch (\Throwable $e) {
            http_response_code($e->getCode() === 403 ? 403 : 400);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * API: Record Reel View (increments views_count)
     */
    public function recordView(): void
    {
        if (empty($_SESSION['id'])) {
            SignIn::verify();
        }
        header('Content-Type: application/json');

        try {
            $userId = (string)($_SESSION['id'] ?? '');
            $raw = file_get_contents('php://input') ?: '';
            $payload = json_decode($raw, true) ?? $_POST;
            $reelId = (int)($payload['reel_id'] ?? 0);

            if ($reelId <= 0 || empty($userId)) {
                throw new Exception('Invalid reel ID or user session', 400);
            }

            Reel::incrementViews($reelId);
            $updated = Reel::getReelById($reelId, $userId);

            // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
            echo json_encode([
                'status' => 'success',
                'views_count' => (int)($updated['views_count'] ?? 0),
            ]);
        } catch (\Throwable $e) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * API: Update/Auto-Heal Reel Thumbnail & Aspect Ratio (IDOR Protected)
     */
    public function updateThumbnail(): void
    {
        if (empty($_SESSION['id'])) {
            SignIn::verify();
        }
        header('Content-Type: application/json');

        try {
            $userId = (string)($_SESSION['id'] ?? '');
            $raw = file_get_contents('php://input') ?: '';
            $payload = json_decode($raw, true) ?? $_POST;

            $reelId = (int)($payload['reel_id'] ?? 0);
            $thumbnailData = isset($payload['thumbnail_data']) ? (string)$payload['thumbnail_data'] : '';
            $aspectRatio = isset($payload['aspect_ratio']) ? trim((string)$payload['aspect_ratio']) : '9:16';

            if ($reelId <= 0 || empty($userId)) {
                throw new Exception('Invalid reel ID or unauthorized session', 401);
            }

            $existingReel = Reel::getReelById($reelId, $userId);
            if (!is_array($existingReel) || (string)($existingReel['user_id'] ?? '') !== $userId) {
                throw new Exception('Forbidden: You do not own this reel or it does not exist.', 403);
            }

            if (empty($thumbnailData) || !str_contains($thumbnailData, 'base64,')) {
                throw new Exception('Valid Base64 image data is required', 400);
            }

            $parts = explode('base64,', $thumbnailData);
            $rawBase64 = $parts[1] ?? '';
            $decodedImg = base64_decode($rawBase64, true);
            $imgInfo = is_string($decodedImg) ? @getimagesizefromstring($decodedImg) : false;

            $okThumb = is_array($imgInfo)
                && in_array($imgInfo[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
                && strlen((string)$decodedImg) <= 5 * 1024 * 1024;

            if (!$okThumb) {
                throw new Exception('Invalid raster image payload', 400);
            }

            $thumbDir = __DIR__ . '/../../../resources/images/reels/thumbs/';
            if (!is_dir($thumbDir)) {
                mkdir($thumbDir, 0755, true);
            }
            $thumbName = 'thumb_' . preg_replace('/[^a-zA-Z0-9_-]/', '', $userId) . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.jpg';
            file_put_contents($thumbDir . $thumbName, $decodedImg);
            $thumbnailPath = '/resources/images/reels/thumbs/' . $thumbName;

            $updated = Reel::updateThumbnailAndAspect($reelId, $userId, $thumbnailPath, $aspectRatio);
            if (!$updated) {
                throw new Exception('Forbidden: You do not own this reel or it does not exist.', 403);
            }

            // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
            echo json_encode([
                'status' => 'success',
                'thumbnail_url' => $thumbnailPath,
                'aspect_ratio' => $aspectRatio,
            ]);
        } catch (\Throwable $e) {
            $code = (int)$e->getCode();
            http_response_code(in_array($code, [400, 401, 403, 404], true) ? $code : 400);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * API: Fetch peer synchronized angles for a multi-angle reel cluster.
     * Enforces tenant-isolation strictly against the authenticated user's famCode.
     */
    public function getChronoSyncAngles(): void
    {
        if (empty($_SESSION['id'])) {
            SignIn::verify();
        }
        header('Content-Type: application/json');

        try {
            $famCode = (string)($_SESSION['famCode'] ?? '');
            $clusterId = isset($_GET['cluster_id']) ? trim((string)$_GET['cluster_id']) : '';
            $excludeId = isset($_GET['exclude_id']) ? (int)$_GET['exclude_id'] : 0;

            if ($famCode === '' || $clusterId === '') {
                echo json_encode([
                    'status' => 'success',
                    'data' => [],
                    'count' => 0
                ]);
                return;
            }

            $angles = Reel::getChronoSyncAngles($clusterId, $famCode, $excludeId);

            // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
            echo json_encode([
                'status' => 'success',
                'data' => $angles,
                'count' => count($angles)
            ]);
        } catch (\Throwable $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * API: Fetch active family reels from the last 7 days for multi-angle linking in the modal.
     */
    public function getRecentClusters(): void
    {
        if (empty($_SESSION['id'])) {
            SignIn::verify();
        }
        header('Content-Type: application/json');

        try {
            $famCode = (string)($_SESSION['famCode'] ?? '');
            if ($famCode === '') {
                echo json_encode(['status' => 'success', 'data' => []]);
                return;
            }

            $reels = Reel::getRecentActiveReelsForCluster($famCode, 15);

            echo json_encode([
                'status' => 'success',
                'data' => $reels
            ]);
        } catch (\Throwable $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * API: Get Curated Audio Library tracks for Reels creation
     */
    public function getAudioLibrary(): void
    {
        if (empty($_SESSION['id'])) {
            SignIn::verify();
        }
        header('Content-Type: application/json');

        try {
            $tracks = Reel::getAudioLibrary();
            // nosemgrep: php.lang.security.injection.echoed-request.echoed-request -- JSON API response (Content-Type: application/json); json_encode escapes the payload.
            echo json_encode([
                'status' => 'success',
                'data' => $tracks
            ]);
        } catch (\Throwable $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * API: Get Reels by Sound / Soundtrack Title (Viral "Use This Sound")
     */
    public function getReelsBySound(): void
    {
        if (empty($_SESSION['id'])) {
            SignIn::verify();
        }
        header('Content-Type: application/json');

        try {
            $famCode = (string)($_SESSION['famCode'] ?? '');
            if (empty($famCode)) {
                throw new Exception('Unauthorized family tenant', 401);
            }

            $sound = isset($_GET['sound']) ? trim((string)$_GET['sound']) : '';
            if ($sound === '') {
                throw new Exception('Soundtrack title parameter is required.', 400);
            }

            $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 24;
            $reels = Reel::getReelsBySound($sound, $famCode, $limit);

            // nosemgrep: php.lang.security.injection.echoed-request.echoed-request -- JSON API response (Content-Type: application/json); json_encode escapes the payload.
            echo json_encode([
                'status' => 'success',
                'sound' => $sound,
                'count' => count($reels),
                'data' => $reels
            ]);
        } catch (\Throwable $e) {
            http_response_code($e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 400);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * API: Process any of the 12 Sovereign Kinship Video Studio modules (Server Fallback & Validation).
     */
    public function studioProcessModule(): void
    {
        header('Content-Type: application/json');

        $userId = (string) ($_SESSION['id'] ?? '');
        if ($userId === '') {
            http_response_code(401);
            echo json_encode(['status' => 'error', 'message' => 'Authentication required.']);
            return;
        }

        $rawBody = file_get_contents('php://input');
        $decoded = is_string($rawBody) && $rawBody !== '' ? json_decode($rawBody, true) : null;
        $payload = is_array($decoded) ? $decoded : $_POST;

        $sessionToken = (string) ($_SESSION['token'] ?? '');
        $providedToken = (string) ($payload['token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if ($sessionToken === '' || $providedToken === '' || !hash_equals($sessionToken, $providedToken)) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Invalid CSRF security token.']);
            return;
        }

        $module = (string) ($payload['module'] ?? '');

        try {
            $engine = new \App\services\AtgVideoEngine();
            $result = $engine->processModule($module, $payload, $userId);
            echo json_encode([
                'status' => 'success',
                'data'   => $result,
            ]);
        } catch (\Src\Exceptions\ValidationException $ve) {
            $isSecurityOrGdpr = str_contains($ve->getMessage(), 'GDPR Article 9')
                || str_contains($ve->getMessage(), 'SECURITY VIOLATION');
            http_response_code($isSecurityOrGdpr ? 403 : 422);
            echo json_encode(['status' => 'error', 'message' => $ve->getMessage()]);
        } catch (\Throwable $e) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * API: Compile Sovereign Kinship Studio timeline into a real H.264/AAC MP4 master via FFmpeg.
     */
    public function studioRenderMaster(): void
    {
        header('Content-Type: application/json');

        $userId = (string) ($_SESSION['id'] ?? '');
        if ($userId === '') {
            http_response_code(401);
            echo json_encode(['status' => 401, 'message' => 'Authentication required.']);
            return;
        }

        $rawBody = file_get_contents('php://input');
        $decoded = is_string($rawBody) && $rawBody !== '' ? json_decode($rawBody, true) : null;
        $payload = is_array($decoded) ? $decoded : $_POST;

        $sessionToken = (string) ($_SESSION['token'] ?? '');
        $providedToken = (string) ($payload['token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if ($sessionToken === '' || $providedToken === '' || !hash_equals($sessionToken, $providedToken)) {
            http_response_code(403);
            echo json_encode(['status' => 403, 'message' => 'Invalid CSRF security token.']);
            return;
        }

        $rootDir = dirname(__DIR__, 3);
        $rawClips = is_array($payload['clips'] ?? null) ? $payload['clips'] : [];
        $resolvedClips = [];
        foreach ($rawClips as $clip) {
            if (!is_array($clip)) {
                continue;
            }
            $rel = trim((string) ($clip['file_path'] ?? ''));
            if ($rel === '' || str_contains($rel, '..') || preg_match('/^(https?|file|data|javascript):/i', $rel) === 1) {
                continue;
            }
            if (!str_starts_with($rel, '/public/uploads/') && !str_starts_with($rel, '/uploads/')) {
                continue;
            }
            $abs = $rootDir . $rel;
            if (!is_file($abs)) {
                continue;
            }
            $resolvedClips[] = [
                'file_path'    => $abs,
                'media_type'   => (string) ($clip['media_type'] ?? 'video'),
                'duration_sec' => (float) ($clip['duration_sec'] ?? 5.0),
                'trim_in_sec'  => (float) ($clip['trim_in_sec'] ?? 0.0),
                'speed'        => (float) ($clip['speed'] ?? 1.0),
                'label'        => (string) ($clip['label'] ?? ''),
            ];
        }

        if (empty($resolvedClips)) {
            http_response_code(422);
            echo json_encode(['status' => 422, 'message' => 'No uploaded video or photo clips found on the timeline.']);
            return;
        }

        $safeUserId = preg_replace('/[^a-zA-Z0-9_-]/', '', $userId) ?: 'member';
        $renderUuid = 'fvs_' . bin2hex(random_bytes(8));
        $aspectRatio = in_array((string) ($payload['aspect_ratio'] ?? '9:16'), ['9:16', '16:9', '1:1'], true)
            ? (string) $payload['aspect_ratio']
            : '9:16';
        $resKey = strtolower((string) ($payload['target_resolution'] ?? '1080p'));
        $dims = match ($resKey) {
            '4k' => match ($aspectRatio) {
                '16:9'  => [3840, 2160],
                '1:1'   => [2160, 2160],
                default => [2160, 3840],
            },
            default => match ($aspectRatio) {
                '16:9'  => [1920, 1080],
                '1:1'   => [1080, 1080],
                default => [1080, 1920],
            },
        };

        try {
            $bins = \Src\Media\SovereignVideoJobHandler::resolveFfmpegBinaries();
            if ($bins['ffmpeg'] === null || $bins['ffprobe'] === null) {
                throw new \RuntimeException('FFMPEG_UNAVAILABLE: ffmpeg/ffprobe binaries are not installed on this host.');
            }

            $userDir = $rootDir . '/storage/renders/family_' . $safeUserId;
            if (!is_dir($userDir)) {
                @mkdir($userDir, 0755, true);
            }
            $outputPath = $userDir . '/' . $renderUuid . '.mp4';
            $statusPath = $userDir . '/' . $renderUuid . '.status.json';
            $jobPath = $userDir . '/' . $renderUuid . '.job.json';
            $downloadUrl = '/api/family-studio/download/' . rawurlencode($renderUuid);
            $statusUrl = '/api/family-studio/render-status/' . rawurlencode($renderUuid);

            file_put_contents($statusPath, json_encode([
                'render_status'   => 'rendering',
                'render_progress' => 10,
                'download_url'    => '',
                'message'         => 'Compiling MP4 master...',
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            $pipAbsPath = '';
            $enablePip = ($payload['enable_pip'] ?? true) !== false;
            if ($enablePip) {
                $rawPip = trim((string) ($payload['pip_file_path'] ?? ''));
                if ($rawPip !== '' && !str_contains($rawPip, '..') && (str_starts_with($rawPip, '/public/uploads/') || str_starts_with($rawPip, '/uploads/')) && is_file($rootDir . $rawPip)) {
                    $pipAbsPath = $rootDir . $rawPip;
                } elseif (count($resolvedClips) >= 2) {
                    $pipAbsPath = $resolvedClips[1]['file_path'];
                }
            }

            file_put_contents($jobPath, json_encode([
                'clips'        => $resolvedClips,
                'output_path'  => $outputPath,
                'status_path'  => $statusPath,
                'download_url' => $downloadUrl,
                'options'      => [
                    'width'         => $dims[0],
                    'height'        => $dims[1],
                    'fps'           => (int) ($payload['frame_rate'] ?? 30),
                    'pip_file_path' => $pipAbsPath,
                ],
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            $phpBin = '';
            $phpCandidates = [
                trim((string) ($_ENV['PHP_CLI_BIN'] ?? getenv('PHP_CLI_BIN') ?: '')),
                PHP_SAPI === 'cli' && defined('PHP_BINARY') ? (string) PHP_BINARY : '',
                '/usr/local/bin/php',
                '/usr/bin/php',
                '/opt/homebrew/bin/php',
            ];
            foreach ($phpCandidates as $candidate) {
                if ($candidate !== '' && is_executable($candidate) && !str_contains(basename($candidate), 'lsphp') && !str_contains(basename($candidate), 'php-fpm')) {
                    $phpBin = $candidate;
                    break;
                }
            }
            if ($phpBin === '') {
                $phpBin = 'php';
            }

            $workerScript = $rootDir . '/scripts/compile_family_video_job.php';
            $cmd = sprintf(
                'nohup %s %s %s > /dev/null 2>&1 &',
                escapeshellarg($phpBin),
                escapeshellarg($workerScript),
                escapeshellarg($jobPath)
            );
            @exec($cmd);

            http_response_code(202);
            echo json_encode([
                'status'        => 202,
                'render_status' => 'rendering',
                'message'       => 'Compiling your MP4 master in the background...',
                'render_uuid'   => $renderUuid,
                'status_url'    => $statusUrl,
            ]);
        } catch (\RuntimeException $e) {
            $msg = $e->getMessage();
            $isUnavailable = str_starts_with($msg, 'FFMPEG_UNAVAILABLE:');
            http_response_code($isUnavailable ? 503 : 422);
            echo json_encode([
                'status'               => $isUnavailable ? 503 : 422,
                'message'              => $isUnavailable ? 'Server compiler unavailable; falling back to browser export.' : $msg,
                'fallback_recommended' => $isUnavailable ? 'browser' : null,
            ]);
        } catch (\Throwable) {
            http_response_code(500);
            echo json_encode(['status' => 500, 'message' => 'Failed to compile master MP4.']);
        }
    }

    /**
     * Poll background FamilyPlatform MP4 master compilation status.
     */
    public function studioRenderStatus(?string $renderUuid = null): void
    {
        header('Content-Type: application/json');
        $userId = (string) ($_SESSION['id'] ?? '');
        if ($userId === '') {
            http_response_code(401);
            echo json_encode(['status' => 401, 'message' => 'Authentication required.']);
            return;
        }
        $safeUserId = preg_replace('/[^a-zA-Z0-9_-]/', '', $userId) ?: '';
        $safeUuid = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $renderUuid) ?: '';
        $statusPath = dirname(__DIR__, 3) . '/storage/renders/family_' . $safeUserId . '/' . $safeUuid . '.status.json';
        if ($safeUserId === '' || $safeUuid === '' || !is_file($statusPath)) {
            http_response_code(404);
            echo json_encode(['status' => 404, 'message' => 'Render job not found.']);
            return;
        }
        $decoded = json_decode((string) file_get_contents($statusPath), true);
        if (!is_array($decoded)) {
            http_response_code(500);
            echo json_encode(['status' => 500, 'message' => 'Invalid render status file.']);
            return;
        }
        echo json_encode(['status' => 200] + $decoded);
    }

    /**
     * Stream/download a compiled FamilyPlatform MP4 master from private storage/renders/.
     */
    public function studioDownloadMaster(?string $renderUuid = null): void
    {
        $userId = (string) ($_SESSION['id'] ?? '');
        if ($userId === '') {
            http_response_code(401);
            echo 'Authentication required.';
            return;
        }
        $safeUserId = preg_replace('/[^a-zA-Z0-9_-]/', '', $userId) ?: '';
        $safeUuid = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $renderUuid) ?: '';
        $path = dirname(__DIR__, 3) . '/storage/renders/family_' . $safeUserId . '/' . $safeUuid . '.mp4';
        if ($safeUserId === '' || $safeUuid === '' || !is_file($path)) {
            http_response_code(404);
            echo 'Compiled master video not found.';
            return;
        }
        header('Content-Type: video/mp4');
        header('Content-Length: ' . (int) filesize($path));
        header('Accept-Ranges: bytes');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=3600');
        if (isset($_GET['download']) && (string) $_GET['download'] === '1') {
            header('Content-Disposition: attachment; filename="family-studio-' . $safeUuid . '.mp4"');
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
            readfile($path);
        }
    }

    /**
     * POST /api/reels/then-now-time-warp
     * Publishes or reposts a Then & Now comparison post as an animated 60fps Time-Warp Family Reel.
     *
     * Security Invariants:
     * - Enforces session authentication + CSRF validation + rate limiting.
     * - Resolves before_img / after_img strictly from the database post_comparisons row (never from client paths).
     * - Enforces FamilyPostAudienceService::canUserAccessPost, MemberRestrictionService, and PostMessage::isPostShareable.
     */
    public function createThenNowTimeWarpReel(): void
    {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }

        if (empty($_SESSION['id'])) {
            http_response_code(401);
            echo json_encode(['status' => 'error', 'message' => 'Unauthorised: Please sign in to share a Time-Warp Reel.']);
            return;
        }

        $userId = trim((string)$_SESSION['id']);

        try {
            self::validateCsrf();
            \Src\Limiter::limit($userId . ':then_now_reel', 'post');
        } catch (\Throwable) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Forbidden: invalid or missing security token.']);
            return;
        }

        $rawBody = file_get_contents('php://input');
        $jsonBody = is_string($rawBody) && $rawBody !== '' ? json_decode($rawBody, true) : null;
        $input = is_array($jsonBody) ? $jsonBody : $_POST;

        $postNo = isset($input['post_no']) ? (int)$input['post_no'] : 0;
        if ($postNo <= 0) {
            http_response_code(422);
            echo json_encode(['status' => 'error', 'message' => 'Invalid Then & Now post number specified.']);
            return;
        }

        try {
            $db = Db::connect2();
            $famCode = trim((string)($_SESSION['famCode'] ?? ''));
            if ($famCode === '') {
                $pStmt = $db->prepare('SELECT famCode FROM personal WHERE id = ? LIMIT 1');
                $pStmt->execute([$userId]);
                $famCode = trim((string)$pStmt->fetchColumn());
                if ($famCode !== '') {
                    $_SESSION['famCode'] = $famCode;
                }
            }

            if ($famCode === '') {
                http_response_code(401);
                echo json_encode(['status' => 'error', 'message' => 'Unauthorised: no active family code found.']);
                return;
            }

            \releaseSessionLock();

            $stmt = $db->prepare(
                "SELECT post_no, id, fullName, postMessage, postFamCode, post_img0, post_img1, voice_capsule_url, media_meta
                   FROM post
                  WHERE post_no = ? AND date_deleted IS NULL AND post_status = 'published'
                  LIMIT 1"
            );
            $stmt->execute([$postNo]);
            $orig = $stmt->fetch(\PDO::FETCH_ASSOC);

            if (!is_array($orig)) {
                http_response_code(404);
                echo json_encode(['status' => 'error', 'message' => 'Then & Now comparison post not found.']);
                return;
            }

            $origAuthorId = trim((string)($orig['id'] ?? ''));
            $isAuthor = ($origAuthorId === $userId);

            if (!$isAuthor) {
                if (\App\services\MemberRestrictionService::isRestricted($db, $origAuthorId, $userId, 'posts')
                    || \App\services\MemberRestrictionService::isRestricted($db, $origAuthorId, $userId, 'reels')) {
                    http_response_code(403);
                    echo json_encode(['status' => 'error', 'message' => 'You do not have permission to share this comparison.']);
                    return;
                }
                $audienceSvc = new \App\services\FamilyPostAudienceService($db);
                if (!$audienceSvc->canUserAccessPost($postNo, $userId)) {
                    http_response_code(403);
                    echo json_encode(['status' => 'error', 'message' => 'You do not have permission to access or share this comparison.']);
                    return;
                }
                if (!\App\controller\members\PostMessage::isPostShareable($orig)) {
                    http_response_code(403);
                    echo json_encode(['status' => 'error', 'message' => 'The author has turned off sharing for this comparison.']);
                    return;
                }
            }

            $cmpMap = \App\model\PostComparison::getForPosts([$postNo]);
            $cmp = $cmpMap[$postNo] ?? null;
            if (!is_array($cmp) || empty($cmp['before_img']) || empty($cmp['after_img'])) {
                http_response_code(422);
                echo json_encode(['status' => 'error', 'message' => 'That post is not a Then & Now photo comparison.']);
                return;
            }

            $beforeFile = basename((string)$cmp['before_img']);
            $afterFile = basename((string)$cmp['after_img']);
            $beforeLabel = trim((string)($cmp['before_label'] ?? 'Then')) ?: 'Then';
            $afterLabel = trim((string)($cmp['after_label'] ?? 'Now')) ?: 'Now';
            $mode = \App\model\PostComparison::cleanMode($cmp['comparison_mode'] ?? 'classic');

            $customNote = isset($input['caption']) && is_string($input['caption'])
                ? \App\services\LinkPreviewService::sanitizePostMessage(trim($input['caption']))
                : '';

            $origMessage = \App\model\Post::cleanDisplayCaption((string)($orig['postMessage'] ?? ''));
            $origAuthorName = trim((string)($orig['fullName'] ?? 'Family Member'));

            if ($customNote !== '') {
                $caption = $isAuthor
                    ? $customNote
                    : "{$customNote} · ⏳ Time-Warp from {$origAuthorName} ({$beforeLabel} → {$afterLabel})";
            } elseif ($origMessage !== '') {
                $caption = $isAuthor
                    ? "⏳ Time-Warp ({$beforeLabel} → {$afterLabel}): {$origMessage}"
                    : "⏳ Time-Warp shared from {$origAuthorName} ({$beforeLabel} → {$afterLabel}): {$origMessage}";
            } else {
                $caption = $isAuthor
                    ? "⏳ Then & Now Time-Warp: {$beforeLabel} → {$afterLabel}"
                    : "⏳ Then & Now Time-Warp from {$origAuthorName}: {$beforeLabel} → {$afterLabel}";
            }
            $caption = mb_substr($caption, 0, 500);

            $videoUrl = '/api/reels/time-warp-player?' . http_build_query([
                'post_no' => $postNo,
                'before' => $beforeFile,
                'after' => $afterFile,
                'before_label' => $beforeLabel,
                'after_label' => $afterLabel,
                'mode' => $mode,
            ]);

            $thumbnailPath = '/resources/images/post/' . rawurlencode($afterFile);

            // Optional client-rendered composite Time-Warp thumbnail
            $thumbnailData = isset($input['thumbnail_data']) && is_string($input['thumbnail_data']) ? $input['thumbnail_data'] : '';
            if ($thumbnailData !== '' && str_contains($thumbnailData, 'base64,')) {
                $rawBase64 = explode('base64,', $thumbnailData)[1] ?? '';
                $decodedImg = base64_decode($rawBase64, true);
                $imgInfo = is_string($decodedImg) ? @getimagesizefromstring($decodedImg) : false;
                if (is_array($imgInfo)
                    && in_array($imgInfo[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
                    && strlen((string)$decodedImg) <= 5 * 1024 * 1024) {
                    $thumbDir = dirname(__DIR__, 3) . '/resources/images/reels/thumbs/';
                    if (!is_dir($thumbDir)) {
                        mkdir($thumbDir, 0755, true);
                    }
                    $thumbName = 'thumb_tw_' . preg_replace('/[^a-zA-Z0-9_-]/', '', $userId) . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.jpg';
                    file_put_contents($thumbDir . $thumbName, $decodedImg);
                    $thumbnailPath = '/resources/images/reels/thumbs/' . $thumbName;
                }
            }

            $voiceUrl = !empty($orig['voice_capsule_url']) ? trim((string)$orig['voice_capsule_url']) : '';
            $audioUrl = ($voiceUrl !== '' && str_starts_with($voiceUrl, '/'))
                ? $voiceUrl
                : '/audio/reels/library/acoustic_warmth.wav';
            $musicTitle = ($voiceUrl !== '' && str_starts_with($voiceUrl, '/'))
                ? "15s Voice Story · {$origAuthorName}"
                : 'Acoustic Warmth & Memories';

            $reelId = Reel::createReel([
                'user_id' => $userId,
                'famCode' => $famCode,
                'caption' => $caption,
                'video_url' => $videoUrl,
                'thumbnail_url' => $thumbnailPath,
                'aspect_ratio' => '9:16',
                'category' => 'milestone',
                'music_title' => $musicTitle,
                'audio_url' => $audioUrl,
                'video_volume' => 100,
                'music_volume' => 55,
                'audio_start_sec' => 0.0,
            ]);

            $authorNotified = false;
            if (!$isAuthor && $origAuthorId !== '') {
                $sharerName = \App\controller\members\PostMessage::resolveUserDisplayName($db, $userId);
                $authorNotified = \App\controller\members\PostMessage::notifyAuthorOfPostShare(
                    $db,
                    $postNo,
                    $origAuthorId,
                    $userId,
                    $sharerName,
                    'reel'
                );
            }

            $createdReel = Reel::getReelById($reelId, $userId);

            echo json_encode([
                'status' => 'success',
                'message' => 'Then & Now Time-Warp published to Family Reels!',
                'reel_id' => $reelId,
                'reel_url' => '/reels?id=' . $reelId,
                'author_notified' => $authorNotified,
                'data' => $createdReel,
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            error_log('[ReelsController::createThenNowTimeWarpReel] ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Unable to publish Time-Warp Reel. Please try again.']);
        }
    }
}
