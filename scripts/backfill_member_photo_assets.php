<?php
declare(strict_types=1);

/**
 * Idempotent Backfill Script: member_photo_assets
 *
 * Copies existing non-placeholder family_nodes.avatar_url values into
 * member_photo_assets.original_asset_url with ai_consent_status = 'none'.
 *
 * Usage:
 *   php scripts/backfill_member_photo_assets.php --dry-run
 *   php scripts/backfill_member_photo_assets.php --apply
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden: CLI execution only.\n");
}

require_once __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;
use Src\Db;

Dotenv::createImmutable(dirname(__DIR__))->safeLoad();

$args = array_slice($argv ?? [], 1);
$apply = in_array('--apply', $args, true) && !in_array('--dry-run', $args, true);

$pdo = Db::connect2();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$selectStmt = $pdo->prepare(
    "SELECT id, family_code, avatar_url
     FROM family_nodes
     WHERE COALESCE(is_erased, 0) = 0
       AND COALESCE(is_placeholder, 0) = 0
       AND avatar_url IS NOT NULL
       AND TRIM(avatar_url) <> ''
       AND avatar_url NOT LIKE '%avatarM.png%'
       AND avatar_url NOT LIKE '%avatarF.png%'
     ORDER BY id ASC"
);
$selectStmt->execute();
$rows = $selectStmt->fetchAll(PDO::FETCH_ASSOC);

$insertStmt = $pdo->prepare(
    "INSERT IGNORE INTO member_photo_assets
        (family_code, member_id, original_asset_url, display_asset_url, ai_consent_status)
     VALUES (?, ?, ?, ?, 'none')"
);

$scanned = 0;
$inserted = 0;

foreach ($rows as $row) {
    $scanned++;
    $familyCode = trim((string) ($row['family_code'] ?? ''));
    $memberId = trim((string) ($row['id'] ?? ''));
    $avatarUrl = trim((string) ($row['avatar_url'] ?? ''));

    if ($familyCode === '' || $memberId === '' || $avatarUrl === '') {
        continue;
    }

    if ($apply) {
        $insertStmt->execute([$familyCode, $memberId, $avatarUrl, $avatarUrl]);
        $inserted += $insertStmt->rowCount();
    }
}

$mode = $apply ? 'APPLIED' : 'DRY-RUN';
echo sprintf(
    "[%s] Scanned %d eligible family_nodes photo(s); %s %d row(s) into member_photo_assets.\n",
    $mode,
    $scanned,
    $apply ? 'inserted' : 'would evaluate',
    $apply ? $inserted : $scanned
);
