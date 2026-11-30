<?php

declare(strict_types=1);

/**
 * Detached CLI worker for FamilyPlatform FFmpeg MP4 master compilation.
 * Usage: php scripts/compile_family_video_job.php <job_json_path>
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$jobPath = $argv[1] ?? '';
if ($jobPath === '' || !is_file($jobPath)) {
    exit(1);
}

$raw = (string) file_get_contents($jobPath);
$job = json_decode($raw, true);
if (!is_array($job)) {
    @unlink($jobPath);
    exit(1);
}

require dirname(__DIR__) . '/vendor/autoload.php';
if (class_exists(\Dotenv\Dotenv::class)) {
    \Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();
}

$clips = is_array($job['clips'] ?? null) ? $job['clips'] : [];
$outputPath = (string) ($job['output_path'] ?? '');
$options = is_array($job['options'] ?? null) ? $job['options'] : [];
$statusPath = (string) ($job['status_path'] ?? '');

try {
    $stats = \Src\Media\SovereignVideoJobHandler::compileTimelineMaster($clips, $outputPath, $options);
    if ($statusPath !== '') {
        file_put_contents($statusPath, json_encode([
            'render_status'   => 'completed',
            'render_progress' => 100,
            'download_url'    => (string) ($job['download_url'] ?? ''),
            'stats'           => $stats,
            'message'         => 'Master MP4 compiled successfully!',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
} catch (\Throwable $e) {
    error_log('[compile_family_video_job] Failed: ' . $e->getMessage());
    if ($statusPath !== '') {
        file_put_contents($statusPath, json_encode([
            'render_status'   => 'failed',
            'render_progress' => 0,
            'message'         => $e->getMessage(),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
    @unlink($jobPath);
    exit(1);
}

@unlink($jobPath);
