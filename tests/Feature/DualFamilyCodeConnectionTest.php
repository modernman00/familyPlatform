<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\controller\BaseController;
use App\controller\members\SettingController;
use App\controller\members\TagController;
use App\model\AllMembersData;
use App\model\Reel;
use App\services\FamilyMigrationService;
use App\services\FamilyRoundTableService;
use App\services\HashtagService;
use App\services\JudgeYommyTribunalService;
use App\services\MagicAuthService;
use PDO;
use PHPUnit\Framework\TestCase;
use Src\Db;

final class DualFamilyCodeConnectionTest extends TestCase
{
    private PDO $pdo;
    private string $suffix;
    private string $ajibikeId;
    private string $maritalCode;
    private string $birthCode;
    private string $margarethId;
    private string $akinduroId;
    private string $akinduroMaritalCode;
    private string $pendingId;
    private string $outsideId;
    private string $outsideCode;
    private int $testPostNo = 0;
    private int $testReelId = 0;
    private string $legacyUserId = '';
    private string $pendingOnlyId = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo = Db::connect2();
        $this->suffix = strtoupper(bin2hex(random_bytes(3)));

        $this->ajibikeId = 'DFC_AJI_' . $this->suffix;
        $this->maritalCode = 'OLAM' . $this->suffix;
        $this->birthCode = 'OLAB' . $this->suffix;

        $this->margarethId = 'DFC_MAR_' . $this->suffix;
        $this->akinduroId = 'DFC_AKI_' . $this->suffix;
        $this->akinduroMaritalCode = 'AKIN' . $this->suffix;
        $this->pendingId = 'DFC_PND_' . $this->suffix;
        $this->outsideId = 'DFC_OUT_' . $this->suffix;
        $this->outsideCode = 'OUTS' . $this->suffix;
        $this->legacyUserId = 'DFC_LEG_' . $this->suffix;
        $this->pendingOnlyId = 'DFC_PON_' . $this->suffix;

        $_SESSION = [
            'auth' => [
                'id' => $this->ajibikeId,
                'famCode' => $this->maritalCode,
                'email' => 'ajibike_' . strtolower($this->suffix) . '@test.local',
                'type' => 'member',
            ],
            'id' => $this->ajibikeId,
            'famCode' => $this->maritalCode,
            'famCodes' => [$this->maritalCode, $this->birthCode],
            'email' => 'ajibike_' . strtolower($this->suffix) . '@test.local',
        ];

        $insPersonal = $this->pdo->prepare(
            'INSERT INTO personal (id, firstName, lastName, famCode) VALUES (?, ?, ?, ?)'
        );
        $insPersonal->execute([$this->ajibikeId, 'Ajibike', 'Olaogun' . $this->suffix, $this->maritalCode]);
        $insPersonal->execute([$this->margarethId, 'Margareth', 'BirthKin' . $this->suffix, $this->birthCode]);
        $insPersonal->execute([$this->akinduroId, 'Dr', 'Akinduro' . $this->suffix, $this->akinduroMaritalCode]);
        $insPersonal->execute([$this->pendingId, 'Pending', 'Relative' . $this->suffix, $this->outsideCode]);
        $insPersonal->execute([$this->outsideId, 'Outside', 'Directory' . $this->suffix, $this->outsideCode]);

        $insUf = $this->pdo->prepare(
            'INSERT INTO user_families (user_id, family_code, role, status) VALUES (?, ?, ?, ?)'
        );
        $insUf->execute([$this->ajibikeId, $this->maritalCode, 'member', 'approved']);
        $insUf->execute([$this->ajibikeId, $this->birthCode, 'admin', 'approved']);
        $insUf->execute([$this->margarethId, $this->birthCode, 'member', 'approved']);
        $insUf->execute([$this->akinduroId, $this->akinduroMaritalCode, 'member', 'approved']);
        $insUf->execute([$this->akinduroId, $this->birthCode, 'member', 'approved']);
        $insUf->execute([$this->pendingId, $this->birthCode, 'member', 'pending']);
        $insUf->execute([$this->outsideId, $this->outsideCode, 'member', 'approved']);

        $insContact = $this->pdo->prepare(
            'INSERT INTO contact (id, email, country, mobile, show_my_profile) VALUES (?, ?, ?, ?, ?)'
        );
        $insContact->execute([$this->ajibikeId, 'ajibike_' . strtolower($this->suffix) . '@test.local', 'United Kingdom', '+447000000010', 'on']);
        $insContact->execute([$this->margarethId, 'margareth_' . strtolower($this->suffix) . '@test.local', 'United Kingdom', '+447000000011', 'on']);
        $insContact->execute([$this->akinduroId, 'akinduro_' . strtolower($this->suffix) . '@test.local', 'United Kingdom', '+447000000012', 'on']);
        $insContact->execute([$this->pendingId, 'pending_' . strtolower($this->suffix) . '@test.local', 'United Kingdom', '+447000000013', 'on']);
        $insContact->execute([$this->outsideId, 'outside_' . strtolower($this->suffix) . '@test.local', 'United Kingdom', '+447000000014', 'on']);
    }

    protected function tearDown(): void
    {
        $ids = [
            $this->ajibikeId,
            $this->margarethId,
            $this->akinduroId,
            $this->pendingId,
            $this->outsideId,
            $this->legacyUserId,
            $this->pendingOnlyId,
        ];

        $this->pdo->prepare('DELETE FROM family_dispute_statements WHERE user_id IN (?, ?, ?)')->execute([$this->ajibikeId, $this->margarethId, $this->akinduroId]);
        $this->pdo->prepare('DELETE FROM family_disputes WHERE famCode IN (?, ?)')->execute([$this->maritalCode, $this->birthCode]);
        $this->pdo->prepare('DELETE FROM family_hashtag_links WHERE family_code IN (?, ?)')->execute([$this->maritalCode, $this->birthCode]);
        $this->pdo->prepare('DELETE FROM family_hashtags WHERE family_code IN (?, ?)')->execute([$this->maritalCode, $this->birthCode]);

        if ($this->testPostNo > 0) {
            $this->pdo->prepare('DELETE FROM post_tags WHERE post_no = ?')->execute([$this->testPostNo]);
            $this->pdo->prepare('DELETE FROM post WHERE post_no = ?')->execute([$this->testPostNo]);
        }
        if ($this->testReelId > 0) {
            $this->pdo->prepare('DELETE FROM family_reel_comments WHERE reel_id = ?')->execute([$this->testReelId]);
            $this->pdo->prepare('DELETE FROM family_reel_reactions WHERE reel_id = ?')->execute([$this->testReelId]);
            $this->pdo->prepare('DELETE FROM family_reels WHERE id = ?')->execute([$this->testReelId]);
        }

        $this->pdo->prepare('DELETE FROM notification WHERE sender_id IN (?, ?, ?, ?, ?, ?, ?) OR receiver_id IN (?, ?, ?, ?, ?, ?, ?)')
            ->execute(array_merge($ids, $ids));
        $this->pdo->prepare('DELETE FROM magic_login_tokens WHERE user_id IN (?, ?, ?, ?, ?, ?, ?)')->execute($ids);
        $this->pdo->prepare('DELETE FROM family_migration_requests WHERE requester_id IN (?, ?, ?, ?, ?, ?, ?) OR target_user_id IN (?, ?, ?, ?, ?, ?, ?)')
            ->execute(array_merge($ids, $ids));

        $delContact = $this->pdo->prepare('DELETE FROM contact WHERE id IN (?, ?, ?, ?, ?, ?, ?)');
        $delContact->execute($ids);

        $delUf = $this->pdo->prepare('DELETE FROM user_families WHERE user_id IN (?, ?, ?, ?, ?, ?, ?)');
        $delUf->execute($ids);

        $delPersonal = $this->pdo->prepare('DELETE FROM personal WHERE id IN (?, ?, ?, ?, ?, ?, ?)');
        $delPersonal->execute($ids);

        $delAccount = $this->pdo->prepare('DELETE FROM account WHERE id IN (?, ?, ?, ?, ?, ?, ?)');
        $delAccount->execute($ids);

        $_SESSION = [];
        parent::tearDown();
    }

    public function testDualCodeMemberSeesApprovedBirthCodeRelativesAsSameFamily(): void
    {
        $model = new AllMembersData();
        $members = $model->getAllMembers($this->ajibikeId);

        $byId = [];
        foreach ($members as $row) {
            $byId[(string)($row['id'] ?? '')] = $row;
        }

        $this->assertArrayHasKey($this->margarethId, $byId, 'Margareth approved to birth code must appear in getAllMembers.');
        $this->assertSame('family', $byId[$this->margarethId]['relationType'] ?? '');
        $this->assertSame($this->birthCode, $byId[$this->margarethId]['famCode'] ?? '');

        $this->assertArrayHasKey($this->akinduroId, $byId, 'Dr Akinduro approved to birth code via user_families must appear in getAllMembers.');
        $this->assertSame('family', $byId[$this->akinduroId]['relationType'] ?? '');
        $this->assertSame($this->birthCode, $byId[$this->akinduroId]['famCode'] ?? '');
        $this->assertStringNotContainsString($this->akinduroMaritalCode, (string)json_encode($byId[$this->akinduroId]));

        $this->assertArrayNotHasKey($this->pendingId, $byId, 'Pending birth-code request must not appear as connected family.');
        $this->assertArrayNotHasKey($this->outsideId, $byId, 'Outside directory member must not appear in getAllMembers.');
    }

    public function testDualCodeBirthRelativesAreExcludedFromOutsideDirectoryAndClassifiedInSearch(): void
    {
        $model = new AllMembersData();

        $outsideDir = $model->getAllUsersData($this->ajibikeId, $this->maritalCode, 1000, 0);
        $outsideIds = array_column($outsideDir, 'id');

        $this->assertNotContains($this->margarethId, $outsideIds, 'Margareth must not be classified as outside directory.');
        $this->assertNotContains($this->akinduroId, $outsideIds, 'Dr Akinduro must not be classified as outside directory.');
        $this->assertContains($this->outsideId, $outsideIds, 'Unrelated directory member should still appear in getAllUsersData.');

        $searchAkinduro = $model->searchMembers($this->ajibikeId, $this->maritalCode, 'Akinduro' . $this->suffix, 30, 0);
        $this->assertCount(1, $searchAkinduro);
        $this->assertSame('family', $searchAkinduro[0]['relationType'] ?? '');
        $this->assertSame($this->birthCode, $searchAkinduro[0]['famCode'] ?? '');
        $this->assertStringNotContainsString($this->akinduroMaritalCode, (string)json_encode($searchAkinduro[0]));
    }

    public function testSessionCanViewMemberSupportsDualFamilyCodesAndRejectsPendingOrOutside(): void
    {
        $this->assertTrue(BaseController::sessionCanViewMember($this->margarethId, $this->birthCode));
        $this->assertTrue(BaseController::sessionCanViewMember($this->akinduroId, $this->akinduroMaritalCode));
        $this->assertFalse(BaseController::sessionCanViewMember($this->pendingId, $this->outsideCode));
        $this->assertFalse(BaseController::sessionCanViewMember($this->outsideId, $this->outsideCode));
    }

    public function testLegacyDualCodeKeepsMaritalCodeFirstAndRejectsPendingOnlyUsers(): void
    {
        // Legacy account: marital code ONLY in personal.famCode, birth code approved in user_families
        $this->pdo->prepare('INSERT INTO personal (id, firstName, lastName, famCode) VALUES (?, ?, ?, ?)')
            ->execute([$this->legacyUserId, 'Legacy', 'Dual' . $this->suffix, $this->maritalCode]);
        $this->pdo->prepare('INSERT INTO user_families (user_id, family_code, role, status) VALUES (?, ?, ?, ?)')
            ->execute([$this->legacyUserId, $this->birthCode, 'admin', 'approved']);

        $codes = BaseController::getUserFamilyCodes($this->legacyUserId, false);
        $this->assertSame([$this->maritalCode, $this->birthCode], $codes);

        $famCodeRes = AllMembersData::getFamCode($this->legacyUserId);
        $this->assertSame([$this->maritalCode, $this->birthCode], $famCodeRes['famCode'] ?? []);

        // Switch session to legacy user
        $_SESSION['id'] = $this->legacyUserId;
        $_SESSION['famCode'] = $this->maritalCode;
        $_SESSION['famCodes'] = [$this->maritalCode];

        $this->assertTrue(BaseController::sessionSharesFamily($this->maritalCode));
        $this->assertTrue(BaseController::sessionSharesFamily($this->birthCode));
        $this->assertTrue(BaseController::sessionCanViewMember($this->margarethId, $this->birthCode));
        $this->assertTrue(BaseController::sessionCanViewMember($this->akinduroId, $this->akinduroMaritalCode));

        $model = new AllMembersData();
        $members = $model->getAllMembers($this->legacyUserId);
        $memberIds = array_column($members, 'id');
        $this->assertContains($this->ajibikeId, $memberIds, 'Legacy dual-code user must still see marital-code members.');
        $this->assertContains($this->margarethId, $memberIds, 'Legacy dual-code user must see birth-code members.');
        $this->assertContains($this->akinduroId, $memberIds, 'Legacy dual-code user must see dual-code birth members.');

        // Pending-only user with personal.famCode set must STILL be isolated
        $this->pdo->prepare('INSERT INTO personal (id, firstName, lastName, famCode) VALUES (?, ?, ?, ?)')
            ->execute([$this->pendingOnlyId, 'PendingOnly', 'User' . $this->suffix, $this->birthCode]);
        $this->pdo->prepare('INSERT INTO user_families (user_id, family_code, role, status) VALUES (?, ?, ?, ?)')
            ->execute([$this->pendingOnlyId, $this->birthCode, 'member', 'pending']);

        $this->assertSame([], BaseController::getUserFamilyCodes($this->pendingOnlyId, false));
        $this->assertSame([], AllMembersData::getFamCode($this->pendingOnlyId)['famCode'] ?? []);

        $_SESSION['id'] = $this->pendingOnlyId;
        $_SESSION['famCode'] = $this->birthCode;
        $_SESSION['famCodes'] = [$this->birthCode];
        $this->assertFalse(BaseController::sessionSharesFamily($this->birthCode));
    }

    public function testSearchMembersMatchesBirthCodeStringWithoutLeakingUnsharedMaritalCode(): void
    {
        $model = new AllMembersData();
        $results = $model->searchMembers($this->ajibikeId, $this->maritalCode, $this->birthCode, 30, 0);
        $byId = [];
        foreach ($results as $row) {
            $byId[(string)($row['id'] ?? '')] = $row;
        }

        $this->assertArrayHasKey($this->margarethId, $byId);
        $this->assertArrayHasKey($this->akinduroId, $byId);
        $this->assertSame('family', $byId[$this->akinduroId]['relationType'] ?? '');
        $this->assertSame($this->birthCode, $byId[$this->akinduroId]['famCode'] ?? '');
        $this->assertStringNotContainsString($this->akinduroMaritalCode, (string)json_encode($byId[$this->akinduroId]));
    }

    public function testMagicAuthConsumeHydratesAllApprovedCodes(): void
    {
        $email = 'ajibike_' . strtolower($this->suffix) . '@test.local';
        $this->pdo->prepare(
            'INSERT INTO account (id, email, password, type, status, created_at) VALUES (?, ?, ?, ?, ?, NOW())'
        )->execute([$this->ajibikeId, $email, 'hashed_pw', 'member', 'approved']);

        $token = MagicAuthService::generateToken($this->ajibikeId, '/profilePage', 72);
        $_SESSION = [];
        $res = MagicAuthService::consume($token);

        $this->assertTrue($res['success']);
        $this->assertSame($this->maritalCode, $_SESSION['famCode'] ?? '');
        $this->assertSame([$this->maritalCode, $this->birthCode], $_SESSION['famCodes'] ?? []);
    }

    public function testTaggingReelsAndMigrationsSupportDualFamilyCodes(): void
    {
        // 1. TagController::syncPostTags allows tagging birth-code relatives
        $this->pdo->prepare(
            "INSERT INTO post (id, fullName, postFamCode, target_scope, postMessage, post_status) VALUES (?, ?, ?, 'all', ?, 'published')"
        )->execute([$this->ajibikeId, 'Ajibike Olaogun', $this->maritalCode, 'Birth family reunion ' . $this->suffix]);
        $this->testPostNo = (int)$this->pdo->lastInsertId();

        $tagged = TagController::syncPostTags(
            $this->testPostNo,
            $this->ajibikeId,
            [$this->margarethId, $this->akinduroId, $this->pendingId, $this->outsideId],
            $this->maritalCode
        );
        $taggedIds = array_column($tagged, 'user_id');
        $this->assertEqualsCanonicalizing([$this->margarethId, $this->akinduroId], $taggedIds);

        // 2. Reel::getReelsFeed surfaces birth-code reels to dual-code viewer
        $this->testReelId = Reel::createReel([
            'user_id' => $this->akinduroId,
            'famCode' => $this->birthCode,
            'caption' => 'Birth code reel ' . $this->suffix,
            'video_url' => 'https://www.w3schools.com/html/mov_bbb.mp4',
            'thumbnail_url' => 'https://example.com/thumb.jpg',
            'aspect_ratio' => '9:16',
            'category' => 'milestone',
            'music_title' => 'Test Track',
        ]);
        $feed = Reel::getReelsFeed($this->ajibikeId, $this->maritalCode, 20, 0);
        $reelIds = array_map(static fn (array $r): int => (int)($r['id'] ?? 0), $feed);
        $this->assertContains($this->testReelId, $reelIds);

        // 3. FamilyMigrationService::getPendingMigrationsForUser surfaces birth-code requests
        $this->pdo->prepare(
            'INSERT INTO account (id, email, password, type, status, created_at) VALUES (?, ?, ?, ?, ?, NOW())'
        )->execute([$this->outsideId, 'outside_' . strtolower($this->suffix) . '@test.local', 'hashed_pw', 'member', 'approved']);

        $migSvc = new FamilyMigrationService($this->pdo);
        $migRes = $migSvc->createRequest($this->outsideId, $this->birthCode, $this->margarethId, 'Request to join birth code');
        $this->assertTrue($migRes['success'], (string)($migRes['message'] ?? ''));

        $pending = $migSvc->getPendingMigrationsForUser($this->ajibikeId, $this->maritalCode);
        $migIds = array_map(static fn (array $r): int => (int)($r['id'] ?? 0), $pending['incomingRequests']);
        $this->assertContains((int)$migRes['migration_id'], $migIds);
    }

    public function testBucketAAggregatedHashtagsAndBucketBActiveSwitcherAndRosterHelper(): void
    {
        // 1. Central roster helper returns Ajibike (dual-code), Margareth, and Dr Akinduro for birth code
        $birthRoster = BaseController::getApprovedMembersForFamilyCode($this->birthCode);
        $birthRosterIds = array_column($birthRoster, 'id');
        $this->assertContains($this->ajibikeId, $birthRosterIds);
        $this->assertContains($this->margarethId, $birthRosterIds);
        $this->assertContains($this->akinduroId, $birthRosterIds);
        $this->assertNotContains($this->pendingId, $birthRosterIds);
        $this->assertNotContains($this->outsideId, $birthRosterIds);

        // Excluding current user works
        $filteredRoster = BaseController::getApprovedMembersForFamilyCode($this->birthCode, $this->ajibikeId);
        $this->assertNotContains($this->ajibikeId, array_column($filteredRoster, 'id'));

        // 2. Active Bucket B switcher validates approved membership and preserves primary $_SESSION['famCode']
        $this->assertSame($this->maritalCode, BaseController::getActiveFamilyCode($this->ajibikeId));
        $this->assertTrue(BaseController::setActiveFamilyCode($this->birthCode, $this->ajibikeId));
        $this->assertSame($this->birthCode, BaseController::getActiveFamilyCode($this->ajibikeId));
        $this->assertSame($this->maritalCode, $_SESSION['famCode']);
        $this->assertFalse(BaseController::setActiveFamilyCode($this->outsideCode, $this->ajibikeId));
        $this->assertSame($this->birthCode, BaseController::getActiveFamilyCode($this->ajibikeId));

        // 3. Bucket A Hashtags aggregate across both marital and birth codes
        $this->pdo->prepare(
            "INSERT INTO post (id, fullName, postFamCode, target_scope, postMessage, post_status) VALUES (?, ?, ?, 'all', ?, 'published')"
        )->execute([$this->margarethId, 'Margareth BirthKin', $this->birthCode, 'Celebrating #BirthReunion' . $this->suffix]);
        $this->testPostNo = (int)$this->pdo->lastInsertId();

        HashtagService::syncHashtags($this->birthCode, 'post', $this->testPostNo, $this->margarethId, 'Celebrating #BirthReunion' . $this->suffix);

        $trending = HashtagService::getTrendingHashtags([$this->maritalCode, $this->birthCode], 10);
        $tags = array_column($trending, 'tag');
        $expectedTag = strtolower('BirthReunion' . $this->suffix);
        $this->assertContains($expectedTag, $tags);

        $stream = HashtagService::getTagStream([$this->maritalCode, $this->birthCode], $expectedTag, 10, 0);
        $this->assertSame(1, $stream['count']);
        $this->assertCount(1, $stream['items']);
    }

    public function testRoundTableTribunalAndSwitchActiveEndpointRespectDualCodesAndCsrfBola(): void
    {
        // 1. RoundTable dispute creation & statement submission in birthCode by dual-code Ajibike
        $rt = new FamilyRoundTableService();
        $rtRes = $rt->fileDispute(
            famCode: $this->birthCode,
            initiatorId: $this->ajibikeId,
            isThirdParty: false,
            partyAId: $this->ajibikeId,
            partyBId: $this->margarethId,
            witnessIds: [$this->akinduroId],
            title: 'Birth Reunion Venue ' . $this->suffix,
            category: 'Family Gatherings',
            grievance: 'Coordinating venue for birth family gathering.'
        );
        $this->assertTrue($rtRes['success'] ?? false, (string)($rtRes['error'] ?? ''));

        // Dual-code Ajibike can submit a statement as a relative on another birth-code dispute
        $rtRes2 = $rt->fileDispute(
            famCode: $this->birthCode,
            initiatorId: $this->margarethId,
            isThirdParty: false,
            partyAId: $this->margarethId,
            partyBId: $this->akinduroId,
            witnessIds: [],
            title: 'Birth Elder Schedule ' . $this->suffix,
            category: 'Family Gatherings',
            grievance: 'Coordinating schedule.'
        );
        $this->assertTrue($rtRes2['success'] ?? false, (string)($rtRes2['error'] ?? ''));
        $stmtRes = $rt->submitStatement((string)$rtRes2['dispute_id'], $this->ajibikeId, 'Happy to help coordinate.', $this->birthCode);
        $this->assertTrue($stmtRes['success'] ?? false, (string)($stmtRes['error'] ?? ''));

        // 2. Judge Yommy Tribunal allows dual-code Ajibike in birthCode
        $yommy = new JudgeYommyTribunalService();
        $yRes = $yommy->fileDispute(
            famCode: $this->birthCode,
            initiatorId: $this->ajibikeId,
            isThirdParty: false,
            partyAId: $this->ajibikeId,
            partyBId: $this->akinduroId,
            witnessIds: [$this->margarethId],
            title: 'Birth Heritage Allocation ' . $this->suffix,
            category: 'Heritage',
            grievance: 'Allocating archive duties.'
        );
        $this->assertTrue($yRes['success'] ?? false, (string)($yRes['error'] ?? ''));

        // 3. SettingController::switchActiveFamilyCode enforces CSRF + BOLA + 200 success
        $_SESSION['token'] = 'csrf_test_' . $this->suffix;
        $controller = new SettingController();

        // Missing CSRF -> 403
        $_SERVER['HTTP_X_CSRF_TOKEN'] = 'wrong_token';
        $_POST['family_code'] = $this->birthCode;
        ob_start();
        $controller->switchActiveFamilyCode();
        $out1 = json_decode((string)ob_get_clean(), true);
        $this->assertSame('error', $out1['status'] ?? '');

        // Valid CSRF but unheld outsideCode -> 403 BOLA blocked
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $_SESSION['token'];
        $_POST['family_code'] = $this->outsideCode;
        ob_start();
        $controller->switchActiveFamilyCode();
        $out2 = json_decode((string)ob_get_clean(), true);
        $this->assertSame('error', $out2['status'] ?? '');

        // Valid CSRF + held birthCode -> 200 success
        $_POST['family_code'] = $this->birthCode;
        ob_start();
        $controller->switchActiveFamilyCode();
        $out3 = json_decode((string)ob_get_clean(), true);
        $this->assertSame('success', $out3['status'] ?? '');
        $this->assertSame($this->birthCode, $out3['activeFamCode'] ?? '');

        unset($_SERVER['HTTP_X_CSRF_TOKEN'], $_POST['family_code']);
    }

    public function testRevokedBirthCodeSessionIsNotTrustedAndSoftDeletedExcluded(): void
    {
        // 1. Simulate Dr Akinduro having stale BIRTH_CODE in $_SESSION['famCodes'] after removal from user_families
        $this->pdo->prepare('DELETE FROM user_families WHERE user_id = ? AND family_code = ?')
            ->execute([$this->akinduroId, $this->birthCode]);

        $_SESSION['id'] = $this->akinduroId;
        $_SESSION['famCode'] = $this->akinduroMaritalCode;
        $_SESSION['famCodes'] = [$this->akinduroMaritalCode, $this->birthCode];

        $this->assertSame([$this->akinduroMaritalCode], BaseController::getUserFamilyCodes($this->akinduroId, true));
        $this->assertFalse(BaseController::sessionSharesFamily($this->birthCode));
        $this->assertTrue(BaseController::sessionSharesFamily($this->akinduroMaritalCode));

        // 2. Reel::getReelsFeed must not trust an unshared $famCode passed by caller
        $this->testReelId = Reel::createReel([
            'user_id' => $this->ajibikeId,
            'famCode' => $this->birthCode,
            'caption' => 'Revoked check reel ' . $this->suffix,
            'video_url' => 'https://www.w3schools.com/html/mov_bbb.mp4',
            'thumbnail_url' => 'https://example.com/thumb.jpg',
            'aspect_ratio' => '9:16',
            'category' => 'milestone',
            'music_title' => 'Test Track',
        ]);
        $feed = Reel::getReelsFeed($this->akinduroId, $this->birthCode, 20, 0);
        $reelIds = array_map(static fn (array $r): int => (int)($r['id'] ?? 0), $feed);
        $this->assertNotContains($this->testReelId, $reelIds);

        // 3. Soft-deleted member must not appear in getAllMembers
        $this->pdo->prepare('UPDATE personal SET deleted_at = NOW() WHERE id = ?')->execute([$this->margarethId]);
        $members = (new AllMembersData())->getAllMembers($this->ajibikeId);
        $memberIds = array_column($members, 'id');
        $this->assertNotContains($this->margarethId, $memberIds);
    }
}
