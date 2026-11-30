<?php

declare(strict_types=1);

/**
 * 🕒 Automated Verification Test: Timezone-Aware Sunday Trivia & Digest Dispatch
 *
 * Verifies:
 * 1. Explicit timezone & country-to-IANA timezone resolution with safe fallback.
 * 2. Per-user Sunday 14:00 local-time scheduling converted to server timezone.
 * 3. Saturday late-UTC pre-scheduling for Asia/Oceania Sunday afternoon.
 * 4. Sunday afternoon window detection (12:00–17:59 local) and weekly deduplication.
 * 5. Batch DB timezone lookup from `contact` without SQL interpolation.
 */

putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = 'testing';

$rootDir = dirname(__DIR__);
require_once $rootDir . '/vendor/autoload.php';

if (file_exists($rootDir . '/.env')) {
    \Dotenv\Dotenv::createImmutable($rootDir)->safeLoad();
}

require_once $rootDir . '/app/config/init.php';

use App\services\FamilyDigestService;
use App\services\UserTimezoneService;
use Src\Db;

$db = Db::connect2();

$famCode = 'TZ_TRIVIA_TEST_FAM';
$uLondon = 'TZ_TEST_LON';
$uLagos = 'TZ_TEST_LOS';
$uNewYork = 'TZ_TEST_NYC';
$uAlreadySent = 'TZ_TEST_SENT';

try {
    echo "=================================================================\n";
    echo "🕒 TIMEZONE-AWARE SUNDAY TRIVIA & DIGEST VERIFICATION SUITE\n";
    echo "=================================================================\n\n";

    // Cleanup fixtures
    $testIds = [$uLondon, $uLagos, $uNewYork, $uAlreadySent];
    $db->prepare('DELETE FROM contact WHERE id IN (?, ?, ?, ?)')->execute($testIds);
    $db->prepare('DELETE FROM personal WHERE id IN (?, ?, ?, ?)')->execute($testIds);
    $db->prepare('DELETE FROM account WHERE id IN (?, ?, ?, ?)')->execute($testIds);
    $db->prepare('DELETE FROM post WHERE postFamCode = ?')->execute([$famCode]);

    // 1. Timezone name resolution
    assert(UserTimezoneService::resolveTimezoneName('America/Chicago', 'United Kingdom') === 'America/Chicago', 'Explicit timezone must win');
    assert(UserTimezoneService::resolveTimezoneName(null, 'Nigeria') === 'Africa/Lagos', 'Nigeria must map to Africa/Lagos');
    assert(UserTimezoneService::resolveTimezoneName('', 'USA') === 'America/New_York', 'USA must map to America/New_York');
    assert(UserTimezoneService::resolveTimezoneName('Invalid/Zone', 'Australia') === 'Australia/Sydney', 'Invalid timezone must fall back to country');
    assert(UserTimezoneService::resolveTimezoneName(null, 'Unknownland') === 'Europe/London', 'Unknown country must fall back to Europe/London');
    echo "[TEST 1] Timezone & Country Fallback Resolution: ✅ PASSED\n";

    // 2. Sunday 08:00 UTC scheduling across global timezones (2026-11-29 is a Sunday, GMT/UTC+0 in London)
    $sundayMorningUtc = new DateTimeImmutable('2026-11-29 08:00:00', new DateTimeZone('UTC'));
    assert(
        UserTimezoneService::computeSundayAfternoonDispatchAt('Europe/London', $sundayMorningUtc) === '2026-11-29 14:00:00',
        'London 08:00 UTC should schedule for 14:00 London'
    );
    assert(
        UserTimezoneService::computeSundayAfternoonDispatchAt('Africa/Lagos', $sundayMorningUtc) === '2026-11-29 13:00:00',
        'Lagos (UTC+1) 14:00 local should schedule for 13:00 Europe/London'
    );
    assert(
        UserTimezoneService::computeSundayAfternoonDispatchAt('America/New_York', $sundayMorningUtc) === '2026-11-29 19:00:00',
        'New York (UTC-5) 14:00 local should schedule for 19:00 Europe/London'
    );
    assert(
        UserTimezoneService::computeSundayAfternoonDispatchAt('Asia/Tokyo', $sundayMorningUtc) === null,
        'Tokyo (UTC+9, 17:00 local) is already past 14:00 so should dispatch immediately (null)'
    );
    echo "[TEST 2] Sunday Morning Per-Timezone 14:00 Scheduling: ✅ PASSED\n";

    // 3. Saturday 23:00 UTC (2026-11-28) pre-scheduling for Sunday afternoon
    $saturdayLateUtc = new DateTimeImmutable('2026-11-28 23:00:00', new DateTimeZone('UTC'));
    assert(
        UserTimezoneService::computeSundayAfternoonDispatchAt('Australia/Sydney', $saturdayLateUtc) === '2026-11-29 03:00:00',
        'Sydney (UTC+11) at Sat 23:00 UTC is Sun 10:00 local; 14:00 Sydney is Sun 03:00 Europe/London'
    );
    assert(
        UserTimezoneService::computeSundayAfternoonDispatchAt('Europe/London', $saturdayLateUtc) === '2026-11-29 14:00:00',
        'London at Sat 23:00 UTC should schedule for Sun 14:00 Europe/London'
    );
    $mondayUtc = new DateTimeImmutable('2026-11-30 10:00:00', new DateTimeZone('UTC'));
    assert(
        UserTimezoneService::computeSundayAfternoonDispatchAt('Europe/London', $mondayUtc) === null,
        'Mid-week Monday generation should dispatch immediately (null)'
    );
    echo "[TEST 3] Saturday Pre-Scheduling & Mid-Week Immediate Fallback: ✅ PASSED\n";

    // 4. Sunday afternoon window checks (12:00 - 17:59 local)
    $sundayAfternoonUtc = new DateTimeImmutable('2026-11-29 13:30:00', new DateTimeZone('UTC'));
    assert(UserTimezoneService::isSundayAfternoonWindow('Europe/London', $sundayAfternoonUtc) === true, '13:30 London is Sunday afternoon');
    assert(UserTimezoneService::isSundayAfternoonWindow('Africa/Lagos', $sundayAfternoonUtc) === true, '14:30 Lagos is Sunday afternoon');
    assert(UserTimezoneService::isSundayAfternoonWindow('America/New_York', $sundayAfternoonUtc) === false, '08:30 New York is morning, not afternoon');
    assert(UserTimezoneService::isSundayAfternoonWindow('Asia/Tokyo', $sundayAfternoonUtc) === false, '22:30 Tokyo is night, not afternoon');
    echo "[TEST 4] Local Sunday Afternoon Window Detection (12:00-17:59): ✅ PASSED\n";

    // 5. DB Batch Resolution & FamilyDigestService timezone filtering + weekly deduplication
    $currentIsoWeek = UserTimezoneService::getLocalIsoWeek('Europe/London', $sundayAfternoonUtc);

    $insAcc = $db->prepare("INSERT INTO account (id, email, status) VALUES (?, ?, 'verified')");
    $insPer = $db->prepare('INSERT INTO personal (id, firstName, lastName, famCode) VALUES (?, ?, ?, ?)');
    $insCon = $db->prepare('INSERT INTO contact (id, email, country, timezone, mobile, last_sunday_digest_week) VALUES (?, ?, ?, ?, ?, ?)');

    $insAcc->execute([$uLondon, 'lon@tztest.local']);
    $insPer->execute([$uLondon, 'Alice', 'London', $famCode]);
    $insCon->execute([$uLondon, 'lon@tztest.local', 'United Kingdom', null, '07000000001', null]);

    $insAcc->execute([$uLagos, 'los@tztest.local']);
    $insPer->execute([$uLagos, 'Bola', 'Lagos', $famCode]);
    $insCon->execute([$uLagos, 'los@tztest.local', 'Nigeria', null, '07000000002', null]);

    $insAcc->execute([$uNewYork, 'nyc@tztest.local']);
    $insPer->execute([$uNewYork, 'Chris', 'NewYork', $famCode]);
    $insCon->execute([$uNewYork, 'nyc@tztest.local', 'USA', 'America/New_York', '07000000003', null]);

    $insAcc->execute([$uAlreadySent, 'sent@tztest.local']);
    $insPer->execute([$uAlreadySent, 'Dana', 'Sent', $famCode]);
    $insCon->execute([$uAlreadySent, 'sent@tztest.local', 'United Kingdom', 'Europe/London', '07000000004', $currentIsoWeek]);

    $batch = UserTimezoneService::getUserTimezonesBatch($db, [$uLondon, $uLagos, $uNewYork, 'NON_EXISTENT_ID']);
    assert($batch[$uLondon] === 'Europe/London', 'Batch lookup for UK user');
    assert($batch[$uLagos] === 'Africa/Lagos', 'Batch lookup for Nigeria user');
    assert($batch[$uNewYork] === 'America/New_York', 'Batch lookup for explicit NY user');
    assert($batch['NON_EXISTENT_ID'] === 'Europe/London', 'Batch lookup fallback for missing contact');
    echo "[TEST 5] Batch DB Timezone Lookup: ✅ PASSED\n";

    $digestStats = FamilyDigestService::dispatchSundayDigest(true, $sundayAfternoonUtc, true);
    assert($digestStats['members_notified'] >= 2, 'London & Lagos members should be notified at 13:30 UTC');
    assert($digestStats['skipped_timezone'] >= 1, 'New York member (08:30 local) should be skipped');
    assert($digestStats['skipped_already_sent'] >= 1, 'Already-sent member should be skipped');
    echo "[TEST 6] FamilyDigestService Timezone Filtering & Weekly Deduplication: ✅ PASSED\n";

    // Cleanup fixtures
    $db->prepare('DELETE FROM post WHERE postFamCode = ?')->execute([$famCode]);
    $db->prepare('DELETE FROM contact WHERE id IN (?, ?, ?, ?)')->execute($testIds);
    $db->prepare('DELETE FROM personal WHERE id IN (?, ?, ?, ?)')->execute($testIds);
    $db->prepare('DELETE FROM account WHERE id IN (?, ?, ?, ?)')->execute($testIds);

    echo "\n=================================================================\n";
    echo "🎉 ALL 6 TIMEZONE-AWARE SUNDAY TRIVIA TESTS PASSED (100%)!\n";
    echo "=================================================================\n";
    exit(0);
} catch (\Throwable $e) {
    // Best-effort cleanup on failure
    try {
        $testIds = [$uLondon, $uLagos, $uNewYork, $uAlreadySent];
        $db->prepare('DELETE FROM post WHERE postFamCode = ?')->execute([$famCode]);
        $db->prepare('DELETE FROM contact WHERE id IN (?, ?, ?, ?)')->execute($testIds);
        $db->prepare('DELETE FROM personal WHERE id IN (?, ?, ?, ?)')->execute($testIds);
        $db->prepare('DELETE FROM account WHERE id IN (?, ?, ?, ?)')->execute($testIds);
    } catch (\Throwable) {
    }
    echo "❌ TEST FAILURE: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine() . "\n";
    exit(1);
}
