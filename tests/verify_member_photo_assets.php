<?php
declare(strict_types=1);

/**
 * Verification Suite: MemberPhotoAssetDto & MemberPhotoAssetRepository
 * Checks:
 *  1. Strict family_code scoping (negative IDOR check across two families)
 *  2. originalAssetUrl is NEVER exposed in toTreePayload()
 *  3. aiConsentStatus defaults cleanly and validates enum values
 *  4. Cleanup in finally block
 */

require_once __DIR__ . '/../vendor/autoload.php';

use App\dto\MemberPhotoAssetDto;
use App\repository\MemberPhotoAssetRepository;
use Dotenv\Dotenv;
use Src\Db;

Dotenv::createImmutable(dirname(__DIR__))->safeLoad();

$pdo = Db::connect2();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$famA = 'TEST_FAMA_' . bin2hex(random_bytes(4));
$famB = 'TEST_FAMB_' . bin2hex(random_bytes(4));
$memberA = 'mem_' . bin2hex(random_bytes(4));
$memberB = 'mem_' . bin2hex(random_bytes(4));
$secretUrlA = '/uploads/private/secret_original_' . bin2hex(random_bytes(4)) . '.jpg';
$secretUrlB = '/uploads/private/other_family_' . bin2hex(random_bytes(4)) . '.jpg';

try {
    $insert = $pdo->prepare(
        "INSERT INTO member_photo_assets
            (family_code, member_id, original_asset_url, display_asset_url, ai_consent_status)
         VALUES (?, ?, ?, ?, ?)"
    );
    $insert->execute([$famA, $memberA, $secretUrlA, $secretUrlA, 'granted']);
    $insert->execute([$famB, $memberB, $secretUrlB, $secretUrlB, 'none']);

    $repo = new MemberPhotoAssetRepository($pdo);

    // 1. Batched read scoped to famA must return memberA and NEVER memberB
    $resA = $repo->findByFamilyAndMemberIds($famA, [$memberA, $memberB]);
    if (!isset($resA[$memberA]) || isset($resA[$memberB])) {
        fwrite(STDERR, "FAIL: Family scoping/IDOR check failed.\n");
        exit(1);
    }

    $dtoA = $resA[$memberA];

    // 2. Tree payload must NEVER expose originalAssetUrl
    /** @var array<string, mixed> $treePayload */
    $treePayload = $dtoA->toTreePayload();
    if (array_key_exists('originalAssetUrl', $treePayload) || array_key_exists('original_asset_url', $treePayload)) {
        fwrite(STDERR, "FAIL: originalAssetUrl leaked into toTreePayload().\n");
        exit(1);
    }
    if ($treePayload['aiConsentStatus'] !== 'granted' || $treePayload['hasOriginal'] !== true) {
        fwrite(STDERR, "FAIL: Unexpected toTreePayload() values.\n");
        exit(1);
    }

    // 3. Cross-family negative query returns empty
    $cross = $repo->findByFamilyAndMemberIds($famA, [$memberB]);
    if (!empty($cross)) {
        fwrite(STDERR, "FAIL: Cross-family lookup returned rows.\n");
        exit(1);
    }

    // 4. Default enum fallback check
    $fallbackDto = MemberPhotoAssetDto::fromRow([
        'family_code' => $famA,
        'member_id' => 'mem_x',
        'original_asset_url' => '',
        'ai_consent_status' => 'invalid_status',
        'expression_preset' => 'bad_preset',
    ]);
    if ($fallbackDto->aiConsentStatus !== 'none' || $fallbackDto->expressionPreset !== 'original') {
        fwrite(STDERR, "FAIL: Enum sanitation failed.\n");
        exit(1);
    }

    echo "PASS: MemberPhotoAssetDto + MemberPhotoAssetRepository (family scoping, zero originalAssetUrl leakage, enum sanitation)\n";
} finally {
    $del = $pdo->prepare('DELETE FROM member_photo_assets WHERE family_code IN (?, ?)');
    $del->execute([$famA, $famB]);
}
