<?php

declare(strict_types=1);

putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = 'testing';

require_once __DIR__ . '/../app/config/_env.php';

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
            progress_percent INTEGER NOT NULL DEFAULT 0,
            progress_label TEXT NULL,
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

    // ------------------------------------------------------------------
    // 5. Daily Per-User Quota (Standard vs Admin, Failed Jobs Excluded)
    // ------------------------------------------------------------------
    $assert(
        LivingMotionVideoService::resolveDailyQuotaLimit(false, false) === 10
            && LivingMotionVideoService::resolveDailyQuotaLimit(false, true) === 50
            && LivingMotionVideoService::resolveDailyQuotaLimit(true, false) === null,
        'Daily quota limits resolve cleanly (10 standard, 50 premium, unlimited admin)'
    );

    $quotaUser = 'u_quota_' . bin2hex(random_bytes(4));
    $quotaFam = 'FAM_QT_' . bin2hex(random_bytes(3));
    $qStmt = $pdoQueue->prepare(
        'INSERT INTO family_living_motion_jobs (job_id, user_id, fam_code, cache_key, provider, motion_preset, status) VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    for ($qi = 0; $qi < 10; $qi++) {
        $qStmt->execute(['lm_qt_' . $qi . '_' . bin2hex(random_bytes(4)), $quotaUser, $quotaFam, 'ck_q_' . $qi, 'gemini_neural_motion', 'warm_smile', 'completed']);
    }
    // Failed jobs should never eat daily quota
    $qStmt->execute(['lm_qt_fail_' . bin2hex(random_bytes(4)), $quotaUser, $quotaFam, 'ck_q_fail', 'gemini_neural_motion', 'warm_smile', 'failed']);

    $stdCheck = $queuedService->checkDailyQuota($pdoQueue, $quotaUser, false, false);
    $admCheck = $queuedService->checkDailyQuota($pdoQueue, $quotaUser, true, false);
    $assert($stdCheck['allowed'] === false && $stdCheck['used'] === 10 && $stdCheck['limit'] === 10, 'Standard user at 10 completed renders (+1 failed) is blocked cleanly by daily quota');
    $assert($admCheck['allowed'] === true && $admCheck['limit'] === null, 'Admin user remains unlimited even with >= 10 daily renders');
    $pdoQueue->prepare('DELETE FROM family_living_motion_jobs WHERE user_id = ?')->execute([$quotaUser]);

    // ------------------------------------------------------------------
    // 6. Async Memory Reel Queue + Step-by-Step Progress Polling
    // ------------------------------------------------------------------
    $reelUser = 'u_reelq_' . bin2hex(random_bytes(4));
    $reelFam = 'FAM_RQ_' . bin2hex(random_bytes(3));
    $reelAsync = $queuedService->startMemoryReelGeneration($pdoQueue, $reelUser, $reelFam, [
        'image_sources'     => [$sampleUri, $sampleUri, $sampleUri],
        'music_bed'         => 'joyful_celebration',
        'tribute_text'      => '',
        'async_queue'       => true,
        'skip_worker_spawn' => true,
    ]);
    $reelJobId = (string)($reelAsync['job_id'] ?? '');
    if ($reelJobId !== '') {
        $createdJobPrefixes[] = $reelJobId;
    }
    $assert(
        ($reelAsync['status'] ?? '') === 'processing'
            && (int)($reelAsync['progress_percent'] ?? 0) === 10
            && str_contains((string)($reelAsync['progress_label'] ?? ''), 'Memory Reel'),
        'Async Memory Reel enqueue returns immediately at 10% queued state'
    );

    $claimedReel = $queuedService->claimAndProcessNextJob($pdoQueue, 'reel_worker');
    $assert($claimedReel === $reelJobId, 'Worker claims and compiles queued Memory Reel job asynchronously');
    $pollReelDone = $queuedService->getJobStatus($pdoQueue, $reelUser, $reelFam, $reelJobId);
    $assert(
        is_array($pollReelDone)
            && ($pollReelDone['status'] ?? '') === 'completed'
            && (int)($pollReelDone['progress_percent'] ?? 0) === 100
            && ($pollReelDone['progress_label'] ?? '') === 'Memory Reel ready!'
            && !empty($pollReelDone['video_url']),
        'Completed async Memory Reel reports 100% progress_percent + ready label + MP4 video_url'
    );
    $pdoQueue->prepare('DELETE FROM family_living_motion_jobs WHERE user_id = ?')->execute([$reelUser]);

    // ------------------------------------------------------------------
    // 7. Preset Music Moods (Zero-Voiceover WAV Synthesis & H.264/AAC Mix)
    // ------------------------------------------------------------------
    $moodsOk = LivingMotionVideoService::sanitiseMusicBed('gentle_strings') === 'nostalgic_acoustic';
    foreach (['warm_piano', 'joyful_celebration', 'nostalgic_acoustic', 'gentle_strings'] as $moodKey) {
        $wav = LivingMotionVideoService::generateAmbientMusicWav($moodKey, 2.5);
        if (!is_string($wav) || strlen($wav) <= 44 || !str_starts_with($wav, 'RIFF')) {
            $moodsOk = false;
        }
    }
    $assert($moodsOk, 'All 3 Music Moods (warm_piano, joyful_celebration, nostalgic_acoustic + legacy alias) produce valid RIFF/WAVE beds');

    if ($ffprobeBin !== null && !empty($pollReelDone['video_url']) && str_starts_with((string)$pollReelDone['video_url'], '/public/uploads/')) {
        $reelMp4Disk = dirname(__DIR__) . (string)$pollReelDone['video_url'];
        $probeReelProc = proc_open(
            [$ffprobeBin, '-v', 'error', '-show_entries', 'stream=codec_type,codec_name', '-of', 'json', $reelMp4Disk],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $rPipes
        );
        $probeReelJson = '';
        if (is_resource($probeReelProc)) {
            fclose($rPipes[0]);
            $probeReelJson = (string)stream_get_contents($rPipes[1]);
            fclose($rPipes[1]);
            fclose($rPipes[2]);
            proc_close($probeReelProc);
        }
        $rStreams = json_decode($probeReelJson, true)['streams'] ?? [];
        $hasH264 = false;
        $hasAac = false;
        foreach ($rStreams as $rs) {
            if (($rs['codec_type'] ?? '') === 'video' && ($rs['codec_name'] ?? '') === 'h264') $hasH264 = true;
            if (($rs['codec_type'] ?? '') === 'audio' && ($rs['codec_name'] ?? '') === 'aac') $hasAac = true;
        }
        $assert($hasH264 && $hasAac, 'Zero-voiceover joyful_celebration Memory Reel compiles both H.264 video and AAC audio streams');
    }

    // ------------------------------------------------------------------
    // 8. Consolidated Cron Storage Pruner (HeirloomMediaCleanupService + prune_heirloom_videos_cron.php)
    // ------------------------------------------------------------------
    $pruneTmpDir = sys_get_temp_dir() . '/lm_prune_test_' . bin2hex(random_bytes(4));
    @mkdir($pruneTmpDir, 0755, true);
    $pinnedSavedName = 'lm_' . bin2hex(random_bytes(12)) . '.mp4';
    $activeJobId = 'lm_' . bin2hex(random_bytes(12));
    $activeScratchName = $activeJobId . '_seq_001.jpg';
    $oldUnpinnedName = 'lm_' . bin2hex(random_bytes(12)) . '.mp4';
    $oldScratchName = 'lm_' . bin2hex(random_bytes(12)) . '_reel_bgm.wav';
    $freshName = 'lm_' . bin2hex(random_bytes(12)) . '.mp4';

    file_put_contents($pruneTmpDir . '/' . $pinnedSavedName, 'pinned');
    file_put_contents($pruneTmpDir . '/' . $activeScratchName, 'active-scratch');
    file_put_contents($pruneTmpDir . '/' . $oldUnpinnedName, 'unpinned');
    file_put_contents($pruneTmpDir . '/' . $oldScratchName, 'scratch');
    file_put_contents($pruneTmpDir . '/' . $freshName, 'fresh');

    $oldTs = time() - (26 * 3600);
    @touch($pruneTmpDir . '/' . $pinnedSavedName, $oldTs);
    @touch($pruneTmpDir . '/' . $activeScratchName, $oldTs);
    @touch($pruneTmpDir . '/' . $oldUnpinnedName, $oldTs);
    @touch($pruneTmpDir . '/' . $oldScratchName, $oldTs);

    $pruneFam = 'FAM_PRN_' . bin2hex(random_bytes(3));
    $pdoQueue->prepare(
        'INSERT INTO family_living_heirlooms (user_id, fam_code, ancestor_name, image_url, video_url) VALUES (?, ?, ?, ?, ?)'
    )->execute(['u_prune', $pruneFam, 'Test Ancestor', '/resources/images/profile/default.png', '/public/uploads/heirloom-videos/' . $pinnedSavedName]);
    $pdoQueue->prepare(
        'INSERT INTO family_living_motion_jobs (job_id, user_id, fam_code, cache_key, provider, motion_preset, status) VALUES (?, ?, ?, ?, ?, ?, ?)'
    )->execute([$activeJobId, 'u_prune', $pruneFam, 'ck_active_prune', 'gemini_neural_motion', 'warm_smile', 'processing']);

    $cleanupSvc = new \App\services\HeirloomMediaCleanupService($pdoQueue, $pruneTmpDir);
    $pruneStats = $cleanupSvc->prune(\App\services\HeirloomMediaCleanupService::DEFAULT_TTL_DAYS, false, time(), 24);
    $pruneOk = ($pruneStats['status'] ?? '') === 'ok'
        && ((int)($pruneStats['deleted'] ?? 0) === 2)
        && ((int)($pruneStats['protected'] ?? 0) === 3)
        && !is_file($pruneTmpDir . '/' . $oldUnpinnedName)
        && !is_file($pruneTmpDir . '/' . $oldScratchName)
        && is_file($pruneTmpDir . '/' . $pinnedSavedName)
        && is_file($pruneTmpDir . '/' . $activeScratchName)
        && is_file($pruneTmpDir . '/' . $freshName);

    $cronSmokeOut = shell_exec(sprintf(
        'php %s --dry-run --hours=24',
        escapeshellarg(dirname(__DIR__) . '/cron/prune_heirloom_videos_cron.php')
    ));
    $cronSmokeJson = json_decode(trim((string)$cronSmokeOut), true);
    $cronSmokeOk = is_array($cronSmokeJson)
        && isset($cronSmokeJson['heirloom_prune'])
        && ((int)($cronSmokeJson['heirloom_prune']['ttl_hours'] ?? 0) === 24)
        && !empty($cronSmokeJson['heirloom_prune']['dry_run']);

    foreach (glob($pruneTmpDir . '/*') ?: [] as $pf) {
        @unlink($pf);
    }
    @rmdir($pruneTmpDir);
    $pdoQueue->prepare('DELETE FROM family_living_heirlooms WHERE fam_code = ?')->execute([$pruneFam]);
    $pdoQueue->prepare('DELETE FROM family_living_motion_jobs WHERE job_id = ?')->execute([$activeJobId]);

    $assert($pruneOk && $cronSmokeOk, 'Consolidated cron pruner removes >24h unpinned/scratch files while strictly preserving saved heirloom, active job & <24h files');

    // ------------------------------------------------------------------
    // 9. Option A Heritage Restore (Fal.ai + Replicate + SSRF + Daily/Global Caps)
    // ------------------------------------------------------------------
    $assert(
        \App\services\HeritagePhotoRestoreService::isTrustedNeuralOutputUrl('http://169.254.169.254/latest/meta-data/', 'fal') === false
        && \App\services\HeritagePhotoRestoreService::isTrustedNeuralOutputUrl('https://evil.example.com/x.png', 'fal') === false
        && \App\services\HeritagePhotoRestoreService::isTrustedNeuralOutputUrl('https://evil.example.com/x.png', 'replicate') === false
        && \App\services\HeritagePhotoRestoreService::isTrustedNeuralOutputUrl('https://v3.fal.media/files/a/b.png', 'fal') === true
        && \App\services\HeritagePhotoRestoreService::isTrustedNeuralOutputUrl('https://replicate.delivery/x/y.png', 'replicate') === true,
        'Option A SSRF allowlist rejects IP literals & untrusted CDN hosts while permitting Fal/Replicate CDNs'
    );

    $restoreSampleImg = imagecreatetruecolor(128, 128);
    for ($ry = 0; $ry < 128; $ry++) {
        for ($rx = 0; $rx < 128; $rx++) {
            $col = (($rx + $ry) % 2 === 0) ? imagecolorallocate($restoreSampleImg, 138, 92, 68) : imagecolorallocate($restoreSampleImg, 124, 82, 60);
            imagesetpixel($restoreSampleImg, $rx, $ry, $col);
        }
    }
    ob_start();
    imagejpeg($restoreSampleImg, null, 92);
    $restoreInputJpg = (string)ob_get_clean();
    ob_start();
    imagepng($restoreSampleImg, null, 6);
    $restoreMockPng = (string)ob_get_clean();
    imagedestroy($restoreSampleImg);

    $prevEnvSnapshot = [
        'FAL_KEY'                         => $_ENV['FAL_KEY'] ?? null,
        'REPLICATE_API_TOKEN'             => $_ENV['REPLICATE_API_TOKEN'] ?? null,
        'FAL_RESTORE_MODEL'               => $_ENV['FAL_RESTORE_MODEL'] ?? null,
        'REPLICATE_RESTORE_MODEL'         => $_ENV['REPLICATE_RESTORE_MODEL'] ?? null,
        'HERITAGE_RESTORE_PROVIDER'       => $_ENV['HERITAGE_RESTORE_PROVIDER'] ?? null,
        'HERITAGE_INHOUSE_ONLY'           => $_ENV['HERITAGE_INHOUSE_ONLY'] ?? null,
        'HERITAGE_NEURAL_MONTHLY_GLOBAL_CAP' => $_ENV['HERITAGE_NEURAL_MONTHLY_GLOBAL_CAP'] ?? null,
    ];
    try {
        unset($_ENV['HERITAGE_INHOUSE_ONLY'], $_ENV['HERITAGE_RESTORE_PROVIDER'], $_ENV['REPLICATE_API_TOKEN']);
        $_ENV['FAL_KEY'] = 'test_fal_key';
        putenv('FAL_KEY=test_fal_key');
        putenv('REPLICATE_API_TOKEN=');
        putenv('HERITAGE_INHOUSE_ONLY=');
        putenv('HERITAGE_RESTORE_PROVIDER=');

        $falSawNoPrompt = false;
        $falSvc = new \App\services\HeritagePhotoRestoreService(
            static function (string $url, array $headers, string $body, int $timeout) use ($restoreMockPng, &$falSawNoPrompt): array {
                if ($url === 'https://fal.run/fal-ai/image-editing/photo-restoration') {
                    $dec = json_decode($body, true);
                    if (is_array($dec) && !empty($dec['image_url']) && !array_key_exists('prompt', $dec)) {
                        $falSawNoPrompt = true;
                    }
                    return [
                        'code' => 200,
                        'body' => json_encode(['images' => [['url' => 'https://v3.fal.media/files/test/restored.png']]], JSON_UNESCAPED_SLASHES) ?: '',
                    ];
                }
                if ($url === 'https://v3.fal.media/files/test/restored.png') {
                    return ['code' => 200, 'body' => $restoreMockPng];
                }
                return ['code' => 404, 'body' => 'not found'];
            }
        );
        $falOut = $falSvc->restoreBytes($restoreInputJpg, ['colourise' => true, 'auto_frame' => false, 'force_php_gd' => true]);
        $assert(
            $falSawNoPrompt
            && ($falOut['tier'] ?? '') === 'neural_fal'
            && ($falOut['engine_used'] ?? '') === 'fal_restore',
            'Fal.ai Option A archival restore executes without prompt mismatch and returns tier=neural_fal / engine_used=fal_restore'
        );

        unset($_ENV['FAL_KEY']);
        putenv('FAL_KEY=');
        $_ENV['REPLICATE_API_TOKEN'] = 'test_rep_key';
        putenv('REPLICATE_API_TOKEN=test_rep_key');

        $repSvc = new \App\services\HeritagePhotoRestoreService(
            static function (string $url, array $headers, string $body, int $timeout) use ($restoreMockPng): array {
                if (str_contains($url, 'api.replicate.com/v1/models/')) {
                    return [
                        'code' => 200,
                        'body' => json_encode([
                            'status' => 'succeeded',
                            'output' => 'https://replicate.delivery/pbxt/test/restored.png',
                        ], JSON_UNESCAPED_SLASHES) ?: '',
                    ];
                }
                if ($url === 'https://replicate.delivery/pbxt/test/restored.png') {
                    return ['code' => 200, 'body' => $restoreMockPng];
                }
                return ['code' => 404, 'body' => 'not found'];
            }
        );
        $repOut = $repSvc->restoreBytes($restoreInputJpg, ['colourise' => true, 'auto_frame' => false, 'force_php_gd' => true]);
        $assert(
            ($repOut['tier'] ?? '') === 'neural_replicate'
            && ($repOut['engine_used'] ?? '') === 'replicate_restore',
            'Replicate Option A archival restore returns tier=neural_replicate / engine_used=replicate_restore'
        );

        unset($_ENV['REPLICATE_API_TOKEN']);
        putenv('REPLICATE_API_TOKEN=');
        $_ENV['FAL_KEY'] = 'test_fal_key';
        putenv('FAL_KEY=test_fal_key');
        $_ENV['HERITAGE_RESTORE_PROVIDER'] = 'fal';
        putenv('HERITAGE_RESTORE_PROVIDER=fal');

        $fal429Svc = new \App\services\HeritagePhotoRestoreService(
            static function (string $url, array $headers, string $body, int $timeout): array {
                return ['code' => 429, 'body' => '{"detail":"Quota exceeded"}'];
            }
        );
        $fallbackMeta = $fal429Svc->restorePhoto($pdoQueue, 'u_fal_429_' . bin2hex(random_bytes(3)), 'FAM_FAL_' . bin2hex(random_bytes(3)), [
            'image_source' => 'data:image/jpeg;base64,' . base64_encode($restoreInputJpg),
            'colourise'    => true,
            'auto_frame'   => false,
            'force_php_gd' => true,
        ]);
        if (!empty($fallbackMeta['job_id'])) {
            $createdJobPrefixes[] = (string)$fallbackMeta['job_id'];
            $delFallback = $pdoQueue->prepare('DELETE FROM family_living_motion_jobs WHERE job_id = ?');
            $delFallback->execute([(string)$fallbackMeta['job_id']]);
        }
        $assert(
            ($fallbackMeta['engine_used'] ?? '') === 'inhouse_sovereign'
            && ($fallbackMeta['neural_fallback_reason'] ?? '') === 'fal_quota_exceeded',
            'Fal.ai HTTP 429 degrades gracefully to $0.00 inhouse_sovereign with neural_fallback_reason=fal_quota_exceeded'
        );
        unset($_ENV['HERITAGE_RESTORE_PROVIDER']);
        putenv('HERITAGE_RESTORE_PROVIDER=');

        // Daily per-user + global monthly neural cap checks
        $capUser = 'u_hrcap_' . bin2hex(random_bytes(4));
        $capUser2 = 'u_hrcap2_' . bin2hex(random_bytes(4));
        $capFam = 'FAM_HRC_' . bin2hex(random_bytes(3));
        $capIns = $pdoQueue->prepare(
            'INSERT INTO family_living_motion_jobs (job_id, user_id, fam_code, cache_key, provider, motion_preset, status) VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        // Local inhouse restores must NOT eat paid neural daily cap
        $capIns->execute(['lm_hr_loc_' . bin2hex(random_bytes(4)), $capUser, $capFam, 'ck_loc_1', 'sovereign_gd', 'heritage_restore', 'completed']);
        $capIns->execute(['lm_hr_loc_' . bin2hex(random_bytes(4)), $capUser, $capFam, 'ck_loc_2', 'sovereign_imagick_ffmpeg', 'heritage_restore', 'completed']);
        $checkBeforeNeural = $falSvc->checkDailyQuota($pdoQueue, $capUser, false, false);

        for ($ni = 0; $ni < 3; $ni++) {
            $capIns->execute(['lm_hr_nf_' . $ni . '_' . bin2hex(random_bytes(4)), $capUser, $capFam, 'ck_nf_' . $ni, 'neural_fal', 'heritage_restore', 'completed']);
        }
        $checkFreeAt3 = $falSvc->checkDailyQuota($pdoQueue, $capUser, false, false);
        $checkPremAt3 = $falSvc->checkDailyQuota($pdoQueue, $capUser, false, true);
        $checkAdmAt3 = $falSvc->checkDailyQuota($pdoQueue, $capUser, true, false);

        $_ENV['HERITAGE_NEURAL_MONTHLY_GLOBAL_CAP'] = '2';
        putenv('HERITAGE_NEURAL_MONTHLY_GLOBAL_CAP=2');
        $checkGlobalCap = $falSvc->checkDailyQuota($pdoQueue, $capUser2, false, false);

        $delCapStmt = $pdoQueue->prepare('DELETE FROM family_living_motion_jobs WHERE user_id IN (?, ?)');
        $delCapStmt->execute([$capUser, $capUser2]);

        $assert(
            $checkBeforeNeural['allowed'] === true && $checkBeforeNeural['used'] === 0
            && $checkFreeAt3['allowed'] === false && $checkFreeAt3['used'] === 3 && $checkFreeAt3['limit'] === 3
            && $checkPremAt3['allowed'] === true && $checkPremAt3['limit'] === 15
            && $checkAdmAt3['allowed'] === true
            && $checkGlobalCap['allowed'] === false && $checkGlobalCap['global_cap_reached'] === true,
            'Heritage daily per-user (3 free / 15 premium) and global monthly neural budget caps enforce cleanly while keeping in-house restores unlimited'
        );

        // Ensure FAL_KEY does NOT switch Image-to-Video to paid Fal Kling unless LIVING_MOTION_USE_FAL_VIDEO=true
        $prevVideoFalFlag = $_ENV['LIVING_MOTION_USE_FAL_VIDEO'] ?? null;
        try {
            $_ENV['FAL_KEY'] = 'test_fal_key';
            putenv('FAL_KEY=test_fal_key');
            unset($_ENV['LIVING_MOTION_USE_FAL_VIDEO']);
            putenv('LIVING_MOTION_USE_FAL_VIDEO=');
            $vidSvc = new LivingMotionVideoService();
            $vidOff = $vidSvc->detectActiveProvider();

            $_ENV['LIVING_MOTION_USE_FAL_VIDEO'] = 'true';
            putenv('LIVING_MOTION_USE_FAL_VIDEO=true');
            $vidOn = $vidSvc->detectActiveProvider();

            $assert(
                (int)($vidOff['tier'] ?? 0) === 2
                && ($vidOff['provider'] ?? '') !== 'fal_kling'
                && (int)($vidOn['tier'] ?? 0) === 1
                && ($vidOn['provider'] ?? '') === 'fal_kling',
                'FAL_KEY stays isolated to Photo Restoration by default (Video stays $0.00 in-house Tier 2 unless LIVING_MOTION_USE_FAL_VIDEO=true)'
            );
        } finally {
            if ($prevVideoFalFlag === null) {
                unset($_ENV['LIVING_MOTION_USE_FAL_VIDEO']);
                putenv('LIVING_MOTION_USE_FAL_VIDEO=');
            } else {
                $_ENV['LIVING_MOTION_USE_FAL_VIDEO'] = $prevVideoFalFlag;
                putenv('LIVING_MOTION_USE_FAL_VIDEO=' . $prevVideoFalFlag);
            }
        }
        // ------------------------------------------------------------------
        // 10. Expressive $0.00 In-House Local Keyframes + Cloud Video Budget Caps
        // ------------------------------------------------------------------
        $expW = 512;
        $expH = 576;
        $expImg = imagecreatetruecolor($expW, $expH);
        // Plain outer neutral wall + inner face with distinct eyebrows, eyes, and horizontal lip line
        imagefill($expImg, 0, 0, imagecolorallocate($expImg, 225, 225, 228));
        imagefilledellipse($expImg, 256, 260, 210, 260, imagecolorallocate($expImg, 148, 96, 72));
        imagefilledellipse($expImg, 216, 222, 34, 18, imagecolorallocate($expImg, 250, 250, 250));
        imagefilledellipse($expImg, 296, 222, 34, 18, imagecolorallocate($expImg, 250, 250, 250));
        imagefilledellipse($expImg, 216, 222, 14, 14, imagecolorallocate($expImg, 22, 16, 14));
        imagefilledellipse($expImg, 296, 222, 14, 14, imagecolorallocate($expImg, 22, 16, 14));
        imagefilledellipse($expImg, 256, 326, 78, 24, imagecolorallocate($expImg, 138, 80, 68));
        imagefilledellipse($expImg, 256, 331, 56, 10, imagecolorallocate($expImg, 176, 114, 96));
        imagefilledrectangle($expImg, 222, 323, 290, 327, imagecolorallocate($expImg, 28, 12, 12));
        ob_start();
        imagejpeg($expImg, null, 94);
        $expBaseJpg = (string)ob_get_clean();
        imagedestroy($expImg);

        $expBox = [['x' => 0.30, 'y' => 0.22, 'w' => 0.40, 'h' => 0.46]];
        $expVidSvc = new LivingMotionVideoService();
        $expSpeak = $expVidSvc->generateSingleFaceLocalKeyframes($expBaseJpg, $expBox, 'talk_tribute', $expW, $expH, true);
        $expSmile = $expVidSvc->generateSingleFaceLocalKeyframes($expBaseJpg, $expBox, 'warm_smile', $expW, $expH, false);

        $measureRoiDiff = static function (string $jpgA, string $jpgB, float $x0, float $x1, float $y0, float $y1): float {
            $ia = @imagecreatefromstring($jpgA);
            $ib = @imagecreatefromstring($jpgB);
            if (!$ia instanceof GdImage || !$ib instanceof GdImage) {
                return 0.0;
            }
            $w = imagesx($ia);
            $h = imagesy($ia);
            $sum = 0.0;
            $n = 0;
            $px0 = max(0, (int)round($x0 * $w));
            $px1 = min($w - 1, (int)round($x1 * $w));
            $py0 = max(0, (int)round($y0 * $h));
            $py1 = min($h - 1, (int)round($y1 * $h));
            for ($y = $py0; $y <= $py1; $y += 2) {
                for ($x = $px0; $x <= $px1; $x += 2) {
                    $ca = imagecolorat($ia, $x, $y);
                    $cb = imagecolorat($ib, $x, $y);
                    $ya = 0.299 * (($ca >> 16) & 0xFF) + 0.587 * (($ca >> 8) & 0xFF) + 0.114 * ($ca & 0xFF);
                    $yb = 0.299 * (($cb >> 16) & 0xFF) + 0.587 * (($cb >> 8) & 0xFF) + 0.114 * ($cb & 0xFF);
                    $sum += abs($yb - $ya);
                    $n++;
                }
            }
            imagedestroy($ia);
            imagedestroy($ib);
            return $n > 0 ? ($sum / $n) : 0.0;
        };

        $mouthDeltaSpeak = count($expSpeak['frames']) >= 5 ? $measureRoiDiff($expBaseJpg, $expSpeak['frames'][0], 0.44, 0.56, 0.55, 0.60) : 0.0;
        $eyeDeltaBlink = count($expSpeak['frames']) >= 5 ? $measureRoiDiff($expBaseJpg, $expSpeak['frames'][3], 0.36, 0.64, 0.35, 0.42) : 0.0;
        $bgDelta = count($expSpeak['frames']) >= 5 ? $measureRoiDiff($expBaseJpg, $expSpeak['frames'][0], 0.02, 0.20, 0.02, 0.20) : 99.0;

        $assert(
            count($expSpeak['frames']) === 5
            && count($expSmile['frames']) === 5
            && $mouthDeltaSpeak >= 4.0
            && $eyeDeltaBlink >= 2.5
            && $bgDelta < 1.5,
            sprintf('In-house $0.00 local keyframes animate mouth (dY=%.2f) & eye blink (dY=%.2f) cleanly while locking background (dY=%.3f)', $mouthDeltaSpeak, $eyeDeltaBlink, $bgDelta)
        );

        // Cloud video budget caps (1/day free, 5/day premium, configurable monthly global cap)
        $prevCloudMonthlyCap = $_ENV['LIVING_MOTION_CLOUD_VIDEO_MONTHLY_GLOBAL_CAP'] ?? null;
        $cvUser1 = 'u_cvb1_' . bin2hex(random_bytes(4));
        $cvUser2 = 'u_cvb2_' . bin2hex(random_bytes(4));
        $cvFam = 'FAM_CVB_' . bin2hex(random_bytes(3));
        try {
            $cvIns = $pdoQueue->prepare(
                'INSERT INTO family_living_motion_jobs (job_id, user_id, fam_code, cache_key, provider, motion_preset, status) VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            // Local renders must NOT consume paid cloud video budget
            $cvIns->execute(['lm_cv_loc1_' . bin2hex(random_bytes(4)), $cvUser1, $cvFam, 'ck_cv_loc1', 'deterministic_local', 'warm_smile', 'completed']);
            $cvIns->execute(['lm_cv_loc2_' . bin2hex(random_bytes(4)), $cvUser1, $cvFam, 'ck_cv_loc2', 'deterministic_local', 'talk_tribute', 'completed']);
            $cvBefore = $expVidSvc->checkCloudVideoBudget($pdoQueue, $cvUser1, false, false);

            $cvIns->execute(['lm_cv_fal1_' . bin2hex(random_bytes(4)), $cvUser1, $cvFam, 'ck_cv_fal1', 'fal_kling', 'warm_smile', 'completed']);
            $cvFreeAt1 = $expVidSvc->checkCloudVideoBudget($pdoQueue, $cvUser1, false, false);
            $cvPremAt1 = $expVidSvc->checkCloudVideoBudget($pdoQueue, $cvUser1, false, true);

            $_ENV['LIVING_MOTION_CLOUD_VIDEO_MONTHLY_GLOBAL_CAP'] = '1';
            putenv('LIVING_MOTION_CLOUD_VIDEO_MONTHLY_GLOBAL_CAP=1');
            $cvGlobalCap = $expVidSvc->checkCloudVideoBudget($pdoQueue, $cvUser2, false, false);

            $delCv = $pdoQueue->prepare('DELETE FROM family_living_motion_jobs WHERE user_id IN (?, ?)');
            $delCv->execute([$cvUser1, $cvUser2]);

            $assert(
                $cvBefore['allowed'] === true && $cvBefore['used'] === 0
                && $cvFreeAt1['allowed'] === false && $cvFreeAt1['used'] === 1 && $cvFreeAt1['limit'] === 1
                && $cvPremAt1['allowed'] === true && $cvPremAt1['limit'] === 5
                && $cvGlobalCap['allowed'] === false && $cvGlobalCap['global_cap_reached'] === true,
                'Cloud video spend budget enforces 1/day free, 5/day premium & monthly global cap while keeping local video renders unlimited'
            );

            // Client-side OpenCV.js + ONNX restored persistence + bomb guard + zero neural quota consumption
            $brUser = 'u_br_onnx_' . bin2hex(random_bytes(4));
            $brFam = 'FAM_BRONX_' . bin2hex(random_bytes(3));
            $brRes = $falSvc->restorePhoto($pdoQueue, $brUser, $brFam, [
                'image_source'          => 'data:image/jpeg;base64,' . base64_encode($restoreInputJpg),
                'client_engine'         => 'browser_onnx_opencv',
                'client_restored_image' => 'data:image/png;base64,' . base64_encode($restoreMockPng),
                'client_original_image' => 'data:image/jpeg;base64,' . base64_encode($restoreInputJpg),
                'colourise'             => true,
                'auto_frame'            => true,
                'face_boxes'            => [['x' => 0.20, 'y' => 0.15, 'w' => 0.25, 'h' => 0.30], ['x' => 0.55, 'y' => 0.15, 'w' => 0.25, 'h' => 0.30]],
                'client_metrics'        => ['scratches_repaired' => 42, 'border_trimmed' => true, 'onnx_face_restored' => 2],
            ]);
            if (!empty($brRes['job_id'])) {
                $createdJobPrefixes[] = (string)$brRes['job_id'];
            }
            $brQuotaAfter = $falSvc->checkDailyQuota($pdoQueue, $brUser, false, false);
            $brBombRejected = false;
            try {
                $falSvc->restorePhoto($pdoQueue, $brUser, $brFam, [
                    'image_source'          => 'data:image/jpeg;base64,' . base64_encode($restoreInputJpg),
                    'client_engine'         => 'browser_onnx_opencv',
                    'client_restored_image' => 'data:image/png;base64,' . base64_encode($makePngHeader(5000, 5000)),
                ]);
            } catch (\InvalidArgumentException) {
                $brBombRejected = true;
            }
            $delBr = $pdoQueue->prepare('DELETE FROM family_living_motion_jobs WHERE user_id = ?');
            $delBr->execute([$brUser]);

            $assert(
                ($brRes['engine_used'] ?? '') === 'browser_onnx_opencv'
                && ($brRes['tier'] ?? '') === 'browser_onnx_opencv'
                && ($brRes['recommended_preset'] ?? '') === 'group_warm_smiles'
                && ((int)($brRes['face_count'] ?? 0) === 2)
                && ($brQuotaAfter['used'] ?? -1) === 0
                && $brBombRejected,
                'Client-side browser_onnx_opencv persistence validates PNG cleanly, skips paid neural quota (used=0), preserves 2-face group preset & rejects 5000x5000 bomb'
            );
        } finally {
            if ($prevCloudMonthlyCap === null) {
                unset($_ENV['LIVING_MOTION_CLOUD_VIDEO_MONTHLY_GLOBAL_CAP']);
                putenv('LIVING_MOTION_CLOUD_VIDEO_MONTHLY_GLOBAL_CAP=');
            } else {
                $_ENV['LIVING_MOTION_CLOUD_VIDEO_MONTHLY_GLOBAL_CAP'] = $prevCloudMonthlyCap;
                putenv('LIVING_MOTION_CLOUD_VIDEO_MONTHLY_GLOBAL_CAP=' . $prevCloudMonthlyCap);
            }
        }
    } finally {
        foreach ($prevEnvSnapshot as $k => $v) {
            if ($v === null) {
                unset($_ENV[$k]);
                putenv($k . '=');
            } else {
                $_ENV[$k] = $v;
                putenv($k . '=' . $v);
            }
        }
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
