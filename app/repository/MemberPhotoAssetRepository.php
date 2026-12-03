<?php
declare(strict_types=1);

namespace App\repository;

use App\dto\MemberPhotoAssetDto;
use PDO;
use PDOException;
use Src\Db;

/**
 * Read repository for member_photo_assets (Phase 3 schema hooks).
 * All queries are strictly scoped by family_code and parameterised via PDO.
 */
class MemberPhotoAssetRepository
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Db::connect2();
    }

    /**
     * Batch-fetch photo asset hooks for a set of member IDs within a single family.
     *
     * @param string $familyCode
     * @param array<int|string> $memberIds
     * @return array<string, MemberPhotoAssetDto> Keyed by string member_id
     */
    public function findByFamilyAndMemberIds(string $familyCode, array $memberIds): array
    {
        $familyCode = strtoupper(trim($familyCode));
        if ($familyCode === '' || empty($memberIds)) {
            return [];
        }

        $cleanIds = [];
        foreach ($memberIds as $rawId) {
            $idStr = trim((string) $rawId);
            if ($idStr !== '') {
                $cleanIds[$idStr] = $idStr;
            }
        }

        if (empty($cleanIds)) {
            return [];
        }

        $ids = array_values($cleanIds);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = sprintf(
            'SELECT family_code, member_id, original_asset_url, display_asset_url, '
            . 'ai_consent_status, consent_granted_by, consent_granted_at, '
            . 'expression_preset, landmarks_json '
            . 'FROM member_photo_assets '
            . 'WHERE family_code = ? AND member_id IN (%s)',
            $placeholders
        );

        try {
            $stmt = $this->db->prepare($sql);
            $stmt->execute(array_merge([$familyCode], $ids));
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException) {
            // Graceful fallback during zero-downtime migration rollouts
            return [];
        }

        $result = [];
        foreach ($rows as $row) {
            $dto = MemberPhotoAssetDto::fromRow($row);
            if ($dto->memberId !== '') {
                $result[$dto->memberId] = $dto;
            }
        }

        return $result;
    }

    /**
     * Fetch a single member's photo asset strictly scoped by family_code.
     */
    public function findOneByFamilyAndMember(string $familyCode, string $memberId): ?MemberPhotoAssetDto
    {
        $familyCode = strtoupper(trim($familyCode));
        $memberId = trim($memberId);
        if ($familyCode === '' || $memberId === '') {
            return null;
        }

        $sql = 'SELECT family_code, member_id, original_asset_url, display_asset_url, '
            . 'ai_consent_status, consent_granted_by, consent_granted_at, '
            . 'expression_preset, landmarks_json '
            . 'FROM member_photo_assets '
            . 'WHERE family_code = ? AND member_id = ? LIMIT 1';

        $stmt = $this->db->prepare($sql);
        $stmt->execute([$familyCode, $memberId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? MemberPhotoAssetDto::fromRow($row) : null;
    }

    /**
     * Upsert consent state for a member portrait while preserving original_asset_url non-destructively.
     * Revoking or resetting consent clears cached landmarks and restores the original preset.
     */
    public function upsertConsent(
        string $familyCode,
        string $memberId,
        string $seedOriginalUrl,
        string $status,
        string $actorId,
        string $preset = 'original'
    ): MemberPhotoAssetDto {
        $familyCode = strtoupper(trim($familyCode));
        $memberId = trim($memberId);
        $seedOriginalUrl = trim($seedOriginalUrl);
        $actorId = trim($actorId);

        if (!in_array($status, ['none', 'pending', 'granted', 'revoked'], true)) {
            $status = 'none';
        }
        if (!in_array($preset, ['original', 'neutral', 'smile'], true)) {
            $preset = 'original';
        }

        $effectivePreset = $status === 'granted' ? $preset : 'original';
        $grantedAt = $status === 'granted' ? date('Y-m-d H:i:s') : null;

        $sql = 'INSERT INTO member_photo_assets '
            . '(family_code, member_id, original_asset_url, display_asset_url, '
            . 'ai_consent_status, consent_granted_by, consent_granted_at, expression_preset, landmarks_json) '
            . 'VALUES (?, ?, ?, ?, ?, ?, ?, ?, NULL) '
            . 'ON DUPLICATE KEY UPDATE '
            . 'original_asset_url = IF(original_asset_url = "", VALUES(original_asset_url), original_asset_url), '
            . 'display_asset_url = IF(VALUES(ai_consent_status) = "granted", '
            . '  IF(display_asset_url = "", VALUES(display_asset_url), display_asset_url), '
            . '  IF(original_asset_url = "", VALUES(original_asset_url), original_asset_url)), '
            . 'ai_consent_status = VALUES(ai_consent_status), '
            . 'consent_granted_by = VALUES(consent_granted_by), '
            . 'consent_granted_at = VALUES(consent_granted_at), '
            . 'expression_preset = VALUES(expression_preset), '
            . 'landmarks_json = IF(VALUES(ai_consent_status) = "granted", landmarks_json, NULL)';

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            $familyCode,
            $memberId,
            $seedOriginalUrl,
            $seedOriginalUrl,
            $status,
            $actorId,
            $grantedAt,
            $effectivePreset,
        ]);

        return $this->findOneByFamilyAndMember($familyCode, $memberId) ?? MemberPhotoAssetDto::fromRow([
            'family_code' => $familyCode,
            'member_id' => $memberId,
            'original_asset_url' => $seedOriginalUrl,
            'display_asset_url' => $seedOriginalUrl,
            'ai_consent_status' => $status,
            'consent_granted_by' => $actorId,
            'consent_granted_at' => $grantedAt,
            'expression_preset' => $effectivePreset,
            'landmarks_json' => null,
        ]);
    }

    /**
     * Persist cached normalised landmarks and active preset strictly when consent is granted.
     */
    public function saveLandmarksAndPreset(
        string $familyCode,
        string $memberId,
        string $landmarksJson,
        string $preset
    ): ?MemberPhotoAssetDto {
        $familyCode = strtoupper(trim($familyCode));
        $memberId = trim($memberId);
        if (!in_array($preset, ['original', 'neutral', 'smile'], true)) {
            $preset = 'smile';
        }

        $sql = 'UPDATE member_photo_assets '
            . 'SET landmarks_json = ?, expression_preset = ? '
            . 'WHERE family_code = ? AND member_id = ? AND ai_consent_status = "granted"';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$landmarksJson, $preset, $familyCode, $memberId]);

        $dto = $this->findOneByFamilyAndMember($familyCode, $memberId);
        if ($dto === null || $dto->aiConsentStatus !== 'granted') {
            return null;
        }

        return $dto;
    }
}
