<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

echo "=================================================================\n";
echo "🛡️  VERIFY SIGNED-IN AUDIT FIXES SUITE\n";
echo "=================================================================\n\n";

// 1. Login::selectBestAccountRow() disambiguates duplicate email accounts
echo "[TEST 1] Login::selectBestAccountRow() prefers active non-TEST account...\n";
$pwHash = password_hash('SecretPass123!', PASSWORD_BCRYPT);
$wrongHash = password_hash('OtherPass456!', PASSWORD_BCRYPT);

$rows = [
    [
        'id' => '999TEST',
        'email' => 'retailwally@gmail.com',
        'password' => $pwHash,
        'status' => 'approved',
        'p_first_name' => 'TEST',
        'p_last_name' => 'TEST',
        'p_fam_code' => 'TES356',
    ],
    [
        'id' => '318422WALLY',
        'email' => 'retailwally@gmail.com',
        'password' => $pwHash,
        'status' => 'approved',
        'p_first_name' => 'Wally',
        'p_last_name' => 'Olaogun',
        'p_fam_code' => 'OLA001',
    ],
    [
        'id' => '888SUSP',
        'email' => 'retailwally@gmail.com',
        'password' => $wrongHash,
        'status' => 'suspended',
        'p_first_name' => 'Suspended',
        'p_last_name' => 'User',
        'p_fam_code' => 'OLA001',
    ],
    [
        'id' => '777DEL',
        'email' => 'retailwally@gmail.com',
        'password' => $pwHash,
        'status' => 'approved',
        'deleted_at' => '2026-12-01 00:00:00',
        'p_first_name' => 'Active',
        'p_last_name' => 'Deleted',
        'p_fam_code' => 'OLA001',
    ],
];

$best = \App\controller\login\Login::selectBestAccountRow($rows, 'SecretPass123!');
if (!is_array($best) || ($best['id'] ?? '') !== '318422WALLY') {
    echo "  ❌ FAILED: Expected 318422WALLY, got " . var_export($best['id'] ?? null, true) . "\n";
    exit(1);
}
if (\App\controller\login\Login::selectBestAccountRow($rows, 'WrongPassword') !== null) {
    echo "  ❌ FAILED: Wrong password should return null\n";
    exit(1);
}
echo "  ✅ PASSED: Duplicate email disambiguation selects 318422WALLY and rejects wrong password.\n\n";

// 2. RegisterTableData defaults to private-by-default
echo "[TEST 2] RegisterTableData defaults to Family Only / show_my_profile = off...\n";
$regData = \App\model\RegisterTableData::createRegisterTable([
    'firstName' => 'Ada',
    'lastName' => 'Lovelace',
    'email' => 'ada@example.co.uk',
    'password' => 'StrongPass123!',
    'id' => '123ADA',
]);
$contactRow = $regData['contact'] ?? [];
if (($contactRow['profile_visibility'] ?? '') !== 'Family Only' || ($contactRow['show_my_profile'] ?? '') !== 'off') {
    echo "  ❌ FAILED: Expected Family Only / off, got " . var_export($contactRow, true) . "\n";
    exit(1);
}
echo "  ✅ PASSED: New registrations default to Family Only and show_my_profile = off.\n\n";

// 3. AllMembersData SQL does not expose email/mobile or search by email
echo "[TEST 3] AllMembersData directory SQL redacts email/mobile and enforces opt-in...\n";
$allMembersCode = file_get_contents(__DIR__ . '/../app/model/AllMembersData.php');
if (!is_string($allMembersCode)) {
    echo "  ❌ FAILED: Could not read AllMembersData.php\n";
    exit(1);
}
if (str_contains($allMembersCode, "COALESCE(c.email, acc.email, '') AS email")) {
    echo "  ❌ FAILED: AllMembersData.php still selects c.email/acc.email in directory!\n";
    exit(1);
}
if (str_contains($allMembersCode, 'c.email LIKE :search_email')) {
    echo "  ❌ FAILED: AllMembersData.php still allows email enumeration in searchMembers!\n";
    exit(1);
}
if (!str_contains($allMembersCode, "LOWER(TRIM(COALESCE(c.show_my_profile, 'off'))) = 'on'")) {
    echo "  ❌ FAILED: AllMembersData.php does not enforce opt-in show_my_profile = 'on'!\n";
    exit(1);
}
echo "  ✅ PASSED: Directory SQL redacts email/mobile and enforces opt-in Public visibility.\n\n";

// 4. Playbook, Privacy, Terms, Footer, Homepage, showMembers, Blog, OmniSearch checks
echo "[TEST 4] Checking public pages, Playbook, Privacy, Terms, Blog, and OmniSearch...\n";
$playbook = (string) file_get_contents(__DIR__ . '/../resources/views/playbook.blade.php');
foreach (['Standard 19', 'Noah Brooks', 'HMAC-SHA256', 'HMAC VERIFIED', '01b0c1c5ca6e0bb9', 'PUBLIC BY DEFAULT', 'K-Factor'] as $forbidden) {
    if (str_contains($playbook, $forbidden)) {
        echo "  ❌ FAILED: playbook.blade.php still contains '{$forbidden}'\n";
        exit(1);
    }
}
if (!str_contains($playbook, 'PRIVATE BY DEFAULT')) {
    echo "  ❌ FAILED: playbook.blade.php missing 'PRIVATE BY DEFAULT'\n";
    exit(1);
}

$howToUse = (string) file_get_contents(__DIR__ . '/../resources/views/howToUse.blade.php');
if (!str_contains($howToUse, '13 or over') || !str_contains($howToUse, 'completely free')) {
    echo "  ❌ FAILED: howToUse.blade.php missing 13+ age rule or free pricing summary\n";
    exit(1);
}

$privacy = (string) file_get_contents(__DIR__ . '/../resources/views/privacy.blade.php');
if (str_contains($privacy, 'Our Family Network') || !str_contains($privacy, 'UK GDPR') || !str_contains($privacy, 'Data Protection Act 2018')) {
    echo "  ❌ FAILED: privacy.blade.php failed UK GDPR / operator check\n";
    exit(1);
}

$terms = (string) file_get_contents(__DIR__ . '/../resources/views/termOfUse.blade.php');
if (str_contains($terms, 'Our Family Network') || str_contains($terms, '18 years of age or older') || !str_contains($terms, '13 years of age')) {
    echo "  ❌ FAILED: termOfUse.blade.php failed 13+ / operator consistency check\n";
    exit(1);
}

$showMembers = (string) file_get_contents(__DIR__ . '/../resources/views/member/showMembers.blade.php');
if (str_contains($showMembers, 'id="memberCountDisplay">0<') || str_contains($showMembers, 'id="memberCount">0<')) {
    echo "  ❌ FAILED: showMembers.blade.php still flashes hardcoded '0'\n";
    exit(1);
}

$seedBlogs = (string) file_get_contents(__DIR__ . '/../scripts/seed_blogs.php');
for ($i = 1; $i <= 10; $i++) {
    if (!str_contains($seedBlogs, "<h2>{$i}.")) {
        echo "  ❌ FAILED: seed_blogs.php grandparents article missing section {$i}\n";
        exit(1);
    }
}

$omni = new \App\services\OmniSearchService(\Src\Db::connect2());
$catalog = $omni->getActionCatalog('318422WALLY', 'OLA001');
$hasPricing = false;
foreach ($catalog as $item) {
    if (($item['id'] ?? '') === 'act_pricing_free' && in_array('pricing', $item['keywords'] ?? [], true)) {
        $hasPricing = true;
        break;
    }
}
if (!$hasPricing) {
    echo "  ❌ FAILED: OmniSearchService missing pricing entry\n";
    exit(1);
}
echo "  ✅ PASSED: All public policy, Playbook, Blog, showMembers, and OmniSearch assertions passed.\n\n";

echo "ALL SIGNED-IN AUDIT FIX CHECKS PASSED ✅\n";
