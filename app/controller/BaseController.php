<?php

declare(strict_types=1);

namespace App\controller;

use App\model\{ SingleCustomerData, };
use Src\{SelectFn, Utility};
use Src\Db;
use Src\Exceptions\NotFoundException;
use Src\functionality\{ SignIn, };

class BaseController
{
    // use construct to check if user is logged in
    public function __construct()
    {
        // Centralized auth: if session is already active via RouteDispatch or login, use it directly
        if (!empty($_SESSION['id'])) {
            if (empty($_SESSION['famCode'])) {
                $query = "SELECT famCode FROM personal WHERE id = ?";
                $stmt = Db::connect2()->prepare($query);
                $stmt->execute([$_SESSION['id']]);
                $_SESSION['famCode'] = (string) $stmt->fetchColumn();
            }
            self::followFamilyCodeRename();
            return;
        }

        $VerifyJWT = SignIn::verify();
        if (!\is_array($VerifyJWT) || empty($VerifyJWT['id'])) {
            throw new NotFoundException('Error Request_2');
        }
        $id = checkInput($VerifyJWT['id']);

        $_SESSION['id'] = $id;
        $query = "SELECT famCode FROM personal WHERE id = ?";
        $stmt = Db::connect2()->prepare($query);
        $stmt->execute([$id]);
        $famCode = (string) $stmt->fetchColumn();
        $_SESSION['famCode'] = $famCode;
    }
    /**
     * RFC-0005: a renamed family code changes for every member, but their live session still holds the
     * old one. At most every 30s per session, follow the alias to the current code.
     */
    private static function followFamilyCodeRename(): void
    {
        $current = (string) ($_SESSION['famCode'] ?? '');
        if ($current === '' || (int) ($_SESSION['famCodeAliasCheckedAt'] ?? 0) > time() - 30) {
            return;
        }
        $_SESSION['famCodeAliasCheckedAt'] = time();
        try {
            $live = \App\services\FamilyCodeRenameService::resolveAlias(Db::connect2(), $current);
            $was = strtoupper(trim(str_replace('#', '', $current)));
            if ($live !== '' && $live !== $was) {
                $_SESSION['famCode'] = $live;
                // famCodes is a string at login and an array after a migration; keep both in step.
                $codes = $_SESSION['famCodes'] ?? null;
                if (is_string($codes) && strtoupper(trim(str_replace('#', '', $codes))) === $was) {
                    $_SESSION['famCodes'] = $live;
                } elseif (is_array($codes)) {
                    $_SESSION['famCodes'] = array_values(array_unique(array_map(
                        static fn($c) => is_string($c) && strtoupper(trim(str_replace('#', '', $c))) === $was ? $live : $c,
                        $codes
                    )));
                }
            }
        } catch (\Throwable) {
            // never block a request on the alias lookup
        }
    }

    public static function viewWithCsp(string $view, array $data = []): void
    {
        $resolvedNonce = function_exists('csp_nonce')
            ? csp_nonce(isset($data['nonce']) && is_string($data['nonce']) ? $data['nonce'] : null)
            : (defined('CSP_NONCE') ? (string) CSP_NONCE : '');
        if ($resolvedNonce !== '') {
            $data['nonce'] = $resolvedNonce;
            if (!isset($data['csp_nonce']) || $data['csp_nonce'] === '') {
                $data['csp_nonce'] = $resolvedNonce;
            }
        }
        Utility::view($view, $data);
    }

    /**
     * Defensively validate CSRF token across headers, JSON payloads, and form posts.
     *
     * @param array<string, mixed>|null $payload Optional parsed JSON body or form input.
     * @throws \Src\Exceptions\UnauthorisedException If token is missing or invalid.
     */
    public static function validateCsrf(?array $payload = null): void
    {
        $sessionToken = (string) ($_SESSION['token'] ?? '');
        $cookieToken = isset($_COOKIE['XSRF-TOKEN']) && is_string($_COOKIE['XSRF-TOKEN'])
            ? rawurldecode($_COOKIE['XSRF-TOKEN'])
            : '';

        // Re-anchor session token from a valid 64-hex XSRF-TOKEN cookie if PHP session storage was evicted;
        // client must still present a matching explicit header or body token (never trust $_COOKIE alone).
        if ($sessionToken === '' && $cookieToken !== '' && preg_match('/^[0-9a-f]{64}$/Di', $cookieToken)) {
            $sessionToken = strtolower($cookieToken);
            $_SESSION['token'] = $sessionToken;
        }

        if ($sessionToken === '') {
            throw new \Src\Exceptions\UnauthorisedException('We are not familiar with the nature of your activities.');
        }

        $headerToken = (string) ($_SERVER['HTTP_X_XSRF_TOKEN'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_SERVER['HTTP_CSRF_TOKEN'] ?? '');
        if ($headerToken === '' && function_exists('getallheaders')) {
            $headers = getallheaders();
            $headerToken = (string) ($headers['X-XSRF-TOKEN'] ?? $headers['X-CSRF-TOKEN'] ?? $headers['X-XSRF-Token'] ?? $headers['X-CSRF-Token'] ?? $headers['x-xsrf-token'] ?? $headers['x-csrf-token'] ?? '');
        }

        if ($payload === null && empty($_POST['token']) && empty($_POST['_token']) && empty($_POST['csrf_token'])) {
            $rawInput = file_get_contents('php://input');
            if (is_string($rawInput) && $rawInput !== '') {
                $decodedInput = json_decode($rawInput, true);
                if (is_array($decodedInput)) {
                    $payload = $decodedInput;
                }
            }
        }

        $bodyCandidates = [
            $payload['token'] ?? null,
            $payload['_token'] ?? null,
            $payload['csrf_token'] ?? null,
            $_POST['token'] ?? null,
            $_POST['_token'] ?? null,
            $_POST['csrf_token'] ?? null,
        ];

        $isValid = false;
        if ($headerToken !== '') {
            $isValid = hash_equals($sessionToken, $headerToken) || hash_equals($sessionToken, urldecode($headerToken));
        }
        if (!$isValid) {
            foreach ($bodyCandidates as $candidate) {
                if (is_string($candidate) && $candidate !== '') {
                    if (hash_equals($sessionToken, $candidate) || hash_equals($sessionToken, urldecode($candidate))) {
                        $isValid = true;
                        break;
                    }
                }
            }
        }

        if (!$isValid) {
            \Src\CheckToken::tokenCheck();
        }
    }

    /**
     * Silently and defensively rehydrates the PHP session from a valid auth cookie
     * if the session was flushed by PHP's garbage collector or closed browser tabs.
     * Ported from PartyPlatform with Silas's token_version validation guard.
     */
    public static function rehydrateSession(): void
    {
        if (!empty($_SESSION['id']) && (!empty($_SESSION['auth']['identifyCust']) || !empty($_SESSION['loggedIn']))) {
            return; // Session is already hot and valid
        }

        $tokenName = $_ENV['COOKIE_TOKEN_LOGIN'] ?? 'familyCookie';
        $token = $_COOKIE[$tokenName] ?? '';
        if (empty($token) || !is_string($token)) {
            return;
        }

        try {
            $jwtKey = (string) ($_ENV['JWT_KEY'] ?? $_ENV['JWT_TOKEN'] ?? '');
            if (!class_exists('\Firebase\JWT\JWT') || empty($jwtKey)) {
                return;
            }

            try {
                $decoded = \Firebase\JWT\JWT::decode($token, new \Firebase\JWT\Key($jwtKey, 'HS256'));
            } catch (\Throwable $e) {
                if (!empty($_ENV['JWT_KEY_PREVIOUS'])) {
                    $decoded = \Firebase\JWT\JWT::decode($token, new \Firebase\JWT\Key((string) $_ENV['JWT_KEY_PREVIOUS'], 'HS256'));
                } else {
                    throw $e;
                }
            }

            $userData = (array) ($decoded->data ?? []);
            $tokenRole = (string) ($decoded->role ?? $userData['role'] ?? 'users');
            $tokenIat = isset($decoded->iat) && is_numeric($decoded->iat) ? (int) $decoded->iat : 0;
            $tokenExp = isset($decoded->exp) && is_numeric($decoded->exp) ? (int) $decoded->exp : 0;
            $configuredLoginTtl = (int) ($_ENV['COOKIE_EXPIRE'] ?? 2592000);

            // Reject password-recovery JWTs (auth_forgot) or tokens containing a raw password hash
            if (
                $tokenRole === 'password_recovery'
                || array_key_exists('password', $userData)
                || ($tokenIat > 0 && $tokenExp > 0 && ($tokenExp - $tokenIat) <= 900 && $configuredLoginTtl > 900)
            ) {
                throw new \Exception("Invalid token purpose for login rehydration");
            }

            $userId = (string) ($userData['id'] ?? $decoded->sub ?? '');
            $tokenVersion = (int) ($userData['token_version'] ?? $decoded->token_version ?? 1);

            if (empty($userId)) {
                return;
            }

            // Silas Guard: Verify token_version against account table to prevent revoked sessions
            $rawTable = (string) ($_ENV['DB_TABLE_LOGIN'] ?? 'account');
            $dbTable = in_array($rawTable, ['account', 'users', 'login'], true) ? $rawTable : 'account';
            $sqlAccount = sprintf('SELECT token_version, type, email, status FROM `%s` WHERE id = ? LIMIT 1', $dbTable);

            try {
                $stmt = Db::connect2()->prepare($sqlAccount);
                $stmt->execute([$userId]);
                $accountRow = $stmt->fetch(\PDO::FETCH_ASSOC);
            } catch (\PDOException $pdoEx) {
                error_log('rehydrateSession transient DB error: ' . $pdoEx->getMessage());
                return;
            }

            if (!$accountRow) {
                throw new \Exception("Account no longer exists");
            }

            $acctStatus = strtolower(trim((string) ($accountRow['status'] ?? '')));
            if (in_array($acctStatus, ['suspended', 'banned', 'rejected', 'disabled', 'erased'], true)) {
                throw new \Exception("Account is not active");
            }

            if (isset($accountRow['token_version']) && (int) $accountRow['token_version'] !== $tokenVersion) {
                throw new \Exception("Session revoked: token_version mismatch");
            }

            $_SESSION['id'] = $userId;
            $_SESSION['manager_id'] = $userId;
            $_SESSION['auth'] = [
                'identifyCust' => $userId,
                'email' => (string) ($userData['email'] ?? $accountRow['email'] ?? ''),
                'codeVerified' => true,
                'codeVerified_ts' => time(),
                'flow' => 'authenticated',
                'type' => (string) ($userData['type'] ?? $accountRow['type'] ?? 'user'),
            ];
            $_SESSION['user'] = $userData;
            $_SESSION['user_id'] = $userId;
            $_SESSION['loggedIn'] = true;

            // Also hydrate famCode if empty (non-fatal on transient DB error)
            if (empty($_SESSION['famCode'])) {
                try {
                    $pStmt = Db::connect2()->prepare("SELECT famCode FROM personal WHERE id = ? LIMIT 1");
                    $pStmt->execute([$userId]);
                    $famCode = $pStmt->fetchColumn();
                    if ($famCode) {
                        $_SESSION['famCode'] = (string) $famCode;
                    }
                } catch (\PDOException $e) {
                    error_log('rehydrateSession famCode lookup skipped: ' . $e->getMessage());
                }
            }
        } catch (\Throwable $e) {
            error_log('rehydrateSession cleared invalid auth cookie: ' . $e->getMessage());
            // Invalid, expired, revoked, or tampered token: clear the dead cookie (host-only + legacy domain)
            $isHttps = (isset($_SERVER['HTTPS']) && ($_SERVER['HTTPS'] === 'on' || $_SERVER['HTTPS'] === 1)) ||
                (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
            $appEnv = strtolower((string) ($_ENV['APP_ENV'] ?? 'production'));
            $secure = !in_array($appEnv, ['local', 'development'], true) && $isHttps;
            if (!headers_sent()) {
                $clearOpts = [
                    'expires' => time() - 3600,
                    'path' => '/',
                    'secure' => $secure,
                    'httponly' => true,
                    'samesite' => 'Lax',
                ];
                setcookie($tokenName, '', $clearOpts);

                $cookieDomain = trim((string) ($_ENV['COOKIE_DOMAIN'] ?? ''));
                if ($cookieDomain === '') {
                    $parsedHost = parse_url((string) ($_ENV['APP_URL'] ?? ''), PHP_URL_HOST);
                    $cookieDomain = is_string($parsedHost) ? trim($parsedHost) : '';
                }
                if ($cookieDomain !== '') {
                    $clearOpts['domain'] = $cookieDomain;
                    setcookie($tokenName, '', $clearOpts);
                }
            }
        }
    }

    public static function membersData(): array
    {
        $id = checkInput($_SESSION['id']);
        $id = is_string($id) ? $id : '';
        $setData = new SingleCustomerData;
        $table = ['personal', 'contact', 'otherFamily', 'post', 'profilePics', 'work'];

        $memberData = $setData->getCustomerData($id, $table);
        if (!$memberData || !is_array($memberData) || empty($memberData['famCode']) || empty($memberData['firstName']) || empty($memberData['lastName'])) {
            throw new NotFoundException('Unauthorized: No Data Found');
        }

        sessSetMany([
            'famCode' => $memberData['famCode'],
            'fullName' => $memberData['firstName'] . ' ' . $memberData['lastName']
        ]);
        $memberData['id'] = $id;
        return self::formatPerson($memberData);
    }

    public static function fetchRelationsData(string $id, string $table, string $who): ?array
{
    $data = [];
    $seen = [];

    $otherFamily = SelectFn::selectAllRowsById($table, 'id', $id) ?? [];
    if (empty($otherFamily)) {
        return null;
    }

    foreach ($otherFamily as $row) {

        $email  = $row["{$who}_email"]  ?? '';
        $mobile = $row["{$who}_mobile"] ?? '';

        // 1) Try by email
        $fetchId = [];
        if ($email !== '') {
            $fetchId = SelectFn::selectAllRowsById('contact', 'email', $email) ?? [];
        }

        // 2) If not found by email, try by mobile
        if (empty($fetchId) && $mobile !== '') {
            $fetchId = SelectFn::selectAllRowsById('contact', 'mobile', $mobile) ?? [];
        }

        // 3) If found in contact table, pull full member data
        if (!empty($fetchId)) {
            foreach ($fetchId as $getData) {
                $relId = $getData['id'] ?? null;
                if (!$relId) {
                    continue;
                }

                // ✅ don't return the same person as their own sibling/child/etc
                if ($relId === $id) {
                    continue;
                }

                // ✅ dedupe (same relative found twice)
                if (isset($seen[$relId])) {
                    continue;
                }
                $seen[$relId] = true;

                $fullData = BaseController::findMemberById($relId);

                if (isset($fullData['gender'])) {
                    $fullData['relationship'] = self::resolveRelationship($who, $fullData['gender']);
                }

                $data[] = $fullData;
            }

            continue;
        }

        // 4) Fallback (not linked)
        $relationship = self::resolveRelationship($who, $row["{$who}_gender"] ?? '');

        $sex = (($row["{$who}_gender"] ?? '') === 'Male' || $who === 'father')
            ? 'avatarM.png'
            : 'avatarF.png';

        $data[] = [
            'fullName'     => $row["{$who}_name"] ?? '',
            'email'        => $email,
            'mobile'       => $mobile,
            'linked'       => $row["{$who}_linked"] ?? '',
            'relationship' => $relationship,
            'gender'       => $row["{$who}_gender"] ?? '',
            'img'          => "/resources/images/profile/$sex",
        ];
    }

    return $data;
}




    /**
     * @param array|null|string $id
     */
    public static function findMemberById(array|string|null $id): array
    {
        $setData = new SingleCustomerData;
        $table = ['personal', 'contact', 'otherFamily', 'post', 'profilePics', 'work'];

        $idString = is_string($id) ? $id : '';
        $memberData = $setData->getCustomerData($idString, $table);
        if (!$memberData || !is_array($memberData) || empty($memberData['famCode']) || empty($memberData['firstName']) || empty($memberData['lastName'])) {
            throw new NotFoundException('Unauthorized: No Data Found');
        }

        return self::formatPerson($memberData);
    }

    public static function returnId(): array|string|null
    {
        return checkInput($_SESSION['id']);
    }

    /**
     * True when the logged-in session belongs to $famCode — checked against the
     * session ('famCode' / 'famCodes') and, authoritatively, the user_families
     * table. Used to family-scope profile and family-tree views so a member
     * cannot enumerate other families' data by walking ids (IDOR).
     */
    public static function sessionSharesFamily(string $famCode): bool
    {
        $normFamCode = self::normaliseFamilyCode($famCode);
        if ($normFamCode === '') {
            return false;
        }

        $sessionId = isset($_SESSION['id']) && is_scalar($_SESSION['id']) ? trim((string) $_SESSION['id']) : '';
        if ($sessionId !== '') {
            return in_array($normFamCode, self::getUserFamilyCodes($sessionId, true), true);
        }

        if (!empty($_SESSION['is_pending_approval'])) {
            return false;
        }

        $sessionCodes = [];
        if (!empty($_SESSION['famCode']) && is_string($_SESSION['famCode'])) {
            $sessionCodes[] = self::normaliseFamilyCode($_SESSION['famCode']);
        }
        $many = $_SESSION['famCodes'] ?? [];
        if (is_string($many)) {
            $many = [$many];
        }
        if (is_array($many)) {
            foreach ($many as $fc) {
                if (is_string($fc) && trim($fc) !== '') {
                    $sessionCodes[] = self::normaliseFamilyCode($fc);
                }
            }
        }

        return in_array($normFamCode, $sessionCodes, true);
    }

    /**
     * Whether the current session may view member $memberId's profile / tree.
     * Mirrors the directory-search visibility rule (AllMembersData::searchMembers):
     * your own record, a shared family, or an approved connection either way.
     */
    public static function sessionCanViewMember(string $memberId, string $memberFamCode): bool
    {
        $sessionId = isset($_SESSION['id']) && is_scalar($_SESSION['id']) ? (string) $_SESSION['id'] : '';
        if ($sessionId === '') {
            return false;
        }

        // Super Admin bypass: can view any member irrespective of privacy or family
        if (\App\model\AllMembersData::isSuperAdmin($sessionId)) {
            return true;
        }

        if ($memberId !== '' && hash_equals($sessionId, $memberId)) {
            return true;
        }
        if ($memberId !== '' && \App\services\MemberRestrictionService::isRestricted(Db::connect2(), $memberId, $sessionId, 'profile')) {
            return false;
        }
        if (self::sessionSharesFamily($memberFamCode)) {
            return true;
        }
        if ($memberId === '') {
            return false;
        }

        $viewerCodes = self::getUserFamilyCodes($sessionId);
        if ($viewerCodes !== []) {
            $memberCodes = self::getUserFamilyCodes($memberId, false);
            if (array_intersect($viewerCodes, $memberCodes) !== []) {
                return true;
            }
        }

        try {
            $stmt = Db::connect2()->prepare(
                "SELECT 1 FROM requestMgt
                 WHERE LOWER(status) IN ('approved','accepted')
                   AND ((approver_id = ? AND requester_id = ?) OR (approver_id = ? AND requester_id = ?))
                 LIMIT 1"
            );
            $stmt->execute([$sessionId, $memberId, $memberId, $sessionId]);
            return (bool) $stmt->fetchColumn();
        } catch (\Throwable $e) {
            error_log('sessionCanViewMember check failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Determines whether the given user or current session holds Super Admin privileges.
     */
    public static function isSuperAdmin(?string $userId = null): bool
    {
        $id = $userId ?? (isset($_SESSION['id']) && is_scalar($_SESSION['id']) ? (string) $_SESSION['id'] : '');
        return \App\model\AllMembersData::isSuperAdmin($id);
    }

    /**
     * Normalise a family code for case-insensitive equality checks (uppercase, no '#').
     */
    public static function normaliseFamilyCode(string $code): string
    {
        return strtoupper(ltrim(trim($code), '#'));
    }

    /**
     * Return all approved family codes belonging to $userId (uppercase, normalised).
     * Never fails open on DB error.
     *
     * @return list<string>
     */
    public static function getUserFamilyCodes(string $userId, bool $includeSession = true): array
    {
        $cleanUserId = trim($userId);
        if ($cleanUserId === '') {
            return [];
        }

        $approvedMap = [];
        $blockedMap = [];
        $hasAnyUfRow = false;
        $pCode = '';

        try {
            $db = Db::connect2();
            $stmtUf = $db->prepare("SELECT family_code, status FROM user_families WHERE user_id = ?");
            $stmtUf->execute([$cleanUserId]);
            $ufRows = $stmtUf->fetchAll(\PDO::FETCH_ASSOC) ?: [];

            $hasAnyUfRow = !empty($ufRows);
            foreach ($ufRows as $row) {
                $n = self::normaliseFamilyCode((string)($row['family_code'] ?? ''));
                if ($n === '') {
                    continue;
                }
                if (strtolower((string)($row['status'] ?? '')) === 'approved') {
                    $approvedMap[$n] = true;
                    unset($blockedMap[$n]);
                } elseif (!isset($approvedMap[$n])) {
                    $blockedMap[$n] = true;
                }
            }

            $stmtP = $db->prepare("SELECT famCode FROM personal WHERE id = ? LIMIT 1");
            $stmtP->execute([$cleanUserId]);
            $pCode = self::normaliseFamilyCode((string)($stmtP->fetchColumn() ?: ''));
        } catch (\Throwable $e) {
            error_log('getUserFamilyCodes failed: ' . $e->getMessage());
        }

        $codes = [];
        // Keep primary personal.famCode first when valid and not blocked by pending/rejected status
        $pCodeValid = $pCode !== '' && !isset($blockedMap[$pCode]) && (!$hasAnyUfRow || !empty($approvedMap));
        if ($pCodeValid) {
            $codes[$pCode] = true;
        }

        foreach ($approvedMap as $code => $_) {
            $codes[$code] = true;
        }

        $sessionId = isset($_SESSION['id']) && is_scalar($_SESSION['id']) ? trim((string) $_SESSION['id']) : '';
        if (
            $includeSession
            && $sessionId !== ''
            && hash_equals($sessionId, $cleanUserId)
            && empty($_SESSION['is_pending_approval'])
            && !$hasAnyUfRow
        ) {
            if (!empty($_SESSION['famCode']) && is_string($_SESSION['famCode'])) {
                $n = self::normaliseFamilyCode($_SESSION['famCode']);
                if ($n !== '' && !isset($blockedMap[$n])) {
                    $codes[$n] = true;
                }
            }
            $many = $_SESSION['famCodes'] ?? [];
            if (is_string($many)) {
                $many = [$many];
            }
            if (is_array($many)) {
                foreach ($many as $fc) {
                    if (is_string($fc)) {
                        $n = self::normaliseFamilyCode($fc);
                        if ($n !== '' && !isset($blockedMap[$n])) {
                            $codes[$n] = true;
                        }
                    }
                }
            }
        }

        return array_keys($codes);
    }

    /**
     * Resolve the active family code for family-scoped rooms/games (Bucket B).
     * Honours $_SESSION['activeFamCode'] when the user holds that approved code,
     * otherwise falls back to their primary family code without modifying personal.famCode.
     */
    public static function getActiveFamilyCode(?string $userId = null): string
    {
        $resolvedUserId = trim($userId ?? (isset($_SESSION['id']) && is_scalar($_SESSION['id']) ? (string) $_SESSION['id'] : ''));
        $heldCodes = $resolvedUserId !== '' ? self::getUserFamilyCodes($resolvedUserId) : [];

        $active = isset($_SESSION['activeFamCode']) && is_scalar($_SESSION['activeFamCode'])
            ? self::normaliseFamilyCode((string) $_SESSION['activeFamCode'])
            : '';
        if ($active !== '' && ($heldCodes === [] ? self::sessionSharesFamily($active) : in_array($active, $heldCodes, true))) {
            return $active;
        }

        if ($heldCodes !== []) {
            return $heldCodes[0];
        }

        return isset($_SESSION['famCode']) && is_scalar($_SESSION['famCode'])
            ? self::normaliseFamilyCode((string) $_SESSION['famCode'])
            : '';
    }

    /**
     * Switch the session's active Bucket B family code after verifying the user
     * holds an approved membership for it.
     */
    public static function setActiveFamilyCode(string $famCode, ?string $userId = null): bool
    {
        $norm = self::normaliseFamilyCode($famCode);
        if ($norm === '') {
            return false;
        }

        $resolvedUserId = trim($userId ?? (isset($_SESSION['id']) && is_scalar($_SESSION['id']) ? (string) $_SESSION['id'] : ''));
        if ($resolvedUserId === '') {
            return false;
        }

        $heldCodes = self::getUserFamilyCodes($resolvedUserId);
        if (!in_array($norm, $heldCodes, true)) {
            return false;
        }

        $_SESSION['activeFamCode'] = $norm;
        return true;
    }

    /**
     * Return all approved members belonging to $famCode via either personal.famCode
     * or user_families (status = 'approved'). Single source of truth for family-scoped
     * rosters (Round Table, Tribunal, Commitments, AI Hub).
     *
     * @return list<array{id: string, firstName: string, lastName: string, profilePics: ?string}>
     */
    public static function getApprovedMembersForFamilyCode(string $famCode, string $excludeUserId = ''): array
    {
        $norm = self::normaliseFamilyCode($famCode);
        if ($norm === '') {
            return [];
        }

        try {
            $db = Db::connect2();
            $excludeClause = $excludeUserId !== '' ? ' AND p.id <> ?' : '';
            $sql = sprintf(
                "SELECT DISTINCT p.id, p.firstName, p.lastName, pp.img AS profilePics
                 FROM personal p
                 LEFT JOIN profilePics pp ON p.id = pp.id
                 WHERE p.deleted_at IS NULL
                   AND (
                       (p.famCode IS NOT NULL AND p.famCode != '' AND UPPER(TRIM(REPLACE(p.famCode, '#', ''))) = ?)
                       OR EXISTS (
                           SELECT 1 FROM user_families uf
                           WHERE uf.user_id = p.id
                             AND LOWER(uf.status) = 'approved'
                             AND UPPER(TRIM(REPLACE(uf.family_code, '#', ''))) = ?
                       )
                   )%s
                 ORDER BY p.firstName ASC, p.lastName ASC",
                $excludeClause
            );

            $params = [$norm, $norm];
            if ($excludeUserId !== '') {
                $params[] = $excludeUserId;
            }

            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];

            $members = [];
            foreach ($rows as $row) {
                $members[] = [
                    'id' => (string)($row['id'] ?? ''),
                    'firstName' => (string)($row['firstName'] ?? ''),
                    'lastName' => (string)($row['lastName'] ?? ''),
                    'profilePics' => isset($row['profilePics']) && $row['profilePics'] !== '' ? (string)$row['profilePics'] : null,
                ];
            }
            return $members;
        } catch (\Throwable $e) {
            error_log('[BaseController::getApprovedMembersForFamilyCode] ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Family codes must ONLY be known to members of that family code.
     * Returns true iff the viewer belongs to $famCode (or $allowSuperAdmin is explicitly enabled for admin consoles).
     */
    public static function viewerCanSeeFamilyCode(string $famCode, ?string $viewerId = null, bool $allowSuperAdmin = false): bool
    {
        $normTarget = self::normaliseFamilyCode($famCode);
        if ($normTarget === '') {
            return false;
        }

        $resolvedViewer = $viewerId ?? (isset($_SESSION['id']) && is_scalar($_SESSION['id']) ? (string) $_SESSION['id'] : '');
        $resolvedViewer = trim($resolvedViewer);
        if ($resolvedViewer === '') {
            return false;
        }

        if ($allowSuperAdmin && self::isSuperAdmin($resolvedViewer)) {
            return true;
        }

        $viewerCodes = self::getUserFamilyCodes($resolvedViewer);
        return in_array($normTarget, $viewerCodes, true);
    }

    /**
     * Returns only those codes from $candidateCodes that the viewer is allowed to see.
     *
     * @param array<int|string, mixed> $candidateCodes
     * @return list<string>
     */
    public static function filterVisibleFamilyCodes(array $candidateCodes, ?string $viewerId = null, bool $allowSuperAdmin = false): array
    {
        $resolvedViewer = trim($viewerId ?? (isset($_SESSION['id']) && is_scalar($_SESSION['id']) ? (string) $_SESSION['id'] : ''));
        if ($resolvedViewer === '') {
            return [];
        }
        $isAdmin = $allowSuperAdmin && self::isSuperAdmin($resolvedViewer);
        $viewerCodes = $isAdmin ? [] : self::getUserFamilyCodes($resolvedViewer);

        $visible = [];
        foreach ($candidateCodes as $raw) {
            if (!is_string($raw) && !is_scalar($raw)) {
                continue;
            }
            $n = self::normaliseFamilyCode((string) $raw);
            if ($n === '') {
                continue;
            }
            if ($isAdmin || in_array($n, $viewerCodes, true)) {
                $visible[$n] = true;
            }
        }

        return array_keys($visible);
    }

    /**
     * Resolve the signed-in member's display name from session keys (`fName`/`lName`/`fullName`),
     * with an optional DB lookup fallback to `personal` so raw user IDs never leak into UI or posts.
     *
     * @return array{firstName: string, lastName: string, fullName: string}
     */
    protected static function resolveSessionName(?\PDO $db = null): array
    {
        $userId = trim((string) ($_SESSION['id'] ?? ''));
        $firstName = trim((string) ($_SESSION['fName'] ?? $_SESSION['firstName'] ?? ''));
        $lastName = trim((string) ($_SESSION['lName'] ?? $_SESSION['lastName'] ?? ''));
        $fullName = trim("{$firstName} {$lastName}");

        if ($fullName === '' || ($userId !== '' && strcasecmp($fullName, $userId) === 0)) {
            $sessionFull = trim((string) ($_SESSION['fullName'] ?? ''));
            if ($sessionFull !== '' && ($userId === '' || strcasecmp($sessionFull, $userId) !== 0)) {
                $fullName = $sessionFull;
                if ($firstName === '') {
                    $parts = preg_split('/\s+/', $sessionFull, 2) ?: [];
                    $firstName = (string) ($parts[0] ?? '');
                    $lastName = $lastName !== '' ? $lastName : (string) ($parts[1] ?? '');
                }
            } else {
                $fullName = '';
            }
        }

        if ($fullName === '' && $db !== null && $userId !== '') {
            try {
                $stmt = $db->prepare('SELECT firstName, lastName FROM personal WHERE id = ? LIMIT 1');
                $stmt->execute([$userId]);
                $row = $stmt->fetch(\PDO::FETCH_ASSOC);
                if (is_array($row)) {
                    $firstName = trim((string) ($row['firstName'] ?? ''));
                    $lastName = trim((string) ($row['lastName'] ?? ''));
                    $fullName = trim("{$firstName} {$lastName}");
                    if ($fullName !== '') {
                        $_SESSION['fName'] = $firstName;
                        $_SESSION['lName'] = $lastName;
                        $_SESSION['fullName'] = $fullName;
                    }
                }
            } catch (\Throwable) {
                // Non-fatal fallback below
            }
        }

        if ($fullName === '' || ($userId !== '' && strcasecmp($fullName, $userId) === 0)) {
            $fullName = 'Family Member';
        }
        if ($firstName === '' || ($userId !== '' && strcasecmp($firstName, $userId) === 0)) {
            $firstName = $fullName;
        }

        return [
            'firstName' => $firstName,
            'lastName' => $lastName,
            'fullName' => $fullName,
        ];
    }

    /**
     * Format main person's data from multiple tables
     * @param array $data
     * @return array
     */
    protected static function formatPerson(array $data): array
    {
        $sex = $data['gender'] === 'Male' ? 'avatarM.png' : 'avatarF.png';


        $fatherFullName = trim((string)($data['father_name'] ?? ''));
        $fatherParts = !empty($fatherFullName) ? explode(' ', $fatherFullName, 2) : ['', ''];
        $fatherFirstName = $data['father_first_name'] ?? $fatherParts[0];
        $fatherLastName = $data['father_last_name'] ?? ($fatherParts[1] ?? '');

        $motherFullName = trim((string)($data['mother_name'] ?? ''));
        $motherParts = !empty($motherFullName) ? explode(' ', $motherFullName, 2) : ['', ''];
        $motherFirstName = $data['mother_first_name'] ?? $motherParts[0];
        $motherLastName = $data['mother_last_name'] ?? ($motherParts[1] ?? '');

        $idStr = (string)($data['id'] ?? '');
        $primaryFamCode = strtoupper(trim(ltrim((string)($data['famCode'] ?? ''), '#')));
        $birthFamily = ['state' => 'none', 'code' => '', 'origin' => null, 'pending' => null];
        if ($idStr !== '') {
            try {
                $birthFamily = (new \App\services\BirthFamilyCodeService(Db::connect2()))->status($idStr);
            } catch (\Throwable) {
                $birthFamily = ['state' => 'none', 'code' => '', 'origin' => null, 'pending' => null];
            }
        }
        $maternalFamCode = strtoupper(trim(ltrim((string)($birthFamily['code'] ?? ''), '#')));
        $hasMaternalCode = ($birthFamily['state'] ?? '') === 'active'
            && $maternalFamCode !== ''
            && $maternalFamCode !== $primaryFamCode;

        return [
            'id' => $data['id'] ?? '',
            'firstName' => $data['firstName'] ?? '',
            'lastName' => $data['lastName'] ?? '',
            'fullName' => $data['firstName'] . ' ' . $data['lastName'] ?? '',
            'famCode' => $data['famCode'] ?? '',
            'primaryFamCode' => $primaryFamCode,
            'maternalFamCode' => $hasMaternalCode ? $maternalFamCode : '',
            'hasMaternalCode' => $hasMaternalCode,
            'birthFamily' => $birthFamily,
            'gender' => $data['gender'] ?? '',
            'birthDate' => \sprintf('%d-%s-%d', $data['year'] ?? 0, $data['month'] ?? '', $data['day'] ?? 0),
            'maritalStatus' => $data['marital_status'] ?? '',
            'email' => $data['email'] ?? null,
            'mobile' => $data['mobile'] ?? null,
            'country' => $data['country'] ?? null,
            'occupation' => $data['occupation'] ?? null,
            'day' => $data['day'] ?? null,
            'month' => $data['month'] ?? null,
            'year' => $data['year'] ?? null,
            'employmentStatus' => $data['employmentStatus'] ?? null,
            'father_first_name' => $fatherFirstName,
            'father_last_name' => $fatherLastName,
            'father_name' => $fatherFullName,
            'father_email' => $data['father_email'] ?? null,
            'father_mobile' => $data['father_mobile'] ?? null,
            'mother_first_name' => $motherFirstName,
            'mother_last_name' => $motherLastName,
            'mother_name' => $motherFullName,
            'mother_email' => $data['mother_email'] ?? null,
            'mother_mobile' => $data['mother_mobile'] ?? null,
            'mother_maiden' => $data['maiden_name'] ?? $data['mother_maiden'] ?? null,
            'maiden_name' => $data['maiden_name'] ?? $data['mother_maiden'] ?? null,
            'spouse_name' => $data['spouse_name'] ?? null,
            'spouse_email' => $data['spouse_email'] ?? null,
            'spouse_mobile' => $data['spouse_mobile'] ?? null,
            'otherFamCode' => $hasMaternalCode ? $maternalFamCode : ($data['otherFamCode'] ?? null),
            'two_factor_auth' => $data['two_factor_auth'] ?? 'off',
            'profile_visibility' => $data['profile_visibility'] ?? 'Family Only',
            'show_my_profile' => $data['show_my_profile'] ?? 'off',
            'show_birth_year' => $data['show_birth_year'] ?? 'off',
            'app_handle' => $data['app_handle'] ?? null,
            'external_share_name' => $data['external_share_name'] ?? 'first_initial',
            'email_notifications' => $data['email_notifications'] ?? 'on',
            'post_email_notifications' => $data['post_email_notifications'] ?? 'off',
            'sms_notifications' => $data['sms_notifications'] ?? 'on',
            'kinship_honorifics' => \App\services\KinshipHonorificService::normalisePreference($data['kinship_honorifics'] ?? 'on'),
            'profilePics' => $data['img'] ?? null,
            'profileImg' => !empty($data['img']) ? $data['img'] : $sex,
            'img' => !empty($data['img']) ? "/resources/images/profile/{$data['img']}" : "/resources/images/profile/$sex",
        ];
    }

    /**
     * Resolve relationship label based on role and gender.
     *
     * @param string $role    Relationship type (e.g. 'sibling', 'children')
     * @param string|null $gender Gender value (e.g. 'Male', 'Female')
     * @return string|null
     */
    private static function resolveRelationship(string $role, ?string $gender): ?string
    {
        // Define mappings for each role
        $map = [
            'sibling' => [
                'Male' => 'Brother',
                'Female' => 'Sister',
            ],
            'children' => [
                'Male' => 'Son',
                'Female' => 'Daughter',
            ],
            'sibling_children' => [
                'Male' => 'Nephew',
                'Female' => 'Niece',
            ],
            // Extendable: add 'parent', 'spouse', etc.
        ];

        // Defensive: check if mapping exists
        return $map[$role][$gender] ?? null;
    }

    /**
     * Fetch sibling children
     * @param array $siblings
     * @param string $famCode
     * @return array
     */
    private static function getSiblingChildren(array $siblings): array
    {
        $siblingChildren = [];
        foreach ($siblings as $sibling) {
            $id = $sibling['id'];

            // printArr($sibling);

            if (empty($id))
                continue;

            $children = SelectFn::selectAllRowsById('children', 'id', $id) ?? [];
            //  printArr($children);

            if (!empty($children)) {

                foreach ($children as $data) {

                    $email = $data["children_email"];

                    // check for children detail via contact 
                    $fetchTheId = SelectFn::selectAllRowsById('contact', 'email', $email);


                    if (!empty($fetchTheId)) {

                        foreach ($fetchTheId as $getData) {
                            $fullData = BaseController::findMemberById($getData['id']);


                            // set relationship for children and siblings
                            if (isset($fullData['gender'])) {
                                $fullData['relationship'] = self::resolveRelationship('sibling_children', $fullData['gender']);
                                $fullData['father_id'] = $id;
                            }

                            $siblingChildren[] = $fullData;
                        }
                    } else {
                        $sex = $data['children_gender'] === 'Male' ? 'avatarM.png' : 'avatarF.png';
                        $siblingChildren[] = [
                            'father_id' => $id,
                            'fullName' => $data['children_name'],
                            'email' => $data['children_email'],
                            'gender' => $data['children_gender'],
                            'relationship' => self::resolveRelationship('sibling_children', $data['children_gender']),
                            // 'mobile' => $data['children_mobile'],
                            'linked' => $data['children_linked'],
                            'img' => $data['img'] ? "/resources/images/profile/{$data['img']}" : "/resources/images/profile/$sex"
                        ];
                    }
                }
            }
        }
        return $siblingChildren;
    }



    private static function hasProperImage(array $person): bool
    {
        $defaultAvatars = ['avatarF.png', 'avatarM.png', 'avatarM.jpeg', 'default-avatar.png', 'default-avatar.svg'];

        // accept both profilePics and profilepics
        $profile = $person['profilePics'] ?? $person['profilepics'] ?? '';

        if (!empty($profile)) {
            return !in_array($profile, $defaultAvatars, true);
        }

        $img = $person['img'] ?? '';
        if (!empty($img)) {
            foreach ($defaultAvatars as $avatar) {
                if (strpos($img, $avatar) !== false) {
                    return false;
                }
            }
            return true;
        }

        return false;
    }




}
