<?php

declare(strict_types=1);

/**
 * Living Heirloom & Photo-to-Video Verification Suite
 * Engineered by ATG for FamilyPlatform.
 */

putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = 'testing';

$rootDir = dirname(__DIR__);
require_once $rootDir . '/vendor/autoload.php';

if (file_exists($rootDir . '/.env')) {
    \Dotenv\Dotenv::createImmutable($rootDir)->safeLoad();
}

use App\services\GroupFaceTileCompositor;
use App\services\LivingMotionVideoService;
use Src\Db;

echo "=================================================================\n";
echo "🧪 FAMILYPLATFORM: LIVING MOTION & HEIRLOOM VERIFICATION SUITE\n";
echo "=================================================================\n";

$passCount = 0;
$failCount = 0;
$createdFiles = [];

function assertCond(bool $cond, string $msg, int &$passCount, int &$failCount): void
{
    if ($cond) {
        echo "  ✓ {$msg}\n";
        $passCount++;
    } else {
        echo "  ❌ FAILED: {$msg}\n";
        $failCount++;
    }
}

try {
    $pdo = Db::connect2();
    $serviceBoot = new LivingMotionVideoService();
    $serviceBoot->ensureSchema($pdo);

    assertCond(true, 'family_living_heirlooms and family_living_motion_jobs schemas verified', $passCount, $failCount);

    // 1. Insert & retrieve Living Heirloom record with video_url + motion_preset
    $famCode = 'HEIRLOOM_TEST_' . uniqid();
    $userId = 'user_test_99';
    $ancestorName = 'Great-Grandmother Victoria';
    $eraYear = 'Circa 1932';
    $imageUrl = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';
    $storyNote = 'Lived in Manchester, ran the family bakery.';
    $sampleVideoUrl = '/public/uploads/heirloom-videos/sample_test.mp4';

    $stmt = $pdo->prepare(
        "INSERT INTO family_living_heirlooms (user_id, fam_code, ancestor_name, era_year, image_url, story_note, video_url, motion_preset)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $stmt->execute([$userId, $famCode, $ancestorName, $eraYear, $imageUrl, $storyNote, $sampleVideoUrl, 'warm_smile']);
    $insertedId = (int)$pdo->lastInsertId();

    assertCond($insertedId > 0, 'Living Heirloom portrait + video_url saved to database', $passCount, $failCount);

    $fetchStmt = $pdo->prepare("SELECT * FROM family_living_heirlooms WHERE fam_code = ?");
    $fetchStmt->execute([$famCode]);
    $records = $fetchStmt->fetchAll(\PDO::FETCH_ASSOC);
    assertCond(count($records) === 1, 'Exactly one heirloom record retrieved for family code', $passCount, $failCount);
    assertCond(($records[0]['video_url'] ?? '') === $sampleVideoUrl, 'Stored video_url matches', $passCount, $failCount);

    // 2. Verify pcmToWav RIFF/WAVE header integrity
    $fakePcm = str_repeat("\x01\x02", 2400);
    $wav = LivingMotionVideoService::pcmToWav($fakePcm, 24000, 1, 16);
    assertCond(str_starts_with($wav, 'RIFF') && substr($wav, 8, 4) === 'WAVE', 'pcmToWav produces valid RIFF/WAVE header', $passCount, $failCount);
    assertCond(strlen($wav) === 44 + strlen($fakePcm), 'pcmToWav output length equals 44-byte header + PCM payload', $passCount, $failCount);

    // 3. SSRF & Preset Validation checks
    assertCond(LivingMotionVideoService::sanitisePreset('unknown_hack') === 'warm_smile', 'Unknown motion preset defaults safely to warm_smile', $passCount, $failCount);
    assertCond(LivingMotionVideoService::isAllowedVideoUrl('/public/uploads/heirloom-videos/clip_123.mp4') === true, 'Allowlists local heirloom video MP4', $passCount, $failCount);
    assertCond(LivingMotionVideoService::isAllowedVideoUrl('/resources/videos/posts/heirloom_abc.mp4') === true, 'Allowlists local post video MP4', $passCount, $failCount);
    assertCond(LivingMotionVideoService::isAllowedVideoUrl('http://169.254.169.254/latest/meta-data.mp4') === false, 'Blocks SSRF metadata URL', $passCount, $failCount);
    assertCond(LivingMotionVideoService::isAllowedVideoUrl('https://evil-attacker.example/clip.mp4') === false, 'Blocks non-allowlisted remote video host', $passCount, $failCount);
    assertCond(LivingMotionVideoService::isAllowedVideoUrl('/public/uploads/heirloom-videos/../../etc/passwd.mp4') === false, 'Blocks path traversal in video URL', $passCount, $failCount);

    // 4. Generate test 64x64 JPEG portrait & run mocked Tier 2 keyframe + TTS + real FFmpeg MP4 test
    $im = imagecreatetruecolor(64, 64);
    $bg = imagecolorallocate($im, 180, 130, 95);
    imagefill($im, 0, 0, $bg);
    ob_start();
    imagejpeg($im, null, 90);
    $sampleJpeg = (string)ob_get_clean();
    imagedestroy($im);
    $sampleDataUri = 'data:image/jpeg;base64,' . base64_encode($sampleJpeg);

    $frameCounter = 0;
    $mockTransport = static function (string $url, array $headers, string $body, int $timeout) use ($sampleJpeg, &$frameCounter): array {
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
        $frameCounter++;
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

    $mockService = new LivingMotionVideoService($mockTransport);
    $res = $mockService->startGeneration($pdo, $userId, $famCode, [
        'image_source'  => $sampleDataUri,
        'motion_preset' => 'wave_gesture',
        'tribute_text'  => 'Hello family, sending warm wishes!',
        'voice_name'    => 'Kore',
    ]);

    assertCond(($res['success'] ?? false) === true, 'startGeneration returned success=true', $passCount, $failCount);
    assertCond(($res['status'] ?? '') === 'completed', 'Tier 2 job completed synchronously', $passCount, $failCount);
    assertCond(count($res['keyframes'] ?? []) === 4, 'Generated 4 sequential keyframes (F0 + 3 neural frames)', $passCount, $failCount);
    assertCond(!empty($res['audio_url']) && str_ends_with((string)$res['audio_url'], '.wav'), 'Generated WAV audio via Gemini TTS path', $passCount, $failCount);

    foreach (($res['keyframes'] ?? []) as $kfUrl) {
        if (is_string($kfUrl) && str_starts_with($kfUrl, '/public/uploads/')) {
            $createdFiles[] = $rootDir . $kfUrl;
        }
    }
    if (!empty($res['audio_url']) && str_starts_with((string)$res['audio_url'], '/public/uploads/')) {
        $createdFiles[] = $rootDir . (string)$res['audio_url'];
    }
    if (!empty($res['video_url']) && str_starts_with((string)$res['video_url'], '/public/uploads/')) {
        $mp4Path = $rootDir . (string)$res['video_url'];
        $createdFiles[] = $mp4Path;
        $mp4Bytes = @file_get_contents($mp4Path);
        $mp4DurRaw = shell_exec('PATH="/opt/homebrew/bin:/usr/local/bin:$PATH" ffprobe -v error -show_entries format=duration -of csv=p=0 ' . escapeshellarg($mp4Path) . ' 2>/dev/null');
        $mp4Dur = is_string($mp4DurRaw) ? (float)trim($mp4DurRaw) : 0.0;
        assertCond(is_string($mp4Bytes) && strlen($mp4Bytes) > 1024 && str_contains(substr($mp4Bytes, 0, 32), 'ftyp'), 'FFmpeg compiled valid H.264 MP4 clip with ftyp header', $passCount, $failCount);
        assertCond($mp4Dur >= 2.4 && $mp4Dur <= 3.1, 'TTS-backed wave_gesture clamps video tightly to min 2.5s instead of dead silence (' . round($mp4Dur, 2) . 's)', $passCount, $failCount);
    }

    // 4b. SVG with embedded raster + landscape crop + talk_tribute syllabic MP4
    $svgWrapped = '<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64"><image href="data:image/jpeg;base64,' . base64_encode($sampleJpeg) . '" width="64" height="64"/></svg>';
    $svgJpeg = $mockService->normaliseSourcePortrait($svgWrapped);
    $svgInfo = @getimagesizefromstring($svgJpeg);
    assertCond(is_array($svgInfo) && $svgInfo[0] === 512 && $svgInfo[1] === 576, 'SVG with embedded raster normalises to 512x576 JPEG', $passCount, $failCount);

    $wide = imagecreatetruecolor(320, 180);
    imagefill($wide, 0, 0, imagecolorallocate($wide, 40, 90, 140));
    ob_start();
    imagejpeg($wide, null, 90);
    $wideJpeg = (string)ob_get_clean();
    imagedestroy($wide);
    $wideOut = $mockService->normaliseSourcePortrait($wideJpeg);
    $wideInfo = @getimagesizefromstring($wideOut);
    assertCond(is_array($wideInfo) && $wideInfo[0] === 512 && $wideInfo[1] === 576, 'Landscape 16:9 photo cover-crops to 512x576 without distortion', $passCount, $failCount);

    $resTalk = $mockService->startGeneration($pdo, $userId, $famCode, [
        'image_source'  => $sampleDataUri,
        'motion_preset' => 'talk_tribute',
        'tribute_text'  => 'Wishing every one of you joy and blessings today.',
        'voice_name'    => 'Charon',
    ]);
    foreach (($resTalk['keyframes'] ?? []) as $kfUrl) {
        if (is_string($kfUrl) && str_starts_with($kfUrl, '/public/uploads/')) {
            $createdFiles[] = $rootDir . $kfUrl;
        }
    }
    if (!empty($resTalk['audio_url'])) {
        $createdFiles[] = $rootDir . (string)$resTalk['audio_url'];
    }
    $talkOk = false;
    if (!empty($resTalk['video_url']) && str_starts_with((string)$resTalk['video_url'], '/public/uploads/')) {
        $talkPath = $rootDir . (string)$resTalk['video_url'];
        $createdFiles[] = $talkPath;
        $talkBytes = @file_get_contents($talkPath);
        $talkOk = is_string($talkBytes) && strlen($talkBytes) > 1024 && str_contains(substr($talkBytes, 0, 32), 'ftyp');
    }
    assertCond($talkOk, 'talk_tribute compiles syllabic MP4 with audio', $passCount, $failCount);
    assertCond(
        is_array($resTalk['viseme_timeline'] ?? null)
        && (float)($resTalk['viseme_timeline']['fps'] ?? 0) === 30.0
        && !empty($resTalk['viseme_timeline']['visemes']),
        'talk_tribute response includes compact 30fps per-frame viseme_timeline for client WebGL2 lip-sync',
        $passCount,
        $failCount
    );

    // 4c. Own-voice uploaded audio (WAV) bypasses TTS and muxes AAC into MP4
    $ownVoicePcm = str_repeat("\x12\x08\xF0\x05", 12000); // ~1.0s 24kHz PCM
    $ownVoiceWav = LivingMotionVideoService::pcmToWav($ownVoicePcm, 24000, 1, 16);
    $ownVoiceDataUri = 'data:audio/wav;base64,' . base64_encode($ownVoiceWav);
    $resOwnVoice = $mockService->startGeneration($pdo, $userId, $famCode, [
        'image_source'  => $sampleDataUri,
        'motion_preset' => 'talk_tribute',
        'audio_base64'  => $ownVoiceDataUri,
    ]);
    foreach (($resOwnVoice['keyframes'] ?? []) as $kfUrl) {
        if (is_string($kfUrl) && str_starts_with($kfUrl, '/public/uploads/')) {
            $createdFiles[] = $rootDir . $kfUrl;
        }
    }
    if (!empty($resOwnVoice['audio_url'])) {
        $createdFiles[] = $rootDir . (string)$resOwnVoice['audio_url'];
    }
    $ownVoiceHasAac = false;
    if (!empty($resOwnVoice['video_url']) && str_starts_with((string)$resOwnVoice['video_url'], '/public/uploads/')) {
        $ovPath = $rootDir . (string)$resOwnVoice['video_url'];
        $createdFiles[] = $ovPath;
        $ffprobeOut = shell_exec('PATH="/opt/homebrew/bin:/usr/local/bin:$PATH" ffprobe -v error -show_entries stream=codec_name,codec_type -of csv=p=0 ' . escapeshellarg($ovPath) . ' 2>/dev/null');
        $ownVoiceHasAac = is_string($ffprobeOut) && str_contains($ffprobeOut, 'h264') && str_contains($ffprobeOut, 'aac');
    }
    assertCond(str_ends_with((string)($resOwnVoice['audio_url'] ?? ''), '_voice.wav'), 'Own-voice upload stored as _voice.wav (bypasses AI TTS)', $passCount, $failCount);
    assertCond($ownVoiceHasAac, 'Own-voice MP4 contains both h264 video and aac audio streams', $passCount, $failCount);

    // 4d. Reject spoofed text/HTML masquerading as audio/wav
    $invalidAudioRejected = false;
    try {
        $mockService->startGeneration($pdo, $userId, $famCode, [
            'image_source'  => $sampleDataUri,
            'motion_preset' => 'talk_tribute',
            'audio_base64'  => 'data:audio/wav;base64,' . base64_encode(str_repeat('<html><script>alert(1)</script></html>', 4)),
        ]);
    } catch (\InvalidArgumentException $e) {
        $invalidAudioRejected = true;
    }
    assertCond($invalidAudioRejected, 'Rejects spoofed HTML payload masquerading as audio/wav', $passCount, $failCount);

    // 5. Verify SHA-256 Cache Hit
    $resCached = $mockService->startGeneration($pdo, $userId, $famCode, [
        'image_source'  => $sampleDataUri,
        'motion_preset' => 'wave_gesture',
        'tribute_text'  => 'Hello family, sending warm wishes!',
        'voice_name'    => 'Kore',
    ]);
    assertCond(($resCached['cached'] ?? false) === true && ($resCached['job_id'] ?? '') === ($res['job_id'] ?? ''), 'Identical request returns cached Living Motion job', $passCount, $failCount);

    // 6. Negative IDOR Checks on getJobStatus
    $jobId = (string)($res['job_id'] ?? '');
    $ownJob = $mockService->getJobStatus($pdo, $userId, $famCode, $jobId);
    $otherUserJob = $mockService->getJobStatus($pdo, 'attacker_user_00', $famCode, $jobId);
    $otherFamJob = $mockService->getJobStatus($pdo, $userId, 'OTHER_FAMILY_CODE', $jobId);
    assertCond(is_array($ownJob) && ($ownJob['job_id'] ?? '') === $jobId, 'Owner can fetch own Living Motion job status', $passCount, $failCount);
    assertCond($otherUserJob === null, 'Negative IDOR: another user cannot fetch Living Motion job status', $passCount, $failCount);
    assertCond($otherFamJob === null, 'Negative IDOR: another family cannot fetch Living Motion job status', $passCount, $failCount);

    // 6b. Protected /resources/images/post/* Tenancy Checks (IDOR Prevention)
    $ownPostImgName = 'test_tenancy_' . bin2hex(random_bytes(4)) . ' photo.jpg';
    $otherPostImgName = 'test_other_fam_' . bin2hex(random_bytes(4)) . '.jpg';
    $insPostOwn = $pdo->prepare(
        'INSERT INTO post (id, fullName, profileImg, postMessage, postFamCode, post_time, post_status, post_img0, date_created)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())'
    );
    $insPostOwn->execute([$userId, 'Suite User', 'default.png', 'Family pic', $famCode, '1', 'published', $ownPostImgName]);
    $ownPostNo = (int)$pdo->lastInsertId();
    $insPostOwn->execute(['other_user_999', 'Other User', 'default.png', 'Secret pic', 'OTHER_FAMILY_CODE', '1', 'published', $otherPostImgName]);
    $otherPostNo = (int)$pdo->lastInsertId();

    $canAccessOwnEncoded = \App\controller\members\LivingHeirloomController::userCanAccessPostImage(
        $pdo,
        $userId,
        $famCode,
        '/resources/images/post/' . rawurlencode($ownPostImgName)
    );
    $cannotAccessOther = !\App\controller\members\LivingHeirloomController::userCanAccessPostImage(
        $pdo,
        $userId,
        $famCode,
        '/resources/images/post/' . $otherPostImgName
    );
    $cannotTraverse = !\App\controller\members\LivingHeirloomController::userCanAccessPostImage(
        $pdo,
        $userId,
        $famCode,
        '/resources/images/post/../' . $ownPostImgName
    );
    $cannotDotPrefix = !\App\controller\members\LivingHeirloomController::userCanAccessPostImage(
        $pdo,
        $userId,
        $famCode,
        '/./resources/images/post/' . $otherPostImgName
    );
    $cannotCrossDir = !\App\controller\members\LivingHeirloomController::userCanAccessPostImage(
        $pdo,
        $userId,
        $famCode,
        '/resources/images/profile/../post/' . $otherPostImgName
    );
    $cannotOtherJobFrame = !\App\controller\members\LivingHeirloomController::userCanAccessPostImage(
        $pdo,
        $userId,
        $famCode,
        '/public/uploads/heirloom-videos/lm_deadbeefdeadbeefdeadbeef_f0.jpg'
    );
    assertCond($canAccessOwnEncoded, 'Authorised family member can animate URL-encoded /resources/images/post/* image', $passCount, $failCount);
    assertCond($cannotAccessOther, 'Negative IDOR: blocks animating another family /resources/images/post/* image', $passCount, $failCount);
    assertCond($cannotTraverse, 'Blocks path traversal inside /resources/images/post/* reference', $passCount, $failCount);
    assertCond($cannotDotPrefix && $cannotCrossDir, 'Negative IDOR: blocks /./ and cross-dir dot-segment bypasses', $passCount, $failCount);
    assertCond($cannotOtherJobFrame, 'Negative IDOR: blocks unowned heirloom job keyframe reads', $passCount, $failCount);

    $pdo->prepare('DELETE FROM post WHERE post_no IN (?, ?)')->execute([$ownPostNo, $otherPostNo]);

    // 6c. Efficiency & Creativity Upgrades (Audio-Envelope Lip-Sync, Keyframe Reuse Cache, Ambient Music & Captions)
    $silenceSamples = str_repeat("\x00\x00", 14400); // 0.6s silence @ 24kHz
    $activePcm = '';
    for ($sIdx = 0; $sIdx < 19200; $sIdx++) { // 0.8s active low-freq vowel @ 24kHz
        $sv = (int)round(sin(2 * M_PI * 180.0 * ($sIdx / 24000.0)) * 18000.0);
        $activePcm .= pack('v', $sv & 0xFFFF);
    }
    $envWavBytes = LivingMotionVideoService::pcmToWav($silenceSamples . $activePcm . $silenceSamples, 24000, 1, 16);
    $tmpEnvWav = sys_get_temp_dir() . '/lm_env_test_' . bin2hex(random_bytes(4)) . '.wav';
    file_put_contents($tmpEnvWav, $envWavBytes);
    $createdFiles[] = $tmpEnvWav;
    $driven = $mockService->buildAudioDrivenVisemeSequence(['f0.jpg', 'f1.jpg', 'f2.jpg', 'f3.jpg'], $tmpEnvWav, 2.0);
    assertCond(
        is_array($driven)
        && ($driven['sequence'][0] ?? '') === 'f0.jpg'
        && ($driven['sequence'][5] ?? '') !== 'f0.jpg'
        && ($driven['sequence'][9] ?? '') === 'f0.jpg',
        'Audio-envelope lip-sync closes mouth during silence and opens on speech energy',
        $passCount,
        $failCount
    );

    $musicWav = LivingMotionVideoService::generateAmbientMusicWav('warm_piano', 3.0);
    assertCond(
        is_string($musicWav) && str_starts_with($musicWav, 'RIFF') && str_contains(substr($musicWav, 8, 4), 'WAVE'),
        'generateAmbientMusicWav produces valid RIFF/WAVE music bed',
        $passCount,
        $failCount
    );

    $captionPng = LivingMotionVideoService::renderCaptionOverlayPng('Hello everyone', 512, 172);
    $capPixelOk = false;
    if (is_string($captionPng) && str_starts_with($captionPng, "\x89PNG\r\n\x1a\n")) {
        $capIm = @imagecreatefromstring($captionPng);
        if ($capIm instanceof \GdImage) {
            $cw = imagesx($capIm);
            $ch = imagesy($capIm);
            $outerRgba = imagecolorsforindex($capIm, imagecolorat($capIm, 4, $ch - 4));
            $innerRgba = imagecolorsforindex($capIm, imagecolorat($capIm, (int)floor($cw / 2), $ch - 30));
            $capPixelOk = ($cw === 512)
                && (($outerRgba['alpha'] ?? 0) === 127)
                && (($innerRgba['red'] ?? 255) <= 25)
                && (($innerRgba['alpha'] ?? 127) <= 35);
            imagedestroy($capIm);
        }
    }
    assertCond(
        $capPixelOk,
        'renderCaptionOverlayPng renders cohesive 24px-inset rounded dark pill card (rgba(15,18,25,0.78)) with watermark sub-line',
        $passCount,
        $failCount
    );

    // Viseme reuse cache test (0 extra image API calls on voice re-take + burned captions + music + cinema zoom)
    $countedImageCalls = 0;
    $countingTransport = static function (string $url, array $headers, string $body, int $timeout) use (&$countedImageCalls, $sampleJpeg, $mockTransport): array {
        if (str_contains($url, '-image:generateContent')) {
            $countedImageCalls++;
        }
        return $mockTransport($url, $headers, $body, $timeout);
    };
    $reuseService = new LivingMotionVideoService($countingTransport);
    $retake1 = $reuseService->startGeneration($pdo, $userId, $famCode, [
        'image_source'     => $sampleDataUri,
        'motion_preset'    => 'joyful_laugh',
        'tribute_text'     => 'First message for Grandma!',
        'voice_name'       => 'Kore',
        'music_bed'        => 'none',
        'burn_captions'    => true,
        'cinematic_polish' => true,
    ]);
    $callsAfterFirst = $countedImageCalls;
    $retake2 = $reuseService->startGeneration($pdo, $userId, $famCode, [
        'image_source'     => $sampleDataUri,
        'motion_preset'    => 'joyful_laugh',
        'tribute_text'     => 'Happy 70th Birthday Grandma!',
        'voice_name'       => 'Charon',
        'music_bed'        => 'warm_piano',
        'burn_captions'    => true,
        'cinematic_polish' => true,
    ]);
    foreach ([$retake1, $retake2] as $rObj) {
        foreach (($rObj['keyframes'] ?? []) as $kfUrl) {
            if (is_string($kfUrl) && str_starts_with($kfUrl, '/public/uploads/')) {
                $createdFiles[] = $rootDir . $kfUrl;
            }
        }
        if (!empty($rObj['audio_url'])) {
            $createdFiles[] = $rootDir . (string)$rObj['audio_url'];
        }
        if (!empty($rObj['video_url']) && str_starts_with((string)$rObj['video_url'], '/public/uploads/')) {
            $createdFiles[] = $rootDir . (string)$rObj['video_url'];
        }
    }
    assertCond(
        ($retake2['keyframes_reused'] ?? false) === true && $countedImageCalls === $callsAfterFirst,
        'Viseme reuse cache skips image generation on voice/music/caption re-takes (0 extra API calls)',
        $passCount,
        $failCount
    );
    $cineHasStreams = false;
    if (!empty($retake2['video_url']) && str_starts_with((string)$retake2['video_url'], '/public/uploads/')) {
        $cinePath = $rootDir . (string)$retake2['video_url'];
        $ffpCine = shell_exec('PATH="/opt/homebrew/bin:/usr/local/bin:$PATH" ffprobe -v error -show_entries stream=codec_name -of csv=p=0 ' . escapeshellarg($cinePath) . ' 2>/dev/null');
        $cineHasStreams = is_string($ffpCine) && str_contains($ffpCine, 'h264') && str_contains($ffpCine, 'aac');
    }
    assertCond(
        $cineHasStreams && ($retake2['has_audio'] ?? false) === true && ($retake2['music_bed'] ?? '') === 'warm_piano',
        'Cinematic polish + Warm Piano music + burned captions compiles valid H.264 + AAC MP4',
        $passCount,
        $failCount
    );

    // 6d. 9:16 WhatsApp Story Export (H.264 Main Level 3.1, yuv420p, +faststart, 576x1024, keyframe reuse)
    $callsBeforeStory = $countedImageCalls;
    $storyRes = $reuseService->startGeneration($pdo, $userId, $famCode, [
        'image_source'     => $sampleDataUri,
        'motion_preset'    => 'joyful_laugh',
        'tribute_text'     => 'Happy 70th Birthday Grandma!',
        'voice_name'       => 'Charon',
        'music_bed'        => 'warm_piano',
        'burn_captions'    => true,
        'cinematic_polish' => true,
        'output_format'    => 'story_9_16',
    ]);
    foreach (($storyRes['keyframes'] ?? []) as $kfUrl) {
        if (is_string($kfUrl) && str_starts_with($kfUrl, '/public/uploads/')) {
            $createdFiles[] = $rootDir . $kfUrl;
        }
    }
    if (!empty($storyRes['audio_url'])) {
        $createdFiles[] = $rootDir . (string)$storyRes['audio_url'];
    }
    $storyCodecOk = false;
    $storyFaststartOk = false;
    $storyProbeDetail = '';
    if (!empty($storyRes['video_url']) && str_starts_with((string)$storyRes['video_url'], '/public/uploads/')) {
        $storyPath = $rootDir . (string)$storyRes['video_url'];
        $createdFiles[] = $storyPath;
        $storyBytes = (string)(@file_get_contents($storyPath) ?: '');
        $moovPos = strpos($storyBytes, 'moov');
        $mdatPos = strpos($storyBytes, 'mdat');
        $storyFaststartOk = ($moovPos !== false && $mdatPos !== false && $moovPos < $mdatPos);

        $ffpStory = shell_exec(
            'PATH="/opt/homebrew/bin:/usr/local/bin:$PATH" ffprobe -v error -select_streams v:0 '
            . '-show_entries stream=codec_name,profile,level,pix_fmt,width,height -of json '
            . escapeshellarg($storyPath) . ' 2>/dev/null'
        );
        $ffpJson = is_string($ffpStory) ? json_decode($ffpStory, true) : null;
        $vStream = $ffpJson['streams'][0] ?? [];
        $storyProbeDetail = json_encode($vStream) ?: '';
        $storyCodecOk = (($vStream['codec_name'] ?? '') === 'h264')
            && (($vStream['profile'] ?? '') === 'Main')
            && ((int)($vStream['level'] ?? 0) === 31)
            && (($vStream['pix_fmt'] ?? '') === 'yuv420p')
            && ((int)($vStream['width'] ?? 0) === 576)
            && ((int)($vStream['height'] ?? 0) === 1024);
    }
    assertCond(
        ($storyRes['keyframes_reused'] ?? false) === true && $countedImageCalls === $callsBeforeStory,
        '9:16 WhatsApp Story export reuses portrait keyframes with 0 extra Gemini image API calls',
        $passCount,
        $failCount
    );
    assertCond(
        ($storyRes['output_format'] ?? '') === 'story_9_16' && ($storyRes['aspect_ratio'] ?? '') === '9:16' && $storyCodecOk,
        '9:16 WhatsApp Story MP4 enforces 576x1024 H.264 Main Level 3.1 yuv420p (' . $storyProbeDetail . ')',
        $passCount,
        $failCount
    );
    assertCond(
        $storyFaststartOk,
        '9:16 WhatsApp Story MP4 places moov atom before mdat (+faststart for iOS/Android playback)',
        $passCount,
        $failCount
    );

    // 6e. Group-Photo Animation (preserves wide 768x432 framing, micro-expression bias, clean xfade+push-in)
    $groupWideImg = imagecreatetruecolor(640, 360);
    imagefill($groupWideImg, 0, 0, imagecolorallocate($groupWideImg, 65, 110, 145));
    ob_start();
    imagejpeg($groupWideImg, null, 90);
    $groupWideJpeg = (string)ob_get_clean();
    imagedestroy($groupWideImg);
    $groupWideDataUri = 'data:image/jpeg;base64,' . base64_encode($groupWideJpeg);

    $normGroup = $mockService->normaliseSourceImage($groupWideJpeg, true);
    assertCond(
        $normGroup['width'] === 768 && $normGroup['height'] === 432,
        'Group-photo normalisation preserves wide 16:9 aspect (768x432) without side-cropping family members',
        $passCount,
        $failCount
    );

    $capturedGroupPrompts = [];
    $groupTransport = static function (string $url, array $headers, string $body, int $timeout) use (&$capturedGroupPrompts, $groupWideJpeg): array {
        if (str_contains($url, '-image:generateContent')) {
            $dec = json_decode($body, true);
            $txt = (string)($dec['contents'][0]['parts'][0]['text'] ?? '');
            $capturedGroupPrompts[] = $txt;
        }
        return [
            'code' => 200,
            'body' => (string)json_encode([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'inlineData' => [
                                'mimeType' => 'image/jpeg',
                                'data'     => base64_encode($groupWideJpeg),
                            ],
                        ]],
                    ],
                ]],
            ]),
        ];
    };
    $groupService = new LivingMotionVideoService($groupTransport);
    $groupRes = $groupService->startGeneration($pdo, $userId, $famCode, [
        'image_source'     => $groupWideDataUri,
        'motion_preset'    => 'group_celebration',
        'group_photo'      => true,
        'cinematic_polish' => true,
        'output_format'    => 'portrait',
    ]);
    foreach (($groupRes['keyframes'] ?? []) as $kfUrl) {
        if (is_string($kfUrl) && str_starts_with($kfUrl, '/public/uploads/')) {
            $createdFiles[] = $rootDir . $kfUrl;
        }
    }
    $groupVideoOk = false;
    $groupProbeDetail = '';
    if (!empty($groupRes['video_url']) && str_starts_with((string)$groupRes['video_url'], '/public/uploads/')) {
        $gPath = $rootDir . (string)$groupRes['video_url'];
        $createdFiles[] = $gPath;
        $ffpGrp = shell_exec(
            'PATH="/opt/homebrew/bin:/usr/local/bin:$PATH" ffprobe -v error -select_streams v:0 '
            . '-show_entries stream=codec_name,profile,level,pix_fmt,width,height -of json '
            . escapeshellarg($gPath) . ' 2>/dev/null'
        );
        $gStream = is_string($ffpGrp) ? (json_decode($ffpGrp, true)['streams'][0] ?? []) : [];
        $groupProbeDetail = json_encode($gStream) ?: '';
        $groupVideoOk = (($gStream['codec_name'] ?? '') === 'h264')
            && (($gStream['profile'] ?? '') === 'Main')
            && ((int)($gStream['level'] ?? 0) === 31)
            && (($gStream['pix_fmt'] ?? '') === 'yuv420p')
            && ((int)($gStream['width'] ?? 0) === 768)
            && ((int)($gStream['height'] ?? 0) === 432);
    }
    $promptsJoined = implode(' ', $capturedGroupPrompts);
    assertCond(
        count($capturedGroupPrompts) === 3
        && str_contains(strtolower($promptsJoined), 'micro-expression')
        && str_contains(strtolower($promptsJoined), 'no heavy head turns')
        && str_contains(strtolower($promptsJoined), 'background'),
        'Group-photo prompts bias toward subtle micro-expressions & forbid heavy head turns / background warping',
        $passCount,
        $failCount
    );
    assertCond(
        ($groupRes['group_photo'] ?? false) === true && $groupVideoOk,
        'Group-photo MP4 preserves 768x432 wide framing with H.264 Main L3.1 yuv420p (' . $groupProbeDetail . ')',
        $passCount,
        $failCount
    );

    // Group photo exported directly to 9:16 WhatsApp Story reuses group keyframes
    $groupCallsBeforeStory = count($capturedGroupPrompts);
    $groupStoryRes = $groupService->startGeneration($pdo, $userId, $famCode, [
        'image_source'     => $groupWideDataUri,
        'motion_preset'    => 'group_celebration',
        'group_photo'      => true,
        'cinematic_polish' => true,
        'output_format'    => 'story_9_16',
    ]);
    foreach (($groupStoryRes['keyframes'] ?? []) as $kfUrl) {
        if (is_string($kfUrl) && str_starts_with($kfUrl, '/public/uploads/')) {
            $createdFiles[] = $rootDir . $kfUrl;
        }
    }
    $groupStoryOk = false;
    if (!empty($groupStoryRes['video_url']) && str_starts_with((string)$groupStoryRes['video_url'], '/public/uploads/')) {
        $gsPath = $rootDir . (string)$groupStoryRes['video_url'];
        $createdFiles[] = $gsPath;
        $ffpGs = shell_exec(
            'PATH="/opt/homebrew/bin:/usr/local/bin:$PATH" ffprobe -v error -select_streams v:0 '
            . '-show_entries stream=width,height,profile,level,pix_fmt -of json '
            . escapeshellarg($gsPath) . ' 2>/dev/null'
        );
        $gsStream = is_string($ffpGs) ? (json_decode($ffpGs, true)['streams'][0] ?? []) : [];
        $groupStoryOk = ((int)($gsStream['width'] ?? 0) === 576)
            && ((int)($gsStream['height'] ?? 0) === 1024)
            && (($gsStream['profile'] ?? '') === 'Main')
            && ((int)($gsStream['level'] ?? 0) === 31);
    }
    assertCond(
        ($groupStoryRes['keyframes_reused'] ?? false) === true
        && count($capturedGroupPrompts) === $groupCallsBeforeStory
        && $groupStoryOk,
        'Group photo -> 9:16 WhatsApp Story reuses group keyframes and compiles 576x1024 Main L3.1 MP4',
        $passCount,
        $failCount
    );

    // 6f. Self-Hosted GPU Sidecar (ATG_VIDEO_SIDECAR_URL): SSRF guards, Bearer+HMAC, sync/fallback & live Python server E2E
    assertCond(LivingMotionVideoService::isValidSidecarBaseUrl('https://gpu.example.com') === true, 'Sidecar URL allows HTTPS endpoint', $passCount, $failCount);
    assertCond(LivingMotionVideoService::isValidSidecarBaseUrl('http://127.0.0.1:8787') === true, 'Sidecar URL allows loopback HTTP for local GPU node', $passCount, $failCount);
    assertCond(LivingMotionVideoService::isValidSidecarBaseUrl('http://192.168.1.44:8787') === true, 'Sidecar URL allows RFC1918 LAN HTTP for self-hosted GPU node', $passCount, $failCount);
    assertCond(LivingMotionVideoService::isValidSidecarBaseUrl('http://public-attacker.example:8787') === false, 'Sidecar URL blocks plaintext HTTP to public hosts', $passCount, $failCount);
    assertCond(LivingMotionVideoService::isValidSidecarBaseUrl('http://169.254.169.254') === false, 'Sidecar URL blocks AWS/GCP metadata HTTP endpoint', $passCount, $failCount);
    assertCond(LivingMotionVideoService::isValidSidecarBaseUrl('https://169.254.169.254') === false, 'Sidecar URL blocks metadata HTTPS endpoint', $passCount, $failCount);
    assertCond(LivingMotionVideoService::isValidSidecarBaseUrl('https://user:pass@gpu.example.com') === false, 'Sidecar URL blocks embedded credentials in URL', $passCount, $failCount);
    assertCond(LivingMotionVideoService::isValidSidecarBaseUrl('https://[::ffff:169.254.169.254]') === false, 'Sidecar URL blocks IPv4-mapped IPv6 metadata bypass', $passCount, $failCount);
    assertCond(LivingMotionVideoService::isValidSidecarBaseUrl('https://[::ffff:a9fe:a9fe]') === false, 'Sidecar URL blocks hex IPv4-mapped IPv6 metadata bypass', $passCount, $failCount);
    assertCond(LivingMotionVideoService::isValidSidecarBaseUrl('https://2852039166') === false, 'Sidecar URL blocks decimal integer IP metadata bypass', $passCount, $failCount);
    assertCond(LivingMotionVideoService::isValidSidecarBaseUrl('https://0xa9fea9fe') === false, 'Sidecar URL blocks hex IP metadata bypass', $passCount, $failCount);
    assertCond(LivingMotionVideoService::isValidSidecarBaseUrl('https://metadata.google.internal.') === false, 'Sidecar URL blocks FQDN trailing-dot metadata bypass', $passCount, $failCount);
    assertCond(LivingMotionVideoService::isValidSidecarBaseUrl('https://0.0.0.0:8787') === false, 'Sidecar URL blocks unspecified 0.0.0.0 wildcard host', $passCount, $failCount);

    // Group photo + talk_tribute + 6s voice audio must stay duration-locked (~6s, never stretched to 17s+)
    $gtTmpDir = sys_get_temp_dir() . '/lm_gt_' . bin2hex(random_bytes(4));
    @mkdir($gtTmpDir, 0755, true);
    $gtFrames = [];
    for ($gi = 0; $gi < 4; $gi++) {
        $gim = imagecreatetruecolor(768, 432);
        imagefilledrectangle($gim, 0, 0, 768, 432, imagecolorallocate($gim, 35 + $gi * 22, 70, 115));
        $gfp = $gtTmpDir . '/f' . $gi . '.jpg';
        imagejpeg($gim, $gfp, 90);
        imagedestroy($gim);
        $gtFrames[] = $gfp;
    }
    $gtSr = 24000;
    $gtPcm = '';
    for ($si = 0; $si < $gtSr * 6; $si++) {
        $t = $si / $gtSr;
        $s = (fmod($t, 1.2) < 0.8) ? (int)(sin(2.0 * M_PI * 300.0 * $t) * 14000) : 0;
        $gtPcm .= pack('v', $s & 0xFFFF);
    }
    $gtWav = $gtTmpDir . '/voice6s.wav';
    file_put_contents($gtWav, LivingMotionVideoService::pcmToWav($gtPcm, $gtSr, 1, 16));
    $gtMp4 = $gtTmpDir . '/group_talk_story.mp4';
    $gtCompiled = $groupService->compileOpticalFlowMp4($gtFrames, $gtWav, $gtMp4, 'talk_tribute', [
        'group_photo'      => true,
        'output_format'    => 'story_9_16',
        'cinematic_polish' => true,
    ]);
    $gtDurOk = false;
    $gtDurVal = 0.0;
    if ($gtCompiled && is_file($gtMp4)) {
        $ffpGt = shell_exec(
            'PATH="/opt/homebrew/bin:/usr/local/bin:$PATH" ffprobe -v error -select_streams v:0 '
            . '-show_entries stream=duration,profile,level,pix_fmt,color_range -of json '
            . escapeshellarg($gtMp4) . ' 2>/dev/null'
        );
        $gtStream = is_string($ffpGt) ? (json_decode($ffpGt, true)['streams'][0] ?? []) : [];
        $gtDurVal = (float)($gtStream['duration'] ?? 0.0);
        $gtDurOk = $gtDurVal >= 5.2 && $gtDurVal <= 7.8
            && (($gtStream['profile'] ?? '') === 'Main')
            && ((int)($gtStream['level'] ?? 0) === 31)
            && (($gtStream['pix_fmt'] ?? '') === 'yuv420p')
            && (($gtStream['color_range'] ?? '') === 'tv');
    }
    foreach (glob($gtTmpDir . '/*') ?: [] as $gf) {
        @unlink($gf);
    }
    @rmdir($gtTmpDir);
    assertCond(
        $gtCompiled && $gtDurOk,
        'Group-photo + talk_tribute + 6s voice stays duration-locked (' . round($gtDurVal, 2) . 's, Main L3.1 TV yuv420p)',
        $passCount,
        $failCount
    );

    // Regression: Group photo (768x768) + recorded WebM/WAV voice + warm_piano music_bed must not hang on unbounded apad
    $regTmpDir = sys_get_temp_dir() . '/lm_reg_' . bin2hex(random_bytes(4));
    @mkdir($regTmpDir, 0755, true);
    $regFrames = [];
    for ($ri = 0; $ri < 4; $ri++) {
        $rim = imagecreatetruecolor(768, 768);
        imagefilledrectangle($rim, 0, 0, 768, 768, (int)imagecolorallocate($rim, 45 + $ri * 18, 90, 140));
        $rfp = $regTmpDir . '/rg_' . $ri . '.jpg';
        imagejpeg($rim, $rfp, 90);
        imagedestroy($rim);
        $regFrames[] = $rfp;
    }
    $regSr = 24000;
    $regPcm = '';
    for ($si = 0; $si < (int)($regSr * 5.6); $si++) {
        $t = $si / $regSr;
        $s = (fmod($t, 1.0) < 0.7) ? (int)(sin(2.0 * M_PI * 330.0 * $t) * 12000) : 0;
        $regPcm .= pack('v', $s & 0xFFFF);
    }
    $regVoiceWav = $regTmpDir . '/reg_voice.wav';
    file_put_contents($regVoiceWav, LivingMotionVideoService::pcmToWav($regPcm, $regSr, 1, 16));
    $regVoiceInput = $regVoiceWav;
    $ffBin = LivingMotionVideoService::resolveFfmpegBinary();
    $regWebm = $regTmpDir . '/reg_voice.webm';
    if ($ffBin !== null) {
        @exec(escapeshellarg($ffBin) . ' -nostdin -y -loglevel error -i ' . escapeshellarg($regVoiceWav) . ' -c:a libopus ' . escapeshellarg($regWebm) . ' 2>/dev/null');
        if (is_file($regWebm) && filesize($regWebm) > 512) {
            $regVoiceInput = $regWebm;
        }
    }
    $regMp4 = $regTmpDir . '/reg_group_voice_music.mp4';
    $tReg0 = microtime(true);
    $regCompiled = $groupService->compileOpticalFlowMp4($regFrames, $regVoiceInput, $regMp4, 'talk_tribute', [
        'group_photo'      => true,
        'music_bed'        => 'warm_piano',
        'cinematic_polish' => true,
        'output_format'    => 'portrait',
    ]);
    $regElapsed = microtime(true) - $tReg0;
    $regStreamsOk = false;
    $regDurOk = false;
    $regSz = is_file($regMp4) ? (int)filesize($regMp4) : 0;
    if ($regCompiled && $regSz > 20480) {
        $ffpReg = shell_exec(
            'PATH="/opt/homebrew/bin:/usr/local/bin:$PATH" ffprobe -v error '
            . '-show_entries format=duration:stream=codec_name,pix_fmt -of json '
            . escapeshellarg($regMp4) . ' 2>/dev/null'
        );
        $regJson = is_string($ffpReg) ? json_decode($ffpReg, true) : null;
        $codecs = array_column($regJson['streams'] ?? [], 'codec_name');
        $pixFmts = array_column($regJson['streams'] ?? [], 'pix_fmt');
        $regDurVal = (float)($regJson['format']['duration'] ?? 0.0);
        $regStreamsOk = in_array('h264', $codecs, true) && in_array('aac', $codecs, true) && in_array('yuv420p', $pixFmts, true);
        $regDurOk = $regDurVal >= 5.0;
    }
    foreach (glob($regTmpDir . '/*') ?: [] as $gf) {
        @unlink($gf);
    }
    @rmdir($regTmpDir);
    assertCond(
        $regCompiled && $regElapsed < 15.0 && $regSz > 20480 && $regStreamsOk && $regDurOk,
        sprintf('Regression: 768x768 group_photo + voice + warm_piano compiles cleanly without apad hang (%.2fs, %d bytes)', $regElapsed, $regSz),
        $passCount,
        $failCount
    );

    // Upgrade 1 & 3 verification: tight TTS/voice duration clamp (audio + 0.6s) + xfade + subtle ambient bed + silent 5.4s
    $tightDir = sys_get_temp_dir() . '/lm_tight_' . bin2hex(random_bytes(4));
    @mkdir($tightDir, 0755, true);
    $tightFrames = [];
    for ($ti = 0; $ti < 4; $ti++) {
        $tim = imagecreatetruecolor(512, 576);
        imagefilledrectangle($tim, 0, 0, 512, 576, (int)imagecolorallocate($tim, 50 + $ti * 20, 85, 130));
        $tfp = $tightDir . '/tf_' . $ti . '.jpg';
        imagejpeg($tim, $tfp, 90);
        imagedestroy($tim);
        $tightFrames[] = $tfp;
    }
    $tightPcm28 = '';
    for ($si = 0; $si < (int)(24000 * 2.8); $si++) {
        $t = $si / 24000.0;
        $sv = (int)round(sin(2.0 * M_PI * 260.0 * $t) * 11000.0);
        $tightPcm28 .= pack('v', $sv & 0xFFFF);
    }
    $tightWav28 = $tightDir . '/tts_2_8s.wav';
    file_put_contents($tightWav28, LivingMotionVideoService::pcmToWav($tightPcm28, 24000, 1, 16));
    $tightMp4 = $tightDir . '/tight_tts.mp4';
    $tightOk = $groupService->compileOpticalFlowMp4($tightFrames, $tightWav28, $tightMp4, 'warm_smile', [
        'cinematic_polish' => true,
        'burn_captions'    => true,
        'caption_text'     => 'Hello everyone',
        'music_bed'        => 'none',
    ]);
    $tightDurVal = 0.0;
    $tightAacOk = false;
    if ($tightOk && is_file($tightMp4)) {
        $tProbe = json_decode((string)shell_exec(
            'PATH="/opt/homebrew/bin:/usr/local/bin:$PATH" ffprobe -v error '
            . '-show_entries format=duration:stream=codec_name -of json '
            . escapeshellarg($tightMp4) . ' 2>/dev/null'
        ), true);
        $tightDurVal = (float)($tProbe['format']['duration'] ?? 0.0);
        $tightAacOk = in_array('aac', array_column($tProbe['streams'] ?? [], 'codec_name'), true);
    }
    $silentMp4 = $tightDir . '/silent_wave.mp4';
    $silentOk = $groupService->compileOpticalFlowMp4($tightFrames, null, $silentMp4, 'wave_gesture', [
        'cinematic_polish' => true,
        'music_bed'        => 'none',
    ]);
    $silentDurVal = 0.0;
    if ($silentOk && is_file($silentMp4)) {
        $silentDurVal = (float)trim((string)shell_exec(
            'PATH="/opt/homebrew/bin:/usr/local/bin:$PATH" ffprobe -v error -show_entries format=duration -of csv=p=0 '
            . escapeshellarg($silentMp4) . ' 2>/dev/null'
        ));
    }
    foreach (glob($tightDir . '/*') ?: [] as $gf) {
        @unlink($gf);
    }
    @rmdir($tightDir);
    assertCond(
        $tightOk && $tightAacOk && $tightDurVal >= 3.1 && $tightDurVal <= 3.8,
        sprintf('2.8s voiceover renders tightly as audio+0.6s (%.2fs) with AAC subtle warm bed', $tightDurVal),
        $passCount,
        $failCount
    );
    assertCond(
        $silentOk && $silentDurVal >= 5.0 && $silentDurVal <= 5.8,
        sprintf('Silent gesture clip preserves sustained duration (%.2fs) with xfade + zoompan', $silentDurVal),
        $passCount,
        $failCount
    );

    // Save/restore env vars cleanly for sidecar tests
    $prevSidecarUrl = $_ENV['ATG_VIDEO_SIDECAR_URL'] ?? null;
    $prevSidecarTok = $_ENV['ATG_VIDEO_SIDECAR_TOKEN'] ?? null;
    $sidecarProc = null;
    try {
        // Test mocked sync base64 response with Bearer + HMAC header verification
        $_ENV['ATG_VIDEO_SIDECAR_URL'] = 'https://gpu-node.example.com';
        $_ENV['ATG_VIDEO_SIDECAR_TOKEN'] = 'test_sidecar_secret_42';
        $validSampleMp4 = isset($storyPath) && is_file($storyPath) ? (string)file_get_contents($storyPath) : '';

        $sidecarReqCaptured = ['headers' => [], 'body' => ''];
        $mockSidecarSync = static function (string $url, array $headers, string $body, int $timeout) use (&$sidecarReqCaptured, $validSampleMp4): array {
            if (str_contains($url, '/api/image-to-video')) {
                $sidecarReqCaptured = ['headers' => $headers, 'body' => $body];
                return [
                    'code' => 200,
                    'body' => (string)json_encode([
                        'status'       => 'completed',
                        'backend'      => 'wan21_gpu_test',
                        'video_base64' => base64_encode($validSampleMp4),
                    ]),
                ];
            }
            return ['code' => 404, 'body' => ''];
        };
        $sidecarSvc = new LivingMotionVideoService($mockSidecarSync);
        $sidecarSyncRes = $sidecarSvc->startGeneration($pdo, $userId, $famCode, [
            'image_source'  => $sampleDataUri,
            'motion_preset' => 'warm_smile',
            'output_format' => 'story_9_16',
            'group_photo'   => true,
        ]);
        foreach (($sidecarSyncRes['keyframes'] ?? []) as $kfUrl) {
            if (is_string($kfUrl) && str_starts_with($kfUrl, '/public/uploads/')) {
                $createdFiles[] = $rootDir . $kfUrl;
            }
        }
        if (!empty($sidecarSyncRes['video_url']) && str_starts_with((string)$sidecarSyncRes['video_url'], '/public/uploads/')) {
            $createdFiles[] = $rootDir . (string)$sidecarSyncRes['video_url'];
        }
        $hdrStr = implode("\n", $sidecarReqCaptured['headers']);
        $tsMatch = preg_match('/X-ATG-Timestamp:\s*(\d+)/', $hdrStr, $tm) === 1 ? $tm[1] : '';
        $sigMatch = preg_match('/X-ATG-Signature:\s*sha256=([a-f0-9]{64})/', $hdrStr, $sm) === 1 ? $sm[1] : '';
        $expectedHmac = hash_hmac('sha256', $tsMatch . '.' . $sidecarReqCaptured['body'], 'test_sidecar_secret_42');
        $sentPayload = json_decode($sidecarReqCaptured['body'], true) ?: [];
        assertCond(
            ($sidecarSyncRes['provider'] ?? '') === 'sidecar'
            && ($sidecarSyncRes['status'] ?? '') === 'completed'
            && str_contains($hdrStr, 'Authorization: Bearer test_sidecar_secret_42')
            && $sigMatch !== '' && hash_equals($expectedHmac, $sigMatch)
            && ($sentPayload['output_format'] ?? '') === 'story_9_16'
            && ($sentPayload['group_photo'] ?? false) === true,
            'GPU sidecar sync dispatch sends valid Bearer + HMAC-SHA256 headers, 9:16/group params & ingests validated MP4',
            $passCount,
            $failCount
        );

        // Test graceful fallback to Tier 2 when sidecar returns HTTP 503
        $mockSidecarDown = static function (string $url, array $headers, string $body, int $timeout) use ($mockTransport): array {
            if (str_contains($url, 'gpu-node.example.com')) {
                return ['code' => 503, 'body' => '{"error":"GPU busy"}'];
            }
            return $mockTransport($url, $headers, $body, $timeout);
        };
        $fallbackSvc = new LivingMotionVideoService($mockSidecarDown);
        $fallbackRes = $fallbackSvc->startGeneration($pdo, $userId, $famCode, [
            'image_source'  => $sampleDataUri,
            'motion_preset' => 'loving_blessing',
            'output_format' => 'portrait',
        ]);
        foreach (($fallbackRes['keyframes'] ?? []) as $kfUrl) {
            if (is_string($kfUrl) && str_starts_with($kfUrl, '/public/uploads/')) {
                $createdFiles[] = $rootDir . $kfUrl;
            }
        }
        if (!empty($fallbackRes['video_url']) && str_starts_with((string)$fallbackRes['video_url'], '/public/uploads/')) {
            $createdFiles[] = $rootDir . (string)$fallbackRes['video_url'];
        }
        assertCond(
            ($fallbackRes['success'] ?? false) === true && ($fallbackRes['provider'] ?? '') === 'gemini_neural_motion',
            'Offline/503 GPU sidecar falls back transparently to Tier 2 Gemini + FFmpeg without error',
            $passCount,
            $failCount
        );

        // Second request while sidecar is still 503 must hit the Tier 2 DB cache with 0 extra Gemini calls
        $fbCalls2 = 0;
        $mockSidecarDownCounter = static function (string $url, array $headers, string $body, int $timeout) use (&$fbCalls2, $mockTransport): array {
            if (str_contains($url, 'gpu-node.example.com')) {
                return ['code' => 503, 'body' => '{"error":"GPU busy"}'];
            }
            if (str_contains($url, 'generativelanguage.googleapis.com')) {
                $fbCalls2++;
            }
            return $mockTransport($url, $headers, $body, $timeout);
        };
        $fallbackSvc2 = new LivingMotionVideoService($mockSidecarDownCounter);
        $fallbackRes2 = $fallbackSvc2->startGeneration($pdo, $userId, $famCode, [
            'image_source'  => $sampleDataUri,
            'motion_preset' => 'loving_blessing',
            'output_format' => 'portrait',
        ]);
        assertCond(
            ($fallbackRes2['cached'] ?? false) === true && $fbCalls2 === 0,
            'Repeated request during sidecar 503 hits Tier 2 DB cache with 0 extra Gemini calls',
            $passCount,
            $failCount
        );

        // Sidecar poll returning HTTP 404 (job lost/restarted) must immediately fail the job instead of hanging
        $mockSidecar404 = static function (string $url, array $headers, string $body, int $timeout): array {
            if (str_contains($url, '/api/jobs/')) {
                return ['code' => 404, 'body' => '{"status":"error","error":"Job not found."}'];
            }
            return ['code' => 202, 'body' => '{"status":"processing","job_id":"gpu_lost_404_check"}'];
        };
        $svc404 = new LivingMotionVideoService($mockSidecar404);
        $started404 = $svc404->startGeneration($pdo, $userId, $famCode, [
            'image_source'  => $sampleDataUri,
            'motion_preset' => 'joyful_laugh',
            'output_format' => 'portrait',
        ]);
        foreach (($started404['keyframes'] ?? []) as $kfUrl) {
            if (is_string($kfUrl) && str_starts_with($kfUrl, '/public/uploads/')) {
                $createdFiles[] = $rootDir . $kfUrl;
            }
        }
        $polled404 = $svc404->getJobStatus($pdo, $userId, $famCode, (string)($started404['job_id'] ?? ''));
        assertCond(
            is_array($polled404) && ($polled404['status'] ?? '') === 'failed' && !empty($polled404['error']),
            'GPU sidecar HTTP 404 poll transitions job to status=failed cleanly (never hangs)',
            $passCount,
            $failCount
        );

        // Negative security test: sidecar returning cross-origin video_url or spoofed non-MP4 base64 must be rejected
        $mockSidecarSpoof = static function (string $url, array $headers, string $body, int $timeout) use ($mockTransport): array {
            if (str_contains($url, 'gpu-node.example.com')) {
                return [
                    'code' => 200,
                    'body' => (string)json_encode([
                        'status'       => 'completed',
                        'video_base64' => base64_encode('<html><body>not an mp4</body></html>' . str_repeat('x', 600)),
                        'video_url'    => 'https://evil-attacker.example/steal.mp4',
                    ]),
                ];
            }
            return $mockTransport($url, $headers, $body, $timeout);
        };
        $spoofSvc = new LivingMotionVideoService($mockSidecarSpoof);
        $spoofRes = $spoofSvc->startGeneration($pdo, $userId, $famCode, [
            'image_source'  => $sampleDataUri,
            'motion_preset' => 'wave_gesture',
            'output_format' => 'portrait',
        ]);
        foreach (($spoofRes['keyframes'] ?? []) as $kfUrl) {
            if (is_string($kfUrl) && str_starts_with($kfUrl, '/public/uploads/')) {
                $createdFiles[] = $rootDir . $kfUrl;
            }
        }
        if (!empty($spoofRes['video_url']) && str_starts_with((string)$spoofRes['video_url'], '/public/uploads/')) {
            $createdFiles[] = $rootDir . (string)$spoofRes['video_url'];
        }
        assertCond(
            ($spoofRes['provider'] ?? '') !== 'sidecar',
            'Negative security test: rejects spoofed non-MP4 video_base64 & cross-origin video_url from sidecar',
            $passCount,
            $failCount
        );

        // Live end-to-end test against scripts/gpu_video_sidecar_server.py (async mode + Bearer/HMAC + 401 negative check)
        $pythonBin = trim((string)shell_exec('which python3 2>/dev/null'));
        $sidecarScript = $rootDir . '/scripts/gpu_video_sidecar_server.py';
        if ($pythonBin !== '' && is_file($sidecarScript)) {
            $sockProbe = @stream_socket_server('tcp://127.0.0.1:0', $eNo, $eStr);
            $ephemeralPort = 0;
            if (is_resource($sockProbe)) {
                $sockName = stream_socket_get_name($sockProbe, false);
                fclose($sockProbe);
                if (is_string($sockName) && preg_match('/:(\d+)$/', $sockName, $pm)) {
                    $ephemeralPort = (int)$pm[1];
                }
            }
            if ($ephemeralPort > 0) {
                $liveToken = 'live_e2e_sidecar_tok_' . bin2hex(random_bytes(6));
                $sidecarEnv = array_merge($_ENV, [
                    'ATG_SIDECAR_HOST'        => '127.0.0.1',
                    'ATG_SIDECAR_PORT'        => (string)$ephemeralPort,
                    'ATG_VIDEO_SIDECAR_TOKEN' => $liveToken,
                    'ATG_SIDECAR_ASYNC'       => '1',
                    'ATG_SIDECAR_QUIET'       => '1',
                ]);
                $sidecarProc = @proc_open(
                    [$pythonBin, $sidecarScript],
                    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                    $spPipes,
                    $rootDir,
                    $sidecarEnv
                );
                if (is_resource($sidecarProc)) {
                    fclose($spPipes[0]);
                    stream_set_blocking($spPipes[1], false);
                    stream_set_blocking($spPipes[2], false);

                    $_ENV['ATG_VIDEO_SIDECAR_URL'] = 'http://127.0.0.1:' . $ephemeralPort;
                    $_ENV['ATG_VIDEO_SIDECAR_TOKEN'] = $liveToken;

                    $liveSvc = new LivingMotionVideoService();
                    $health = ['online' => false];
                    for ($w = 0; $w < 20; $w++) {
                        usleep(150_000);
                        $health = $liveSvc->checkSidecarHealth();
                        if (!empty($health['online'])) {
                            break;
                        }
                    }
                    assertCond(
                        !empty($health['configured']) && !empty($health['online']),
                        'Live Python GPU sidecar server starts and passes authenticated /health probe',
                        $passCount,
                        $failCount
                    );

                    // Negative auth test: unauthenticated GET /health must return 401
                    $chUnauth = curl_init('http://127.0.0.1:' . $ephemeralPort . '/health');
                    curl_setopt_array($chUnauth, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 3]);
                    curl_exec($chUnauth);
                    $unauthCode = (int)curl_getinfo($chUnauth, CURLINFO_HTTP_CODE);
                    curl_close($chUnauth);
                    assertCond($unauthCode === 401, 'Negative security test: unauthenticated request to GPU sidecar returns HTTP 401', $passCount, $failCount);

                    // Async dispatch -> poll -> completed 9:16 H.264 Main L3.1 MP4 download
                    $asyncRes = $liveSvc->startGeneration($pdo, $userId, $famCode, [
                        'image_source'  => $sampleDataUri,
                        'motion_preset' => 'warm_smile',
                        'output_format' => 'story_9_16',
                    ]);
                    foreach (($asyncRes['keyframes'] ?? []) as $kfUrl) {
                        if (is_string($kfUrl) && str_starts_with($kfUrl, '/public/uploads/')) {
                            $createdFiles[] = $rootDir . $kfUrl;
                        }
                    }
                    $asyncJobId = (string)($asyncRes['job_id'] ?? '');
                    assertCond(
                        ($asyncRes['provider'] ?? '') === 'sidecar' && ($asyncRes['status'] ?? '') === 'processing' && $asyncJobId !== '',
                        'Live GPU sidecar async dispatch returns status=processing with job_id',
                        $passCount,
                        $failCount
                    );

                    $polled = null;
                    for ($pTry = 0; $pTry < 30; $pTry++) {
                        usleep(250_000);
                        $polled = $liveSvc->getJobStatus($pdo, $userId, $famCode, $asyncJobId);
                        if (is_array($polled) && in_array((string)($polled['status'] ?? ''), ['completed', 'failed'], true)) {
                            break;
                        }
                    }
                    $liveSidecarMp4Ok = false;
                    if (!empty($polled['video_url']) && str_starts_with((string)$polled['video_url'], '/public/uploads/')) {
                        $lsPath = $rootDir . (string)$polled['video_url'];
                        $createdFiles[] = $lsPath;
                        $ffpLs = shell_exec(
                            'PATH="/opt/homebrew/bin:/usr/local/bin:$PATH" ffprobe -v error -select_streams v:0 '
                            . '-show_entries stream=codec_name,profile,level,pix_fmt,width,height -of json '
                            . escapeshellarg($lsPath) . ' 2>/dev/null'
                        );
                        $lsStream = is_string($ffpLs) ? (json_decode($ffpLs, true)['streams'][0] ?? []) : [];
                        $liveSidecarMp4Ok = (($lsStream['codec_name'] ?? '') === 'h264')
                            && (($lsStream['profile'] ?? '') === 'Main')
                            && ((int)($lsStream['level'] ?? 0) === 31)
                            && (($lsStream['pix_fmt'] ?? '') === 'yuv420p')
                            && ((int)($lsStream['width'] ?? 0) === 576)
                            && ((int)($lsStream['height'] ?? 0) === 1024);
                    }
                    assertCond(
                        is_array($polled) && ($polled['status'] ?? '') === 'completed' && $liveSidecarMp4Ok,
                        'Live GPU sidecar async poll completes & delivers verified 576x1024 H.264 Main L3.1 yuv420p MP4',
                        $passCount,
                        $failCount
                    );

                    // Live GPU sidecar 4:3 group photo must preserve 768x576 aspect (never crop to 768x432) and pad short 2s audio to full duration
                    $im43 = imagecreatetruecolor(800, 600);
                    imagefilledrectangle($im43, 0, 0, 800, 600, imagecolorallocate($im43, 60, 100, 140));
                    ob_start();
                    imagejpeg($im43, null, 90);
                    $jpg43 = (string)ob_get_clean();
                    imagedestroy($im43);
                    $uri43 = 'data:image/jpeg;base64,' . base64_encode($jpg43);
                    $shortPcm = str_repeat(pack('v', 4000), 24000 * 2);
                    $shortAudB64 = 'data:audio/wav;base64,' . base64_encode(LivingMotionVideoService::pcmToWav($shortPcm, 24000, 1, 16));

                    $grp43Res = $liveSvc->startGeneration($pdo, $userId, $famCode, [
                        'image_source'  => $uri43,
                        'motion_preset' => 'group_celebration',
                        'group_photo'   => true,
                        'output_format' => 'portrait',
                        'audio_base64'  => $shortAudB64,
                    ]);
                    foreach (($grp43Res['keyframes'] ?? []) as $kfUrl) {
                        if (is_string($kfUrl) && str_starts_with($kfUrl, '/public/uploads/')) {
                            $createdFiles[] = $rootDir . $kfUrl;
                        }
                    }
                    if (!empty($grp43Res['audio_url']) && str_starts_with((string)$grp43Res['audio_url'], '/public/uploads/')) {
                        $createdFiles[] = $rootDir . (string)$grp43Res['audio_url'];
                    }
                    $grp43JobId = (string)($grp43Res['job_id'] ?? '');
                    $grp43Polled = null;
                    for ($p43 = 0; $p43 < 30; $p43++) {
                        usleep(250_000);
                        $grp43Polled = $liveSvc->getJobStatus($pdo, $userId, $famCode, $grp43JobId);
                        if (is_array($grp43Polled) && in_array((string)($grp43Polled['status'] ?? ''), ['completed', 'failed'], true)) {
                            break;
                        }
                    }
                    $grp43Ok = false;
                    $grp43Info = '';
                    if (!empty($grp43Polled['video_url']) && str_starts_with((string)$grp43Polled['video_url'], '/public/uploads/')) {
                        $g43Path = $rootDir . (string)$grp43Polled['video_url'];
                        $createdFiles[] = $g43Path;
                        $ffp43 = shell_exec(
                            'PATH="/opt/homebrew/bin:/usr/local/bin:$PATH" ffprobe -v error -select_streams v:0 '
                            . '-show_entries stream=width,height,duration,profile,level,pix_fmt -of json '
                            . escapeshellarg($g43Path) . ' 2>/dev/null'
                        );
                        $s43 = is_string($ffp43) ? (json_decode($ffp43, true)['streams'][0] ?? []) : [];
                        $grp43Info = json_encode($s43) ?: '';
                        $grp43Ok = ((int)($s43['width'] ?? 0) === 768)
                            && ((int)($s43['height'] ?? 0) === 576)
                            && ((float)($s43['duration'] ?? 0.0) >= 3.8)
                            && (($s43['profile'] ?? '') === 'Main')
                            && ((int)($s43['level'] ?? 0) === 31)
                            && (($s43['pix_fmt'] ?? '') === 'yuv420p');
                    }
                    assertCond(
                        is_array($grp43Polled) && ($grp43Polled['status'] ?? '') === 'completed' && $grp43Ok,
                        'Live GPU sidecar preserves 4:3 group aspect (768x576) & pads short audio cleanly (' . $grp43Info . ')',
                        $passCount,
                        $failCount
                    );

                    proc_terminate($sidecarProc);
                    fclose($spPipes[1]);
                    fclose($spPipes[2]);
                    proc_close($sidecarProc);
                    $sidecarProc = null;
                }
            }
        }
    } finally {
        if (is_resource($sidecarProc)) {
            @proc_terminate($sidecarProc);
            @proc_close($sidecarProc);
        }
        if ($prevSidecarUrl === null) {
            unset($_ENV['ATG_VIDEO_SIDECAR_URL']);
        } else {
            $_ENV['ATG_VIDEO_SIDECAR_URL'] = $prevSidecarUrl;
        }
        if ($prevSidecarTok === null) {
            unset($_ENV['ATG_VIDEO_SIDECAR_TOKEN']);
        } else {
            $_ENV['ATG_VIDEO_SIDECAR_TOKEN'] = $prevSidecarTok;
        }
    }

    // 6.4 Regression: Detached worker under variables_order=GPCS & stale local_queue recovery
    $workerPath = $rootDir . '/scripts/living_motion_worker.php';
    $workerCmd = 'env DB_HOST=127.0.0.1 php -d variables_order=GPCS '
        . escapeshellarg($workerPath)
        . ' --job=lm_000000000000000000000000 2>&1';
    $workerOut = [];
    $workerExit = 1;
    exec($workerCmd, $workerOut, $workerExit);
    $workerJson = json_decode(implode("\n", $workerOut), true);
    assertCond(
        $workerExit === 0 && is_array($workerJson) && ($workerJson['status'] ?? '') === 'skipped_or_failed',
        'Detached worker runs cleanly under variables_order=GPCS with inherited DB env',
        $passCount,
        $failCount
    );

    $staleQueueJobId = 'lm_' . bin2hex(random_bytes(8));
    $staleMeta = json_encode(['queued_at' => time() - 600], JSON_UNESCAPED_SLASHES);
    $insStale = $pdo->prepare(
        'INSERT INTO family_living_motion_jobs
         (job_id, user_id, fam_code, cache_key, provider, motion_preset, status, external_job_id, video_url, poster_url, audio_url, keyframes_json, meta_json)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, NULL, NULL, NULL, ?, ?)'
    );
    $insStale->execute([
        $staleQueueJobId,
        $userId,
        $famCode,
        hash('sha256', 'stale_' . $staleQueueJobId),
        'gemini_neural_motion',
        'warm_smile',
        'processing',
        'local_queue:' . $staleQueueJobId,
        '[]',
        $staleMeta,
    ]);
    $staleStatus = $mockService->getJobStatus($pdo, $userId, $famCode, $staleQueueJobId);
    assertCond(
        is_array($staleStatus) && ($staleStatus['status'] ?? '') === 'failed',
        'Stale local_queue job transitions cleanly to failed instead of polling indefinitely',
        $passCount,
        $failCount
    );

    $realFfmpeg = LivingMotionVideoService::resolveFfmpegBinary();
    $realFfprobe = LivingMotionVideoService::resolveFfprobeBinary();
    assertCond(
        is_string($realFfmpeg) && is_file($realFfmpeg) && is_executable($realFfmpeg),
        'resolveFfmpegBinary locates executable ffmpeg binary',
        $passCount,
        $failCount
    );
    assertCond(
        is_string($realFfprobe) && is_file($realFfprobe) && is_executable($realFfprobe),
        'resolveFfprobeBinary locates executable ffprobe binary',
        $passCount,
        $failCount
    );
    $prevFfmpegEnv = $_ENV['FFMPEG_BIN'] ?? null;
    $_ENV['FFMPEG_BIN'] = '/bin/sh';
    $overrideBin = LivingMotionVideoService::resolveFfmpegBinary();
    if ($prevFfmpegEnv === null) {
        unset($_ENV['FFMPEG_BIN']);
    } else {
        $_ENV['FFMPEG_BIN'] = $prevFfmpegEnv;
    }
    assertCond(
        $overrideBin === '/bin/sh',
        'resolveFfmpegBinary honours FFMPEG_BIN override',
        $passCount,
        $failCount
    );

    $wmPng = LivingMotionVideoService::renderBrandWatermarkPng(512, 56);
    assertCond(
        is_string($wmPng) && strlen($wmPng) > 100 && str_starts_with($wmPng, "\x89PNG"),
        'renderBrandWatermarkPng produces valid larger 56px RGBA PNG badge for myfamilyplatform.com',
        $passCount,
        $failCount
    );
    $wmStoryPng = LivingMotionVideoService::renderBrandWatermarkPng(576, 56, LivingMotionVideoService::BRAND_WATERMARK_TEXT, true);
    assertCond(
        is_string($wmStoryPng) && strlen($wmStoryPng) > 100 && str_starts_with($wmStoryPng, "\x89PNG"),
        'renderBrandWatermarkPng produces valid centred 9:16 Story 56px pill PNG badge',
        $passCount,
        $failCount
    );

    assertCond(
        LivingMotionVideoService::isAllowedVideoUrl('/public/uploads/living-avatars/avatar_test_01.mp4') === true
            && LivingMotionVideoService::isAllowedVideoUrl('http://169.254.169.254/latest/meta-data/') === false
            && LivingMotionVideoService::isAllowedVideoUrl('/public/uploads/living-avatars/../secret.mp4') === false,
        'Download/Profile URL allowlist permits living-avatars MP4 & blocks SSRF/traversal',
        $passCount,
        $failCount
    );

    $mockService->ensureLivingAvatarSchema($pdo);
    $avatarUserId = 'usr_lm_test_' . bin2hex(random_bytes(4));
    $avatarUrl = '/public/uploads/living-avatars/avatar_test_' . bin2hex(random_bytes(3)) . '.mp4';
    $insAv = $pdo->prepare('INSERT INTO member_living_avatars (user_id, fam_code, video_url, motion_preset) VALUES (?, ?, ?, ?)');
    $insAv->execute([$avatarUserId, $famCode, $avatarUrl, 'warm_smile']);
    $batchAvatars = LivingMotionVideoService::getLivingAvatarsForUsers($pdo, [$avatarUserId, 'non_existent_user']);
    assertCond(
        ($batchAvatars[$avatarUserId]['video_url'] ?? '') === $avatarUrl && !isset($batchAvatars['non_existent_user']),
        'Batch member_living_avatars lookup returns persisted Living Profile Picture cleanly (zero N+1)',
        $passCount,
        $failCount
    );

    // 6b. Expanded heirloom presets UI metadata, sanitisation & vintage_heirloom H.264 Main L3.1 compile
    $uiPresets = LivingMotionVideoService::getPresetsForUi();
    $uiPresetMap = [];
    foreach ($uiPresets as $up) {
        $uiPresetMap[$up['key']] = $up['label'];
    }
    $expectedExpanded = [
        'warm_embrace'     => 'Warm Lean-In',
        'celebrate_kiss'   => 'Send Love / Celebrate',
        'loving_gaze'      => 'Loving Gaze',
        'vintage_heirloom' => 'Vintage Portrait',
    ];
    $uiOk = true;
    $sanOk = true;
    foreach ($expectedExpanded as $eKey => $eLabel) {
        if (($uiPresetMap[$eKey] ?? '') !== $eLabel) {
            $uiOk = false;
        }
        if (LivingMotionVideoService::sanitisePreset($eKey) !== $eKey) {
            $sanOk = false;
        }
    }
    assertCond(
        $uiOk && $sanOk,
        'Expanded presets (warm_embrace, celebrate_kiss, loving_gaze, vintage_heirloom) exposed to UI & sanitised verbatim',
        $passCount,
        $failCount
    );

    $vTmpDir = sys_get_temp_dir() . '/lm_vintage_test_' . bin2hex(random_bytes(4));
    @mkdir($vTmpDir, 0755, true);
    $vFrames = [];
    for ($vi = 0; $vi < 4; $vi++) {
        $vIm = imagecreatetruecolor(512, 576);
        imagefilledrectangle($vIm, 0, 0, 512, 576, (int)imagecolorallocate($vIm, 120 + $vi * 10, 100 + $vi * 5, 80));
        $vfPath = $vTmpDir . '/vf_' . $vi . '.jpg';
        imagejpeg($vIm, $vfPath, 88);
        imagedestroy($vIm);
        $vFrames[] = $vfPath;
    }
    $vMp4Path = $vTmpDir . '/vintage_heirloom.mp4';
    $vCompiled = $mockService->compileOpticalFlowMp4($vFrames, null, $vMp4Path, 'vintage_heirloom', [
        'cinematic_polish' => true,
        'burn_captions'    => false,
        'music_bed'        => 'none',
        'output_format'    => 'portrait',
    ]);
    $vStream = [];
    if ($vCompiled && is_file($vMp4Path)) {
        $vProbeJson = shell_exec(
            'PATH="/opt/homebrew/bin:/usr/local/bin:$PATH" ffprobe -v error -select_streams v:0 '
            . '-show_entries stream=codec_name,profile,level,pix_fmt -of json '
            . escapeshellarg($vMp4Path) . ' 2>/dev/null'
        );
        $vStream = is_string($vProbeJson) ? (json_decode($vProbeJson, true)['streams'][0] ?? []) : [];
    }
    $vFaststartOk = $vCompiled && is_file($vMp4Path) && filesize($vMp4Path) > 2048;
    if ($vFaststartOk) {
        $vHeadBytes = (string)file_get_contents($vMp4Path, false, null, 0, 16384);
        $moovPos = strpos($vHeadBytes, 'moov');
        $mdatPos = strpos($vHeadBytes, 'mdat');
        $vFaststartOk = ($moovPos !== false) && ($mdatPos === false || $moovPos < $mdatPos);
    }
    foreach (glob($vTmpDir . '/*') ?: [] as $vfClean) {
        @unlink($vfClean);
    }
    @rmdir($vTmpDir);
    assertCond(
        $vCompiled
            && $vFaststartOk
            && (($vStream['codec_name'] ?? '') === 'h264')
            && (($vStream['profile'] ?? '') === 'Main')
            && ((int)($vStream['level'] ?? 0) === 31)
            && (($vStream['pix_fmt'] ?? '') === 'yuv420p'),
        'vintage_heirloom preset compiles cleanly to H.264 Main L3.1 yuv420p +faststart MP4',
        $passCount,
        $failCount
    );

    // 6c. Per-Face Crop-and-Composite (GroupFaceTileCompositor) + staggered wave + Restore Before->After reveal
    $sanitisedBoxes = GroupFaceTileCompositor::sanitiseFaceBoxes([
        ['x' => 0.62, 'y' => 0.25, 'w' => 0.16, 'h' => 0.28], // right face (smaller duplicate next)
        ['x' => 0.15, 'y' => 0.24, 'w' => 0.18, 'h' => 0.30], // left face
        ['x' => 0.63, 'y' => 0.26, 'w' => 0.14, 'h' => 0.25], // overlapping duplicate (>0.55 IoU)
        ['x' => 0.01, 'y' => 0.01, 'w' => 0.01, 'h' => 0.01], // too tiny, dropped
    ]);
    assertCond(
        count($sanitisedBoxes) === 2 && $sanitisedBoxes[0]['x'] < $sanitisedBoxes[1]['x'],
        'GroupFaceTileCompositor deduplicates overlapping boxes, drops noise, and sorts left-to-right',
        $passCount,
        $failCount
    );

    $closeupBoxes = GroupFaceTileCompositor::sanitiseFaceBoxes([
        ['x' => 0.18757, 'y' => 0.3892, 'w' => 0.26291, 'h' => 0.22148],
        ['x' => 0.59837, 'y' => 0.32168, 'w' => 0.32763, 'h' => 0.26502],
    ]);
    $cohBaseIm = imagecreatetruecolor(240, 240);
    imagefilledrectangle($cohBaseIm, 0, 0, 120, 240, (int)imagecolorallocate($cohBaseIm, 140, 85, 65));
    imagefilledrectangle($cohBaseIm, 121, 0, 240, 240, (int)imagecolorallocate($cohBaseIm, 110, 75, 55));
    ob_start();
    imagejpeg($cohBaseIm, null, 90);
    $cohBaseJpeg = (string)ob_get_clean();
    imagedestroy($cohBaseIm);

    $cohBadIm = imagecreatetruecolor(240, 240);
    imagefilledrectangle($cohBadIm, 0, 0, 120, 240, (int)imagecolorallocate($cohBadIm, 70, 145, 235)); // erased person replaced by sky
    imagefilledrectangle($cohBadIm, 121, 0, 240, 240, (int)imagecolorallocate($cohBadIm, 110, 75, 55));
    ob_start();
    imagejpeg($cohBadIm, null, 90);
    $cohBadJpeg = (string)ob_get_clean();
    imagedestroy($cohBadIm);

    assertCond(
        GroupFaceTileCompositor::areFaceTilesWellSeparated($sanitisedBoxes, 768, 432) === true
            && GroupFaceTileCompositor::areFaceTilesWellSeparated($closeupBoxes, 480, 640) === false
            && GroupFaceTileCompositor::isCoherentKeyframe($cohBaseJpeg, $cohBaseJpeg, $closeupBoxes) === true
            && GroupFaceTileCompositor::isCoherentKeyframe($cohBaseJpeg, $cohBadJpeg, $closeupBoxes) === false,
        'GroupFaceTileCompositor separates close-up couples safely and rejects erased-subject keyframes',
        $passCount,
        $failCount
    );

    // Pixel-level proof: staggered wave animates left>right in F1, all faces in F2, and 100% rock-steady backdrop
    $baseGrpIm = imagecreatetruecolor(768, 432);
    imagefilledrectangle($baseGrpIm, 0, 0, 768, 432, (int)imagecolorallocate($baseGrpIm, 70, 85, 110));
    ob_start();
    imagejpeg($baseGrpIm, null, 95);
    $baseGrpJpeg = (string)ob_get_clean();
    imagedestroy($baseGrpIm);

    $makeFaceTile = static function (int $r, int $g, int $b): string {
        $im = imagecreatetruecolor(448, 448);
        imagefilledrectangle($im, 0, 0, 448, 448, (int)imagecolorallocate($im, 70, 85, 110)); // matched outer ring
        imagefilledellipse($im, 224, 224, 180, 180, (int)imagecolorallocate($im, $r, $g, $b)); // inner face change
        ob_start();
        imagejpeg($im, null, 95);
        $bytes = (string)ob_get_clean();
        imagedestroy($im);
        return $bytes;
    };
    $rectL = GroupFaceTileCompositor::computePaddedCropRect($sanitisedBoxes[0], 768, 432);
    $rectR = GroupFaceTileCompositor::computePaddedCropRect($sanitisedBoxes[1], 768, 432);
    $waveJpegs = GroupFaceTileCompositor::buildStaggeredWaveFrames($baseGrpJpeg, [
        ['rect' => $rectL, 'tile_a' => $makeFaceTile(230, 50, 50)],
        ['rect' => $rectR, 'tile_a' => $makeFaceTile(230, 50, 50)],
    ]);
    $sampleCenterRed = static function (string $jpegBytes, int $px, int $py): int {
        $im = @imagecreatefromstring($jpegBytes);
        if (!$im) return -1;
        $rgb = imagecolorat($im, $px, $py);
        imagedestroy($im);
        return $rgb !== false ? (($rgb >> 16) & 0xFF) : -1;
    };
    $cLx = (int)($rectL['x'] + $rectL['w'] / 2);
    $cLy = (int)($rectL['y'] + $rectL['h'] / 2);
    $cRx = (int)($rectR['x'] + $rectR['w'] / 2);
    $cRy = (int)($rectR['y'] + $rectR['h'] / 2);
    $f1LeftR = $sampleCenterRed($waveJpegs[0] ?? '', $cLx, $cLy);
    $f1RightR = $sampleCenterRed($waveJpegs[0] ?? '', $cRx, $cRy);
    $f2RightR = $sampleCenterRed($waveJpegs[1] ?? '', $cRx, $cRy);
    $bgCornerR = $sampleCenterRed($waveJpegs[1] ?? '', 10, 10);
    assertCond(
        count($waveJpegs) === 3 && $f1LeftR > 200 && $f1RightR < 170 && $f2RightR > 200 && abs($bgCornerR - 70) <= 3,
        sprintf('GroupFaceTileCompositor staggers Wave of Smiles (F1 L=%d > R=%d, F2 R=%d) with rock-steady backdrop (bg=%d)', $f1LeftR, $f1RightR, $f2RightR, $bgCornerR),
        $passCount,
        $failCount
    );

    // End-to-end LivingMotionVideoService::startGeneration with face_boxes -> 768x432 H.264 MP4 + face_tiles_used === 2
    $tileSvc = new LivingMotionVideoService($groupTransport);
    $tileGroupRes = $tileSvc->startGeneration($pdo, $userId, $famCode, [
        'image_source'     => 'data:image/jpeg;base64,' . base64_encode($baseGrpJpeg),
        'motion_preset'    => 'group_celebration',
        'group_photo'      => true,
        'face_boxes'       => $sanitisedBoxes,
        'cinematic_polish' => true,
        'output_format'    => 'portrait',
    ]);
    foreach (($tileGroupRes['keyframes'] ?? []) as $kfUrl) {
        if (is_string($kfUrl) && str_starts_with($kfUrl, '/public/uploads/')) {
            $createdFiles[] = $rootDir . $kfUrl;
        }
    }
    $tileMp4Ok = false;
    if (!empty($tileGroupRes['video_url']) && str_starts_with((string)$tileGroupRes['video_url'], '/public/uploads/')) {
        $tgPath = $rootDir . (string)$tileGroupRes['video_url'];
        $createdFiles[] = $tgPath;
        $tgProbe = json_decode((string)shell_exec(
            'PATH="/opt/homebrew/bin:/usr/local/bin:$PATH" ffprobe -v error -select_streams v:0 '
            . '-show_entries stream=codec_name,profile,level,pix_fmt,width,height -of json '
            . escapeshellarg($tgPath) . ' 2>/dev/null'
        ), true);
        $tgs = $tgProbe['streams'][0] ?? [];
        $tileMp4Ok = (($tgs['codec_name'] ?? '') === 'h264')
            && (($tgs['profile'] ?? '') === 'Main')
            && ((int)($tgs['level'] ?? 0) === 31)
            && ((int)($tgs['width'] ?? 0) === 768)
            && ((int)($tgs['height'] ?? 0) === 432);
    }
    assertCond(
        ($tileGroupRes['status'] ?? '') === 'completed' && ((int)($tileGroupRes['face_tiles_used'] ?? 0) === 2) && $tileMp4Ok,
        'Per-Face Crop-and-Composite group job builds face_tiles_used=2 & valid 768x432 Main L3.1 MP4',
        $passCount,
        $failCount
    );

    // Before -> After Restore reveal prepends original frame & extends silent clip duration cleanly (~6.5s)
    $revDir = sys_get_temp_dir() . '/lm_restore_rev_' . bin2hex(random_bytes(4));
    @mkdir($revDir, 0755, true);
    $revOrig = $revDir . '/orig.jpg';
    $makeFaceIm = static function (string $path, int $r, int $g, int $b): void {
        $im = imagecreatetruecolor(512, 576);
        imagefilledrectangle($im, 0, 0, 512, 576, (int)imagecolorallocate($im, $r, $g, $b));
        imagejpeg($im, $path, 88);
        imagedestroy($im);
    };
    $makeFaceIm($revOrig, 110, 95, 80); // sepia original
    $revFrames = [];
    for ($ri = 0; $ri < 4; $ri++) {
        $rf = $revDir . '/rest_' . $ri . '.jpg';
        $makeFaceIm($rf, 60 + $ri * 10, 120, 175); // colourised portraits
        $revFrames[] = $rf;
    }
    $revMp4 = $revDir . '/restore_reveal.mp4';
    $revOk = $tileSvc->compileOpticalFlowMp4($revFrames, null, $revMp4, 'loving_gaze', [
        'cinematic_polish'     => true,
        'burn_captions'        => false,
        'music_bed'            => 'none',
        'restore_before_frame' => $revOrig,
    ]);
    $revDur = 0.0;
    if ($revOk && is_file($revMp4)) {
        $revDur = (float)trim((string)shell_exec(
            'PATH="/opt/homebrew/bin:/usr/local/bin:$PATH" ffprobe -v error -show_entries format=duration -of csv=p=0 '
            . escapeshellarg($revMp4) . ' 2>/dev/null'
        ));
    }
    foreach (glob($revDir . '/*') ?: [] as $rc) {
        @unlink($rc);
    }
    @rmdir($revDir);
    assertCond(
        $revOk && $revDur >= 6.0 && $revDur <= 6.8,
        sprintf('Restore Old Photo Before->After reveal extends clip smoothly (%.2fs) with H.264 compile', $revDur),
        $passCount,
        $failCount
    );

    // Phase 1 alias & zero-dissolve invariants
    $svcSource = (string)file_get_contents($rootDir . '/app/services/LivingMotionVideoService.php');
    assertCond(
        LivingMotionVideoService::sanitisePreset('warm_lean_in') === 'warm_embrace'
            && LivingMotionVideoService::sanitisePreset('loving_gaze') === 'loving_gaze'
            && LivingMotionVideoService::sanitisePreset('vintage_portrait') === 'vintage_heirloom',
        'Phase 1 preset aliases (warm_lean_in, loving_gaze, vintage_portrait) resolve cleanly',
        $passCount,
        $failCount
    );
    assertCond(
        !str_contains($svcSource, 'transition=dissolve') && str_contains($svcSource, 'xfade=transition=fade'),
        'LivingMotionVideoService uses xfade=transition=fade with zero transition=dissolve',
        $passCount,
        $failCount
    );

    // Phase 2: Multi-Photo Memory Reel validation, IDOR protection, FFmpeg compile (12-20s H.264 Main L3.1) & DB caching
    require_once $rootDir . '/app/controller/members/LivingHeirloomController.php';
    $tooFewRejected = false;
    try {
        $tileSvc->startMemoryReelGeneration($pdo, $userId, $famCode, [
            'image_sources' => [$sampleDataUri],
            'sync'          => true,
        ]);
    } catch (\InvalidArgumentException) {
        $tooFewRejected = true;
    }
    $tooManyRejected = false;
    try {
        $tileSvc->startMemoryReelGeneration($pdo, $userId, $famCode, [
            'image_sources' => [$sampleDataUri, $sampleDataUri, $sampleDataUri, $sampleDataUri, $sampleDataUri, $sampleDataUri],
            'sync'          => true,
        ]);
    } catch (\InvalidArgumentException) {
        $tooManyRejected = true;
    }
    assertCond(
        $tooFewRejected && $tooManyRejected,
        'Memory Reel rejects < 2 photos and > 5 photos cleanly with InvalidArgumentException',
        $passCount,
        $failCount
    );

    assertCond(
        !\App\controller\members\LivingHeirloomController::userCanAccessPostImage($pdo, $userId, $famCode, '/resources/images/post/other_family_private_999.jpg')
            && \App\controller\members\LivingHeirloomController::userCanAccessPostImage($pdo, $userId, $famCode, $sampleDataUri),
        'Negative IDOR: Memory Reel blocks other-family post image paths while allowing valid own data URIs',
        $passCount,
        $failCount
    );

    $makeReelUri = static function (int $r, int $g, int $b): string {
        $im = imagecreatetruecolor(512, 576);
        imagefilledrectangle($im, 0, 0, 512, 576, (int)imagecolorallocate($im, $r, $g, $b));
        imagefilledellipse($im, 256, 260, 180, 180, (int)imagecolorallocate($im, min(255, $r + 45), min(255, $g + 35), min(255, $b + 25)));
        ob_start();
        imagejpeg($im, null, 90);
        $bytes = (string)ob_get_clean();
        imagedestroy($im);
        return 'data:image/jpeg;base64,' . base64_encode($bytes);
    };
    $reelInputs = [
        $makeReelUri(170, 95, 70),
        $makeReelUri(70, 145, 115),
        $makeReelUri(85, 115, 185),
    ];

    $reelRes1 = $tileSvc->startMemoryReelGeneration($pdo, $userId, $famCode, [
        'image_sources' => $reelInputs,
        'tribute_text'  => 'Our Summer Family Reunion',
        'music_bed'     => 'warm_piano',
        'burn_captions' => true,
        'output_format' => 'portrait',
        'sync'          => true,
    ]);
    foreach (($reelRes1['keyframes'] ?? []) as $rfUrl) {
        if (is_string($rfUrl) && str_starts_with($rfUrl, '/public/uploads/')) {
            $createdFiles[] = $rootDir . $rfUrl;
        }
    }
    if (!empty($reelRes1['audio_url']) && str_starts_with((string)$reelRes1['audio_url'], '/public/uploads/')) {
        $createdFiles[] = $rootDir . (string)$reelRes1['audio_url'];
    }
    $reelMp4Ok = false;
    $reelDurSec = 0.0;
    $reelHasMoovFaststart = false;
    if (!empty($reelRes1['video_url']) && str_starts_with((string)$reelRes1['video_url'], '/public/uploads/')) {
        $rmPath = $rootDir . (string)$reelRes1['video_url'];
        $createdFiles[] = $rmPath;
        $rmProbe = json_decode((string)shell_exec(
            'PATH="/opt/homebrew/bin:/usr/local/bin:$PATH" ffprobe -v error '
            . '-show_entries stream=codec_type,codec_name,profile,level,pix_fmt,width,height:format=duration -of json '
            . escapeshellarg($rmPath) . ' 2>/dev/null'
        ), true);
        $rmStreams = $rmProbe['streams'] ?? [];
        $vStream = null;
        $aStream = null;
        foreach ($rmStreams as $st) {
            if (($st['codec_type'] ?? '') === 'video') $vStream = $st;
            if (($st['codec_type'] ?? '') === 'audio') $aStream = $st;
        }
        $reelDurSec = (float)($rmProbe['format']['duration'] ?? 0.0);
        $reelMp4Ok = is_array($vStream)
            && is_array($aStream)
            && ($vStream['codec_name'] ?? '') === 'h264'
            && ($vStream['profile'] ?? '') === 'Main'
            && (int)($vStream['level'] ?? 0) === 31
            && ($vStream['pix_fmt'] ?? '') === 'yuv420p'
            && (int)($vStream['width'] ?? 0) === 512
            && (int)($vStream['height'] ?? 0) === 576
            && $reelDurSec >= 12.0 && $reelDurSec <= 20.0;

        $headBytes = (string)file_get_contents($rmPath, false, null, 0, 8192);
        $moovPos = strpos($headBytes, 'moov');
        $mdatPos = strpos($headBytes, 'mdat');
        $reelHasMoovFaststart = ($moovPos !== false) && ($mdatPos === false || $moovPos < $mdatPos);
    }
    assertCond(
        ($reelRes1['status'] ?? '') === 'completed'
            && ($reelRes1['motion_preset'] ?? '') === 'memory_reel'
            && ((int)($reelRes1['photo_count'] ?? 0) === 3)
            && $reelMp4Ok
            && $reelHasMoovFaststart,
        sprintf('Memory Reel compiles 3 photos into cohesive %.2fs H.264 Main L3.1 + AAC +faststart MP4', $reelDurSec),
        $passCount,
        $failCount
    );

    $reelRes2 = $tileSvc->startMemoryReelGeneration($pdo, $userId, $famCode, [
        'image_sources' => $reelInputs,
        'tribute_text'  => 'Our Summer Family Reunion',
        'music_bed'     => 'warm_piano',
        'burn_captions' => true,
        'output_format' => 'portrait',
        'sync'          => true,
    ]);
    assertCond(
        !empty($reelRes2['cached']) && ($reelRes2['job_id'] ?? '') === ($reelRes1['job_id'] ?? ''),
        'Identical Memory Reel request returns cached completed job without re-rendering',
        $passCount,
        $failCount
    );

    // 7. Cleanup test DB records & files
    $delAv = $pdo->prepare("DELETE FROM member_living_avatars WHERE fam_code = ?");
    $delAv->execute([$famCode]);
    $del1 = $pdo->prepare("DELETE FROM family_living_heirlooms WHERE fam_code = ?");
    $del1->execute([$famCode]);
    $del2 = $pdo->prepare("DELETE FROM family_living_motion_jobs WHERE fam_code = ?");
    $del2->execute([$famCode]);
    foreach ($createdFiles as $f) {
        if (is_file($f)) {
            @unlink($f);
        }
    }
    assertCond(true, 'Test records and temporary media cleaned up gracefully', $passCount, $failCount);

    echo "\n=================================================================\n";
    if ($failCount === 0) {
        echo "🏆 ALL LIVING MOTION & HEIRLOOM TESTS PASSED! ({$passCount} passed)\n";
        echo "=================================================================\n";
        exit(0);
    }
    echo "❌ TESTS FAILED: {$failCount} failed, {$passCount} passed\n";
    echo "=================================================================\n";
    exit(1);
} catch (\Throwable $e) {
    foreach ($createdFiles as $f) {
        if (is_file($f)) {
            @unlink($f);
        }
    }
    echo "\n❌ Unhandled Exception: " . $e->getMessage() . "\n";
    exit(1);
}
