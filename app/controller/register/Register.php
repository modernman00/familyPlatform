<?php
declare(strict_types=1);

namespace App\controller\register;

use App\model\RegisterTableData;
use Exception;
use Src\{ SubmitForm, Select, Db, CheckToken, Recaptcha, LoginUtility, CorsHandler, Limiter };
use Src\functionality\middleware\GetRequestData;
use Src\functionality\SendEmailFunctionality;
use Src\Exceptions\ValidationException;
use Src\Exceptions\RecaptchaException;

// testing

final class Register extends Db
{
    /**
     * GDPR-2 — UK GDPR (DPA 2018 s.9) sets 13 as the age at which a child can
     * consent to an "information society service" on their own. Below this they
     * must be added to the tree by a parent/guardian, not self-register. The
     * DPIA may raise this; change it here if so.
     */
    private const MIN_SELF_REGISTER_AGE = 13;

    public function index(): void
    {
        try {

            $_SESSION['register'] = true;

            if (($_GET['fresh'] ?? '') === '1') {
                \App\controller\PostShareController::clearShareIntentCookie();
                unset($_SESSION['invite_token']);
                $_SESSION['register_fresh'] = true;
                header('Location: /register', true, 302);
                return;
            }
            $skipLocalDemo = !empty($_SESSION['register_fresh']);
            unset($_SESSION['register_fresh']);

            // to retain values in the input 
            if (isset($_POST['submit'])) {
                $registerPostData = $_POST;
                \Src\Utility::view('registration/register', ['registerPostData' => $registerPostData]);
            } elseif (isset($_SESSION['oauth_pending'])) {
                $oauth = $_SESSION['oauth_pending'];
                $randomPass = bin2hex(random_bytes(8)) . 'A1!'; // Meets complexity
                $registerPostData = [
                    'firstName' => $oauth['firstName'],
                    'lastName' => $oauth['lastName'],
                    'email' => $oauth['email'],
                    'password' => $randomPass,
                    'confirm_password' => $randomPass
                ];

                // Invited relatives who chose "Continue with Google/Apple/Facebook"
                // come back here with ?invite=… — keep their family code and tree
                // node, otherwise they land on a blank "join" step.
                $inviteTokenError = null;
                if (!empty($_GET['invite']) && is_string($_GET['invite'])) {
                    try {
                        Limiter::limit('invite_token_' . (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
                        $tokenData = \App\services\InviteTokenService::peek((string)$_GET['invite']);
                        if ($tokenData) {
                            $_SESSION['invite_token'] = (string)$_GET['invite'];
                            $registerPostData['famCode'] = $tokenData['family_code'];
                            $registerPostData['claim_node'] = $tokenData['node_id'] ?? null;
                            $oauthSurname = self::getFamilySurnameByCode((string)$tokenData['family_code']);
                            if ($oauthSurname) {
                                $registerPostData['familySurname'] = $oauthSurname;
                            }
                        } else {
                            $inviteTokenError = 'This invite link has expired or is invalid. Please ask your family member to send a new one.';
                        }
                    } catch (\Throwable $e) {
                        error_log('[Register] OAuth invite token error: ' . $e->getMessage());
                        $inviteTokenError = 'This invite link has expired or is invalid. Please ask your family member to send a new one.';
                    }
                }

                // Fallback: legacy signed invite_token on OAuth flow
                if (empty($registerPostData['famCode']) && !empty($_GET['invite_token']) && is_string($_GET['invite_token'])) {
                    $tokenData = \App\services\FamilyClaimService::verifySignedInviteToken((string)$_GET['invite_token']);
                    if ($tokenData) {
                        $registerPostData['famCode'] = $tokenData['family_code'];
                        $registerPostData['claim_node'] = $tokenData['node_id'];
                    }
                }

                // Preserve ?famCode= on OAuth flow
                if (empty($registerPostData['famCode']) && !empty($_GET['famCode']) && is_string($_GET['famCode'])) {
                    $sanitizedCode = (string)preg_replace('/[^A-Za-z0-9]/', '', $_GET['famCode']);
                    if ($sanitizedCode !== '') {
                        $resolvedCode = \App\services\FamilyCodeRenameService::resolveAlias(\Src\Db::connect2(), $sanitizedCode);
                        $registerPostData['famCode'] = $resolvedCode === strtoupper($sanitizedCode) ? $sanitizedCode : $resolvedCode;
                    }
                }

                // Preserve signed fp_share_intent cookie on OAuth flow
                if (empty($registerPostData['famCode']) && !empty($_COOKIE['fp_share_intent'])) {
                    $intent = \App\controller\PostShareController::parseShareIntentCookie();
                    if (!empty($intent['famCode'])) {
                        $sanitizedCode = (string)preg_replace('/[^A-Za-z0-9]/', '', $intent['famCode']);
                        if ($sanitizedCode !== '') {
                            $resolvedCode = \App\services\FamilyCodeRenameService::resolveAlias(\Src\Db::connect2(), $sanitizedCode);
                            $registerPostData['famCode'] = $resolvedCode === strtoupper($sanitizedCode) ? $sanitizedCode : $resolvedCode;
                        }
                    }
                }

                // Preserve ?claim_node= on OAuth flow
                if (empty($registerPostData['claim_node']) && !empty($_GET['claim_node']) && is_numeric($_GET['claim_node'])) {
                    $registerPostData['claim_node'] = (int)$_GET['claim_node'];
                }

                if (!empty($registerPostData['famCode']) && empty($registerPostData['familySurname'])) {
                    $oauthSurname = self::getFamilySurnameByCode((string)$registerPostData['famCode']);
                    if ($oauthSurname) {
                        $registerPostData['familySurname'] = $oauthSurname;
                    }
                }
                if (empty($registerPostData['familySurname']) && !empty($registerPostData['lastName'])) {
                    $registerPostData['familySurname'] = $registerPostData['lastName'];
                }
                \Src\Utility::view('registration/register', ['registerPostData' => $registerPostData, 'inviteTokenError' => $inviteTokenError]);
            } else {
                $registerPostData = [];
                $inviteTokenError = null;

                // Handle new opaque invite token (InviteTokenService)
                if (!empty($_GET['invite'])) {
                    // Rate-limit invite token enumeration (use REMOTE_ADDR to prevent header spoofing)
                    $clientIp = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
                    try {
                        Limiter::limit('invite_token_' . $clientIp);
                    } catch (\Src\Exceptions\TooManyRequestsException $e) {
                        $inviteTokenError = 'Too many invite link attempts. Please try again later.';
                        \Src\Utility::view('registration/register', [
                            'registerPostData' => [],
                            'inviteTokenError' => $inviteTokenError
                        ]);
                        return;
                    }

                    try {
                        $tokenData = \App\services\InviteTokenService::peek((string)$_GET['invite']);
                        if ($tokenData) {
                            $_SESSION['invite_token'] = (string)$_GET['invite'];
                            $registerPostData['famCode'] = $tokenData['family_code'];
                            $registerPostData['firstName'] = $tokenData['first_name'] ?? '';
                            $registerPostData['lastName'] = $tokenData['last_name'] ?? '';
                            $registerPostData['email'] = $tokenData['email'] ?? '';
                            $registerPostData['claim_node'] = $tokenData['node_id'] ?? null;
                        } else {
                            $inviteTokenError = 'This invite link has expired or is invalid. Please ask your family member to send a new one.';
                        }
                    } catch (\Throwable $e) {
                        error_log('[Register] Invite token error: ' . $e->getMessage());
                        $inviteTokenError = 'This invite link has expired or is invalid. Please ask your family member to send a new one.';
                    }
                }

                // Fallback: Handle legacy signed invite_token (FamilyClaimService)
                if (empty($registerPostData) && !empty($_GET['invite_token'])) {
                    $tokenData = \App\services\FamilyClaimService::verifySignedInviteToken((string)$_GET['invite_token']);
                    if ($tokenData) {
                        $registerPostData['famCode'] = $tokenData['family_code'];
                        $registerPostData['firstName'] = $tokenData['first_name'];
                        $registerPostData['lastName'] = $tokenData['last_name'];
                        $registerPostData['email'] = $tokenData['email'];
                        $registerPostData['claim_node'] = $tokenData['node_id'];
                    }
                }

                // Backward compatibility: Support legacy ?famCode=&name= URLs from WhatsApp/SMS shares
                if (empty($registerPostData['famCode']) && !empty($_GET['famCode'])) {
                    $rawCode = is_string($_GET['famCode'])
                        ? $_GET['famCode']
                        : (is_array($_GET['famCode']) && is_string(reset($_GET['famCode'])) ? (string)reset($_GET['famCode']) : '');
                    $sanitizedCode = (string)preg_replace('/[^A-Za-z0-9]/', '', $rawCode);
                    if ($sanitizedCode !== '') {
                        $resolvedCode = \App\services\FamilyCodeRenameService::resolveAlias(\Src\Db::connect2(), $sanitizedCode);
                        // keep the visitor's casing unless the code was renamed
                        $registerPostData['famCode'] = $resolvedCode === strtoupper($sanitizedCode) ? $sanitizedCode : $resolvedCode;
                    }
                }

                // Automatic share intent rehydration: check signed fp_share_intent cookie
                if (empty($registerPostData['famCode']) && !empty($_COOKIE['fp_share_intent'])) {
                    $intent = \App\controller\PostShareController::parseShareIntentCookie();
                    if (!empty($intent['famCode'])) {
                        $sanitizedCode = (string)preg_replace('/[^A-Za-z0-9]/', '', $intent['famCode']);
                        if ($sanitizedCode !== '') {
                            $resolvedCode = \App\services\FamilyCodeRenameService::resolveAlias(\Src\Db::connect2(), $sanitizedCode);
                            $registerPostData['famCode'] = $resolvedCode === strtoupper($sanitizedCode) ? $sanitizedCode : $resolvedCode;
                        }
                    }
                }
                if (empty($registerPostData['firstName']) && !empty($_GET['name']) && is_string($_GET['name'])) {
                    $cleaned = checkInput($_GET['name']);
                    $rawName = is_string($cleaned) ? trim($cleaned) : '';
                    if ($rawName !== '') {
                        $parts = explode(' ', $rawName, 2);
                        $registerPostData['firstName'] = $parts[0];
                        if (isset($parts[1]) && $parts[1] !== '') {
                            $registerPostData['lastName'] = $parts[1];
                        }
                    }
                }

                if (!empty($registerPostData['famCode'])) {
                    $famCodeRaw = $registerPostData['famCode'];
                    // GET params can arrive as a plain string or as an array (e.g. ?famCode[]=X).
                    // PHPStan tells us the union type here is non-empty-array|non-falsy-string.
                    if (is_string($famCodeRaw)) {
                        $famCodeStr = $famCodeRaw;
                    } else {
                        // Must be a non-empty-array at this point.
                        $first = reset($famCodeRaw);
                        $famCodeStr = is_string($first) ? $first : '';
                    }
                    if ($famCodeStr !== '') {
                        $familySurname = self::getFamilySurnameByCode($famCodeStr);
                        if ($familySurname) {
                            $registerPostData['familySurname'] = $familySurname;
                        }
                    }
                }
                if (empty($registerPostData['familySurname']) && !empty($registerPostData['lastName'])) {
                    $registerPostData['familySurname'] = $registerPostData['lastName'];
                }

                $env = getenv('APP_ENV');
                if (($env === 'development' || $env === 'local') && !$skipLocalDemo && empty($registerPostData) && empty($_GET)) {
                    $registerPostData = [
                        'firstName' => 'John',
                        'lastName' => 'Doe',
                        'famCode' => 'DOE123',
                        'email' => 'john.doe@example.com',
                        'mobile' => '447809650814',
                        'password' => 'Password123!',
                        'confirm_password' => 'Password123!',
                        'day' => '12',
                        'month' => 'Mar',
                        'year' => '1990',
                        'gender' => 'Male',
                    ];
                }
                \Src\Utility::view('registration/register', ['registerPostData' => $registerPostData, 'inviteTokenError' => $inviteTokenError]);
            }
        } catch (\Throwable $e) {

            showError($e);
        }
    }

    public function nextStep(): void
    {
        try {
            $_SESSION['register'] = false;
            if (empty($_SESSION['id']) || empty($_SESSION['firstName'])) {
                redirect('/login');
                return;
            }
            \Src\Utility::view('registration/nextStep');
        } catch (\Throwable $e) {
            showError($e);
        }
    }

    /**
     * 
     * @param mixed $array this is the POST Data 
     * @param mixed $table database table
     * @param mixed|null $data check len (max and min)
     * @return void 
     */
    public function processForm()
    {
        CorsHandler::setHeaders();
        try {
            $input = GetRequestData::getRequestData();
            \App\controller\BaseController::validateCsrf($input);
            try {
                \Src\functionality\middleware\Validator::requireKeys($input, ['firstName', 'lastName', 'country', 'mobile', 'email', 'password', 'confirm_password']);
            } catch (\InvalidArgumentException|\TypeError $e) {
                throw new \Src\Exceptions\BadRequestException($e->getMessage());
            }
            try {
                Recaptcha::verifyCaptchaEnterprise($input, 'SUBMIT');
            } catch (RecaptchaException $re) {
                throw new ValidationException('Security verification failed. Please refresh the page and try again.');
            }

            // "Join my family" with a code that doesn't exist: still create the
            // account, but as its own new family (server-generated code) rather
            // than founding a family under the mistyped code. The response tells
            // the person to link to the right family code afterwards.
            $wantsJoin = (string)($input['account_type'] ?? '') === 'join';
            $unmatchedFamCode = '';
            if ($wantsJoin && !empty($input['famCode']) && is_string($input['famCode'])) {
                $typedCode = trim($input['famCode']);
                $joinCheck = new \App\service\FamilyCodeApprovalService(self::connect2());
                if ($typedCode !== '' && !$joinCheck->familyCodeExists($typedCode)) {
                    $unmatchedFamCode = mb_substr((string)preg_replace('/[^A-Za-z0-9]/', '', $typedCode), 0, 30);
                    $input['famCode'] = '';
                }
            }

            unset($input['action'], $input['siteKey'], $input['account_type'], $input['checkbox']);

            // Auto-generate family code if creating a new family (familySurname or lastName provided, no famCode)
            if (empty($input['famCode']) && (!empty($input['familySurname']) || !empty($input['lastName']))) {
                $rawSurname = !empty($input['familySurname']) ? (string)$input['familySurname'] : (string)$input['lastName'];
                $cleaned = preg_replace('/[^A-Za-z]/', '', $rawSurname);
                $prefix = mb_strtoupper((string)$cleaned);
                if (mb_strlen($prefix) < 3) {
                    $prefix = str_pad($prefix, 3, 'X', STR_PAD_RIGHT);
                } else {
                    $prefix = mb_substr($prefix, 0, 3);
                }

                $dbCheck = self::connect2();
                $attempts = 0;
                do {
                    $randomBytes = bin2hex(random_bytes(4));
                    $randomDigits = (int)hexdec(mb_substr($randomBytes, 0, 4)) % 10000;
                    $candidateCode = $prefix . str_pad((string)$randomDigits, 4, '0', STR_PAD_LEFT);
                    if ($attempts >= 3) {
                        // Expand to alphanumeric suffix if collisions persist
                        $candidateCode = $prefix . strtoupper(bin2hex(random_bytes(2)));
                    }
                    $checkStmt = $dbCheck->prepare('SELECT COUNT(*) FROM personal WHERE famCode = ?');
                    $checkStmt->execute([$candidateCode]);
                    $codeExists = ((int)$checkStmt->fetchColumn()) > 0;
                    $attempts++;
                } while ($codeExists && $attempts < 10);

                $input['famCode'] = $candidateCode;
            }

            // set application id
            $generateId = $this->setId($input, "firstName", 'account');
            $data = $this->dataToCheck();

            // Registration optional/auxiliary fields that must not trigger required-field validation in Sanitise
            $optionalFields = [
                'familySurname',
                'inviter_first_name',
                'inviter_last_name',
                'inviter_email_or_mobile',
                'temporary_code',
                'joining_via_invitation',
                'claim_node',
                'website_hp',
                'gender',
            ];

            // Sanitise the data and get the cleaned data
            $cleanData = LoginUtility::getSanitisedInputData($generateId, $data, $optionalFields);

            if (isset($cleanData['gender'])) {
                $cleanData['gender'] = \App\services\FamilyGraphService::normaliseGender((string)$cleanData['gender'], 'Other');
            }

            // Normalize mobile to E.164 with country awareness
            if (!empty($cleanData['mobile'])) {
                $cleanData['mobile'] = \App\classes\PhoneUtility::toE164((string)$cleanData['mobile'], (string)($cleanData['country'] ?? ''));
            }

            // hash the password and confirm_password fields
            $cleanData = hashPasswordsInArray($cleanData);

            // GDPR-2 — age gate. A child under the Art. 8 age of consent cannot
            // self-register; a parent/guardian adds them to the tree instead.
            $this->assertOldEnoughToRegister(
                (string) ($cleanData['day'] ?? ''),
                (string) ($cleanData['month'] ?? ''),
                (string) ($cleanData['year'] ?? '')
            );

            // Determine initial family status.
            // Server-side invariant: If the family code already exists in the database,
            // the status MUST be 'pending' without exception.
            // Only brand new families founded by the user (generating a fresh, unused code) can start as 'approved'.
            $candidateFamCode = trim((string)($cleanData['famCode'] ?? ''));
            $approvalServiceCheck = new \App\service\FamilyCodeApprovalService(self::connect2());
            $isExistingFamily = $candidateFamCode !== '' && $approvalServiceCheck->familyCodeExists($candidateFamCode);

            $joiningViaInvitation = $isExistingFamily;
            $cleanData['familyStatus'] = $joiningViaInvitation ? 'pending' : 'approved';

            // Rate-limit before probing email existence to throttle enumeration
            Limiter::limit($cleanData['email']);

            // check if the email already exists
            if (checkEmailExist($cleanData['email'])) {
                throw new ValidationException("Your email ({$cleanData['email']}) is already registered. Please sign in or reset your password.");
            }

            $firstName = $cleanData['firstName'];
            // time to submit the input data to database

            $getTableData = RegisterTableData::createRegisterTable($cleanData);

            if (isset($_SESSION['oauth_pending'])) {
                $provider = $_SESSION['oauth_pending']['provider'];
                $providerId = $_SESSION['oauth_pending']['providerId'];
                if ($provider === 'google') {
                    $getTableData['account']['google_id'] = $providerId;
                } else if ($provider === 'facebook') {
                    $getTableData['account']['facebook_id'] = $providerId;
                } else if ($provider === 'apple') {
                    $getTableData['account']['apple_id'] = $providerId;
                }
                // Optional: make password null, but we prefilled a secure random one so it's fine.
            }

            $dbConnection = self::connect2();
            $dbConnection->beginTransaction();

            try {
                foreach ($getTableData as $tableName => $tableData) {
                    if (!SubmitForm::submitForm($tableName, $tableData)) {
                        throw new Exception("$tableName didn't submit");
                    }
                }

                $dbConnection->commit();

                \App\controller\PostShareController::clearShareIntentCookie();

                // Consume single-use invite token if registration used one
                $inviteTokenToConsume = $_SESSION['invite_token'] ?? ($input['invite'] ?? ($_GET['invite'] ?? null));
                if (is_string($inviteTokenToConsume) && strlen(trim($inviteTokenToConsume)) === 64 && ctype_xdigit(trim($inviteTokenToConsume))) {
                    try {
                        \App\services\InviteTokenService::consume(trim($inviteTokenToConsume));
                        unset($_SESSION['invite_token']);
                    } catch (\Throwable $consumeEx) {
                        error_log('[Register.php] InviteTokenService::consume warning: ' . $consumeEx->getMessage());
                    }
                }

                // Record creator in family_codes when founding a new family code
                if (!$joiningViaInvitation && !empty($cleanData['famCode'])) {
                    try {
                        $normCode = \App\services\FamilyCodeRenameService::normalise((string)$cleanData['famCode']);
                        if ($normCode !== '') {
                            $stmtRegCode = $dbConnection->prepare(
                                "INSERT INTO family_codes (code, kind, created_by) VALUES (?, 'primary', ?)
                                 ON DUPLICATE KEY UPDATE created_by = IF(created_by IS NULL OR created_by = '', VALUES(created_by), created_by)"
                            );
                            $stmtRegCode->execute([$normCode, (string)$cleanData['id']]);
                        }
                    } catch (\Throwable $regCodeEx) {
                        error_log('[Register.php] family_codes creator record warning: ' . $regCodeEx->getMessage());
                    }
                }

                // Immediate Auto-Claim & Tree Node initialization ONLY for approved creators of a new family.
                // Pending members will have their node claimed upon approval in FamilyCodeApprovalService::approveRequest().
                if ($cleanData['familyStatus'] === 'approved') {
                    try {
                        $claimNodeId = !empty($input['claim_node']) ? (int)$input['claim_node'] : null;
                        \App\services\FamilyClaimService::claimOrInitializeNode(
                            (string)$cleanData['famCode'],
                            (string)$cleanData['id'],
                            $cleanData,
                            $claimNodeId
                        );
                    } catch (\Throwable $e) {
                        error_log("FamilyClaimService registration error: " . $e->getMessage());
                    }
                }

                // If registered with immediate approved status, broadcast join announcement if other family members exist
                if (!$joiningViaInvitation && !empty($cleanData['famCode'])) {
                    try {
                        \App\services\FamilyJoinAnnouncementService::broadcastNewMemberAnnouncement(
                            (string)$cleanData['famCode'],
                            (string)$cleanData['id']
                        );
                    } catch (\Throwable $annEx) {
                        error_log('[Register.php] Direct join announcement warning: ' . $annEx->getMessage());
                    }
                }

                // If joining via invitation, create the approval request & notify the inviter
                if ($joiningViaInvitation && !empty($cleanData['famCode'])) {
                    try {
                        $approvalService = new \App\service\FamilyCodeApprovalService($dbConnection);
                        $notificationService = new \App\service\NotificationService($dbConnection);

                        $inviterFirstName = trim((string)($input['inviter_first_name'] ?? ''));
                        $inviterLastName  = trim((string)($input['inviter_last_name'] ?? ''));
                        $inviterContact   = trim((string)($input['inviter_email_or_mobile'] ?? ''));

                        $approvalData = $approvalService->createApprovalRequest(
                            (string)$cleanData['id'],
                            (string)$cleanData['famCode'],
                            $inviterFirstName,
                            $inviterLastName,
                            $inviterContact
                        );

                        $inviter = $approvalService->findMatchingInviter(
                            (string)$cleanData['famCode'],
                            $inviterFirstName,
                            $inviterLastName,
                            $inviterContact
                        );

                        // Resolve the family code creator from family_codes.created_by first,
                        // falling back to the earliest registered member (a.created_at ASC, NOT string p.id ASC).
                        $creatorRow = null;
                        $stmtCreator = $dbConnection->prepare(
                            "SELECT a.id, p.firstName, p.lastName, COALESCE(NULLIF(TRIM(a.email), ''), c.email) AS email
                             FROM family_codes fc
                             JOIN account a ON a.id = fc.created_by
                             LEFT JOIN personal p ON p.id = a.id
                             LEFT JOIN contact c ON c.id = a.id
                             WHERE UPPER(TRIM(REPLACE(fc.code, '#', ''))) = UPPER(TRIM(REPLACE(?, '#', '')))
                               AND fc.created_by IS NOT NULL
                               AND a.deleted_at IS NULL
                             LIMIT 1"
                        );
                        $stmtCreator->execute([(string)$cleanData['famCode']]);
                        $foundCreator = $stmtCreator->fetch(\PDO::FETCH_ASSOC);
                        if (is_array($foundCreator) && !empty($foundCreator['id'])) {
                            $creatorRow = $foundCreator;
                        }

                        if (!$creatorRow) {
                            $stmtManager = $dbConnection->prepare(
                                "SELECT a.id, p.firstName, p.lastName, COALESCE(NULLIF(TRIM(a.email), ''), c.email) AS email
                                 FROM personal p
                                 JOIN account a ON a.id = p.id
                                 LEFT JOIN contact c ON c.id = p.id
                                 WHERE UPPER(TRIM(REPLACE(p.famCode, '#', ''))) = UPPER(TRIM(REPLACE(?, '#', '')))
                                   AND a.deleted_at IS NULL
                                 ORDER BY a.created_at ASC, a.no ASC LIMIT 1"
                            );
                            $stmtManager->execute([(string)$cleanData['famCode']]);
                            $foundManager = $stmtManager->fetch(\PDO::FETCH_ASSOC);
                            if (is_array($foundManager) && !empty($foundManager['id'])) {
                                $creatorRow = $foundManager;
                            }
                        }

                        if (!$inviter && $creatorRow) {
                            $inviter = $creatorRow;
                        }

                        $newUserInfo = [
                            'id' => (string)$cleanData['id'],
                            'firstName' => (string)($cleanData['firstName'] ?? ''),
                            'lastName'  => (string)($cleanData['lastName'] ?? ''),
                            'email'     => (string)($cleanData['email'] ?? '')
                        ];

                        $notifiedApproverIds = [];
                        if ($inviter && !empty($inviter['id'])) {
                            $inviterId = (string)$inviter['id'];
                            $notifiedApproverIds[$inviterId] = true;
                            $approvalService->setApproverId((int)$approvalData['request_id'], $inviterId);
                            $notificationService->sendFamilyApprovalNotification(
                                $inviterId,
                                $newUserInfo,
                                (int)$approvalData['request_id'],
                                (string)$cleanData['famCode'],
                                (string)$approvalData['approval_token']
                            );
                        }

                        // Always also notify the family code creator if distinct from the matched inviter
                        if (is_array($creatorRow)) {
                            $creatorId = (string)$creatorRow['id'];
                            if (!isset($notifiedApproverIds[$creatorId])) {
                                $notificationService->sendFamilyApprovalNotification(
                                    $creatorId,
                                    $newUserInfo,
                                    (int)$approvalData['request_id'],
                                    (string)$cleanData['famCode'],
                                    (string)$approvalData['approval_token']
                                );
                            }
                        }
                    } catch (\Throwable $approvalEx) {
                        error_log('[Register.php] Approval request creation warning: ' . $approvalEx->getMessage());
                    }
                }

                // Check if user came via a friend recommendation referral
                $pendingRef = $_SESSION['pending_referral'] ?? null;
                if (is_array($pendingRef) && !empty($pendingRef['inviter_id']) && !empty($pendingRef['token'])) {
                    try {
                        \App\services\FamilyRecommendationService::recordSuccessfulRecommendation(
                            (string) $pendingRef['inviter_id'],
                            (string) $cleanData['id'],
                            (string) $cleanData['famCode'],
                            (string) $pendingRef['token']
                        );
                        unset($_SESSION['pending_referral']);
                    } catch (\Throwable $refEx) {
                        error_log('[Register.php] Recommendation record warning: ' . $refEx->getMessage());
                    }
                }

                $welcomeFirstName = !empty($cleanData['firstName']) ? trim((string)$cleanData['firstName']) : 'Family Member';
                if (!empty($_SESSION['founder_attribution']) && is_array($_SESSION['founder_attribution'])) {
                    try {
                        \Src\AuditLogger::log('signup_attribution', array_merge(
                            ['app' => 'familyplatform', 'user_id' => (string) ($cleanData['id'] ?? '')],
                            $_SESSION['founder_attribution']
                        ));
                        unset($_SESSION['founder_attribution']);
                    } catch (\Throwable $attrEx) {
                        error_log('[Register.php] Attribution log warning: ' . $attrEx->getMessage());
                    }
                }
                $welcomeSubject = "Welcome to your family dynasty, {$welcomeFirstName}! 🌳 Your private sanctuary is ready";
                // The account is already committed at this point. A failed
                // welcome email (bad mailbox, SMTP outage) must not turn a
                // successful sign-up into an error screen, or leak SMTP details.
                try {
                    SendEmailFunctionality::email("msg/appSub", $welcomeSubject, $cleanData, 'member');
                } catch (\Throwable $mailEx) {
                    // Class name only: SMTP messages echo the recipient address (PII).
                    error_log('[Register.php] Welcome email failed for account ' . (string)$cleanData['id'] . ' (' . get_class($mailEx) . ')');
                }

                $unmatchedNote = $unmatchedFamCode !== ''
                    ? " We couldn't find the family code {$unmatchedFamCode}, so you aren't linked to your relatives yet. Ask them for the right family code, then find them under All Members and request to join their family."
                    : '';

                if (isset($_SESSION['oauth_pending'])) {
                    $pendingOauth = $_SESSION['oauth_pending'];
                    if (is_array($pendingOauth) && !empty($pendingOauth['provider']) && !empty($pendingOauth['providerId'])) {
                        try {
                            $oauthRepo = new \Src\Auth\OAuth\OAuthAccountRepository(
                                pdo: Db::connect2(),
                                userTable: 'account',
                                idColumn: 'id',
                                emailColumn: 'email'
                            );
                            $oauthRepo->linkProviderAccount(
                                (string) $cleanData['id'],
                                new \Src\Auth\OAuth\OAuthUserProfile(
                                    provider: strtolower(trim((string) $pendingOauth['provider'])),
                                    providerAccountId: (string) $pendingOauth['providerId'],
                                    email: (string) ($pendingOauth['email'] ?? $cleanData['email'] ?? ''),
                                    emailVerified: true,
                                    displayName: trim((string) ($cleanData['firstName'] ?? '') . ' ' . (string) ($cleanData['lastName'] ?? '')),
                                    firstName: (string) ($cleanData['firstName'] ?? ''),
                                    lastName: (string) ($cleanData['lastName'] ?? ''),
                                    avatarUrl: null
                                )
                            );
                        } catch (\Throwable $oauthLinkEx) {
                            error_log('[Register.php] oauth_accounts backfill warning: ' . $oauthLinkEx->getMessage());
                        }
                    }
                    unset($_SESSION['oauth_pending']);

                    if (session_status() === PHP_SESSION_ACTIVE) {
                        session_regenerate_id(true);
                    }

                    sessSet('id', $cleanData['id']);
                    sessSet('manager_id', $cleanData['id']);
                    sessSet('loggedIn', true);

                    if ($joiningViaInvitation) {
                        sessSet('famCode', '');
                        sessSet('famCodes', []);
                        sessSet('is_pending_approval', true);
                        \Src\JwtHandler::issueLoginCookie(['id' => $cleanData['id'], 'role' => 'users']);
                        msgSuccess(200, "Registration complete! You can sign in while awaiting approval.", "/profilePage");
                    } else {
                        sessSet('famCode', $cleanData['famCode']);
                        sessSet('famCodes', [(string)$cleanData['famCode']]);
                        \Src\JwtHandler::issueLoginCookie(['id' => $cleanData['id'], 'role' => 'users']);
                        msgSuccess(200, "Registration complete." . $unmatchedNote . " Redirecting to your profile...", "/profilePage");
                    }
                } else {
                    if ($joiningViaInvitation) {
                        unset($_SESSION['id'], $_SESSION['loggedIn'], $_SESSION['manager_id']);
                        $successMsg = "Hello $firstName - Your registration is complete! An approval request has been sent to your family member. You can sign in to view your approval status, nudge your approver, and personalise your profile.";
                        msgSuccess(200, $successMsg, "/login");
                    } else {
                        // Creating a new family — auto-login immediately and redirect to dashboard
                        if (session_status() === PHP_SESSION_ACTIVE) {
                            session_regenerate_id(true);
                        }

                        sessSet('id', (string)$cleanData['id']);
                        sessSet('manager_id', (string)$cleanData['id']);
                        sessSet('famCode', (string)$cleanData['famCode']);
                        sessSet('loggedIn', true);

                        \Src\JwtHandler::issueLoginCookie([
                            'id' => (string)$cleanData['id'],
                            'email' => (string)($cleanData['email'] ?? ''),
                            'role' => 'users',
                            'token_version' => 1
                        ]);

                        header('Content-Type: application/json');
                        http_response_code(200);
                        echo json_encode([
                            'status' => 'success',
                            'message' => $unmatchedFamCode !== ''
                                ? "Hello $firstName - Your account has been created." . $unmatchedNote
                                : "Hello $firstName - Your family has been created!",
                            'family_code' => (string)$cleanData['famCode'],
                            'code_not_found' => $unmatchedFamCode,
                            'show_code_modal' => true,
                            'redirect' => '/profilePage'
                        ]);
                        return;
                    }
                }


            } catch (\Throwable $th) {
                if ($dbConnection->inTransaction()) {
                    $dbConnection->rollBack();
                }
                msgException(500, $th->getMessage());
            }
        } catch (\Throwable $th) {
            showError($th);
        }
    }


    /**
     * @return array{min: list<int>, max: list<int>, data: list<string>}
     */
    private function dataToCheck(): array
    {
        return [
            'min' => [2, 2, 2, 7, 7, 7, 4],
            'max' => [35, 35, 30, 25, 50, 50, 20],
            'data' => [
                'firstName', 'lastName', 'country', 'mobile', 'email', 'password', 'famCode'
            ]
        ];
    }



    /**
     * Reject self-registration by anyone under the Art. 8 age of consent.
     *
     * Accepts the three parts posted by the shared-lib `birthday` field
     * (`day` = 1–31, `month` = "Jan".."Dec" or 1–12, `year` = 4-digit).
     *
     * @throws \Src\Exceptions\BadRequestException when the date is missing,
     *         malformed, in the future, or the person is younger than
     *         self::MIN_SELF_REGISTER_AGE.
     */
    private function assertOldEnoughToRegister(string $day, string $month, string $year): void
    {
        $monthMap = [
            'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6,
            'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12,
        ];

        $d = (int) trim($day);
        $m = $monthMap[strtolower(substr(trim($month), 0, 3))] ?? (int) trim($month);
        $y = (int) trim($year);

        if ($d < 1 || $m < 1 || $m > 12 || $y < 1900 || !checkdate($m, $d, $y)) {
            throw new \Src\Exceptions\BadRequestException('Please select a valid date of birth.');
        }

        $dob   = new \DateTimeImmutable(\sprintf('%04d-%02d-%02d', $y, $m, $d));
        $today = new \DateTimeImmutable('today');

        if ($dob > $today) {
            throw new \Src\Exceptions\BadRequestException('Your date of birth cannot be in the future.');
        }

        if ($dob->diff($today)->y < self::MIN_SELF_REGISTER_AGE) {
            throw new \Src\Exceptions\BadRequestException(
                'You must be at least ' . self::MIN_SELF_REGISTER_AGE
                . ' to create your own account. Ask a parent or guardian to '
                . 'register and add you to the family tree.'
            );
        }
    }

    /**
     * Summary of setId
     * @param array $postData - array data from the input form
     * @param string|int $name - the input name 
     * @param string $table = the db table to save the id 
     * @throws ValidationException
     * @return array
     */
    private function setId(array $postData, string|int $name, string $table): array
    {

        $sanitiseName = ($postData["$name"]) ? checkInput($postData["$name"]) : throw new ValidationException("Please provide your {$name}.");
        $sanitiseName = is_string($sanitiseName) ? $sanitiseName : '';

        $idName = preg_replace('/[^A-Za-z ]/', '', $sanitiseName) ?? '';

        do {
            $id = random_int(1000, 900000);
            $id .= strtoupper($idName);

            //check if the reference number exist
            $query = Select::formAndMatchQuery(selection: 'SELECT_COUNT_ONE', table: $table, identifier1: 'id');
            $idCheck = Select::selectFn2($query, [$id]);
        } while (count($idCheck) > 0);

        $postData['id'] = $id;
        return $postData;
    }

    /**
     * Check if a contact (mobile or email) exists in the database.
     * Used asynchronously on the registration form to avoid leaking PII.
     */
    public function checkContact(): void
    {
        CorsHandler::setHeaders();
        try {
            // SEC-5 — this endpoint is an unauthenticated "does this contact
            // exist?" oracle. Throttle per IP so it can't be swept to enumerate
            // the member base. 30 checks / 5 min is well above a real form fill.
            try {
                Limiter::limit(\Src\Utility::getUserIpAddr());
            } catch (\Src\Exceptions\TooManyRequestsException $e) {
                http_response_code(429);
                echo json_encode(['status' => 'error', 'message' => 'Too many requests. Please slow down.']);
                return;
            }

            // Read JSON payload
            $rawInput = file_get_contents('php://input');
            $input = $rawInput !== false ? json_decode($rawInput, true) : null;
            if (!is_array($input)) {
                echo json_encode(['status' => 'error', 'message' => 'Invalid JSON']);
                return;
            }

            $mobile = !empty($input['mobile']) ? checkInput($input['mobile']) : null;
            $email = !empty($input['email']) ? checkInput($input['email']) : null;
            
            if (!$mobile && !$email) {
                echo json_encode(['status' => 'error', 'message' => 'No mobile or email provided']);
                return;
            }

            $dbConnection = self::connect2();

            $exists = false;
            
            if (is_string($mobile) && $mobile !== '') {
                $e164 = \App\classes\PhoneUtility::toE164($mobile);
                $trailing9 = strlen($e164) >= 9 ? substr($e164, -9) : $e164;
                $stmt = $dbConnection->prepare("SELECT COUNT(*) FROM contact WHERE mobile = ? OR mobile = ? OR mobile LIKE ?");
                $stmt->execute([$mobile, $e164, '%' . $trailing9]);
                if ($stmt->fetchColumn() > 0) {
                    $exists = true;
                }
            } 
            
            if (is_string($email) && $email !== '' && !$exists) {
                $stmt = $dbConnection->prepare("SELECT COUNT(*) FROM contact WHERE email = ?");
                $stmt->execute([$email]);
                if ($stmt->fetchColumn() > 0) {
                    $exists = true;
                }
            }

            echo json_encode(['status' => 'success', 'exists' => $exists]);
            return;
            
        } catch (\Throwable $th) {
            error_log((string)$th);
            echo json_encode(['status' => 'error', 'message' => 'An internal error occurred']);
            return;
        }
    }

    /**
     * Resolves the family surname associated with a given family code from database tables.
     */
    public static function getFamilySurnameByCode(string $famCode): ?string
    {
        $famCode = trim($famCode);
        if ($famCode === '') {
            return null;
        }

        try {
            $db = self::connect2();

            // 1. Check if this is a registered birth family code in otherFamily (maiden name)
            $stmtBirth = $db->prepare("SELECT maiden_name FROM otherFamily WHERE otherFamCode = ? AND maiden_name IS NOT NULL AND TRIM(maiden_name) != '' ORDER BY no DESC LIMIT 1");
            $stmtBirth->execute([$famCode]);
            $maiden = $stmtBirth->fetchColumn();
            if ($maiden && is_string($maiden) && trim($maiden) !== '') {
                return trim($maiden);
            }

            // 1b. Check if registered in family_codes where kind = 'birth' and look up creator's maiden_name
            $stmtCode = $db->prepare("SELECT o.maiden_name FROM family_codes fc JOIN otherFamily o ON fc.created_by = o.id WHERE fc.code = ? AND fc.kind = 'birth' AND o.maiden_name IS NOT NULL AND TRIM(o.maiden_name) != '' ORDER BY o.no DESC LIMIT 1");
            $stmtCode->execute([$famCode]);
            $codeMaiden = $stmtCode->fetchColumn();
            if ($codeMaiden && is_string($codeMaiden) && trim($codeMaiden) !== '') {
                return trim($codeMaiden);
            }

            // 2. Check personal where famCode = ? (primary family code members)
            $stmt = $db->prepare("SELECT lastName FROM personal WHERE famCode = ? AND lastName IS NOT NULL AND TRIM(lastName) != '' ORDER BY id ASC LIMIT 1");
            $stmt->execute([$famCode]);
            $surname = $stmt->fetchColumn();
            if ($surname && is_string($surname) && trim($surname) !== '') {
                return trim($surname);
            }

            // 3. Check family_nodes
            $stmtNode = $db->prepare("SELECT last_name FROM family_nodes WHERE family_code = ? AND last_name IS NOT NULL AND TRIM(last_name) != '' ORDER BY id ASC LIMIT 1");
            $stmtNode->execute([$famCode]);
            $nodeSurname = $stmtNode->fetchColumn();
            if ($nodeSurname && is_string($nodeSurname) && trim($nodeSurname) !== '') {
                return trim($nodeSurname);
            }
        } catch (\Throwable $e) {
            // Fall back silently
        }

        return null;
    }
}
