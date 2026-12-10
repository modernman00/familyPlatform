<?php

declare(strict_types=1);

namespace App\services;

use GdImage;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Src\Media\LivingMotion\LivingMotionMediaPrimitives;
use Throwable;

/**
 * Sovereign Heritage Photo Restoration & Archival Colourisation Service.
 *
 * Powers Track 2 ("Restore Old Photo -> Compare -> Save or Now Make It Move"):
 *  - Pre-decode decompression-bomb guard (<= 4096x4096 rejected in < 15ms)
 *  - HEIC/HEIF transcode + EXIF orientation auto-rotation (orientations 2..8)
 *  - Auto-frame uniform dark/light print border trimming & gentle specular de-glare
 *  - Scratch, crease, tear, dust & dark water-stain detection + multi-ring onion-peel inpainting
 *  - Gemini 2.5 Flash Image archival restoration with SSIM geometry lock & chroma transfer
 *  - Natural Colourisation ("Restore Natural Colour", default ON) vs Rec.709 Classic B&W
 *  - Daily per-user quota integration & 24h TTL cleanup-cron compatible storage
 */
final class HeritagePhotoRestoreService
{
    public const MAX_RAW_BYTES = 10 * 1024 * 1024; // 10 MB high-res phone snapshot limit
    public const MAX_WORKING_DIMENSION = 1024;
    public const STORAGE_SUBDIR = 'public/uploads/heirloom-videos';
    public const TMP_STAGE_SUBDIR = 'storage/tmp/heirloom-restore';
    public const MOTION_PRESET_KEY = 'heritage_restore';
    public const DEFAULT_FAL_RESTORE_MODEL = 'fal-ai/image-editing/photo-restoration';
    public const DEFAULT_REPLICATE_RESTORE_MODEL = 'flux-kontext-apps/restore-image';
    public const DEFAULT_DAILY_NEURAL_LIMIT_FREE = 3;
    public const DEFAULT_DAILY_NEURAL_LIMIT_PREMIUM = 15;
    public const DEFAULT_MONTHLY_GLOBAL_NEURAL_CAP = 500;
    private const STALE_PROCESSING_TIMEOUT_SEC = 120;
    private const NEURAL_RESTORE_PROVIDERS = [
        'neural_fal',
        'neural_fal_chroma_locked',
        'neural_replicate',
        'neural_replicate_chroma_locked',
        'neural_gemini',
        'neural_gemini_chroma_locked',
    ];

    /** @var string|false|null */
    private static string|false|null $resolvedPythonBin = null;

    /** @var string|false|null */
    private static string|false|null $resolvedImageMagickBin = null;

    /** @var string|false|null */
    private static string|false|null $resolvedFfmpegBin = null;

    private static ?string $resolvedPhpCliBin = null;

    private ?string $lastNeuralFallbackReason = null;

    private ?string $lastNeuralError = null;

    /**
     * Optional injectable HTTP transport for deterministic testing.
     *
     * @var (callable(string, array<int, string>, string, int): array{code: int, body: string})|null
     */
    private $httpTransport;

    private string $storageDir;

    /**
     * @param (callable(string, array<int, string>, string, int): array{code: int, body: string})|null $httpTransport
     */
    public function __construct(?callable $httpTransport = null, ?string $storageDir = null)
    {
        $this->httpTransport = $httpTransport;
        $this->storageDir = $storageDir ?? (dirname(__DIR__, 2) . '/' . self::STORAGE_SUBDIR);
    }

    /**
     * Resolve external UI engine identifier from persistence/result tier string.
     */
    public static function resolveEngineUsedFromTier(string $tier): string
    {
        return match ($tier) {
            'browser_onnx_opencv'                                => 'browser_onnx_opencv',
            'neural_fal', 'neural_fal_chroma_locked'             => 'fal_restore',
            'neural_replicate', 'neural_replicate_chroma_locked' => 'replicate_restore',
            'neural_gemini', 'neural_gemini_chroma_locked'       => 'gemini_restore',
            default                                              => 'inhouse_sovereign',
        };
    }

    /**
     * Enforce and report daily per-user neural restore quota plus global monthly neural cap
     * from family_living_motion_jobs. In-house Sovereign restores do not consume neural budget.
     *
     * @return array{
     *     allowed: bool,
     *     used: int,
     *     limit: ?int,
     *     remaining: ?int,
     *     reset_at_utc: string,
     *     monthly_global_used: int,
     *     monthly_global_limit: ?int,
     *     global_cap_reached: bool
     * }
     */
    public function checkDailyQuota(PDO $pdo, string $userId, bool $isAdmin = false, bool $isPremium = false): array
    {
        (new LivingMotionVideoService())->ensureSchema($pdo);

        $limit = null;
        if ($isAdmin) {
            $adminEnv = LivingMotionMediaPrimitives::readEnv('HERITAGE_NEURAL_DAILY_LIMIT_ADMIN');
            if ($adminEnv !== '' && is_numeric($adminEnv) && (int)$adminEnv > 0) {
                $limit = max(1, min(5000, (int)$adminEnv));
            }
        } elseif ($isPremium) {
            $premEnv = LivingMotionMediaPrimitives::readEnv('HERITAGE_NEURAL_DAILY_LIMIT_PREMIUM');
            $limit = ($premEnv !== '' && is_numeric($premEnv))
                ? max(1, min(1000, (int)$premEnv))
                : self::DEFAULT_DAILY_NEURAL_LIMIT_PREMIUM;
        } else {
            $freeEnv = LivingMotionMediaPrimitives::readEnv('HERITAGE_NEURAL_DAILY_LIMIT_FREE');
            $limit = ($freeEnv !== '' && is_numeric($freeEnv))
                ? max(1, min(500, (int)$freeEnv))
                : self::DEFAULT_DAILY_NEURAL_LIMIT_FREE;
        }

        $capEnv = LivingMotionMediaPrimitives::readEnv('HERITAGE_NEURAL_MONTHLY_GLOBAL_CAP');
        $monthlyGlobalLimit = self::DEFAULT_MONTHLY_GLOBAL_NEURAL_CAP;
        if ($capEnv !== '' && is_numeric($capEnv)) {
            $parsedCap = (int)$capEnv;
            $monthlyGlobalLimit = $parsedCap <= 0 ? null : min(100000, $parsedCap);
        }

        $placeholders = implode(', ', array_fill(0, count(self::NEURAL_RESTORE_PROVIDERS), '?'));
        $dayStart = gmdate('Y-m-d 00:00:00');
        $userSql = sprintf(
            "SELECT COUNT(*) FROM family_living_motion_jobs WHERE user_id = ? AND motion_preset = ? AND status IN ('completed', 'processing') AND created_at >= ? AND provider IN (%s)",
            $placeholders
        );
        $userStmt = $pdo->prepare($userSql);
        $userStmt->execute(array_merge([$userId, self::MOTION_PRESET_KEY, $dayStart], self::NEURAL_RESTORE_PROVIDERS));
        $used = max(0, (int)$userStmt->fetchColumn());

        $monthStart = gmdate('Y-m-01 00:00:00');
        $globalSql = sprintf(
            "SELECT COUNT(*) FROM family_living_motion_jobs WHERE motion_preset = ? AND status IN ('completed', 'processing') AND created_at >= ? AND provider IN (%s)",
            $placeholders
        );
        $globalStmt = $pdo->prepare($globalSql);
        $globalStmt->execute(array_merge([self::MOTION_PRESET_KEY, $monthStart], self::NEURAL_RESTORE_PROVIDERS));
        $monthlyGlobalUsed = max(0, (int)$globalStmt->fetchColumn());

        $globalCapReached = ($monthlyGlobalLimit !== null && $monthlyGlobalUsed >= $monthlyGlobalLimit);
        $userAllowed = ($limit === null || $used < $limit);
        $allowed = $userAllowed && !$globalCapReached;

        return [
            'allowed'              => $allowed,
            'used'                 => $used,
            'limit'                => $limit,
            'remaining'            => $limit === null ? null : max(0, $limit - $used),
            'reset_at_utc'         => gmdate('Y-m-d\T00:00:00\Z', time() + 86400),
            'monthly_global_used'  => $monthlyGlobalUsed,
            'monthly_global_limit' => $monthlyGlobalLimit,
            'global_cap_reached'   => $globalCapReached,
        ];
    }

    /**
     * Sanitise optional normalised face boxes ({x, y, w, h} in 0..1).
     * Accepts raw PHP arrays ({x,y,w,h}, {x,y,width,height}, or [x,y,w,h]) or JSON strings, up to 10 faces.
     *
     * @param mixed $rawBoxes
     * @return list<array{x: float, y: float, w: float, h: float}>
     */
    public static function sanitiseFaceBoxes(mixed $rawBoxes): array
    {
        if (is_string($rawBoxes)) {
            $trimmed = trim($rawBoxes);
            if ($trimmed === '') {
                return [];
            }
            $decoded = json_decode($trimmed, true);
            if (!is_array($decoded)) {
                return [];
            }
            $rawBoxes = $decoded;
        }
        if (!is_array($rawBoxes)) {
            return [];
        }

        $clean = [];
        foreach ($rawBoxes as $box) {
            if (!is_array($box)) {
                continue;
            }
            $rx = $box['x'] ?? ($box[0] ?? null);
            $ry = $box['y'] ?? ($box[1] ?? null);
            $rw = $box['w'] ?? ($box['width'] ?? ($box[2] ?? null));
            $rh = $box['h'] ?? ($box['height'] ?? ($box[3] ?? null));
            $x = is_numeric($rx) ? (float)$rx : null;
            $y = is_numeric($ry) ? (float)$ry : null;
            $w = is_numeric($rw) ? (float)$rw : null;
            $h = is_numeric($rh) ? (float)$rh : null;
            if ($x === null || $y === null || $w === null || $h === null) {
                continue;
            }
            if (!is_finite($x) || !is_finite($y) || !is_finite($w) || !is_finite($h)) {
                continue;
            }
            $x = max(0.0, min(0.96, $x));
            $y = max(0.0, min(0.96, $y));
            $w = max(0.04, min(1.0 - $x, $w));
            $h = max(0.04, min(1.0 - $y, $h));
            if ($w < 0.04 || $h < 0.04) {
                continue;
            }
            $clean[] = [
                'x' => round($x, 4),
                'y' => round($y, 4),
                'w' => round($w, 4),
                'h' => round($h, 4),
            ];
            if (count($clean) >= 10) {
                break;
            }
        }

        return $clean;
    }

    /**
     * Validate a restored heritage photo URL under /public/uploads/heirloom-videos/.
     */
    public static function isAllowedRestoredUrl(string $url): bool
    {
        $clean = trim($url);
        if ($clean === '' || strlen($clean) > 512 || str_contains($clean, "\0") || str_contains($clean, '..')) {
            return false;
        }
        return preg_match('#^/public/uploads/heirloom-videos/(lm_[a-f0-9]+)_restored\.(?:png|jpg|jpeg)$#i', $clean) === 1;
    }

    /**
     * Extract the job ID (lm_<hex>) from a validated restored photo URL.
     */
    public static function extractJobIdFromRestoredUrl(string $url): ?string
    {
        $clean = trim($url);
        if (preg_match('#^/public/uploads/heirloom-videos/(lm_[a-f0-9]+)_restored\.(?:png|jpg|jpeg)$#i', $clean, $m) === 1) {
            return strtolower($m[1]);
        }
        return null;
    }

    /**
     * End-to-end DB-tracked heritage restoration job (stores files under heirloom-videos/ for 24h TTL cleanup).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function restorePhoto(PDO $pdo, string $userId, string $famCode, array $payload): array
    {
        (new LivingMotionVideoService())->ensureSchema($pdo);

        $imageSource = trim((string)($payload['image_source'] ?? ''));
        if ($imageSource === '') {
            throw new InvalidArgumentException('Please choose or upload a family photograph to restore.');
        }

        if (
            trim((string)($payload['client_engine'] ?? '')) === 'browser_onnx_opencv'
            && trim((string)($payload['client_restored_image'] ?? '')) !== ''
        ) {
            return $this->persistBrowserRestoredPhoto($pdo, $userId, $famCode, $payload);
        }

        $colourise = array_key_exists('colourise', $payload)
            ? filter_var($payload['colourise'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true
            : true;
        $autoFrame = array_key_exists('auto_frame', $payload)
            ? filter_var($payload['auto_frame'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true
            : true;
        $rawFaces = !empty($payload['detected_faces_json'])
            ? $payload['detected_faces_json']
            : ($payload['face_boxes'] ?? []);
        $faceBoxes = self::sanitiseFaceBoxes($rawFaces);
        $forceLocal = (bool)($payload['force_local'] ?? false);
        $quotaFallback = (bool)($payload['quota_fallback'] ?? false);
        $forcePhpGd = (bool)($payload['force_php_gd'] ?? false);

        $rawBytes = self::downscaleOversizedCameraPhotoIfSafe($this->resolveSafeImageBytes($imageSource));

        // Pre-decode decompression-bomb check BEFORE creating any DB record or GD bitmap (< 15ms)
        $this->assertPreDecodeSafety($rawBytes);

        $jobId = 'lm_' . bin2hex(random_bytes(8));
        $cacheKey = hash('sha256', 'restore_v4|' . hash('sha256', $rawBytes) . '|' . ($colourise ? '1' : '0') . '|' . ($autoFrame ? '1' : '0'));

        $ins = $pdo->prepare(
            'INSERT INTO family_living_motion_jobs
             (job_id, user_id, fam_code, cache_key, provider, motion_preset, status, progress_percent, progress_label, video_url, poster_url, audio_url, keyframes_json, meta_json)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([
            $jobId,
            $userId,
            $famCode,
            $cacheKey,
            'heritage_restore',
            self::MOTION_PRESET_KEY,
            'processing',
            15,
            'Analysing archival photo and checking orientation…',
            null,
            null,
            null,
            null,
            json_encode(['colourise' => $colourise, 'auto_frame' => $autoFrame], JSON_UNESCAPED_SLASHES),
        ]);

        try {
            $progressFn = function (int $percent, string $label) use ($pdo, $jobId): void {
                $this->updateJobProgress($pdo, $jobId, $percent, $label);
            };

            $restored = $this->restoreBytes($rawBytes, [
                'colourise'    => $colourise,
                'auto_frame'   => $autoFrame,
                'face_boxes'   => $faceBoxes,
                'force_local'  => $forceLocal,
                'force_php_gd' => $forcePhpGd,
                'on_progress'  => $progressFn,
            ]);

            $this->ensureStorageDirectory();

            $origFilename = $jobId . '_orig.jpg';
            $restoredFilename = $jobId . '_restored.png';
            $origPath = $this->storageDir . '/' . $origFilename;
            $restoredPath = $this->storageDir . '/' . $restoredFilename;

            if (@file_put_contents($origPath, $restored['original_jpeg']) === false) {
                throw new RuntimeException('Unable to persist normalised original snapshot.');
            }
            if (@file_put_contents($restoredPath, $restored['restored_png']) === false) {
                @unlink($origPath);
                throw new RuntimeException('Unable to persist restored heritage PNG.');
            }

            $originalUrl = '/' . trim(self::STORAGE_SUBDIR, '/') . '/' . $origFilename;
            $restoredUrl = '/' . trim(self::STORAGE_SUBDIR, '/') . '/' . $restoredFilename;

            $engineUsed = self::resolveEngineUsedFromTier((string)$restored['tier']);

            $meta = [
                'original_url'           => $originalUrl,
                'restored_url'           => $restoredUrl,
                'colourise'              => $restored['colourise'],
                'auto_frame'             => $restored['auto_frame'],
                'width'                  => $restored['width'],
                'height'                 => $restored['height'],
                'face_count'             => $restored['face_count'],
                'face_boxes'             => $restored['face_boxes'],
                'recommended_preset'     => $restored['recommended_preset'],
                'tier'                   => $restored['tier'],
                'engine_used'            => $engineUsed,
                'quota_fallback'         => $quotaFallback,
                'neural_fallback_reason' => $this->lastNeuralFallbackReason,
                'neural_error'           => $this->lastNeuralError,
                'restoration_metrics'    => $restored['restoration_metrics'],
            ];

            $upd = $pdo->prepare(
                'UPDATE family_living_motion_jobs
                 SET provider = ?, status = ?, progress_percent = ?, progress_label = ?, poster_url = ?, meta_json = ?, error_message = NULL
                 WHERE job_id = ? AND fam_code = ?'
            );
            $upd->execute([
                $restored['tier'],
                'completed',
                100,
                'Heritage restoration complete',
                $restoredUrl,
                json_encode($meta, JSON_UNESCAPED_SLASHES),
                $jobId,
                $famCode,
            ]);

            return [
                'success'                => true,
                'job_id'                 => $jobId,
                'status'                 => 'completed',
                'progress_percent'       => 100,
                'progress_label'         => 'Heritage restoration complete',
                'original_url'           => $originalUrl,
                'restored_url'           => $restoredUrl,
                'colourise'              => $restored['colourise'],
                'auto_frame'             => $restored['auto_frame'],
                'width'                  => $restored['width'],
                'height'                 => $restored['height'],
                'face_count'             => $restored['face_count'],
                'face_boxes'             => $restored['face_boxes'],
                'recommended_preset'     => $restored['recommended_preset'],
                'tier'                   => $restored['tier'],
                'engine_used'            => $engineUsed,
                'quota_fallback'         => $quotaFallback,
                'neural_fallback_reason' => $this->lastNeuralFallbackReason,
                'neural_error'           => $this->lastNeuralError,
                'restoration_metrics'    => $restored['restoration_metrics'],
            ];
        } catch (Throwable $e) {
            try {
                $fail = $pdo->prepare(
                    'UPDATE family_living_motion_jobs SET status = ?, progress_label = ?, error_message = ? WHERE job_id = ?'
                );
                $fail->execute(['failed', 'Restoration could not be completed', mb_substr($e->getMessage(), 0, 400), $jobId]);
            } catch (Throwable) {
                // Best-effort status update
            }
            throw $e;
        }
    }

    /**
     * Validate, re-encode, and persist a client-side OpenCV.js + ONNX restored portrait ($0.00 cost).
     * Never trusts raw browser binary chunks without passing decompression-bomb guard & GD re-encoding.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function persistBrowserRestoredPhoto(PDO $pdo, string $userId, string $famCode, array $payload): array
    {
        $clientRestoredRaw = trim((string)($payload['client_restored_image'] ?? ''));
        if (!str_starts_with($clientRestoredRaw, 'data:image/')) {
            throw new InvalidArgumentException('Invalid client restored photograph payload.');
        }

        $colourise = array_key_exists('colourise', $payload)
            ? filter_var($payload['colourise'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true
            : true;
        $autoFrame = array_key_exists('auto_frame', $payload)
            ? filter_var($payload['auto_frame'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true
            : true;

        $restRawBytes = self::downscaleOversizedCameraPhotoIfSafe($this->resolveSafeImageBytes($clientRestoredRaw));
        $this->assertPreDecodeSafety($restRawBytes);

        $restImg = @imagecreatefromstring($restRawBytes);
        if (!$restImg instanceof GdImage) {
            throw new InvalidArgumentException('Unsupported or corrupted client restored photograph.');
        }

        $restImg = $this->resizeToMaxDimension($restImg, self::MAX_WORKING_DIMENSION);
        if (!$colourise) {
            imagefilter($restImg, IMG_FILTER_GRAYSCALE);
        }
        $w = max(1, imagesx($restImg));
        $h = max(1, imagesy($restImg));
        $restoredPng = $this->encodeGdToPng($restImg);
        imagedestroy($restImg);

        $clientOrigRaw = trim((string)($payload['client_original_image'] ?? ''));
        $origSource = str_starts_with($clientOrigRaw, 'data:image/')
            ? $clientOrigRaw
            : trim((string)($payload['image_source'] ?? ''));
        $origRawBytes = self::downscaleOversizedCameraPhotoIfSafe($this->resolveSafeImageBytes($origSource));
        $this->assertPreDecodeSafety($origRawBytes);

        $origImg = @imagecreatefromstring($origRawBytes);
        if (!$origImg instanceof GdImage) {
            throw new InvalidArgumentException('Unsupported original photograph payload.');
        }
        if (imagesx($origImg) !== $w || imagesy($origImg) !== $h) {
            $resizedOrig = imagecreatetruecolor($w, $h);
            if ($resizedOrig instanceof GdImage) {
                imagecopyresampled($resizedOrig, $origImg, 0, 0, 0, 0, $w, $h, imagesx($origImg), imagesy($origImg));
                imagedestroy($origImg);
                $origImg = $resizedOrig;
            }
        }
        $originalJpeg = $this->encodeGdToJpeg($origImg, 92);
        imagedestroy($origImg);

        $rawFaces = !empty($payload['detected_faces_json'])
            ? $payload['detected_faces_json']
            : ($payload['face_boxes'] ?? []);
        $faceBoxes = self::sanitiseFaceBoxes($rawFaces);
        if (count($faceBoxes) <= 1) {
            $detBoxes = self::detectUpperBodyGroupFaceBoxes($originalJpeg);
            if (count($detBoxes) >= 2) {
                $faceBoxes = $detBoxes;
            }
        }
        $faceCount = max(1, count($faceBoxes));
        $recommendedPreset = $faceCount >= 2 ? 'group_warm_smiles' : 'vintage_portrait';

        $clientMetricsRaw = is_array($payload['client_metrics'] ?? null) ? $payload['client_metrics'] : [];
        $restorationMetrics = [
            'scratches_repaired' => max(0, (int)($clientMetricsRaw['scratches_repaired'] ?? 0)),
            'stains_repaired'    => max(0, (int)($clientMetricsRaw['stains_repaired'] ?? 0)),
            'border_trimmed'     => !empty($clientMetricsRaw['border_trimmed']),
            'onnx_face_restored' => max(0, (int)($clientMetricsRaw['onnx_face_restored'] ?? 0)),
            'onnx_colourised'    => !empty($clientMetricsRaw['onnx_colourised']),
            'exif_rotated'       => false,
        ];

        $this->ensureStorageDirectory();
        $jobId = 'lm_' . bin2hex(random_bytes(8));
        $origFilename = $jobId . '_orig.jpg';
        $restoredFilename = $jobId . '_restored.png';
        $origPath = $this->storageDir . '/' . $origFilename;
        $restoredPath = $this->storageDir . '/' . $restoredFilename;

        if (@file_put_contents($origPath, $originalJpeg) === false) {
            throw new RuntimeException('Unable to persist normalised original snapshot.');
        }
        if (@file_put_contents($restoredPath, $restoredPng) === false) {
            @unlink($origPath);
            throw new RuntimeException('Unable to persist client restored heritage PNG.');
        }

        $originalUrl = '/' . trim(self::STORAGE_SUBDIR, '/') . '/' . $origFilename;
        $restoredUrl = '/' . trim(self::STORAGE_SUBDIR, '/') . '/' . $restoredFilename;
        $cacheKey = hash('sha256', 'restore_v4_browser|' . hash('sha256', $restoredPng) . '|' . ($colourise ? '1' : '0'));

        $meta = [
            'original_url'           => $originalUrl,
            'restored_url'           => $restoredUrl,
            'colourise'              => $colourise,
            'auto_frame'             => $autoFrame,
            'width'                  => $w,
            'height'                 => $h,
            'face_count'             => $faceCount,
            'face_boxes'             => $faceBoxes,
            'recommended_preset'     => $recommendedPreset,
            'tier'                   => 'browser_onnx_opencv',
            'engine_used'            => 'browser_onnx_opencv',
            'quota_fallback'         => false,
            'neural_fallback_reason' => null,
            'neural_error'           => null,
            'restoration_metrics'    => $restorationMetrics,
        ];

        $ins = $pdo->prepare(
            'INSERT INTO family_living_motion_jobs
             (job_id, user_id, fam_code, cache_key, provider, motion_preset, status, progress_percent, progress_label, video_url, poster_url, audio_url, keyframes_json, meta_json)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([
            $jobId,
            $userId,
            $famCode,
            $cacheKey,
            'browser_onnx_opencv',
            self::MOTION_PRESET_KEY,
            'completed',
            100,
            'Heritage restoration complete',
            null,
            $restoredUrl,
            null,
            null,
            json_encode($meta, JSON_UNESCAPED_SLASHES) ?: '{}',
        ]);

        return array_merge([
            'success'          => true,
            'job_id'           => $jobId,
            'status'           => 'completed',
            'progress_percent' => 100,
            'progress_label'   => 'Heritage restoration complete',
        ], $meta);
    }

    /**
     * Poll a restoration job status strictly scoped to caller's family (anti-IDOR).
     *
     * @return array<string, mixed>|null
     */
    public function getRestoreJobStatus(PDO $pdo, string $famCode, string $jobId): ?array
    {
        $cleanJobId = trim($jobId);
        if ($cleanJobId === '' || preg_match('/^lm_[a-f0-9]+$/i', $cleanJobId) !== 1) {
            return null;
        }

        $stmt = $pdo->prepare(
            'SELECT job_id, status, progress_percent, progress_label, poster_url, provider, meta_json, error_message, created_at, updated_at
             FROM family_living_motion_jobs
             WHERE job_id = ? AND fam_code = ? AND motion_preset = ?
             LIMIT 1'
        );
        $stmt->execute([$cleanJobId, $famCode, self::MOTION_PRESET_KEY]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        if (($row['status'] ?? '') === 'processing') {
            $tsRaw = is_string($row['updated_at'] ?? null) && $row['updated_at'] !== ''
                ? $row['updated_at']
                : (is_string($row['created_at'] ?? null) ? $row['created_at'] : '');
            $lastTs = $tsRaw !== '' ? strtotime($tsRaw) : false;
            if ($lastTs !== false && (time() - $lastTs) > self::STALE_PROCESSING_TIMEOUT_SEC) {
                $timeoutMsg = 'Photo restoration timed out on the server. Please try again.';
                try {
                    $failStmt = $pdo->prepare(
                        'UPDATE family_living_motion_jobs SET status = ?, progress_label = ?, error_message = ? WHERE job_id = ? AND fam_code = ? AND status = ?'
                    );
                    $failStmt->execute(['failed', 'Restoration timed out', $timeoutMsg, $cleanJobId, $famCode, 'processing']);
                } catch (Throwable) {
                    // Best-effort status cleanup
                }
                $row['status'] = 'failed';
                $row['error_message'] = $timeoutMsg;
            }
        }

        $meta = [];
        if (is_string($row['meta_json'] ?? null) && $row['meta_json'] !== '') {
            $decoded = json_decode($row['meta_json'], true);
            if (is_array($decoded)) {
                $meta = $decoded;
            }
        }

        return [
            'success'             => ($row['status'] ?? '') !== 'failed',
            'job_id'              => (string)$row['job_id'],
            'status'              => (string)($row['status'] ?? 'processing'),
            'progress_percent'    => (int)($row['progress_percent'] ?? 0),
            'progress_label'      => (string)($row['progress_label'] ?? ''),
            'original_url'        => (string)($meta['original_url'] ?? ''),
            'restored_url'        => (string)($meta['restored_url'] ?? ($row['poster_url'] ?? '')),
            'colourise'           => (bool)($meta['colourise'] ?? true),
            'auto_frame'          => (bool)($meta['auto_frame'] ?? true),
            'width'               => (int)($meta['width'] ?? 0),
            'height'              => (int)($meta['height'] ?? 0),
            'face_count'          => (int)($meta['face_count'] ?? 1),
            'face_boxes'          => is_array($meta['face_boxes'] ?? null) ? $meta['face_boxes'] : [],
            'recommended_preset'     => (string)($meta['recommended_preset'] ?? 'vintage_portrait'),
            'tier'                   => (string)($meta['tier'] ?? ($row['provider'] ?? 'sovereign_gd')),
            'engine_used'            => (string)($meta['engine_used'] ?? self::resolveEngineUsedFromTier((string)($meta['tier'] ?? ''))),
            'quota_fallback'         => !empty($meta['quota_fallback']),
            'neural_fallback_reason' => isset($meta['neural_fallback_reason']) && is_string($meta['neural_fallback_reason'])
                ? $meta['neural_fallback_reason']
                : null,
            'neural_error'           => isset($meta['neural_error']) && is_string($meta['neural_error'])
                ? $meta['neural_error']
                : null,
            'restoration_metrics'    => is_array($meta['restoration_metrics'] ?? null) ? $meta['restoration_metrics'] : [],
            'error'               => isset($row['error_message']) && is_string($row['error_message']) && $row['error_message'] !== ''
                ? $row['error_message']
                : null,
        ];
    }

    /**
     * Dispatch a web photo restoration job asynchronously via detached CLI worker
     * so PHP-FPM / Nginx gateways never hit HTTP 504 on large images or slow Gemini calls.
     * Falls back cleanly to synchronous restorePhoto() when worker dispatch is unavailable.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function startRestoreAsync(PDO $pdo, string $userId, string $famCode, array $payload): array
    {
        (new LivingMotionVideoService())->ensureSchema($pdo);

        $imageSource = trim((string)($payload['image_source'] ?? ''));
        if ($imageSource === '') {
            throw new InvalidArgumentException('Please choose or upload a family photograph to restore.');
        }

        if (
            trim((string)($payload['client_engine'] ?? '')) === 'browser_onnx_opencv'
            && trim((string)($payload['client_restored_image'] ?? '')) !== ''
        ) {
            return $this->persistBrowserRestoredPhoto($pdo, $userId, $famCode, $payload);
        }

        $colourise = array_key_exists('colourise', $payload)
            ? filter_var($payload['colourise'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true
            : true;
        $autoFrame = array_key_exists('auto_frame', $payload)
            ? filter_var($payload['auto_frame'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true
            : true;
        $rawFaces = !empty($payload['detected_faces_json'])
            ? $payload['detected_faces_json']
            : ($payload['face_boxes'] ?? []);
        $faceBoxes = self::sanitiseFaceBoxes($rawFaces);
        $forceLocal = (bool)($payload['force_local'] ?? false);
        $quotaFallback = (bool)($payload['quota_fallback'] ?? false);
        $forcePhpGd = (bool)($payload['force_php_gd'] ?? false);

        $rawBytes = self::downscaleOversizedCameraPhotoIfSafe($this->resolveSafeImageBytes($imageSource));
        $this->assertPreDecodeSafety($rawBytes);

        $workerMode = strtolower(LivingMotionMediaPrimitives::readEnv('LIVING_MOTION_WORKER_MODE'));
        $isTestingEnv = strtolower(LivingMotionMediaPrimitives::readEnv('APP_ENV')) === 'testing';
        $allowWorkerSpawn = !empty($payload['allow_worker_spawn']);
        $workerScript = realpath(dirname(__DIR__, 2) . '/scripts/living_motion_worker.php');

        if (
            !function_exists('exec')
            || $workerMode === 'sync'
            || ($isTestingEnv && !$allowWorkerSpawn)
            || $workerScript === false
            || !is_file($workerScript)
        ) {
            return $this->restorePhoto($pdo, $userId, $famCode, $payload);
        }

        $stageDir = dirname(__DIR__, 2) . '/' . self::TMP_STAGE_SUBDIR;
        if (!is_dir($stageDir) && !@mkdir($stageDir, 0750, true) && !is_dir($stageDir)) {
            return $this->restorePhoto($pdo, $userId, $famCode, $payload);
        }
        $this->pruneStaleStageFiles($stageDir, 3600);

        $jobId = 'lm_' . bin2hex(random_bytes(8));
        $srcFileName = $jobId . '.src';
        $srcPath = $stageDir . '/' . $srcFileName;
        if (@file_put_contents($srcPath, $rawBytes) === false) {
            return $this->restorePhoto($pdo, $userId, $famCode, $payload);
        }
        @chmod($srcPath, 0600);

        $cacheKey = hash('sha256', 'restore_v4|' . hash('sha256', $rawBytes) . '|' . ($colourise ? '1' : '0') . '|' . ($autoFrame ? '1' : '0'));
        $jobMeta = [
            'colourise'      => $colourise,
            'auto_frame'     => $autoFrame,
            'face_boxes'     => $faceBoxes,
            'force_local'    => $forceLocal,
            'quota_fallback' => $quotaFallback,
            'force_php_gd'   => $forcePhpGd,
            'src_file'       => $srcFileName,
        ];

        try {
            $ins = $pdo->prepare(
                'INSERT INTO family_living_motion_jobs
                 (job_id, user_id, fam_code, cache_key, provider, motion_preset, status, progress_percent, progress_label, video_url, poster_url, audio_url, keyframes_json, meta_json)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $ins->execute([
                $jobId,
                $userId,
                $famCode,
                $cacheKey,
                'heritage_restore_queued',
                self::MOTION_PRESET_KEY,
                'processing',
                12,
                'Queued for archival restoration…',
                null,
                null,
                null,
                null,
                json_encode($jobMeta, JSON_UNESCAPED_SLASHES),
            ]);
        } catch (Throwable $e) {
            @unlink($srcPath);
            throw $e;
        }

        $phpCli = self::resolvePhpCliBinary();
        $cmd = sprintf(
            '%s %s --restore-job=%s > /dev/null 2>&1 &',
            escapeshellarg($phpCli),
            escapeshellarg($workerScript),
            escapeshellarg($jobId)
        );
        @exec($cmd);

        return [
            'success'          => true,
            'job_id'           => $jobId,
            'status'           => 'processing',
            'progress_percent' => 12,
            'progress_label'   => 'Analysing archival photo and checking orientation…',
            'colourise'        => $colourise,
            'auto_frame'       => $autoFrame,
            'quota_fallback'   => $quotaFallback,
        ];
    }

    /**
     * Claim and process a queued heritage photo restoration job inside the detached CLI worker.
     */
    public function processQueuedRestoreJob(PDO $pdo, string $jobId): bool
    {
        $cleanJobId = trim($jobId);
        if (preg_match('/^lm_[a-f0-9]+$/i', $cleanJobId) !== 1) {
            return false;
        }

        (new LivingMotionVideoService())->ensureSchema($pdo);

        $claim = $pdo->prepare(
            'UPDATE family_living_motion_jobs
             SET provider = ?, progress_percent = ?, progress_label = ?
             WHERE job_id = ? AND motion_preset = ? AND status = ? AND provider = ?'
        );
        $claim->execute([
            'heritage_restore',
            18,
            'Analysing archival photo and checking orientation…',
            $cleanJobId,
            self::MOTION_PRESET_KEY,
            'processing',
            'heritage_restore_queued',
        ]);
        if ($claim->rowCount() !== 1) {
            return false;
        }

        $sel = $pdo->prepare(
            'SELECT fam_code, meta_json FROM family_living_motion_jobs WHERE job_id = ? AND motion_preset = ? LIMIT 1'
        );
        $sel->execute([$cleanJobId, self::MOTION_PRESET_KEY]);
        $row = $sel->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return false;
        }

        $famCode = (string)($row['fam_code'] ?? '');
        $meta = [];
        if (is_string($row['meta_json'] ?? null) && $row['meta_json'] !== '') {
            $decoded = json_decode($row['meta_json'], true);
            if (is_array($decoded)) {
                $meta = $decoded;
            }
        }

        $stageDirReal = realpath(dirname(__DIR__, 2) . '/' . self::TMP_STAGE_SUBDIR);
        $srcFile = basename((string)($meta['src_file'] ?? ($cleanJobId . '.src')));
        $realSrc = ($stageDirReal !== false && $srcFile !== '')
            ? realpath($stageDirReal . '/' . $srcFile)
            : false;

        try {
            if (
                $stageDirReal === false
                || $realSrc === false
                || !str_starts_with($realSrc, $stageDirReal . DIRECTORY_SEPARATOR)
                || !is_file($realSrc)
            ) {
                throw new RuntimeException('Queued photograph payload could not be located.');
            }

            $rawBytes = @file_get_contents($realSrc);
            if (!is_string($rawBytes) || $rawBytes === '') {
                throw new RuntimeException('Queued photograph payload was empty.');
            }

            $progressFn = function (int $percent, string $label) use ($pdo, $cleanJobId): void {
                $this->updateJobProgress($pdo, $cleanJobId, $percent, $label);
            };

            $restored = $this->restoreBytes($rawBytes, [
                'colourise'    => array_key_exists('colourise', $meta) ? (bool)$meta['colourise'] : true,
                'auto_frame'   => array_key_exists('auto_frame', $meta) ? (bool)$meta['auto_frame'] : true,
                'face_boxes'   => self::sanitiseFaceBoxes($meta['face_boxes'] ?? []),
                'force_local'  => (bool)($meta['force_local'] ?? false),
                'force_php_gd' => (bool)($meta['force_php_gd'] ?? false),
                'on_progress'  => $progressFn,
            ]);

            $this->ensureStorageDirectory();

            $origFilename = $cleanJobId . '_orig.jpg';
            $restoredFilename = $cleanJobId . '_restored.png';
            $origPath = $this->storageDir . '/' . $origFilename;
            $restoredPath = $this->storageDir . '/' . $restoredFilename;

            if (@file_put_contents($origPath, $restored['original_jpeg']) === false) {
                throw new RuntimeException('Unable to persist normalised original snapshot.');
            }
            if (@file_put_contents($restoredPath, $restored['restored_png']) === false) {
                @unlink($origPath);
                throw new RuntimeException('Unable to persist restored heritage PNG.');
            }

            $originalUrl = '/' . trim(self::STORAGE_SUBDIR, '/') . '/' . $origFilename;
            $restoredUrl = '/' . trim(self::STORAGE_SUBDIR, '/') . '/' . $restoredFilename;

            $engineUsed = self::resolveEngineUsedFromTier((string)$restored['tier']);

            $finalMeta = [
                'original_url'           => $originalUrl,
                'restored_url'           => $restoredUrl,
                'colourise'              => $restored['colourise'],
                'auto_frame'             => $restored['auto_frame'],
                'width'                  => $restored['width'],
                'height'                 => $restored['height'],
                'face_count'             => $restored['face_count'],
                'face_boxes'             => $restored['face_boxes'],
                'recommended_preset'     => $restored['recommended_preset'],
                'tier'                   => $restored['tier'],
                'engine_used'            => $engineUsed,
                'quota_fallback'         => !empty($meta['quota_fallback']),
                'neural_fallback_reason' => $this->lastNeuralFallbackReason,
                'neural_error'           => $this->lastNeuralError,
                'restoration_metrics'    => $restored['restoration_metrics'],
            ];

            $upd = $pdo->prepare(
                'UPDATE family_living_motion_jobs
                 SET provider = ?, status = ?, progress_percent = ?, progress_label = ?, poster_url = ?, meta_json = ?, error_message = NULL
                 WHERE job_id = ? AND fam_code = ?'
            );
            $upd->execute([
                $restored['tier'],
                'completed',
                100,
                'Heritage restoration complete',
                $restoredUrl,
                json_encode($finalMeta, JSON_UNESCAPED_SLASHES),
                $cleanJobId,
                $famCode,
            ]);

            return true;
        } catch (Throwable $e) {
            error_log('[HeritagePhotoRestoreService::processQueuedRestoreJob] ' . $e->getMessage());
            try {
                $fail = $pdo->prepare(
                    'UPDATE family_living_motion_jobs SET status = ?, progress_label = ?, error_message = ? WHERE job_id = ?'
                );
                $fail->execute(['failed', 'Restoration could not be completed', mb_substr($e->getMessage(), 0, 400), $cleanJobId]);
            } catch (Throwable) {
                // Best-effort failure update
            }
            return false;
        } finally {
            if (is_string($realSrc) && is_file($realSrc)) {
                @unlink($realSrc);
            }
        }
    }

    /**
     * Core pure byte-in / byte-out archival photo restoration & colourisation pipeline.
     *
     * @param array<string, mixed> $options
     * @return array{
     *     original_jpeg: string,
     *     restored_png: string,
     *     width: int,
     *     height: int,
     *     colourise: bool,
     *     auto_frame: bool,
     *     face_count: int,
     *     face_boxes: list<array{x: float, y: float, w: float, h: float}>,
     *     recommended_preset: string,
     *     tier: string,
     *     restoration_metrics: array{
     *         scratches_repaired: int,
     *         stains_repaired: int,
     *         border_trimmed: bool,
     *         exif_rotated: bool
     *     }
     * }
     */
    public function restoreBytes(string $rawBytes, array $options = []): array
    {
        $this->lastNeuralFallbackReason = null;
        $this->lastNeuralError = null;
        $inhouseOnly = in_array(strtolower(trim(LivingMotionMediaPrimitives::readEnv('HERITAGE_INHOUSE_ONLY'))), ['1', 'true', 'yes'], true);
        $colourise = array_key_exists('colourise', $options) ? (bool)$options['colourise'] : true;
        $autoFrame = array_key_exists('auto_frame', $options) ? (bool)$options['auto_frame'] : true;
        $rawFaces = !empty($options['detected_faces_json'])
            ? $options['detected_faces_json']
            : ($options['face_boxes'] ?? []);
        $providedFaceBoxes = self::sanitiseFaceBoxes($rawFaces);
        $forceLocal = (bool)($options['force_local'] ?? false) || $inhouseOnly;
        $forcePhpGd = (bool)($options['force_php_gd'] ?? false);
        $onProgress = is_callable($options['on_progress'] ?? null) ? $options['on_progress'] : null;

        // 1. Pre-decode bomb guard & HEIC transcode
        $rawBytes = self::downscaleOversizedCameraPhotoIfSafe($rawBytes);
        $this->assertPreDecodeSafety($rawBytes);
        if (LivingMotionMediaPrimitives::isHeifBytes($rawBytes)) {
            $rawBytes = LivingMotionMediaPrimitives::transcodeHeicToJpegIfNeeded($rawBytes);
            $rawBytes = self::downscaleOversizedCameraPhotoIfSafe($rawBytes);
            $this->assertPreDecodeSafety($rawBytes);
        }

        // Fast-path Hybrid Python + NumPy / OpenCV accelerator (falls back seamlessly to PHP GD below)
        if (!$forcePhpGd) {
            $pyRes = $this->restoreBytesWithPython($rawBytes, $colourise, $autoFrame, $providedFaceBoxes, $forceLocal, $onProgress);
            if ($pyRes !== null) {
                return $pyRes;
            }
        }

        // 2. Decode + EXIF orientation auto-rotation
        $exifOrientation = $this->readExifOrientation($rawBytes);
        $img = @imagecreatefromstring($rawBytes);
        if (!$img instanceof GdImage) {
            throw new InvalidArgumentException('Unsupported or corrupted photograph format.');
        }

        $exifRotated = false;
        if ($exifOrientation > 1) {
            $oriented = $this->applyExifOrientation($img, $exifOrientation);
            if ($oriented !== $img) {
                imagedestroy($img);
                $img = $oriented;
                $exifRotated = true;
            } elseif (in_array($exifOrientation, [2, 4], true)) {
                $exifRotated = true;
            }
        }

        // Cap working dimensions for Namecheap RAM/CPU safety while keeping native size <= 1024px
        $img = $this->resizeToMaxDimension($img, self::MAX_WORKING_DIMENSION);

        if ($onProgress !== null) {
            $onProgress(32, 'Framing photograph and balancing glare…');
        }

        // 3. Auto-frame uniform dark/light physical print borders & skewed physical picture frames
        $borderTrimmed = false;
        $usedImageMagickPreclean = false;
        $faceBoxes = $providedFaceBoxes;
        if ($autoFrame) {
            $trim = $this->detectUniformOuterBorder($img);
            if ($trim['trimmed']) {
                $cropped = $this->cropGdImage($img, $trim['left'], $trim['top'], $trim['width'], $trim['height']);
                if ($cropped instanceof GdImage) {
                    $oldW = max(1, imagesx($img));
                    $oldH = max(1, imagesy($img));
                    $faceBoxes = $this->remapFaceBoxesAfterCrop(
                        $faceBoxes,
                        $oldW,
                        $oldH,
                        $trim['left'],
                        $trim['top'],
                        $trim['width'],
                        $trim['height']
                    );
                    imagedestroy($img);
                    $img = $cropped;
                    $borderTrimmed = true;
                }
            } else {
                $frameTrim = $this->detectPictureFrameBorder($img);
                if ($frameTrim['trimmed']) {
                    $cropped = $this->cropGdImage($img, $frameTrim['left'], $frameTrim['top'], $frameTrim['width'], $frameTrim['height']);
                    if ($cropped instanceof GdImage) {
                        $oldW = max(1, imagesx($img));
                        $oldH = max(1, imagesy($img));
                        $faceBoxes = $this->remapFaceBoxesAfterCrop(
                            $faceBoxes,
                            $oldW,
                            $oldH,
                            $frameTrim['left'],
                            $frameTrim['top'],
                            $frameTrim['width'],
                            $frameTrim['height']
                        );
                        imagedestroy($img);
                        $img = $cropped;
                        $borderTrimmed = true;
                    }
                } elseif (!$forcePhpGd) {
                    $preJpg = $this->encodeGdToJpeg($img, 94);
                    $imRes = $this->preprocessWithImageMagick($preJpg, true, $colourise);
                    if ($imRes['changed']) {
                        $imGd = @imagecreatefromstring($imRes['bytes']);
                        if ($imGd instanceof GdImage) {
                            $oldW = max(1, imagesx($img));
                            $oldH = max(1, imagesy($img));
                            $faceBoxes = $this->remapFaceBoxesAfterCrop(
                                $faceBoxes,
                                $oldW,
                                $oldH,
                                $imRes['trim_left'],
                                $imRes['trim_top'],
                                imagesx($imGd),
                                imagesy($imGd)
                            );
                            imagedestroy($img);
                            $img = $imGd;
                            $borderTrimmed = $imRes['trimmed'];
                            $usedImageMagickPreclean = true;
                        }
                    }
                }
            }
        }

        $w = imagesx($img);
        $h = imagesy($img);

        // Save normalised "Before" snapshot JPEG (same geometry as restored output for crisp Before/After slider)
        $originalJpeg = $this->encodeGdToJpeg($img, 92);

        // Extract RGB & luminance flat buffers
        $buffers = $this->extractRgbBuffers($img);
        imagedestroy($img);

        $r = $buffers['r'];
        $g = $buffers['g'];
        $b = $buffers['b'];
        $y = $buffers['y'];
        $meanSatBefore = $buffers['mean_sat'];

        // Estimate portrait face ROI(s) if client didn't provide boxes
        $hadClientBoxes = ($faceBoxes !== []);
        if (!$hadClientBoxes) {
            $faceBoxes = $this->detectPortraitFaceBoxes($r, $g, $b, $y, $w, $h, $meanSatBefore >= 0.14);
        }
        if (!$hadClientBoxes && count($faceBoxes) <= 1 && $originalJpeg !== '') {
            $detBoxes = self::detectUpperBodyGroupFaceBoxes($originalJpeg);
            if (count($detBoxes) >= 2) {
                $faceBoxes = $detBoxes;
            }
        }
        $faceCount = max(1, count($faceBoxes));
        $recommendedPreset = $faceCount >= 2 ? 'group_warm_smiles' : 'vintage_portrait';

        if ($onProgress !== null) {
            $onProgress(52, 'Eradicating scratches, creases and water stains…');
        }

        // 4. Gentle specular de-glare + Optional Neural Restoration FIRST on untouched original (prevents stain heuristic from blurring hands/faces)
        $this->applyGentleDeGlare($r, $g, $b, $y, $w, $h);
        $cleanY = $y;
        $cleanR = $r;
        $cleanG = $g;
        $cleanB = $b;
        $nPixels = $w * $h;
        $emptyDefectMask = array_fill(0, $nPixels, false);
        $repairStats = ['scratches_repaired' => 0, 'stains_repaired' => 0, 'defect_mask' => $emptyDefectMask];
        $tier = 'sovereign_gd';
        $usedNeural = false;

        $canTryNeural = !$forceLocal && ($this->httpTransport !== null || $this->hasAnyNeuralRestoreProvider());
        if ($canTryNeural) {
            if ($onProgress !== null) {
                $onProgress(64, $colourise ? 'Restoring crisp details & lifelike natural colours…' : 'Refining archival monochrome tones…');
            }
            $preCleanImg = $this->buildGdFromRgb($cleanR, $cleanG, $cleanB, $w, $h);
            $preCleanJpeg = $this->encodeGdToJpeg($preCleanImg, 95);
            imagedestroy($preCleanImg);

            if (!$forcePhpGd) {
                $tonedPre = $this->applyFfmpegPreCleanTone($preCleanJpeg, $colourise);
                if ($tonedPre !== null) {
                    $preCleanJpeg = $tonedPre;
                }
            }

            $neuralResult = $this->callNeuralArchivalRestore($preCleanJpeg, $colourise);
            $neuralRaw = $neuralResult['bytes'];
            $neuralProvider = $neuralResult['provider'] ?? 'gemini';
            if ($neuralRaw !== null) {
                $gemImg = @imagecreatefromstring($neuralRaw);
                if ($gemImg instanceof GdImage) {
                    if (imagesx($gemImg) !== $w || imagesy($gemImg) !== $h) {
                        $resizedGem = imagecreatetruecolor(max(1, $w), max(1, $h));
                        if ($resizedGem instanceof GdImage) {
                            imagecopyresampled($resizedGem, $gemImg, 0, 0, 0, 0, $w, $h, imagesx($gemImg), imagesy($gemImg));
                            imagedestroy($gemImg);
                            $gemImg = $resizedGem;
                        }
                    }

                    $gemBuf = $this->extractRgbBuffers($gemImg);
                    imagedestroy($gemImg);

                    [$ssim0, $corr0] = $this->computeUndamagedStructuralMetrics($cleanY, $gemBuf['y'], $emptyDefectMask, $w, $h);
                    $bestSsim = $ssim0;
                    $bestCorr = $corr0;
                    $gemResizedImg = $this->buildGdFromRgb($cleanR, $cleanG, $cleanB, $w, $h);
                    foreach ([0.05, 0.09, 0.13] as $margin) {
                        $mx = (int)round($w * $margin);
                        $my = (int)round($h * $margin);
                        $cw = $w - (2 * $mx);
                        $ch = $h - (2 * $my);
                        if ($cw < 32 || $ch < 32) {
                            continue;
                        }
                        $cropCanvas = imagecreatetruecolor($w, $h);
                        if ($cropCanvas instanceof GdImage) {
                            imagecopyresampled($cropCanvas, $gemResizedImg, 0, 0, $mx, $my, $w, $h, $cw, $ch);
                            $cropBuf = $this->extractRgbBuffers($cropCanvas);
                            imagedestroy($cropCanvas);
                            [$mSsim, $mCorr] = $this->computeUndamagedStructuralMetrics($cropBuf['y'], $gemBuf['y'], $emptyDefectMask, $w, $h);
                            if ($mCorr > $bestCorr) {
                                $bestCorr = $mCorr;
                                $bestSsim = max($bestSsim, $mSsim);
                            }
                        }
                    }
                    imagedestroy($gemResizedImg);

                    $neuralTier = 'neural_' . $neuralProvider;
                    $neuralChromaTier = $neuralTier . '_chroma_locked';

                    if ($colourise) {
                        if ($bestSsim >= 0.70 || $bestCorr >= 0.66) {
                            $r = $gemBuf['r'];
                            $g = $gemBuf['g'];
                            $b = $gemBuf['b'];
                            $y = $gemBuf['y'];
                            $tier = $neuralTier;
                            $usedNeural = true;
                        } elseif ($meanSatBefore < 0.14 && $corr0 >= 0.65) {
                            $this->applyChromaTransfer($cleanY, $gemBuf['r'], $gemBuf['g'], $gemBuf['b'], $r, $g, $b, $y, $w, $h);
                            $tier = $neuralChromaTier;
                            $usedNeural = true;
                        }
                    } else {
                        if ($bestSsim >= 0.70 || $bestCorr >= 0.66) {
                            $r = $gemBuf['r'];
                            $g = $gemBuf['g'];
                            $b = $gemBuf['b'];
                            $y = $gemBuf['y'];
                            $tier = $neuralTier;
                            $usedNeural = true;
                        }
                    }
                }
            }
        }

        // 5. Deterministic High-Precision Scratch, Crease, Dust & Dark Stain Eradication when neural engine unavailable/rejected
        if (!$usedNeural) {
            if ($onProgress !== null) {
                $onProgress(52, 'Eradicating scratches, creases and water stains…');
            }
            $repairStats = $this->eradicateScratchesAndStains($r, $g, $b, $y, $w, $h, $faceBoxes, $meanSatBefore >= 0.14);
        }

        if ($onProgress !== null) {
            $onProgress(74, $colourise ? 'Restoring lifelike natural colours…' : 'Refining archival monochrome tones…');
        }

        // 7. Colourisation / Classic B&W Enforcement & Calibration Guard (KPI 4)
        if ($colourise) {
            if (!$usedNeural) {
                if ($meanSatBefore < 0.14) {
                    // Monochrome / sepia archival input -> deterministic lifelike portrait colourisation
                    $this->applyDeterministicPortraitColourisation($r, $g, $b, $y, $w, $h, $faceBoxes);
                } else {
                    // Existing colour photo -> adaptive white balance, dehaze & micro-detail sharpen + fade revival
                    $this->applyInHouseArchivalPolish($r, $g, $b, $y, $w, $h, true);
                    $this->applyArchivalColourRevival($r, $g, $b, $y, $w, $h);
                }
            }
            // Calibrate per-face skin ROI chroma/hue so edges & children match centre face parity
            if (!$usedNeural || $meanSatBefore < 0.14) {
                $this->calibrateNaturalSkinColourisation($r, $g, $b, $y, $w, $h, $faceBoxes, $meanSatBefore < 0.14);
            }
        } else {
            // Strict Rec.709 neutral monochrome luminance (S = 0.00 <= 0.06)
            $this->applyStrictClassicMonochrome($r, $g, $b, $y, $w, $h);
        }

        if ($onProgress !== null) {
            $onProgress(92, 'Encoding lossless archival PNG…');
        }

        $outImg = $this->buildGdFromRgb($r, $g, $b, $w, $h);
        $restoredPng = $this->encodeGdToPng($outImg);
        imagedestroy($outImg);

        if (!$usedNeural && !$forcePhpGd) {
            $ffOffline = $this->applyFfmpegOfflineArchivalRestore($restoredPng, $colourise);
            if ($ffOffline !== null) {
                $restoredPng = $ffOffline;
                $tier = $usedImageMagickPreclean ? 'sovereign_imagick_ffmpeg' : 'sovereign_ffmpeg';
            } elseif ($usedImageMagickPreclean) {
                $tier = 'sovereign_imagick_ffmpeg';
            }
        }

        return [
            'original_jpeg'       => $originalJpeg,
            'restored_png'        => $restoredPng,
            'width'               => $w,
            'height'              => $h,
            'colourise'           => $colourise,
            'auto_frame'          => $autoFrame,
            'face_count'          => $faceCount,
            'face_boxes'          => $faceBoxes,
            'recommended_preset'  => $recommendedPreset,
            'tier'                => $tier,
            'engine_used'         => self::resolveEngineUsedFromTier($tier),
            'restoration_metrics' => [
                'scratches_repaired' => $repairStats['scratches_repaired'],
                'stains_repaired'    => $repairStats['stains_repaired'],
                'border_trimmed'     => $borderTrimmed,
                'exif_rotated'       => $exifRotated,
            ],
        ];
    }

    /**
     * Out-of-process safe auto-downscale for real high-res camera photos (> 4096px or > 4 MB PNG, >= 64 KB, <= 12000px).
     * Never decodes synthetic decompression bombs (< 64 KB, GIF, or > 12000px) so assertPreDecodeSafety() rejects them in < 15ms.
     */
    public static function downscaleOversizedCameraPhotoIfSafe(string $rawBytes): string
    {
        $len = strlen($rawBytes);
        if ($len < 65536 || $len > self::MAX_RAW_BYTES || LivingMotionMediaPrimitives::isHeifBytes($rawBytes)) {
            return $rawBytes;
        }

        $info = @getimagesizefromstring($rawBytes);
        if (!is_array($info)) {
            return $rawBytes;
        }
        $w = (int)$info[0];
        $h = (int)$info[1];
        $imgType = (int)$info[2];
        if (!in_array($imgType, [IMAGETYPE_JPEG, IMAGETYPE_WEBP, IMAGETYPE_PNG], true)) {
            return $rawBytes;
        }
        if ($w > 12000 || $h > 12000) {
            return $rawBytes;
        }
        $isOversizedPng = ($imgType === IMAGETYPE_PNG && ($w > 4096 || $h > 4096 || $len > 4 * 1024 * 1024));
        $isOversizedLossy = ($imgType !== IMAGETYPE_PNG && ($w > 4096 || $h > 4096));
        if (!$isOversizedPng && !$isOversizedLossy) {
            return $rawBytes;
        }

        $imBin = self::resolveImageMagickBinaryStatic();
        $ffBin = LivingMotionMediaPrimitives::resolveFfmpegBinary();
        if ($imBin === null && $ffBin === null) {
            return $rawBytes;
        }

        $workDir = sys_get_temp_dir() . '/fp_ds_' . bin2hex(random_bytes(6));
        if (!@mkdir($workDir, 0700, true) && !is_dir($workDir)) {
            return $rawBytes;
        }
        $inExt = match ($imgType) {
            IMAGETYPE_WEBP => 'webp',
            IMAGETYPE_PNG  => 'png',
            default        => 'jpg',
        };
        $inPath = $workDir . '/in.' . $inExt;
        $outPath = $workDir . '/out.jpg';

        try {
            if (@file_put_contents($inPath, $rawBytes) === false) {
                return $rawBytes;
            }

            $commands = [];
            if ($imBin !== null) {
                $imCmd = [$imBin, '-limit', 'thread', '1', '-limit', 'memory', '128MiB'];
                if ($imgType === IMAGETYPE_JPEG) {
                    array_push($imCmd, '-define', 'jpeg:size=2048x2048');
                }
                array_push($imCmd, $inPath, '-auto-orient', '-resize', '2048x2048>', '-quality', '93', $outPath);
                $commands[] = $imCmd;
            }
            if ($ffBin !== null) {
                $commands[] = [
                    $ffBin, '-y', '-v', 'error', '-threads', '1', '-filter_threads', '1',
                    '-i', $inPath, '-frames:v', '1',
                    '-vf', "scale='min(2048,iw)':'min(2048,ih)':force_original_aspect_ratio=decrease",
                    '-q:v', '2', $outPath,
                ];
            }

            foreach ($commands as $cmd) {
                @unlink($outPath);
                $res = self::runStaticProcessWithTimeout($cmd, 10);
                if ($res !== null && $res['code'] === 0 && is_file($outPath)) {
                    $outBytes = @file_get_contents($outPath);
                    if (is_string($outBytes) && strlen($outBytes) >= 1024) {
                        $outInfo = @getimagesizefromstring($outBytes);
                        if (is_array($outInfo) && (int)$outInfo[0] >= 16 && (int)$outInfo[1] >= 16 && (int)$outInfo[0] <= 2048 && (int)$outInfo[1] <= 2048) {
                            return $outBytes;
                        }
                    }
                }
            }
        } finally {
            @unlink($inPath);
            @unlink($outPath);
            @rmdir($workDir);
        }

        return $rawBytes;
    }

    /**
     * Strict pre-decode decompression-bomb check (< 15ms without decoding pixels).
     */
    public function assertPreDecodeSafety(string $rawBytes): void
    {
        $len = strlen($rawBytes);
        if ($len < 16) {
            throw new InvalidArgumentException('Photograph payload is empty or truncated.');
        }
        if ($len > self::MAX_RAW_BYTES) {
            throw new InvalidArgumentException('Photograph exceeds the 10 MB upload safety limit.');
        }

        if (LivingMotionMediaPrimitives::isHeifBytes($rawBytes)) {
            return;
        }

        $info = @getimagesizefromstring($rawBytes);
        if (!is_array($info)) {
            throw new InvalidArgumentException('Unsupported or corrupted photograph format.');
        }

        LivingMotionMediaPrimitives::assertSafeImageDimensions($rawBytes);
    }

    /**
     * Safely load image bytes from a data URI, project-local path, or allowlisted HTTPS URL (zero arbitrary SSRF).
     */
    public function resolveSafeImageBytes(string $source): string
    {
        $clean = trim($source);
        if ($clean === '' || str_contains($clean, "\0")) {
            throw new InvalidArgumentException('Photograph source is required.');
        }

        if (str_starts_with($clean, 'data:image/')) {
            $commaPos = strpos($clean, ',');
            if ($commaPos === false) {
                throw new InvalidArgumentException('Malformed image data URI.');
            }
            $header = strtolower(substr($clean, 0, $commaPos));
            if (preg_match('#^data:image/(png|jpeg|jpg|webp|heic|heif);base64$#', $header) !== 1) {
                throw new InvalidArgumentException('Unsupported image format. Please use JPEG, PNG, WebP, or HEIC.');
            }
            $decoded = base64_decode(substr($clean, $commaPos + 1), true);
            if (!is_string($decoded) || $decoded === '' || strlen($decoded) > self::MAX_RAW_BYTES) {
                throw new InvalidArgumentException('Invalid or oversized photograph payload.');
            }
            return $decoded;
        }

        $projectRoot = realpath(dirname(__DIR__, 2));
        if ($projectRoot !== false && str_starts_with($clean, '/') && !str_starts_with($clean, '//')) {
            $pathNoQuery = (string)(strtok($clean, '?') ?: $clean);
            $decodedPath = str_replace('\\', '/', rawurldecode($pathNoQuery));
            if (str_contains($decodedPath, '..')) {
                throw new InvalidArgumentException('Invalid photograph path.');
            }
            $candidates = [
                $projectRoot . $decodedPath,
                $projectRoot . '/public' . $decodedPath,
            ];
            foreach ($candidates as $cand) {
                $real = realpath($cand);
                if ($real !== false && str_starts_with($real, $projectRoot . DIRECTORY_SEPARATOR) && is_file($real)) {
                    $size = (int)filesize($real);
                    if ($size <= 0 || $size > self::MAX_RAW_BYTES) {
                        throw new InvalidArgumentException('Photograph exceeds the 10 MB upload safety limit.');
                    }
                    $bytes = @file_get_contents($real);
                    if (is_string($bytes) && $bytes !== '') {
                        return $bytes;
                    }
                }
            }
        }

        if (preg_match('#^https://#i', $clean) === 1) {
            if (!LivingMotionVideoService::isAllowedImageUrl($clean)) {
                throw new InvalidArgumentException('Remote photograph URL is not on the allowlist.');
            }
            $ch = curl_init($clean);
            if ($ch !== false) {
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT        => 12,
                    CURLOPT_CONNECTTIMEOUT => 5,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
                    CURLOPT_MAXFILESIZE    => self::MAX_RAW_BYTES,
                ]);
                $bytes = curl_exec($ch);
                $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                unset($ch);
                if (is_string($bytes) && $code >= 200 && $code < 300 && $bytes !== '') {
                    return $bytes;
                }
            }
        }

        throw new InvalidArgumentException('Photograph source could not be safely loaded.');
    }

    private function pruneStaleStageFiles(string $stageDir, int $maxAgeSec): void
    {
        $files = @glob($stageDir . '/*.src');
        if (!is_array($files)) {
            return;
        }
        $cutoff = time() - max(60, $maxAgeSec);
        foreach ($files as $file) {
            if (is_file($file)) {
                $mtime = @filemtime($file);
                if (is_int($mtime) && $mtime < $cutoff) {
                    @unlink($file);
                }
            }
        }
    }

    private static function resolvePhpCliBinary(): string
    {
        if (PHP_SAPI === 'cli' && is_executable(PHP_BINARY)) {
            return PHP_BINARY;
        }
        if (self::$resolvedPhpCliBin !== null) {
            return self::$resolvedPhpCliBin;
        }

        $candidates = [
            rtrim(PHP_BINDIR, '/') . '/php',
            '/opt/alt/php85/usr/bin/php',
            '/opt/alt/php84/usr/bin/php',
            '/opt/alt/php83/usr/bin/php',
            '/opt/cpanel/ea-php85/root/usr/bin/php',
            '/opt/cpanel/ea-php84/root/usr/bin/php',
            '/opt/homebrew/bin/php',
            '/usr/local/bin/php',
            '/usr/bin/php',
        ];

        $fallbackExecutable = null;
        foreach (array_values(array_unique($candidates)) as $candidate) {
            if (!is_file($candidate) || !is_executable($candidate)) {
                continue;
            }
            $fallbackExecutable ??= $candidate;
            if (!function_exists('proc_open')) {
                self::$resolvedPhpCliBin = $candidate;
                return $candidate;
            }
            $probe = self::runStaticProcessWithTimeout([$candidate, '-v'], 3);
            if ($probe !== null && $probe['code'] === 0 && str_contains($probe['stdout'], '(cli)')) {
                self::$resolvedPhpCliBin = $candidate;
                return $candidate;
            }
        }

        self::$resolvedPhpCliBin = $fallbackExecutable ?? 'php';
        return self::$resolvedPhpCliBin;
    }

    /**
     * Filter deterministic fallback face regions so lower-body fabric/trousers (y > 0.68) are never mistaken for faces.
     *
     * @return list<array{x: float, y: float, w: float, h: float}>
     */
    private static function detectUpperBodyGroupFaceBoxes(string $jpegBytes): array
    {
        $detBoxes = GroupFaceTileCompositor::detectFaceRegionsDeterministic($jpegBytes, 10);
        $filtered = [];
        foreach ($detBoxes as $box) {
            $centerY = $box['y'] + ($box['h'] * 0.5);
            if ($box['y'] > 0.68 || $centerY > 0.74) {
                continue;
            }
            $filtered[] = $box;
        }
        return $filtered;
    }

    private function resolvePythonAcceleratorBinary(): ?string
    {
        if (!function_exists('proc_open')) {
            return null;
        }

        $envOverride = trim(LivingMotionMediaPrimitives::readEnv('HERITAGE_PYTHON_BIN'));
        if (strtolower($envOverride) === 'disabled') {
            return null;
        }

        $scriptPath = dirname(__DIR__, 2) . '/scripts/heritage_restore_accel.py';
        if (!is_file($scriptPath)) {
            return null;
        }

        if ($envOverride !== '') {
            if (is_file($envOverride) && is_executable($envOverride) && $this->probePythonLibs($envOverride)) {
                return $envOverride;
            }
            return null;
        }

        if (self::$resolvedPythonBin !== null) {
            return self::$resolvedPythonBin === false ? null : self::$resolvedPythonBin;
        }

        $rootDir = dirname(__DIR__, 2);
        $candidates = [
            $rootDir . '/.venv-media/bin/python',
            $rootDir . '/.venv-media/bin/python3',
            '/opt/homebrew/bin/python3.14',
            '/opt/homebrew/bin/python3',
            '/usr/local/bin/python3',
            '/usr/bin/python3',
        ];

        foreach ($candidates as $cand) {
            if (is_file($cand) && is_executable($cand) && $this->probePythonLibs($cand)) {
                self::$resolvedPythonBin = $cand;
                return $cand;
            }
        }

        self::$resolvedPythonBin = false;
        return null;
    }

    private function probePythonLibs(string $pythonBin): bool
    {
        $res = $this->runProcessWithTimeout([$pythonBin, '-c', 'import PIL, numpy; print("OK")'], 4);
        return $res !== null && $res['code'] === 0 && str_contains($res['stdout'], 'OK');
    }

    /**
     * @param list<string> $args
     * @return array<string, mixed>|null
     */
    private function runPythonAccelerator(string $pythonBin, array $args, int $timeoutSec = 15): ?array
    {
        $scriptPath = realpath(dirname(__DIR__, 2) . '/scripts/heritage_restore_accel.py');
        if ($scriptPath === false || !is_file($scriptPath)) {
            return null;
        }

        $cmd = array_merge([$pythonBin, $scriptPath], $args);
        $res = $this->runProcessWithTimeout($cmd, $timeoutSec);
        if ($res === null || $res['code'] !== 0 || $res['stdout'] === '') {
            return null;
        }

        $lines = preg_split('/\r?\n/', trim($res['stdout'])) ?: [];
        for ($i = count($lines) - 1; $i >= 0; $i--) {
            $line = trim((string)$lines[$i]);
            if ($line === '' || !str_starts_with($line, '{')) {
                continue;
            }
            $decoded = json_decode($line, true);
            if (is_array($decoded) && !empty($decoded['ok'])) {
                return $decoded;
            }
        }

        return null;
    }

    /**
     * @param list<string> $cmd
     * @return array{code: int, stdout: string, stderr: string}|null
     */
    private function runProcessWithTimeout(array $cmd, int $timeoutSec): ?array
    {
        return self::runStaticProcessWithTimeout($cmd, $timeoutSec);
    }

    /**
     * @param list<string> $cmd
     * @return array{code: int, stdout: string, stderr: string}|null
     */
    private static function runStaticProcessWithTimeout(array $cmd, int $timeoutSec): ?array
    {
        if (!function_exists('proc_open')) {
            return null;
        }

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $proc = @proc_open($cmd, $descriptors, $pipes);
        if (!is_resource($proc)) {
            return null;
        }

        if (isset($pipes[0]) && is_resource($pipes[0])) {
            @fclose($pipes[0]);
        }
        if (isset($pipes[1]) && is_resource($pipes[1])) {
            @stream_set_blocking($pipes[1], false);
        }
        if (isset($pipes[2]) && is_resource($pipes[2])) {
            @stream_set_blocking($pipes[2], false);
        }

        $stdout = '';
        $stderr = '';
        $deadline = microtime(true) + max(1, $timeoutSec);
        $timedOut = false;

        while (true) {
            if (isset($pipes[1]) && is_resource($pipes[1])) {
                $chunk = @fread($pipes[1], 65536);
                if (is_string($chunk) && $chunk !== '') {
                    $stdout .= $chunk;
                }
            }
            if (isset($pipes[2]) && is_resource($pipes[2])) {
                $chunkErr = @fread($pipes[2], 65536);
                if (is_string($chunkErr) && $chunkErr !== '') {
                    $stderr .= $chunkErr;
                }
            }

            $status = @proc_get_status($proc);
            if (empty($status['running'])) {
                break;
            }
            if (microtime(true) >= $deadline) {
                $timedOut = true;
                @proc_terminate($proc, 9);
                break;
            }
            usleep(10000);
        }

        if (isset($pipes[1]) && is_resource($pipes[1])) {
            $rem = @stream_get_contents($pipes[1]);
            if (is_string($rem)) {
                $stdout .= $rem;
            }
            @fclose($pipes[1]);
        }
        if (isset($pipes[2]) && is_resource($pipes[2])) {
            $remErr = @stream_get_contents($pipes[2]);
            if (is_string($remErr)) {
                $stderr .= $remErr;
            }
            @fclose($pipes[2]);
        }

        $exitCode = @proc_close($proc);
        if ($timedOut) {
            return null;
        }

        return [
            'code'   => (int)$exitCode,
            'stdout' => $stdout,
            'stderr' => $stderr,
        ];
    }

    /**
     * Hybrid Python + PHP pipeline: offloads CPU-bound framing, defect detection, inpainting,
     * SSIM comparison, and colourisation to NumPy/OpenCV while preserving PHP Gemini transport.
     *
     * @param list<array{x: float, y: float, w: float, h: float}> $providedFaceBoxes
     * @param (callable(int, string): void)|null $onProgress
     * @return array{
     *     original_jpeg: string,
     *     restored_png: string,
     *     width: int,
     *     height: int,
     *     colourise: bool,
     *     auto_frame: bool,
     *     face_count: int,
     *     face_boxes: list<array{x: float, y: float, w: float, h: float}>,
     *     recommended_preset: string,
     *     tier: string,
     *     engine_used: string,
     *     restoration_metrics: array{
     *         scratches_repaired: int,
     *         stains_repaired: int,
     *         border_trimmed: bool,
     *         exif_rotated: bool
     *     }
     * }|null
     */
    private function restoreBytesWithPython(
        string $rawBytes,
        bool $colourise,
        bool $autoFrame,
        array $providedFaceBoxes,
        bool $forceLocal,
        ?callable $onProgress
    ): ?array {
        $pythonBin = $this->resolvePythonAcceleratorBinary();
        if ($pythonBin === null) {
            return null;
        }

        $workDir = sys_get_temp_dir() . '/fp_hrw_' . bin2hex(random_bytes(8));
        if (!@mkdir($workDir, 0700, true) && !is_dir($workDir)) {
            return null;
        }

        $cleanup = static function (string $dir): void {
            $entries = @glob($dir . '/*');
            if (is_array($entries)) {
                foreach ($entries as $entry) {
                    if (is_file($entry)) {
                        @unlink($entry);
                    }
                }
            }
            @rmdir($dir);
        };

        try {
            $inputPath = $workDir . '/input.bin';
            $origPath = $workDir . '/orig.jpg';
            $precleanJpgPath = $workDir . '/preclean.jpg';
            $cleanPngPath = $workDir . '/clean.png';
            $maskPath = $workDir . '/mask.png';
            $geminiPath = $workDir . '/gemini.bin';
            $outputPath = $workDir . '/restored.png';

            if (@file_put_contents($inputPath, $rawBytes) === false) {
                return null;
            }

            $canTryNeural = !$forceLocal && ($this->httpTransport !== null || $this->hasAnyNeuralRestoreProvider());
            $neuralProvider = null;
            $runPreclean = function (bool $skipInpaint) use ($pythonBin, $inputPath, $origPath, $precleanJpgPath, $cleanPngPath, $maskPath, $autoFrame, $providedFaceBoxes): ?array {
                $preOpts = json_encode([
                    'auto_frame' => $autoFrame,
                    'max_dim'    => self::MAX_WORKING_DIMENSION,
                    'face_boxes' => $providedFaceBoxes,
                ], JSON_UNESCAPED_SLASHES);

                $args = [
                    '--mode=preclean',
                    '--input=' . $inputPath,
                    '--orig-out=' . $origPath,
                    '--preclean-out=' . $precleanJpgPath,
                    '--clean-png-out=' . $cleanPngPath,
                    '--mask-out=' . $maskPath,
                    '--options-json=' . ($preOpts ?: '{}'),
                ];
                if ($skipInpaint) {
                    $args[] = '--skip-inpaint';
                }
                return $this->runPythonAccelerator($pythonBin, $args, 18);
            };

            if ($canTryNeural) {
                if ($onProgress !== null) {
                    $onProgress(42, 'Framing photograph & preparing high-clarity restoration…');
                }
                $preMeta = $runPreclean(true);
                if ($preMeta === null || !is_file($origPath) || !is_file($precleanJpgPath) || !is_file($cleanPngPath) || !is_file($maskPath)) {
                    return null;
                }

                $originalJpeg = @file_get_contents($origPath);
                $preCleanJpeg = @file_get_contents($precleanJpgPath);
                if (!is_string($originalJpeg) || $originalJpeg === '' || !is_string($preCleanJpeg) || $preCleanJpeg === '') {
                    return null;
                }

                // If Python border/Hough detection left a skewed outer frame or margin, try ImageMagick trim+deskew
                $usedImageMagickPreclean = false;
                if ($autoFrame && empty($preMeta['border_trimmed'])) {
                    $imRes = $this->preprocessWithImageMagick($originalJpeg, true, $colourise);
                    if ($imRes['changed'] && @file_put_contents($inputPath, $imRes['bytes']) !== false) {
                        $trimmedMeta = $runPreclean(true);
                        if ($trimmedMeta !== null) {
                            $preMeta = $trimmedMeta;
                            $originalJpeg = @file_get_contents($origPath) ?: $originalJpeg;
                            $preCleanJpeg = @file_get_contents($precleanJpgPath) ?: $preCleanJpeg;
                            $usedImageMagickPreclean = true;
                        }
                    }
                }

                $tonedForNeural = $this->applyFfmpegPreCleanTone($preCleanJpeg, $colourise);
                if ($tonedForNeural !== null) {
                    $preCleanJpeg = $tonedForNeural;
                }

                if ($onProgress !== null) {
                    $onProgress(68, $colourise ? 'Restoring crisp details & lifelike natural colours…' : 'Refining archival monochrome clarity…');
                }

                $geminiArgs = [];
                $neuralResult = $this->callNeuralArchivalRestore($preCleanJpeg, $colourise);
                $neuralRaw = $neuralResult['bytes'];
                $neuralProvider = $neuralResult['provider'];
                if ($neuralRaw !== null && @file_put_contents($geminiPath, $neuralRaw) !== false) {
                    $geminiArgs[] = '--gemini-in=' . $geminiPath;
                } else {
                    // Neural providers offline / quota-exhausted -> run deterministic Python scratch & stain eradication pass
                    if ($onProgress !== null) {
                        $onProgress(52, 'Eradicating scratches, creases and water stains…');
                    }
                    $repairedMeta = $runPreclean(false);
                    if ($repairedMeta !== null) {
                        $preMeta = $repairedMeta;
                    }
                }
            } else {
                if ($onProgress !== null) {
                    $onProgress(42, 'Framing photograph & scanning for creases and stains…');
                }
                $preMeta = $runPreclean(false);
                if ($preMeta === null || !is_file($origPath) || !is_file($precleanJpgPath) || !is_file($cleanPngPath) || !is_file($maskPath)) {
                    return null;
                }

                $originalJpeg = @file_get_contents($origPath);
                if (!is_string($originalJpeg) || $originalJpeg === '') {
                    return null;
                }

                $usedImageMagickPreclean = false;
                if ($autoFrame && empty($preMeta['border_trimmed'])) {
                    $imRes = $this->preprocessWithImageMagick($originalJpeg, true, $colourise);
                    if ($imRes['changed'] && @file_put_contents($inputPath, $imRes['bytes']) !== false) {
                        $trimmedMeta = $runPreclean(false);
                        if ($trimmedMeta !== null) {
                            $preMeta = $trimmedMeta;
                            $originalJpeg = @file_get_contents($origPath) ?: $originalJpeg;
                            $usedImageMagickPreclean = true;
                        }
                    }
                }

                if ($onProgress !== null) {
                    $onProgress(74, $colourise ? 'Restoring lifelike natural colours…' : 'Refining archival monochrome tones…');
                }
                $geminiArgs = [];
            }

            $faceBoxesOut = self::sanitiseFaceBoxes($preMeta['face_boxes'] ?? []);
            if ($providedFaceBoxes === [] && count($faceBoxesOut) <= 1) {
                $detBoxes = self::detectUpperBodyGroupFaceBoxes($originalJpeg);
                if (count($detBoxes) >= 2) {
                    $faceBoxesOut = $detBoxes;
                }
            }
            $finalOpts = json_encode([
                'colourise'       => $colourise,
                'mean_sat_before' => (float)($preMeta['mean_sat_before'] ?? 0.0),
                'face_boxes'      => $faceBoxesOut,
            ], JSON_UNESCAPED_SLASHES);

            if ($onProgress !== null) {
                $onProgress(92, 'Encoding lossless archival PNG…');
            }

            $finalMeta = $this->runPythonAccelerator($pythonBin, array_merge([
                '--mode=finalise',
                '--preclean-in=' . $cleanPngPath,
                '--mask-in=' . $maskPath,
                '--output=' . $outputPath,
                '--options-json=' . ($finalOpts ?: '{}'),
            ], $geminiArgs), 15);

            if ($finalMeta === null || !is_file($outputPath)) {
                return null;
            }

            // If neural output was supplied (after --skip-inpaint preclean) but rejected by structural alignment,
            // run full deterministic scratch/stain/glare/border preclean before finalising so defects are repaired.
            if ($canTryNeural && $geminiArgs !== [] && (string)($finalMeta['tier'] ?? '') === 'sovereign_python_numpy') {
                if ($onProgress !== null) {
                    $onProgress(78, 'Eradicating scratches, creases and water stains…');
                }
                $repairedMeta = $runPreclean(false);
                if ($repairedMeta !== null) {
                    $preMeta = $repairedMeta;
                    $faceBoxesOut = self::sanitiseFaceBoxes($preMeta['face_boxes'] ?? []);
                    if ($providedFaceBoxes === [] && count($faceBoxesOut) <= 1) {
                        $detBoxes = self::detectUpperBodyGroupFaceBoxes($originalJpeg);
                        if (count($detBoxes) >= 2) {
                            $faceBoxesOut = $detBoxes;
                        }
                    }
                    $retryFinalOpts = json_encode([
                        'colourise'       => $colourise,
                        'mean_sat_before' => (float)($preMeta['mean_sat_before'] ?? 0.0),
                        'face_boxes'      => $faceBoxesOut,
                    ], JSON_UNESCAPED_SLASHES);
                    $retryFinalMeta = $this->runPythonAccelerator($pythonBin, [
                        '--mode=finalise',
                        '--preclean-in=' . $cleanPngPath,
                        '--mask-in=' . $maskPath,
                        '--output=' . $outputPath,
                        '--options-json=' . ($retryFinalOpts ?: '{}'),
                    ], 15);
                    if ($retryFinalMeta !== null) {
                        $finalMeta = $retryFinalMeta;
                    }
                }
            }

            $restoredPng = @file_get_contents($outputPath);
            if (!is_string($restoredPng) || $restoredPng === '') {
                return null;
            }

            $finalTier = (string)($finalMeta['tier'] ?? 'sovereign_python_numpy');
            if ($neuralProvider !== null && $neuralProvider !== 'gemini') {
                if ($finalTier === 'neural_gemini') {
                    $finalTier = 'neural_' . $neuralProvider;
                } elseif ($finalTier === 'neural_gemini_chroma_locked') {
                    $finalTier = 'neural_' . $neuralProvider . '_chroma_locked';
                }
            }
            if ($finalTier === 'sovereign_python_numpy' && $usedImageMagickPreclean) {
                $ffOffline = $this->applyFfmpegOfflineArchivalRestore($restoredPng, $colourise);
                if ($ffOffline !== null) {
                    $restoredPng = $ffOffline;
                    $finalTier = 'sovereign_imagick_ffmpeg';
                }
            }

            $faceCount = max(1, count($faceBoxesOut), (int)($preMeta['face_count'] ?? 0));
            $recommendedPreset = $faceCount >= 2 ? 'group_warm_smiles' : (string)($preMeta['recommended_preset'] ?? 'vintage_portrait');

            return [
                'original_jpeg'       => $originalJpeg,
                'restored_png'        => $restoredPng,
                'width'               => max(1, (int)($preMeta['width'] ?? 1)),
                'height'              => max(1, (int)($preMeta['height'] ?? 1)),
                'colourise'           => $colourise,
                'auto_frame'          => $autoFrame,
                'face_count'          => $faceCount,
                'face_boxes'          => $faceBoxesOut,
                'recommended_preset'  => $recommendedPreset,
                'tier'                => $finalTier,
                'engine_used'         => self::resolveEngineUsedFromTier($finalTier),
                'restoration_metrics' => [
                    'scratches_repaired' => (int)($preMeta['scratches_repaired'] ?? 0),
                    'stains_repaired'    => (int)($preMeta['stains_repaired'] ?? 0),
                    'border_trimmed'     => !empty($preMeta['border_trimmed']) || $usedImageMagickPreclean,
                    'exif_rotated'       => !empty($preMeta['exif_rotated']),
                ],
            ];
        } finally {
            $cleanup($workDir);
        }
    }

    private function ensureStorageDirectory(): void
    {
        if (!is_dir($this->storageDir) && !@mkdir($this->storageDir, 0755, true) && !is_dir($this->storageDir)) {
            throw new RuntimeException('Heritage restoration storage directory is unavailable.');
        }
    }

    private function updateJobProgress(PDO $pdo, string $jobId, int $percent, string $label): void
    {
        $clampedPct = max(0, min(100, $percent));
        $cleanLabel = mb_substr(trim($label), 0, 140);
        try {
            $stmt = $pdo->prepare(
                'UPDATE family_living_motion_jobs SET progress_percent = ?, progress_label = ? WHERE job_id = ?'
            );
            $stmt->execute([$clampedPct, $cleanLabel, $jobId]);
        } catch (Throwable) {
            // Best-effort progress telemetry
        }
    }

    private function readExifOrientation(string $rawBytes): int
    {
        if (!function_exists('exif_read_data') || strlen($rawBytes) < 12 || substr($rawBytes, 0, 2) !== "\xFF\xD8") {
            return 1;
        }

        $stream = @fopen('php://memory', 'rb+');
        if (!is_resource($stream)) {
            return 1;
        }

        try {
            fwrite($stream, $rawBytes);
            rewind($stream);
            $exif = @exif_read_data($stream, 'IFD0', false, false);
            if (is_array($exif) && isset($exif['Orientation']) && is_numeric($exif['Orientation'])) {
                $ori = (int)$exif['Orientation'];
                return ($ori >= 1 && $ori <= 8) ? $ori : 1;
            }
        } catch (Throwable) {
            // Non-EXIF or malformed APP1 segment
        } finally {
            fclose($stream);
        }

        return 1;
    }

    private function applyExifOrientation(GdImage $img, int $orientation): GdImage
    {
        switch ($orientation) {
            case 2:
                imageflip($img, IMG_FLIP_HORIZONTAL);
                return $img;
            case 3:
                $rot = imagerotate($img, 180, 0);
                return $rot instanceof GdImage ? $rot : $img;
            case 4:
                imageflip($img, IMG_FLIP_VERTICAL);
                return $img;
            case 5:
                imageflip($img, IMG_FLIP_HORIZONTAL);
                $rot = imagerotate($img, 90, 0);
                return $rot instanceof GdImage ? $rot : $img;
            case 6:
                $rot = imagerotate($img, -90, 0);
                return $rot instanceof GdImage ? $rot : $img;
            case 7:
                imageflip($img, IMG_FLIP_HORIZONTAL);
                $rot = imagerotate($img, -90, 0);
                return $rot instanceof GdImage ? $rot : $img;
            case 8:
                $rot = imagerotate($img, 90, 0);
                return $rot instanceof GdImage ? $rot : $img;
            default:
                return $img;
        }
    }

    private function resizeToMaxDimension(GdImage $img, int $maxSide): GdImage
    {
        $w = imagesx($img);
        $h = imagesy($img);
        if ($w <= $maxSide && $h <= $maxSide) {
            return $img;
        }

        $scale = min($maxSide / max(1, $w), $maxSide / max(1, $h));
        $newW = max(64, (int)round($w * $scale));
        $newH = max(64, (int)round($h * $scale));

        $dst = imagecreatetruecolor($newW, $newH);
        if (!$dst instanceof GdImage) {
            return $img;
        }
        imagecopyresampled($dst, $img, 0, 0, 0, 0, $newW, $newH, $w, $h);
        imagedestroy($img);
        return $dst;
    }

    /**
     * Detect genuine uniform dark (table/mat) or bright (scanner/print margin) outer borders.
     *
     * @return array{trimmed: bool, left: int, top: int, width: int, height: int}
     */
    private function detectUniformOuterBorder(GdImage $img): array
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $noTrim = ['trimmed' => false, 'left' => 0, 'top' => 0, 'width' => $w, 'height' => $h];

        if ($w < 120 || $h < 120) {
            return $noTrim;
        }

        $maxTrimX = (int)floor($w * 0.18);
        $maxTrimY = (int)floor($h * 0.18);

        $rowStats = static function (GdImage $im, int $row, int $width): array {
            $step = max(1, (int)floor($width / 80));
            $sum = 0.0;
            $sumSq = 0.0;
            $cnt = 0;
            for ($x = 0; $x < $width; $x += $step) {
                $rgb = imagecolorat($im, $x, $row);
                $l = 0.2126 * (($rgb >> 16) & 0xFF) + 0.7152 * (($rgb >> 8) & 0xFF) + 0.0722 * ($rgb & 0xFF);
                $sum += $l;
                $sumSq += $l * $l;
                $cnt++;
            }
            $mean = $cnt > 0 ? $sum / $cnt : 0.0;
            $var = $cnt > 0 ? max(0.0, ($sumSq / $cnt) - ($mean * $mean)) : 0.0;
            return ['mean' => $mean, 'std' => sqrt($var)];
        };

        $colStats = static function (GdImage $im, int $col, int $height): array {
            $step = max(1, (int)floor($height / 80));
            $sum = 0.0;
            $sumSq = 0.0;
            $cnt = 0;
            for ($y = 0; $y < $height; $y += $step) {
                $rgb = imagecolorat($im, $col, $y);
                $l = 0.2126 * (($rgb >> 16) & 0xFF) + 0.7152 * (($rgb >> 8) & 0xFF) + 0.0722 * ($rgb & 0xFF);
                $sum += $l;
                $sumSq += $l * $l;
                $cnt++;
            }
            $mean = $cnt > 0 ? $sum / $cnt : 0.0;
            $var = $cnt > 0 ? max(0.0, ($sumSq / $cnt) - ($mean * $mean)) : 0.0;
            return ['mean' => $mean, 'std' => sqrt($var)];
        };

        $scanEdge = static function (int $limit, callable $statsFn): int {
            $edge = $statsFn(0);
            if ($edge['std'] > 7.5 || ($edge['mean'] >= 36.0 && $edge['mean'] <= 230.0)) {
                return 0;
            }
            $borderLen = 0;
            for ($i = 0; $i < $limit; $i++) {
                $st = $statsFn($i);
                if ($st['std'] <= 8.0 && abs($st['mean'] - $edge['mean']) <= 12.0) {
                    $borderLen = $i + 1;
                } else {
                    break;
                }
            }
            if ($borderLen < 6 || $borderLen >= $limit) {
                return 0;
            }
            $interior = $statsFn(min($limit, $borderLen + 3));
            if (abs($interior['mean'] - $edge['mean']) < 18.0 && $interior['std'] < 14.0) {
                return 0;
            }
            return $borderLen;
        };

        $top = $scanEdge($maxTrimY, static fn(int $i): array => $rowStats($img, $i, $w));
        $bottom = $scanEdge($maxTrimY, static fn(int $i): array => $rowStats($img, $h - 1 - $i, $w));
        $left = $scanEdge($maxTrimX, static fn(int $i): array => $colStats($img, $i, $h));
        $right = $scanEdge($maxTrimX, static fn(int $i): array => $colStats($img, $w - 1 - $i, $h));

        $newW = $w - $left - $right;
        $newH = $h - $top - $bottom;
        if (($left + $right + $top + $bottom) === 0 || $newW < 64 || $newH < 64) {
            return $noTrim;
        }

        return [
            'trimmed' => true,
            'left'    => $left,
            'top'     => $top,
            'width'   => $newW,
            'height'  => $newH,
        ];
    }

    /**
     * Axis-aligned picture frame rail detector for pure PHP/GD fallback when dark wood/metal rails
     * sit inside the outer edges (plus narrow white paper border inside the frame).
     *
     * @return array{trimmed: bool, left: int, top: int, width: int, height: int}
     */
    private function detectPictureFrameBorder(GdImage $img): array
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $noTrim = ['trimmed' => false, 'left' => 0, 'top' => 0, 'width' => $w, 'height' => $h];
        if ($w < 180 || $h < 180) {
            return $noTrim;
        }

        $rowStat = static function (GdImage $im, int $y, int $x0, int $x1): array {
            $step = max(2, (int)floor(($x1 - $x0) / 48));
            $sum = 0.0;
            $sumSq = 0.0;
            $cnt = 0;
            for ($x = $x0; $x <= $x1; $x += $step) {
                $rgb = imagecolorat($im, $x, $y);
                $l = 0.2126 * (($rgb >> 16) & 0xFF) + 0.7152 * (($rgb >> 8) & 0xFF) + 0.0722 * ($rgb & 0xFF);
                $sum += $l;
                $sumSq += $l * $l;
                $cnt++;
            }
            $m = $cnt > 0 ? $sum / $cnt : 128.0;
            $v = $cnt > 0 ? max(0.0, ($sumSq / $cnt) - ($m * $m)) : 0.0;
            return ['mean' => $m, 'std' => sqrt($v)];
        };

        $colStat = static function (GdImage $im, int $x, int $y0, int $y1): array {
            $step = max(2, (int)floor(($y1 - $y0) / 48));
            $sum = 0.0;
            $sumSq = 0.0;
            $cnt = 0;
            for ($y = $y0; $y <= $y1; $y += $step) {
                $rgb = imagecolorat($im, $x, $y);
                $l = 0.2126 * (($rgb >> 16) & 0xFF) + 0.7152 * (($rgb >> 8) & 0xFF) + 0.0722 * ($rgb & 0xFF);
                $sum += $l;
                $sumSq += $l * $l;
                $cnt++;
            }
            $m = $cnt > 0 ? $sum / $cnt : 128.0;
            $v = $cnt > 0 ? max(0.0, ($sumSq / $cnt) - ($m * $m)) : 0.0;
            return ['mean' => $m, 'std' => sqrt($v)];
        };

        $xs0 = (int)floor($w * 0.20);
        $xs1 = (int)floor($w * 0.80);
        $ys0 = (int)floor($h * 0.20);
        $ys1 = (int)floor($h * 0.80);

        $top = 0;
        $bot = 0;
        $left = 0;
        $right = 0;
        $rails = 0;

        $darkTopRun = 0;
        for ($y = 0; $y < (int)floor($h * 0.15); $y++) {
            $st = $rowStat($img, $y, $xs0, $xs1);
            if ($st['mean'] < 84.0 && $st['std'] < 26.0) {
                $darkTopRun = $y + 1;
            } elseif ($darkTopRun >= 8) {
                $top = min((int)floor($h * 0.15), $darkTopRun + 4);
                $rails++;
                break;
            } else {
                $darkTopRun = 0;
            }
        }

        $darkBotRun = 0;
        for ($y = $h - 1; $y >= (int)floor($h * 0.84); $y--) {
            $st = $rowStat($img, $y, $xs0, $xs1);
            if ($st['mean'] < 86.0 && $st['std'] < 27.0) {
                $darkBotRun = $h - $y;
            } elseif ($darkBotRun >= 8) {
                $bot = min((int)floor($h * 0.16), $darkBotRun + 4);
                $rails++;
                break;
            } else {
                $darkBotRun = 0;
            }
        }

        $darkLeftRun = 0;
        for ($x = 0; $x < (int)floor($w * 0.14); $x++) {
            $st = $colStat($img, $x, $ys0, $ys1);
            if ($st['mean'] < 88.0 && $st['std'] < 28.0) {
                $darkLeftRun = $x + 1;
            } elseif ($darkLeftRun >= 8) {
                $left = min((int)floor($w * 0.14), $darkLeftRun + 4);
                $rails++;
                break;
            } else {
                $darkLeftRun = 0;
            }
        }

        $darkRightRun = 0;
        for ($x = $w - 1; $x >= (int)floor($w * 0.86); $x--) {
            $st = $colStat($img, $x, $ys0, $ys1);
            if ($st['mean'] < 88.0 && $st['std'] < 28.0) {
                $darkRightRun = $w - $x;
            } elseif ($darkRightRun >= 8) {
                $right = min((int)floor($w * 0.14), $darkRightRun + 4);
                $rails++;
                break;
            } else {
                $darkRightRun = 0;
            }
        }

        if ($rails < 2) {
            return $noTrim;
        }

        $newW = $w - $left - $right;
        $newH = $h - $top - $bot;
        if ($newW < (int)floor($w * 0.68) || $newH < (int)floor($h * 0.68) || $newW < 100 || $newH < 100) {
            return $noTrim;
        }

        return [
            'trimmed' => true,
            'left'    => $left,
            'top'     => $top,
            'width'   => $newW,
            'height'  => $newH,
        ];
    }

    private function resolveImageMagickBinary(): ?string
    {
        return self::resolveImageMagickBinaryStatic();
    }

    private static function resolveImageMagickBinaryStatic(): ?string
    {
        if (!function_exists('proc_open')) {
            return null;
        }
        $envOverride = trim(LivingMotionMediaPrimitives::readEnv('HERITAGE_IMAGEMAGICK_BIN'));
        if (strtolower($envOverride) === 'disabled') {
            return null;
        }
        if ($envOverride !== '') {
            return (is_file($envOverride) && is_executable($envOverride)) ? $envOverride : null;
        }
        if (self::$resolvedImageMagickBin !== null) {
            return self::$resolvedImageMagickBin === false ? null : self::$resolvedImageMagickBin;
        }

        $candidates = [
            '/opt/homebrew/bin/magick',
            '/usr/local/bin/magick',
            '/usr/bin/magick',
            '/opt/homebrew/bin/convert',
            '/usr/local/bin/convert',
            '/usr/bin/convert',
        ];
        foreach ($candidates as $cand) {
            if (is_file($cand) && is_executable($cand)) {
                self::$resolvedImageMagickBin = $cand;
                return $cand;
            }
        }
        self::$resolvedImageMagickBin = false;
        return null;
    }

    private function resolveFfmpegBinary(): ?string
    {
        if (!function_exists('proc_open')) {
            return null;
        }
        $envOverride = trim(LivingMotionMediaPrimitives::readEnv('HERITAGE_FFMPEG_BIN'));
        if (strtolower($envOverride) === 'disabled') {
            return null;
        }
        if ($envOverride !== '') {
            return (is_file($envOverride) && is_executable($envOverride)) ? $envOverride : null;
        }
        if (self::$resolvedFfmpegBin !== null) {
            return self::$resolvedFfmpegBin === false ? null : self::$resolvedFfmpegBin;
        }
        $resolved = LivingMotionMediaPrimitives::resolveFfmpegBinary();
        if (is_string($resolved) && $resolved !== '' && is_file($resolved) && is_executable($resolved)) {
            self::$resolvedFfmpegBin = $resolved;
            return $resolved;
        }
        self::$resolvedFfmpegBin = false;
        return null;
    }

    /**
     * Free native ImageMagick pre-processing: trims uniform/frame borders (with safe 14% fuzz tolerance +
     * 1.5% inset only when trimmed >= 6px) and straightens skewed smartphone angles (deskewImage 40%).
     * Always enforces >= 68% W & H retention to avoid false crops on studio portraits.
     *
     * @return array{changed: bool, trimmed: bool, trim_left: int, trim_top: int, bytes: string}
     */
    private function preprocessWithImageMagick(string $jpegBytes, bool $autoFrame, bool $colourise): array
    {
        $noop = ['changed' => false, 'trimmed' => false, 'trim_left' => 0, 'trim_top' => 0, 'bytes' => $jpegBytes];
        if (!$autoFrame || $jpegBytes === '') {
            return $noop;
        }

        $srcInfo = @getimagesizefromstring($jpegBytes);
        if (!is_array($srcInfo) || (int)$srcInfo[0] < 140 || (int)$srcInfo[1] < 140) {
            return $noop;
        }
        $origW = (int)$srcInfo[0];
        $origH = (int)$srcInfo[1];

        $imBin = $this->resolveImageMagickBinary();
        if ($imBin === null) {
            return $noop;
        }

        $workDir = sys_get_temp_dir() . '/fp_im_' . bin2hex(random_bytes(6));
        if (!@mkdir($workDir, 0700, true) && !is_dir($workDir)) {
            return $noop;
        }

        $inPath = $workDir . '/in.jpg';
        $outPath = $workDir . '/out.jpg';
        try {
            if (@file_put_contents($inPath, $jpegBytes) === false) {
                return $noop;
            }

            // Detect safe outer trim box + deskew on physical snapshot edges without disturbing clean interiors
            $cmd = [
                $imBin,
                '-limit', 'thread', '1',
                $inPath,
                '-deskew', '40%',
                '-fuzz', '14%',
                '-trim',
                '+repage',
                '-shave', '2%x2%',
                '+repage',
                '-quality', '94',
                $outPath,
            ];
            if ($colourise) {
                array_splice($cmd, 9, 0, ['-auto-level']);
            }
            $res = $this->runProcessWithTimeout($cmd, 8);
            if ($res === null || $res['code'] !== 0 || !is_file($outPath)) {
                return $noop;
            }
            $outBytes = @file_get_contents($outPath);
            if (!is_string($outBytes) || strlen($outBytes) < 128) {
                return $noop;
            }
            $outInfo = @getimagesizefromstring($outBytes);
            if (!is_array($outInfo)) {
                return $noop;
            }
            $newW = (int)$outInfo[0];
            $newH = (int)$outInfo[1];
            if ($newW < (int)floor($origW * 0.68) || $newH < (int)floor($origH * 0.68) || $newW < 100 || $newH < 100) {
                return $noop;
            }

            $dx = $origW - $newW;
            $dy = $origH - $newH;
            $actuallyTrimmed = ($dx >= 6 || $dy >= 6);
            if (!$actuallyTrimmed) {
                return $noop;
            }

            return [
                'changed'   => true,
                'trimmed'   => true,
                'trim_left' => max(0, (int)round($dx * 0.5)),
                'trim_top'  => max(0, (int)round($dy * 0.5)),
                'bytes'     => $outBytes,
            ];
        } finally {
            @unlink($inPath);
            @unlink($outPath);
            @rmdir($workDir);
        }
    }

    /**
     * Gentle FFmpeg pre-clean tonal levelling (hqdn3d + eq contrast/saturation) for faded/hazy prints before Gemini.
     */
    private function applyFfmpegPreCleanTone(string $jpegBytes, bool $colourise): ?string
    {
        if ($jpegBytes === '') {
            return null;
        }
        $im = @imagecreatefromstring($jpegBytes);
        if (!$im instanceof GdImage) {
            return null;
        }
        $w = imagesx($im);
        $h = imagesy($im);
        $yVals = [];
        $x0 = (int)floor($w * 0.15);
        $x1 = max($x0 + 1, (int)floor($w * 0.85));
        $y0 = (int)floor($h * 0.15);
        $y1 = max($y0 + 1, (int)floor($h * 0.85));
        $stepX = max(1, (int)floor(($x1 - $x0) / 48));
        $stepY = max(1, (int)floor(($y1 - $y0) / 48));
        for ($py = $y0; $py < $y1; $py += $stepY) {
            for ($px = $x0; $px < $x1; $px += $stepX) {
                $rgb = imagecolorat($im, $px, $py);
                $yVals[] = 0.2126 * (($rgb >> 16) & 0xFF) + 0.7152 * (($rgb >> 8) & 0xFF) + 0.0722 * ($rgb & 0xFF);
            }
        }
        imagedestroy($im);
        if (count($yVals) < 64) {
            return null;
        }
        sort($yVals);
        $cnt = count($yVals);
        $p2 = $yVals[(int)floor($cnt * 0.02)];
        $p98 = $yVals[min($cnt - 1, (int)floor($cnt * 0.98))];
        if ($p2 < 30.0 || ($p98 - $p2) >= 178.0) {
            return null;
        }

        $ffmpegBin = $this->resolveFfmpegBinary();
        if ($ffmpegBin === null) {
            return null;
        }

        $workDir = sys_get_temp_dir() . '/fp_ffp_' . bin2hex(random_bytes(6));
        if (!@mkdir($workDir, 0700, true) && !is_dir($workDir)) {
            return null;
        }
        $inPath = $workDir . '/in.jpg';
        $outPath = $workDir . '/out.jpg';
        try {
            if (@file_put_contents($inPath, $jpegBytes) === false) {
                return null;
            }
            $vf = $colourise
                ? 'hqdn3d=1.5:1.5:6:6,eq=contrast=1.06:saturation=1.08'
                : 'hqdn3d=1.5:1.5:6:6,format=gray,eq=contrast=1.06';
            $res = $this->runProcessWithTimeout([
                $ffmpegBin, '-y', '-v', 'error', '-threads', '2', '-filter_threads', '1', '-i', $inPath, '-vf', $vf, '-frames:v', '1', '-q:v', '2', $outPath,
            ], 8);
            if ($res === null || $res['code'] !== 0 || !is_file($outPath)) {
                return null;
            }
            $outBytes = @file_get_contents($outPath);
            return (is_string($outBytes) && strlen($outBytes) >= 128) ? $outBytes : null;
        } finally {
            @unlink($inPath);
            @unlink($outPath);
            @rmdir($workDir);
        }
    }

    /**
     * Zero-cost FFmpeg archival denoise, tonal contrast & micro-detail crispness pass for offline/quota-fallback renders.
     */
    private function applyFfmpegOfflineArchivalRestore(string $pngBytes, bool $colourise): ?string
    {
        if ($pngBytes === '') {
            return null;
        }
        $ffmpegBin = $this->resolveFfmpegBinary();
        if ($ffmpegBin === null) {
            return null;
        }

        $workDir = sys_get_temp_dir() . '/fp_ffo_' . bin2hex(random_bytes(6));
        if (!@mkdir($workDir, 0700, true) && !is_dir($workDir)) {
            return null;
        }
        $inPath = $workDir . '/in.png';
        $outPath = $workDir . '/out.png';
        try {
            if (@file_put_contents($inPath, $pngBytes) === false) {
                return null;
            }
            // Subtle, halo-safe archival finish keeping facial SSIM >= 0.85, skin chroma locked & white ΔE <= 8.0
            $vf = $colourise
                ? 'hqdn3d=1.2:1.2:4:4,eq=contrast=1.04:saturation=1.05,unsharp=3:3:0.42:3:3:0.0'
                : 'hqdn3d=1.2:1.2:4:4,format=gray,eq=contrast=1.05,unsharp=3:3:0.42:3:3:0.0';
            $res = $this->runProcessWithTimeout([
                $ffmpegBin, '-y', '-v', 'error', '-threads', '2', '-filter_threads', '1', '-i', $inPath, '-vf', $vf, '-frames:v', '1', '-compression_level', '6', $outPath,
            ], 8);
            if ($res === null || $res['code'] !== 0 || !is_file($outPath)) {
                return null;
            }
            $outBytes = @file_get_contents($outPath);
            return (is_string($outBytes) && strlen($outBytes) >= 128) ? $outBytes : null;
        } finally {
            @unlink($inPath);
            @unlink($outPath);
            @rmdir($workDir);
        }
    }

    private function cropGdImage(GdImage $src, int $x, int $y, int $w, int $h): ?GdImage
    {
        $dst = imagecreatetruecolor(max(1, $w), max(1, $h));
        if (!$dst instanceof GdImage) {
            return null;
        }
        imagecopy($dst, $src, 0, 0, $x, $y, $w, $h);
        return $dst;
    }

    /**
     * @param list<array{x: float, y: float, w: float, h: float}> $boxes
     * @return list<array{x: float, y: float, w: float, h: float}>
     */
    private function remapFaceBoxesAfterCrop(
        array $boxes,
        int $oldW,
        int $oldH,
        int $cropX,
        int $cropY,
        int $newW,
        int $newH
    ): array {
        if ($boxes === []) {
            return [];
        }
        $out = [];
        foreach ($boxes as $b) {
            $px1 = ($b['x'] * $oldW) - $cropX;
            $py1 = ($b['y'] * $oldH) - $cropY;
            $px2 = (($b['x'] + $b['w']) * $oldW) - $cropX;
            $py2 = (($b['y'] + $b['h']) * $oldH) - $cropY;

            $nx1 = max(0.0, min((float)$newW, $px1)) / max(1, $newW);
            $ny1 = max(0.0, min((float)$newH, $py1)) / max(1, $newH);
            $nx2 = max(0.0, min((float)$newW, $px2)) / max(1, $newW);
            $ny2 = max(0.0, min((float)$newH, $py2)) / max(1, $newH);

            if (($nx2 - $nx1) >= 0.04 && ($ny2 - $ny1) >= 0.04) {
                $out[] = [
                    'x' => round($nx1, 4),
                    'y' => round($ny1, 4),
                    'w' => round($nx2 - $nx1, 4),
                    'h' => round($ny2 - $ny1, 4),
                ];
            }
        }
        return $out;
    }

    /**
     * Extract flat R, G, B, Rec.709 Y buffers and mean HSV saturation from a GD image.
     *
     * @return array{r: array<int, int>, g: array<int, int>, b: array<int, int>, y: array<int, float>, mean_sat: float}
     */
    private function extractRgbBuffers(GdImage $img): array
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $r = [];
        $g = [];
        $b = [];
        $y = [];
        $satSum = 0.0;
        $satSamples = 0;

        for ($py = 0; $py < $h; $py++) {
            for ($px = 0; $px < $w; $px++) {
                $rgb = imagecolorat($img, $px, $py);
                $rv = ($rgb >> 16) & 0xFF;
                $gv = ($rgb >> 8) & 0xFF;
                $bv = $rgb & 0xFF;
                $r[] = $rv;
                $g[] = $gv;
                $b[] = $bv;
                $y[] = 0.2126 * $rv + 0.7152 * $gv + 0.0722 * $bv;

                if ((($px | $py) & 1) === 0) {
                    $maxC = max($rv, $gv, $bv);
                    $minC = min($rv, $gv, $bv);
                    $satSum += $maxC > 0 ? (($maxC - $minC) / $maxC) : 0.0;
                    $satSamples++;
                }
            }
        }

        return [
            'r'        => $r,
            'g'        => $g,
            'b'        => $b,
            'y'        => $y,
            'mean_sat' => $satSamples > 0 ? ($satSum / $satSamples) : 0.0,
        ];
    }

    /**
     * Gentle soft-knee highlight compression ONLY on broad clipped white glare patches.
     *
     * @param array<int, int>   $r
     * @param array<int, int>   $g
     * @param array<int, int>   $b
     * @param array<int, float> $y
     */
    private function applyGentleDeGlare(array &$r, array &$g, array &$b, array &$y, int $w, int $h): void
    {
        $integral = $this->buildIntegralImage($y, $w, $h);
        $n = $w * $h;

        for ($idx = 0; $idx < $n; $idx++) {
            $lum = $y[$idx];
            if ($lum <= 246.0) {
                continue;
            }
            $rv = $r[$idx];
            $gv = $g[$idx];
            $bv = $b[$idx];
            $maxC = max($rv, $gv, $bv);
            $minC = min($rv, $gv, $bv);
            $sat = $maxC > 0 ? (($maxC - $minC) / $maxC) : 0.0;
            if ($sat >= 0.08) {
                continue;
            }
            $px = $idx % $w;
            $py = intdiv($idx, $w);
            $localMean = $this->boxMean($integral, $w, $h, $px - 7, $py - 7, $px + 7, $py + 7);
            if ($localMean < 236.0) {
                continue;
            }
            $ringY = $this->ringMean($integral, $w, $h, $px, $py, 14, 34);
            if ($ringY < 210.0) {
                // Handled cleanly by broad flash-glare inpainting inside eradicateScratchesAndStains()
                continue;
            }
            // Soft-knee glare compression 246..255 -> 242..247
            $targetY = 242.0 + (($lum - 246.0) / 9.0) * 5.0;
            $scale = $targetY / max(1.0, $lum);
            $r[$idx] = max(0, min(255, (int)round($rv * $scale)));
            $g[$idx] = max(0, min(255, (int)round($gv * $scale)));
            $b[$idx] = max(0, min(255, (int)round($bv * $scale)));
            $y[$idx] = 0.2126 * $r[$idx] + 0.7152 * $g[$idx] + 0.0722 * $b[$idx];
        }
    }

    /**
     * Detect portrait face ROI(s) deterministically so landmark protection and skin colourisation target faces accurately.
     *
     * @param array<int, int>   $r
     * @param array<int, int>   $g
     * @param array<int, int>   $b
     * @param array<int, float> $y
     * @return list<array{x: float, y: float, w: float, h: float}>
     */
    private function detectPortraitFaceBoxes(array $r, array $g, array $b, array $y, int $w, int $h, bool $isColour): array
    {
        $topY = (int)floor($h * 0.08);
        $botY = (int)floor($h * 0.74);
        $bins = 32;
        $colScore = array_fill(0, $bins, 0.0);
        $colCount = array_fill(0, $bins, 0);

        // Estimate background border luminance from outer corners
        $cornerY = ($y[0] + $y[$w - 1] + $y[($h - 1) * $w] + $y[($h - 1) * $w + ($w - 1)]) / 4.0;

        for ($py = $topY; $py < $botY; $py += 2) {
            $rowOff = $py * $w;
            for ($px = 2; $px < $w - 2; $px += 2) {
                $idx = $rowOff + $px;
                $bin = min($bins - 1, (int)floor(($px / max(1, $w)) * $bins));
                $colCount[$bin]++;

                if ($isColour) {
                    $rv = $r[$idx];
                    $gv = $g[$idx];
                    $bv = $b[$idx];
                    if ($rv > 65 && $gv > 35 && $bv > 20 && $rv > $gv && $rv > $bv && ($rv - $bv) > 15 && ($rv - $gv) >= 5) {
                        $colScore[$bin] += 1.0;
                    }
                } else {
                    $lum = $y[$idx];
                    if ($lum >= 45.0 && $lum <= 225.0 && abs($lum - $cornerY) >= 14.0) {
                        $colScore[$bin] += 1.0;
                    }
                }
            }
        }

        $norm = [];
        $maxScore = 0.0;
        for ($i = 0; $i < $bins; $i++) {
            $v = $colCount[$i] > 0 ? ($colScore[$i] / $colCount[$i]) : 0.0;
            $norm[$i] = $v;
            if ($v > $maxScore) {
                $maxScore = $v;
            }
        }

        // Find distinct horizontal clusters separated by clear dips (for group photos)
        $clusters = [];
        if ($maxScore >= 0.14) {
            $thresh = max(0.10, $maxScore * 0.38);
            $inCluster = false;
            $start = 0;
            for ($i = 0; $i < $bins; $i++) {
                if ($norm[$i] >= $thresh && !$inCluster) {
                    $inCluster = true;
                    $start = $i;
                } elseif (($norm[$i] < $thresh || $i === $bins - 1) && $inCluster) {
                    $end = $norm[$i] >= $thresh ? $i : ($i - 1);
                    if (($end - $start + 1) >= 3) {
                        $clusters[] = [$start, $end];
                    }
                    $inCluster = false;
                }
            }
        }

        $boxes = [];
        if (count($clusters) >= 2 && count($clusters) <= 5) {
            foreach ($clusters as [$cStart, $cEnd]) {
                $fx = max(0.02, ($cStart / $bins) - 0.02);
                $fw = min(0.96 - $fx, (($cEnd - $cStart + 1) / $bins) + 0.04);
                $fy = 0.14;
                $fh = min(0.56, max(0.28, $fw * 1.25));
                $boxes[] = [
                    'x' => round($fx, 4),
                    'y' => round($fy, 4),
                    'w' => round($fw, 4),
                    'h' => round($fh, 4),
                ];
            }
        }

        if ($boxes === []) {
            // Single portrait default centred face bounding box
            $boxes[] = ['x' => 0.24, 'y' => 0.14, 'w' => 0.52, 'h' => 0.58];
        }

        return $boxes;
    }

    /**
     * Eradicate bright scratch lines, creases, tears, dust speckles, and enclosed dark water stains
     * via integral-image multi-scale anomaly detection + 8-ray enclosure + connected-object filtering + onion-peel inpainting.
     *
     * @param array<int, int>   $r
     * @param array<int, int>   $g
     * @param array<int, int>   $b
     * @param array<int, float> $y
     * @param list<array{x: float, y: float, w: float, h: float}> $faceBoxes
     * @return array{scratches_repaired: int, stains_repaired: int, defect_mask: array<int, bool>}
     */
    private function eradicateScratchesAndStains(
        array &$r,
        array &$g,
        array &$b,
        array &$y,
        int $w,
        int $h,
        array $faceBoxes,
        bool $isColour = false
    ): array {
        $n = $w * $h;
        $integral = $this->buildIntegralImage($y, $w, $h);

        /** @var array<int, bool> $scratchMask */
        $scratchMask = array_fill(0, $n, false);
        /** @var array<int, bool> $stainMask */
        $stainMask = array_fill(0, $n, false);

        // Pass 1: Bright scratches, paper tears, creases & white dust speckles
        $scratchSeeds = [];
        for ($py = 0; $py < $h; $py++) {
            $rowOff = $py * $w;
            for ($px = 0; $px < $w; $px++) {
                $idx = $rowOff + $px;
                $lum = $y[$idx];
                if ($lum < 168.0) {
                    continue;
                }

                $rm14 = $this->ringMean($integral, $w, $h, $px, $py, 5, 14);
                $diff14 = $lum - $rm14;
                if ($diff14 < 24.0) {
                    continue;
                }

                $rv = $r[$idx];
                $gv = $g[$idx];
                $bv = $b[$idx];
                $maxC = max($rv, $gv, $bv);
                $minC = min($rv, $gv, $bv);
                $sat = $maxC > 0 ? (($maxC - $minC) / $maxC) : 0.0;

                $isBrightScratch = ($lum >= 195.0 && $sat <= 0.24 && $diff14 >= 26.0)
                    || ($lum >= 176.0 && $sat <= 0.20 && ($lum - $this->ringMean($integral, $w, $h, $px, $py, 3, 8)) >= 34.0)
                    || ($diff14 >= 46.0 && $lum >= 170.0);

                if ($isBrightScratch && !$this->isProtectedEyeSclera($px, $py, $lum, $y, $w, $h, $faceBoxes)) {
                    $scratchMask[$idx] = true;
                    $scratchSeeds[] = $idx;
                }
            }
        }

        // Thin-structure gate: genuine scratches/creases/specks are <= ~4px wide, so their 9x9 bright density
        // stays low. Wide bright regions (white lace, agbada, cream garments) must never be inpainted.
        if ($scratchSeeds !== []) {
            $rawMaskF = array_fill(0, $n, 0.0);
            foreach ($scratchSeeds as $sIdx) {
                $rawMaskF[$sIdx] = 1.0;
            }
            $rawMaskInt = $this->buildIntegralImage($rawMaskF, $w, $h);
            unset($rawMaskF);
            $thinSeeds = [];
            foreach ($scratchSeeds as $sIdx) {
                $sx = $sIdx % $w;
                $sy = intdiv($sIdx, $w);
                $bx1 = max(0, $sx - 4);
                $by1 = max(0, $sy - 4);
                $bx2 = min($w - 1, $sx + 4);
                $by2 = min($h - 1, $sy + 4);
                $bArea = (float)(($bx2 - $bx1 + 1) * ($by2 - $by1 + 1));
                $isThin = ($this->boxSum($rawMaskInt, $w, $h, $bx1, $by1, $bx2, $by2) / $bArea) <= 0.45;
                // Ridge gate: a scratch/speck is darker on BOTH sides along at least one axis (4px probe);
                // the one-sided boundary of a bright garment or lace swatch is an edge, not a defect.
                $isRidge = false;
                if ($isThin) {
                    $sLum = $y[$sIdx];
                    foreach ([[4, 0], [0, 4], [4, 4], [-4, 4]] as [$rdx, $rdy]) {
                        $ax = max(0, min($w - 1, $sx + $rdx));
                        $ay = max(0, min($h - 1, $sy + $rdy));
                        $bxr = max(0, min($w - 1, $sx - $rdx));
                        $byr = max(0, min($h - 1, $sy - $rdy));
                        if (($sLum - $y[$ay * $w + $ax]) >= 12.0 && ($sLum - $y[$byr * $w + $bxr]) >= 12.0) {
                            $isRidge = true;
                            break;
                        }
                    }
                }
                if ($isThin && $isRidge) {
                    $thinSeeds[] = $sIdx;
                } else {
                    $scratchMask[$sIdx] = false;
                }
            }
            unset($rawMaskInt);
            $scratchSeeds = $thinSeeds;
        }

        // Dilate bright scratches by 1px where anti-aliased / JPEG halo remains noticeably brighter than surround
        $scratchHalo = [];
        foreach ($scratchSeeds as $sIdx) {
            $sx = $sIdx % $w;
            $sy = intdiv($sIdx, $w);
            for ($dy = -1; $dy <= 1; $dy++) {
                $ny = $sy + $dy;
                if ($ny < 0 || $ny >= $h) {
                    continue;
                }
                $nRow = $ny * $w;
                for ($dx = -1; $dx <= 1; $dx++) {
                    $nx = $sx + $dx;
                    if ($nx < 0 || $nx >= $w) {
                        continue;
                    }
                    $nIdx = $nRow + $nx;
                    if ($scratchMask[$nIdx]) {
                        continue;
                    }
                    $nLum = $y[$nIdx];
                    if ($nLum >= 165.0 && !$this->isProtectedEyeSclera($nx, $ny, $nLum, $y, $w, $h, $faceBoxes)) {
                        $rm = $this->ringMean($integral, $w, $h, $nx, $ny, 5, 14);
                        if (($nLum - $rm) >= 12.0) {
                            $scratchMask[$nIdx] = true;
                            $scratchHalo[] = $nIdx;
                        }
                    }
                }
            }
        }
        $scratchesRepaired = count($scratchSeeds) + count($scratchHalo);

        // Pass 2: Enclosed dark water stains, ink blotches & foxing spots (8-ray enclosure + connected dark-object guard)
        $dirs = [
            [1, 0], [-1, 0], [0, 1], [0, -1],
            [1, 1], [-1, 1], [1, -1], [-1, -1],
        ];
        $maxRayDist = min(44, max(24, (int)round(min($w, $h) * 0.10)));
        $stepGrid = ($n > 350000) ? 2 : 1;
        $pass2Deadline = microtime(true) + 2.5;

        /** @var array<int, bool> $rawStainCand */
        $rawStainCand = array_fill(0, $n, false);
        /** @var list<int> $rawStainList */
        $rawStainList = [];

        for ($py = 2; $py < $h - 2; $py += $stepGrid) {
            if ((($py - 2) & 31) === 0 && microtime(true) >= $pass2Deadline) {
                break;
            }
            $rowOff = $py * $w;
            for ($px = 2; $px < $w - 2; $px += $stepGrid) {
                $idx = $rowOff + $px;
                if ($scratchMask[$idx]) {
                    continue;
                }
                $lum = $y[$idx];
                if ($lum > 172.0) {
                    continue;
                }
                if ($isColour) {
                    $rv = $r[$idx];
                    $gv = $g[$idx];
                    $bv = $b[$idx];
                    $maxC = max($rv, $gv, $bv);
                    $minC = min($rv, $gv, $bv);
                    $satC = $maxC > 0 ? (($maxC - $minC) / $maxC) : 0.0;
                    if ($rv >= 55 && $rv > $gv && $gv >= ($bv - 6) && ($rv - $bv) >= 16 && $satC >= 0.14) {
                        continue;
                    }
                }

                $rm14 = $this->ringMean($integral, $w, $h, $px, $py, 5, 14);
                $rm34 = $this->ringMean($integral, $w, $h, $px, $py, 14, 34);
                $surround = max($rm14, $rm34);
                if (($surround - $lum) < 20.0) {
                    continue;
                }

                $local3 = $this->boxMean($integral, $w, $h, $px - 1, $py - 1, $px + 1, $py + 1);
                if (($surround - $local3) < 14.0) {
                    continue;
                }

                $exitRays = 0;
                $cardinalExits = 0;
                $closeExits = 0;
                $upExitDist = $maxRayDist + 1;
                $downExitDist = $maxRayDist + 1;

                foreach ($dirs as $dIdx => [$dx, $dy]) {
                    for ($step = 2; $step <= $maxRayDist; $step += 2) {
                        $nx = $px + ($dx * $step);
                        $ny = $py + ($dy * $step);
                        if ($nx < 0 || $nx >= $w || $ny < 0 || $ny >= $h) {
                            break;
                        }
                        $nIdx = $ny * $w + $nx;
                        if (!$scratchMask[$nIdx] && $y[$nIdx] >= ($lum + 20.0)) {
                            $exitRays++;
                            if ($dIdx < 4) {
                                $cardinalExits++;
                            }
                            if ($step <= 14) {
                                $closeExits++;
                            }
                            if ($dx === 0 && $dy === -1) {
                                $upExitDist = $step;
                            } elseif ($dx === 0 && $dy === 1) {
                                $downExitDist = $step;
                            }
                            break;
                        }
                    }
                    if ($dIdx === 3 && $cardinalExits === 0) {
                        break;
                    }
                    if ($dIdx >= 3 && $exitRays >= 5 && $cardinalExits >= 3) {
                        break;
                    }
                }

                if ($exitRays < 5 && $cardinalExits < 3) {
                    continue;
                }

                $vertSpan = $upExitDist + $downExitDist;
                if ($this->isProtectedFacialLandmark($px, $py, $lum, $closeExits, $vertSpan, $y, $w, $h, $faceBoxes)) {
                    continue;
                }

                if ($stepGrid === 2) {
                    $maxCy = min($h - 3, $py + 1);
                    $maxCx = min($w - 3, $px + 1);
                    for ($cy = $py; $cy <= $maxCy; $cy++) {
                        $cRow = $cy * $w;
                        for ($cx = $px; $cx <= $maxCx; $cx++) {
                            $cIdx = $cRow + $cx;
                            if (!$rawStainCand[$cIdx] && !$scratchMask[$cIdx] && $y[$cIdx] <= 172.0 && ($surround - $y[$cIdx]) >= 18.0) {
                                $rawStainCand[$cIdx] = true;
                                $rawStainList[] = $cIdx;
                            }
                        }
                    }
                } else {
                    $rawStainCand[$idx] = true;
                    $rawStainList[] = $idx;
                }
            }
        }

        // Connected-component dark-object verification: reject large hair masses, dark suits/clothing, and giant shadows.
        // Bridges thin bright scratches (up to 4px) so a scratch cutting across dark hair never fragments hair into fake stains.
        $maxStainArea = min(2200, max(900, (int)floor($n * 0.012)));
        $maxStainSpanX = max(48, (int)floor($w * 0.28));
        $maxStainSpanY = max(48, (int)floor($h * 0.28));

        /** @var array<int, bool> $protectedDarkObj */
        $protectedDarkObj = array_fill(0, $n, false);
        /** @var array<int, bool> $visitedCand */
        $visitedCand = array_fill(0, $n, false);
        /** @var list<int> $stainSeeds */
        $stainSeeds = [];
        $totalObjPops = 0;
        $maxTotalObjPops = 150000;

        foreach ($rawStainList as $seedIdx) {
            if ($visitedCand[$seedIdx]) {
                continue;
            }

            $comp = [];
            $queue = [$seedIdx];
            $visitedCand[$seedIdx] = true;
            $qHead = 0;
            $minX = $w;
            $maxX = 0;
            $minY = $h;
            $maxY = 0;
            $sumLum = 0.0;

            while ($qHead < count($queue)) {
                $cur = $queue[$qHead++];
                $comp[] = $cur;
                $cx = $cur % $w;
                $cy = intdiv($cur, $w);
                if ($cx < $minX) {
                    $minX = $cx;
                }
                if ($cx > $maxX) {
                    $maxX = $cx;
                }
                if ($cy < $minY) {
                    $minY = $cy;
                }
                if ($cy > $maxY) {
                    $maxY = $cy;
                }
                $sumLum += $y[$cur];

                foreach ([[-1, 0], [1, 0], [0, -1], [0, 1]] as [$ddx, $ddy]) {
                    $nx = $cx + $ddx;
                    $ny = $cy + $ddy;
                    if ($nx < 0 || $nx >= $w || $ny < 0 || $ny >= $h) {
                        continue;
                    }
                    $nIdx = $ny * $w + $nx;
                    if (!$visitedCand[$nIdx] && $rawStainCand[$nIdx]) {
                        $visitedCand[$nIdx] = true;
                        $queue[] = $nIdx;
                    }
                }
            }

            $compSize = count($comp);
            if ($compSize < 4 || $compSize > $maxStainArea) {
                foreach ($comp as $cIdx) {
                    $protectedDarkObj[$cIdx] = true;
                }
                continue;
            }
            if (($maxX - $minX + 1) > $maxStainSpanX || ($maxY - $minY + 1) > $maxStainSpanY) {
                foreach ($comp as $cIdx) {
                    $protectedDarkObj[$cIdx] = true;
                }
                continue;
            }
            if ($maxY >= ($h - 3) && $compSize > 300) {
                foreach ($comp as $cIdx) {
                    $protectedDarkObj[$cIdx] = true;
                }
                continue;
            }

            // Expand into immediately connected equally-dark pixels (bridging thin bright scratches up to 4px)
            // to ensure this is NOT a fragment of a hair mass or dark garment.
            $meanCompLum = $sumLum / $compSize;
            $objVisited = [];
            $objQueue = [];
            foreach ($comp as $cIdx) {
                $objVisited[$cIdx] = true;
                $objQueue[] = $cIdx;
            }
            $objHead = 0;
            $objMinX = $minX;
            $objMaxX = $maxX;
            $objMinY = $minY;
            $objMaxY = $maxY;
            $isLargeDarkObject = false;
            $darkThresh = min(125.0, $meanCompLum + 16.0);

            while ($objHead < count($objQueue)) {
                $cur = $objQueue[$objHead++];
                $totalObjPops++;
                if ($objHead > $maxStainArea || $totalObjPops >= $maxTotalObjPops) {
                    $isLargeDarkObject = true;
                    break;
                }
                $cx = $cur % $w;
                $cy = intdiv($cur, $w);
                if ($cx < $objMinX) {
                    $objMinX = $cx;
                }
                if ($cx > $objMaxX) {
                    $objMaxX = $cx;
                }
                if ($cy < $objMinY) {
                    $objMinY = $cy;
                }
                if ($cy > $objMaxY) {
                    $objMaxY = $cy;
                }
                if (($objMaxX - $objMinX + 1) > $maxStainSpanX || ($objMaxY - $objMinY + 1) > $maxStainSpanY) {
                    $isLargeDarkObject = true;
                    break;
                }

                foreach ([[-1, 0], [1, 0], [0, -1], [0, 1]] as [$ddx, $ddy]) {
                    $nx = $cx + $ddx;
                    $ny = $cy + $ddy;
                    if ($nx < 0 || $nx >= $w || $ny < 0 || $ny >= $h) {
                        continue;
                    }
                    $nIdx = $ny * $w + $nx;
                    // Only a DARK neighbour (part of this object) can link it to a protected large object
                    if ($protectedDarkObj[$nIdx] && $y[$nIdx] <= $darkThresh) {
                        $isLargeDarkObject = true;
                        break 2;
                    }
                    if (isset($objVisited[$nIdx])) {
                        continue;
                    }
                    if ($scratchMask[$nIdx]) {
                        // Bridge across thin bright scratch line (up to 4px) to test connectivity with hair/garment
                        for ($jump = 2; $jump <= 5; $jump++) {
                            $jx = $cx + ($ddx * $jump);
                            $jy = $cy + ($ddy * $jump);
                            if ($jx < 0 || $jx >= $w || $jy < 0 || $jy >= $h) {
                                break;
                            }
                            $jIdx = $jy * $w + $jx;
                            if ($protectedDarkObj[$jIdx] && $y[$jIdx] <= $darkThresh) {
                                $isLargeDarkObject = true;
                                break 3;
                            }
                            if ($scratchMask[$jIdx]) {
                                continue;
                            }
                            if (!isset($objVisited[$jIdx]) && $y[$jIdx] <= ($meanCompLum + 16.0) && $y[$jIdx] <= 125.0) {
                                $objVisited[$jIdx] = true;
                                $objQueue[] = $jIdx;
                            }
                            break;
                        }
                        continue;
                    }
                    if ($y[$nIdx] <= ($meanCompLum + 16.0) && $y[$nIdx] <= 125.0) {
                        $objVisited[$nIdx] = true;
                        $objQueue[] = $nIdx;
                    }
                }
            }

            if ($isLargeDarkObject) {
                // Never let a large mid-tone object poison a distinctly darker blob it brushed against
                $distinctFloor = $meanCompLum - 18.0;
                foreach ($objVisited as $vIdx => $_) {
                    if ($y[$vIdx] >= $distinctFloor) {
                        $protectedDarkObj[$vIdx] = true;
                    }
                }
                if ($totalObjPops >= $maxTotalObjPops) {
                    break;
                }
                continue;
            }

            foreach ($comp as $cIdx) {
                $stainMask[$cIdx] = true;
                $stainSeeds[] = $cIdx;
            }
        }

        // Grow soft feathered rim around validated dark stain cores (up to 2 rings, strictly avoiding large dark objects)
        $frontier = $stainSeeds;
        $stainRimCount = 0;
        for ($ring = 0; $ring < 2 && $frontier !== []; $ring++) {
            $nextFrontier = [];
            foreach ($frontier as $sIdx) {
                $sx = $sIdx % $w;
                $sy = intdiv($sIdx, $w);
                for ($dy = -1; $dy <= 1; $dy++) {
                    $ny = $sy + $dy;
                    if ($ny < 1 || $ny >= $h - 1) {
                        continue;
                    }
                    $nRow = $ny * $w;
                    for ($dx = -1; $dx <= 1; $dx++) {
                        $nx = $sx + $dx;
                        if ($nx < 1 || $nx >= $w - 1) {
                            continue;
                        }
                        $nIdx = $nRow + $nx;
                        if ($stainMask[$nIdx] || $scratchMask[$nIdx] || $protectedDarkObj[$nIdx]) {
                            continue;
                        }
                        $nLum = $y[$nIdx];
                        if ($nLum < 185.0) {
                            $rm = max(
                                $this->ringMean($integral, $w, $h, $nx, $ny, 6, 18),
                                $this->ringMean($integral, $w, $h, $nx, $ny, 14, 34)
                            );
                            if (($rm - $nLum) >= 12.0) {
                                $stainMask[$nIdx] = true;
                                $nextFrontier[] = $nIdx;
                                $stainRimCount++;
                            }
                        }
                    }
                }
            }
            $frontier = $nextFrontier;
        }
        $stainsRepaired = count($stainSeeds) + $stainRimCount;

        // Combine masks with safety cap (never mask > 35% of the entire photograph)
        // Also capture solid clipped phone-flash specular glare ovals (distinct from thin scratches)
        /** @var array<int, bool> $glareMask */
        $glareMask = array_fill(0, $n, false);
        $glareFrontier = [];
        for ($py = 2; $py < $h - 2; $py++) {
            $rowOff = $py * $w;
            for ($px = 2; $px < $w - 2; $px++) {
                $idx = $rowOff + $px;
                $lum = $y[$idx];
                if ($lum < 236.0) {
                    continue;
                }
                $maxC = max($r[$idx], $g[$idx], $b[$idx]);
                $minC = min($r[$idx], $g[$idx], $b[$idx]);
                $satC = $maxC > 0 ? (($maxC - $minC) / $maxC) : 0.0;
                if ($satC > 0.10) {
                    continue;
                }
                if ($this->boxMean($integral, $w, $h, $px - 5, $py - 5, $px + 5, $py + 5) < 230.0) {
                    continue;
                }
                if ($this->ringMean($integral, $w, $h, $px, $py, 14, 34) >= 210.0) {
                    continue;
                }
                $glareMask[$idx] = true;
                $glareFrontier[] = $idx;
            }
        }
        $hadGlareSeeds = ($glareFrontier !== []);
        for ($gRing = 0; $gRing < 12 && $glareFrontier !== []; $gRing++) {
            $nextG = [];
            foreach ($glareFrontier as $gIdx) {
                $gx = $gIdx % $w;
                $gy = intdiv($gIdx, $w);
                for ($dy = -1; $dy <= 1; $dy++) {
                    $ny = $gy + $dy;
                    if ($ny < 1 || $ny >= $h - 1) {
                        continue;
                    }
                    $nRow = $ny * $w;
                    for ($dx = -1; $dx <= 1; $dx++) {
                        $nx = $gx + $dx;
                        if ($nx < 1 || $nx >= $w - 1) {
                            continue;
                        }
                        $nIdx = $nRow + $nx;
                        if ($glareMask[$nIdx]) {
                            continue;
                        }
                        if ($y[$nIdx] >= 220.0) {
                            $maxC = max($r[$nIdx], $g[$nIdx], $b[$nIdx]);
                            $minC = min($r[$nIdx], $g[$nIdx], $b[$nIdx]);
                            $satC = $maxC > 0 ? (($maxC - $minC) / $maxC) : 0.0;
                            if ($satC <= 0.14) {
                                $glareMask[$nIdx] = true;
                                $nextG[] = $nIdx;
                            }
                        }
                    }
                }
            }
            $glareFrontier = $nextG;
        }
        // 1-pixel anti-alias glare fringe ring so boundary samples clean backdrop rather than glare rim
        if ($hadGlareSeeds) {
            $fringeCandidates = [];
            for ($py = 1; $py < $h - 1; $py++) {
                $rowOff = $py * $w;
                for ($px = 1; $px < $w - 1; $px++) {
                    $idx = $rowOff + $px;
                    if ($glareMask[$idx] || $y[$idx] < 130.0) {
                        continue;
                    }
                    $adjGlare = false;
                    for ($dy = -1; $dy <= 1; $dy++) {
                        for ($dx = -1; $dx <= 1; $dx++) {
                            if ($glareMask[($py + $dy) * $w + ($px + $dx)]) {
                                $adjGlare = true;
                                break 2;
                            }
                        }
                    }
                    if ($adjGlare && ($y[$idx] - $this->ringMean($integral, $w, $h, $px, $py, 14, 34)) >= 20.0) {
                        $fringeCandidates[] = $idx;
                    }
                }
            }
            foreach ($fringeCandidates as $fIdx) {
                $glareMask[$fIdx] = true;
            }
        }

        /** @var array<int, bool> $defectMask */
        $defectMask = array_fill(0, $n, false);
        $totalMasked = 0;
        for ($i = 0; $i < $n; $i++) {
            if ($scratchMask[$i] || $stainMask[$i] || $glareMask[$i]) {
                $defectMask[$i] = true;
                $totalMasked++;
            }
        }

        if ($totalMasked === 0) {
            return ['scratches_repaired' => 0, 'stains_repaired' => 0, 'defect_mask' => $defectMask];
        }

        if ($totalMasked > (int)floor($n * 0.35)) {
            $defectMask = $scratchMask;
            $stainsRepaired = 0;
            $totalMasked = $scratchesRepaired;
            if ($totalMasked === 0 || $totalMasked > (int)floor($n * 0.35)) {
                return ['scratches_repaired' => 0, 'stains_repaired' => 0, 'defect_mask' => array_fill(0, $n, false)];
            }
        }

        // Pass 3: Multi-Ring Onion-Peel Distance-Weighted Inpainting (true O(|masked|) frontier BFS, 100% leaves unmasked pixels untouched!)
        $valid = [];
        $maskedList = [];
        for ($i = 0; $i < $n; $i++) {
            if ($defectMask[$i]) {
                $valid[$i] = false;
                $maskedList[] = $i;
            } else {
                $valid[$i] = true;
            }
        }

        $frontier = [];
        $inFrontier = [];
        foreach ($maskedList as $idx) {
            $px = $idx % $w;
            $py = intdiv($idx, $w);
            for ($dy = -2; $dy <= 2; $dy++) {
                $ny = $py + $dy;
                if ($ny < 0 || $ny >= $h) {
                    continue;
                }
                $nRow = $ny * $w;
                for ($dx = -2; $dx <= 2; $dx++) {
                    $nx = $px + $dx;
                    if ($nx >= 0 && $nx < $w && $valid[$nRow + $nx]) {
                        $frontier[] = $idx;
                        $inFrontier[$idx] = true;
                        break 2;
                    }
                }
            }
        }

        for ($layer = 0; $layer < 64 && $frontier !== []; $layer++) {
            /** @var list<array{int, int, int, int}> $updates */
            $updates = [];

            foreach ($frontier as $idx) {
                if ($valid[$idx]) {
                    continue;
                }
                $px = $idx % $w;
                $py = intdiv($idx, $w);

                $sumR = 0.0;
                $sumG = 0.0;
                $sumB = 0.0;
                $sumW = 0.0;

                for ($dy = -2; $dy <= 2; $dy++) {
                    $ny = $py + $dy;
                    if ($ny < 0 || $ny >= $h) {
                        continue;
                    }
                    $nRow = $ny * $w;
                    for ($dx = -2; $dx <= 2; $dx++) {
                        if ($dx === 0 && $dy === 0) {
                            continue;
                        }
                        $nx = $px + $dx;
                        if ($nx < 0 || $nx >= $w) {
                            continue;
                        }
                        $nIdx = $nRow + $nx;
                        if (!$valid[$nIdx]) {
                            continue;
                        }
                        $weight = 1.0 / (float)($dx * $dx + $dy * $dy);
                        $sumR += $r[$nIdx] * $weight;
                        $sumG += $g[$nIdx] * $weight;
                        $sumB += $b[$nIdx] * $weight;
                        $sumW += $weight;
                    }
                }

                if ($sumW > 0.0) {
                    $updates[] = [
                        $idx,
                        max(0, min(255, (int)round($sumR / $sumW))),
                        max(0, min(255, (int)round($sumG / $sumW))),
                        max(0, min(255, (int)round($sumB / $sumW))),
                    ];
                }
            }

            if ($updates === []) {
                break;
            }

            $nextFrontier = [];
            $inNextFrontier = [];
            foreach ($updates as [$uIdx, $ur, $ug, $ub]) {
                $r[$uIdx] = $ur;
                $g[$uIdx] = $ug;
                $b[$uIdx] = $ub;
                $y[$uIdx] = 0.2126 * $ur + 0.7152 * $ug + 0.0722 * $ub;
                $valid[$uIdx] = true;
            }
            foreach ($updates as [$uIdx, $_ur, $_ug, $_ub]) {
                $ux = $uIdx % $w;
                $uy = intdiv($uIdx, $w);
                for ($dy = -2; $dy <= 2; $dy++) {
                    $ny = $uy + $dy;
                    if ($ny < 0 || $ny >= $h) {
                        continue;
                    }
                    $nRow = $ny * $w;
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $nx = $ux + $dx;
                        if ($nx < 0 || $nx >= $w) {
                            continue;
                        }
                        $nIdx = $nRow + $nx;
                        if (!$valid[$nIdx] && !isset($inFrontier[$nIdx]) && !isset($inNextFrontier[$nIdx])) {
                            $inNextFrontier[$nIdx] = true;
                            $nextFrontier[] = $nIdx;
                        }
                    }
                }
            }

            $frontier = $nextFrontier;
            $inFrontier = $inNextFrontier;
        }

        // Pass 4: 2 harmonic relaxation passes STRICTLY on originally-masked pixels (seamless gradient fill)
        for ($pass = 0; $pass < 2; $pass++) {
            /** @var list<array{int, int, int, int}> $smoothUpdates */
            $smoothUpdates = [];
            foreach ($maskedList as $idx) {
                $px = $idx % $w;
                $py = intdiv($idx, $w);
                $sumR = 0.0;
                $sumG = 0.0;
                $sumB = 0.0;
                $cnt = 0.0;
                for ($dy = -1; $dy <= 1; $dy++) {
                    $ny = $py + $dy;
                    if ($ny < 0 || $ny >= $h) {
                        continue;
                    }
                    $nRow = $ny * $w;
                    for ($dx = -1; $dx <= 1; $dx++) {
                        $nx = $px + $dx;
                        if ($nx < 0 || $nx >= $w) {
                            continue;
                        }
                        $nIdx = $nRow + $nx;
                        $wt = ($dx === 0 && $dy === 0) ? 2.0 : 1.0;
                        $sumR += $r[$nIdx] * $wt;
                        $sumG += $g[$nIdx] * $wt;
                        $sumB += $b[$nIdx] * $wt;
                        $cnt += $wt;
                    }
                }
                if ($cnt > 0.0) {
                    $smoothUpdates[] = [
                        $idx,
                        max(0, min(255, (int)round($sumR / $cnt))),
                        max(0, min(255, (int)round($sumG / $cnt))),
                        max(0, min(255, (int)round($sumB / $cnt))),
                    ];
                }
            }
            foreach ($smoothUpdates as [$uIdx, $ur, $ug, $ub]) {
                $r[$uIdx] = $ur;
                $g[$uIdx] = $ug;
                $b[$uIdx] = $ub;
                $y[$uIdx] = 0.2126 * $ur + 0.7152 * $ug + 0.0722 * $ub;
            }
        }

        return [
            'scratches_repaired' => $scratchesRepaired,
            'stains_repaired'    => $stainsRepaired,
            'defect_mask'        => $defectMask,
        ];
    }

    /**
     * Protect authentic symmetric white eye scleras from being misclassified as bright scratches,
     * while still allowing pure-white scratch lines (Y >= 242) passing across eyes to be erased.
     *
     * @param array<int, float> $y
     * @param list<array{x: float, y: float, w: float, h: float}> $faceBoxes
     */
    private function isProtectedEyeSclera(
        int $px,
        int $py,
        float $lum,
        array $y,
        int $w,
        int $h,
        array $faceBoxes
    ): bool {
        if ($lum >= 242.0) {
            return false;
        }

        $nx = $px / max(1, $w);
        $ny = $py / max(1, $h);

        foreach ($faceBoxes as $box) {
            $fx = $box['x'];
            $fy = $box['y'];
            $fw = $box['w'];
            $fh = $box['h'];

            if ($nx < $fx || $nx > ($fx + $fw) || $ny < $fy || $ny > ($fy + $fh)) {
                continue;
            }

            $relX = ($nx - $fx) / max(0.01, $fw);
            $relY = ($ny - $fy) / max(0.01, $fh);

            if ($relY < 0.24 || $relY > 0.50 || !(($relX >= 0.16 && $relX <= 0.46) || ($relX >= 0.54 && $relX <= 0.84))) {
                continue;
            }

            // Confirm an adjacent dark iris/pupil exists within 12px AND symmetric eye counterpart exists across face midline
            $hasDarkIris = false;
            for ($dy = -6; $dy <= 6; $dy += 2) {
                $iy = $py + $dy;
                if ($iy < 0 || $iy >= $h) {
                    continue;
                }
                $iRow = $iy * $w;
                for ($dx = -12; $dx <= 12; $dx += 2) {
                    $ix = $px + $dx;
                    if ($ix < 0 || $ix >= $w) {
                        continue;
                    }
                    if ($y[$iRow + $ix] <= 85.0) {
                        $hasDarkIris = true;
                        break 2;
                    }
                }
            }
            if (!$hasDarkIris) {
                continue;
            }

            $mirrorRelX = 1.0 - $relX;
            $mirrorPx = (int)round(($fx + $mirrorRelX * $fw) * $w);
            for ($my = max(0, $py - 4); $my <= min($h - 1, $py + 4); $my += 2) {
                $mRow = $my * $w;
                for ($mx = max(0, $mirrorPx - 6); $mx <= min($w - 1, $mirrorPx + 6); $mx += 2) {
                    if ($y[$mRow + $mx] >= ($lum - 24.0) && $y[$mRow + $mx] < 242.0) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Protect authentic symmetric eyes, nostrils, and mouth lines from dark-stain removal.
     *
     * @param array<int, float> $y
     * @param list<array{x: float, y: float, w: float, h: float}> $faceBoxes
     */
    private function isProtectedFacialLandmark(
        int $px,
        int $py,
        float $lum,
        int $closeExits,
        int $vertSpan,
        array $y,
        int $w,
        int $h,
        array $faceBoxes
    ): bool {
        $nx = $px / max(1, $w);
        $ny = $py / max(1, $h);

        foreach ($faceBoxes as $box) {
            $fx = $box['x'];
            $fy = $box['y'];
            $fw = $box['w'];
            $fh = $box['h'];

            if ($nx < $fx || $nx > ($fx + $fw) || $ny < $fy || $ny > ($fy + $fh)) {
                continue;
            }

            $relX = ($nx - $fx) / max(0.01, $fw);
            $relY = ($ny - $fy) / max(0.01, $fh);

            // Helper: confirm horizontally mirrored pixel across face midline is also dark (asymmetric cheek stains fail this!)
            $hasSymmetricDark = static function () use ($fx, $fw, $relX, $py, $lum, $y, $w, $h): bool {
                $mirrorRelX = 1.0 - $relX;
                $mirrorPx = (int)round(($fx + $mirrorRelX * $fw) * $w);
                for ($my = max(0, $py - 4); $my <= min($h - 1, $py + 4); $my += 2) {
                    $mRow = $my * $w;
                    for ($mx = max(0, $mirrorPx - 6); $mx <= min($w - 1, $mirrorPx + 6); $mx += 2) {
                        if ($y[$mRow + $mx] <= ($lum + 30.0)) {
                            return true;
                        }
                    }
                }
                return false;
            };

            // Compact symmetric eyes / eyebrows band
            if ($relY >= 0.22 && $relY <= 0.50 && $closeExits >= 4 && (($relX >= 0.16 && $relX <= 0.45) || ($relX >= 0.55 && $relX <= 0.84))) {
                if ($hasSymmetricDark()) {
                    return true;
                }
            }

            // Thin horizontal symmetric mouth crease (total vertical thickness <= 14px AND symmetric across face midline)
            if ($relY >= 0.64 && $relY <= 0.84 && $relX >= 0.30 && $relX <= 0.70 && $vertSpan <= 14) {
                if ($hasSymmetricDark()) {
                    return true;
                }
            }

            // Compact centred nostrils (total vertical thickness <= 10px)
            if ($relY >= 0.50 && $relY <= 0.64 && $relX >= 0.40 && $relX <= 0.60 && $vertSpan <= 10 && $closeExits >= 5) {
                if ($hasSymmetricDark()) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Deterministic luminance-preserving portrait colourisation for B&W/sepia heritage photos.
     * Guarantees natural warm melanin-faithful skin tones (H ~ 22-26 deg, S ~ 0.32-0.38) while preserving 100% luminance structure.
     *
     * @param array<int, int>   $r
     * @param array<int, int>   $g
     * @param array<int, int>   $b
     * @param array<int, float> $y
     * @param list<array{x: float, y: float, w: float, h: float}> $faceBoxes
     */
    private function applyDeterministicPortraitColourisation(
        array &$r,
        array &$g,
        array &$b,
        array &$y,
        int $w,
        int $h,
        array $faceBoxes
    ): void {
        $n = $w * $h;

        // Precompute normalised face centres & radii
        /** @var list<array{cx: float, cy: float, rx: float, ry: float, lipY: float}> $faces */
        $faces = [];
        foreach ($faceBoxes as $fb) {
            $faces[] = [
                'cx'   => $fb['x'] + $fb['w'] * 0.5,
                'cy'   => $fb['y'] + $fb['h'] * 0.5,
                'rx'   => max(0.10, $fb['w'] * 0.54),
                'ry'   => max(0.12, $fb['h'] * 0.56),
                'lipY' => $fb['y'] + $fb['h'] * 0.74,
            ];
        }

        for ($py = 0; $py < $h; $py++) {
            $ny = $py / max(1, $h);
            $rowOff = $py * $w;
            for ($px = 0; $px < $w; $px++) {
                $nx = $px / max(1, $w);
                $idx = $rowOff + $px;
                $lum = $y[$idx] / 255.0;

                // Smooth face/skin spatial membership
                $wFace = 0.0;
                $wLip = 0.0;
                foreach ($faces as $f) {
                    $dx = ($nx - $f['cx']) / $f['rx'];
                    $dy = ($ny - $f['cy']) / $f['ry'];
                    $d2 = $dx * $dx + $dy * $dy;
                    if ($d2 < 2.2) {
                        $wFace = max($wFace, exp(-$d2 * 1.15));
                    }
                    // Subtle warm rosy lip tint near mouth zone
                    $ldx = ($nx - $f['cx']) / ($f['rx'] * 0.34);
                    $ldy = ($ny - $f['lipY']) / ($f['ry'] * 0.13);
                    $ld2 = $ldx * $ldx + $ldy * $ldy;
                    if ($ld2 < 1.8) {
                        $wLip = max($wLip, exp(-$ld2 * 1.8));
                    }
                }

                // Broad central portrait fallback prior so any centred B&W portrait subject gets natural warm skin tones
                $cdx = ($nx - 0.50) / 0.34;
                $cdy = ($ny - 0.44) / 0.36;
                $cPrior = exp(-($cdx * $cdx + $cdy * $cdy) * 1.25);
                $skinWeight = max($wFace, $cPrior * 0.85);

                // Select natural heritage hue & saturation by semantic region + luminance
                if ($skinWeight >= 0.35 && $lum >= 0.14 && $lum <= 0.92) {
                    // Authentic warm human skin tone (H ~ 22-25 deg, S ~ 0.35)
                    $hue = 24.0 - ($wLip * 9.0);
                    $sat = 0.35 + ($wLip * 0.04);
                    // Taper saturation gently on extreme shadows/highlights for photographic realism
                    if ($lum < 0.22) {
                        $sat *= 0.72 + (($lum - 0.14) / 0.08) * 0.28;
                    } elseif ($lum > 0.82) {
                        $sat *= max(0.55, 1.0 - (($lum - 0.82) / 0.14) * 0.45);
                    }
                } elseif ($lum < 0.20) {
                    // Natural dark hair / deep archival shadows (warm espresso-ebony)
                    $hue = 28.0;
                    $sat = 0.18;
                } elseif ($ny > 0.68 && abs($nx - 0.50) < 0.42) {
                    // Lower torso heritage clothing (classic archival warm slate-navy)
                    $hue = 212.0;
                    $sat = 0.22;
                } else {
                    // Soft warm archival studio backdrop
                    $hue = 36.0;
                    $sat = 0.16;
                }

                [$nr, $ng, $nb] = $this->colouriseLuminancePreserving($lum, $hue, $sat);
                $r[$idx] = $nr;
                $g[$idx] = $ng;
                $b[$idx] = $nb;
                $y[$idx] = 0.2126 * $nr + 0.7152 * $ng + 0.0722 * $nb;
            }
        }
    }

    /**
     * Gentle archival colour balance & fade revival for inputs that are already colour photographs.
     *
     * @param array<int, int>   $r
     * @param array<int, int>   $g
     * @param array<int, int>   $b
     * @param array<int, float> $y
     */
    private function applyArchivalColourRevival(array &$r, array &$g, array &$b, array &$y, int $w, int $h): void
    {
        $n = $w * $h;
        for ($i = 0; $i < $n; $i++) {
            $lum = $y[$i];
            $nr = (int)round($lum + ($r[$i] - $lum) * 1.08);
            $ng = (int)round($lum + ($g[$i] - $lum) * 1.08);
            $nb = (int)round($lum + ($b[$i] - $lum) * 1.08);
            $r[$i] = max(0, min(255, $nr));
            $g[$i] = max(0, min(255, $ng));
            $b[$i] = max(0, min(255, $nb));
            $y[$i] = 0.2126 * $r[$i] + 0.7152 * $g[$i] + 0.0722 * $b[$i];
        }
    }

    /**
     * Adaptive white-balance on neutral highlights, gentle black-point dehaze,
     * and halo-free 3x3 micro-detail unsharp mask for hazy/faded vintage scans.
     *
     * @param array<int, int>   $r
     * @param array<int, int>   $g
     * @param array<int, int>   $b
     * @param array<int, float> $y
     */
    private function applyInHouseArchivalPolish(
        array &$r,
        array &$g,
        array &$b,
        array &$y,
        int $w,
        int $h,
        bool $isColour
    ): void {
        $lumaSamples = [];
        $bnR = 0.0;
        $bnG = 0.0;
        $bnB = 0.0;
        $bnCnt = 0;

        $iy0 = max(0, (int)floor($h * 0.15));
        $iy1 = min($h - 1, (int)floor($h * 0.85));
        $ix0 = max(0, (int)floor($w * 0.15));
        $ix1 = min($w - 1, (int)floor($w * 0.85));
        $useInt = ($iy1 - $iy0) >= 32 && ($ix1 - $ix0) >= 32;

        for ($py = 0; $py < $h; $py += 2) {
            $rowOff = $py * $w;
            $inIntY = !$useInt || ($py >= $iy0 && $py <= $iy1);
            for ($px = 0; $px < $w; $px += 2) {
                $idx = $rowOff + $px;
                $lum = $y[$idx];
                if ($inIntY && (!$useInt || ($px >= $ix0 && $px <= $ix1))) {
                    $lumaSamples[] = $lum;
                }
                if ($isColour && $lum >= 165.0) {
                    $rv = $r[$idx];
                    $gv = $g[$idx];
                    $bv = $b[$idx];
                    $maxC = max($rv, $gv, $bv);
                    $minC = min($rv, $gv, $bv);
                    $sat = $maxC > 0 ? (($maxC - $minC) / $maxC) : 0.0;
                    if ($sat <= 0.30) {
                        $bnR += $rv;
                        $bnG += $gv;
                        $bnB += $bv;
                        $bnCnt++;
                    }
                }
            }
        }

        if (count($lumaSamples) < 64) {
            return;
        }
        sort($lumaSamples);
        $cntS = count($lumaSamples);
        $p2 = $lumaSamples[max(0, (int)floor($cntS * 0.02))];
        $p98 = $lumaSamples[min($cntS - 1, (int)floor($cntS * 0.98))];

        $neutralCast = 0.0;
        $mR = 0.0;
        $mG = 0.0;
        $mB = 0.0;
        $mGray = 0.0;
        if ($bnCnt >= 48) {
            $mR = $bnR / $bnCnt;
            $mG = $bnG / $bnCnt;
            $mB = $bnB / $bnCnt;
            $mGray = 0.2126 * $mR + 0.7152 * $mG + 0.0722 * $mB;
            $neutralCast = max(abs($mR - $mGray), abs($mG - $mGray), abs($mB - $mGray));
        }

        $needsWb = $isColour && $neutralCast >= 7.0 && $mR > 1.0 && $mG > 1.0 && $mB > 1.0;
        $needsDehaze = ($p2 >= 34.0) && (($p98 - $p2) < 176.0);
        if (!$needsWb && !$needsDehaze) {
            return;
        }

        $n = $w * $h;
        $wfR = [];
        $wfG = [];
        $wfB = [];

        $gainR = $needsWb ? (1.0 + 0.92 * (min(1.26, max(0.78, $mGray / max(1.0, $mR))) - 1.0)) : 1.0;
        $gainG = $needsWb ? (1.0 + 0.92 * (min(1.26, max(0.78, $mGray / max(1.0, $mG))) - 1.0)) : 1.0;
        $gainB = $needsWb ? (1.0 + 0.92 * (min(1.26, max(0.78, $mGray / max(1.0, $mB))) - 1.0)) : 1.0;

        $shift = $needsDehaze ? min(36.0, max(0.0, ($p2 - 8.0) * 0.72)) : 0.0;
        $scale = $needsDehaze ? (248.0 / max(40.0, $p98 - $shift)) : 1.0;

        for ($i = 0; $i < $n; $i++) {
            $cr = min(255.0, $r[$i] * $gainR);
            $cg = min(255.0, $g[$i] * $gainG);
            $cb = min(255.0, $b[$i] * $gainB);
            if ($needsDehaze) {
                $sr = max(0.0, min(255.0, ($cr - $shift) * $scale));
                $sg = max(0.0, min(255.0, ($cg - $shift) * $scale));
                $sb = max(0.0, min(255.0, ($cb - $shift) * $scale));
                $cr = $cr * 0.36 + $sr * 0.64;
                $cg = $cg * 0.36 + $sg * 0.64;
                $cb = $cb * 0.36 + $sb * 0.64;
            }
            $wfR[$i] = $cr;
            $wfG[$i] = $cg;
            $wfB[$i] = $cb;
        }

        // Halo-free 3x3 unsharp mask using integral tables on wb/dehazed RGB channels
        $satR = $this->buildIntegralImage($wfR, $w, $h);
        $satG = $this->buildIntegralImage($wfG, $w, $h);
        $satB = $this->buildIntegralImage($wfB, $w, $h);

        for ($py = 0; $py < $h; $py++) {
            $rowOff = $py * $w;
            $y1 = max(0, $py - 1);
            $y2 = min($h - 1, $py + 1);
            for ($px = 0; $px < $w; $px++) {
                $idx = $rowOff + $px;
                $x1 = max(0, $px - 1);
                $x2 = min($w - 1, $px + 1);
                $area = (float)(($x2 - $x1 + 1) * ($y2 - $y1 + 1));
                $bR = $this->boxSum($satR, $w, $h, $x1, $y1, $x2, $y2) / $area;
                $bG = $this->boxSum($satG, $w, $h, $x1, $y1, $x2, $y2) / $area;
                $bB = $this->boxSum($satB, $w, $h, $x1, $y1, $x2, $y2) / $area;

                $dR = max(-22.0, min(22.0, $wfR[$idx] - $bR));
                $dG = max(-22.0, min(22.0, $wfG[$idx] - $bG));
                $dB = max(-22.0, min(22.0, $wfB[$idx] - $bB));

                $r[$idx] = max(0, min(255, (int)round($wfR[$idx] + 0.55 * $dR)));
                $g[$idx] = max(0, min(255, (int)round($wfG[$idx] + 0.55 * $dG)));
                $b[$idx] = max(0, min(255, (int)round($wfB[$idx] + 0.55 * $dB)));
                $y[$idx] = 0.2126 * $r[$idx] + 0.7152 * $g[$idx] + 0.0722 * $b[$idx];
            }
        }
    }

    /**
     * Post-colourisation calibration guard (per-face): ensures every face's skin ROI stays in lifelike
     * natural warm bounds (0.20 <= S <= 0.52, 12 deg <= H <= 38 deg) without tinting white/cream lace.
     *
     * @param array<int, int>   $r
     * @param array<int, int>   $g
     * @param array<int, int>   $b
     * @param array<int, float> $y
     * @param list<array{x: float, y: float, w: float, h: float}> $faceBoxes
     */
    private function calibrateNaturalSkinColourisation(
        array &$r,
        array &$g,
        array &$b,
        array &$y,
        int $w,
        int $h,
        array $faceBoxes,
        bool $wasMonochrome
    ): void {
        if ($faceBoxes === []) {
            return;
        }

        if ($wasMonochrome) {
            $satSum = 0.0;
            $samples = 0;
            foreach ($faceBoxes as $fb) {
                $x1 = max(0, (int)floor(($fb['x'] + $fb['w'] * 0.22) * $w));
                $x2 = min($w - 1, (int)ceil(($fb['x'] + $fb['w'] * 0.78) * $w));
                $y1 = max(0, (int)floor(($fb['y'] + $fb['h'] * 0.22) * $h));
                $y2 = min($h - 1, (int)ceil(($fb['y'] + $fb['h'] * 0.78) * $h));
                for ($py = $y1; $py <= $y2; $py += 2) {
                    $rowOff = $py * $w;
                    for ($px = $x1; $px <= $x2; $px += 2) {
                        $idx = $rowOff + $px;
                        if ($y[$idx] < 35.0 || $y[$idx] > 235.0) {
                            continue;
                        }
                        [, $sat] = $this->rgbToHueSat($r[$idx], $g[$idx], $b[$idx]);
                        $satSum += $sat;
                        $samples++;
                    }
                }
            }
            if ($samples > 0) {
                $meanSatAll = $satSum / $samples;
                if ($meanSatAll < 0.19) {
                    $fallbackR = $r;
                    $fallbackG = $g;
                    $fallbackB = $b;
                    $fallbackY = $y;
                    $this->applyDeterministicPortraitColourisation($fallbackR, $fallbackG, $fallbackB, $fallbackY, $w, $h, $faceBoxes);

                    $blend = min(1.0, max(0.55, (0.32 - $meanSatAll) / 0.30));
                    $n = $w * $h;
                    for ($i = 0; $i < $n; $i++) {
                        $r[$i] = max(0, min(255, (int)round($r[$i] * (1.0 - $blend) + $fallbackR[$i] * $blend)));
                        $g[$i] = max(0, min(255, (int)round($g[$i] * (1.0 - $blend) + $fallbackG[$i] * $blend)));
                        $b[$i] = max(0, min(255, (int)round($b[$i] * (1.0 - $blend) + $fallbackB[$i] * $blend)));
                        $y[$i] = 0.2126 * $r[$i] + 0.7152 * $g[$i] + 0.0722 * $b[$i];
                    }
                }
            }
        }

        // Per-face warm melanin skin calibration
        foreach ($faceBoxes as $fb) {
            $x1 = max(0, (int)floor(($fb['x'] + $fb['w'] * 0.22) * $w));
            $x2 = min($w - 1, (int)ceil(($fb['x'] + $fb['w'] * 0.78) * $w));
            $y1 = max(0, (int)floor(($fb['y'] + $fb['h'] * 0.22) * $h));
            $y2 = min($h - 1, (int)ceil(($fb['y'] + $fb['h'] * 0.78) * $h));

            $fSatSum = 0.0;
            $fCos = 0.0;
            $fSin = 0.0;
            $fCnt = 0;
            $warmCnt = 0;
            for ($py = $y1; $py <= $y2; $py += 2) {
                $rowOff = $py * $w;
                for ($px = $x1; $px <= $x2; $px += 2) {
                    $idx = $rowOff + $px;
                    if ($y[$idx] < 35.0 || $y[$idx] > 230.0) {
                        continue;
                    }
                    if ($r[$idx] >= ($g[$idx] - 6) && $r[$idx] >= ($b[$idx] + 8)) {
                        $warmCnt++;
                    }
                    [$hue, $sat] = $this->rgbToHueSat($r[$idx], $g[$idx], $b[$idx]);
                    $fSatSum += $sat;
                    if ($sat > 0.03) {
                        $rad = deg2rad($hue);
                        $fCos += cos($rad);
                        $fSin += sin($rad);
                    }
                    $fCnt++;
                }
            }
            if ($fCnt === 0) {
                continue;
            }
            $faceSat = $fSatSum / $fCnt;
            $faceHue = ($fCos !== 0.0 || $fSin !== 0.0) ? rad2deg(atan2($fSin, $fCos)) : 24.0;
            if ($faceHue < 0.0) {
                $faceHue += 360.0;
            }

            // Guard already-colour photos: never paint warm skin chroma onto cool/navy garments or glare false-positives
            if (!$wasMonochrome) {
                $warmFrac = $warmCnt / $fCnt;
                if ($warmFrac < 0.35 || ($faceHue >= 60.0 && $faceHue <= 315.0)) {
                    continue;
                }
            }

            $needsSat = $faceSat < 0.22 || $faceSat > 0.48;
            $needsHue = $faceHue < 14.0 || $faceHue > 36.0;
            if (!$needsSat && !$needsHue) {
                continue;
            }

            $targetHue = $needsHue ? 24.0 : max(18.0, min(30.0, $faceHue));
            $targetSat = $faceSat < 0.22 ? 0.34 : ($faceSat > 0.48 ? 0.38 : $faceSat);

            $cx = $fb['x'] + $fb['w'] * 0.5;
            $cy = $fb['y'] + $fb['h'] * 0.5;
            $rx = max(0.05, $fb['w'] * 0.46);
            $ry = max(0.06, $fb['h'] * 0.46);

            $ex1 = max(0, (int)floor(($cx - $rx * 1.05) * $w));
            $ex2 = min($w - 1, (int)ceil(($cx + $rx * 1.05) * $w));
            $ey1 = max(0, (int)floor(($cy - $ry * 1.05) * $h));
            $ey2 = min($h - 1, (int)ceil(($cy + $ry * 1.05) * $h));

            for ($py = $ey1; $py <= $ey2; $py++) {
                $ny = $py / max(1, $h);
                $dy = ($ny - $cy) / $ry;
                $dy2 = $dy * $dy;
                $rowOff = $py * $w;
                for ($px = $ex1; $px <= $ex2; $px++) {
                    $nx = $px / max(1, $w);
                    $dx = ($nx - $cx) / $rx;
                    $d2 = ($dx * $dx) + $dy2;
                    if ($d2 > 1.05) {
                        continue;
                    }
                    $idx = $rowOff + $px;
                    $lum = $y[$idx];
                    if ($lum < 35.0 || $lum > 228.0) {
                        continue;
                    }
                    $minC = min($r[$idx], $g[$idx], $b[$idx]);
                    $maxC = max($r[$idx], $g[$idx], $b[$idx]);
                    if ($minC > 185 && ($maxC - $minC) < 18) {
                        continue;
                    }
                    if (!$wasMonochrome && $r[$idx] < ($b[$idx] + 6)) {
                        continue;
                    }
                    [$sr, $sg, $sb] = $this->colouriseLuminancePreserving($lum / 255.0, $targetHue, $targetSat);
                    $wb = min(0.90, max(0.0, exp(-$d2 * 1.15) * 0.90));
                    $r[$idx] = max(0, min(255, (int)round($r[$idx] * (1.0 - $wb) + $sr * $wb)));
                    $g[$idx] = max(0, min(255, (int)round($g[$idx] * (1.0 - $wb) + $sg * $wb)));
                    $b[$idx] = max(0, min(255, (int)round($b[$idx] * (1.0 - $wb) + $sb * $wb)));
                    $y[$idx] = 0.2126 * $r[$idx] + 0.7152 * $g[$idx] + 0.0722 * $b[$idx];
                }
            }
        }
    }

    /**
     * Strict Rec.709 neutral monochrome conversion with balanced archival contrast (guarantees S = 0.00 <= 0.06).
     *
     * @param array<int, int>   $r
     * @param array<int, int>   $g
     * @param array<int, int>   $b
     * @param array<int, float> $y
     */
    private function applyStrictClassicMonochrome(array &$r, array &$g, array &$b, array &$y, int $w, int $h): void
    {
        $n = $w * $h;
        for ($i = 0; $i < $n; $i++) {
            $lum = max(0, min(255, (int)round(0.2126 * $r[$i] + 0.7152 * $g[$i] + 0.0722 * $b[$i])));
            $r[$i] = $lum;
            $g[$i] = $lum;
            $b[$i] = $lum;
            $y[$i] = (float)$lum;
        }
    }

    /**
     * Combine pixel-locked restored luminance Y with neural Gemini colour chroma (Cb, Cr).
     *
     * @param array<int, float> $baseY
     * @param array<int, int>   $srcR
     * @param array<int, int>   $srcG
     * @param array<int, int>   $srcB
     * @param array<int, int>   $outR
     * @param array<int, int>   $outG
     * @param array<int, int>   $outB
     * @param array<int, float> $outY
     */
    private function applyChromaTransfer(
        array $baseY,
        array $srcR,
        array $srcG,
        array $srcB,
        array &$outR,
        array &$outG,
        array &$outB,
        array &$outY,
        int $w,
        int $h
    ): void {
        $n = $w * $h;
        for ($i = 0; $i < $n; $i++) {
            $sy = 0.2126 * $srcR[$i] + 0.7152 * $srcG[$i] + 0.0722 * $srcB[$i];
            $cb = ($srcB[$i] - $sy) / 1.8556;
            $cr = ($srcR[$i] - $sy) / 1.5748;

            $ly = $baseY[$i];
            $nr = (int)round($ly + 1.5748 * $cr);
            $ng = (int)round($ly - 0.1873 * $cb - 0.4681 * $cr);
            $nb = (int)round($ly + 1.8556 * $cb);

            $outR[$i] = max(0, min(255, $nr));
            $outG[$i] = max(0, min(255, $ng));
            $outB[$i] = max(0, min(255, $nb));
            $outY[$i] = 0.2126 * $outR[$i] + 0.7152 * $outG[$i] + 0.0722 * $outB[$i];
        }
    }

    /**
     * Convert target (Hue deg, Saturation 0..1) into RGB matching exact Rec.709 luminance L (0..1).
     *
     * @return array{0: int, 1: int, 2: int}
     */
    private function colouriseLuminancePreserving(float $targetL, float $hueDeg, float $sat): array
    {
        $l = max(0.0, min(1.0, $targetL));
        $s = max(0.0, min(0.85, $sat));
        $h = fmod($hueDeg, 360.0);
        if ($h < 0.0) {
            $h += 360.0;
        }

        $sector = $h / 60.0;
        $i = (int)floor($sector);
        $f = $sector - $i;
        $p = 1.0 - $s;
        $q = 1.0 - ($s * $f);
        $t = 1.0 - ($s * (1.0 - $f));

        [$r0, $g0, $b0] = match ($i % 6) {
            0 => [1.0, $t, $p],
            1 => [$q, 1.0, $p],
            2 => [$p, 1.0, $t],
            3 => [$p, $q, 1.0],
            4 => [$t, $p, 1.0],
            default => [1.0, $p, $q],
        };

        $y0 = max(0.05, 0.2126 * $r0 + 0.7152 * $g0 + 0.0722 * $b0);
        $v = $l / $y0;

        if ($v <= 1.0) {
            return [
                max(0, min(255, (int)round($r0 * $v * 255.0))),
                max(0, min(255, (int)round($g0 * $v * 255.0))),
                max(0, min(255, (int)round($b0 * $v * 255.0))),
            ];
        }

        // Preserve exact luminance above max chroma cone by softly lifting toward white
        $excess = min(1.0, ($l - $y0) / max(0.01, 1.0 - $y0));
        $r1 = $r0 + (1.0 - $r0) * $excess;
        $g1 = $g0 + (1.0 - $g0) * $excess;
        $b1 = $b0 + (1.0 - $b0) * $excess;

        return [
            max(0, min(255, (int)round($r1 * 255.0))),
            max(0, min(255, (int)round($g1 * 255.0))),
            max(0, min(255, (int)round($b1 * 255.0))),
        ];
    }

    /**
     * @return array{0: float, 1: float}
     */
    private function rgbToHueSat(int $r, int $g, int $b): array
    {
        $maxC = max($r, $g, $b);
        $minC = min($r, $g, $b);
        $delta = $maxC - $minC;
        if ($maxC === 0 || $delta === 0) {
            return [0.0, 0.0];
        }
        $sat = $delta / (float)$maxC;
        if ($maxC === $r) {
            $hue = 60.0 * fmod((($g - $b) / (float)$delta), 6.0);
        } elseif ($maxC === $g) {
            $hue = 60.0 * ((($b - $r) / (float)$delta) + 2.0);
        } else {
            $hue = 60.0 * ((($r - $g) / (float)$delta) + 4.0);
        }
        if ($hue < 0.0) {
            $hue += 360.0;
        }
        return [$hue, $sat];
    }

    /**
     * Compute global luminance SSIM and contrast-invariant structural correlation on undamaged pixels.
     *
     * @param array<int, float> $yA
     * @param array<int, float> $yB
     * @param array<int, bool>  $defectMask
     * @return array{0: float, 1: float}
     */
    private function computeUndamagedStructuralMetrics(array $yA, array $yB, array $defectMask, int $w, int $h): array
    {
        $sumA = 0.0;
        $sumB = 0.0;
        $cnt = 0;

        for ($py = 0; $py < $h; $py += 2) {
            $rowOff = $py * $w;
            for ($px = 0; $px < $w; $px += 2) {
                $idx = $rowOff + $px;
                if ($defectMask[$idx]) {
                    continue;
                }
                $sumA += $yA[$idx];
                $sumB += $yB[$idx];
                $cnt++;
            }
        }

        if ($cnt < 16) {
            return [0.0, 0.0];
        }

        $muA = $sumA / $cnt;
        $muB = $sumB / $cnt;
        $varA = 0.0;
        $varB = 0.0;
        $cov = 0.0;

        for ($py = 0; $py < $h; $py += 2) {
            $rowOff = $py * $w;
            for ($px = 0; $px < $w; $px += 2) {
                $idx = $rowOff + $px;
                if ($defectMask[$idx]) {
                    continue;
                }
                $da = $yA[$idx] - $muA;
                $db = $yB[$idx] - $muB;
                $varA += $da * $da;
                $varB += $db * $db;
                $cov += $da * $db;
            }
        }

        $varA /= $cnt;
        $varB /= $cnt;
        $cov /= $cnt;

        $c1 = (0.01 * 255.0) ** 2;
        $c2 = (0.03 * 255.0) ** 2;

        $num = (2.0 * $muA * $muB + $c1) * (2.0 * $cov + $c2);
        $den = ($muA * $muA + $muB * $muB + $c1) * ($varA + $varB + $c2);
        $ssim = $den > 0.0 ? ($num / $den) : 0.0;
        $corr = ($varA > 1e-6 && $varB > 1e-6) ? ($cov / (sqrt($varA * $varB) + 1e-8)) : 0.0;

        return [$ssim, $corr];
    }

    private function hasFalApiKey(): bool
    {
        return LivingMotionMediaPrimitives::readEnv('FAL_KEY') !== '';
    }

    private function hasReplicateApiKey(): bool
    {
        return LivingMotionMediaPrimitives::readEnv('REPLICATE_API_TOKEN') !== '';
    }

    private function hasGeminiApiKey(): bool
    {
        return LivingMotionMediaPrimitives::readEnv('GEMINI_API_KEY') !== ''
            || LivingMotionMediaPrimitives::readEnv('GOOGLE_AI_STUDIO_API_KEY') !== '';
    }

    private function hasAnyNeuralRestoreProvider(): bool
    {
        return $this->hasFalApiKey()
            || $this->hasReplicateApiKey()
            || $this->hasGeminiApiKey();
    }

    /**
     * Strict host allowlist for remote neural restoration image downloads (blocks SSRF/redirects/IP literals).
     */
    public static function isTrustedNeuralOutputUrl(string $url, string $provider): bool
    {
        $trimmed = trim($url);
        if ($trimmed === '' || strlen($trimmed) > 8192 || str_contains($trimmed, "\0")) {
            return false;
        }
        if (preg_match('#^data:image/(?:png|jpeg|jpg|webp);base64,[A-Za-z0-9+/=]+$#i', $trimmed) === 1) {
            return true;
        }

        $parts = @parse_url($trimmed);
        if (!is_array($parts)) {
            return false;
        }
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        $host = strtolower((string)($parts['host'] ?? ''));
        $path = (string)($parts['path'] ?? '');
        if ($scheme !== 'https' || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        if (isset($parts['port']) && (int)$parts['port'] !== 443) {
            return false;
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return false;
        }

        if ($provider === 'fal') {
            if ($host === 'fal.media' || str_ends_with($host, '.fal.media') || $host === 'fal.ai' || str_ends_with($host, '.fal.ai')) {
                return true;
            }
            if ($host === 'storage.googleapis.com' && (str_starts_with($path, '/falserverless/') || str_starts_with($path, '/fal-'))) {
                return true;
            }
            return false;
        }

        if ($provider === 'replicate') {
            return $host === 'replicate.delivery' || str_ends_with($host, '.replicate.delivery');
        }

        return false;
    }

    /**
     * Orchestrate Option A archival neural restoration: Fal.ai -> Replicate -> Gemini (with HERITAGE_RESTORE_PROVIDER override).
     *
     * @return array{bytes: ?string, provider: ?string}
     */
    private function callNeuralArchivalRestore(string $jpegBytes, bool $colourise): array
    {
        $preferred = strtolower(trim(LivingMotionMediaPrimitives::readEnv('HERITAGE_RESTORE_PROVIDER')));
        $explicitProvider = in_array($preferred, ['fal', 'replicate', 'gemini'], true) ? $preferred : null;

        if ($explicitProvider === null || $explicitProvider === 'fal') {
            if ($this->hasFalApiKey()) {
                $falBytes = $this->callFalArchivalRestore($jpegBytes, $colourise);
                if ($falBytes !== null) {
                    return ['bytes' => $falBytes, 'provider' => 'fal'];
                }
            }
        }

        if ($explicitProvider === null || $explicitProvider === 'replicate') {
            if ($this->hasReplicateApiKey()) {
                $repBytes = $this->callReplicateArchivalRestore($jpegBytes, $colourise);
                if ($repBytes !== null) {
                    return ['bytes' => $repBytes, 'provider' => 'replicate'];
                }
            }
        }

        $allowTransportGeminiFallback = ($this->httpTransport !== null && !$this->hasFalApiKey() && !$this->hasReplicateApiKey() && $explicitProvider === null);
        if ($explicitProvider === null || $explicitProvider === 'gemini') {
            if ($this->hasGeminiApiKey() || $allowTransportGeminiFallback) {
                $gemBytes = $this->callGeminiArchivalRestore($jpegBytes, $colourise);
                if ($gemBytes !== null) {
                    return ['bytes' => $gemBytes, 'provider' => 'gemini'];
                }
            }
        }

        return ['bytes' => null, 'provider' => null];
    }

    private function callFalArchivalRestore(string $jpegBytes, bool $colourise): ?string
    {
        $falKey = LivingMotionMediaPrimitives::readEnv('FAL_KEY');
        if ($falKey === '') {
            return null;
        }

        $envModel = trim(LivingMotionMediaPrimitives::readEnv('FAL_RESTORE_MODEL'));
        $model = ($envModel !== '' && preg_match('#^[a-z0-9][a-z0-9._/-]{2,120}$#i', $envModel) === 1 && !str_contains($envModel, '..'))
            ? $envModel
            : self::DEFAULT_FAL_RESTORE_MODEL;

        $endpoint = 'https://fal.run/' . ltrim($model, '/');
        $body = [
            'image_url'     => 'data:image/jpeg;base64,' . base64_encode($jpegBytes),
            'output_format' => 'png',
        ];
        $lowerModel = strtolower($model);
        if (str_contains($lowerModel, 'kontext') || str_contains($lowerModel, 'flux')) {
            $body['prompt'] = $this->buildNeuralRestorePrompt($colourise);
            $body['guidance_scale'] = 3.5;
        }

        $payload = json_encode($body, JSON_UNESCAPED_SLASHES);
        if (!is_string($payload)) {
            return null;
        }

        $resp = $this->httpPostJson($endpoint, [
            'Content-Type: application/json',
            'Authorization: Key ' . $falKey,
        ], $payload, 35);

        if ($resp['code'] < 200 || $resp['code'] >= 300 || $resp['body'] === '') {
            $errDecoded = $resp['body'] !== '' ? json_decode($resp['body'], true) : null;
            $errMsg = is_array($errDecoded)
                ? (string)($errDecoded['detail'] ?? ($errDecoded['error']['message'] ?? ($errDecoded['message'] ?? $resp['body'])))
                : ($resp['body'] !== '' ? $resp['body'] : 'empty_response_body');
            $cleanErr = mb_substr(preg_replace('/\s+/', ' ', trim($errMsg)) ?? $errMsg, 0, 220);
            $this->lastNeuralError = sprintf('fal %s HTTP %d: %s', $model, $resp['code'], $cleanErr);
            if ($this->httpTransport === null) {
                error_log(sprintf('[HeritagePhotoRestoreService::callFalArchivalRestore] %s', $this->lastNeuralError));
            }
            $this->lastNeuralFallbackReason = in_array($resp['code'], [402, 429], true)
                ? 'fal_quota_exceeded'
                : 'fal_unavailable';
            return null;
        }

        $decoded = json_decode($resp['body'], true);
        if (!is_array($decoded)) {
            $this->lastNeuralFallbackReason = 'fal_unavailable';
            return null;
        }

        $outUrl = '';
        if (isset($decoded['images'][0]['url']) && is_string($decoded['images'][0]['url'])) {
            $outUrl = $decoded['images'][0]['url'];
        } elseif (isset($decoded['image']['url']) && is_string($decoded['image']['url'])) {
            $outUrl = $decoded['image']['url'];
        }

        if ($outUrl === '') {
            $this->lastNeuralError = sprintf('fal %s returned no image url', $model);
            $this->lastNeuralFallbackReason = 'fal_unavailable';
            return null;
        }

        $imgBytes = $this->fetchNeuralOutputImageBytes($outUrl, 'fal', 20);
        if ($imgBytes === null) {
            $this->lastNeuralError = sprintf('fal %s output image failed validation or download', $model);
            $this->lastNeuralFallbackReason = 'fal_unavailable';
            return null;
        }

        $this->lastNeuralFallbackReason = null;
        return $imgBytes;
    }

    private function callReplicateArchivalRestore(string $jpegBytes, bool $colourise): ?string
    {
        $repKey = LivingMotionMediaPrimitives::readEnv('REPLICATE_API_TOKEN');
        if ($repKey === '') {
            return null;
        }

        $envModel = trim(LivingMotionMediaPrimitives::readEnv('REPLICATE_RESTORE_MODEL'));
        $model = ($envModel !== '' && preg_match('#^[a-z0-9][a-z0-9._-]*/[a-z0-9][a-z0-9._-]*$#i', $envModel) === 1 && !str_contains($envModel, '..'))
            ? $envModel
            : self::DEFAULT_REPLICATE_RESTORE_MODEL;

        $dataUri = 'data:image/jpeg;base64,' . base64_encode($jpegBytes);
        $lowerModel = strtolower($model);
        if (str_contains($lowerModel, 'codeformer')) {
            $input = [
                'image'              => $dataUri,
                'codeformer_fidelity' => 0.78,
                'upscale'            => 1,
                'face_upsample'      => true,
                'background_enhance' => true,
            ];
        } else {
            $input = [
                'input_image'   => $dataUri,
                'output_format' => 'png',
            ];
            if ($colourise && str_contains($lowerModel, 'restore-image')) {
                $input['safety_tolerance'] = 2;
            }
        }

        $payload = json_encode(['input' => $input], JSON_UNESCAPED_SLASHES);
        if (!is_string($payload)) {
            return null;
        }

        $endpoint = 'https://api.replicate.com/v1/models/' . $model . '/predictions';
        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $repKey,
            'Prefer: wait=30',
        ];
        $resp = $this->httpPostJson($endpoint, $headers, $payload, 35);
        if ($resp['code'] < 200 || $resp['code'] >= 300 || $resp['body'] === '') {
            $errDecoded = $resp['body'] !== '' ? json_decode($resp['body'], true) : null;
            $errMsg = is_array($errDecoded)
                ? (string)($errDecoded['detail'] ?? ($errDecoded['error'] ?? $resp['body']))
                : ($resp['body'] !== '' ? $resp['body'] : 'empty_response_body');
            $cleanErr = mb_substr(preg_replace('/\s+/', ' ', trim($errMsg)) ?? $errMsg, 0, 220);
            $this->lastNeuralError = sprintf('replicate %s HTTP %d: %s', $model, $resp['code'], $cleanErr);
            if ($this->httpTransport === null) {
                error_log(sprintf('[HeritagePhotoRestoreService::callReplicateArchivalRestore] %s', $this->lastNeuralError));
            }
            $this->lastNeuralFallbackReason = in_array($resp['code'], [402, 429], true)
                ? 'replicate_quota_exceeded'
                : 'replicate_unavailable';
            return null;
        }

        $decoded = json_decode($resp['body'], true);
        if (!is_array($decoded)) {
            $this->lastNeuralFallbackReason = 'replicate_unavailable';
            return null;
        }

        $status = strtolower((string)($decoded['status'] ?? ''));
        $pollUrl = is_string($decoded['urls']['get'] ?? null) ? (string)$decoded['urls']['get'] : '';
        $polls = 0;
        while (
            in_array($status, ['starting', 'processing'], true)
            && str_starts_with($pollUrl, 'https://api.replicate.com/v1/predictions/')
            && $polls < 4
        ) {
            if ($this->httpTransport === null) {
                usleep(1500 * 1000);
            }
            $pollResp = $this->httpGetBinary($pollUrl, [
                'Authorization: Bearer ' . $repKey,
                'Accept: application/json',
            ], 12, 1048576);
            $polls++;
            if ($pollResp['code'] < 200 || $pollResp['code'] >= 300 || $pollResp['body'] === '') {
                break;
            }
            $pollDecoded = json_decode($pollResp['body'], true);
            if (!is_array($pollDecoded)) {
                break;
            }
            $decoded = $pollDecoded;
            $status = strtolower((string)($decoded['status'] ?? ''));
        }

        if ($status !== 'succeeded') {
            $this->lastNeuralError = sprintf('replicate %s ended with status=%s', $model, $status !== '' ? $status : 'unknown');
            $this->lastNeuralFallbackReason = 'replicate_unavailable';
            return null;
        }

        $outRaw = $decoded['output'] ?? null;
        $outUrl = '';
        if (is_string($outRaw)) {
            $outUrl = $outRaw;
        } elseif (is_array($outRaw) && isset($outRaw[0]) && is_string($outRaw[0])) {
            $outUrl = $outRaw[0];
        }

        if ($outUrl === '') {
            $this->lastNeuralError = sprintf('replicate %s returned empty output', $model);
            $this->lastNeuralFallbackReason = 'replicate_unavailable';
            return null;
        }

        $imgBytes = $this->fetchNeuralOutputImageBytes($outUrl, 'replicate', 20);
        if ($imgBytes === null) {
            $this->lastNeuralError = sprintf('replicate %s output image failed validation or download', $model);
            $this->lastNeuralFallbackReason = 'replicate_unavailable';
            return null;
        }

        $this->lastNeuralFallbackReason = null;
        return $imgBytes;
    }

    private function fetchNeuralOutputImageBytes(string $urlOrDataUri, string $provider, int $timeoutSec = 20): ?string
    {
        if (!self::isTrustedNeuralOutputUrl($urlOrDataUri, $provider)) {
            return null;
        }

        $rawBytes = '';
        if (preg_match('#^data:image/(?:png|jpeg|jpg|webp);base64,([A-Za-z0-9+/=]+)$#i', trim($urlOrDataUri), $m) === 1) {
            $decoded = base64_decode($m[1], true);
            if (!is_string($decoded)) {
                return null;
            }
            $rawBytes = $decoded;
        } else {
            $resp = $this->httpGetBinary($urlOrDataUri, [
                'Accept: image/png,image/jpeg,image/webp,*/*',
            ], $timeoutSec, 12582912);
            if ($resp['code'] < 200 || $resp['code'] >= 300 || $resp['body'] === '') {
                return null;
            }
            $rawBytes = $resp['body'];
        }

        $len = strlen($rawBytes);
        if ($len < 64 || $len > 12582912) {
            return null;
        }

        $isPng = str_starts_with($rawBytes, "\x89PNG\r\n\x1a\n");
        $isJpeg = str_starts_with($rawBytes, "\xFF\xD8\xFF");
        $isWebp = (strlen($rawBytes) >= 12 && str_starts_with($rawBytes, 'RIFF') && substr($rawBytes, 8, 4) === 'WEBP');
        if (!$isPng && !$isJpeg && !$isWebp) {
            return null;
        }

        return $rawBytes;
    }

    private function buildNeuralRestorePrompt(bool $colourise): string
    {
        if ($colourise) {
            return 'Act as a master archival photo restorer. Completely inpaint and erase ALL physical damage and foreign marks: remove any blue or red ink marks, pen/marker stains, smudges near waists/shirts, eliminate all milky glass reflection glare and haze in the upper background, and remove all dust speckles, scratches, fold creases, and print grain. '
                . 'Crop out any white, grey, or wooden border strips around the edges so the photograph fills 100% of the frame edge-to-edge while keeping all subjects completely uncropped from head to hem. '
                . 'Re-render as a crisp, clean, studio-developed colour photograph with deep true blacks (dark trousers, dark hair, rich background shadows), sharp natural eyes and facial features, crisp clothing weaves (striped shirts, ankara/lace dress patterns), and warm, natural melanin skin tones (zero grey/ashy or orange cast) while preserving 100% of every person\'s exact facial bone structure, identity, and expressions. Output only the clean photograph.';
        }

        return 'Act as a master archival photo restorer. Completely inpaint and erase ALL physical damage and foreign marks: remove any ink marks, smudges, glass reflections, milky flash glare, dust speckles, fold creases, scratches, and vintage paper grain. '
            . 'Crop out any white, grey, or wooden border strips around the edges so the photograph fills 100% of the frame edge-to-edge while keeping all subjects completely uncropped from head to hem. '
            . 'Re-render as a crisp, clean, museum-grade neutral black-and-white photograph with zero colour tint or sepia cast, deep true blacks, sharp eyes and facial features, crisp fabric patterns, and balanced studio contrast while preserving 100% of every person\'s exact facial bone structure, identity, and expressions. Output only the clean monochrome photograph.';
    }

    /**
     * Call Gemini 2.5 Flash Image (with Gemini 3.1 Flash Image & Pro fallbacks) for museum-grade archival restoration.
     */
    private function callGeminiArchivalRestore(string $jpegBytes, bool $colourise): ?string
    {
        $apiKey = LivingMotionMediaPrimitives::readEnv('GEMINI_API_KEY');
        if ($apiKey === '') {
            $apiKey = LivingMotionMediaPrimitives::readEnv('GOOGLE_AI_STUDIO_API_KEY');
        }
        if ($apiKey === '' && $this->httpTransport === null) {
            return null;
        }

        $prompt = $this->buildNeuralRestorePrompt($colourise);

        $payload = json_encode([
            'contents' => [
                [
                    'role'  => 'user',
                    'parts' => [
                        ['text' => $prompt],
                        [
                            'inlineData' => [
                                'mimeType' => 'image/jpeg',
                                'data'     => base64_encode($jpegBytes),
                            ],
                        ],
                    ],
                ],
            ],
            'generationConfig' => [
                'responseModalities' => ['IMAGE'],
            ],
        ], JSON_UNESCAPED_SLASHES);

        if (!is_string($payload)) {
            return null;
        }

        $headers = [
            'Content-Type: application/json',
            'x-goog-api-key: ' . $apiKey,
        ];

        $models = [
            ['model' => 'gemini-2.5-flash-image', 'timeout' => 28],
            ['model' => 'gemini-3.1-flash-image', 'timeout' => 32],
            ['model' => 'gemini-3-pro-image',     'timeout' => 36],
        ];

        $testedMockModels = [];
        foreach ($models as $cfg) {
            if ($this->httpTransport !== null) {
                if (isset($testedMockModels[$cfg['model']])) {
                    continue;
                }
                $testedMockModels[$cfg['model']] = true;
            }

            $endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . $cfg['model'] . ':generateContent';
            $resp = $this->httpPostJson($endpoint, $headers, $payload, $cfg['timeout']);
            if ($resp['code'] < 200 || $resp['code'] >= 300 || $resp['body'] === '') {
                $errDecoded = $resp['body'] !== '' ? json_decode($resp['body'], true) : null;
                $errMsg = is_array($errDecoded)
                    ? (string)($errDecoded['error']['message'] ?? $resp['body'])
                    : ($resp['body'] !== '' ? $resp['body'] : 'empty_response_body');
                $cleanErr = mb_substr(preg_replace('/\s+/', ' ', trim($errMsg)) ?? $errMsg, 0, 220);
                $this->lastNeuralError = sprintf('%s HTTP %d: %s', $cfg['model'], $resp['code'], $cleanErr);
                if ($this->httpTransport === null) {
                    error_log(sprintf('[HeritagePhotoRestoreService::callGeminiArchivalRestore] %s', $this->lastNeuralError));
                }
                if ($resp['code'] === 429) {
                    $lowerBody = strtolower($resp['body']);
                    if (
                        str_contains($lowerBody, 'spending cap')
                        || str_contains($lowerBody, 'resource_exhausted')
                        || str_contains($lowerBody, 'quota')
                    ) {
                        $this->lastNeuralFallbackReason = 'gemini_quota_exceeded';
                        break;
                    }
                    $this->lastNeuralFallbackReason = 'gemini_rate_limited';
                    usleep(600 * 1000);
                }
                continue;
            }

            $decoded = json_decode($resp['body'], true);
            if (!is_array($decoded)) {
                if ($this->httpTransport === null) {
                    error_log(sprintf('[HeritagePhotoRestoreService::callGeminiArchivalRestore] model=%s http=%d invalid_json', $cfg['model'], $resp['code']));
                }
                continue;
            }

            $parts = $decoded['candidates'][0]['content']['parts'] ?? null;
            if (!is_array($parts)) {
                if ($this->httpTransport === null) {
                    error_log(sprintf('[HeritagePhotoRestoreService::callGeminiArchivalRestore] model=%s http=%d no_parts', $cfg['model'], $resp['code']));
                }
                continue;
            }

            foreach ($parts as $part) {
                if (!is_array($part)) {
                    continue;
                }
                $inline = $part['inlineData'] ?? $part['inline_data'] ?? null;
                $b64 = is_array($inline) ? ($inline['data'] ?? null) : null;
                if (is_string($b64) && $b64 !== '') {
                    $imgBytes = base64_decode($b64, true);
                    if (is_string($imgBytes) && strlen($imgBytes) >= 64) {
                        $this->lastNeuralFallbackReason = null;
                        return $imgBytes;
                    }
                }
            }

            if ($this->httpTransport === null) {
                error_log(sprintf('[HeritagePhotoRestoreService::callGeminiArchivalRestore] model=%s http=%d no_image', $cfg['model'], $resp['code']));
            }
        }

        if ($this->lastNeuralFallbackReason === null) {
            $this->lastNeuralFallbackReason = 'gemini_unavailable';
        }
        return null;
    }

    /**
     * @param list<string> $headers
     * @return array{code: int, body: string}
     */
    private function httpPostJson(string $url, array $headers, string $body, int $timeoutSec): array
    {
        if ($this->httpTransport !== null) {
            return ($this->httpTransport)($url, $headers, $body, $timeoutSec);
        }

        $ch = curl_init($url);
        if ($ch === false) {
            return ['code' => 0, 'body' => ''];
        }
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeoutSec,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_POSTFIELDS     => $body,
        ]);
        $respBody = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        unset($ch);

        return [
            'code' => $code,
            'body' => is_string($respBody) ? $respBody : '',
        ];
    }

    /**
     * Bounded HTTPS-only GET helper (no redirects) for downloading trusted CDN neural outputs & polling predictions.
     *
     * @param list<string> $headers
     * @return array{code: int, body: string}
     */
    private function httpGetBinary(string $url, array $headers, int $timeoutSec, int $maxBytes = 12582912): array
    {
        if ($this->httpTransport !== null) {
            return ($this->httpTransport)($url, $headers, '', $timeoutSec);
        }

        $ch = curl_init($url);
        if ($ch === false) {
            return ['code' => 0, 'body' => ''];
        }

        $buffer = '';
        $overflow = false;
        curl_setopt_array($ch, [
            CURLOPT_HTTPGET        => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
            CURLOPT_TIMEOUT        => $timeoutSec,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_WRITEFUNCTION  => static function ($curl, string $chunk) use (&$buffer, &$overflow, $maxBytes): int {
                $len = strlen($chunk);
                if (strlen($buffer) + $len > $maxBytes) {
                    $overflow = true;
                    return 0;
                }
                $buffer .= $chunk;
                return $len;
            },
        ]);
        $ok = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        unset($ch);

        if ($ok === false || $overflow) {
            return ['code' => 0, 'body' => ''];
        }

        return [
            'code' => $code,
            'body' => $buffer,
        ];
    }

    /**
     * Build 2D summed-area table (integral image) for O(1) multi-scale box & ring means.
     *
     * @param array<int, float> $vals
     * @return array<int, float>
     */
    private function buildIntegralImage(array $vals, int $w, int $h): array
    {
        $stride = $w + 1;
        $sat = array_fill(0, ($h + 1) * $stride, 0.0);

        for ($py = 0; $py < $h; $py++) {
            $rowSum = 0.0;
            $srcRow = $py * $w;
            $dstRow = ($py + 1) * $stride;
            $prevRow = $py * $stride;
            for ($px = 0; $px < $w; $px++) {
                $rowSum += $vals[$srcRow + $px];
                $sat[$dstRow + $px + 1] = $sat[$prevRow + $px + 1] + $rowSum;
            }
        }

        return $sat;
    }

    /**
     * @param array<int, float> $sat
     */
    private function boxSum(array $sat, int $w, int $h, int $x1, int $y1, int $x2, int $y2): float
    {
        $cx1 = max(0, min($w - 1, $x1));
        $cy1 = max(0, min($h - 1, $y1));
        $cx2 = max(0, min($w - 1, $x2));
        $cy2 = max(0, min($h - 1, $y2));
        if ($cx2 < $cx1 || $cy2 < $cy1) {
            return 0.0;
        }
        $stride = $w + 1;
        return $sat[($cy2 + 1) * $stride + ($cx2 + 1)]
            - $sat[$cy1 * $stride + ($cx2 + 1)]
            - $sat[($cy2 + 1) * $stride + $cx1]
            + $sat[$cy1 * $stride + $cx1];
    }

    /**
     * @param array<int, float> $sat
     */
    private function boxMean(array $sat, int $w, int $h, int $x1, int $y1, int $x2, int $y2): float
    {
        $cx1 = max(0, min($w - 1, $x1));
        $cy1 = max(0, min($h - 1, $y1));
        $cx2 = max(0, min($w - 1, $x2));
        $cy2 = max(0, min($h - 1, $y2));
        $area = ($cx2 - $cx1 + 1) * ($cy2 - $cy1 + 1);
        if ($area <= 0) {
            return 0.0;
        }
        return $this->boxSum($sat, $w, $h, $cx1, $cy1, $cx2, $cy2) / (float)$area;
    }

    /**
     * Compute mean luminance in hollow square ring rIn < max(|dx|,|dy|) <= rOut in O(1).
     *
     * @param array<int, float> $sat
     */
    private function ringMean(array $sat, int $w, int $h, int $cx, int $cy, int $rIn, int $rOut): float
    {
        $ox1 = max(0, $cx - $rOut);
        $oy1 = max(0, $cy - $rOut);
        $ox2 = min($w - 1, $cx + $rOut);
        $oy2 = min($h - 1, $cy + $rOut);
        $outerArea = ($ox2 - $ox1 + 1) * ($oy2 - $oy1 + 1);
        $outerSum = $this->boxSum($sat, $w, $h, $ox1, $oy1, $ox2, $oy2);

        $ix1 = max(0, $cx - $rIn);
        $iy1 = max(0, $cy - $rIn);
        $ix2 = min($w - 1, $cx + $rIn);
        $iy2 = min($h - 1, $cy + $rIn);
        $innerArea = ($ix2 - $ix1 + 1) * ($iy2 - $iy1 + 1);
        $innerSum = $this->boxSum($sat, $w, $h, $ix1, $iy1, $ix2, $iy2);

        $ringArea = $outerArea - $innerArea;
        if ($ringArea <= 0) {
            return $outerArea > 0 ? ($outerSum / (float)$outerArea) : 0.0;
        }
        return ($outerSum - $innerSum) / (float)$ringArea;
    }

    /**
     * @param array<int, int> $r
     * @param array<int, int> $g
     * @param array<int, int> $b
     */
    private function buildGdFromRgb(array $r, array $g, array $b, int $w, int $h): GdImage
    {
        $img = imagecreatetruecolor(max(1, $w), max(1, $h));
        if (!$img instanceof GdImage) {
            throw new RuntimeException('Unable to allocate restored photograph canvas.');
        }

        for ($py = 0; $py < $h; $py++) {
            $rowOff = $py * $w;
            for ($px = 0; $px < $w; $px++) {
                $idx = $rowOff + $px;
                $col = (($r[$idx] & 0xFF) << 16) | (($g[$idx] & 0xFF) << 8) | ($b[$idx] & 0xFF);
                imagesetpixel($img, $px, $py, $col);
            }
        }

        return $img;
    }

    private function encodeGdToJpeg(GdImage $img, int $quality = 92): string
    {
        ob_start();
        imagejpeg($img, null, $quality);
        $bytes = ob_get_clean();
        if (!is_string($bytes) || $bytes === '') {
            throw new RuntimeException('Unable to encode normalised snapshot JPEG.');
        }
        return $bytes;
    }

    private function encodeGdToPng(GdImage $img): string
    {
        ob_start();
        imagepng($img, null, 6);
        $bytes = ob_get_clean();
        if (!is_string($bytes) || $bytes === '') {
            throw new RuntimeException('Unable to encode restored heritage PNG.');
        }
        return $bytes;
    }
}
