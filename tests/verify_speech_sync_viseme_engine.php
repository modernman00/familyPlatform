<?php

declare(strict_types=1);

/**
 * In-House Speech-Sync & Per-Frame Viseme Engine Verification Suite
 * Tests:
 *  1. PcmVisemeAnalyzer (30 fps unpack('s*', ...), RMS + noise gate, ZCR + low/high energy ratio, 2-frame attack / 3-frame release)
 *  2. Edge cases (empty PCM, pure silence, constant DC offset, odd byte length, stereo 44.1kHz WAV with LIST chunk, sample-rate invariance)
 *  3. Server-side FFmpeg concat demuxer frame-accurate pixel proof (closed -> open_vowel -> pause closed -> wide_smile_spread -> final closed)
 *  4. Client-side WebGL2 MediaPipe 478-point lip/jaw vertex deformation & AnalyserNode DSP (executed in Node.js)
 */

putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = 'testing';

$rootDir = dirname(__DIR__);
require_once $rootDir . '/vendor/autoload.php';

use App\services\GroupFaceTileCompositor;
use App\services\LivingMotionVideoService;
use App\services\PcmVisemeAnalyzer;

echo "=================================================================\n";
echo "🎙️  ATG IN-HOUSE SPEECH-SYNC & VISEME VERIFICATION SUITE\n";
echo "=================================================================\n";

$pass = 0;
$fail = 0;
$tmpDirs = [];

$assert = static function (bool $cond, string $label) use (&$pass, &$fail): void {
    if ($cond) {
        echo "  ✓ {$label}\n";
        $pass++;
    } else {
        echo "  ❌ FAILED: {$label}\n";
        $fail++;
    }
};

/**
 * Helper: synthesise 16-bit signed mono PCM samples for a duration.
 *
 * @param callable(float): float $fn Time in seconds -> sample in [-1.0, 1.0]
 */
$synthPcm = static function (float $durationSec, int $sampleRate, callable $fn): string {
    $count = (int)round($durationSec * $sampleRate);
    $vals = [];
    for ($i = 0; $i < $count; $i++) {
        $v = (float)$fn($i / $sampleRate);
        $vals[] = max(-32767, min(32767, (int)round($v * 32767.0)));
    }
    return $vals === [] ? '' : pack('s*', ...$vals);
};

try {
    $sr = 24000;

    // -----------------------------------------------------------------
    // 1. Multi-segment speech waveform (3.0s @ 24kHz -> 90 frames @ 30fps)
    //    0.00–0.40s (f 0..11):  Silence + very faint hiss (amp 0.003) -> closed
    //    0.40–1.00s (f 12..29): Open round vowel A/O/U (280Hz + 700Hz) -> open_vowel
    //    1.00–1.40s (f 30..41): Mid-sentence breath/pause (silence) -> closed
    //    1.40–2.00s (f 42..59): Spread vowel E/I/S (300Hz*0.15 + 2400Hz*0.55) -> wide_smile_spread
    //    2.00–2.20s (f 60..65): Bilabial M/B/P closure (very soft 160Hz nasal hum) -> closed
    //    2.20–2.50s (f 66..74): Final open vowel AA (640Hz*0.55 + 1100Hz*0.18) -> open_vowel
    //    2.50–3.00s (f 75..89): Post-final-word silence -> closed
    // -----------------------------------------------------------------
    $seg0 = $synthPcm(0.40, $sr, static fn(float $t): float => sin(2.0 * M_PI * 900.0 * $t) * 0.003);
    $seg1 = $synthPcm(0.60, $sr, static fn(float $t): float => sin(2.0 * M_PI * 280.0 * $t) * 0.50 + sin(2.0 * M_PI * 700.0 * $t) * 0.22);
    $seg2 = $synthPcm(0.40, $sr, static fn(float $t): float => 0.0);
    $seg3 = $synthPcm(0.60, $sr, static fn(float $t): float => sin(2.0 * M_PI * 300.0 * $t) * 0.14 + sin(2.0 * M_PI * 2400.0 * $t) * 0.56);
    $seg4 = $synthPcm(0.20, $sr, static fn(float $t): float => sin(2.0 * M_PI * 160.0 * $t) * 0.09);
    $seg5 = $synthPcm(0.30, $sr, static fn(float $t): float => sin(2.0 * M_PI * 640.0 * $t) * 0.52 + sin(2.0 * M_PI * 1100.0 * $t) * 0.16);
    $seg6 = $synthPcm(0.50, $sr, static fn(float $t): float => 0.0);

    $fullPcm = $seg0 . $seg1 . $seg2 . $seg3 . $seg4 . $seg5 . $seg6;
    $analysis = PcmVisemeAnalyzer::analyzePcm($fullPcm, $sr, 30.0, 3.0);
    $frames = $analysis['frames'];

    $assert($analysis['frame_count'] === 90 && (float)$analysis['fps'] === 30.0, 'Slices 3.0s 24kHz PCM into exact 90 frames at 30 fps (33.33ms windows)');
    $assert($analysis['has_speech'] === true, 'Detects active speech above noise floor');

    // Initial silence (frames 0..11) must all be closed
    $initClosed = true;
    for ($f = 0; $f <= 11; $f++) {
        if ($frames[$f]['viseme'] !== PcmVisemeAnalyzer::VISEME_CLOSED || $frames[$f]['rms'] !== 0.0) {
            $initClosed = false;
            break;
        }
    }
    $assert($initClosed, 'Initial silence + faint hiss gated strictly to closed (rms=0.0, frames 0..11)');

    // 2-frame attack on open_vowel (frames 12..29)
    $assert(
        $frames[12]['viseme'] === PcmVisemeAnalyzer::VISEME_OPEN_VOWEL
        && $frames[13]['rms'] >= 0.70
        && $frames[20]['viseme'] === PcmVisemeAnalyzer::VISEME_OPEN_VOWEL
        && $frames[20]['low_high_ratio'] > 2.0,
        sprintf('Fast 2-frame attack locks onto open_vowel A/O/U (f12 rms=%.2f, f13 rms=%.2f, f20 ratio=%.2f)', $frames[12]['rms'], $frames[13]['rms'], $frames[20]['low_high_ratio'])
    );

    // 3-frame release + full pause closure (frames 30..41)
    $pauseLockedClosed = true;
    for ($f = 33; $f <= 41; $f++) {
        if ($frames[$f]['viseme'] !== PcmVisemeAnalyzer::VISEME_CLOSED || $frames[$f]['rms'] !== 0.0) {
            $pauseLockedClosed = false;
            break;
        }
    }
    $assert(
        $frames[30]['rms'] > $frames[31]['rms']
        && $frames[31]['rms'] > $frames[32]['rms']
        && $pauseLockedClosed,
        sprintf('Smooth 3-frame release (%.2f -> %.2f -> %.2f) then locked closed across mid-sentence pause (f33..41)', $frames[30]['rms'], $frames[31]['rms'], $frames[32]['rms'])
    );

    // Spread vowel E/I/S (frames 42..59)
    $assert(
        $frames[45]['viseme'] === PcmVisemeAnalyzer::VISEME_WIDE_SMILE_SPREAD
        && $frames[52]['viseme'] === PcmVisemeAnalyzer::VISEME_WIDE_SMILE_SPREAD
        && $frames[52]['high_share'] > 0.60
        && $frames[52]['zcr_hz'] > 1500.0,
        sprintf('ZCR + low/high energy ratio classifies spread E/I/S vowel as wide_smile_spread (high=%.2f, zcr=%.0fHz)', $frames[52]['high_share'], $frames[52]['zcr_hz'])
    );

    // Bilabial M/B/P closure (frames 60..65) closes by f63..65
    $assert(
        $frames[63]['viseme'] === PcmVisemeAnalyzer::VISEME_CLOSED
        && $frames[64]['viseme'] === PcmVisemeAnalyzer::VISEME_CLOSED,
        'Soft low-frequency bilabial M/B/P closure forces mouth closed (f63..64)'
    );

    // Final open vowel AA (frames 66..74)
    $assert(
        $frames[68]['viseme'] === PcmVisemeAnalyzer::VISEME_OPEN_VOWEL
        && $frames[72]['viseme'] === PcmVisemeAnalyzer::VISEME_OPEN_VOWEL,
        'Final AA vowel opens cleanly as open_vowel (f68..72)'
    );

    // Post-final-word forced closure (frames 78..89)
    $tailClosed = true;
    for ($f = 78; $f <= 89; $f++) {
        if ($frames[$f]['viseme'] !== PcmVisemeAnalyzer::VISEME_CLOSED || $frames[$f]['rms'] !== 0.0) {
            $tailClosed = false;
            break;
        }
    }
    $assert($tailClosed, 'Mouth stays 100% locked closed after final word ends (f78..89)');

    // -----------------------------------------------------------------
    // 2. Edge Cases & Sample-Rate Invariance
    // -----------------------------------------------------------------
    $emptyRes = PcmVisemeAnalyzer::analyzePcm('', 24000, 30.0, 1.0);
    $assert($emptyRes['has_speech'] === false && $emptyRes['counts']['closed'] === 30, 'Edge case: empty PCM returns 30 closed frames with zero warnings');

    $dcOnlyRes = PcmVisemeAnalyzer::analyzePcm(str_repeat("\x10\x00", 12000), 24000, 30.0, 0.5);
    $assert($dcOnlyRes['has_speech'] === false && $dcOnlyRes['counts']['closed'] === $dcOnlyRes['frame_count'], 'Edge case: constant DC-offset PCM does not falsely trigger speech');

    $oddPcm = $seg1 . "\x7F"; // trailing odd byte
    $oddRes = PcmVisemeAnalyzer::analyzePcm($oddPcm, 24000, 30.0, 0.6);
    $assert($oddRes['has_speech'] === true && $oddRes['frame_count'] === 18, 'Edge case: odd byte-length PCM handled cleanly without truncation errors');

    // Stereo 44.1kHz WAV with extra LIST/INFO metadata chunk before data chunk
    $sr44 = 44100;
    $mono44 = $synthPcm(0.5, $sr44, static fn(float $t): float => sin(2.0 * M_PI * 2400.0 * $t) * 0.5);
    $monoSamples = array_values(unpack('s*', $mono44) ?: []);
    $stereoVals = [];
    foreach ($monoSamples as $sv) {
        $stereoVals[] = $sv;
        $stereoVals[] = $sv;
    }
    $stereoPcm = pack('s*', ...$stereoVals);
    $listPayload = 'INFOINAM' . pack('V', 8) . "TestWav\0";
    $fmtPayload = pack('vvVVvv', 1, 2, $sr44, $sr44 * 4, 4, 16);
    $stereoWav = 'RIFF'
        . pack('V', 4 + (8 + strlen($fmtPayload)) + (8 + strlen($listPayload)) + (8 + strlen($stereoPcm)))
        . 'WAVE'
        . 'fmt ' . pack('V', strlen($fmtPayload)) . $fmtPayload
        . 'LIST' . pack('V', strlen($listPayload)) . $listPayload
        . 'data' . pack('V', strlen($stereoPcm)) . $stereoPcm;
    $stereoAnalysis = PcmVisemeAnalyzer::analyzeWavBytes($stereoWav, 30.0, 0.5);
    $assert(
        is_array($stereoAnalysis)
        && $stereoAnalysis['sample_rate'] === 44100
        && $stereoAnalysis['has_speech'] === true
        && ($stereoAnalysis['frames'][7]['viseme'] ?? '') === PcmVisemeAnalyzer::VISEME_WIDE_SMILE_SPREAD,
        'Edge case: stereo 44.1kHz WAV with LIST/INFO metadata downmixes & classifies wide_smile_spread cleanly'
    );

    // Sample-rate invariance across 8kHz, 16kHz, 24kHz, 48kHz
    $srInvariantOk = true;
    foreach ([8000, 16000, 24000, 48000] as $testSr) {
        $openTone = $synthPcm(0.35, $testSr, static fn(float $t): float => sin(2.0 * M_PI * 300.0 * $t) * 0.55);
        $spreadTone = $synthPcm(0.35, $testSr, static fn(float $t): float => sin(2.0 * M_PI * 2300.0 * $t) * 0.55);
        $aOpen = PcmVisemeAnalyzer::analyzePcm($openTone, $testSr, 30.0, 0.35);
        $aSpread = PcmVisemeAnalyzer::analyzePcm($spreadTone, $testSr, 30.0, 0.35);
        if (
            ($aOpen['frames'][5]['viseme'] ?? '') !== PcmVisemeAnalyzer::VISEME_OPEN_VOWEL
            || ($aSpread['frames'][5]['viseme'] ?? '') !== PcmVisemeAnalyzer::VISEME_WIDE_SMILE_SPREAD
        ) {
            $srInvariantOk = false;
        }
    }
    $assert($srInvariantOk, 'ZCR + low/high energy split is sample-rate invariant across 8kHz, 16kHz, 24kHz, 48kHz');

    // Regression: continuous -31 dBFS ambient room hum must NOT defeat noise gate or inflate last_speech_frame
    $hum = static fn(float $t): float => sin(2.0 * M_PI * 120.0 * $t) * 0.03 + sin(2.0 * M_PI * 370.0 * $t) * 0.025;
    $pcmNoisy = $synthPcm(0.50, $sr, $hum)
        . $synthPcm(0.60, $sr, static fn(float $t): float => $hum($t) + sin(2.0 * M_PI * 300.0 * $t) * 0.24)
        . $synthPcm(0.80, $sr, $hum)
        . $synthPcm(0.40, $sr, static fn(float $t): float => $hum($t) + sin(2.0 * M_PI * 2300.0 * $t) * 0.24)
        . $synthPcm(0.70, $sr, $hum);
    $noisyRes = PcmVisemeAnalyzer::analyzePcm($pcmNoisy, $sr, 30.0, 3.0);
    $noisyPauseOpen = 0;
    foreach ($noisyRes['frames'] as $nfr) {
        $fi = (int)$nfr['frame'];
        if (($fi <= 14 || ($fi >= 36 && $fi <= 56) || $fi >= 73) && $nfr['viseme'] !== PcmVisemeAnalyzer::VISEME_CLOSED) {
            $noisyPauseOpen++;
        }
    }
    $assert(
        $noisyRes['has_speech'] === true
        && $noisyRes['noise_floor'] > 0.03
        && $noisyRes['last_speech_frame'] <= 70
        && $noisyPauseOpen === 0
        && ($noisyRes['frames'][22]['viseme'] ?? '') === PcmVisemeAnalyzer::VISEME_OPEN_VOWEL
        && ($noisyRes['frames'][62]['viseme'] ?? '') === PcmVisemeAnalyzer::VISEME_WIDE_SMILE_SPREAD,
        sprintf('Ambient -31 dBFS room hum gated cleanly (noise_floor=%.4f, last_speech_frame=%d, pause_leaks=%d)', $noisyRes['noise_floor'], $noisyRes['last_speech_frame'], $noisyPauseOpen)
    );

    // Regression: realistic 2-frame (67ms) bilabial M/B/P murmur above noise floor closes immediately between vowels
    $pcmShortMbp = $synthPcm(0.40, $sr, static fn(float $t): float => sin(2.0 * M_PI * 320.0 * $t) * 0.55)
        . $synthPcm(0.067, $sr, static fn(float $t): float => sin(2.0 * M_PI * 150.0 * $t) * 0.14)
        . $synthPcm(0.40, $sr, static fn(float $t): float => sin(2.0 * M_PI * 600.0 * $t) * 0.55);
    $mbpRes = PcmVisemeAnalyzer::analyzePcm($pcmShortMbp, $sr, 30.0, 0.867);
    $assert(
        ($mbpRes['frames'][10]['viseme'] ?? '') === PcmVisemeAnalyzer::VISEME_OPEN_VOWEL
        && ($mbpRes['frames'][12]['viseme'] ?? '') === PcmVisemeAnalyzer::VISEME_CLOSED
        && ($mbpRes['frames'][13]['viseme'] ?? '') === PcmVisemeAnalyzer::VISEME_CLOSED
        && ($mbpRes['frames'][15]['viseme'] ?? '') === PcmVisemeAnalyzer::VISEME_OPEN_VOWEL,
        'Short 67ms (2-frame) bilabial M/B/P murmur above noise floor closes mouth cleanly between vowels (f12..13)'
    );

    // Regression: high-frequency sibilant before a silent pause must NOT bleed wide_smile_spread onto the first frame of the next open vowel
    $pcmBleed = $synthPcm(0.40, $sr, static fn(float $t): float => sin(2.0 * M_PI * 5500.0 * $t) * 0.45)
        . $synthPcm(0.60, $sr, static fn(float $t): float => 0.0)
        . $synthPcm(0.40, $sr, static fn(float $t): float => sin(2.0 * M_PI * 300.0 * $t) * 0.55);
    $bleedRes = PcmVisemeAnalyzer::analyzePcm($pcmBleed, $sr, 30.0, 1.4);
    $assert(
        ($bleedRes['frames'][6]['viseme'] ?? '') === PcmVisemeAnalyzer::VISEME_WIDE_SMILE_SPREAD
        && ($bleedRes['frames'][29]['viseme'] ?? '') === PcmVisemeAnalyzer::VISEME_CLOSED
        && ($bleedRes['frames'][30]['viseme'] ?? '') === PcmVisemeAnalyzer::VISEME_OPEN_VOWEL
        && ($bleedRes['frames'][31]['viseme'] ?? '') === PcmVisemeAnalyzer::VISEME_OPEN_VOWEL,
        'Zero spectral bleed across silent pause: first onset frame after sibilant+pause classifies directly as open_vowel (f30)'
    );

    // -----------------------------------------------------------------
    // 3. Server-Side FFmpeg Concat Demuxer Pixel-Level Frame Accuracy Proof
    // -----------------------------------------------------------------
    $tmpDir = sys_get_temp_dir() . '/lm_vissync_' . bin2hex(random_bytes(4));
    @mkdir($tmpDir, 0755, true);
    $tmpDirs[] = $tmpDir;

    $makeSolidJpg = static function (string $path, int $r, int $g, int $b): void {
        $im = imagecreatetruecolor(512, 576);
        imagefilledrectangle($im, 0, 0, 512, 576, (int)imagecolorallocate($im, $r, $g, $b));
        imagejpeg($im, $path, 95);
        imagedestroy($im);
    };
    $closedJpg = $tmpDir . '/closed_blue.jpg';
    $openJpg = $tmpDir . '/open_red.jpg';
    $spreadJpg = $tmpDir . '/spread_green.jpg';
    $makeSolidJpg($closedJpg, 20, 45, 220);  // Blue = closed
    $makeSolidJpg($openJpg, 225, 30, 30);    // Red = open_vowel
    $makeSolidJpg($spreadJpg, 30, 215, 45);  // Green = wide_smile_spread

    $wavPath = $tmpDir . '/speech_3s.wav';
    file_put_contents($wavPath, LivingMotionVideoService::pcmToWav($fullPcm, $sr, 1, 16));
    $mp4Path = $tmpDir . '/speech_synced.mp4';

    $svc = new LivingMotionVideoService();
    $t0 = microtime(true);
    $compiled = $svc->compileOpticalFlowMp4(
        [$closedJpg, $openJpg, $spreadJpg],
        $wavPath,
        $mp4Path,
        'talk_tribute',
        [
            'cinematic_polish' => false,
            'burn_captions'    => false,
            'music_bed'        => 'none',
            'output_format'    => 'portrait',
        ]
    );
    $compileSec = microtime(true) - $t0;
    $assert($compiled && is_file($mp4Path) && filesize($mp4Path) > 4096, sprintf('FFmpeg concat demuxer compiles 30 fps frame-accurate speaking MP4 (%.2fs)', $compileSec));

    $ffprobe = LivingMotionVideoService::resolveFfprobeBinary();
    $ffmpeg = LivingMotionVideoService::resolveFfmpegBinary();
    $vProbe = json_decode((string)shell_exec(
        escapeshellarg((string)$ffprobe) . ' -v error -select_streams v:0 '
        . '-show_entries stream=r_frame_rate,codec_name,profile,level,pix_fmt,color_range -of json '
        . escapeshellarg($mp4Path) . ' 2>/dev/null'
    ), true);
    $vs = $vProbe['streams'][0] ?? [];
    $assert(
        ($vs['r_frame_rate'] ?? '') === '30/1'
        && ($vs['codec_name'] ?? '') === 'h264'
        && ($vs['profile'] ?? '') === 'Main'
        && (int)($vs['level'] ?? 0) === 31
        && ($vs['pix_fmt'] ?? '') === 'yuv420p',
        'Compiled speaking MP4 runs at exact 30/1 fps H.264 Main Level 3.1 yuv420p (' . json_encode($vs) . ')'
    );

    // Sample decoded video frames at exact speech timestamps and verify RGB mouth state!
    $probeRgbAt = static function (float $ts) use ($ffmpeg, $mp4Path, $tmpDir): ?array {
        $png = $tmpDir . '/frame_' . str_replace('.', '_', sprintf('%.2f', $ts)) . '.png';
        @exec(
            escapeshellarg((string)$ffmpeg) . ' -nostdin -y -loglevel error -ss ' . sprintf('%.3f', $ts)
            . ' -i ' . escapeshellarg($mp4Path) . ' -frames:v 1 ' . escapeshellarg($png) . ' 2>/dev/null'
        );
        if (!is_file($png)) {
            return null;
        }
        $im = @imagecreatefrompng($png);
        if (!$im instanceof \GdImage) {
            return null;
        }
        $rgb = imagecolorsforindex($im, imagecolorat($im, 256, 200));
        imagedestroy($im);
        return $rgb;
    };

    $rgbInit = $probeRgbAt(0.25);     // 0.00–0.40s silence -> Blue (closed)
    $rgbOpen = $probeRgbAt(0.70);     // 0.40–1.00s open_vowel -> Red
    $rgbPause = $probeRgbAt(1.25);    // 1.00–1.40s pause -> Blue (closed)
    $rgbSpread = $probeRgbAt(1.70);   // 1.40–2.00s wide_smile_spread -> Green
    $rgbTail = $probeRgbAt(2.85);     // 2.50–3.60s post-word silence -> Blue (closed)

    $assert(is_array($rgbInit) && $rgbInit['blue'] > $rgbInit['red'] + 80 && $rgbInit['blue'] > $rgbInit['green'] + 80, 'MP4 frame @ 0.25s (initial silence) renders closed mouth (Blue: ' . json_encode($rgbInit) . ')');
    $assert(is_array($rgbOpen) && $rgbOpen['red'] > $rgbOpen['blue'] + 80 && $rgbOpen['red'] > $rgbOpen['green'] + 80, 'MP4 frame @ 0.70s (A/O/U vowel) renders open_vowel mouth (Red: ' . json_encode($rgbOpen) . ')');
    $assert(is_array($rgbPause) && $rgbPause['blue'] > $rgbPause['red'] + 80 && $rgbPause['blue'] > $rgbPause['green'] + 80, 'MP4 frame @ 1.25s (mid-sentence breath/pause) forces closed mouth (Blue: ' . json_encode($rgbPause) . ')');
    $assert(is_array($rgbSpread) && $rgbSpread['green'] > $rgbSpread['red'] + 80 && $rgbSpread['green'] > $rgbSpread['blue'] + 80, 'MP4 frame @ 1.70s (E/I/S spread vowel) renders wide_smile_spread mouth (Green: ' . json_encode($rgbSpread) . ')');
    $assert(is_array($rgbTail) && $rgbTail['blue'] > $rgbTail['red'] + 80 && $rgbTail['blue'] > $rgbTail['green'] + 80, 'MP4 frame @ 2.85s (after final word ends) forces closed mouth (Blue: ' . json_encode($rgbTail) . ')');

    // 3a-zoom. Verify frame-accurate RGB lip-sync holds with default cinematic_polish=true (zoompan enabled)
    $zoomMp4Path = $tmpDir . '/speech_synced_zoom.mp4';
    $zoomCompiled = $svc->compileOpticalFlowMp4(
        [$closedJpg, $openJpg, $spreadJpg],
        $wavPath,
        $zoomMp4Path,
        'talk_tribute',
        ['cinematic_polish' => true, 'burn_captions' => false, 'music_bed' => 'none', 'output_format' => 'portrait']
    );
    $probeRgbOnZoom = static function (float $ts) use ($ffmpeg, $zoomMp4Path, $tmpDir): ?array {
        $png = $tmpDir . '/zfr_' . str_replace('.', '_', sprintf('%.2f', $ts)) . '.png';
        @exec(
            escapeshellarg((string)$ffmpeg) . ' -nostdin -y -loglevel error -ss ' . sprintf('%.3f', $ts)
            . ' -i ' . escapeshellarg($zoomMp4Path) . ' -frames:v 1 ' . escapeshellarg($png) . ' 2>/dev/null'
        );
        if (!is_file($png)) {
            return null;
        }
        $im = @imagecreatefrompng($png);
        if (!$im instanceof \GdImage) {
            return null;
        }
        $rgb = imagecolorsforindex($im, imagecolorat($im, 256, 200));
        imagedestroy($im);
        return $rgb;
    };
    $zOpen = $zoomCompiled ? $probeRgbOnZoom(0.70) : null;
    $zPause = $zoomCompiled ? $probeRgbOnZoom(1.25) : null;
    $zSpread = $zoomCompiled ? $probeRgbOnZoom(1.70) : null;
    $zTail = $zoomCompiled ? $probeRgbOnZoom(2.85) : null;
    $assert(
        $zoomCompiled
        && is_array($zOpen) && $zOpen['red'] > $zOpen['blue'] + 80
        && is_array($zPause) && $zPause['blue'] > $zPause['red'] + 80
        && is_array($zSpread) && $zSpread['green'] > $zSpread['red'] + 80
        && is_array($zTail) && $zTail['blue'] > $zTail['red'] + 80,
        'Default cinematic_polish=true (zoompan) preserves exact frame-accurate lip-sync across open/pause/spread/tail'
    );

    // 3a-opt. Explicit ffmpeg_mode=optical_flow compiles cleanly and preserves exact frame-accurate lip-sync without minterpolate ghosting
    $optMp4Path = $tmpDir . '/speech_synced_opt.mp4';
    $optCompiled = $svc->compileOpticalFlowMp4(
        [$closedJpg, $openJpg, $spreadJpg],
        $wavPath,
        $optMp4Path,
        'talk_tribute',
        ['ffmpeg_mode' => 'optical_flow', 'cinematic_polish' => true, 'burn_captions' => false, 'music_bed' => 'none', 'output_format' => 'portrait']
    );
    $probeRgbOnOpt = static function (float $ts) use ($ffmpeg, $optMp4Path, $tmpDir): ?array {
        $png = $tmpDir . '/ofr_' . str_replace('.', '_', sprintf('%.2f', $ts)) . '.png';
        @exec(
            escapeshellarg((string)$ffmpeg) . ' -nostdin -y -loglevel error -ss ' . sprintf('%.3f', $ts)
            . ' -i ' . escapeshellarg($optMp4Path) . ' -frames:v 1 ' . escapeshellarg($png) . ' 2>/dev/null'
        );
        if (!is_file($png)) {
            return null;
        }
        $im = @imagecreatefrompng($png);
        if (!$im instanceof \GdImage) {
            return null;
        }
        $rgb = imagecolorsforindex($im, imagecolorat($im, 256, 200));
        imagedestroy($im);
        return $rgb;
    };
    $oOpen = $optCompiled ? $probeRgbOnOpt(0.70) : null;
    $oPause = $optCompiled ? $probeRgbOnOpt(1.25) : null;
    $oSpread = $optCompiled ? $probeRgbOnOpt(1.70) : null;
    $oTail = $optCompiled ? $probeRgbOnOpt(2.85) : null;
    $assert(
        $optCompiled
        && is_array($oOpen) && $oOpen['red'] > $oOpen['blue'] + 80
        && is_array($oPause) && $oPause['blue'] > $oPause['red'] + 80
        && is_array($oSpread) && $oSpread['green'] > $oSpread['red'] + 80
        && is_array($oTail) && $oTail['blue'] > $oTail['red'] + 80,
        'Explicit ffmpeg_mode=optical_flow compiles cleanly and preserves exact frame-accurate lip-sync'
    );

    // 3b. Pure silent talk_tribute audio must stay 100% closed (never mutter on a fixed timer)
    $silentWavPath = $tmpDir . '/pure_silence_2s.wav';
    file_put_contents($silentWavPath, LivingMotionVideoService::pcmToWav(str_repeat("\x00\x00", $sr * 2), $sr, 1, 16));
    $silentMp4Path = $tmpDir . '/silent_talk.mp4';
    $silentCompiled = $svc->compileOpticalFlowMp4(
        [$closedJpg, $openJpg, $spreadJpg],
        $silentWavPath,
        $silentMp4Path,
        'talk_tribute',
        ['cinematic_polish' => false, 'burn_captions' => false, 'music_bed' => 'none']
    );
    $probeRgbOn = static function (string $videoFile, float $ts) use ($ffmpeg, $tmpDir): ?array {
        $png = $tmpDir . '/fr_' . md5($videoFile . '_' . $ts) . '.png';
        @exec(
            escapeshellarg((string)$ffmpeg) . ' -nostdin -y -loglevel error -ss ' . sprintf('%.3f', $ts)
            . ' -i ' . escapeshellarg($videoFile) . ' -frames:v 1 ' . escapeshellarg($png) . ' 2>/dev/null'
        );
        if (!is_file($png)) {
            return null;
        }
        $im = @imagecreatefrompng($png);
        if (!$im instanceof \GdImage) {
            return null;
        }
        $rgb = imagecolorsforindex($im, imagecolorat($im, 256, 200));
        imagedestroy($im);
        return $rgb;
    };
    $sRgb1 = $silentCompiled ? $probeRgbOn($silentMp4Path, 0.50) : null;
    $sRgb2 = $silentCompiled ? $probeRgbOn($silentMp4Path, 1.50) : null;
    $assert(
        $silentCompiled
        && is_array($sRgb1) && $sRgb1['blue'] > $sRgb1['red'] + 80
        && is_array($sRgb2) && $sRgb2['blue'] > $sRgb2['red'] + 80,
        'Pure silent talk_tribute MP4 keeps mouth 100% closed (zero fixed-timer muttering)'
    );

    // 3c. Worst-case stack: WebM Opus voice + talk_tribute + 9:16 Story + cinema zoom + burned caption pill + warm_piano
    $webmPath = $tmpDir . '/speech_3s.webm';
    @exec(escapeshellarg((string)$ffmpeg) . ' -nostdin -y -loglevel error -i ' . escapeshellarg($wavPath) . ' -c:a libopus ' . escapeshellarg($webmPath) . ' 2>/dev/null');
    $storyMp4Path = $tmpDir . '/speech_story_9_16.mp4';
    $storyInputAudio = (is_file($webmPath) && filesize($webmPath) > 512) ? $webmPath : $wavPath;
    $storyCompiled = $svc->compileOpticalFlowMp4(
        [$closedJpg, $openJpg, $spreadJpg],
        $storyInputAudio,
        $storyMp4Path,
        'talk_tribute',
        [
            'output_format'    => 'story_9_16',
            'cinematic_polish' => true,
            'burn_captions'    => true,
            'caption_text'     => 'Sending love across every generation',
            'music_bed'        => 'warm_piano',
        ]
    );
    $storyProbe = $storyCompiled ? json_decode((string)shell_exec(
        escapeshellarg((string)$ffprobe) . ' -v error '
        . '-show_entries format=duration:stream=codec_name,profile,level,pix_fmt,width,height,r_frame_rate -of json '
        . escapeshellarg($storyMp4Path) . ' 2>/dev/null'
    ), true) : null;
    $stStreams = $storyProbe['streams'] ?? [];
    $stVideo = null;
    $stHasAac = false;
    foreach ($stStreams as $st) {
        if (($st['codec_name'] ?? '') === 'h264') {
            $stVideo = $st;
        } elseif (($st['codec_name'] ?? '') === 'aac') {
            $stHasAac = true;
        }
    }
    $stBytes = $storyCompiled ? (string)(@file_get_contents($storyMp4Path) ?: '') : '';
    $stFaststart = strpos($stBytes, 'moov') !== false && strpos($stBytes, 'mdat') !== false && strpos($stBytes, 'moov') < strpos($stBytes, 'mdat');
    $assert(
        $storyCompiled
        && is_array($stVideo)
        && ($stVideo['r_frame_rate'] ?? '') === '30/1'
        && (int)($stVideo['width'] ?? 0) === 576
        && (int)($stVideo['height'] ?? 0) === 1024
        && ($stVideo['profile'] ?? '') === 'Main'
        && (int)($stVideo['level'] ?? 0) === 31
        && ($stVideo['pix_fmt'] ?? '') === 'yuv420p'
        && $stHasAac
        && $stFaststart,
        'WebM voice + talk_tribute + 9:16 Story + cinema zoom + captions + warm_piano compiles valid 30fps 576x1024 H.264 Main L3.1 + AAC +faststart MP4'
    );

    // 3b. Studio Vocal Mastering: trims leading dead silence and boosts quiet own-voice SNR cleanly
    $rawQuietVoicePcm = $synthPcm(0.65, $sr, static fn(float $t): float => 0.0)
        . $synthPcm(0.95, $sr, static fn(float $t): float => sin(2.0 * M_PI * 360.0 * $t) * 0.045);
    $rawQuietWav = $tmpDir . '/quiet_own_voice.wav';
    $masterWav = $tmpDir . '/master_own_voice.wav';
    file_put_contents($rawQuietWav, LivingMotionVideoService::pcmToWav($rawQuietVoicePcm, $sr, 1, 16));
    $mastered = $svc->masterUserVoiceToWav($rawQuietWav, $masterWav);
    $masterVis = ($mastered !== null && is_file($masterWav)) ? PcmVisemeAnalyzer::analyzeWavBytes((string)file_get_contents($masterWav), 30.0) : null;
    $masterDur = is_array($masterVis) ? (float)($masterVis['audio_duration'] ?? 0.0) : 0.0;
    $assert(
        $mastered !== null
        && $masterDur >= 0.80 && $masterDur <= 1.35
        && is_array($masterVis)
        && ($masterVis['has_speech'] ?? false) === true
        && ($masterVis['peak_ref'] ?? 0.0) > 0.12,
        sprintf('Studio vocal mastering trims 0.65s leading silence (dur=%.2fs) & boosts quiet voice cleanly (peak=%.3f)', $masterDur, (float)($masterVis['peak_ref'] ?? 0.0))
    );

    // 3c. 4-level mouth aperture blending (closed -> 33% -> 67% -> 100% open)
    $apSegments = PcmVisemeAnalyzer::buildRunLengthSegments(
        [
            'fps'    => 30.0,
            'frames' => [
                ['viseme' => PcmVisemeAnalyzer::VISEME_CLOSED, 'rms' => 0.0, 'high_share' => 0.0],
                ['viseme' => PcmVisemeAnalyzer::VISEME_OPEN_VOWEL, 'rms' => 0.24, 'high_share' => 0.15],
                ['viseme' => PcmVisemeAnalyzer::VISEME_OPEN_VOWEL, 'rms' => 0.52, 'high_share' => 0.15],
                ['viseme' => PcmVisemeAnalyzer::VISEME_OPEN_VOWEL, 'rms' => 0.88, 'high_share' => 0.25],
            ],
        ],
        [
            PcmVisemeAnalyzer::VISEME_CLOSED            => 'c.jpg',
            PcmVisemeAnalyzer::VISEME_OPEN_VOWEL        => 'o100.jpg',
            PcmVisemeAnalyzer::VISEME_WIDE_SMILE_SPREAD => 's100.jpg',
        ],
        [
            'closed_open'    => 'o50.jpg',
            'closed_open_33' => 'o33.jpg',
            'closed_open_67' => 'o67.jpg',
        ]
    );
    $apPaths = array_column($apSegments, 'path');
    $assert(
        $apPaths === ['c.jpg', 'o33.jpg', 'o67.jpg', 'o100.jpg'],
        '4-level aperture run-length builder emits smooth closed -> 33% -> 67% -> 100% transitions (' . implode(' -> ', $apPaths) . ')'
    );

    // 3d. Lower-face speaking keyframe stabilisation keeps eyes/glasses/hair locked while moving mouth
    $makePortraitIm = static function (int $topB, int $mouthR): string {
        $im = imagecreatetruecolor(512, 576);
        imagefilledrectangle($im, 0, 0, 512, 576, (int)imagecolorallocate($im, 90, 95, $topB));
        imagefilledellipse($im, 256, 380, 110, 60, (int)imagecolorallocate($im, $mouthR, 60, 60));
        ob_start();
        imagejpeg($im, null, 95);
        $bytes = (string)ob_get_clean();
        imagedestroy($im);
        return $bytes;
    };
    $baseClosedPortrait = $makePortraitIm(140, 80);
    $shiftedSpeakingPortrait = $makePortraitIm(240, 235); // artificial upper-eye flicker (140 vs 240) + mouth open (80 vs 235)
    $stabilisedBytes = GroupFaceTileCompositor::stabiliseSpeakingKeyframe($baseClosedPortrait, $shiftedSpeakingPortrait, [
        'x' => 0.25,
        'y' => 0.20,
        'w' => 0.50,
        'h' => 0.45,
    ]);
    $eyeBaseB = -1;
    $eyeStabB = -1;
    $mouthStabR = -1;
    if (is_string($stabilisedBytes) && $stabilisedBytes !== '') {
        $imB = @imagecreatefromstring($baseClosedPortrait);
        $imS = @imagecreatefromstring($stabilisedBytes);
        if ($imB && $imS) {
            $eyeBaseB = ((int)imagecolorat($imB, 256, 175)) & 0xFF; // eye region stays ~140, NOT 240
            $eyeStabB = ((int)imagecolorat($imS, 256, 175)) & 0xFF;
            $mouthStabR = (((int)imagecolorat($imS, 256, 380)) >> 16) & 0xFF; // mouth region updates to ~235
            imagedestroy($imB);
            imagedestroy($imS);
        }
    }
    $assert(
        is_string($stabilisedBytes) && abs($eyeStabB - $eyeBaseB) <= 4 && $mouthStabR >= 210,
        sprintf('stabiliseSpeakingKeyframe keeps eyes/glasses locked (baseB=%d, stabB=%d) & animates mouth cleanly (mouthR=%d)', $eyeBaseB, $eyeStabB, $mouthStabR)
    );

    // -----------------------------------------------------------------
    // 4. Client-Side MediaPipe 478-Point WebGL2 Engine JS Verification (Node.js)
    // -----------------------------------------------------------------
    $compactTimeline = PcmVisemeAnalyzer::toCompactClientTimeline($analysis);
    $compactJsonPath = $tmpDir . '/compact_timeline.json';
    file_put_contents($compactJsonPath, json_encode($compactTimeline));

    $nodeScript = $tmpDir . '/verify_client_speech_sync.js';
    $engineJsPath = $rootDir . '/public/js/atg-living-motion-engine.js';
    $jsTestCode = <<<'JS'
const fs = require('fs');
const vm = require('vm');
const assert = require('assert');

const enginePath = process.argv[2];
const timelinePath = process.argv[3];
const timeline = JSON.parse(fs.readFileSync(timelinePath, 'utf8'));

const sandbox = {
  window: {},
  performance: { now: () => 1000 },
  Float32Array,
  Uint8Array,
  Uint16Array,
  WeakMap,
  Map,
  Math,
  Array,
  Object,
  Number,
  String,
  Boolean,
  Error,
  isFinite
};
sandbox.window = sandbox;
vm.runInNewContext(fs.readFileSync(enginePath, 'utf8'), sandbox);

const sync = sandbox.__AtgSpeechSync;
assert(sync && typeof sync.analyzeAnalyserBuffers === 'function', 'Exports __AtgSpeechSync helpers');

// 1. Timeline sampling matches PHP frame-for-frame
const sInit = sync.sampleVisemeTimeline(timeline, 0.20);
assert.strictEqual(sInit.viseme, 'closed', 'Timeline @ 0.20s is closed');
assert.strictEqual(sInit.rms, 0, 'Timeline @ 0.20s has rms=0');

const sOpen = sync.sampleVisemeTimeline(timeline, 0.70);
assert.strictEqual(sOpen.viseme, 'open_vowel', 'Timeline @ 0.70s is open_vowel');
assert(sOpen.rms > 0.7, 'Timeline @ 0.70s has strong rms');

const sPause = sync.sampleVisemeTimeline(timeline, 1.25);
assert.strictEqual(sPause.viseme, 'closed', 'Timeline @ 1.25s pause is closed');
assert.strictEqual(sPause.rms, 0, 'Timeline @ 1.25s pause has rms=0');

const sSpread = sync.sampleVisemeTimeline(timeline, 1.70);
assert.strictEqual(sSpread.viseme, 'wide_smile_spread', 'Timeline @ 1.70s is wide_smile_spread');
assert(sSpread.highShare > 0.6, 'Timeline @ 1.70s has high spectral share');

const sTail = sync.sampleVisemeTimeline(timeline, 2.85);
assert.strictEqual(sTail.viseme, 'closed', 'Timeline @ 2.85s post-word is closed');
assert.strictEqual(sTail.rms, 0, 'Timeline @ 2.85s post-word has rms=0');

// 2. Real-time Web Audio AnalyserNode DSP (RMS + ZCR + low/high bins + 2f attack / 3f release)
const dsp = sync.createAudioDspState();
const sr = 48000;
const fftSize = 1024;
const binCount = fftSize / 2;
const nyquist = sr / 2;
const binHz = nyquist / binCount;

function makeBuffers(freqHz, amp) {
  const td = new Float32Array(fftSize);
  for (let i = 0; i < fftSize; i++) {
    td[i] = amp > 0 ? Math.sin(2 * Math.PI * freqHz * (i / sr)) * amp : 0;
  }
  const fd = new Uint8Array(binCount);
  if (amp > 0) {
    const b = Math.min(binCount - 1, Math.round(freqHz / binHz));
    fd[b] = Math.min(255, Math.round(amp * 240));
    if (b > 0) fd[b - 1] = Math.min(255, Math.round(amp * 140));
    if (b + 1 < binCount) fd[b + 1] = Math.min(255, Math.round(amp * 140));
  }
  return { td, fd };
}

const sil = makeBuffers(0, 0);
const rSil = sync.analyzeAnalyserBuffers(sil.td, sil.fd, sr, dsp);
assert.strictEqual(rSil.viseme, 'closed', 'Analyser silence -> closed');
assert.strictEqual(rSil.rms, 0, 'Analyser silence -> rms=0');

const lowBuf = makeBuffers(300, 0.55);
const rLow1 = sync.analyzeAnalyserBuffers(lowBuf.td, lowBuf.fd, sr, dsp);
const rLow2 = sync.analyzeAnalyserBuffers(lowBuf.td, lowBuf.fd, sr, dsp);
assert.strictEqual(rLow2.viseme, 'open_vowel', 'Analyser 300Hz low vowel -> open_vowel');
assert(rLow2.rms > rLow1.rms && rLow2.rms > 0.70, 'Analyser 2-frame attack ramps above 0.70');

// Release across 3 silent frames -> closed
sync.analyzeAnalyserBuffers(sil.td, sil.fd, sr, dsp);
sync.analyzeAnalyserBuffers(sil.td, sil.fd, sr, dsp);
const rRel3 = sync.analyzeAnalyserBuffers(sil.td, sil.fd, sr, dsp);
assert.strictEqual(rRel3.viseme, 'closed', 'Analyser 3-frame release locks to closed');
assert.strictEqual(rRel3.rms, 0, 'Analyser 3-frame release zeroes rms');

const highBuf = makeBuffers(2400, 0.55);
sync.analyzeAnalyserBuffers(highBuf.td, highBuf.fd, sr, dsp);
const rHigh2 = sync.analyzeAnalyserBuffers(highBuf.td, highBuf.fd, sr, dsp);
assert.strictEqual(rHigh2.viseme, 'wide_smile_spread', 'Analyser 2400Hz high vowel -> wide_smile_spread');

// 3. Direct MediaPipe 478-point Upper-Lip, Lower-Lip, Corner & Jaw Vertex Deformation
const anchorIds = sync.FACE_ANCHOR_INDICES;
const slotOf = sync.ANCHOR_SLOT_BY_LM;
const pts = [];
for (let i = 0; i < anchorIds.length; i++) {
  const id = anchorIds[i];
  if (id === 10) pts.push({ x: 0.5, y: 0.20 });       // forehead
  else if (id === 152) pts.push({ x: 0.5, y: 0.75 }); // chin (faceH = 0.55)
  else if (id === 61 || id === 78) pts.push({ x: 0.40, y: 0.60 });  // left mouth corner
  else if (id === 291 || id === 308) pts.push({ x: 0.60, y: 0.60 }); // right mouth corner (mouthW = 0.20)
  else pts.push({ x: 0.5, y: 0.5 });
}
// Append 16 perimeter anchors
for (let p = 0; p < 16; p++) pts.push({ x: 0, y: 0 });

const dClosed = sync.computeLipVertexDeltas(pts, 1, { rms: 0, highShare: 0, viseme: 'closed', stateIdx: 0 }, 1.0);
let maxClosed = 0;
for (let i = 0; i < dClosed.length; i++) maxClosed = Math.max(maxClosed, Math.abs(dClosed[i]));
assert.strictEqual(maxClosed, 0, 'Closed viseme applies strictly 0.0 vertex delta everywhere');

const dOpen = sync.computeLipVertexDeltas(pts, 1, { rms: 0.9, highShare: 0.1, viseme: 'open_vowel', stateIdx: 1 }, 1.0);
assert(dOpen[slotOf[13] * 2 + 1] < -0.005, 'open_vowel lifts inner upper lip (lm 13 dy < 0)');
assert(dOpen[slotOf[14] * 2 + 1] > 0.02, 'open_vowel drops inner lower lip (lm 14 dy > 0)');
assert(dOpen[slotOf[152] * 2 + 1] > 0.01, 'open_vowel drops jaw/chin (lm 152 dy > 0)');
assert.strictEqual(dOpen[slotOf[33] * 2 + 1], 0, 'open_vowel keeps left eye landmark completely anchored (0.0)');
assert.strictEqual(dOpen[slotOf[1] * 2 + 1], 0, 'open_vowel keeps nose tip landmark completely anchored (0.0)');
assert.strictEqual(dOpen[anchorIds.length * 2], 0, 'open_vowel keeps perimeter anchors fixed (0.0)');

const dSpread = sync.computeLipVertexDeltas(pts, 1, { rms: 0.9, highShare: 0.85, viseme: 'wide_smile_spread', stateIdx: 2 }, 1.0);
assert(dSpread[slotOf[61] * 2] < -0.005, 'wide_smile_spread pulls left mouth corner outward (lm 61 dx < 0)');
assert(dSpread[slotOf[291] * 2] > 0.005, 'wide_smile_spread pulls right mouth corner outward (lm 291 dx > 0)');
assert(dSpread[slotOf[14] * 2 + 1] > 0 && dSpread[slotOf[14] * 2 + 1] < dOpen[slotOf[14] * 2 + 1], 'wide_smile_spread opens jaw moderately compared to open_vowel');

// 3b. Regression: inner lower lip weights decrease strictly monotonically from center to both corners
const leftChain = [14, 87, 178, 88, 95].map(id => dOpen[slotOf[id] * 2 + 1]);
const rightChain = [14, 317, 402, 318, 324].map(id => dOpen[slotOf[id] * 2 + 1]);
for (let c = 1; c < leftChain.length; c++) {
  assert(leftChain[c] < leftChain[c - 1], 'Inner lower lip left chain monotonically decreases at index ' + c);
  assert(rightChain[c] < rightChain[c - 1], 'Inner lower lip right chain monotonically decreases at index ' + c);
}

// 3c. Regression: tightly closed coincident lip landmarks retain 100% of upper & lower inner lip vertices after triangulation
const closedLipPts = anchorIds.map((id, i) => {
  if ([13, 14].includes(id)) return { x: 0.50, y: 0.60 };
  if ([82, 87].includes(id)) return { x: 0.47, y: 0.60 };
  if ([312, 317].includes(id)) return { x: 0.53, y: 0.60 };
  return { x: 0.20 + ((i * 37) % 60) / 100, y: 0.15 + ((i * 23) % 70) / 100 };
}).concat([{ x: 0, y: 0 }, { x: 1, y: 0 }, { x: 1, y: 1 }, { x: 0, y: 1 }]);
const prepPts = sync.prepareTriangulationPoints(closedLipPts, 1);
const closedTris = sandbox.__AtgDelaunayTriangulate(prepPts);
const usedSlots = new Set(closedTris);
for (const lm of [13, 14, 82, 87, 312, 317]) {
  assert(usedSlots.has(slotOf[lm]), 'Tightly closed lip triangulation preserves landmark ' + lm);
}

// 3d. Regression: 120Hz display dtSec preserves 30fps-equivalent 3-frame (~100ms) release instead of closing at 25ms
const dsp120 = sync.createAudioDspState();
for (let f = 0; f < 8; f++) sync.analyzeAnalyserBuffers(lowBuf.td, lowBuf.fd, sr, dsp120, 1 / 120);
assert.strictEqual(dsp120.env > 0.70, true, '120Hz attack reaches active level within ~67ms');
// After 3 ticks at 120Hz (25ms), mouth should still be smoothly releasing (not slammed shut at 25ms)
let r120Early = null;
for (let f = 0; f < 3; f++) r120Early = sync.analyzeAnalyserBuffers(sil.td, sil.fd, sr, dsp120, 1 / 120);
assert(r120Early.rms > 0.20, '120Hz release does not prematurely slam shut after 25ms');
// After 12 ticks at 120Hz (100ms = 3 frames @ 30fps), mouth locks strictly closed
let r120Done = null;
for (let f = 0; f < 9; f++) r120Done = sync.analyzeAnalyserBuffers(sil.td, sil.fd, sr, dsp120, 1 / 120);
assert.strictEqual(r120Done.viseme, 'closed', '120Hz release locks closed after 100ms');
assert.strictEqual(r120Done.rms, 0, '120Hz release zeroes rms after 100ms');

// 4. Engine _updateState locks closed when audio is paused or ended (never mutters)
const fakeCanvas = { width: 512, height: 576, getContext: () => null };
const engine = new sandbox.AtgLivingMotionEngine(fakeCanvas);
engine.frames = [{ img: {}, points: pts, texture: null }, { img: {}, points: pts, texture: null }, { img: {}, points: pts, texture: null }, { img: {}, points: pts, texture: null }];
engine.setEmotionMode('talk_tribute');
engine.setVisemeTimeline(timeline);
engine.attachedAudioEl = { paused: false, ended: false, currentTime: 0.70 };
engine._updateState(1000, 0.70);
assert.strictEqual(engine.speechState.viseme, 'open_vowel', 'Engine _updateState tracks open_vowel at 0.70s');
assert.strictEqual(engine.frameIdxB, 1, 'Engine _updateState targets F1 for open_vowel');

engine.attachedAudioEl.currentTime = 1.70;
engine._updateState(2000, 1.70);
assert.strictEqual(engine.speechState.viseme, 'wide_smile_spread', 'Engine _updateState tracks wide_smile_spread at 1.70s');
assert.strictEqual(engine.frameIdxB, 2, 'Engine _updateState targets F2 for wide_smile_spread');

engine.attachedAudioEl.currentTime = 1.25;
engine._updateState(2500, 1.25);
assert.strictEqual(engine.speechState.viseme, 'closed', 'Engine _updateState forces closed at 1.25s pause');
assert.strictEqual(engine.frameIdxB, 0, 'Engine _updateState targets F0 at pause');

engine.attachedAudioEl.paused = true;
for (let k = 0; k < 5; k++) engine._updateState(3000 + k * 33, 2.0 + k * 0.033);
assert.strictEqual(engine.speechState.viseme, 'closed', 'Engine _updateState locks closed when audio is paused');
assert.strictEqual(engine.morphAlpha, 0, 'Engine _updateState zeroes morphAlpha when audio is paused');

// 4b. Regression: non-talk preset (warm_smile) with attached paused audioEl still animates expression keyframes
engine.setEmotionMode('warm_smile');
engine._updateState(4000, 1.50);
assert(engine.frameIdxA !== 0 || engine.frameIdxB !== 0 || engine.morphAlpha > 0, 'warm_smile preset animates expression keyframes even when paused audioEl + visemeTimeline are attached');

// 4c. Regression: AnalyserNode zero spectral bleed across silent pause (sibilant -> pause -> 300Hz vowel)
const dspBleed = sync.createAudioDspState();
const sibBuf = makeBuffers(5500, 0.50);
sync.analyzeAnalyserBuffers(sibBuf.td, sibBuf.fd, sr, dspBleed);
const rSib = sync.analyzeAnalyserBuffers(sibBuf.td, sibBuf.fd, sr, dspBleed);
assert.strictEqual(rSib.viseme, 'wide_smile_spread', 'Analyser 5500Hz sibilant -> wide_smile_spread');
for (let f = 0; f < 4; f++) sync.analyzeAnalyserBuffers(sil.td, sil.fd, sr, dspBleed);
const rAfterPause = sync.analyzeAnalyserBuffers(lowBuf.td, lowBuf.fd, sr, dspBleed);
assert.strictEqual(rAfterPause.viseme, 'open_vowel', 'Analyser first frame after sibilant+pause snaps cleanly to open_vowel');

// 4d. Regression: attachAudioElement tolerates rejected resume() and InvalidStateError without throwing,
// and detachAudioElement / empty src cleanly clears hasAudioSource
sandbox.AudioContext = function () {
  this.state = 'suspended';
  this.sampleRate = 48000;
  this.destination = {};
  this.resume = () => Promise.reject(new Error('Autoplay blocked'));
  this.createAnalyser = () => ({ fftSize: 1024, frequencyBinCount: 512, smoothingTimeConstant: 0.2, connect: () => {} });
  this.createMediaElementSource = () => { throw new Error('InvalidStateError: already connected'); };
};
const safeEngine = new sandbox.AtgLivingMotionEngine(fakeCanvas);
safeEngine.frames = engine.frames;
safeEngine.setEmotionMode('talk_tribute');
safeEngine.setVisemeTimeline(timeline);
const guardedAudio = {
  paused: false,
  ended: false,
  currentTime: 0.70,
  _srcAttr: '/voice.wav',
  getAttribute: (k) => (k === 'src' ? guardedAudio._srcAttr : null)
};
safeEngine.attachAudioElement(guardedAudio);
safeEngine._updateState(1000, 0.70);
assert.strictEqual(safeEngine.speechState.viseme, 'open_vowel', 'Timeline lip-sync still locks when createMediaElementSource throws');
guardedAudio._srcAttr = null;
assert.strictEqual(safeEngine._sampleActiveAudioSpeech(1 / 30).hasAudioSource, false, 'Removed audio src attribute reports hasAudioSource=false');
safeEngine.detachAudioElement();
assert.strictEqual(safeEngine.attachedAudioEl, null, 'detachAudioElement clears attachedAudioEl');
assert.strictEqual(safeEngine.isAudioDriven, false, 'detachAudioElement clears isAudioDriven');

// 4e. Regression: Bowyer-Watson Delaunay covers 100% of [0, 1]^2 canvas for edge-adjacent portraits and 4-face groups (no holes)
const PERIM_TEST = [
  { x: 0.0, y: 0.0 }, { x: 0.33, y: 0.0 }, { x: 0.67, y: 0.0 }, { x: 1.0, y: 0.0 },
  { x: 1.0, y: 0.33 }, { x: 1.0, y: 0.67 }, { x: 1.0, y: 1.0 },
  { x: 0.67, y: 1.0 }, { x: 0.33, y: 1.0 }, { x: 0.0, y: 1.0 },
  { x: 0.0, y: 0.67 }, { x: 0.0, y: 0.33 },
  { x: 0.25, y: 0.85 }, { x: 0.5, y: 0.88 }, { x: 0.75, y: 0.85 }, { x: 0.5, y: 0.12 }
];
const makeSyntheticFace = (cx, cy, rx, ry) => {
  const out = [];
  for (let i = 0; i < sync.FACE_ANCHOR_INDICES.length; i++) {
    const a = (i / sync.FACE_ANCHOR_INDICES.length) * Math.PI * 2;
    const r = 0.35 + ((i * 7) % 10) * 0.065;
    out.push({ x: Math.max(0.02, Math.min(0.98, cx + Math.cos(a) * rx * r)), y: Math.max(0.02, Math.min(0.98, cy + Math.sin(a) * ry * r)) });
  }
  return out;
};
const edgePortraitPts = makeSyntheticFace(0.32, 0.48, 0.24, 0.26).concat(PERIM_TEST);
const edgePortraitTris = sandbox.__AtgDelaunayTriangulate(sync.prepareTriangulationPoints(edgePortraitPts, 1));
const edgeCov = sync.computeMeshCoverageArea(edgePortraitPts, edgePortraitTris);
assert(edgeCov >= 0.999 && edgeCov <= 1.001, 'Left-shifted close-up Delaunay covers 100% of [0,1]^2 (cov=' + edgeCov.toFixed(6) + ')');

let grpPts = [];
for (const cx of [0.16, 0.38, 0.62, 0.84]) grpPts = grpPts.concat(makeSyntheticFace(cx, 0.45, 0.08, 0.14));
grpPts = grpPts.concat(PERIM_TEST);
const grpTris = sandbox.__AtgDelaunayTriangulate(sync.prepareTriangulationPoints(grpPts, 4));
const grpCov = sync.computeMeshCoverageArea(grpPts, grpTris);
assert(grpCov >= 0.999 && grpCov <= 1.001, '4-face group Delaunay covers 100% of [0,1]^2 (cov=' + grpCov.toFixed(6) + ')');

console.log('CLIENT_JS_SPEECH_SYNC_OK');
JS;
    file_put_contents($nodeScript, $jsTestCode);

    $nodeBin = trim((string)shell_exec('PATH="/opt/homebrew/bin:/usr/local/bin:$PATH" which node 2>/dev/null'));
    $nodeOut = [];
    $nodeRc = 1;
    exec(
        escapeshellarg($nodeBin !== '' ? $nodeBin : 'node') . ' '
        . escapeshellarg($nodeScript) . ' '
        . escapeshellarg($engineJsPath) . ' '
        . escapeshellarg($compactJsonPath) . ' 2>&1',
        $nodeOut,
        $nodeRc
    );
    $nodeStr = implode("\n", $nodeOut);
    $assert(
        $nodeRc === 0 && str_contains($nodeStr, 'CLIENT_JS_SPEECH_SYNC_OK'),
        'Client WebGL2 478-point Delaunay engine JS DSP, timeline lock, lip/jaw vertex deltas & pause-closure pass in Node.js' . ($nodeRc !== 0 ? (' [' . $nodeStr . ']') : '')
    );

    echo "\n=================================================================\n";
    if ($fail === 0) {
        echo "🏆 ALL SPEECH-SYNC & VISEME ENGINE TESTS PASSED! ({$pass} passed)\n";
        echo "=================================================================\n";
        exit(0);
    }
    echo "❌ SPEECH-SYNC TESTS FAILED: {$fail} failed, {$pass} passed\n";
    echo "=================================================================\n";
    exit(1);
} finally {
    foreach ($tmpDirs as $d) {
        foreach (glob($d . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($d);
    }
}
