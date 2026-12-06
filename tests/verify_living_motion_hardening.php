<?php

declare(strict_types=1);

putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = 'testing';

require_once __DIR__ . '/../vendor/autoload.php';

use App\controller\members\LivingHeirloomController;
use App\services\FamilyPortraitSynthesisService;
use App\services\LivingMotionVideoService;

$passed = 0;
$failed = 0;
$tmpFiles = [];
$createdJobPrefixes = [];

$assert = static function (bool $cond, string $label) use (&$passed, &$failed): void {
    if ($cond) {
        echo "[PASS] {$label}\n";
        $passed++;
    } else {
        echo "[FAIL] {$label}\n";
        $failed++;
    }
};

/**
 * Build a minimal 67-byte valid PNG header declaring arbitrary dimensions without allocating bitmap memory.
 */
$makePngHeader = static function (int $width, int $height): string {
    $signature = "\x89PNG\r\n\x1a\n";
    $ihdrData = pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0);
    $ihdrChunk = pack('N', 13) . 'IHDR' . $ihdrData . pack('N', crc32('IHDR' . $ihdrData));
    $iendChunk = pack('N', 0) . 'IEND' . pack('N', crc32('IEND'));
    return $signature . $ihdrChunk . $iendChunk;
};

try {
    // ------------------------------------------------------------------
    // 1. Decompression-Bomb Guard (pre-decode getimagesizefromstring)
    // ------------------------------------------------------------------
    $bombPng = $makePngHeader(5000, 5000);
    $synthesisService = new FamilyPortraitSynthesisService();
    $motionService = new LivingMotionVideoService();

    $bombRejectedPortrait = false;
    try {
        $synthesisService->normaliseToJpeg($bombPng);
    } catch (InvalidArgumentException $e) {
        $bombRejectedPortrait = str_contains($e->getMessage(), '4096') || str_contains($e->getMessage(), '16.7 MP');
    }
    $assert($bombRejectedPortrait, 'FamilyPortraitSynthesisService rejects 5000x5000 (25 MP) decompression bomb before GD decode');

    $bombRejectedMotion = false;
    try {
        $motionService->normaliseSourceImage($bombPng, false);
    } catch (InvalidArgumentException $e) {
        $bombRejectedMotion = str_contains($e->getMessage(), '4096') || str_contains($e->getMessage(), '16.7 MP');
    }
    $assert($bombRejectedMotion, 'LivingMotionVideoService rejects 5000x5000 (25 MP) decompression bomb before GD decode');

    // Valid 128x128 PNG succeeds cleanly
    $imValid = imagecreatetruecolor(128, 128);
    $colValid = imagecolorallocate($imValid, 95, 130, 175);
    imagefill($imValid, 0, 0, $colValid);
    ob_start();
    imagepng($imValid);
    $validPngBytes = (string)ob_get_clean();
    imagedestroy($imValid);

    $normValid = $motionService->normaliseSourceImage($validPngBytes, false);
    $assert(strlen($normValid['jpeg']) > 500 && $normValid['width'] === 512 && $normValid['height'] === 576, 'Safe 128x128 PNG normalises cleanly to 512x576 JPEG');

    // ------------------------------------------------------------------
    // 2. HEIC / HEIF Detection, URL Allowlisting & Real Transcoding
    // ------------------------------------------------------------------
    $assert(
        FamilyPortraitSynthesisService::isHeifBytes("\x00\x00\x00\x18ftypheic\x00\x00\x00\x00mif1heic"),
        'isHeifBytes recognises ftyp/heic container header'
    );
    $assert(
        FamilyPortraitSynthesisService::isHeifBytes("\x00\x00\x00\x18ftypmif1\x00\x00\x00\x00heic"),
        'isHeifBytes recognises ftyp/mif1 compatible brand header'
    );
    $assert(
        !FamilyPortraitSynthesisService::isHeifBytes($validPngBytes),
        'isHeifBytes ignores non-HEIF PNG bytes'
    );
    $assert(
        LivingMotionVideoService::isAllowedImageUrl('data:image/heic;base64,AAAA'),
        'isAllowedImageUrl permits data:image/heic base64 uploads'
    );
    $assert(
        LivingMotionVideoService::isAllowedImageUrl('data:image/heif;base64,AAAA'),
        'isAllowedImageUrl permits data:image/heif base64 uploads'
    );
    $assert(
        LivingMotionVideoService::isAllowedImageUrl('/resources/images/post/iphone_photo.heic'),
        'isAllowedImageUrl permits local .heic path'
    );

    $pdoStub = new PDO('sqlite::memory:');
    $assert(
        LivingHeirloomController::userCanAccessPostImage($pdoStub, 'u1', 'FAM1', 'data:image/heic;base64,AAAA'),
        'LivingHeirloomController permits data:image/heic image_source'
    );

    // Encode a real HEIC image using macOS sips or ImageMagick and verify full decode -> 512x576 JPEG pipeline
    $srcJpgPath = sys_get_temp_dir() . '/lm_heic_src_' . bin2hex(random_bytes(5)) . '.jpg';
    $realHeicPath = sys_get_temp_dir() . '/lm_heic_sample_' . bin2hex(random_bytes(5)) . '.heic';
    $tmpFiles[] = $srcJpgPath;
    $tmpFiles[] = $realHeicPath;

    $imHeicSrc = imagecreatetruecolor(160, 160);
    $bgHeic = imagecolorallocate($imHeicSrc, 200, 145, 110);
    imagefill($imHeicSrc, 0, 0, $bgHeic);
    imagejpeg($imHeicSrc, $srcJpgPath, 92);
    imagedestroy($imHeicSrc);

    $heicEncoded = false;
    if (is_file('/usr/bin/sips') && is_executable('/usr/bin/sips')) {
        $proc = proc_open(['/usr/bin/sips', '-s', 'format', 'heic', $srcJpgPath, '--out', $realHeicPath], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (is_resource($proc)) {
            fclose($pipes[0]);
            stream_get_contents($pipes[1]);
            stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $heicEncoded = proc_close($proc) === 0 && is_file($realHeicPath) && filesize($realHeicPath) > 100;
        }
    }
    if (!$heicEncoded && is_file('/opt/homebrew/bin/magick') && is_executable('/opt/homebrew/bin/magick')) {
        $proc = proc_open(['/opt/homebrew/bin/magick', $srcJpgPath, $realHeicPath], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (is_resource($proc)) {
            fclose($pipes[0]);
            stream_get_contents($pipes[1]);
            stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $heicEncoded = proc_close($proc) === 0 && is_file($realHeicPath) && filesize($realHeicPath) > 100;
        }
    }

    if ($heicEncoded) {
        $realHeicBytes = (string)file_get_contents($realHeicPath);
        $assert(FamilyPortraitSynthesisService::isHeifBytes($realHeicBytes), 'Generated real sample file has HEIC ftyp header');

        $portraitFromHeic = $synthesisService->normaliseToJpeg($realHeicBytes);
        $assert(str_starts_with($portraitFromHeic, "\xFF\xD8\xFF"), 'FamilyPortraitSynthesisService transcodes real HEIC photo to JPEG');

        $motionFromHeic = $motionService->normaliseSourceImage($realHeicBytes, false);
        $assert(
            str_starts_with($motionFromHeic['jpeg'], "\xFF\xD8\xFF") && $motionFromHeic['width'] === 512 && $motionFromHeic['height'] === 576,
            'LivingMotionVideoService transcodes & normalises real HEIC photo to 512x576 JPEG'
        );
    } else {
        echo "[INFO] Host has neither sips HEIC nor ImageMagick HEIC encoder; skipping live HEIC file creation test.\n";
    }

    // ------------------------------------------------------------------
    // 3. Tier-2 Background Worker Queue Lifecycle (Enqueue -> Poll -> Claim -> Stale Recovery)
    // ------------------------------------------------------------------
    $pdoQueue = new PDO('sqlite::memory:');
    $pdoQueue->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdoQueue->exec(
        'CREATE TABLE family_living_motion_jobs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            job_id TEXT NOT NULL UNIQUE,
            user_id TEXT NOT NULL,
            fam_code TEXT NOT NULL,
            cache_key TEXT NOT NULL,
            provider TEXT NOT NULL,
            motion_preset TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT "processing",
            external_job_id TEXT NULL,
            video_url TEXT NULL,
            poster_url TEXT NULL,
            audio_url TEXT NULL,
            keyframes_json TEXT NULL,
            meta_json TEXT NULL,
            error_message TEXT NULL,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT DEFAULT CURRENT_TIMESTAMP
        )'
    );
    $pdoQueue->exec(
        'CREATE TABLE family_living_heirlooms (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id TEXT NOT NULL,
            fam_code TEXT NOT NULL,
            ancestor_name TEXT NOT NULL,
            era_year TEXT NULL,
            image_url TEXT NOT NULL,
            story_note TEXT NULL,
            video_url TEXT NULL,
            motion_preset TEXT NULL,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP
        )'
    );

    // Ensure sqlite ensureSchema() does not attempt MySQL DDL: mark schemaEnsured or check MySQL compatibility.
    // Note: LivingMotionVideoService::ensureSchema checks MySQL INFORMATION_SCHEMA; inject via Reflection or run against MySQL transaction?
    // Wait: let's set static $schemaEnsured = true cleanly for sqlite unit isolation, OR use MySQL? Setting $schemaEnsured = true isolates completely!
    $refProp = new ReflectionProperty(LivingMotionVideoService::class, 'schemaEnsured');
    $refProp->setAccessible(true);
    $refProp->setValue(null, true);

    $imSample = imagecreatetruecolor(128, 128);
    $bgSample = imagecolorallocate($imSample, 185, 130, 95);
    imagefill($imSample, 0, 0, $bgSample);
    ob_start();
    imagejpeg($imSample, null, 90);
    $sampleJpeg = (string)ob_get_clean();
    imagedestroy($imSample);
    $sampleUri = 'data:image/jpeg;base64,' . base64_encode($sampleJpeg);

    $mockTransport = static function (string $url) use ($sampleJpeg): array {
        if (str_contains($url, 'tts')) {
            return [
                'code' => 200,
                'body' => (string)json_encode([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'inlineData' => [
                                    'mimeType' => 'audio/L16;codec=pcm;rate=24000',
                                    'data'     => base64_encode(str_repeat("\x10\x00", 12000)),
                                ],
                            ]],
                        ],
                    ]],
                ]),
            ];
        }
        return [
            'code' => 200,
            'body' => (string)json_encode([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'inlineData' => [
                                'mimeType' => 'image/jpeg',
                                'data'     => base64_encode($sampleJpeg),
                            ],
                        ]],
                    ],
                ]],
            ]),
        ];
    };

    $prevGeminiKey = $_ENV['GEMINI_API_KEY'] ?? null;
    $_ENV['GEMINI_API_KEY'] = 'test_mock_gemini_key';

    $queuedService = new LivingMotionVideoService($mockTransport, $synthesisService);

    $enqueueRes = $queuedService->startGeneration($pdoQueue, 'u_q1', 'FAM_Q', [
        'image_source'      => $sampleUri,
        'motion_preset'     => 'warm_smile',
        'tribute_text'      => 'Blessings to everyone in our family.',
        'async_queue'       => true,
        'skip_worker_spawn' => true,
    ]);
    $jobId = (string)($enqueueRes['job_id'] ?? '');
    if ($jobId !== '') {
        $createdJobPrefixes[] = $jobId;
    }

    $assert(($enqueueRes['status'] ?? '') === 'processing', 'Async Tier-2 enqueue returns status=processing immediately without blocking');
    $assert(($enqueueRes['queue_state'] ?? '') === 'queued', 'Async Tier-2 enqueue reports queue_state=queued');
    $assert(array_key_exists('video_url', $enqueueRes) && $enqueueRes['video_url'] === null, 'Async Tier-2 enqueue has video_url=null before worker runs');

    // Poll while still queued: must remain processing without triggering Tier-1 errors
    $pollQueued = $queuedService->getJobStatus($pdoQueue, 'u_q1', 'FAM_Q', $jobId);
    $assert(is_array($pollQueued) && ($pollQueued['status'] ?? '') === 'processing', 'getJobStatus keeps queued local job in processing state cleanly');

    // Worker claims and processes next job
    $claimedId = $queuedService->claimAndProcessNextJob($pdoQueue, 'test_worker');
    $assert($claimedId === $jobId, 'claimAndProcessNextJob claims and completes queued job');

    // Duplicate claim attempt returns false (atomic claim check)
    $dupClaim = $queuedService->processQueuedJob($pdoQueue, $jobId, 'second_worker');
    $assert($dupClaim === false, 'Atomic claim prevents duplicate processing of completed job');

    $pollDone = $queuedService->getJobStatus($pdoQueue, 'u_q1', 'FAM_Q', $jobId);
    $assert(is_array($pollDone) && ($pollDone['status'] ?? '') === 'completed', 'Processed queued job reaches status=completed');
    $assert(!empty($pollDone['video_url']), 'Processed queued job produces non-empty video_url');

    // Stale running-job recovery check
    $staleJobId = 'lm_' . bin2hex(random_bytes(12));
    $staleStmt = $pdoQueue->prepare(
        'INSERT INTO family_living_motion_jobs (job_id, user_id, fam_code, cache_key, provider, motion_preset, status, external_job_id, keyframes_json, meta_json)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $staleStmt->execute([
        $staleJobId,
        'u_q1',
        'FAM_Q',
        'ck_stale',
        'gemini_neural_motion',
        'warm_smile',
        'processing',
        LivingMotionVideoService::LOCAL_RUNNING_PREFIX . 'deadworker:' . (time() - 500),
        '[]',
        '{}',
    ]);
    $pollStale = $queuedService->getJobStatus($pdoQueue, 'u_q1', 'FAM_Q', $staleJobId);
    $assert(is_array($pollStale) && ($pollStale['status'] ?? '') === 'failed', 'Stale local_running job transitions cleanly to failed');

    // ------------------------------------------------------------------
    // 4. Namecheap Lightweight FFmpeg Defaults & WhatsApp 9:16 Codec Invariants
    // ------------------------------------------------------------------
    $assert(
        LivingMotionVideoService::resolveFfmpegMode() === 'lightweight',
        'Default FFmpeg mode is lightweight (safe for Namecheap shared hosting LVE limits)'
    );
    $assert(
        LivingMotionVideoService::resolveFfmpegMode('optical_flow') === 'optical_flow',
        'Explicit optical_flow override is respected when requested'
    );
    $assert(
        LivingMotionVideoService::resolveFfmpegThreads() === 2,
        'Default FFmpeg threads capped at 2 for shared-hosting safety'
    );

    $lightKf0 = sys_get_temp_dir() . '/lm_light_f0_' . bin2hex(random_bytes(4)) . '.jpg';
    $lightKf1 = sys_get_temp_dir() . '/lm_light_f1_' . bin2hex(random_bytes(4)) . '.jpg';
    $lightMp4 = sys_get_temp_dir() . '/lm_light_story_' . bin2hex(random_bytes(4)) . '.mp4';
    $tmpFiles[] = $lightKf0;
    $tmpFiles[] = $lightKf1;
    $tmpFiles[] = $lightMp4;
    file_put_contents($lightKf0, $sampleJpeg);
    file_put_contents($lightKf1, $sampleJpeg);

    $storyCompiled = $queuedService->compileOpticalFlowMp4([$lightKf0, $lightKf1], null, $lightMp4, 'warm_smile', [
        'cinematic_polish' => true,
        'output_format'    => 'story_9_16',
        'ffmpeg_mode'      => 'lightweight',
    ]);
    $assert($storyCompiled && is_file($lightMp4) && filesize($lightMp4) > 2048, 'Lightweight zoompan/xfade compiles 9:16 WhatsApp Story MP4');

    $ffprobeBin = is_file('/opt/homebrew/bin/ffprobe') ? '/opt/homebrew/bin/ffprobe' : (is_file('/usr/bin/ffprobe') ? '/usr/bin/ffprobe' : null);
    if ($ffprobeBin !== null && is_file($lightMp4)) {
        $probeProc = proc_open(
            [$ffprobeBin, '-v', 'error', '-select_streams', 'v:0', '-show_entries', 'stream=codec_name,profile,width,height,pix_fmt,level', '-of', 'json', $lightMp4],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pPipes
        );
        $probeJson = '';
        if (is_resource($probeProc)) {
            fclose($pPipes[0]);
            $probeJson = (string)stream_get_contents($pPipes[1]);
            fclose($pPipes[1]);
            fclose($pPipes[2]);
            proc_close($probeProc);
        }
        $probeData = json_decode($probeJson, true);
        $stream = $probeData['streams'][0] ?? [];
        $assert(
            ($stream['codec_name'] ?? '') === 'h264'
                && ($stream['profile'] ?? '') === 'Main'
                && (int)($stream['level'] ?? 0) === 31
                && ($stream['pix_fmt'] ?? '') === 'yuv420p'
                && (int)($stream['width'] ?? 0) === 576
                && (int)($stream['height'] ?? 0) === 1024,
            'Lightweight 9:16 Story MP4 enforces 576x1024 H.264 Main Level 3.1 yuv420p'
        );
    }

    if (is_file($lightMp4)) {
        $mp4Head = (string)file_get_contents($lightMp4, false, null, 0, 131072);
        $moovPos = strpos($mp4Head, 'moov');
        $mdatPos = strpos($mp4Head, 'mdat');
        $assert($moovPos !== false && ($mdatPos === false || $moovPos < $mdatPos), 'Lightweight 9:16 Story MP4 places moov before mdat (+faststart)');
    }
} finally {
    if ($prevGeminiKey === null) {
        unset($_ENV['GEMINI_API_KEY']);
    } else {
        $_ENV['GEMINI_API_KEY'] = $prevGeminiKey;
    }
    foreach ($tmpFiles as $tf) {
        if (is_file($tf)) {
            @unlink($tf);
        }
    }
    $storageDir = dirname(__DIR__) . '/public/uploads/heirloom-videos';
    if (is_dir($storageDir)) {
        foreach ($createdJobPrefixes as $prefix) {
            foreach (glob($storageDir . '/' . $prefix . '*') ?: [] as $genFile) {
                @unlink($genFile);
            }
        }
    }
}

echo "\nHardening verification suite: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
