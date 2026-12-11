<?php

declare(strict_types=1);

namespace App\services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * UserTimezoneService
 *
 * Resolves each member's IANA time zone (from explicit `contact.timezone`,
 * `contact.country` fallback, or platform default `Europe/London`) and computes
 * local Sunday afternoon delivery windows for trivia & digest dispatches.
 */
final class UserTimezoneService
{
    public const DEFAULT_TIMEZONE = 'Europe/London';
    public const DEFAULT_AFTERNOON_HOUR = 14; // 14:00 (2:00 PM) local time
    public const AFTERNOON_WINDOW_START_HOUR = 12; // 12:00 local time
    public const AFTERNOON_WINDOW_END_HOUR = 18;   // 18:00 exclusive (12:00–17:59)

    /**
     * Canonical country name / ISO-2 code -> IANA time zone fallback map.
     *
     * @var array<string, string>
     */
    private const COUNTRY_TIMEZONE_MAP = [
        'uk'                       => 'Europe/London',
        'gb'                       => 'Europe/London',
        'united kingdom'           => 'Europe/London',
        'great britain'            => 'Europe/London',
        'england'                  => 'Europe/London',
        'scotland'                 => 'Europe/London',
        'wales'                    => 'Europe/London',
        'northern ireland'         => 'Europe/London',
        'ireland'                  => 'Europe/Dublin',
        'ie'                       => 'Europe/Dublin',
        'nigeria'                  => 'Africa/Lagos',
        'ng'                       => 'Africa/Lagos',
        'ghana'                    => 'Africa/Accra',
        'gh'                       => 'Africa/Accra',
        'kenya'                    => 'Africa/Nairobi',
        'ke'                       => 'Africa/Nairobi',
        'south africa'             => 'Africa/Johannesburg',
        'za'                       => 'Africa/Johannesburg',
        'usa'                      => 'America/New_York',
        'us'                       => 'America/New_York',
        'united states'            => 'America/New_York',
        'united states of america' => 'America/New_York',
        'canada'                   => 'America/Toronto',
        'ca'                       => 'America/Toronto',
        'jamaica'                  => 'America/Jamaica',
        'jm'                       => 'America/Jamaica',
        'trinidad and tobago'      => 'America/Port_of_Spain',
        'tt'                       => 'America/Port_of_Spain',
        'barbados'                 => 'America/Barbados',
        'bb'                       => 'America/Barbados',
        'australia'                => 'Australia/Sydney',
        'au'                       => 'Australia/Sydney',
        'new zealand'              => 'Pacific/Auckland',
        'nz'                       => 'Pacific/Auckland',
        'france'                   => 'Europe/Paris',
        'fr'                       => 'Europe/Paris',
        'germany'                  => 'Europe/Berlin',
        'de'                       => 'Europe/Berlin',
        'netherlands'              => 'Europe/Amsterdam',
        'nl'                       => 'Europe/Amsterdam',
        'spain'                    => 'Europe/Madrid',
        'es'                       => 'Europe/Madrid',
        'italy'                    => 'Europe/Rome',
        'it'                       => 'Europe/Rome',
        'india'                    => 'Asia/Kolkata',
        'in'                       => 'Asia/Kolkata',
        'uae'                      => 'Asia/Dubai',
        'united arab emirates'     => 'Asia/Dubai',
        'ae'                       => 'Asia/Dubai',
        'singapore'                => 'Asia/Singapore',
        'sg'                       => 'Asia/Singapore',
        'japan'                    => 'Asia/Tokyo',
        'jp'                       => 'Asia/Tokyo',
    ];

    /**
     * Resolve a valid IANA time zone name from an explicit preference or country.
     */
    public static function resolveTimezoneName(?string $explicitTimezone, ?string $country = null): string
    {
        $candidate = trim((string)($explicitTimezone ?? ''));
        if ($candidate !== '' && self::isValidTimezone($candidate)) {
            return $candidate;
        }

        $countryKey = strtolower(trim((string)($country ?? '')));
        if ($countryKey !== '' && isset(self::COUNTRY_TIMEZONE_MAP[$countryKey])) {
            return self::COUNTRY_TIMEZONE_MAP[$countryKey];
        }

        return self::DEFAULT_TIMEZONE;
    }

    /**
     * Resolve a safe DateTimeZone instance.
     */
    public static function safeTimezone(string $timezone): DateTimeZone
    {
        $trimmed = trim($timezone);
        if ($trimmed !== '' && self::isValidTimezone($trimmed)) {
            return new DateTimeZone($trimmed);
        }

        return new DateTimeZone(self::DEFAULT_TIMEZONE);
    }

    public static function isValidTimezone(string $timezone): bool
    {
        static $validSet = null;
        if ($validSet === null) {
            $validSet = array_flip(DateTimeZone::listIdentifiers());
        }

        return isset($validSet[$timezone]);
    }

    /**
     * Batch-resolve IANA time zones for a list of user IDs from `contact`.
     *
     * @param array<int, string> $userIds
     * @return array<string, string> Map of userId => IANA timezone string
     */
    public static function getUserTimezonesBatch(PDO $db, array $userIds): array
    {
        $cleanIds = array_values(array_unique(array_filter(
            array_map(static fn ($id): string => trim((string)$id), $userIds),
            static fn (string $id): bool => $id !== ''
        )));

        if ($cleanIds === []) {
            return [];
        }

        $resolved = array_fill_keys($cleanIds, self::DEFAULT_TIMEZONE);
        $placeholders = implode(', ', array_fill(0, count($cleanIds), '?'));
        $rows = [];

        try {
            $sql = sprintf('SELECT id, timezone, country FROM contact WHERE id IN (%s)', $placeholders);
            $stmt = $db->prepare($sql);
            $stmt->execute($cleanIds);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            // Fallback gracefully if `timezone` column has not yet been migrated
            try {
                $sql = sprintf('SELECT id, country FROM contact WHERE id IN (%s)', $placeholders);
                $stmt = $db->prepare($sql);
                $stmt->execute($cleanIds);
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            } catch (\Throwable $inner) {
                error_log('[UserTimezoneService::getUserTimezonesBatch] ' . $inner->getMessage());
            }
        }

        foreach ($rows as $row) {
            $uid = trim((string)($row['id'] ?? ''));
            if ($uid === '') {
                continue;
            }
            $resolved[$uid] = self::resolveTimezoneName(
                isset($row['timezone']) ? (string)$row['timezone'] : null,
                isset($row['country']) ? (string)$row['country'] : null
            );
        }

        return $resolved;
    }

    /**
     * Compute the `scheduled_at` timestamp (in server timezone, matching MySQL NOW())
     * for delivering Sunday trivia at the target afternoon hour (default 14:00) in
     * the user's local time zone.
     *
     * Returns `null` when dispatch should happen immediately:
     * - It is already at or past `$targetHour:00` on Sunday in the user's timezone
     * - It is Monday–Friday in the user's timezone (manual/mid-week generation)
     *
     * Returns `'Y-m-d H:i:s'` (in server timezone) when:
     * - It is Sunday before `$targetHour:00` in the user's timezone (schedules for today 14:00 local)
     * - It is Saturday in the user's timezone (schedules for tomorrow Sunday 14:00 local)
     */
    public static function computeSundayAfternoonDispatchAt(
        string $userTimezone,
        ?DateTimeImmutable $now = null,
        int $targetHour = self::DEFAULT_AFTERNOON_HOUR
    ): ?string {
        $userTz = self::safeTimezone($userTimezone);
        $serverTzName = date_default_timezone_get() ?: self::DEFAULT_TIMEZONE;
        $serverTz = self::safeTimezone($serverTzName);

        $utcNow = $now !== null
            ? $now
            : new DateTimeImmutable('now', new DateTimeZone('UTC'));

        $localNow = $utcNow->setTimezone($userTz);
        $dayOfWeek = (int)$localNow->format('N'); // 1 (Mon) .. 7 (Sun)

        if ($dayOfWeek === 7) {
            $targetLocal = $localNow->setTime($targetHour, 0, 0);
            if ($localNow < $targetLocal) {
                return $targetLocal->setTimezone($serverTz)->format('Y-m-d H:i:s');
            }
            return null;
        }

        if ($dayOfWeek === 6) {
            $targetLocal = $localNow->modify('+1 day')->setTime($targetHour, 0, 0);
            return $targetLocal->setTimezone($serverTz)->format('Y-m-d H:i:s');
        }

        return null;
    }

    /**
     * Check whether the user's local clock is currently in the Sunday afternoon window
     * (default 12:00 <= localHour < 18:00).
     */
    public static function isSundayAfternoonWindow(
        string $userTimezone,
        ?DateTimeImmutable $now = null,
        int $startHour = self::AFTERNOON_WINDOW_START_HOUR,
        int $endHour = self::AFTERNOON_WINDOW_END_HOUR
    ): bool {
        $userTz = self::safeTimezone($userTimezone);
        $utcNow = $now !== null
            ? $now
            : new DateTimeImmutable('now', new DateTimeZone('UTC'));

        $localNow = $utcNow->setTimezone($userTz);
        $dayOfWeek = (int)$localNow->format('N');
        $hour = (int)$localNow->format('G');

        return $dayOfWeek === 7 && $hour >= $startHour && $hour < $endHour;
    }

    /**
     * Return the ISO year-week string (e.g. '2026-W48') in the user's local time zone.
     */
    public static function getLocalIsoWeek(string $userTimezone, ?DateTimeImmutable $now = null): string
    {
        $userTz = self::safeTimezone($userTimezone);
        $utcNow = $now !== null
            ? $now
            : new DateTimeImmutable('now', new DateTimeZone('UTC'));

        return $utcNow->setTimezone($userTz)->format('o-\WW');
    }

    /**
     * Compute signed calendar-day difference between today (in $timezoneName) and a YYYY-MM-DD date.
     * Avoids timestamp/86400 floor bugs across DST transitions and server/user timezone mismatches.
     */
    public static function calendarDaysFromToday(
        string $targetYmd,
        ?string $timezoneName = null,
        ?DateTimeImmutable $now = null
    ): ?int {
        $clean = trim($targetYmd);
        if (!preg_match('/^\d{4}-\d{1,2}-\d{1,2}/', $clean, $m)) {
            return null;
        }

        $tz = self::safeTimezone($timezoneName ?: self::DEFAULT_TIMEZONE);
        $baseNow = $now !== null ? $now->setTimezone($tz) : new DateTimeImmutable('now', $tz);
        $todayMidnight = DateTimeImmutable::createFromFormat('!Y-m-d', $baseNow->format('Y-m-d'), $tz);
        $targetMidnight = DateTimeImmutable::createFromFormat('!Y-m-d', substr($clean, 0, 10), $tz);

        if ($todayMidnight === false || $targetMidnight === false) {
            return null;
        }

        $diff = $todayMidnight->diff($targetMidnight);
        $days = (int)$diff->days;
        return $diff->invert === 1 ? -$days : $days;
    }

    /**
     * Format a YYYY-MM-DD date relative to today using one canonical timezone and wording.
     * Returns "Today", "Tomorrow", "in N Days", "Yesterday", or "N days ago".
     */
    public static function formatRelativeDayLabel(
        string $targetYmd,
        ?string $timezoneName = null,
        ?DateTimeImmutable $now = null
    ): string {
        $diffDays = self::calendarDaysFromToday($targetYmd, $timezoneName, $now);
        if ($diffDays === null) {
            return '';
        }
        if ($diffDays === 0) {
            return 'Today';
        }
        if ($diffDays === 1) {
            return 'Tomorrow';
        }
        if ($diffDays === -1) {
            return 'Yesterday';
        }
        if ($diffDays < 0) {
            return abs($diffDays) . ' days ago';
        }
        return 'in ' . $diffDays . ' Days';
    }
}
