<?php

declare(strict_types=1);

putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = 'testing';

require_once __DIR__ . '/../app/config/_env.php';

use App\services\LivingMotionVideoService;

$passed = 0;
$failed = 0;
$assert = static function (bool $cond, string $label) use (&$passed, &$failed): void {
    if ($cond) {
        echo "[PASS] {$label}\n";
        $passed++;
    } else {
        echo "[FAIL] {$label}\n";
        $failed++;
    }
};

$root = dirname(__DIR__);
$sidecarScript = $root . '/scripts/gpu_video_sidecar_server.py';
$runnerScript = $root . '/deploy/gpu-sidecar/liveportrait_sadtalker_runner.py';
$pythonBin = trim((string)shell_exec('command -v python3')) ?: 'python3';

$sock = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
$port = 18787;
if (is_resource($sock)) {
    $name = stream_socket_get_name($sock, false);
    if (is_string($name) && preg_match('/:(\d+)$/', $name, $m) === 1) {
        $port = (int)$m[1];
    }
    fclose($sock);
}

$token = 'test_secret_32bytes_' . bin2hex(random_bytes(8));
$sidecarUrl = "http://127.0.0.1:{$port}";
$tmpSidecarDir = sys_get_temp_dir() . '/atg_sidecar_test_' . bin2hex(random_bytes(4));
@mkdir($tmpSidecarDir, 0700, true);

$prevEnv = [
    'ATG_VIDEO_SIDECAR_URL'     => $_ENV['ATG_VIDEO_SIDECAR_URL'] ?? null,
    'ATG_VIDEO_SIDECAR_TOKEN'   => $_ENV['ATG_VIDEO_SIDECAR_TOKEN'] ?? null,
    'ATG_VIDEO_SIDECAR_TIMEOUT' => $_ENV['ATG_VIDEO_SIDECAR_TIMEOUT'] ?? null,
    'LIVING_MOTION_ASYNC_QUEUE' => $_ENV['LIVING_MOTION_ASYNC_QUEUE'] ?? null,
];

$proc = null;
$pipes = [];
$createdJobId = '';

try {
    $childEnv = array_merge($_ENV, [
        'PATH'                    => '/opt/homebrew/bin:/usr/local/bin:/usr/bin:/bin',
        'ATG_SIDECAR_HOST'        => '127.0.0.1',
        'ATG_SIDECAR_PORT'        => (string)$port,
        'ATG_VIDEO_SIDECAR_TOKEN' => $token,
        'ATG_SIDECAR_STORAGE_DIR' => $tmpSidecarDir,
        'ATG_SIDECAR_QUIET'       => '1',
        'ATG_GPU_I2V_CMD'         => "{$pythonBin} {$runnerScript} --mock-ffmpeg --image {image} --audio {audio} --output {output} --preset {preset} --aspect {aspect} --duration {duration} --group {group_photo} --output-format {output_format}",
    ]);

    $proc = proc_open(
        [$pythonBin, $sidecarScript],
        [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ],
        $pipes,
        $root,
        $childEnv
    );
    if (is_resource($proc) && isset($pipes[0]) && is_resource($pipes[0])) {
        fclose($pipes[0]);
    }

    $ready = false;
    $deadline = microtime(true) + 6.0;
    while (microtime(true) < $deadline) {
        $probe = @fsockopen('127.0.0.1', $port, $e1, $e2, 0.25);
        if (is_resource($probe)) {
            fclose($probe);
            $ready = true;
            break;
        }
        usleep(120 * 1000);
    }
    $assert($ready, "Ephemeral sovereign GPU sidecar booted cleanly on {$sidecarUrl}");

    $_ENV['ATG_VIDEO_SIDECAR_URL'] = $sidecarUrl;
    putenv('ATG_VIDEO_SIDECAR_URL=' . $sidecarUrl);
    $_ENV['ATG_VIDEO_SIDECAR_TOKEN'] = $token;
    putenv('ATG_VIDEO_SIDECAR_TOKEN=' . $token);
    $_ENV['ATG_VIDEO_SIDECAR_TIMEOUT'] = '45';
    putenv('ATG_VIDEO_SIDECAR_TIMEOUT=45');
    $_ENV['LIVING_MOTION_ASYNC_QUEUE'] = 'false';
    putenv('LIVING_MOTION_ASYNC_QUEUE=false');

    // 1. Negative Auth Test: unauthenticated POST must return HTTP 401
    $chUnauth = curl_init($sidecarUrl . '/api/image-to-video');
    $unauthCode = 0;
    if ($chUnauth !== false) {
        curl_setopt_array($chUnauth, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => '{"job_id":"unauth_test"}',
            CURLOPT_TIMEOUT        => 5,
        ]);
        curl_exec($chUnauth);
        $unauthCode = (int)curl_getinfo($chUnauth, CURLINFO_HTTP_CODE);
        unset($chUnauth);
    }
    $assert($unauthCode === 401, 'Unauthenticated POST /api/image-to-video is rejected with HTTP 401');

    // 2. Provider Detection + Signed Health Probe
    $svc = new LivingMotionVideoService();
    $caps = $svc->detectActiveProvider();
    $health = $svc->checkSidecarHealth();
    $assert(
        ($caps['provider'] ?? '') === 'sidecar' && (int)($caps['tier'] ?? 0) === 1,
        'LivingMotionVideoService::detectActiveProvider() selects Tier-1 sovereign GPU sidecar'
    );
    $assert(
        !empty($health['online']) && ($health['backend'] ?? '') === 'custom_gpu_i2v',
        'Signed GET /health probe verifies live sidecar with custom_gpu_i2v backend'
    );

    // 3. End-to-End Signed Render (PHP -> Sidecar -> liveportrait_sadtalker_runner.py --mock-ffmpeg -> MP4)
    $img = imagecreatetruecolor(128, 128);
    imagefilledrectangle($img, 0, 0, 127, 127, imagecolorallocate($img, 145, 98, 72));
    ob_start();
    imagejpeg($img, null, 92);
    $jpgBytes = (string)ob_get_clean();
    imagedestroy($img);

    $pdo = \Src\Db::connect2();
    $res = $svc->startGeneration($pdo, 'u_sc_' . bin2hex(random_bytes(4)), 'FAM_SC_' . bin2hex(random_bytes(3)), [
        'image_source'  => 'data:image/jpeg;base64,' . base64_encode($jpgBytes),
        'motion_preset' => 'warm_smile',
        'output_format' => 'portrait',
        'async_queue'   => false,
    ]);
    $createdJobId = (string)($res['job_id'] ?? '');

    $vidUrl = (string)($res['video_url'] ?? '');
    $vidPath = $vidUrl !== '' ? ($root . $vidUrl) : '';
    $vidBytes = ($vidPath !== '' && is_file($vidPath)) ? (@file_get_contents($vidPath) ?: '') : '';
    $hasFtyp = strlen($vidBytes) >= 12 && substr($vidBytes, 4, 4) === 'ftyp';
    $probeJson = ($vidPath !== '' && is_file($vidPath))
        ? shell_exec(sprintf('ffprobe -v error -select_streams v:0 -show_entries stream=codec_name,profile,pix_fmt,level -of json %s', escapeshellarg($vidPath)))
        : '';
    $probeStream = is_string($probeJson) ? (json_decode($probeJson, true)['streams'][0] ?? []) : [];

    $assert(
        ($res['status'] ?? '') === 'completed'
        && ($res['provider'] ?? '') === 'sidecar'
        && str_contains((string)($res['provider_label'] ?? ''), 'custom_gpu_i2v')
        && $hasFtyp
        && ($probeStream['codec_name'] ?? '') === 'h264'
        && ($probeStream['profile'] ?? '') === 'Main'
        && ($probeStream['pix_fmt'] ?? '') === 'yuv420p',
        'End-to-end PHP -> HMAC Sidecar -> Open-Source Runner Adapter compiles validated H.264 Main yuv420p MP4'
    );

    if ($createdJobId !== '') {
        $del = $pdo->prepare('DELETE FROM family_living_motion_jobs WHERE job_id = ?');
        $del->execute([$createdJobId]);
    }
} finally {
    if (is_resource($proc)) {
        $status = proc_get_status($proc);
        if (!empty($status['running'])) {
            @proc_terminate($proc);
            usleep(150 * 1000);
            $status2 = proc_get_status($proc);
            if (!empty($status2['running'])) {
                @proc_terminate($proc, 9);
            }
        }
        foreach ($pipes as $p) {
            if (is_resource($p)) {
                @fclose($p);
            }
        }
        @proc_close($proc);
    }
    foreach ($prevEnv as $k => $v) {
        if ($v === null) {
            unset($_ENV[$k]);
            putenv($k . '=');
        } else {
            $_ENV[$k] = $v;
            putenv($k . '=' . $v);
        }
    }
    if ($createdJobId !== '') {
        foreach (glob($root . '/public/uploads/heirloom-videos/' . $createdJobId . '*') ?: [] as $f) {
            @unlink($f);
        }
    }
    foreach (glob($tmpSidecarDir . '/*') ?: [] as $f) {
        @unlink($f);
    }
    @rmdir($tmpSidecarDir);
}

echo "\nGPU Sidecar contract suite: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
