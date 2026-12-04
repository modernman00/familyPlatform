<?php

declare(strict_types=1);

/**
 * Daily Family Arcade Challenge Nudge - Cron Script
 *
 * Rotates a daily Family Arcade game challenge across active members who have
 * not yet played today, dispatching OS Web Push + in-app notifications.
 *
 * Execution:
 * php /path/to/familyPlatform/cron/daily_arcade_cron.php [--dry-run]
 */

if (PHP_SAPI !== 'cli') {
    $cronSecret = (string)($_ENV['CRON_SECRET'] ?? getenv('CRON_SECRET') ?: '');
    $providedSecret = (string)($_GET['secret'] ?? $_SERVER['HTTP_X_CRON_SECRET'] ?? '');
    if ($cronSecret === '' || !hash_equals($cronSecret, $providedSecret)) {
        http_response_code(403);
        echo "Forbidden: CLI or valid cron secret required.\n";
        exit(1);
    }
}

require_once __DIR__ . '/../vendor/autoload.php';

if (file_exists(__DIR__ . '/../.env')) {
    \Dotenv\Dotenv::createImmutable(__DIR__ . '/..')->safeLoad();
}

$args = $_SERVER['argv'] ?? [];
$dryRun = in_array('--dry-run', $args, true);

$lockPath = sys_get_temp_dir() . '/familyplatform-daily-arcade-cron.lock';
$lockHandle = fopen($lockPath, 'c');
if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    if (is_resource($lockHandle)) {
        fclose($lockHandle);
    }
    fwrite(STDERR, "[DailyArcadeCron] Another instance is already running.\n");
    exit(1);
}

try {
    $service = new \App\services\DailyArcadeChallengeService(\Src\Db::connect2());
    $stats = $service->dispatchDailyArcadeChallenges($dryRun);
    echo json_encode(['daily_arcade' => $stats], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(0);
} catch (\Throwable $e) {
    fwrite(STDERR, '[DailyArcadeCron] Error: ' . $e->getMessage() . PHP_EOL);
    exit(1);
} finally {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
}
