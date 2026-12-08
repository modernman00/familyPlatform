<?php

declare(strict_types=1);

/**
 * Daily Living Motion Media Cleanup - Cron Script
 *
 * Prunes expired unreferenced files (> TTL days), orphaned FFmpeg scratch files (> 1h),
 * and redundant local video duplicates already offloaded to Cloudflare R2 (> 1h) inside
 * public/uploads/heirloom-videos/, while protecting saved heirlooms and active Feed posts.
 *
 * Usage:
 *   php cron/prune_heirloom_videos_cron.php [--dry-run] [--ttl-days=14] [--hours=24]
 *
 * Suggested crontab:
 *   0 3 * * * php /path/to/familyPlatform/cron/prune_heirloom_videos_cron.php
 *   (Optional hourly 24h mode: add --hours=24)
 */

require_once __DIR__ . '/../app/config/_env.php';

if (PHP_SAPI !== 'cli') {
    $cronSecret = (string)($_ENV['CRON_SECRET'] ?? getenv('CRON_SECRET') ?: '');
    $providedSecret = (string)($_GET['secret'] ?? $_SERVER['HTTP_X_CRON_SECRET'] ?? '');
    if ($cronSecret === '' || !hash_equals($cronSecret, $providedSecret)) {
        http_response_code(403);
        echo "Forbidden: CLI or valid cron secret required.\n";
        exit(1);
    }
}

$args = $_SERVER['argv'] ?? [];
$dryRun = in_array('--dry-run', $args, true);
$ttlDays = \App\services\HeirloomMediaCleanupService::DEFAULT_TTL_DAYS;
$ttlHours = null;
foreach ($args as $arg) {
    if (!is_string($arg)) {
        continue;
    }
    if (str_starts_with($arg, '--ttl-days=')) {
        $ttlDays = (int)substr($arg, strlen('--ttl-days='));
    } elseif (str_starts_with($arg, '--hours=')) {
        $ttlHours = (int)substr($arg, strlen('--hours='));
    }
}

$lockPath = sys_get_temp_dir() . '/familyplatform-heirloom-prune-cron.lock';
$lockHandle = fopen($lockPath, 'c');
if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    if (is_resource($lockHandle)) {
        fclose($lockHandle);
    }
    fwrite(STDERR, "[HeirloomPruneCron] Another instance is already running.\n");
    exit(1);
}

try {
    $service = new \App\services\HeirloomMediaCleanupService(\Src\Db::connect2());
    $stats = $service->prune($ttlDays, $dryRun, null, $ttlHours);
    echo json_encode(['heirloom_prune' => $stats], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(0);
} catch (\Throwable $e) {
    fwrite(STDERR, '[HeirloomPruneCron] Error: ' . $e->getMessage() . PHP_EOL);
    exit(1);
} finally {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
}
