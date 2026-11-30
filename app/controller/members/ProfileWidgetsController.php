<?php

declare(strict_types=1);

namespace App\controller\members;

use App\controller\BaseController;
use App\services\DailyFamilySparkService;
use App\services\FeatureDiscoveryService;
use App\services\LineageQuestService;
use App\services\MemoryMilestoneService;
use App\services\OnboardingService;
use App\services\ProfileMicroCache;
use Src\CorsHandler;
use Src\Limiter;
use Throwable;

/**
 * ProfileWidgetsController
 *
 * Single-flight summary endpoint for /profilePage widgets to eliminate the
 * multi-request DOMContentLoaded AJAX waterfall.
 */
final class ProfileWidgetsController extends BaseController
{
    /**
     * Resolve normalised family context and cache key for the active user session.
     *
     * @return array{primaryFamCode: string, famCodes: list<string>, cacheKey: string}
     */
    private static function resolveSessionFamilyContext(string $userId): array
    {
        $primaryFamCode = is_string($_SESSION['famCode'] ?? null)
            ? ltrim(strtoupper(trim($_SESSION['famCode'])), '#')
            : '';
        $rawFamCodes = $_SESSION['famCodes'] ?? ($primaryFamCode !== '' ? [$primaryFamCode] : []);
        $famCodes = is_array($rawFamCodes) ? array_values(array_filter(array_map('strval', $rawFamCodes))) : [];

        return [
            'primaryFamCode' => $primaryFamCode,
            'famCodes' => $famCodes,
            'cacheKey' => 'widgets_summary_' . $userId . '_' . md5($primaryFamCode . '|' . implode(',', $famCodes)),
        ];
    }

    /**
     * Bust the cached widgets summary for the active user session.
     */
    public static function forgetSummaryForSession(string $userId): void
    {
        if ($userId === '') {
            return;
        }
        $ctx = self::resolveSessionFamilyContext($userId);
        ProfileMicroCache::forget($ctx['cacheKey']);
    }

    /**
     * GET /api/profile/widgets-summary
     *
     * Returns onboarding, 60-day discovery, active daily spark, memories/milestones,
     * and lineage quests in a single cached payload.
     */
    public function summary(): void
    {
        CorsHandler::setHeaders();

        try {
            $userId = $_SESSION['id'] ?? null;
            if (!is_string($userId) || $userId === '') {
                \Src\ApiResponse::error('Authentication required.', 401);
                return;
            }

            $ctx = self::resolveSessionFamilyContext($userId);
            $primaryFamCode = $ctx['primaryFamCode'];
            $famCodes = $ctx['famCodes'];

            Limiter::limit($userId . ':profile_widgets_summary');
            \releaseSessionLock();

            $payload = ProfileMicroCache::remember(
                $ctx['cacheKey'],
                45,
                static function () use ($userId, $primaryFamCode, $famCodes): array {
                    $onboarding = null;
                    try {
                        $onboarding = (new OnboardingService())->getOnboardingState($userId, $primaryFamCode);
                    } catch (Throwable $e) {
                        error_log('[ProfileWidgetsController] onboarding skipped: ' . $e->getMessage());
                    }

                    $discovery = null;
                    try {
                        $discovery = (new FeatureDiscoveryService())->getUserDiscoveryState($userId, $primaryFamCode);
                    } catch (Throwable $e) {
                        error_log('[ProfileWidgetsController] discovery skipped: ' . $e->getMessage());
                    }

                    $spark = null;
                    if ($primaryFamCode !== '' && BaseController::sessionSharesFamily($primaryFamCode)) {
                        try {
                            $spark = DailyFamilySparkService::getActiveSpark($primaryFamCode, $userId);
                        } catch (Throwable $e) {
                            error_log('[ProfileWidgetsController] spark skipped: ' . $e->getMessage());
                        }
                    }

                    $memoriesData = ['memories' => [], 'milestones' => [], 'total_memories' => 0, 'total_milestones' => 0];
                    if ($famCodes !== []) {
                        try {
                            $memSvc = new MemoryMilestoneService();
                            $memories = $memSvc->getNostalgiaMemories($userId, $famCodes);
                            $milestones = $memSvc->getUpcomingMilestones($userId, $famCodes, 7);
                            $memoriesData = [
                                'memories' => $memories,
                                'milestones' => $milestones,
                                'total_memories' => count($memories),
                                'total_milestones' => count($milestones),
                            ];
                        } catch (Throwable $e) {
                            error_log('[ProfileWidgetsController] memories skipped: ' . $e->getMessage());
                        }
                    }

                    $lineageQuests = null;
                    if ($primaryFamCode !== '' && BaseController::sessionSharesFamily($primaryFamCode)) {
                        try {
                            $lineageQuests = LineageQuestService::getFamilyQuests($primaryFamCode, $userId);
                        } catch (Throwable $e) {
                            error_log('[ProfileWidgetsController] quests skipped: ' . $e->getMessage());
                        }
                    }

                    return [
                        'onboarding' => $onboarding,
                        'discovery' => $discovery,
                        'spark' => $spark,
                        'memories' => $memoriesData,
                        'lineage_quests' => $lineageQuests,
                    ];
                }
            );

            \Src\ApiResponse::success($payload, null, 200);
        } catch (\Src\Exceptions\HttpException $e) {
            \Src\ApiResponse::error($e->getMessage(), $e->getStatusCode());
        } catch (Throwable $e) {
            \Src\ApiResponse::error('Unable to load profile widgets summary.', 500);
        }
    }
}
