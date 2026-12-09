<?php

declare(strict_types=1);

/**
 * Detached & Daemon Living Motion Tier-2 Render Worker
 *
 * Moves CPU-bound FFmpeg optical-flow compilation (minterpolate) and parallel
 * Gemini neural keyframe generation out of PHP-FPM request pools, bounded by
 * a cross-process flock concurrency slot limiter.
 *
 * Usage:
 *   php scripts/living_motion_worker.php --job=lm_abc123
 *   php scripts/living_motion_worker.php --once
 *   php scripts/living_motion_worker.php --daemon [--sleep=1] [--max-jobs=100] [--max-concurrent=2]
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

$baseDir = dirname(__DIR__);
require_once $baseDir . '/app/config/_env.php';

$args = $_SERVER['argv'] ?? [];
$targetJob = '';
$targetRestoreJob = '';
$once = in_array('--once', $args, true);
$daemon = in_array('--daemon', $args, true);
$sleepSec = 1;
$maxJobs = 100;
$maxConcurrentEnv = (int)($_ENV['LIVING_MOTION_MAX_CONCURRENT_RENDERS'] ?? getenv('LIVING_MOTION_MAX_CONCURRENT_RENDERS') ?: 2);
$maxConcurrent = max(1, min(8, $maxConcurrentEnv > 0 ? $maxConcurrentEnv : 2));

foreach ($args as $arg) {
    if (!is_string($arg)) {
        continue;
    }
    if (str_starts_with($arg, '--job=')) {
        $targetJob = trim(substr($arg, strlen('--job=')));
    } elseif (str_starts_with($arg, '--restore-job=')) {
        $targetRestoreJob = trim(substr($arg, strlen('--restore-job=')));
    } elseif (str_starts_with($arg, '--sleep=')) {
        $sleepSec = max(1, min(30, (int)substr($arg, strlen('--sleep='))));
    } elseif (str_starts_with($arg, '--max-jobs=')) {
        $maxJobs = max(1, min(5000, (int)substr($arg, strlen('--max-jobs='))));
    } elseif (str_starts_with($arg, '--max-concurrent=')) {
        $maxConcurrent = max(1, min(8, (int)substr($arg, strlen('--max-concurrent='))));
    }
}

if (!$daemon && !$once && $targetJob === '' && $targetRestoreJob === '') {
    $once = true;
}

/**
 * Acquire one of N cross-process render slots via flock so concurrent users
 * cannot exhaust CPU or memory with overlapping FFmpeg minterpolate processes.
 *
 * @return resource|null
 */
function acquireRenderSlot(int $maxConcurrent)
{
    for ($slot = 0; $slot < $maxConcurrent; $slot++) {
        $lockPath = sys_get_temp_dir() . '/familyplatform-lm-render-slot-' . $slot . '.lock';
        $handle = @fopen($lockPath, 'c');
        if ($handle !== false && flock($handle, LOCK_EX | LOCK_NB)) {
            return $handle;
        }
        if (is_resource($handle)) {
            fclose($handle);
        }
    }

    // All slots busy: block on one deterministic slot until an active render finishes
    $chosenSlot = abs((int)getmypid()) % $maxConcurrent;
    $lockPath = sys_get_temp_dir() . '/familyplatform-lm-render-slot-' . $chosenSlot . '.lock';
    $handle = @fopen($lockPath, 'c');
    if ($handle !== false && flock($handle, LOCK_EX)) {
        return $handle;
    }
    if (is_resource($handle)) {
        fclose($handle);
    }
    return null;
}

/**
 * @param resource|null $handle
 */
function releaseRenderSlot($handle): void
{
    if (is_resource($handle)) {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

$shouldStop = false;
if (function_exists('pcntl_async_signals') && function_exists('pcntl_signal')) {
    pcntl_async_signals(true);
    pcntl_signal(SIGTERM, static function () use (&$shouldStop): void {
        $shouldStop = true;
    });
    pcntl_signal(SIGINT, static function () use (&$shouldStop): void {
        $shouldStop = true;
    });
}

$pdo = \Src\Db::connect2();
$service = new \App\services\LivingMotionVideoService();
$workerId = 'cli_' . (int)getmypid();

if ($targetJob !== '') {
    $slotHandle = acquireRenderSlot($maxConcurrent);
    try {
        $ok = $service->processQueuedJob($pdo, $targetJob, $workerId);
        echo json_encode(['status' => $ok ? 'completed' : 'skipped_or_failed', 'job_id' => $targetJob]) . PHP_EOL;
        exit(0);
    } finally {
        releaseRenderSlot($slotHandle);
    }
}

if ($targetRestoreJob !== '') {
    $slotHandle = acquireRenderSlot($maxConcurrent);
    try {
        $restoreSvc = new \App\services\HeritagePhotoRestoreService();
        $ok = $restoreSvc->processQueuedRestoreJob($pdo, $targetRestoreJob);
        echo json_encode(['status' => $ok ? 'completed' : 'skipped_or_failed', 'job_id' => $targetRestoreJob]) . PHP_EOL;
        exit(0);
    } finally {
        releaseRenderSlot($slotHandle);
    }
}

if ($once) {
    $slotHandle = acquireRenderSlot($maxConcurrent);
    try {
        $processedId = $service->claimAndProcessNextJob($pdo, $workerId);
        echo json_encode(['status' => $processedId !== null ? 'completed' : 'idle', 'job_id' => $processedId]) . PHP_EOL;
        exit(0);
    } finally {
        releaseRenderSlot($slotHandle);
    }
}

// Persistent --daemon mode (Supervisor / systemd)
$processedCount = 0;
while (!$shouldStop && $processedCount < $maxJobs) {
    $slotHandle = acquireRenderSlot($maxConcurrent);
    $processedId = null;
    try {
        $processedId = $service->claimAndProcessNextJob($pdo, $workerId);
    } catch (\Throwable $e) {
        error_log('[living_motion_worker] ' . $e->getMessage());
    } finally {
        releaseRenderSlot($slotHandle);
    }

    if ($processedId !== null) {
        $processedCount++;
        continue;
    }

    sleep($sleepSec);
}

echo json_encode(['status' => 'stopped', 'processed_jobs' => $processedCount]) . PHP_EOL;
exit(0);
