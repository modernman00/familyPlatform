<?php

declare(strict_types=1);

namespace App\controller\members;

use App\controller\BaseController;
use App\services\AncestralReverseEngine;
use App\services\FamilyPortraitSynthesisService;
use App\services\HeritagePhotoRestoreService;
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
        $galleryPhotos = $this->fetchFamilyGalleryPhotos($pdo, $treeInventory['photographed']);

        view('member.livingHeirloom', compact(
            'data',
            'userData',
            'heirlooms',
            'treeInventory',
            'livingMotionCaps',
            'motionPresets',
            'ttsVoices',
            'outputFormats',
            'galleryPhotos'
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
            $cleanPreset = $motionPreset !== ''
                ? ($motionPreset === 'memory_reel' ? 'memory_reel' : LivingMotionVideoService::sanitisePreset($motionPreset))
                : null;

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
            $json = $this->readJsonPayloadOrRespond();
            if ($json === null) {
                return;
            }
            self::validateCsrf($json);

            if (class_exists(Limiter::class)) {
                Limiter::limit($this->userId, 'heirloom_photo_to_video');
            }

            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }

            $pdo = Db::connect2();
            if (($json['mode'] ?? '') === 'memory_reel') {
                $this->processGenerateReelPayload($pdo, $json);
                return;
            }

            $imageSource = (string)($json['image_source'] ?? '');
            if (!self::userCanAccessPostImage($pdo, $this->userId, $this->famCode, $imageSource)) {
                throw new \Src\Exceptions\UnauthorisedException('Unauthorised image reference.');
            }

            $payload = $json;
            $rawFaces = !empty($payload['detected_faces_json'])
                ? $payload['detected_faces_json']
                : ($payload['face_boxes'] ?? []);
            if (array_key_exists('face_boxes', $payload) || array_key_exists('detected_faces_json', $payload)) {
                $cleanFaces = HeritagePhotoRestoreService::sanitiseFaceBoxes($rawFaces);
                $payload['face_boxes'] = $cleanFaces;
                $payload['detected_faces_json'] = json_encode($cleanFaces, JSON_UNESCAPED_SLASHES) ?: '[]';
            }

            $service = new LivingMotionVideoService();
            $quota = $this->applyDailyQuotaFallbackIfNeeded($pdo, $service, $payload);
            $result = $service->startGeneration($pdo, $this->userId, $this->famCode, $payload);
            $result['quota'] = $quota;
            $result['quota_fallback'] = !empty($payload['quota_fallback']);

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
     * API: Restore, de-glare, repair scratches/stains and optionally colourise an archival family photo.
     * Route: POST /api/heirloom/restore-photo
     */
    public function restorePhoto(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $payload = $this->readJsonPayloadOrRespond();
            if ($payload === null) {
                return;
            }
            self::validateCsrf($payload);

            if (class_exists(Limiter::class)) {
                Limiter::limit($this->userId, 'heirloom_photo_restore');
            }

            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }

            $pdo = Db::connect2();
            $imageSource = trim((string)($payload['image_source'] ?? ''));
            if ($imageSource === '') {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Please select or upload a photograph to restore.']);
                return;
            }
            if (!self::userCanAccessPostImage($pdo, $this->userId, $this->famCode, $imageSource)) {
                throw new \Src\Exceptions\UnauthorisedException('Unauthorised photograph reference.');
            }

            $restoreService = new HeritagePhotoRestoreService();
            $priv = $this->resolveCallerQuotaPrivilege($pdo);
            $quota = $restoreService->checkDailyQuota($pdo, $this->userId, $priv['is_admin'], $priv['is_premium']);
            if (!$quota['allowed']) {
                $payload['force_local'] = true;
                $payload['quota_fallback'] = true;
            }

            $rawFaces = !empty($payload['detected_faces_json'])
                ? $payload['detected_faces_json']
                : ($payload['face_boxes'] ?? []);
            if (array_key_exists('face_boxes', $payload) || array_key_exists('detected_faces_json', $payload)) {
                $cleanFaces = HeritagePhotoRestoreService::sanitiseFaceBoxes($rawFaces);
                $payload['face_boxes'] = $cleanFaces;
                $payload['detected_faces_json'] = json_encode($cleanFaces, JSON_UNESCAPED_SLASHES) ?: '[]';
            }

            $result = $restoreService->startRestoreAsync($pdo, $this->userId, $this->famCode, $payload);
            $updatedQuota = $restoreService->checkDailyQuota($pdo, $this->userId, $priv['is_admin'], $priv['is_premium']);
            $result['quota'] = $updatedQuota;

            if (class_exists(AuditLogger::class)) {
                AuditLogger::log('living_motion.photo_restored', [
                    'user_id'            => $this->userId,
                    'fam_code'           => $this->famCode,
                    'job_id'             => $result['job_id'] ?? '',
                    'colourise'          => (bool)($result['colourise'] ?? true),
                    'face_count'         => (int)($result['face_count'] ?? 1),
                    'recommended_preset' => (string)($result['recommended_preset'] ?? 'vintage_portrait'),
                    'tier'               => (string)($result['tier'] ?? 'sovereign_gd'),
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
                error_log('[LivingHeirloomController::restorePhoto] ' . $e->getMessage());
                http_response_code(500);
                echo json_encode(['success' => false, 'error' => 'Unable to restore this photograph right now.']);
            }
        }
    }

    /**
     * API: Poll status of a Heritage Photo Restoration job (strictly family-scoped).
     * Route: GET /api/heirloom/restore-status/{jobId}
     */
    public function restoreStatus(string $jobId = ''): void
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $cleanJobId = trim($jobId);
            if ($cleanJobId === '') {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Restoration job identifier is required.']);
                return;
            }

            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }

            $pdo = Db::connect2();
            $restoreService = new HeritagePhotoRestoreService();
            $result = $restoreService->getRestoreJobStatus($pdo, $this->famCode, $cleanJobId);

            if ($result === null) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'Heritage restoration job not found.']);
                return;
            }

            echo json_encode($result);
        } catch (Throwable $e) {
            error_log('[LivingHeirloomController::restoreStatus] ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Unable to retrieve restoration status right now.']);
        }
    }

    /**
     * API: Persist a restored heritage photograph to family_living_heirlooms so the 24h TTL cleanup cron protects it.
     * Route: POST /api/heirloom/save-restored-gallery
     */
    public function saveRestoredGallery(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $raw = file_get_contents('php://input');
            $json = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
            $payload = is_array($json) ? $json : [];
            self::validateCsrf($payload);

            if (class_exists(Limiter::class)) {
                Limiter::limit($this->userId, 'heirloom_save_restored');
            }

            $restoredUrl = trim((string)($payload['restored_url'] ?? ''));
            $titleRaw = trim(strip_tags((string)($payload['title'] ?? $payload['ancestor_name'] ?? 'Restored Heritage Portrait')));
            $title = $titleRaw !== '' ? mb_substr($titleRaw, 0, 180) : 'Restored Heritage Portrait';
            $eraYearRaw = trim(strip_tags((string)($payload['era_year'] ?? 'Restored Archive')));
            $eraYear = $eraYearRaw !== '' ? mb_substr($eraYearRaw, 0, 50) : 'Restored Archive';
            $storyNote = mb_substr(trim(strip_tags((string)($payload['story_note'] ?? ''))), 0, 1000);

            if (!HeritagePhotoRestoreService::isAllowedRestoredUrl($restoredUrl)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'A valid restored heritage photograph URL is required.']);
                return;
            }

            $jobId = HeritagePhotoRestoreService::extractJobIdFromRestoredUrl($restoredUrl);
            if ($jobId === null) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Invalid restored photograph reference.']);
                return;
            }

            $pdo = Db::connect2();
            (new LivingMotionVideoService())->ensureSchema($pdo);

            // Strict fail-closed tenant/owner IDOR check against caller's fam_code
            $ownStmt = $pdo->prepare(
                'SELECT 1 FROM family_living_motion_jobs
                 WHERE job_id = ? AND fam_code = ? AND motion_preset = ?
                 LIMIT 1'
            );
            $ownStmt->execute([$jobId, $this->famCode, HeritagePhotoRestoreService::MOTION_PRESET_KEY]);
            if ($ownStmt->fetchColumn() === false) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'Unauthorised restored photograph reference.']);
                return;
            }

            $rootDir = dirname(__DIR__, 3);
            $expectedDir = realpath($rootDir . '/public/uploads/heirloom-videos');
            $srcFile = realpath($rootDir . $restoredUrl);
            if ($expectedDir === false || $srcFile === false || !str_starts_with($srcFile, $expectedDir . DIRECTORY_SEPARATOR) || !is_file($srcFile)) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'Restored photograph file could not be located on disk.']);
                return;
            }

            $ins = $pdo->prepare(
                'INSERT INTO family_living_heirlooms (user_id, fam_code, ancestor_name, era_year, image_url, story_note, video_url, motion_preset)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $ins->execute([
                $this->userId,
                $this->famCode,
                $title,
                $eraYear,
                $restoredUrl,
                $storyNote !== '' ? $storyNote : 'Restored in the Heritage Photo Studio.',
                null,
                HeritagePhotoRestoreService::MOTION_PRESET_KEY,
            ]);
            $heirloomId = (int)$pdo->lastInsertId();

            if (class_exists(AuditLogger::class)) {
                AuditLogger::log('living_motion.restored_photo_saved', [
                    'user_id'     => $this->userId,
                    'fam_code'    => $this->famCode,
                    'job_id'      => $jobId,
                    'heirloom_id' => $heirloomId,
                ]);
            }

            echo json_encode([
                'success'     => true,
                'saved_url'   => $restoredUrl,
                'heirloom_id' => $heirloomId,
                'message'     => 'Restored heritage photo saved to your family gallery.',
            ]);
        } catch (Throwable $e) {
            if ($e instanceof \Src\Exceptions\UnauthorisedException) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            } else {
                error_log('[LivingHeirloomController::saveRestoredGallery] ' . $e->getMessage());
                http_response_code(500);
                echo json_encode(['success' => false, 'error' => 'Unable to save restored photograph to your gallery right now.']);
            }
        }
    }

    /**
     * API: Generate a Multi-Photo Memory Reel MP4 stitching 2-5 family gallery or uploaded photos.
     * Route: POST /api/heirloom/generate-reel
     */
    public function generateReel(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $json = $this->readJsonPayloadOrRespond();
            if ($json === null) {
                return;
            }
            self::validateCsrf($json);

            if (class_exists(Limiter::class)) {
                Limiter::limit($this->userId, 'heirloom_photo_to_video');
            }

            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }

            $pdo = Db::connect2();
            $this->processGenerateReelPayload($pdo, $json);
        } catch (InvalidArgumentException $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        } catch (Throwable $e) {
            if ($e instanceof \Src\Exceptions\UnauthorisedException) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            } else {
                error_log('[LivingHeirloomController::generateReel] ' . $e->getMessage());
                http_response_code(500);
                echo json_encode(['success' => false, 'error' => 'Unable to generate Memory Reel right now.']);
            }
        }
    }

    /**
     * Validate tenant/IDOR access on all 2-5 reel images and start Memory Reel generation.
     *
     * @param array<string, mixed> $json
     */
    private function processGenerateReelPayload(\PDO $pdo, array $json): void
    {
        $rawSources = $json['image_sources'] ?? null;
        if (!is_array($rawSources)) {
            throw new InvalidArgumentException('Please select between 2 and 5 photos to create a Memory Reel.');
        }

        $cleanSources = [];
        foreach ($rawSources as $src) {
            if (!is_string($src) || trim($src) === '') {
                throw new InvalidArgumentException('Every photo selected for a Memory Reel must be valid.');
            }
            $trimmed = trim($src);
            if (!self::userCanAccessPostImage($pdo, $this->userId, $this->famCode, $trimmed)) {
                throw new \Src\Exceptions\UnauthorisedException('Unauthorised image reference in Memory Reel.');
            }
            $cleanSources[] = $trimmed;
        }

        $photoCount = count($cleanSources);
        if ($photoCount < LivingMotionVideoService::MEMORY_REEL_MIN_PHOTOS || $photoCount > LivingMotionVideoService::MEMORY_REEL_MAX_PHOTOS) {
            throw new InvalidArgumentException('Please select between 2 and 5 photos to create a Memory Reel.');
        }

        $json['image_sources'] = $cleanSources;
        $service = new LivingMotionVideoService();
        $quota = $this->applyDailyQuotaFallbackIfNeeded($pdo, $service, $json);
        $result = $service->startMemoryReelGeneration($pdo, $this->userId, $this->famCode, $json);
        $result['quota'] = $quota;
        $result['quota_fallback'] = !empty($json['quota_fallback']);

        if (class_exists(AuditLogger::class)) {
            AuditLogger::log('living_motion.memory_reel_generated', [
                'user_id'       => $this->userId,
                'fam_code'      => $this->famCode,
                'job_id'        => $result['job_id'] ?? '',
                'photo_count'   => $photoCount,
                'output_format' => $result['output_format'] ?? 'portrait',
                'cached'        => $result['cached'] ?? false,
            ]);
        }

        echo json_encode($result);
    }

    /**
     * Parse JSON request body safely, responding HTTP 413 if truncated/oversized or HTTP 400 on malformed JSON.
     *
     * @return array<string, mixed>|null
     */
    private function readJsonPayloadOrRespond(): ?array
    {
        $raw = file_get_contents('php://input');
        $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
        if (($raw === false || $raw === '') && $contentLength > 0) {
            http_response_code(413);
            echo json_encode([
                'success' => false,
                'error'   => 'This photograph upload is too large for the server limit. Please choose a smaller photograph or resize it first.',
            ]);
            return null;
        }
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'error'   => 'Invalid JSON request payload.',
            ]);
            return null;
        }
        return $decoded;
    }

    /**
     * Resolve whether the authenticated member holds admin (unlimited) or premium quota privileges.
     *
     * @return array{is_admin: bool, is_premium: bool}
     */
    private function resolveCallerQuotaPrivilege(\PDO $pdo): array
    {
        $authType = '';
        if (isset($_SESSION['auth']) && is_array($_SESSION['auth'])) {
            $authType = strtolower(trim((string)($_SESSION['auth']['type'] ?? '')));
        }
        if ($authType === '' && isset($_SESSION['type'])) {
            $authType = strtolower(trim((string)$_SESSION['type']));
        }
        $isAdmin = in_array($authType, ['admin', 'super_admin'], true) || BaseController::isSuperAdmin($this->userId);
        $isPremium = $isAdmin || in_array($authType, ['9090@', 'premium'], true);

        if (!$isPremium) {
            try {
                $stmt = $pdo->prepare('SELECT type, is_premium FROM account WHERE id = ? LIMIT 1');
                $stmt->execute([$this->userId]);
                $acc = $stmt->fetch(\PDO::FETCH_ASSOC);
                if (is_array($acc)) {
                    $accType = strtolower(trim((string)($acc['type'] ?? '')));
                    if (in_array($accType, ['admin', 'super_admin'], true)) {
                        $isAdmin = true;
                        $isPremium = true;
                    } elseif (!empty($acc['is_premium']) || in_array($accType, ['9090@', 'premium'], true)) {
                        $isPremium = true;
                    }
                }
            } catch (Throwable) {
                // Keep session-derived flags if account schema differs
            }
        }

        return [
            'is_admin'   => $isAdmin,
            'is_premium' => $isPremium,
        ];
    }

    /**
     * Check daily per-user generation quota and fall back gracefully to the $0.00 in-house local engine
     * when exceeded, mirroring restorePhoto() so Living Motion & Memory Reels never dead-end at 10/day.
     *
     * @param array<string, mixed> $payload
     * @return array{allowed: bool, used: int, limit: ?int, remaining: ?int, reset_at_utc: string}
     */
    private function applyDailyQuotaFallbackIfNeeded(\PDO $pdo, LivingMotionVideoService $service, array &$payload): array
    {
        $priv = $this->resolveCallerQuotaPrivilege($pdo);
        $payload['caller_is_admin'] = $priv['is_admin'];
        $payload['caller_is_premium'] = $priv['is_premium'];
        $quota = $service->checkDailyQuota($pdo, $this->userId, $priv['is_admin'], $priv['is_premium']);
        if (!$quota['allowed']) {
            $payload['force_local'] = true;
            $payload['quota_fallback'] = true;
        }

        return $quota;
    }

    /**
     * API: List family-scoped gallery & tree photos available for Memory Reel selection.
     * Route: GET /api/heirloom/gallery-photos
     */
    public function galleryPhotos(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            $pdo = Db::connect2();
            $treePhotographed = (new AncestralReverseEngine())->getTreePortraitInventory($pdo, $this->famCode)['photographed'];
            $photos = $this->fetchFamilyGalleryPhotos($pdo, $treePhotographed);
            echo json_encode([
                'success' => true,
                'photos'  => $photos,
            ]);
        } catch (Throwable $e) {
            error_log('[LivingHeirloomController::galleryPhotos] ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Unable to load family gallery photos right now.']);
        }
    }

    /**
     * Query up to $limit deduplicated local photos scoped strictly to the caller's family/ownership (zero N+1).
     *
     * @param array<int, array<string, mixed>> $treePhotographed
     * @return list<array{url: string, label: string, source: string}>
     */
    private function fetchFamilyGalleryPhotos(\PDO $pdo, array $treePhotographed = [], int $limit = 36): array
    {
        $rootDir = dirname(__DIR__, 3);
        $collected = [];
        $seen = [];

        $addPhoto = static function (string $url, string $label, string $source) use (&$collected, &$seen, $rootDir, $limit): void {
            if (count($collected) >= $limit) {
                return;
            }
            $cleanUrl = trim($url);
            if ($cleanUrl === '' || str_contains($cleanUrl, '..') || isset($seen[$cleanUrl])) {
                return;
            }
            $relPath = ltrim(strtok($cleanUrl, '?') ?: $cleanUrl, '/');
            $diskCandidates = [
                $rootDir . '/' . $relPath,
                $rootDir . '/public/' . $relPath,
            ];
            $exists = false;
            foreach ($diskCandidates as $cand) {
                if (is_file($cand) && filesize($cand) > 0) {
                    $exists = true;
                    break;
                }
            }
            if (!$exists) {
                return;
            }
            $seen[$cleanUrl] = true;
            $cleanLabel = trim(preg_replace('/\s+/', ' ', strip_tags($label)) ?? '');
            $collected[] = [
                'url'    => $cleanUrl,
                'label'  => $cleanLabel !== '' ? mb_substr($cleanLabel, 0, 48) : 'Family Photo',
                'source' => $source,
            ];
        };

        // 1. Family tree photographed portraits first (high heirloom relevance)
        foreach ($treePhotographed as $member) {
            $pUrl = (string)($member['photo_url'] ?? '');
            $pName = (string)($member['full_name'] ?? 'Family Member');
            if ($pUrl !== '') {
                $addPhoto($pUrl, $pName, 'tree');
            }
        }

        // 2. Family post feed photos (strictly scoped by postFamCode or author id)
        try {
            $postStmt = $pdo->prepare(
                'SELECT postMessage, post_img0, post_img1, post_img2, post_img3, post_img4, post_img5
                 FROM post
                 WHERE date_deleted IS NULL AND (postFamCode = ? OR id = ?)
                 ORDER BY post_no DESC
                 LIMIT 40'
            );
            $postStmt->execute([$this->famCode, $this->userId]);
            $rows = $postStmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            foreach ($rows as $r) {
                $msg = trim(strip_tags((string)($r['postMessage'] ?? '')));
                $baseLabel = $msg !== '' ? $msg : 'Family Memory';
                for ($c = 0; $c <= 5; $c++) {
                    $col = 'post_img' . $c;
                    $imgVal = trim((string)($r[$col] ?? ''));
                    if ($imgVal === '') {
                        continue;
                    }
                    $ext = strtolower(pathinfo($imgVal, PATHINFO_EXTENSION));
                    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'heic', 'heif'], true)) {
                        continue;
                    }
                    $url = str_starts_with($imgVal, '/') ? $imgVal : ('/resources/images/post/' . ltrim($imgVal, '/'));
                    $addPhoto($url, $baseLabel, 'post');
                }
            }
        } catch (Throwable) {
            // Post table query best-effort
        }

        // 3. Personal gallery uploads from images table
        try {
            $imgStmt = $pdo->prepare(
                "SELECT img, caption FROM images WHERE id = ? AND img IS NOT NULL AND img != '' AND deleted_at IS NULL ORDER BY created_at DESC LIMIT 40"
            );
            $imgStmt->execute([$this->userId]);
            $imgRows = $imgStmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            foreach ($imgRows as $ir) {
                $imgVal = trim((string)($ir['img'] ?? ''));
                if ($imgVal === '') {
                    continue;
                }
                $url = str_starts_with($imgVal, '/') ? $imgVal : ('/resources/images/post/' . ltrim($imgVal, '/'));
                $addPhoto($url, (string)($ir['caption'] ?? 'Gallery Photo'), 'gallery');
            }
        } catch (Throwable) {
            // Optional fallback if deleted_at differs
        }

        return $collected;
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
     * API: Same-origin authenticated video download & native Share Sheet blob proxy.
     * Eliminates CORS blocks on R2 URLs and forces Content-Disposition: attachment on mobile browsers.
     * Route: GET /api/heirloom/download-video
     */
    public function downloadVideo(): void
    {
        try {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }

            $rawUrl = trim((string)($_GET['url'] ?? ''));
            $jobId = trim((string)($_GET['job_id'] ?? ''));
            $inline = ((string)($_GET['inline'] ?? '') === '1');
            $rawFilename = trim((string)($_GET['filename'] ?? 'myfamilyplatform-living-video.mp4'));

            $pdo = Db::connect2();
            $videoUrl = $rawUrl;
            if ($videoUrl === '' && $jobId !== '') {
                $stmt = $pdo->prepare('SELECT video_url FROM family_living_motion_jobs WHERE job_id = ? AND fam_code = ? LIMIT 1');
                $stmt->execute([$jobId, $this->famCode]);
                $foundUrl = $stmt->fetchColumn();
                if (!is_string($foundUrl) || trim($foundUrl) === '') {
                    header('Content-Type: application/json; charset=utf-8');
                    http_response_code(404);
                    echo json_encode(['success' => false, 'error' => 'Living Motion video not found.']);
                    return;
                }
                $videoUrl = trim($foundUrl);
            }

            if ($videoUrl === '' || !LivingMotionVideoService::isAllowedVideoUrl($videoUrl) || !$this->verifyHeirloomVideoOwnership($pdo, $videoUrl)) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'Unauthorised video download request.']);
                return;
            }

            $base = basename($rawFilename);
            $safeFilename = preg_replace('/[^a-zA-Z0-9._\-]/', '-', $base) ?? 'myfamilyplatform-living-video.mp4';
            $safeFilename = ltrim($safeFilename, '.-');
            if ($safeFilename === '') {
                $safeFilename = 'myfamilyplatform-living-video.mp4';
            }
            $lowerName = strtolower($safeFilename);
            if (!str_ends_with($lowerName, '.mp4') && !str_ends_with($lowerName, '.webm')) {
                $safeFilename .= '.mp4';
                $lowerName .= '.mp4';
            }
            if (strlen($safeFilename) > 96) {
                $ext = str_ends_with($lowerName, '.webm') ? '.webm' : '.mp4';
                $safeFilename = substr($safeFilename, 0, 96 - strlen($ext)) . $ext;
            }

            $mime = str_ends_with(strtolower($safeFilename), '.webm') ? 'video/webm' : 'video/mp4';
            $disposition = $inline ? 'inline' : 'attachment';

            if (str_starts_with($videoUrl, '/')) {
                $appRoot = dirname(__DIR__, 3);
                $candidates = [];
                $allowedBases = [];
                if (str_starts_with($videoUrl, '/public/uploads/heirloom-videos/')) {
                    $candidates[] = $appRoot . $videoUrl;
                    $allowedBases[] = realpath($appRoot . '/public/uploads/heirloom-videos');
                } elseif (str_starts_with($videoUrl, '/public/uploads/living-avatars/')) {
                    $candidates[] = $appRoot . $videoUrl;
                    $allowedBases[] = realpath($appRoot . '/public/uploads/living-avatars');
                } elseif (str_starts_with($videoUrl, '/resources/videos/posts/')) {
                    $candidates[] = $appRoot . $videoUrl;
                    $candidates[] = $appRoot . '/public' . $videoUrl;
                    $allowedBases[] = realpath($appRoot . '/resources/videos/posts');
                    $allowedBases[] = realpath($appRoot . '/public/resources/videos/posts');
                }

                $resolvedPath = null;
                foreach ($candidates as $cand) {
                    $real = realpath($cand);
                    if ($real === false || !is_file($real)) {
                        continue;
                    }
                    foreach ($allowedBases as $baseDir) {
                        if ($baseDir !== false && str_starts_with($real, $baseDir . DIRECTORY_SEPARATOR)) {
                            $resolvedPath = $real;
                            break 2;
                        }
                    }
                }

                if ($resolvedPath === null) {
                    header('Content-Type: application/json; charset=utf-8');
                    http_response_code(404);
                    echo json_encode(['success' => false, 'error' => 'Generated video file could not be found on disk.']);
                    return;
                }

                $fsize = filesize($resolvedPath);
                if ($fsize === false || $fsize < 128) {
                    header('Content-Type: application/json; charset=utf-8');
                    http_response_code(404);
                    echo json_encode(['success' => false, 'error' => 'Generated video file is empty.']);
                    return;
                }

                header('Content-Type: ' . $mime);
                header('Content-Disposition: ' . $disposition . '; filename="' . $safeFilename . '"');
                header('Content-Length: ' . (string)$fsize);
                header('X-Content-Type-Options: nosniff');
                header('Cache-Control: private, max-age=3600');
                readfile($resolvedPath);
                return;
            }

            if (!function_exists('curl_init')) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(502);
                echo json_encode(['success' => false, 'error' => 'Video proxy transport is unavailable.']);
                return;
            }

            $ch = curl_init($videoUrl);
            if ($ch === false) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(502);
                echo json_encode(['success' => false, 'error' => 'Unable to initialise upstream video transfer.']);
                return;
            }
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT        => 30,
                CURLOPT_MAXFILESIZE    => 52428800,
            ]);
            $bytes = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode !== 200 || !is_string($bytes) || strlen($bytes) < 128) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(502);
                echo json_encode(['success' => false, 'error' => 'Unable to fetch remote Living Motion video.']);
                return;
            }

            $header16 = substr($bytes, 0, 16);
            if (!str_contains($header16, 'ftyp') && !str_starts_with($bytes, "\x1A\x45\xDF\xA3")) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(502);
                echo json_encode(['success' => false, 'error' => 'Upstream video failed container verification.']);
                return;
            }

            header('Content-Type: ' . $mime);
            header('Content-Disposition: ' . $disposition . '; filename="' . $safeFilename . '"');
            header('Content-Length: ' . (string)strlen($bytes));
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, max-age=3600');
            echo $bytes;
        } catch (Throwable $e) {
            error_log('[LivingHeirloomController::downloadVideo] ' . $e->getMessage());
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(500);
            }
            echo json_encode(['success' => false, 'error' => 'Unable to download Living Motion video right now.']);
        }
    }

    /**
     * API: Persist a generated Living Motion video as the caller's animated Profile Picture
     * across Profile Page and Family Post Feeds.
     * Route: POST /api/heirloom/set-profile-video
     */
    public function setProfileVideo(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $raw = file_get_contents('php://input');
            $json = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
            self::validateCsrf(is_array($json) ? $json : []);

            if (class_exists(Limiter::class)) {
                Limiter::limit($this->userId, 'heirloom_set_profile_video');
            }

            $rawVideoUrl = trim((string)($json['video_url'] ?? ''));
            $rawPosterUrl = trim((string)($json['poster_url'] ?? ''));
            $preset = LivingMotionVideoService::sanitisePreset((string)($json['motion_preset'] ?? 'warm_smile'));

            if ($rawVideoUrl === '' || !LivingMotionVideoService::isAllowedVideoUrl($rawVideoUrl)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'A valid generated Living Motion video is required.']);
                return;
            }

            $pdo = Db::connect2();
            if (!$this->verifyHeirloomVideoOwnership($pdo, $rawVideoUrl)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'Unauthorised Living Motion video reference.']);
                return;
            }

            $service = new LivingMotionVideoService();
            $service->ensureLivingAvatarSchema($pdo);

            $storedVideoUrl = $rawVideoUrl;
            if (str_starts_with($rawVideoUrl, '/public/uploads/heirloom-videos/')) {
                $rootDir = dirname(__DIR__, 3);
                $srcFile = realpath($rootDir . $rawVideoUrl);
                $expectedDir = realpath($rootDir . '/public/uploads/heirloom-videos');
                if ($srcFile === false || $expectedDir === false || !str_starts_with($srcFile, $expectedDir . DIRECTORY_SEPARATOR) || !is_file($srcFile)) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'Generated video file could not be located.']);
                    return;
                }
                $avatarDir = $rootDir . '/public/uploads/living-avatars';
                if (!is_dir($avatarDir) && !@mkdir($avatarDir, 0755, true) && !is_dir($avatarDir)) {
                    http_response_code(500);
                    echo json_encode(['success' => false, 'error' => 'Living profile video storage is unavailable right now.']);
                    return;
                }
                $ext = strtolower(pathinfo($srcFile, PATHINFO_EXTENSION)) === 'webm' ? 'webm' : 'mp4';
                $safeUser = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $this->userId) ?: 'member';
                $destName = 'avatar_' . substr($safeUser, 0, 24) . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
                if (!@copy($srcFile, $avatarDir . '/' . $destName)) {
                    http_response_code(500);
                    echo json_encode(['success' => false, 'error' => 'Unable to save living profile video.']);
                    return;
                }
                $storedVideoUrl = '/public/uploads/living-avatars/' . $destName;
            }

            $storedPosterUrl = null;
            if ($rawPosterUrl !== '' && LivingMotionVideoService::isAllowedImageUrl($rawPosterUrl)) {
                $storedPosterUrl = $rawPosterUrl;
            }

            $upsert = $pdo->prepare(
                'INSERT INTO member_living_avatars (user_id, fam_code, video_url, poster_url, motion_preset)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    fam_code = VALUES(fam_code),
                    video_url = VALUES(video_url),
                    poster_url = VALUES(poster_url),
                    motion_preset = VALUES(motion_preset)'
            );
            $upsert->execute([$this->userId, $this->famCode, $storedVideoUrl, $storedPosterUrl, $preset]);

            $_SESSION['living_avatar_url'] = $storedVideoUrl;
            if (class_exists(AuditLogger::class)) {
                AuditLogger::log('living_motion.profile_video_set', [
                    'user_id'       => $this->userId,
                    'fam_code'      => $this->famCode,
                    'motion_preset' => $preset,
                ]);
            }

            echo json_encode([
                'success'           => true,
                'living_avatar_url' => $storedVideoUrl,
                'poster_url'        => $storedPosterUrl,
            ]);
        } catch (Throwable $e) {
            error_log('[LivingHeirloomController::setProfileVideo] ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Unable to save Living Motion profile picture right now.']);
        }
    }

    /**
     * API: Remove the caller's Living Motion profile video and revert to their static portrait.
     * Route: POST /api/heirloom/clear-profile-video
     */
    public function clearProfileVideo(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $raw = file_get_contents('php://input');
            $json = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
            self::validateCsrf(is_array($json) ? $json : []);

            $pdo = Db::connect2();
            try {
                $del = $pdo->prepare('DELETE FROM member_living_avatars WHERE user_id = ?');
                $del->execute([$this->userId]);
            } catch (Throwable) {
                // Table may not exist yet if never configured
            }

            unset($_SESSION['living_avatar_url']);
            echo json_encode(['success' => true]);
        } catch (Throwable $e) {
            error_log('[LivingHeirloomController::clearProfileVideo] ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Unable to reset living profile picture right now.']);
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
            if (preg_match('#^/public/uploads/heirloom-videos/(lm_[a-f0-9]+)(?:_f\d+|_restored|_orig)?\.(?:jpg|jpeg|png|webp|mp4|webm)$#i', $canonicalPath, $m) !== 1) {
                return false;
            }
            $jobStmt = $pdo->prepare('SELECT 1 FROM family_living_motion_jobs WHERE job_id = ? AND fam_code = ? LIMIT 1');
            $jobStmt->execute([$m[1], $famCode]);
            if ($jobStmt->fetchColumn() !== false) {
                return true;
            }
            try {
                $archStmt = $pdo->prepare('SELECT 1 FROM family_living_heirlooms WHERE fam_code = ? AND image_url = ? LIMIT 1');
                $archStmt->execute([$famCode, $canonicalPath]);
                return $archStmt->fetchColumn() !== false;
            } catch (Throwable) {
                return false;
            }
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

        if (str_starts_with($clean, '/public/uploads/living-avatars/')) {
            try {
                $stmt = $pdo->prepare('SELECT 1 FROM member_living_avatars WHERE fam_code = ? AND video_url = ? LIMIT 1');
                $stmt->execute([$this->famCode, $clean]);
                return $stmt->fetchColumn() !== false;
            } catch (Throwable) {
                return false;
            }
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
