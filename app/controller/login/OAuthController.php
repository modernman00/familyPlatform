<?php
declare(strict_types=1);

namespace App\controller\login;

use League\OAuth2\Client\Provider\Google;
use League\OAuth2\Client\Provider\Facebook;
use Firebase\JWT\JWT;
use Firebase\JWT\JWK;
use Firebase\JWT\Key;
use Src\Auth\OAuth\MicrosoftOAuthProvider;
use Src\Auth\OAuth\OAuthAccountRepository;
use Src\Auth\OAuth\OAuthException;
use Src\Auth\OAuth\OAuthStateManager;
use Src\Auth\OAuth\OAuthUiHelper;
use Src\Auth\OAuth\OAuthUserProfile;
use Src\Db;

class OAuthController
{
    private function getGoogleProvider(): Google
    {
        return new Google([
            'clientId'     => $_ENV['GOOGLE_CLIENT_ID'] ?? 'dummy_id',
            'clientSecret' => $_ENV['GOOGLE_CLIENT_SECRET'] ?? 'dummy_secret',
            'redirectUri'  => rtrim($_ENV['APP_URL'] ?? 'http://localhost', '/') . '/auth/google/callback',
        ]);
    }

    private function getFacebookProvider(): Facebook
    {
        return new Facebook([
            'clientId'          => $_ENV['FACEBOOK_CLIENT_ID'] ?? 'dummy_id',
            'clientSecret'      => $_ENV['FACEBOOK_CLIENT_SECRET'] ?? 'dummy_secret',
            'redirectUri'       => rtrim($_ENV['APP_URL'] ?? 'http://localhost', '/') . '/auth/facebook/callback',
            'graphApiVersion'   => 'v19.0',
        ]);
    }

    private function getStateSecret(): string
    {
        $candidates = [
            $_ENV['JWT_KEY'] ?? null,
            $_ENV['JWT_TOKEN'] ?? null,
            $_ENV['JWT_SECRET'] ?? null,
            $_ENV['APP_SECRET'] ?? null,
            $_ENV['APP_KEY'] ?? null,
            getenv('JWT_KEY') ?: null,
            getenv('JWT_TOKEN') ?: null,
            getenv('JWT_SECRET') ?: null,
            getenv('APP_SECRET') ?: null,
            getenv('APP_KEY') ?: null,
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return trim($candidate);
            }
        }

        throw new \RuntimeException(
            'OAuth state signing requires JWT_KEY, JWT_TOKEN, JWT_SECRET, APP_SECRET, or APP_KEY to be configured.'
        );
    }

    private function buildSignedState(): string
    {
        $invite = is_string($_GET['invite'] ?? null) ? trim((string)$_GET['invite']) : (is_string($_SESSION['invite_token'] ?? null) ? (string)$_SESSION['invite_token'] : null);
        $ref = is_string($_GET['ref'] ?? null) ? trim((string)$_GET['ref']) : (is_array($_SESSION['pending_referral'] ?? null) && !empty($_SESSION['pending_referral']['token']) ? (string)$_SESSION['pending_referral']['token'] : null);
        $claimNode = isset($_GET['claim_node']) && is_numeric($_GET['claim_node']) ? (int)$_GET['claim_node'] : null;

        $payload = [
            'rnd'          => bin2hex(random_bytes(16)),
            'invite_token' => $invite,
            'ref_token'    => $ref,
            'claim_node'   => $claimNode,
            'iat'          => time(),
        ];

        $json = (string)json_encode($payload, JSON_UNESCAPED_SLASHES);
        $encoded = rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
        $secret = $this->getStateSecret();
        $sig = hash_hmac('sha256', $encoded, $secret);

        return $encoded . '.' . $sig;
    }

    /**
     * @return array{invite_token: string|null, ref_token: string|null, claim_node: int|null}
     */
    private function assertAndUnpackState(): array
    {
        $requestState = is_string($_GET['state'] ?? null) ? (string)$_GET['state'] : (is_string($_POST['state'] ?? null) ? (string)$_POST['state'] : '');
        if ($requestState === '') {
            http_response_code(400);
            exit('Missing OAuth state parameter. Please start sign-in again.');
        }

        // 1. Signed HMAC State (Cryptographically authenticated & stateless)
        if (str_contains($requestState, '.')) {
            [$encoded, $sig] = explode('.', $requestState, 2);
            $secret = $this->getStateSecret();
            $expectedSig = hash_hmac('sha256', $encoded, $secret);
            if (!hash_equals($expectedSig, $sig)) {
                error_log('[OAuth SecOps] Tampered OAuth state signature detected.');
                http_response_code(400);
                exit('Invalid or tampered OAuth state. Please start sign-in again.');
            }

            $decodedJson = base64_decode(strtr($encoded, '-_', '+/'));
            $data = json_decode((string)$decodedJson, true);
            if (!is_array($data)) {
                return ['invite_token' => null, 'ref_token' => null, 'claim_node' => null];
            }

            // Verify TTL (15 minutes expiration to prevent replay attacks)
            $iat = isset($data['iat']) && is_numeric($data['iat']) ? (int)$data['iat'] : 0;
            if ($iat <= 0 || (time() - $iat > 900)) {
                error_log('[OAuth SecOps] Expired OAuth state (age > 900s).');
                http_response_code(400);
                exit('Sign-in session expired. Please start sign-in again.');
            }

            // Enforce one-time consumption of signed state nonce (`rnd`) to block replay
            $rnd = is_string($data['rnd'] ?? null) ? trim($data['rnd']) : '';
            if ($rnd === '') {
                http_response_code(400);
                exit('Invalid OAuth state nonce. Please start sign-in again.');
            }
            $consumedDir = rtrim(sys_get_temp_dir(), '/\\') . '/shared_lib_oauth_consumed';
            if (!is_dir($consumedDir)) {
                @mkdir($consumedDir, 0700, true);
            }
            if (is_dir($consumedDir) && is_writable($consumedDir)) {
                $marker = $consumedDir . '/' . hash('sha256', 'fp:' . $rnd) . '.used';
                $fh = @fopen($marker, 'xb');
                if ($fh === false) {
                    http_response_code(400);
                    exit('Sign-in state already used. Please start sign-in again.');
                }
                fwrite($fh, (string) time());
                fclose($fh);
            }

            // Restore pending referral in session if valid
            if (!empty($data['ref_token'])) {
                $refToken = (string)$data['ref_token'];
                $resolved = \App\services\FamilyRecommendationService::verifyAndResolveReferralToken($refToken);
                if ($resolved !== null) {
                    $_SESSION['pending_referral'] = [
                        'inviter_id'   => $resolved['inviter_id'],
                        'inviter_name' => $resolved['inviter_name'],
                        'token'        => $refToken,
                    ];
                }
            }

            // Restore invite token in session
            if (!empty($data['invite_token'])) {
                $_SESSION['invite_token'] = (string)$data['invite_token'];
            }

            unset($_SESSION['oauth2state']);

            return [
                'invite_token' => !empty($data['invite_token']) ? (string)$data['invite_token'] : null,
                'ref_token'    => !empty($data['ref_token']) ? (string)$data['ref_token'] : null,
                'claim_node'   => !empty($data['claim_node']) ? (int)$data['claim_node'] : null,
            ];
        }

        // 2. Legacy Stateful Fallback (Session check)
        $sessionState = $_SESSION['oauth2state'] ?? '';
        unset($_SESSION['oauth2state']);

        if ($sessionState === '' || !hash_equals($sessionState, $requestState)) {
            http_response_code(400);
            exit('Invalid or missing OAuth state. Please start sign-in again.');
        }

        return ['invite_token' => null, 'ref_token' => null, 'claim_node' => null];
    }

    public function googleRedirect(): void
    {
        $provider = $this->getGoogleProvider();
        $state = $this->buildSignedState();
        $_SESSION['oauth2state'] = $state;
        $authUrl = $provider->getAuthorizationUrl(['state' => $state]);
        header('Location: ' . $authUrl);
        exit;
    }

    public function facebookRedirect(): void
    {
        $provider = $this->getFacebookProvider();
        $state = $this->buildSignedState();
        $_SESSION['oauth2state'] = $state;
        $authUrl = $provider->getAuthorizationUrl(['state' => $state]);
        header('Location: ' . $authUrl);
        exit;
    }

    public function appleRedirect(): void
    {
        $clientId = (string)($_ENV['APPLE_CLIENT_ID'] ?? getenv('APPLE_CLIENT_ID') ?: 'com.myfamilyplatform.web');
        $redirectUri = rtrim((string)($_ENV['APP_URL'] ?? getenv('APP_URL') ?: 'http://localhost'), '/') . '/auth/apple/callback';
        $state = $this->buildSignedState();
        $_SESSION['oauth2state'] = $state;

        $authUrl = 'https://appleid.apple.com/auth/authorize?' . http_build_query([
            'client_id'     => $clientId,
            'redirect_uri'  => $redirectUri,
            'response_type' => 'code id_token',
            'response_mode' => 'form_post',
            'scope'         => 'name email',
            'state'         => $state,
        ]);

        header('Location: ' . $authUrl);
        exit;
    }

    public function microsoftRedirect(): void
    {
        try {
            $provider = new MicrosoftOAuthProvider(appUrl: rtrim((string) ($_ENV['APP_URL'] ?? getenv('APP_URL') ?: 'http://localhost'), '/'));
            if (!$provider->isConfigured()) {
                $_SESSION['flash_error'] = OAuthUiHelper::errorMessage(OAuthException::PROVIDER_NOT_CONFIGURED, 'Microsoft');
                redirect('/login');
                return;
            }

            $invite = is_string($_GET['invite'] ?? null) ? trim((string) $_GET['invite']) : (is_string($_SESSION['invite_token'] ?? null) ? (string) $_SESSION['invite_token'] : null);
            $ref = is_string($_GET['ref'] ?? null) ? trim((string) $_GET['ref']) : (is_array($_SESSION['pending_referral'] ?? null) && !empty($_SESSION['pending_referral']['token']) ? (string) $_SESSION['pending_referral']['token'] : null);
            $claimNode = isset($_GET['claim_node']) && is_numeric($_GET['claim_node']) ? (int) $_GET['claim_node'] : null;

            $stateManager = new OAuthStateManager($this->getStateSecret());
            $issued = $stateManager->issue('microsoft', [
                'invite_token' => $invite,
                'ref_token'    => $ref,
                'claim_node'   => $claimNode,
            ]);

            $authUrl = $provider->getAuthorizationUrl(
                state: $issued['state'],
                codeChallenge: $issued['code_challenge'],
                nonce: $issued['nonce']
            );
            header('Location: ' . $authUrl);
            exit;
        } catch (\Throwable $e) {
            error_log('[OAuth microsoft] redirect failed: ' . $e->getMessage());
            $_SESSION['flash_error'] = OAuthUiHelper::errorMessage(OAuthException::ACCESS_DENIED, 'Microsoft');
            redirect('/login');
        }
    }

    public function microsoftCallback(): void
    {
        if (!empty($_GET['error'])) {
            $_SESSION['flash_error'] = OAuthUiHelper::errorMessage(OAuthException::ACCESS_DENIED, 'Microsoft');
            redirect('/login');
            return;
        }

        $code = is_string($_GET['code'] ?? null) ? trim($_GET['code']) : '';
        $state = is_string($_GET['state'] ?? null) ? trim($_GET['state']) : '';
        if ($code === '' || $state === '') {
            $_SESSION['flash_error'] = OAuthUiHelper::errorMessage(OAuthException::INVALID_STATE, 'Microsoft');
            redirect('/login');
            return;
        }

        try {
            $stateManager = new OAuthStateManager($this->getStateSecret());
            $stateData = $stateManager->validateAndConsume($state, 'microsoft');

            $ctx = $stateData['context'];
            if (!empty($ctx['ref_token'])) {
                $refToken = (string) $ctx['ref_token'];
                $resolved = \App\services\FamilyRecommendationService::verifyAndResolveReferralToken($refToken);
                if ($resolved !== null) {
                    $_SESSION['pending_referral'] = [
                        'inviter_id'   => $resolved['inviter_id'],
                        'inviter_name' => $resolved['inviter_name'],
                        'token'        => $refToken,
                    ];
                }
            }
            if (!empty($ctx['invite_token'])) {
                $_SESSION['invite_token'] = (string) $ctx['invite_token'];
            }

            $provider = new MicrosoftOAuthProvider(appUrl: rtrim((string) ($_ENV['APP_URL'] ?? getenv('APP_URL') ?: 'http://localhost'), '/'));
            $tokens = $provider->exchangeCode($code, $stateData['code_verifier']);
            $profile = $provider->fetchUserProfile($tokens, $stateData['nonce']);

            $this->handleSocialLogin(
                $profile->email,
                $profile->firstName,
                $profile->lastName,
                $profile->providerAccountId,
                'microsoft',
                $profile->emailVerified,
                [
                    'invite_token' => !empty($ctx['invite_token']) ? (string) $ctx['invite_token'] : null,
                    'ref_token'    => !empty($ctx['ref_token']) ? (string) $ctx['ref_token'] : null,
                    'claim_node'   => !empty($ctx['claim_node']) ? (int) $ctx['claim_node'] : null,
                ]
            );
        } catch (OAuthException $e) {
            error_log('[OAuth microsoft] ' . $e->errorCode . ': ' . $e->getMessage());
            $_SESSION['flash_error'] = OAuthUiHelper::errorMessage($e->errorCode, 'Microsoft');
            redirect('/login');
        } catch (\Throwable $e) {
            error_log('[OAuth microsoft] ' . $e->getMessage());
            $_SESSION['flash_error'] = OAuthUiHelper::errorMessage(OAuthException::ACCESS_DENIED, 'Microsoft');
            redirect('/login');
        }
    }

    public function googleCallback(): void
    {
        $context = $this->assertAndUnpackState();

        $provider = $this->getGoogleProvider();

        try {
            /** @var \League\OAuth2\Client\Token\AccessToken $token */
            $token = $provider->getAccessToken('authorization_code', [
                'code' => is_string($_GET['code'] ?? null) ? $_GET['code'] : ''
            ]);

            /** @var \League\OAuth2\Client\Provider\GoogleUser $user */
            $user = $provider->getResourceOwner($token);
            // Google only returns an email once the provider has verified it.
            $this->handleSocialLogin($user->getEmail(), $user->getFirstName(), $user->getLastName(), $user->getId(), 'google', true, $context);

        } catch (\Exception $e) {
            error_log('[OAuth google] ' . $e->getMessage());
            http_response_code(502);
            exit('Sign-in with Google failed. Please try again.');
        }
    }

    public function facebookCallback(): void
    {
        $context = $this->assertAndUnpackState();

        $provider = $this->getFacebookProvider();

        try {
            /** @var \League\OAuth2\Client\Token\AccessToken $token */
            $token = $provider->getAccessToken('authorization_code', [
                'code' => is_string($_GET['code'] ?? null) ? $_GET['code'] : ''
            ]);

            /** @var \League\OAuth2\Client\Provider\FacebookUser $user */
            $user = $provider->getResourceOwner($token);
            $fbData = $user->toArray();
            // Facebook can hand back an unverified email; only trust it if the
            // Graph API says so, else force the manual-registration path.
            $emailVerified = !empty($fbData['verified']) || !empty($fbData['is_verified']);
            $this->handleSocialLogin($user->getEmail(), $user->getFirstName(), $user->getLastName(), $user->getId(), 'facebook', $emailVerified, $context);

        } catch (\Exception $e) {
            error_log('[OAuth facebook] ' . $e->getMessage());
            http_response_code(502);
            exit('Sign-in with Facebook failed. Please try again.');
        }
    }

    public function appleCallback(): void
    {
        $context = $this->assertAndUnpackState();

        $idToken = is_string($_POST['id_token'] ?? null) ? (string)$_POST['id_token'] : '';
        if ($idToken === '') {
            http_response_code(400);
            exit('Missing Apple ID token.');
        }

        // Cryptographically verify ID token against Apple's live JWKS public keys
        $verifiedClaims = $this->verifyAndParseAppleIdToken($idToken);

        $appleUserId = $verifiedClaims['sub'];
        $email = $verifiedClaims['email'];
        $emailVerified = $verifiedClaims['email_verified'];

        // User name object is only sent by Apple on first authorization
        $firstName = null;
        $lastName = null;
        if (!empty($_POST['user']) && is_string($_POST['user'])) {
            $userObj = json_decode($_POST['user'], true);
            if (is_array($userObj) && !empty($userObj['name']) && is_array($userObj['name'])) {
                $firstName = isset($userObj['name']['firstName']) && is_string($userObj['name']['firstName']) ? $userObj['name']['firstName'] : null;
                $lastName = isset($userObj['name']['lastName']) && is_string($userObj['name']['lastName']) ? $userObj['name']['lastName'] : null;
            }
        }

        $this->handleSocialLogin($email, $firstName, $lastName, $appleUserId, 'apple', $emailVerified, $context);
    }

    /**
     * Cryptographically verifies Apple ID Token using Apple's JWKS public keys.
     *
     * @return array{sub: string, email: ?string, email_verified: bool}
     */
    private function verifyAndParseAppleIdToken(string $idToken): array
    {
        $keys = $this->getApplePublicKeys();
        if (empty($keys)) {
            error_log('[OAuth apple sec-ops] Failed to fetch or parse Apple JWKS public keys.');
            http_response_code(502);
            exit('Unable to verify Apple credentials at this time. Please try again.');
        }

        try {
            // Decodes JWT, validates signature against matching kid in JWKS, checks exp/nbf/iat
            $decoded = JWT::decode($idToken, $keys);
            $claims = (array)$decoded;
        } catch (\Throwable $e) {
            error_log('[OAuth apple sec-ops] Apple ID token verification failed: ' . $e->getMessage());
            http_response_code(401);
            exit('Apple authentication failed: invalid token signature or claims.');
        }

        // Validate standard Apple OpenID claims
        $iss = (string)($claims['iss'] ?? '');
        if ($iss !== 'https://appleid.apple.com') {
            error_log('[OAuth apple sec-ops] Invalid Apple issuer: ' . $iss);
            http_response_code(401);
            exit('Apple authentication failed: invalid token issuer.');
        }

        $expectedAud = (string)($_ENV['APPLE_CLIENT_ID'] ?? getenv('APPLE_CLIENT_ID') ?: '');
        if ($expectedAud !== '' && isset($claims['aud'])) {
            $aud = is_array($claims['aud']) ? $claims['aud'] : [(string)$claims['aud']];
            if (!in_array($expectedAud, $aud, true)) {
                error_log('[OAuth apple sec-ops] Apple audience mismatch. Expected: ' . $expectedAud . ', Got: ' . json_encode($claims['aud']));
                http_response_code(401);
                exit('Apple authentication failed: audience mismatch.');
            }
        }

        if (empty($claims['sub']) || !is_string($claims['sub'])) {
            error_log('[OAuth apple sec-ops] Apple ID token missing sub claim.');
            http_response_code(401);
            exit('Apple authentication failed: missing subject identifier.');
        }

        $email = isset($claims['email']) && is_string($claims['email']) ? $claims['email'] : null;
        $emailVerified = !empty($claims['email_verified']) && ($claims['email_verified'] === true || $claims['email_verified'] === 'true');

        return [
            'sub'            => (string)$claims['sub'],
            'email'          => $email,
            'email_verified' => $emailVerified,
        ];
    }

    /**
     * @return array<string, Key>
     */
    private function getApplePublicKeys(): array
    {
        $cacheFile = __DIR__ . '/../../../bootstrap/cache/apple_jwks.json';
        $jwks = null;

        if (file_exists($cacheFile) && (time() - filemtime($cacheFile) < 86400)) {
            $cachedContent = @file_get_contents($cacheFile);
            if (is_string($cachedContent)) {
                $jwks = json_decode($cachedContent, true);
            }
        }

        if (!is_array($jwks) || empty($jwks['keys'])) {
            $ch = curl_init('https://appleid.apple.com/auth/keys');
            if ($ch !== false) {
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT        => 5,
                    CURLOPT_CONNECTTIMEOUT => 3,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_USERAGENT      => 'FamilyPlatform-OAuth/2.0',
                ]);
                /** @var string|false $res */
                $res = curl_exec($ch);
                if (is_string($res)) {
                    $parsed = json_decode($res, true);
                    if (is_array($parsed) && !empty($parsed['keys'])) {
                        $jwks = $parsed;
                        @file_put_contents($cacheFile, $res);
                    }
                }
            }
        }

        if (!is_array($jwks) || empty($jwks['keys'])) {
            return [];
        }

        try {
            return JWK::parseKeySet($jwks, 'RS256');
        } catch (\Throwable $e) {
            error_log('[OAuth apple sec-ops] JWK parseKeySet failed: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * @param array{invite_token?: string|null, ref_token?: string|null, claim_node?: int|null} $context
     */
    private function handleSocialLogin(?string $email, ?string $firstName, ?string $lastName, ?string $providerId, string $provider, bool $emailVerified = false, array $context = []): void
    {
        if (!$providerId) {
            $_SESSION['flash_error'] = 'Sign-in did not return the required provider identifier. Please register manually.';
            redirect('/login');
            return;
        }

        $db = Db::connect2();
        $repo = new OAuthAccountRepository(
            pdo: $db,
            userTable: 'account',
            idColumn: 'id',
            emailColumn: 'email',
            deletedAtColumn: null,
            legacyProviderColumns: [
                'google'   => 'google_id',
                'facebook' => 'facebook_id',
                'apple'    => 'apple_id',
            ]
        );

        $cleanEmail = is_string($email) && trim($email) !== '' ? strtolower(trim($email)) : null;
        $displayName = trim((string) ($firstName ?? '') . ' ' . (string) ($lastName ?? ''));
        if ($displayName === '') {
            $displayName = $cleanEmail !== null ? (strstr($cleanEmail, '@', true) ?: 'Member') : 'Member';
        }
        $profile = new OAuthUserProfile(
            provider: strtolower(trim($provider)),
            providerAccountId: (string) $providerId,
            email: $cleanEmail,
            emailVerified: $emailVerified,
            displayName: $displayName,
            firstName: (string) ($firstName ?? ''),
            lastName: (string) ($lastName ?? ''),
            avatarUrl: null
        );

        $resolution = $repo->resolveAccount($profile);

        if ($resolution->action === 'reject') {
            if (($resolution->reason ?? '') === OAuthException::ACCOUNT_NOT_LINKED && $cleanEmail !== null) {
                $existsStmt = $db->prepare('SELECT id FROM account WHERE email = ? LIMIT 1');
                $existsStmt->execute([$cleanEmail]);
                if ($existsStmt->fetchColumn()) {
                    http_response_code(409);
                    exit('An account already exists for this email. Please sign in with your password.');
                }
            }
            $_SESSION['flash_error'] = OAuthUiHelper::errorMessage(
                $resolution->reason ?? OAuthException::ACCOUNT_NOT_LINKED,
                ucfirst($profile->provider)
            );
            redirect('/login');
            return;
        }

        if (($resolution->action === 'login' || $resolution->action === 'link') && is_array($resolution->user) && !empty($resolution->user['id'])) {
            $userRow = $resolution->user;
            $userId = (string) $userRow['id'];
            $acctStatus = strtolower(trim((string) ($userRow['status'] ?? '')));
            if (in_array($acctStatus, ['suspended', 'banned', 'rejected', 'disabled', 'erased'], true)) {
                http_response_code(403);
                exit('Your account is currently ' . htmlspecialchars($acctStatus, ENT_QUOTES, 'UTF-8') . ' and cannot sign in.');
            }

            if ($acctStatus === 'pending_deletion') {
                $deletedAt = !empty($userRow['deleted_at']) ? strtotime((string) $userRow['deleted_at']) : 0;
                if ($deletedAt > 0 && (time() - $deletedAt) > (30 * 86400)) {
                    (new \App\services\DataErasureService($userId))->erase('system_grace_period_expired');
                    http_response_code(403);
                    exit('This account has passed its 30-day grace period and has been permanently deleted.');
                }
                $db->prepare("UPDATE account SET status = 'approved', deleted_at = NULL, updated_at = NOW() WHERE id = ?")
                    ->execute([$userId]);
            }

            $legacyCol = match ($profile->provider) {
                'google'   => 'google_id',
                'apple'    => 'apple_id',
                'facebook' => 'facebook_id',
                default    => null,
            };
            if ($legacyCol !== null && empty($userRow[$legacyCol])) {
                $updateSql = sprintf('UPDATE account SET `%s` = ? WHERE id = ?', $legacyCol);
                $db->prepare($updateSql)->execute([$providerId, $userId]);
            }

            // Enforce 2FA if enabled on the account
            $tfaStmt = $db->prepare("SELECT two_factor_auth FROM contact WHERE id = ? LIMIT 1");
            $tfaStmt->execute([$userId]);
            $twoFactorVal = $tfaStmt->fetchColumn();
            if (is_string($twoFactorVal) && strtolower(trim($twoFactorVal)) === 'on') {
                $userPayload = [
                    'id'            => $userId,
                    'email'         => (string) ($userRow['email'] ?? $cleanEmail ?? ''),
                    'role'          => 'users',
                    'token_version' => (int) ($userRow['token_version'] ?? 1),
                ];
                $_SESSION['auth']['pendingUser'] = $userPayload;
                $_SESSION['auth']['flow'] = 'login';
                $pathToSentCodeNotification = (string) ($_ENV['PATH_TO_SENT_CODE_NOTIFICATION'] ?? 'msg/code');
                try {
                    \Src\Token::generateSendTokenEmail($userPayload, $pathToSentCodeNotification);
                } catch (\Throwable $mailEx) {
                    $appEnv = strtolower((string) ($_ENV['APP_ENV'] ?? getenv('APP_ENV') ?: 'production'));
                    if (in_array($appEnv, ['local', 'development', 'testing'], true)) {
                        error_log('[OAuth 2FA] Non-prod SMTP bypass: ' . $mailEx->getMessage());
                    } else {
                        throw $mailEx;
                    }
                }
                redirect('/login/code');
                return;
            }

            // Log them in
            $this->loginUser($userId, $userRow);
        } else {
            if ($cleanEmail === null) {
                $_SESSION['flash_error'] = 'Sign-in did not return an email address. Please register manually.';
                redirect('/login');
                return;
            }

            // New user, store in session and redirect to register with context
            $_SESSION['oauth_pending'] = [
                'email'      => $cleanEmail,
                'firstName'  => $firstName ?? '',
                'lastName'   => $lastName ?? '',
                'provider'   => $profile->provider,
                'providerId' => $providerId,
            ];

            $query = ['oauth' => '1'];
            if (!empty($context['invite_token'])) {
                $query['invite'] = $context['invite_token'];
            }
            if (!empty($context['claim_node'])) {
                $query['claim_node'] = (string) $context['claim_node'];
            }
            if (!empty($context['ref_token'])) {
                $query['ref'] = $context['ref_token'];
            }

            redirect('/register?' . http_build_query($query));
        }
    }

    /** @param array<string, mixed> $userRow */
    private function loginUser(string $userId, array $userRow = []): void
    {
        // M-2 — defeat session fixation: the password path regenerates the id on
        // auth; the OAuth path must too, or an attacker who planted a session id
        // rides in on the victim's OAuth login.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        $db = Db::connect2();
        // Fetch family code
        $stmt = $db->prepare("SELECT famCode FROM personal WHERE id = ?");
        $stmt->execute([$userId]);
        $famCode = (string) $stmt->fetchColumn();

        $email = (string) ($userRow['email'] ?? '');
        $tokenVersion = (int) ($userRow['token_version'] ?? 1);

        $_SESSION['id'] = $userId;
        $_SESSION['manager_id'] = $userId;
        $_SESSION['auth'] = [
            'identifyCust' => $userId,
            'email' => $email,
            'codeVerified' => true,
            '2FA_token_ts' => time(),
            'type' => 'member',
        ];
        $getFamCode = \App\model\AllMembersData::getFamCode($userId);
        $famCodes = $getFamCode['famCode'] ?? [];
        if (!is_array($famCodes)) {
            $famCodes = $famCodes !== '' ? [$famCodes] : ($famCode !== '' ? [$famCode] : []);
        }

        $_SESSION['famCode'] = $famCode;
        $_SESSION['famCodes'] = $famCodes;
        $_SESSION['loggedIn'] = true;

        // Create JWT cookie with exact user payload expected by RoleMiddleware
        \Src\JwtHandler::issueLoginCookie([
            'id' => $userId,
            'email' => $email,
            'role' => 'users',
            'token_version' => $tokenVersion
        ]);

        if (!empty($famCode)) {
            try {
                $pStmt = $db->prepare("SELECT firstName, lastName, email, mobile, gender, day, month, year FROM personal p LEFT JOIN contact c ON c.id = p.id WHERE p.id = ?");
                $pStmt->execute([$userId]);
                $pData = $pStmt->fetch(\PDO::FETCH_ASSOC) ?: [];
                \App\services\FamilyClaimService::claimOrInitializeNode($famCode, $userId, $pData);
            } catch (\Throwable $e) {
                error_log("FamilyClaimService OAuth hook error: " . $e->getMessage());
            }
        }

        if (!empty($_COOKIE['fp_share_intent'])) {
            $intent = \App\controller\PostShareController::parseShareIntentCookie();
            if (!empty($intent['post_no']) && (int)$intent['post_no'] > 0) {
                $targetPost = (int)$intent['post_no'];
                setcookie('fp_share_intent', '', ['expires' => time() - 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
                redirect('/member/profilePage?post_no=' . $targetPost . '#post' . $targetPost);
                return;
            }
        }

        redirect('/profilePage');
    }
}
