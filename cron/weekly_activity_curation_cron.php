<?php

declare(strict_types=1);

/**
 * Weekly Activity Reel Curation - Cron Script
 *
 * Runs automatically every Sunday morning (03:00 UTC) to curate
 * the week's photos, milestones, and high-sentiment moments across
 * active family circles and prepare the 30-60 second draft video reels
 * pinned to each user's feed for 1-tap approval.
 *
 * Execution:
 * php /path/to/familyPlatform/cron/weekly_activity_curation_cron.php [--dry-run]
 */

// If invoked over HTTP, restrict with CRON_SECRET token
if (PHP_SAPI !== 'cli') {
    $cronSecret = (string)($_ENV['CRON_SECRET'] ?? getenv('CRON_SECRET') ?: '');
    $providedSecret = (string)($_GET['secret'] ?? $_SERVER['HTTP_X_CRON_SECRET'] ?? '');
    if (empty($cronSecret) || !hash_equals($cronSecret, $providedSecret)) {
        http_response_code(403);
        echo "Forbidden: CLI or valid cron secret required.\n";
        exit;
    }
}

require __DIR__ . '/../app/config/init.php';

use App\services\WeeklyActivityVideoCuratorService;
use Src\Db;

$dryRun = in_array('--dry-run', $argv ?? [], true) || (isset($_GET['dry_run']) && $_GET['dry_run'] === '1');

echo "Starting Weekly Activity Reel Curation Engine (" . date('Y-m-d H:i:s') . ") [DryRun: " . ($dryRun ? 'YES' : 'NO') . "]...\n";

try {
    $db = Db::connect2();

    $curatedCount = 0;
    $skippedCount = 0;
    $processedCount = 0;
    $seenFamilies = [];
    $batchSize = 200;
    $offset = 0;

    $memberStmt = $db->prepare(
        'SELECT DISTINCT a.id AS user_id, p.famCode, p.firstName, p.lastName, pp.img AS profile_pix
         FROM account a
         INNER JOIN personal p ON a.id = p.id
         LEFT JOIN profilePics pp ON a.id = pp.id
         WHERE p.famCode IS NOT NULL 
           AND p.famCode != ""
           AND a.deleted_at IS NULL
           AND p.deleted_at IS NULL
           AND a.status IN ("approved", "active", "verified")
           AND a.id NOT IN ("FAMILY_PLATFORM_OFFICIAL", "FAMILY_HISTORIAN")
           AND p.famCode NOT LIKE "E2E%"
           AND p.famCode NOT LIKE "DAST_%"
           AND p.famCode NOT LIKE "TEST%"
           AND p.famCode NOT LIKE "PHPUNIT%"
           AND p.famCode NOT LIKE "CORR_TEST%"
         ORDER BY a.id ASC
         LIMIT ? OFFSET ?'
    );

    do {
        $memberStmt->bindValue(1, $batchSize, PDO::PARAM_INT);
        $memberStmt->bindValue(2, $offset, PDO::PARAM_INT);
        $memberStmt->execute();
        /** @var array<int, array<string, mixed>> $members */
        $members = $memberStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $offset += $batchSize;
        $processedCount += count($members);

        foreach ($members as $member) {
            $userId = (string)($member['user_id'] ?? '');
            $famCode = (string)($member['famCode'] ?? '');

            if ($userId === '' || $famCode === '') {
                continue;
            }

            // Deduplicate by family circle so each family gets one weekly fun-facts post
            $normFam = strtoupper(ltrim(trim($famCode), '#'));
            if (isset($seenFamilies[$normFam])) {
                $skippedCount++;
                continue;
            }
            $seenFamilies[$normFam] = true;

            $fullName = trim((string)($member['firstName'] ?? '') . ' ' . (string)($member['lastName'] ?? ''));
            $profilePix = !empty($member['profile_pix']) ? (string)$member['profile_pix'] : null;

            if (!$dryRun) {
                $published = WeeklyActivityVideoCuratorService::ensureAutoPublishedWeeklyReel(
                    $userId,
                    $famCode,
                    $fullName,
                    $profilePix
                );
                if ($published !== null) {
                    $curatedCount++;
                } else {
                    $skippedCount++;
                }
            } else {
                $curatedCount++;
            }
        }
    } while (count($members) === $batchSize);

    echo "Completed.\n";
    echo "Members Processed: " . $processedCount . "\n";
    echo "Draft Reels Curated: {$curatedCount}\n";
    echo "Existing Drafts Skipped: {$skippedCount}\n";

} catch (\Throwable $th) {
    echo "Error executing weekly activity curation cron: " . $th->getMessage() . "\n";
    error_log("[weekly_activity_curation_cron.php] " . $th->getMessage());
}
