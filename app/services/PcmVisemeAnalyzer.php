<?php

declare(strict_types=1);

namespace App\services;

/**
 * Backward-compatible FamilyPlatform facade for the shared 16-bit PCM Audio & Viseme Analyzer.
 * Canonical source of truth lives in `modernman00/shared-lib` (`\Src\Media\LivingMotion\PcmVisemeAnalyzer`).
 */
final class PcmVisemeAnalyzer extends \Src\Media\LivingMotion\PcmVisemeAnalyzer
{
}
