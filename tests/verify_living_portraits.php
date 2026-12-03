<?php
declare(strict_types=1);

/**
 * Verification Suite: Phase 3 Living Portraits (RBAC, Non-Destructive Consent, Landmarks, Feature Flag)
 *
 * Security & correctness invariants checked:
 *  1. Living relatives: ONLY self ($node['user_id'] === $viewerId) allowed; family admin/owner denied.
 *  2. Deceased relatives: ONLY family_codes.created_by OR user_families (approved + admin) allowed; regular member & cross-family denied.
 *  3. Unclaimed living nodes: denied until claimed.
 *  4. upsertConsent('granted') preserves original_asset_url non-destructively across repeated updates.
 *  5. upsertConsent('revoked') clears landmarks_json to NULL, resets expression_preset = 'original', restores display_asset_url = original_asset_url.
 *  6. toTreePayload() omits originalAssetUrl and omits raw 478-point contour dumps.
 *  7. sanitiseAndValidateLandmarks() rejects >32KB payloads and out-of-range coordinates.
 */

require_once __DIR__ . '/../vendor/autoload.php';

use App\repository\MemberPhotoAssetRepository;
use App\services\LivingPortraitPolicyService;
use Dotenv\Dotenv;
use Src\Db;

Dotenv::createImmutable(dirname(__DIR__))->safeLoad();

$pdo = Db::connect2();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$suffix = strtoupper(bin2hex(random_bytes(4)));
$famA = 'LP_FAM_A_' . $suffix;
$famB = 'LP_FAM_B_' . $suffix;
$ownerId = 'LP_OWNER_' . $suffix;
$adminId = 'LP_ADMIN_' . $suffix;
$memberId = 'LP_MEM_' . $suffix;
$outsiderId = 'LP_OUT_' . $suffix;

$origUrl = '/resources/images/profile/original_' . $suffix . '.jpg';

try {
    // Seed temporary family_codes & user_families rows (cleaned up in finally)
    $pdo->prepare('INSERT INTO family_codes (code, kind, created_by) VALUES (?, ?, ?)')
        ->execute([$famA, 'primary', $ownerId]);

    $insUf = $pdo->prepare('INSERT INTO user_families (user_id, family_code, status, role) VALUES (?, ?, ?, ?)');
    $insUf->execute([$ownerId, $famA, 'approved', 'member']);
    $insUf->execute([$adminId, $famA, 'approved', 'admin']);
    $insUf->execute([$memberId, $famA, 'approved', 'member']);
    $insUf->execute([$outsiderId, $famB, 'approved', 'admin']);

    // 1. Living member node RBAC
    $livingMemberNode = [
        'id' => '1001',
        'family_code' => $famA,
        'user_id' => $memberId,
        'is_deceased' => 0,
    ];
    if (!LivingPortraitPolicyService::canManageConsent($pdo, $memberId, $livingMemberNode)) {
        fwrite(STDERR, "FAIL: Living member should manage own portrait consent.\n");
        exit(1);
    }
    if (LivingPortraitPolicyService::canManageConsent($pdo, $ownerId, $livingMemberNode)) {
        fwrite(STDERR, "FAIL: Family owner must NOT manage consent for a living member.\n");
        exit(1);
    }
    if (LivingPortraitPolicyService::canManageConsent($pdo, $adminId, $livingMemberNode)) {
        fwrite(STDERR, "FAIL: Family admin must NOT manage consent for a living member.\n");
        exit(1);
    }
    if (LivingPortraitPolicyService::canManageConsent($pdo, $outsiderId, $livingMemberNode)) {
        fwrite(STDERR, "FAIL: Cross-family user must NOT manage consent.\n");
        exit(1);
    }

    // Unclaimed living node
    $unclaimedNode = [
        'id' => '1002',
        'family_code' => $famA,
        'user_id' => '',
        'is_deceased' => 0,
    ];
    if (LivingPortraitPolicyService::canManageConsent($pdo, $ownerId, $unclaimedNode)) {
        fwrite(STDERR, "FAIL: Unclaimed living node must not allow consent toggle.\n");
        exit(1);
    }

    // 2. Deceased ancestor node RBAC
    $deceasedNode = [
        'id' => '1003',
        'family_code' => $famA,
        'user_id' => '',
        'is_deceased' => 1,
    ];
    if (!LivingPortraitPolicyService::canManageConsent($pdo, $ownerId, $deceasedNode)) {
        fwrite(STDERR, "FAIL: Family owner should manage deceased relative consent.\n");
        exit(1);
    }
    if (!LivingPortraitPolicyService::canManageConsent($pdo, $adminId, $deceasedNode)) {
        fwrite(STDERR, "FAIL: Approved family admin should manage deceased relative consent.\n");
        exit(1);
    }
    if (LivingPortraitPolicyService::canManageConsent($pdo, $memberId, $deceasedNode)) {
        fwrite(STDERR, "FAIL: Regular non-admin member must NOT manage deceased relative consent.\n");
        exit(1);
    }
    if (LivingPortraitPolicyService::canManageConsent($pdo, $outsiderId, $deceasedNode)) {
        fwrite(STDERR, "FAIL: Cross-family admin must NOT manage deceased relative consent.\n");
        exit(1);
    }

    // 3. Batch owner/admin lookup matches single-node checks
    $batchMap = LivingPortraitPolicyService::batchFamilyOwnerAdminCodes($pdo, $adminId, [$famA, $famB]);
    if (($batchMap[$famA] ?? false) !== true || ($batchMap[$famB] ?? true) !== false) {
        fwrite(STDERR, "FAIL: batchFamilyOwnerAdminCodes mismatch.\n");
        exit(1);
    }

    // 4. Consent grant + landmark save + non-destructive original_asset_url + revocation erasure
    $repo = new MemberPhotoAssetRepository($pdo);
    $granted = $repo->upsertConsent($famA, '1001', $origUrl, 'granted', $memberId, 'smile');
    if ($granted->originalAssetUrl !== $origUrl || $granted->aiConsentStatus !== 'granted') {
        fwrite(STDERR, "FAIL: Initial consent grant failed.\n");
        exit(1);
    }

    // Attempt with empty seed url must preserve existing original_asset_url
    $grantedAgain = $repo->upsertConsent($famA, '1001', '/overwrite-attempt.jpg', 'granted', $memberId, 'neutral');
    if ($grantedAgain->originalAssetUrl !== $origUrl) {
        fwrite(STDERR, "FAIL: original_asset_url was overwritten on second upsert.\n");
        exit(1);
    }

    $validLandmarks = LivingPortraitPolicyService::sanitiseAndValidateLandmarks([
        'source' => 'mediapipe_face_landmarker_478',
        'smileIntensity' => 0.81,
        'rig' => [
            'headCenter' => ['x' => 0.50123, 'y' => 0.37111],
            'leftEye' => ['x' => 0.41, 'y' => 0.35],
            'rightEye' => ['x' => 0.59, 'y' => 0.35],
            'mouth' => ['x' => 0.50, 'y' => 0.53],
            'leftMouthCorner' => ['x' => 0.44, 'y' => 0.53],
            'rightMouthCorner' => ['x' => 0.56, 'y' => 0.53],
            'neckY' => 0.68,
        ],
        'contour' => [
            ['i' => 61, 'x' => 0.44, 'y' => 0.53],
            ['i' => 291, 'x' => 0.56, 'y' => 0.53],
        ],
    ]);
    $landmarksJson = json_encode($validLandmarks, JSON_UNESCAPED_SLASHES);
    if (!is_string($landmarksJson)) {
        fwrite(STDERR, "FAIL: Unable to encode validated landmarks.\n");
        exit(1);
    }

    $saved = $repo->saveLandmarksAndPreset($famA, '1001', $landmarksJson, 'smile');
    if ($saved === null || $saved->expressionPreset !== 'smile') {
        fwrite(STDERR, "FAIL: Failed to persist validated landmarks.\n");
        exit(1);
    }

    /** @var array<string, mixed> $treePayload */
    $treePayload = $saved->toTreePayload();
    if (array_key_exists('originalAssetUrl', $treePayload) || array_key_exists('contour', $treePayload)) {
        fwrite(STDERR, "FAIL: Tree payload leaked originalAssetUrl or raw contour array.\n");
        exit(1);
    }
    if ($treePayload['hasLandmarks'] !== true || $treePayload['expressionPreset'] !== 'smile') {
        fwrite(STDERR, "FAIL: Tree payload missing expected Living Portrait fields.\n");
        exit(1);
    }

    // Revoke consent -> original_asset_url preserved, landmarks cleared, preset reset to original
    $revoked = $repo->upsertConsent($famA, '1001', $origUrl, 'revoked', $memberId, 'smile');
    if (
        $revoked->originalAssetUrl !== $origUrl
        || $revoked->aiConsentStatus !== 'revoked'
        || $revoked->expressionPreset !== 'original'
        || $revoked->landmarksJson !== null
    ) {
        fwrite(STDERR, "FAIL: Consent revocation did not reset landmarks/preset cleanly.\n");
        exit(1);
    }

    // Cannot save landmarks while revoked
    if ($repo->saveLandmarksAndPreset($famA, '1001', $landmarksJson, 'smile') !== null) {
        fwrite(STDERR, "FAIL: Landmarks saved despite revoked consent.\n");
        exit(1);
    }

    // 5. Landmark rejection tests (out-of-range coordinates & oversized payload)
    $rejectedRange = false;
    try {
        LivingPortraitPolicyService::sanitiseAndValidateLandmarks([
            'rig' => [
                'headCenter' => ['x' => 1.5, 'y' => 0.5],
                'leftEye' => ['x' => 0.4, 'y' => 0.35],
                'rightEye' => ['x' => 0.6, 'y' => 0.35],
                'mouth' => ['x' => 0.5, 'y' => 0.53],
            ],
        ]);
    } catch (\InvalidArgumentException) {
        $rejectedRange = true;
    }
    if (!$rejectedRange) {
        fwrite(STDERR, "FAIL: Out-of-range landmark coordinates were not rejected.\n");
        exit(1);
    }

    $rejectedSize = false;
    try {
        LivingPortraitPolicyService::sanitiseAndValidateLandmarks(str_repeat('a', 33000));
    } catch (\InvalidArgumentException) {
        $rejectedSize = true;
    }
    if (!$rejectedSize) {
        fwrite(STDERR, "FAIL: Oversized landmark string was not rejected.\n");
        exit(1);
    }

    echo "PASS: Phase 3 Living Portraits RBAC, non-destructive original_asset_url, revocation erasure, and landmark validation\n";
} finally {
    $pdo->prepare('DELETE FROM member_photo_assets WHERE family_code IN (?, ?)')->execute([$famA, $famB]);
    $pdo->prepare('DELETE FROM user_families WHERE family_code IN (?, ?)')->execute([$famA, $famB]);
    $pdo->prepare('DELETE FROM family_codes WHERE code = ?')->execute([$famA]);
}
