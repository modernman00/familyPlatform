<?php
declare(strict_types=1);

namespace App\services;

use PDO;

/**
 * RBAC, feature-flag, and biometric landmark validation policy for Phase 3 Living Portraits.
 *
 * Security invariants:
 * - Living relatives: ONLY the linked member themselves ($node['user_id'] === $viewerId) may toggle AI consent.
 * - Deceased relatives: ONLY the family code owner (family_codes.created_by) or an approved family admin
 *   (user_families.role = 'admin' AND status = 'approved') may toggle AI consent.
 * - All entity & user IDs are strictly typed as strings.
 */
final class LivingPortraitPolicyService
{
    private const ALLOWED_RIG_ANCHORS = [
        'headCenter',
        'leftEye',
        'rightEye',
        'mouth',
        'leftMouthCorner',
        'rightMouthCorner',
        'upperLip',
        'lowerLip',
        'leftCheek',
        'rightCheek',
        'chin',
        'leftEyeUpper',
        'leftEyeLower',
        'rightEyeUpper',
        'rightEyeLower',
    ];

    private const REQUIRED_RIG_ANCHORS = [
        'headCenter',
        'leftEye',
        'rightEye',
        'mouth',
    ];

    public static function isFeatureEnabled(): bool
    {
        return filter_var(
            $_ENV['FEATURE_LIVING_PORTRAITS'] ?? getenv('FEATURE_LIVING_PORTRAITS') ?: false,
            FILTER_VALIDATE_BOOLEAN
        );
    }

    public static function isPlaceholderAvatar(string $avatarUrl): bool
    {
        $clean = strtolower(trim($avatarUrl));
        if ($clean === '') {
            return true;
        }
        return str_contains($clean, 'avatarm.png')
            || str_contains($clean, 'avatarf.png')
            || str_contains($clean, 'default-avatar')
            || str_contains($clean, 'placeholder');
    }

    /**
     * Check whether the viewer is the creator of the family code or an approved family admin.
     */
    public static function isFamilyOwnerOrAdmin(PDO $db, string $viewerId, string $familyCode): bool
    {
        $viewerId = trim($viewerId);
        $normCode = strtoupper(trim(str_replace('#', '', $familyCode)));
        if ($viewerId === '' || $normCode === '') {
            return false;
        }

        try {
            $stmtCode = $db->prepare(
                'SELECT 1 FROM family_codes WHERE UPPER(TRIM(REPLACE(code, "#", ""))) = ? AND created_by = ? LIMIT 1'
            );
            $stmtCode->execute([$normCode, $viewerId]);
            if ($stmtCode->fetchColumn() !== false) {
                return true;
            }
        } catch (\Throwable) {
            // Fall through to user_families check
        }

        try {
            $stmtAdmin = $db->prepare(
                'SELECT 1 FROM user_families WHERE user_id = ? AND UPPER(TRIM(REPLACE(family_code, "#", ""))) = ? AND status = "approved" AND role = "admin" LIMIT 1'
            );
            $stmtAdmin->execute([$viewerId, $normCode]);
            if ($stmtAdmin->fetchColumn() !== false) {
                return true;
            }
        } catch (\Throwable) {
            return false;
        }

        return false;
    }

    /**
     * Batch-resolve owner/admin privileges across multiple family codes for a single viewer (zero N+1 queries).
     *
     * @param array<int, string> $familyCodes
     * @return array<string, bool> Map keyed by uppercase normalised family_code
     */
    public static function batchFamilyOwnerAdminCodes(PDO $db, string $viewerId, array $familyCodes): array
    {
        $viewerId = trim($viewerId);
        if ($viewerId === '' || empty($familyCodes)) {
            return [];
        }

        $cleanCodes = [];
        foreach ($familyCodes as $fc) {
            $norm = strtoupper(trim(str_replace('#', '', (string) $fc)));
            if ($norm !== '') {
                $cleanCodes[$norm] = $norm;
            }
        }
        if (empty($cleanCodes)) {
            return [];
        }

        $result = array_fill_keys(array_keys($cleanCodes), false);
        $codes = array_values($cleanCodes);
        $placeholders = implode(',', array_fill(0, count($codes), '?'));

        try {
            $sqlCode = sprintf(
                'SELECT UPPER(TRIM(REPLACE(code, "#", ""))) AS fc FROM family_codes WHERE created_by = ? AND UPPER(TRIM(REPLACE(code, "#", ""))) IN (%s)',
                $placeholders
            );
            $stmtCode = $db->prepare($sqlCode);
            $stmtCode->execute(array_merge([$viewerId], $codes));
            foreach ($stmtCode->fetchAll(PDO::FETCH_COLUMN) as $fc) {
                $k = strtoupper(trim((string) $fc));
                if (isset($result[$k])) {
                    $result[$k] = true;
                }
            }
        } catch (\Throwable) {
            // Non-fatal
        }

        try {
            $sqlAdmin = sprintf(
                'SELECT UPPER(TRIM(REPLACE(family_code, "#", ""))) AS fc FROM user_families WHERE user_id = ? AND status = "approved" AND role = "admin" AND UPPER(TRIM(REPLACE(family_code, "#", ""))) IN (%s)',
                $placeholders
            );
            $stmtAdmin = $db->prepare($sqlAdmin);
            $stmtAdmin->execute(array_merge([$viewerId], $codes));
            foreach ($stmtAdmin->fetchAll(PDO::FETCH_COLUMN) as $fc) {
                $k = strtoupper(trim((string) $fc));
                if (isset($result[$k])) {
                    $result[$k] = true;
                }
            }
        } catch (\Throwable) {
            // Non-fatal
        }

        return $result;
    }

    /**
     * Authorise whether $viewerId may toggle AI consent or save expression presets for $node.
     *
     * @param array<string, mixed> $node
     * @param array<string, bool>|null $ownerAdminMap Optional precomputed batch map from batchFamilyOwnerAdminCodes()
     */
    public static function canManageConsent(
        PDO $db,
        string $viewerId,
        array $node,
        ?array $ownerAdminMap = null
    ): bool {
        $viewerId = trim($viewerId);
        if ($viewerId === '') {
            return false;
        }

        $familyCode = strtoupper(trim(str_replace('#', '', (string) ($node['family_code'] ?? ''))));
        if ($familyCode === '') {
            return false;
        }

        if ($ownerAdminMap === null && !FamilyTreeAccessService::userSharesFamilyCode($viewerId, $familyCode)) {
            return false;
        }

        $isDeceased = !empty($node['is_deceased']) || !empty($node['isDeceased']);
        if (!$isDeceased) {
            $nodeUserId = trim((string) ($node['user_id'] ?? ($node['legacyId'] ?? '')));
            return $nodeUserId !== '' && hash_equals($viewerId, $nodeUserId);
        }

        if ($ownerAdminMap !== null) {
            return !empty($ownerAdminMap[$familyCode]);
        }

        return self::isFamilyOwnerOrAdmin($db, $viewerId, $familyCode);
    }

    /**
     * Validate and normalise incoming landmark + expression calibration JSON payloads.
     *
     * @return array<string, mixed>
     * @throws \InvalidArgumentException
     */
    public static function sanitiseAndValidateLandmarks(mixed $raw): array
    {
        if (is_string($raw)) {
            if (strlen($raw) > 32768) {
                throw new \InvalidArgumentException('Landmark payload exceeds 32 KB limit.');
            }
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                throw new \InvalidArgumentException('Malformed landmarks JSON.');
            }
        } elseif (is_array($raw)) {
            $encoded = json_encode($raw);
            if (!is_string($encoded) || strlen($encoded) > 32768) {
                throw new \InvalidArgumentException('Landmark payload exceeds 32 KB limit.');
            }
            $decoded = $raw;
        } else {
            throw new \InvalidArgumentException('Landmarks must be a JSON object.');
        }

        $rawRig = $decoded['rig'] ?? null;
        if (!is_array($rawRig)) {
            throw new \InvalidArgumentException('Landmarks missing required rig object.');
        }

        $cleanRig = [];
        foreach (self::REQUIRED_RIG_ANCHORS as $reqKey) {
            if (!isset($rawRig[$reqKey]) || !is_array($rawRig[$reqKey])) {
                throw new \InvalidArgumentException("Missing required landmark anchor: {$reqKey}.");
            }
        }

        foreach (self::ALLOWED_RIG_ANCHORS as $anchorKey) {
            if (!isset($rawRig[$anchorKey])) {
                continue;
            }
            $pt = $rawRig[$anchorKey];
            if (!is_array($pt)) {
                throw new \InvalidArgumentException("Invalid anchor point for {$anchorKey}.");
            }
            $cleanRig[$anchorKey] = [
                'x' => self::validateUnitFloat($pt['x'] ?? null, "{$anchorKey}.x"),
                'y' => self::validateUnitFloat($pt['y'] ?? null, "{$anchorKey}.y"),
            ];
        }

        $neckY = isset($rawRig['neckY'])
            ? self::validateUnitFloat($rawRig['neckY'], 'neckY')
            : min(0.92, round($cleanRig['mouth']['y'] + 0.14, 4));
        $cleanRig['neckY'] = $neckY;

        $cleanContour = [];
        if (isset($decoded['contour'])) {
            if (!is_array($decoded['contour']) || count($decoded['contour']) > 96) {
                throw new \InvalidArgumentException('Contour must contain at most 96 points.');
            }
            foreach ($decoded['contour'] as $idx => $item) {
                if (!is_array($item)) {
                    throw new \InvalidArgumentException("Invalid contour entry at index {$idx}.");
                }
                $ptIndex = isset($item['i']) && is_numeric($item['i']) ? (int) $item['i'] : (int) $idx;
                if ($ptIndex < 0 || $ptIndex >= 478) {
                    throw new \InvalidArgumentException("Invalid landmark index {$ptIndex}.");
                }
                $cleanContour[] = [
                    'i' => $ptIndex,
                    'x' => self::validateUnitFloat($item['x'] ?? null, "contour[{$idx}].x"),
                    'y' => self::validateUnitFloat($item['y'] ?? null, "contour[{$idx}].y"),
                ];
            }
        }

        $smileIntensity = isset($decoded['smileIntensity'])
            ? self::validateUnitFloat($decoded['smileIntensity'], 'smileIntensity')
            : 0.72;

        $source = (string) ($decoded['source'] ?? 'pixel_heuristic');
        if (!in_array($source, ['mediapipe_face_landmarker_478', 'pixel_heuristic'], true)) {
            $source = 'pixel_heuristic';
        }

        return [
            'version' => 1,
            'source' => $source,
            'smileIntensity' => $smileIntensity,
            'rig' => $cleanRig,
            'contour' => $cleanContour,
        ];
    }

    private static function validateUnitFloat(mixed $value, string $field): float
    {
        if (!is_numeric($value)) {
            throw new \InvalidArgumentException("Field {$field} must be numeric.");
        }
        $f = (float) $value;
        if (!is_finite($f) || $f < 0.0 || $f > 1.0) {
            throw new \InvalidArgumentException("Field {$field} must be between 0.0 and 1.0.");
        }
        return round($f, 4);
    }
}
