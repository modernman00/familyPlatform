<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use App\services\HeirloomMediaCleanupService;

$passed = 0;
$failed = 0;

$assert = static function (bool $condition, string $label) use (&$passed, &$failed): void {
    if ($condition) {
        echo "[PASS] {$label}\n";
        $passed++;
    } else {
        echo "[FAIL] {$label}\n";
        $failed++;
    }
};

$tmpDir = sys_get_temp_dir() . '/lm_cleanup_test_' . bin2hex(random_bytes(6));
if (!mkdir($tmpDir, 0755, true) && !is_dir($tmpDir)) {
    fwrite(STDERR, "Failed to create temp directory: {$tmpDir}\n");
    exit(1);
}

try {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $pdo->exec(
        'CREATE TABLE family_living_heirlooms (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id TEXT NOT NULL,
            fam_code TEXT NOT NULL,
            ancestor_name TEXT NOT NULL,
            image_url TEXT NOT NULL,
            video_url TEXT NULL
        )'
    );
    $pdo->exec(
        'CREATE TABLE family_living_motion_jobs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            job_id TEXT NOT NULL,
            user_id TEXT NOT NULL,
            fam_code TEXT NOT NULL,
            status TEXT NOT NULL,
            video_url TEXT NULL
        )'
    );
    $pdo->exec(
        'CREATE TABLE member_living_avatars (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id TEXT NOT NULL,
            video_url TEXT NULL,
            poster_url TEXT NULL
        )'
    );
    $pdo->exec(
        'CREATE TABLE post (
            post_no INTEGER PRIMARY KEY AUTOINCREMENT,
            postMessage TEXT NULL,
            date_deleted TEXT NULL
        )'
    );

    $now = 1_796_600_000;
    $olderThan14d = $now - (15 * 86400);
    $olderThan2h = $now - 7200;
    $recent2d = $now - (2 * 86400);

    $makeFile = static function (string $name, int $mtime, int $bytes = 512) use ($tmpDir): string {
        $path = $tmpDir . '/' . $name;
        file_put_contents($path, str_repeat('X', $bytes));
        touch($path, $mtime);
        return $path;
    };

    // 1. Unreferenced expired files (> 14 days) -> MUST be deleted
    $makeFile('lm_aaaa1111.mp4', $olderThan14d, 1024);
    $makeFile('lm_aaaa1111_f0.jpg', $olderThan14d, 512);
    $makeFile('lm_aaaa1111_tts.wav', $olderThan14d, 256);

    // 2. Saved family_living_heirlooms files (> 14 days) -> MUST be protected
    $makeFile('lm_bbbb2222.mp4', $olderThan14d, 1024);
    $makeFile('lm_bbbb2222_f0.jpg', $olderThan14d, 512);
    $insH = $pdo->prepare('INSERT INTO family_living_heirlooms (user_id, fam_code, ancestor_name, image_url, video_url) VALUES (?, ?, ?, ?, ?)');
    $insH->execute([
        'u1',
        'FAM1',
        'Baba',
        '/public/uploads/heirloom-videos/lm_bbbb2222_f0.jpg',
        '/public/uploads/heirloom-videos/lm_bbbb2222.mp4',
    ]);

    // 3. Active Feed post reference (> 14 days) -> MUST be protected (even if deleted_post is deleted)
    $makeFile('lm_cccc3333.mp4', $olderThan14d, 1024);
    $makeFile('lm_cccc4444.mp4', $olderThan14d, 1024);
    $insP = $pdo->prepare('INSERT INTO post (postMessage, date_deleted) VALUES (?, ?)');
    $insP->execute(['Remembering Grandma https://olaogun.test/public/uploads/heirloom-videos/lm_cccc3333.mp4', null]);
    $insP->execute(['Deleted post /public/uploads/heirloom-videos/lm_cccc4444.mp4', '2026-12-01 00:00:00']);

    // 4. Recent unreferenced files (< 14 days) -> MUST stay
    $makeFile('lm_dddd5555.mp4', $recent2d, 1024);
    $makeFile('lm_dddd5555_f1.jpg', $recent2d, 512);

    // 5. R2-offloaded job (> 1h grace) -> local MP4 pruned while recent keyframe stays
    $makeFile('lm_eeee6666.mp4', $olderThan2h, 2048);
    $makeFile('lm_eeee6666_f0.jpg', $olderThan2h, 512);
    $insJ = $pdo->prepare('INSERT INTO family_living_motion_jobs (job_id, user_id, fam_code, status, video_url) VALUES (?, ?, ?, ?, ?)');
    $insJ->execute(['lm_eeee6666', 'u1', 'FAM1', 'completed', 'https://cdn.example.com/heirloom-videos/lm_eeee6666.mp4']);

    // 6. Orphaned scratch files (> 1h old, < 14d old) -> MUST be pruned even within TTL
    $makeFile('lm_ffff7777_seq_001.jpg', $olderThan2h, 256);
    $makeFile('lm_ffff7777_bgm.wav', $olderThan2h, 256);
    $makeFile('lm_ffff7777_cap.png', $olderThan2h, 256);
    $makeFile('lm_ffff7777_voice_raw.webm', $olderThan2h, 256);
    $makeFile('lm_ffff7777_voice_norm.wav', $olderThan2h, 256);
    $makeFile('lm_ffff7777_reel_voice_norm.wav', $olderThan2h, 256);
    $makeFile('lm_ffff7777_reel_bgm.wav', $olderThan2h, 256);
    $makeFile('lm_ffff7777_reel_cap.png', $olderThan2h, 256);
    $makeFile('lm_ffff7777_vis_open.jpg', $olderThan2h, 256);
    $makeFile('lm_ffff7777_visemes.ffconcat', $olderThan2h, 256);
    $makeFile('lm_ffff7777_orig.jpg', $olderThan2h, 256);

    // 7. Living Profile Picture (member_living_avatars) -> MUST be protected even > 14d
    $makeFile('lm_1111aaaa.mp4', $olderThan14d, 1024);
    $makeFile('lm_1111aaaa_poster.jpg', $olderThan14d, 512);
    $pdo->prepare('INSERT INTO member_living_avatars (user_id, video_url, poster_url) VALUES (?, ?, ?)')
        ->execute([
            'u2',
            '/public/uploads/heirloom-videos/lm_1111aaaa.mp4',
            '/public/uploads/heirloom-videos/lm_1111aaaa_poster.jpg',
        ]);

    // 8. Active status=processing job -> MUST protect both output and in-flight scratch files
    $makeFile('lm_9999bbbb.mp4', $olderThan14d, 1024);
    $makeFile('lm_9999bbbb_seq_001.jpg', $olderThan2h, 256);
    $insJ->execute(['lm_9999bbbb', 'u1', 'FAM1', 'processing', null]);

    // 9. Unrelated files -> MUST be ignored
    $makeFile('.htaccess', $olderThan14d, 64);
    $makeFile('keep_me.jpg', $olderThan14d, 64);

    $service = new HeirloomMediaCleanupService($pdo, $tmpDir);

    // Dry run check: deletes zero files and reports expected candidates (11 scratch + 1 r2 + 4 expired = 16)
    $dryStats = $service->prune(14, true, $now);
    $assert($dryStats['status'] === 'ok', 'Dry run completes cleanly');
    $assert($dryStats['dry_run'] === true, 'Dry run flag preserved');
    $assert($dryStats['deleted'] === 0, 'Dry run deletes 0 files');
    $assert($dryStats['would_delete'] === 16, 'Dry run identifies all 16 eligible files (got ' . $dryStats['would_delete'] . ')');
    $assert(is_file($tmpDir . '/lm_aaaa1111.mp4'), 'Dry run leaves files untouched on disk');

    // Live prune execution
    $liveStats = $service->prune(14, false, $now);
    $assert($liveStats['deleted'] === 16, 'Live run deletes 16 eligible files (got ' . $liveStats['deleted'] . ')');
    $assert($liveStats['scratch_pruned'] === 11, 'Live run prunes 11 orphaned scratch files');
    $assert($liveStats['r2_local_pruned'] === 1, 'Live run prunes 1 R2-offloaded local MP4 copy');
    $assert($liveStats['expired_pruned'] === 4, 'Live run prunes 4 expired unreferenced assets (3 lm_aaaa1111 + 1 deleted-post lm_cccc4444)');
    $assert($liveStats['ignored'] === 2, 'Live run ignores 2 unrelated files (.htaccess, keep_me.jpg)');
    $assert($liveStats['errors'] === 0, 'Live run completes with 0 errors');

    $assert(!is_file($tmpDir . '/lm_aaaa1111.mp4') && !is_file($tmpDir . '/lm_aaaa1111_f0.jpg') && !is_file($tmpDir . '/lm_aaaa1111_tts.wav'), 'Unreferenced expired assets deleted');
    $assert(is_file($tmpDir . '/lm_bbbb2222.mp4') && is_file($tmpDir . '/lm_bbbb2222_f0.jpg'), 'Saved heirloom video & image protected');
    $assert(is_file($tmpDir . '/lm_1111aaaa.mp4') && is_file($tmpDir . '/lm_1111aaaa_poster.jpg'), 'Saved member_living_avatars video & poster protected');
    $assert(is_file($tmpDir . '/lm_9999bbbb.mp4') && is_file($tmpDir . '/lm_9999bbbb_seq_001.jpg'), 'Active processing job output & scratch protected');
    $assert(is_file($tmpDir . '/lm_cccc3333.mp4'), 'Active Feed post video protected');
    $assert(!is_file($tmpDir . '/lm_cccc4444.mp4'), 'Deleted Feed post expired video pruned');
    $assert(is_file($tmpDir . '/lm_dddd5555.mp4') && is_file($tmpDir . '/lm_dddd5555_f1.jpg'), 'Recent (< 14d) assets preserved');
    $assert(!is_file($tmpDir . '/lm_eeee6666.mp4') && is_file($tmpDir . '/lm_eeee6666_f0.jpg'), 'R2 local MP4 duplicate pruned while recent keyframe preserved');
    $assert(
        !is_file($tmpDir . '/lm_ffff7777_seq_001.jpg')
            && !is_file($tmpDir . '/lm_ffff7777_bgm.wav')
            && !is_file($tmpDir . '/lm_ffff7777_cap.png')
            && !is_file($tmpDir . '/lm_ffff7777_voice_raw.webm')
            && !is_file($tmpDir . '/lm_ffff7777_voice_norm.wav')
            && !is_file($tmpDir . '/lm_ffff7777_reel_voice_norm.wav')
            && !is_file($tmpDir . '/lm_ffff7777_reel_bgm.wav')
            && !is_file($tmpDir . '/lm_ffff7777_reel_cap.png')
            && !is_file($tmpDir . '/lm_ffff7777_vis_open.jpg')
            && !is_file($tmpDir . '/lm_ffff7777_visemes.ffconcat')
            && !is_file($tmpDir . '/lm_ffff7777_orig.jpg'),
        'All 11 orphaned Living Motion & Memory Reel scratch files pruned'
    );
    $assert(is_file($tmpDir . '/.htaccess') && is_file($tmpDir . '/keep_me.jpg'), 'Unrelated files left intact');

    // 10. Optional --hours=24 TTL mode
    $makeFile('lm_8888cccc.mp4', $now - (26 * 3600), 512);
    $makeFile('lm_8888dddd.mp4', $now - (6 * 3600), 512);
    $hourlyStats = $service->prune(HeirloomMediaCleanupService::DEFAULT_TTL_DAYS, false, $now, 24);
    $assert(
        $hourlyStats['ttl_hours'] === 24
            && !is_file($tmpDir . '/lm_8888cccc.mp4')
            && is_file($tmpDir . '/lm_8888dddd.mp4'),
        'Hourly TTL (--hours=24) prunes >24h unpinned preview while preserving <24h preview'
    );
} finally {
    if (is_dir($tmpDir)) {
        $items = scandir($tmpDir) ?: [];
        foreach ($items as $item) {
            if ($item !== '.' && $item !== '..') {
                @unlink($tmpDir . '/' . $item);
            }
        }
        @rmdir($tmpDir);
    }
}

echo "\nHeirloom cleanup cron tests: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
