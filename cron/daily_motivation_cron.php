<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

if (file_exists(__DIR__ . '/../.env')) {
    \Dotenv\Dotenv::createImmutable(__DIR__ . '/..')->safeLoad();
}

$args = $_SERVER['argv'] ?? [];
$dryRun = in_array('--dry-run', $args, true);
$includeInviteNudge = in_array('--invite-nudge', $args, true);

$lockPath = sys_get_temp_dir() . '/familyplatform-daily-motivation-cron.lock';
$lockHandle = fopen($lockPath, 'c');
if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    if (is_resource($lockHandle)) {
        fclose($lockHandle);
    }
    fwrite(STDERR, "[DailyMotivationCron] Another instance is already running.\n");
    exit(1);
}

try {
    $service = new \App\services\DailyMotivationService(\Src\Db::connect2());
    $motivationStats = $service->dispatchDailyMotivations($dryRun);
    $output = ['daily_motivations' => $motivationStats];

    if ($includeInviteNudge) {
        $output['family_invite_nudge'] = $service->dispatchFamilyInviteReminder($dryRun);
    }

    echo json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(0);
} catch (\Throwable $e) {
    fwrite(STDERR, '[DailyMotivationCron] Error: ' . $e->getMessage() . PHP_EOL);
    exit(1);
} finally {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
}
