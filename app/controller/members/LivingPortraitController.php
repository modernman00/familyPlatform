<?php
declare(strict_types=1);

namespace App\controller\members;

use App\controller\BaseController;
use App\dto\MemberPhotoAssetDto;
use App\repository\MemberPhotoAssetRepository;
use App\services\FamilyTreeAccessService;
use App\services\FamilyTreeCacheService;
use App\services\LivingPortraitPolicyService;
use PDO;
use Src\ApiResponse;
use Src\AuditLogger;
use Src\Db;
use Src\Exceptions\TooManyRequestsException;
use Src\Exceptions\UnauthorisedException;
use Src\Limiter;

/**
 * Authenticated RBAC-gated API controller for Phase 3 Living Portraits.
 *
 * Security invariants:
 * - MUST NOT be listed in RouteDispatch::$publicControllers.
 * - Living relatives: only the member themselves may access original_asset_url or mutate consent.
 * - Deceased relatives: only family code owners or approved family admins may mutate consent.
 * - All mutations require valid CSRF tokens and are rate-limited + audit-logged.
 */
final class LivingPortraitController extends BaseController
{
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * GET /member/organogram/portrait-asset/[*:nodeId]
     *
     * @param string|array<string, mixed>|null $nodeId
     */
    public function show($nodeId = ''): void
    {
        try {
            $viewerId = $this->requireFeatureAndViewer();
            if ($viewerId === null) {
                return;
            }

            $nodeIdStr = is_string($nodeId) ? trim($nodeId) : '';
            if ($nodeIdStr === '') {
                ApiResponse::error('Invalid member node ID.', 400, 'INVALID_NODE_ID');
                return;
            }

            $db = Db::connect2();
            $node = $this->loadAndAuthoriseNode($db, $viewerId, $nodeIdStr);
            if ($node === null) {
                return;
            }

            $familyCode = strtoupper(trim((string) ($node['family_code'] ?? '')));
            $avatarUrl = trim((string) ($node['avatar_url'] ?? ''));
            $hasRealPhoto = !LivingPortraitPolicyService::isPlaceholderAvatar($avatarUrl);

            $repo = new MemberPhotoAssetRepository($db);
            $asset = $repo->findOneByFamilyAndMember($familyCode, $nodeIdStr);

            if ($asset === null) {
                $asset = MemberPhotoAssetDto::fromRow([
                    'family_code' => $familyCode,
                    'member_id' => $nodeIdStr,
                    'original_asset_url' => $hasRealPhoto ? $avatarUrl : '',
                    'display_asset_url' => $hasRealPhoto ? $avatarUrl : '',
                    'ai_consent_status' => 'none',
                    'consent_granted_by' => '',
                    'consent_granted_at' => null,
                    'expression_preset' => 'original',
                    'landmarks_json' => null,
                ]);
            }

            $fullName = trim((string) ($node['first_name'] ?? '') . ' ' . (string) ($node['last_name'] ?? ''));
            $isDeceased = !empty($node['is_deceased']);

            ApiResponse::success([
                'node' => [
                    'id' => (string) $node['id'],
                    'familyCode' => $familyCode,
                    'fullName' => $fullName !== '' ? $fullName : 'Family Relative',
                    'isDeceased' => $isDeceased,
                    'hasRealPhoto' => $hasRealPhoto,
                    'avatarUrl' => $avatarUrl,
                ],
                'ownerAsset' => $asset->toOwnerPayload(),
                'treeHook' => $asset->toTreePayload(),
                'canManageConsent' => true,
            ]);
        } catch (\Throwable $e) {
            ApiResponse::error('Unable to load living portrait details.', 500, 'SERVER_ERROR');
        }
    }

    /**
     * POST /member/organogram/portrait-consent
     */
    public function updateConsent(): void
    {
        try {
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
                ApiResponse::error('Method not allowed.', 405, 'METHOD_NOT_ALLOWED');
                return;
            }

            $viewerId = $this->requireFeatureAndViewer();
            if ($viewerId === null) {
                return;
            }

            $payload = $this->readRequestPayload();
            $this->validateCsrf($payload);
            Limiter::limit($viewerId . ':portrait_consent');

            $nodeIdStr = trim((string) ($payload['node_id'] ?? $payload['member_id'] ?? ''));
            $consentStatus = strtolower(trim((string) ($payload['consent_status'] ?? '')));
            $requestedPreset = strtolower(trim((string) ($payload['expression_preset'] ?? '')));

            if ($nodeIdStr === '' || !in_array($consentStatus, ['granted', 'revoked'], true)) {
                ApiResponse::error('Please provide a valid member ID and consent decision.', 422, 'VALIDATION_ERROR');
                return;
            }

            $db = Db::connect2();
            $node = $this->loadAndAuthoriseNode($db, $viewerId, $nodeIdStr);
            if ($node === null) {
                return;
            }

            $familyCode = strtoupper(trim((string) ($node['family_code'] ?? '')));
            $avatarUrl = trim((string) ($node['avatar_url'] ?? ''));

            if ($consentStatus === 'granted' && LivingPortraitPolicyService::isPlaceholderAvatar($avatarUrl)) {
                ApiResponse::error(
                    'Please upload a real portrait photograph before enabling Living Portraits.',
                    422,
                    'NO_REAL_PORTRAIT'
                );
                return;
            }

            $repo = new MemberPhotoAssetRepository($db);
            $existing = $repo->findOneByFamilyAndMember($familyCode, $nodeIdStr);
            $presetToSave = 'original';
            if ($consentStatus === 'granted') {
                if (in_array($requestedPreset, ['original', 'neutral', 'smile'], true)) {
                    $presetToSave = $requestedPreset;
                } elseif ($existing !== null && in_array($existing->expressionPreset, ['neutral', 'smile'], true)) {
                    $presetToSave = $existing->expressionPreset;
                } else {
                    $presetToSave = 'smile';
                }
            }

            $seedOriginalUrl = ($existing !== null && $existing->originalAssetUrl !== '' && $existing->aiConsentStatus === 'granted')
                ? $existing->originalAssetUrl
                : $avatarUrl;

            $updated = $repo->upsertConsent(
                $familyCode,
                $nodeIdStr,
                $seedOriginalUrl,
                $consentStatus,
                $viewerId,
                $presetToSave
            );

            FamilyTreeCacheService::invalidateFamily($familyCode);
            AuditLogger::log('living_portrait.consent_updated', [
                'actor_id' => $viewerId,
                'family_code' => $familyCode,
                'member_id' => $nodeIdStr,
                'is_deceased' => !empty($node['is_deceased']),
                'consent_status' => $updated->aiConsentStatus,
                'expression_preset' => $updated->expressionPreset,
            ]);

            $msg = $updated->aiConsentStatus === 'granted'
                ? 'Living Portrait consent granted.'
                : 'Living Portrait consent revoked and original photo restored.';

            ApiResponse::success([
                'ownerAsset' => $updated->toOwnerPayload(),
                'treeHook' => $updated->toTreePayload(),
            ], $msg);
        } catch (UnauthorisedException) {
            ApiResponse::error('Your session security token expired. Please refresh and try again.', 403, 'CSRF_INVALID');
        } catch (TooManyRequestsException $e) {
            ApiResponse::error($e->getMessage(), 429, 'RATE_LIMITED');
        } catch (\Throwable) {
            ApiResponse::error('Unable to update Living Portrait consent.', 500, 'SERVER_ERROR');
        }
    }

    /**
     * POST /member/organogram/portrait-landmarks
     */
    public function saveLandmarks(): void
    {
        try {
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
                ApiResponse::error('Method not allowed.', 405, 'METHOD_NOT_ALLOWED');
                return;
            }

            $viewerId = $this->requireFeatureAndViewer();
            if ($viewerId === null) {
                return;
            }

            $payload = $this->readRequestPayload();
            $this->validateCsrf($payload);
            Limiter::limit($viewerId . ':portrait_landmarks');

            $nodeIdStr = trim((string) ($payload['node_id'] ?? $payload['member_id'] ?? ''));
            $preset = strtolower(trim((string) ($payload['expression_preset'] ?? 'smile')));
            $rawLandmarks = $payload['landmarks'] ?? null;

            if ($nodeIdStr === '' || !in_array($preset, ['original', 'neutral', 'smile'], true)) {
                ApiResponse::error('Invalid portrait preset parameters.', 422, 'VALIDATION_ERROR');
                return;
            }

            $db = Db::connect2();
            $node = $this->loadAndAuthoriseNode($db, $viewerId, $nodeIdStr);
            if ($node === null) {
                return;
            }

            $familyCode = strtoupper(trim((string) ($node['family_code'] ?? '')));
            $repo = new MemberPhotoAssetRepository($db);
            $existing = $repo->findOneByFamilyAndMember($familyCode, $nodeIdStr);

            if ($existing === null || $existing->aiConsentStatus !== 'granted') {
                ApiResponse::error(
                    'AI enhancement consent must be granted before saving portrait settings.',
                    403,
                    'CONSENT_REQUIRED'
                );
                return;
            }

            try {
                $cleanLandmarks = LivingPortraitPolicyService::sanitiseAndValidateLandmarks($rawLandmarks);
            } catch (\InvalidArgumentException $e) {
                ApiResponse::error($e->getMessage(), 422, 'INVALID_LANDMARKS');
                return;
            }

            $landmarksJson = json_encode($cleanLandmarks, JSON_UNESCAPED_SLASHES);
            if (!is_string($landmarksJson)) {
                ApiResponse::error('Failed to encode landmarks.', 422, 'INVALID_LANDMARKS');
                return;
            }

            $updated = $repo->saveLandmarksAndPreset($familyCode, $nodeIdStr, $landmarksJson, $preset);
            if ($updated === null) {
                ApiResponse::error('Could not save portrait settings.', 403, 'CONSENT_REQUIRED');
                return;
            }

            FamilyTreeCacheService::invalidateFamily($familyCode);
            AuditLogger::log('living_portrait.landmarks_saved', [
                'actor_id' => $viewerId,
                'family_code' => $familyCode,
                'member_id' => $nodeIdStr,
                'expression_preset' => $updated->expressionPreset,
                'landmark_source' => $cleanLandmarks['source'] ?? 'pixel_heuristic',
                'smile_intensity' => $cleanLandmarks['smileIntensity'] ?? 0.72,
            ]);

            ApiResponse::success([
                'ownerAsset' => $updated->toOwnerPayload(),
                'treeHook' => $updated->toTreePayload(),
            ], 'Living Portrait settings saved.');
        } catch (UnauthorisedException) {
            ApiResponse::error('Your session security token expired. Please refresh and try again.', 403, 'CSRF_INVALID');
        } catch (TooManyRequestsException $e) {
            ApiResponse::error($e->getMessage(), 429, 'RATE_LIMITED');
        } catch (\Throwable) {
            ApiResponse::error('Unable to save Living Portrait landmarks.', 500, 'SERVER_ERROR');
        }
    }

    private function requireFeatureAndViewer(): ?string
    {
        if (!LivingPortraitPolicyService::isFeatureEnabled()) {
            ApiResponse::error('Living Portraits is not enabled.', 404, 'FEATURE_DISABLED');
            return null;
        }

        $viewerId = trim((string) ($_SESSION['id'] ?? ''));
        if ($viewerId === '') {
            ApiResponse::error('Please sign in to manage Living Portraits.', 401, 'UNAUTHORISED');
            return null;
        }

        return $viewerId;
    }

    /**
     * Load family_nodes row by ID and enforce strict family membership + Living Portrait RBAC.
     *
     * @return array<string, mixed>|null
     */
    private function loadAndAuthoriseNode(PDO $db, string $viewerId, string $nodeId): ?array
    {
        if (!ctype_digit($nodeId)) {
            ApiResponse::error('Member node ID must be numeric.', 400, 'INVALID_NODE_ID');
            return null;
        }

        $stmt = $db->prepare(
            'SELECT fn.id, fn.family_code, fn.user_id, fn.first_name, fn.last_name, fn.is_deceased, fn.is_placeholder, '
            . 'CASE '
            . '  WHEN pp.img IS NOT NULL AND pp.img != "" AND pp.img NOT LIKE "%/%" THEN CONCAT("/resources/images/profile/", pp.img) '
            . '  WHEN pp.img IS NOT NULL AND pp.img != "" THEN pp.img '
            . '  WHEN fn.avatar_url IS NOT NULL AND fn.avatar_url != "" AND fn.avatar_url NOT LIKE "%/%" THEN CONCAT("/resources/images/profile/", fn.avatar_url) '
            . '  ELSE fn.avatar_url '
            . 'END AS avatar_url '
            . 'FROM family_nodes fn '
            . 'LEFT JOIN profilePics pp ON fn.user_id = pp.id '
            . 'WHERE fn.id = ? LIMIT 1'
        );
        $stmt->execute([(int) $nodeId]);
        $node = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!is_array($node) || !empty($node['is_placeholder'])) {
            ApiResponse::error('Family member portrait not found.', 404, 'NODE_NOT_FOUND');
            return null;
        }

        $familyCode = strtoupper(trim((string) ($node['family_code'] ?? '')));
        if ($familyCode === '' || !FamilyTreeAccessService::userSharesFamilyCode($viewerId, $familyCode)) {
            ApiResponse::error('Access denied: You do not belong to this family tree.', 403, 'FAMILY_FORBIDDEN');
            return null;
        }

        if (!LivingPortraitPolicyService::canManageConsent($db, $viewerId, $node)) {
            $msg = !empty($node['is_deceased'])
                ? 'Only a family owner or approved family manager can authorise portraits for deceased relatives.'
                : 'Only this family member can authorise Living Portrait enhancements for their own photograph.';
            ApiResponse::error($msg, 403, 'CONSENT_FORBIDDEN');
            return null;
        }

        return $node;
    }

    /**
     * @return array<string, mixed>
     */
    private function readRequestPayload(): array
    {
        $raw = file_get_contents('php://input');
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return $_POST;
    }
}
