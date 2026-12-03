<?php
declare(strict_types=1);

namespace App\dto;

/**
 * Typed DTO for member_photo_assets rows (Phase 3 AI expression & consent hooks).
 * Never expose originalAssetUrl in public or tree graph JSON payloads.
 */
final class MemberPhotoAssetDto
{
    public function __construct(
        public readonly string $familyCode,
        public readonly string $memberId,
        public readonly string $originalAssetUrl,
        public readonly string $displayAssetUrl,
        public readonly string $aiConsentStatus,
        public readonly string $consentGrantedBy,
        public readonly ?string $consentGrantedAt,
        public readonly string $expressionPreset,
        public readonly ?string $landmarksJson
    ) {
    }

    /**
     * Build a strictly typed DTO from a PDO associative row.
     *
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $consent = (string) ($row['ai_consent_status'] ?? 'none');
        if (!in_array($consent, ['none', 'pending', 'granted', 'revoked'], true)) {
            $consent = 'none';
        }

        $preset = (string) ($row['expression_preset'] ?? 'original');
        if (!in_array($preset, ['original', 'neutral', 'smile'], true)) {
            $preset = 'original';
        }

        $grantedAt = $row['consent_granted_at'] ?? null;
        $landmarks = $row['landmarks_json'] ?? null;

        return new self(
            (string) ($row['family_code'] ?? ''),
            (string) ($row['member_id'] ?? ''),
            (string) ($row['original_asset_url'] ?? ''),
            (string) ($row['display_asset_url'] ?? ''),
            $consent,
            (string) ($row['consent_granted_by'] ?? ''),
            $grantedAt !== null && $grantedAt !== '' ? (string) $grantedAt : null,
            $preset,
            $landmarks !== null && $landmarks !== '' ? (string) $landmarks : null
        );
    }

    /**
     * Extract compact normalised rig anchors for the tree canvas without exposing
     * raw 478-point contours or original asset URLs.
     *
     * @return array{hasLandmarks: bool, smileIntensity: float, rigAnchors: ?array<string, mixed>}
     */
    public function extractSafeTreeRig(): array
    {
        $defaultSmile = $this->expressionPreset === 'smile' ? 0.72 : 0.0;
        if ($this->aiConsentStatus !== 'granted' || $this->landmarksJson === null || $this->landmarksJson === '') {
            return [
                'hasLandmarks' => false,
                'smileIntensity' => $defaultSmile,
                'rigAnchors' => null,
            ];
        }

        $decoded = json_decode($this->landmarksJson, true);
        if (!is_array($decoded)) {
            return [
                'hasLandmarks' => false,
                'smileIntensity' => $defaultSmile,
                'rigAnchors' => null,
            ];
        }

        $smile = $defaultSmile;
        if (isset($decoded['smileIntensity']) && is_numeric($decoded['smileIntensity'])) {
            $smile = max(0.0, min(1.0, round((float) $decoded['smileIntensity'], 4)));
        }

        $rig = isset($decoded['rig']) && is_array($decoded['rig']) ? $decoded['rig'] : null;

        return [
            'hasLandmarks' => $rig !== null,
            'smileIntensity' => $smile,
            'rigAnchors' => $rig,
        ];
    }

    /**
     * Safe tree-renderer payload (omits originalAssetUrl).
     *
     * @return array{
     *   aiConsentStatus: string,
     *   hasOriginal: bool,
     *   expressionPreset: string,
     *   smileIntensity: float,
     *   hasLandmarks: bool,
     *   rigAnchors: ?array<string, mixed>
     * }
     */
    public function toTreePayload(): array
    {
        $rigInfo = $this->extractSafeTreeRig();
        $effectivePreset = $this->aiConsentStatus === 'granted' ? $this->expressionPreset : 'original';

        return [
            'aiConsentStatus' => $this->aiConsentStatus,
            'hasOriginal' => $this->originalAssetUrl !== '',
            'expressionPreset' => $effectivePreset,
            'smileIntensity' => $this->aiConsentStatus === 'granted' ? $rigInfo['smileIntensity'] : 0.0,
            'hasLandmarks' => $rigInfo['hasLandmarks'],
            'rigAnchors' => $rigInfo['rigAnchors'],
        ];
    }

    /**
     * Owner/manager studio payload (Phase 3 server endpoints only).
     *
     * @return array{
     *   familyCode: string,
     *   memberId: string,
     *   originalAssetUrl: string,
     *   displayAssetUrl: string,
     *   aiConsentStatus: string,
     *   consentGrantedBy: string,
     *   consentGrantedAt: ?string,
     *   expressionPreset: string,
     *   landmarksJson: ?string
     * }
     */
    public function toOwnerPayload(): array
    {
        return [
            'familyCode' => $this->familyCode,
            'memberId' => $this->memberId,
            'originalAssetUrl' => $this->originalAssetUrl,
            'displayAssetUrl' => $this->displayAssetUrl,
            'aiConsentStatus' => $this->aiConsentStatus,
            'consentGrantedBy' => $this->consentGrantedBy,
            'consentGrantedAt' => $this->consentGrantedAt,
            'expressionPreset' => $this->expressionPreset,
            'landmarksJson' => $this->landmarksJson,
        ];
    }
}
