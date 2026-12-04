<?php

declare(strict_types=1);

namespace App\services;

use DateTimeInterface;
use Src\Theme\SeasonalThemeService as SharedSeasonalThemeService;

/**
 * SeasonalThemeService — Backwards-compatible FamilyPlatform facade delegating to
 * centralised \Src\Theme\SeasonalThemeService ('familyplatform' profile).
 */
final class SeasonalThemeService
{
    public const MODE_STANDARD = SharedSeasonalThemeService::MODE_STANDARD;
    public const MODE_CHRISTMAS = SharedSeasonalThemeService::MODE_CHRISTMAS;
    public const MODE_NEW_YEAR = SharedSeasonalThemeService::MODE_NEW_YEAR;
    public const MODE_LUNAR_NEW_YEAR = SharedSeasonalThemeService::MODE_LUNAR_NEW_YEAR;
    public const MODE_VALENTINES = SharedSeasonalThemeService::MODE_VALENTINES;
    public const MODE_MOTHERS_DAY = SharedSeasonalThemeService::MODE_MOTHERS_DAY;
    public const MODE_EASTER = SharedSeasonalThemeService::MODE_EASTER;
    public const MODE_FATHERS_DAY = SharedSeasonalThemeService::MODE_FATHERS_DAY;
    public const MODE_EID_FITR = SharedSeasonalThemeService::MODE_EID_FITR;
    public const MODE_EID_ADHA = SharedSeasonalThemeService::MODE_EID_ADHA;
    public const MODE_DIWALI = SharedSeasonalThemeService::MODE_DIWALI;

    /**
     * @return array<string, mixed>
     */
    public static function resolve(?DateTimeInterface $now = null, ?string $preview = null): array
    {
        return SharedSeasonalThemeService::resolve($now, $preview, 'familyplatform');
    }

    /**
     * @return array<string, mixed>
     */
    public static function current(): array
    {
        return SharedSeasonalThemeService::current('familyplatform');
    }

    public static function clearCache(): void
    {
        SharedSeasonalThemeService::clearCache();
    }
}
