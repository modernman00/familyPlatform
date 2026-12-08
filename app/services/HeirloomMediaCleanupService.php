<?php

declare(strict_types=1);

namespace App\services;

use PDO;

/**
 * FamilyPlatform Scheduled TTL & Redundancy Cleanup Service for Living Motion & Memory Reel assets.
 * Delegates core pruning and DB protection checks to `modernman00/shared-lib`
 * (`\Src\Media\LivingMotion\LivingMotionCleanupService`).
 */
final class HeirloomMediaCleanupService extends \Src\Media\LivingMotion\LivingMotionCleanupService
{
    public function __construct(PDO $pdo, ?string $storageDir = null)
    {
        parent::__construct(
            $pdo,
            $storageDir ?? (dirname(__DIR__, 2) . '/public/uploads/heirloom-videos'),
            'family',
            '/public/uploads/heirloom-videos/',
            'lm_'
        );
    }
}
