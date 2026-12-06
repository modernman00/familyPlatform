<?php

declare(strict_types=1);

namespace App\controller\members;

use App\controller\BaseController;
use App\services\AncestralReverseEngine;
use App\services\FamilyPortraitSynthesisService;
use App\services\LivingMotionVideoService;
use InvalidArgumentException;
use Src\AuditLogger;
use Src\Db;
use Src\Limiter;
use Src\SelectFn;
use Src\functionality\SignIn;
use Src\Exceptions\ForbiddenException;
use Throwable;

final class LivingHeirloomController extends BaseController
{
    private string $userId;
    private string $famCode;

    public function __construct()
    {
        parent::__construct();
        if (empty($_SESSION['id'])) {
            SignIn::verify();
        }

        $this->userId = (string)($_SESSION['id'] ?? '');
        if (empty($this->userId)) {
            throw new ForbiddenException("Authentication required to access Living Heirloom.");
        }

        $this->famCode = BaseController::getActiveFamilyCode($this->userId);
    }

    /**
     * Render the Living Heirloom studio.
     */
    public function index(): void
    {
        $userData = SelectFn::selectOneRow('personal', 'id', $this->userId) ?: [];
        $data = $userData;

        $pdo = Db::connect2();
        $videoService = new LivingMotionVideoService();
        $videoService->ensureSchema($pdo);

        $stmt = $pdo->prepare("SELECT * FROM family_living_heirlooms WHERE fam_code = ? ORDER BY id DESC LIMIT 20");
        $stmt->execute([$this->famCode]);
        $heirlooms = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        $reverseEngine = new AncestralReverseEngine();
        $treeInventory = $reverseEngine->getTreePortraitInventory($pdo, $this->famCode);

        $livingMotionCaps = $videoService->detectActiveProvider();
        $motionPresets = LivingMotionVideoService::getPresetsForUi();
        $ttsVoices = LivingMotionVideoService::TTS_VOICES;
        $outputFormats = LivingMotionVideoService::OUTPUT_FORMATS;

        view('member.livingHeirloom', compact(
            'data',
            'userData',
            'heirlooms',
            'treeInventory',
            'livingMotionCaps',
            'motionPresets',
            'ttsVoices',
            'outputFormats'
        ));
    }

    /**
     * API: Save an animated or synthesised heirloom portrait to the family archives.
     * Route: POST /api/heirloom/save-portrait
     */
    public function savePortrait(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $raw = file_get_contents('php://input');
            $json = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
            self::validateCsrf(is_array($json) ? $json : []);

            $ancestorName = trim(strip_tags((string)($json['ancestor_name'] ?? $_POST['ancestor_name'] ?? 'Family Ancestor')));
            $eraYear = trim(strip_tags((string)($json['era_year'] ?? $_POST['era_year'] ?? 'Circa 1950')));
            $imageUrl = trim((string)($json['image_url'] ?? $_POST['image_url'] ?? ''));
            $storyNote = trim(strip_tags((string)($json['story_note'] ?? $_POST['story_note'] ?? '')));
            $rawVideoUrl = trim((string)($json['video_url'] ?? $_POST['video_url'] ?? ''));
            $motionPreset = trim((string)($json['motion_preset'] ?? $_POST['motion_preset'] ?? ''));

            if ($imageUrl === '' || !LivingMotionVideoService::isAllowedImageUrl($imageUrl)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Valid portrait image required.']);
                return;
            }

            $pdo = Db::connect2();
            if (!self::userCanAccessPostImage($pdo, $this->userId, $this->famCode, $imageUrl)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'Unauthorised portrait image reference.']);
                return;
            }
            (new LivingMotionVideoService())->ensureSchema($pdo);

            $videoUrl = null;
            if ($rawVideoUrl !== '') {
                if (!LivingMotionVideoService::isAllowedVideoUrl($rawVideoUrl)) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'Invalid heirloom video URL.']);
                    return;
                }
                if (!$this->verifyHeirloomVideoOwnership($pdo, $rawVideoUrl)) {
                    http_response_code(403);
                    echo json_encode(['success' => false, 'error' => 'Unauthorised heirloom video reference.']);
                    return;
                }
                $videoUrl = $rawVideoUrl;
            }
            $cleanPreset = $motionPreset !== '' ? LivingMotionVideoService::sanitisePreset($motionPreset) : null;

            $stmt = $pdo->prepare(
                "INSERT INTO family_living_heirlooms (user_id, fam_code, ancestor_name, era_year, image_url, story_note, video_url, motion_preset)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $stmt->execute([$this->userId, $this->famCode, $ancestorName, $eraYear, $imageUrl, $storyNote, $videoUrl, $cleanPreset]);

            echo json_encode([
                'success' => true,
                'id'      => (int)$pdo->lastInsertId(),
                'message' => "Living Heirloom for {$ancestorName} saved to family archive.",
            ]);
        } catch (Throwable $e) {
            if ($e instanceof \Src\Exceptions\UnauthorisedException) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            } else {
                error_log('[LivingHeirloomController::savePortrait] ' . $e->getMessage());
                http_response_code(500);
                echo json_encode(['success' => false, 'error' => 'Unable to save Living Heirloom right now.']);
            }
        }
        return;
    }

    /**
     * API: Generate a Re-Emotion portrait keyframe (Warm Smile, Joyful Laugh, etc.).
     * Route: POST /api/heirloom/re-emotion
     */
    public function reEmotion(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $raw = file_get_contents('php://input');
            $json = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
            self::validateCsrf(is_array($json) ? $json : []);

            if (class_exists(Limiter::class)) {
                Limiter::limit($this->userId, 'heirloom_re_emotion');
            }

            $imageSource = (string)($json['image_source'] ?? '');
            $emotion = (string)($json['emotion'] ?? 'warm_smile');

            $service = new FamilyPortraitSynthesisService();
            $bytes = $service->resolveSafeImageBytes($imageSource);
            $result = $service->generateReEmotionPortrait($bytes, $emotion);

            echo json_encode($result);
        } catch (InvalidArgumentException $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        } catch (Throwable $e) {
            $code = ($e instanceof \Src\Exceptions\UnauthorisedException) ? 403 : 500;
            http_response_code($code);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * API: Predict how someone will look in +10, +20, +30, +40 years.
     * Route: POST /api/heirloom/age-progression
     */
    public function ageProgression(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $raw = file_get_contents('php://input');
            $json = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
            self::validateCsrf(is_array($json) ? $json : []);

            if (class_exists(Limiter::class)) {
                Limiter::limit($this->userId, 'heirloom_age_prog');
            }

            $imageSource = (string)($json['image_source'] ?? '');
            $currentAge = (int)($json['current_age'] ?? 30);
            $yearsDelta = (int)($json['years_delta'] ?? 20);
            $gender = trim(strip_tags((string)($json['gender'] ?? 'Unspecified')));

            $service = new FamilyPortraitSynthesisService();
            $bytes = $service->resolveSafeImageBytes($imageSource);
            $result = $service->generateAgeProgression($bytes, $currentAge, $yearsDelta, $gender);

            echo json_encode($result);
        } catch (InvalidArgumentException $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        } catch (Throwable $e) {
            $code = ($e instanceof \Src\Exceptions\UnauthorisedException) ? 403 : 500;
            http_response_code($code);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * API: List photographed and unphotographed family tree members for reverse computation.
     * Route: GET /api/heirloom/tree-ancestors
     */
    public function treeAncestors(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $pdo = Db::connect2();
            $engine = new AncestralReverseEngine();
            $inventory = $engine->getTreePortraitInventory($pdo, $this->famCode);

            echo json_encode([
                'success'                  => true,
                'photographed'             => $inventory['photographed'],
                'unphotographed_ancestors' => $inventory['unphotographed_ancestors'],
            ]);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * API: Run Leave-One-Out calibration across photographed family tree members.
     * Route: POST /api/heirloom/calibrate-tree
     */
    public function calibrateTree(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $raw = file_get_contents('php://input');
            $json = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
            self::validateCsrf(is_array($json) ? $json : []);

            $pdo = Db::connect2();
            $engine = new AncestralReverseEngine();
            $calibration = $engine->calibrateFamilyTree($pdo, $this->famCode);

            echo json_encode([
                'success'     => true,
                'calibration' => $calibration,
            ]);
        } catch (Throwable $e) {
            $code = ($e instanceof \Src\Exceptions\UnauthorisedException) ? 403 : 500;
            http_response_code($code);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * API: Synthesise an unphotographed ancestor's portrait via calibrated reverse computation.
     * Route: POST /api/heirloom/reverse-ancestor
     */
    public function reverseAncestor(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $raw = file_get_contents('php://input');
            $json = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
            self::validateCsrf(is_array($json) ? $json : []);

            if (class_exists(Limiter::class)) {
                Limiter::limit($this->userId, 'heirloom_reverse_ancestor');
            }

            $targetNodeId = (int)($json['target_node_id'] ?? 0);
            if ($targetNodeId <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Please select a valid ancestor from your Family Tree.']);
                return;
            }

            $pdo = Db::connect2();
            $engine = new AncestralReverseEngine();
            $result = $engine->predictAncestorPortrait($pdo, $this->famCode, $targetNodeId);

            echo json_encode($result);
        } catch (InvalidArgumentException $e) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        } catch (Throwable $e) {
            $code = ($e instanceof \Src\Exceptions\UnauthorisedException) ? 403 : 500;
            http_response_code($code);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * API: Publish a Living Heirloom, Age Progression, or Ancestral Reconstruction portrait
     * directly to the Family Post Feed.
     * Route: POST /api/heirloom/publish-to-feed
     */
    public function publishToFeed(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $raw = file_get_contents('php://input');
            $json = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
            self::validateCsrf(is_array($json) ? $json : []);

            if (class_exists(Limiter::class)) {
                Limiter::limit($this->userId, 'heirloom_publish_feed');
            }

            $imageSource = (string)($json['image_source'] ?? '');
            $rawVideoUrl = trim((string)($json['video_url'] ?? ''));
            $caption = trim(strip_tags((string)($json['caption'] ?? '')));
            $modeLabel = trim(strip_tags((string)($json['mode_label'] ?? 'Living Heirloom Portrait')));

            $pdo = Db::connect2();
            $feedVideoUrl = null;
            if ($rawVideoUrl !== '') {
                if (!LivingMotionVideoService::isAllowedVideoUrl($rawVideoUrl)) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'Invalid video attachment URL.']);
                    return;
                }
                if (!$this->verifyHeirloomVideoOwnership($pdo, $rawVideoUrl)) {
                    http_response_code(403);
                    echo json_encode(['success' => false, 'error' => 'Unauthorised heirloom video reference.']);
                    return;
                }
                if (str_starts_with($rawVideoUrl, '/public/uploads/heirloom-videos/')) {
                    $rootDir = dirname(__DIR__, 3);
                    $srcFile = realpath($rootDir . $rawVideoUrl);
                    $expectedDir = realpath($rootDir . '/public/uploads/heirloom-videos');
                    if ($srcFile === false || $expectedDir === false || !str_starts_with($srcFile, $expectedDir . DIRECTORY_SEPARATOR) || !is_file($srcFile)) {
                        http_response_code(400);
                        echo json_encode(['success' => false, 'error' => 'Generated video file could not be located.']);
                        return;
                    }
                    $ext = strtolower(pathinfo($srcFile, PATHINFO_EXTENSION)) === 'webm' ? 'webm' : 'mp4';
                    $videoPostsDir = $rootDir . '/resources/videos/posts';
                    if (!is_dir($videoPostsDir) && !@mkdir($videoPostsDir, 0755, true) && !is_dir($videoPostsDir)) {
                        http_response_code(500);
                        echo json_encode(['success' => false, 'error' => 'Post video storage is unavailable right now.']);
                        return;
                    }
                    $destName = 'heirloom_' . bin2hex(random_bytes(10)) . '.' . $ext;
                    if (!@copy($srcFile, $videoPostsDir . '/' . $destName)) {
                        http_response_code(500);
                        echo json_encode(['success' => false, 'error' => 'Unable to copy video for feed post.']);
                        return;
                    }
                    $feedVideoUrl = '/resources/videos/posts/' . $destName;
                } else {
                    $feedVideoUrl = $rawVideoUrl;
                }
            }

            if ($feedVideoUrl === null && $imageSource === '') {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'A portrait image or video is required to post to the feed.']);
                return;
            }
            if ($imageSource !== '' && !self::userCanAccessPostImage($pdo, $this->userId, $this->famCode, $imageSource)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'Unauthorised portrait image reference.']);
                return;
            }

            $fileName = null;
            if ($feedVideoUrl === null) {
                $service = new FamilyPortraitSynthesisService();
                $bytes = $service->resolveSafeImageBytes($imageSource);
                $jpegBytes = $service->normaliseToJpeg($bytes);

                $postDir = dirname(__DIR__, 3) . '/resources/images/post';
                if (!is_dir($postDir) && !@mkdir($postDir, 0755, true) && !is_dir($postDir)) {
                    http_response_code(500);
                    echo json_encode(['success' => false, 'error' => 'Post image storage is unavailable right now.']);
                    return;
                }

                $fileName = 'heirloom_' . bin2hex(random_bytes(10)) . '.jpg';
                if (@file_put_contents($postDir . '/' . $fileName, $jpegBytes) === false) {
                    http_response_code(500);
                    echo json_encode(['success' => false, 'error' => 'Unable to save portrait image for feed post.']);
                    return;
                }
            }

            $pdo = Db::connect2();
            $uStmt = $pdo->prepare(
                'SELECT firstName, lastName, (SELECT img FROM profilePics WHERE id = personal.id LIMIT 1) AS profile_img
                 FROM personal WHERE id = ? LIMIT 1'
            );
            $uStmt->execute([$this->userId]);
            $author = $uStmt->fetch(\PDO::FETCH_ASSOC) ?: [];
            $fullName = trim((string)($author['firstName'] ?? '') . ' ' . (string)($author['lastName'] ?? '')) ?: 'Family Member';
            $profileImg = (string)($author['profile_img'] ?? 'default.png');

            $postMessage = $caption !== '' ? $caption : "🏛️ {$modeLabel} — shared from the Heritage & Portrait Studio.";
            if ($feedVideoUrl !== null && !str_contains($postMessage, $feedVideoUrl)) {
                $postMessage .= "\n\n" . $feedVideoUrl;
            }
            $postTime = function_exists('milliSeconds') ? (string)milliSeconds() : date('Y-m-d H:i:s');

            $ins = $pdo->prepare(
                'INSERT INTO post (id, fullName, profileImg, postMessage, postFamCode, post_time, post_status, post_img0, date_created)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())'
            );
            $ins->execute([$this->userId, $fullName, $profileImg, $postMessage, $this->famCode, $postTime, 'published', $fileName]);

            $postNo = (int)$pdo->lastInsertId();

            echo json_encode([
                'success'   => true,
                'post_no'   => $postNo,
                'video_url' => $feedVideoUrl,
                'message'   => 'Published to your Family Feed!',
                'post'      => [
                    'post_no'      => (string)$postNo,
                    'id'           => $this->userId,
                    'fullName'     => $fullName,
                    'firstName'    => (string)($author['firstName'] ?? ''),
                    'lastName'     => (string)($author['lastName'] ?? ''),
                    'profileImg'   => $profileImg,
                    'postMessage'  => $postMessage,
                    'postFamCode'  => $this->famCode,
                    'post_likes'   => 0,
                    'comments'     => [],
                    'post_time'    => $postTime,
                    'date_created' => date('Y-m-d H:i:s'),
                    'videos'       => $feedVideoUrl !== null ? [$feedVideoUrl] : [],
                ],
            ]);
        } catch (InvalidArgumentException $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        } catch (Throwable $e) {
            $code = ($e instanceof \Src\Exceptions\UnauthorisedException) ? 403 : 500;
            http_response_code($code);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * API: Generate a real Photo-to-Video Living Motion clip (smile, talk, wave/gesture, laugh, nod).
     * Route: POST /api/heirloom/generate-video
     */
    public function generateVideo(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $raw = file_get_contents('php://input');
            $json = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
            self::validateCsrf(is_array($json) ? $json : []);

            if (class_exists(Limiter::class)) {
                Limiter::limit($this->userId, 'heirloom_photo_to_video');
            }

            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }

            $pdo = Db::connect2();
            $imageSource = (string)($json['image_source'] ?? '');
            if (!self::userCanAccessPostImage($pdo, $this->userId, $this->famCode, $imageSource)) {
                throw new \Src\Exceptions\UnauthorisedException('Unauthorised image reference.');
            }

            $service = new LivingMotionVideoService();
            $result = $service->startGeneration($pdo, $this->userId, $this->famCode, is_array($json) ? $json : []);

            if (class_exists(AuditLogger::class)) {
                AuditLogger::log('living_motion.video_generated', [
                    'user_id'       => $this->userId,
                    'fam_code'      => $this->famCode,
                    'job_id'        => $result['job_id'] ?? '',
                    'provider'      => $result['provider'] ?? '',
                    'motion_preset' => $result['motion_preset'] ?? '',
                    'output_format' => $result['output_format'] ?? 'portrait',
                    'group_photo'   => (bool)($result['group_photo'] ?? false),
                    'cached'        => $result['cached'] ?? false,
                ]);
            }

            echo json_encode($result);
        } catch (InvalidArgumentException $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        } catch (Throwable $e) {
            if ($e instanceof \Src\Exceptions\UnauthorisedException) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            } else {
                error_log('[LivingHeirloomController::generateVideo] ' . $e->getMessage());
                http_response_code(500);
                echo json_encode(['success' => false, 'error' => 'Unable to generate Living Motion video right now.']);
            }
        }
    }

    /**
     * API: Poll status of a Photo-to-Video Living Motion job (strictly tenant/owner scoped).
     * Route: GET /api/heirloom/video-status/{jobId}
     */
    public function videoStatus(string $jobId = ''): void
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $cleanJobId = trim($jobId);
            if ($cleanJobId === '') {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Job identifier is required.']);
                return;
            }

            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }

            $pdo = Db::connect2();
            $service = new LivingMotionVideoService();
            $result = $service->getJobStatus($pdo, $this->userId, $this->famCode, $cleanJobId);

            if ($result === null) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'Video generation job not found.']);
                return;
            }

            echo json_encode($result);
        } catch (Throwable $e) {
            error_log('[LivingHeirloomController::videoStatus] ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Unable to retrieve video generation status right now.']);
        }
    }

    /**
     * API: Check active Living Motion video engine & self-hosted GPU sidecar health (no internal URLs/secrets exposed).
     * Route: GET /api/heirloom/sidecar-status
     */
    public function sidecarStatus(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            $service = new LivingMotionVideoService();
            $health = $service->checkSidecarHealth();
            echo json_encode([
                'success' => true,
                'sidecar' => $health,
            ]);
        } catch (Throwable $e) {
            error_log('[LivingHeirloomController::sidecarStatus] ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Unable to check video engine status right now.']);
        }
    }

    /**
     * Enforce family/owner scoping when a client references a protected image path or URL.
     */
    public static function userCanAccessPostImage(\PDO $pdo, string $userId, string $famCode, string $imageSource): bool
    {
        $clean = trim($imageSource);
        if ($clean === '') {
            return true;
        }
        if (str_contains($clean, "\0") || str_contains($clean, '..')) {
            return false;
        }
        if (preg_match('/^data:image\/(png|jpeg|jpg|webp|heic|heif);base64,[A-Za-z0-9+\/=\r\n]+$/i', $clean) === 1) {
            return true;
        }

        // Canonicalise HTTPS URLs to their path component after allowlist check
        $pathRaw = $clean;
        if (preg_match('#^https?://#i', $clean) === 1) {
            $parsedPath = parse_url($clean, PHP_URL_PATH);
            $pathRaw = is_string($parsedPath) ? $parsedPath : '';
        }

        $pathNoQuery = (string)(strtok($pathRaw, '?') ?: $pathRaw);
        $decodedPath = str_replace('\\', '/', rawurldecode($pathNoQuery));
        $canonicalPath = preg_replace('#/+#', '/', $decodedPath) ?? '';
        if ($canonicalPath === '' || str_contains($canonicalPath, '..') || str_contains($canonicalPath, '/./') || str_ends_with($canonicalPath, '/.')) {
            return false;
        }

        if (str_starts_with($canonicalPath, '/public/uploads/heirloom-videos/')) {
            if (preg_match('#^/public/uploads/heirloom-videos/(lm_[a-f0-9]+)(?:_f\d+)?\.(?:jpg|jpeg|png|webp|mp4|webm)$#i', $canonicalPath, $m) !== 1) {
                return false;
            }
            $jobStmt = $pdo->prepare('SELECT 1 FROM family_living_motion_jobs WHERE job_id = ? AND fam_code = ? LIMIT 1');
            $jobStmt->execute([$m[1], $famCode]);
            return $jobStmt->fetchColumn() !== false;
        }

        if (str_starts_with($canonicalPath, '/resources/images/profile/')) {
            $safeProfile = basename($canonicalPath);
            if (in_array(strtolower($safeProfile), ['avatarm.png', 'avatarf.png', 'default.png', 'avatar.png'], true)) {
                return true;
            }
            $pStmt = $pdo->prepare(
                'SELECT 1 FROM profilePics pp
                 LEFT JOIN personal p ON p.id = pp.id
                 WHERE pp.img = ? AND (pp.id = ? OR p.famCode = ?)
                 LIMIT 1'
            );
            $pStmt->execute([$safeProfile, $userId, $famCode]);
            if ($pStmt->fetchColumn() !== false) {
                return true;
            }
            $nodeStmt = $pdo->prepare(
                'SELECT 1 FROM family_nodes WHERE family_code = ? AND (avatar_url = ? OR avatar_url LIKE ?) LIMIT 1'
            );
            $nodeStmt->execute([$famCode, $canonicalPath, '%/' . $safeProfile]);
            return $nodeStmt->fetchColumn() !== false;
        }

        if (str_starts_with($canonicalPath, '/resources/images/')) {
            $rawSub = ltrim(substr($canonicalPath, strlen('/resources/images/post/')), '/');
            if (!str_starts_with($canonicalPath, '/resources/images/post/')) {
                $rawSub = ltrim(substr($canonicalPath, strlen('/resources/images/')), '/');
            }
            if ($rawSub === '' || str_contains($rawSub, '/')) {
                return false;
            }

            $decoded = basename($rawSub);
            $encoded = rawurlencode($decoded);

            $stmt = $pdo->prepare(
                'SELECT 1 FROM post
                 WHERE date_deleted IS NULL
                   AND (postFamCode = ? OR id = ?)
                   AND (post_img0 IN (?, ?) OR post_img1 IN (?, ?) OR post_img2 IN (?, ?)
                        OR post_img3 IN (?, ?) OR post_img4 IN (?, ?) OR post_img5 IN (?, ?))
                 LIMIT 1'
            );
            $stmt->execute([
                $famCode,
                $userId,
                $decoded, $encoded,
                $decoded, $encoded,
                $decoded, $encoded,
                $decoded, $encoded,
                $decoded, $encoded,
                $decoded, $encoded,
            ]);
            if ($stmt->fetchColumn() !== false) {
                return true;
            }

            try {
                $imgStmt = $pdo->prepare(
                    'SELECT 1 FROM images WHERE img IN (?, ?) AND (id = ? OR is_public = 1) LIMIT 1'
                );
                $imgStmt->execute([$decoded, $encoded, $userId]);
                if ($imgStmt->fetchColumn() !== false) {
                    return true;
                }
            } catch (\PDOException $e) {
                $imgStmt = $pdo->prepare(
                    'SELECT 1 FROM images WHERE img IN (?, ?) AND id = ? LIMIT 1'
                );
                $imgStmt->execute([$decoded, $encoded, $userId]);
                if ($imgStmt->fetchColumn() !== false) {
                    return true;
                }
            }

            return false;
        }

        return false;
    }

    /**
     * Strictly verify fail-closed that any referenced video URL belongs to the caller's family.
     */
    private function verifyHeirloomVideoOwnership(\PDO $pdo, string $videoUrl): bool
    {
        $clean = trim($videoUrl);
        if ($clean === '' || str_contains($clean, "\0") || str_contains($clean, '..')) {
            return false;
        }

        if (str_starts_with($clean, '/public/uploads/heirloom-videos/')) {
            $jobId = null;
            if (preg_match('#^/public/uploads/heirloom-videos/(lm_[a-f0-9]+)\.(?:mp4|webm)$#i', $clean, $m) === 1) {
                $jobId = $m[1];
            }
            if ($jobId !== null) {
                $stmt = $pdo->prepare(
                    'SELECT 1 FROM family_living_motion_jobs WHERE fam_code = ? AND (video_url = ? OR job_id = ?) LIMIT 1'
                );
                $stmt->execute([$this->famCode, $clean, $jobId]);
                return $stmt->fetchColumn() !== false;
            }
            $stmt = $pdo->prepare('SELECT 1 FROM family_living_motion_jobs WHERE fam_code = ? AND video_url = ? LIMIT 1');
            $stmt->execute([$this->famCode, $clean]);
            return $stmt->fetchColumn() !== false;
        }

        if (str_starts_with($clean, '/resources/videos/posts/')) {
            $stmt = $pdo->prepare('SELECT 1 FROM family_living_motion_jobs WHERE fam_code = ? AND video_url = ? LIMIT 1');
            $stmt->execute([$this->famCode, $clean]);
            if ($stmt->fetchColumn() !== false) {
                return true;
            }
            $postStmt = $pdo->prepare(
                'SELECT 1 FROM post WHERE date_deleted IS NULL AND (postFamCode = ? OR id = ?) AND postMessage LIKE ? LIMIT 1'
            );
            $postStmt->execute([$this->famCode, $this->userId, '%' . addcslashes($clean, '%_\\') . '%']);
            return $postStmt->fetchColumn() !== false;
        }

        if (preg_match('#^https://#i', $clean) === 1) {
            $stmt = $pdo->prepare('SELECT 1 FROM family_living_motion_jobs WHERE fam_code = ? AND video_url = ? LIMIT 1');
            $stmt->execute([$this->famCode, $clean]);
            return $stmt->fetchColumn() !== false;
        }

        return false;
    }
}
