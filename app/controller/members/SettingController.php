<?php
namespace App\controller\members;

use App\controller\BaseController;
use Src\{Utility, LoginUtility, UpdateFn, UpdateData, Db};
use Src\functionality\middleware\FileUploadProcess;



final class SettingController extends BaseController
{
    public function index(): void
    {
        try {
            // This is a protected route — enforce auth here explicitly
            parent::__construct();
            $bundle = $this->loadSettingsBundle();

            $jsonFlags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
            $bootstrapJson = json_encode($bundle['bootstrap'], $jsonFlags) ?: '{}';
            $restrictionDirectoryJson = json_encode($bundle['restrictionDirectory'], $jsonFlags) ?: '[]';

            Utility::view('/member/accountSetting', [
                'accountData' => $bundle['accountData'],
                'pendingFamilyRequest' => $bundle['pendingFamilyRequest'],
                'birthFamily' => $bundle['birthFamily'],
                'codeRename' => $bundle['codeRename'],
                'passkeys' => $bundle['passkeys'],
                'restrictionDirectory' => $bundle['restrictionDirectory'],
                'accountSettingsBootstrapJson' => $bootstrapJson,
                'restrictionDirectoryJson' => $restrictionDirectoryJson,
            ]);
        } catch (\Throwable $th) {
            Utility::showError($th);
        }
    }

    /**
     * GET /api/account-settings/state
     * Returns the allowlisted, authenticated member account settings bundle for live Preact refresh.
     */
    public function state(): void
    {
        try {
            $uid = (string) ($_SESSION['id'] ?? '');
            if ($uid === '') {
                try {
                    parent::__construct();
                    $uid = (string) ($_SESSION['id'] ?? '');
                } catch (\Throwable) {
                    $uid = '';
                }
            }

            if ($uid === '') {
                \Src\ApiResponse::error('Unauthorised: Please sign in to access account settings.', 401);
                return;
            }

            $bundle = $this->loadSettingsBundle();
            \Src\ApiResponse::success($bundle['bootstrap']);
        } catch (\Throwable $th) {
            error_log('[SettingController::state] Error: ' . $th->getMessage());
            \Src\ApiResponse::error('Unable to load account settings right now.', 500);
        }
    }

    /**
     * @return array{
     *   accountData: array<string, mixed>,
     *   pendingFamilyRequest: ?array<string, mixed>,
     *   birthFamily: array<string, mixed>,
     *   codeRename: array<string, mixed>,
     *   passkeys: list<array<string, mixed>>,
     *   restrictionDirectory: list<array<string, mixed>>,
     *   bootstrap: array<string, mixed>
     * }
     */
    private function loadSettingsBundle(): array
    {
        try {
            $accountData = parent::membersData();
        } catch (\Src\Exceptions\NotFoundException $e) {
            $uid = (string) ($_SESSION['id'] ?? '');
            $setData = new \App\model\SingleCustomerData();
            $rawMember = $setData->getCustomerData($uid, ['personal', 'contact', 'otherFamily', 'post', 'profilePics', 'work']);
            if (!is_array($rawMember) || empty($rawMember['firstName']) || empty($rawMember['lastName'])) {
                throw $e;
            }
            $rawMember['id'] = $uid;
            $rawMember['famCode'] = (string) ($rawMember['famCode'] ?? '');
            $accountData = parent::formatPerson($rawMember);
        }

        $pdo = \Src\Db::connect2();
        \App\services\UserHandleService::ensureSchema($pdo);
        $userId = (string) ($accountData['id'] ?? '');
        $approvalService = new \App\service\FamilyCodeApprovalService($pdo);
        $pendingFamilyRequest = $approvalService->getPendingRequestForUser($userId);
        $birthFamily = (new \App\services\BirthFamilyCodeService($pdo, $approvalService))->status($userId);
        $codeRename = (new \App\services\FamilyCodeRenameService($pdo))->statusFor($userId);

        $rawPasskeys = (new \Src\Select())->selectFn1(
            'SELECT id, credential_id, device_name, created_at, last_used_at FROM user_passkeys WHERE user_id = ? ORDER BY created_at DESC',
            [$userId]
        );
        /** @var list<array<string, mixed>> $passkeys */
        $passkeys = array_values(array_filter($rawPasskeys, 'is_array'));

        /** @var list<array<string, mixed>> $restrictionDirectory */
        $restrictionDirectory = \App\services\MemberRestrictionService::getRestrictionDirectoryForOwner(
            $pdo,
            $userId
        );

        $bootstrap = self::buildSafeBootstrap(
            $accountData,
            is_array($pendingFamilyRequest) ? $pendingFamilyRequest : null,
            $birthFamily,
            $codeRename,
            $passkeys,
            $restrictionDirectory,
            (string) ($_SESSION['fullName'] ?? ''),
            (string) ($_SESSION['token'] ?? ''),
            (string) ($_GET['notice'] ?? '')
        );

        return [
            'accountData' => $accountData,
            'pendingFamilyRequest' => is_array($pendingFamilyRequest) ? $pendingFamilyRequest : null,
            'birthFamily' => $birthFamily,
            'codeRename' => $codeRename,
            'passkeys' => $passkeys,
            'restrictionDirectory' => $restrictionDirectory,
            'bootstrap' => $bootstrap,
        ];
    }

    /**
     * Build an allowlisted, XSS-safe bootstrap payload for the Account Settings Preact shell.
     * Strips sensitive fields such as approval_token, password hashes, and internal secrets.
     *
     * @param array<string, mixed> $accountData
     * @param array<string, mixed>|null $pendingFamilyRequest
     * @param array<string, mixed> $birthFamily
     * @param array<string, mixed> $codeRename
     * @param list<array<string, mixed>> $passkeys
     * @param list<array<string, mixed>> $restrictionDirectory
     * @return array<string, mixed>
     */
    public static function buildSafeBootstrap(
        array $accountData,
        ?array $pendingFamilyRequest,
        array $birthFamily,
        array $codeRename,
        array $passkeys,
        array $restrictionDirectory,
        string $fullNameFallback = '',
        string $csrfToken = '',
        string $notice = ''
    ): array {
        $nameParts = explode(' ', trim($fullNameFallback), 2);
        $firstName = (string) ($accountData['firstName'] ?? $nameParts[0]);
        $lastName = (string) ($accountData['lastName'] ?? ($nameParts[1] ?? ''));
        $fullName = trim((string) ($accountData['fullName'] ?? ($firstName . ' ' . $lastName)));

        $bfState = (string) ($birthFamily['state'] ?? 'none');
        $otherFamCode = (string) ($accountData['otherFamCode'] ?? '');
        $hasMaternalCode = isset($accountData['hasMaternalCode'])
            ? (bool) $accountData['hasMaternalCode']
            : ($bfState === 'active' && $otherFamCode !== '');

        $safeAccountData = [
            'id' => (string) ($accountData['id'] ?? ''),
            'firstName' => $firstName,
            'lastName' => $lastName,
            'fullName' => $fullName,
            'email' => (string) ($accountData['email'] ?? ''),
            'mobile' => (string) ($accountData['mobile'] ?? ''),
            'country' => (string) ($accountData['country'] ?? ''),
            'employmentStatus' => (string) ($accountData['employmentStatus'] ?? ''),
            'occupation' => (string) ($accountData['occupation'] ?? ''),
            'famCode' => (string) ($accountData['famCode'] ?? ''),
            'otherFamCode' => $otherFamCode,
            'hasMaternalCode' => $hasMaternalCode,
            'maternalFamCode' => (string) ($accountData['maternalFamCode'] ?? ''),
            'father_first_name' => (string) ($accountData['father_first_name'] ?? ''),
            'father_last_name' => (string) ($accountData['father_last_name'] ?? ''),
            'father_email' => (string) ($accountData['father_email'] ?? ''),
            'father_mobile' => (string) ($accountData['father_mobile'] ?? ''),
            'mother_first_name' => (string) ($accountData['mother_first_name'] ?? ''),
            'mother_last_name' => (string) ($accountData['mother_last_name'] ?? ''),
            'maiden_name' => (string) ($accountData['maiden_name'] ?? ($accountData['mother_maiden'] ?? '')),
            'mother_maiden' => (string) ($accountData['mother_maiden'] ?? ($accountData['maiden_name'] ?? '')),
            'mother_email' => (string) ($accountData['mother_email'] ?? ''),
            'mother_mobile' => (string) ($accountData['mother_mobile'] ?? ''),
            'parents_status' => (string) ($accountData['parents_status'] ?? ''),
            'maritalStatus' => (string) ($accountData['maritalStatus'] ?? ''),
            'spouse_name' => (string) ($accountData['spouse_name'] ?? ''),
            'spouse_email' => (string) ($accountData['spouse_email'] ?? ''),
            'spouse_mobile' => (string) ($accountData['spouse_mobile'] ?? ''),
            'spouse_gender' => (string) ($accountData['spouse_gender'] ?? ''),
            'wedding_date' => (string) ($accountData['wedding_date'] ?? ($accountData['marriage_date'] ?? '')),
            'marriage_date' => (string) ($accountData['marriage_date'] ?? ($accountData['wedding_date'] ?? '')),
            'email_notifications' => (string) ($accountData['email_notifications'] ?? 'on'),
            'post_email_notifications' => (string) ($accountData['post_email_notifications'] ?? 'off'),
            'sms_notifications' => (string) ($accountData['sms_notifications'] ?? 'on'),
            'kinship_honorifics' => \App\services\KinshipHonorificService::normalisePreference($accountData['kinship_honorifics'] ?? 'on'),
            'two_factor_auth' => (string) ($accountData['two_factor_auth'] ?? 'off'),
            'profile_visibility' => (string) ($accountData['profile_visibility'] ?? 'Family Only'),
            'show_my_profile' => (string) ($accountData['show_my_profile'] ?? 'off'),
            'show_birth_year' => (string) ($accountData['show_birth_year'] ?? 'off'),
            'app_handle' => (string) ($accountData['app_handle'] ?? ''),
            'external_share_name' => \App\services\UserHandleService::normalisePreference((string) ($accountData['external_share_name'] ?? 'first_initial')),
            'img' => (string) ($accountData['img'] ?? ''),
        ];

        $safePendingRequest = null;
        if (is_array($pendingFamilyRequest)) {
            $safePendingRequest = [
                'family_code' => (string) ($pendingFamilyRequest['family_code'] ?? ''),
                'inviter_first_name' => (string) ($pendingFamilyRequest['inviter_first_name'] ?? ''),
                'inviter_last_name' => (string) ($pendingFamilyRequest['inviter_last_name'] ?? ''),
                'purpose' => (string) ($pendingFamilyRequest['purpose'] ?? 'join'),
                'created_at' => (string) ($pendingFamilyRequest['created_at'] ?? ''),
            ];
        }

        $safeBirthPending = null;
        if (isset($birthFamily['pending']) && is_array($birthFamily['pending'])) {
            $bp = $birthFamily['pending'];
            $safeBirthPending = [
                'family_code' => (string) ($bp['family_code'] ?? ''),
                'inviter_first_name' => (string) ($bp['inviter_first_name'] ?? ''),
                'inviter_last_name' => (string) ($bp['inviter_last_name'] ?? ''),
                'purpose' => (string) ($bp['purpose'] ?? 'birth_link'),
            ];
        }

        $safeBirthFamily = [
            'state' => $bfState,
            'code' => (string) ($birthFamily['code'] ?? ''),
            'origin' => isset($birthFamily['origin']) ? (string) $birthFamily['origin'] : null,
            'pending' => $safeBirthPending,
        ];

        $safeCrOpen = null;
        if (isset($codeRename['open']) && is_array($codeRename['open'])) {
            $crOpen = $codeRename['open'];
            $expiresAt = (string) ($crOpen['expires_at'] ?? '');
            $expiresTs = $expiresAt !== '' ? strtotime($expiresAt) : false;
            $safeCrOpen = [
                'old_code' => (string) ($crOpen['old_code'] ?? ''),
                'new_code' => (string) ($crOpen['new_code'] ?? ''),
                'yes' => (int) ($crOpen['yes'] ?? 0),
                'no' => (int) ($crOpen['no'] ?? 0),
                'eligible' => (int) ($crOpen['eligible'] ?? 0),
                'expires_at' => $expiresAt,
                'expires_formatted' => $expiresTs !== false ? date('j M Y', $expiresTs) : '',
                'post_no' => (int) ($crOpen['post_no'] ?? 0),
                'requested_by' => (string) ($crOpen['requested_by'] ?? ''),
            ];
        }

        $safeCodeRename = [
            'is_creator' => (bool) ($codeRename['is_creator'] ?? false),
            'can_propose' => (bool) ($codeRename['can_propose'] ?? false),
            'code' => (string) ($codeRename['code'] ?? ''),
            'cooldown' => (bool) ($codeRename['cooldown'] ?? false),
            'open' => $safeCrOpen,
        ];

        $safePasskeys = [];
        foreach ($passkeys as $pk) {
            $createdAt = (string) ($pk['created_at'] ?? '');
            $createdTs = $createdAt !== '' ? strtotime($createdAt) : false;
            $safePasskeys[] = [
                'id' => (string) ($pk['id'] ?? ''),
                'credential_id' => (string) ($pk['credential_id'] ?? ''),
                'device_name' => (string) ($pk['device_name'] ?? ''),
                'created_at' => $createdAt,
                'created_formatted' => $createdTs !== false ? date('M j, Y', $createdTs) : '',
                'last_used_at' => (string) ($pk['last_used_at'] ?? ''),
            ];
        }

        $safeRestrictions = [];
        foreach ($restrictionDirectory as $member) {
            $safeRestrictions[] = [
                'id' => (string) ($member['id'] ?? ''),
                'fullName' => (string) ($member['fullName'] ?? ''),
                'famCode' => (string) ($member['famCode'] ?? ''),
                'avatar' => (string) ($member['avatar'] ?? ''),
                'is_restricted' => (bool) ($member['is_restricted'] ?? false),
                'restrict_posts' => (bool) ($member['restrict_posts'] ?? false),
                'restrict_comments' => (bool) ($member['restrict_comments'] ?? false),
                'restrict_reels' => (bool) ($member['restrict_reels'] ?? false),
                'restrict_events' => (bool) ($member['restrict_events'] ?? false),
                'restrict_journals' => (bool) ($member['restrict_journals'] ?? false),
                'restrict_announcements' => (bool) ($member['restrict_announcements'] ?? false),
                'restrict_capsules' => (bool) ($member['restrict_capsules'] ?? false),
                'restrict_profile' => (bool) ($member['restrict_profile'] ?? false),
                'note' => (string) ($member['note'] ?? ''),
            ];
        }

        return [
            'accountData' => $safeAccountData,
            'pendingFamilyRequest' => $safePendingRequest,
            'birthFamily' => $safeBirthFamily,
            'codeRename' => $safeCodeRename,
            'passkeys' => $safePasskeys,
            'restrictionDirectory' => $safeRestrictions,
            'csrfToken' => $csrfToken,
            'notice' => $notice === 'email_required_for_party_studio' ? 'email_required_for_party_studio' : '',
            'maxWeddingDate' => date('Y-m-d', strtotime('+1 year')),
        ];
    }


    /**
     * @return void
     */
    public function post()
    {
        // This is a protected route — enforce auth here explicitly
        parent::__construct();

        // Sanitise the data and get the cleaned data

        try {
            parent::validateCsrf($_POST);
            $_POST['id'] = cleanSession((string)$_SESSION['id']);

            // Handle the new tabs (Password, Preferences, Privacy)
            if (isset($_POST['action'])) {
                $action = $_POST['action'];

                // 1. Change Password
                if ($action === 'updatePassword') {
                    $userId = (string) $_POST['id'];
                    \Src\Limiter::limit('pwd_change_' . $userId, 'post');

                    $currentPassword = (string) ($_POST['current_password'] ?? '');
                    $newPassword = (string) ($_POST['new_password'] ?? '');
                    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

                    if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
                        msgException(400, "All password fields are required.");
                        return;
                    }
                    if ($newPassword !== $confirmPassword) {
                        msgException(400, "New passwords do not match.");
                        return;
                    }
                    if (strlen($newPassword) < 8) {
                        msgException(400, "Password must be at least 8 characters.");
                        return;
                    }

                    $loginTable = preg_replace('/[^a-zA-Z0-9_]/', '', (string) ($_ENV['DB_TABLE_LOGIN'] ?? 'account')) ?: 'account';
                    $db = Db::connect2();
                    $stmtUser = $db->prepare(sprintf('SELECT id, email, password, type, COALESCE(token_version, 1) AS token_version FROM `%s` WHERE id = ? LIMIT 1', $loginTable));
                    $stmtUser->execute([$userId]);
                    $userRow = $stmtUser->fetch(\PDO::FETCH_ASSOC);

                    if (!$userRow || !password_verify($currentPassword, (string) ($userRow['password'] ?? ''))) {
                        msgException(400, "Current password is incorrect.");
                        return;
                    }

                    // Update password and increment token_version to revoke other active sessions
                    $hashedPassword = \hashPassword($newPassword);
                    $newTokenVersion = ((int) ($userRow['token_version'] ?? 1)) + 1;
                    $stmtUpdate = $db->prepare(sprintf('UPDATE `%s` SET password = ?, token_version = ? WHERE id = ?', $loginTable));
                    $stmtUpdate->execute([$hashedPassword, $newTokenVersion, $userId]);

                    if (session_status() === PHP_SESSION_ACTIVE) {
                        session_regenerate_id(true);
                    }

                    \Src\JwtHandler::issueLoginCookie([
                        'id' => $userId,
                        'email' => (string) ($userRow['email'] ?? ''),
                        'role' => 'users',
                        'token_version' => $newTokenVersion,
                    ]);

                    msgSuccess(200, "Password successfully updated.");
                    return;
                }

                $normalizeSwitch = static fn(mixed $val): string => in_array(strtolower(trim((string) $val)), ['on', '1', 'true'], true) ? 'on' : 'off';

                $ensureContactRow = static function (string $uid): void {
                    $db = Db::connect2();
                    \App\services\KinshipHonorificService::ensureSchema($db);
                    \App\services\UserHandleService::ensureSchema($db);
                    $chk = $db->prepare('SELECT id FROM contact WHERE id = ? LIMIT 1');
                    $chk->execute([$uid]);
                    if (!$chk->fetch()) {
                        $email = (string) ($_SESSION['auth']['email'] ?? $_SESSION['email'] ?? '');
                        $ins = $db->prepare('INSERT INTO contact (id, email, country, mobile, profile_visibility, show_my_profile, email_notifications, post_email_notifications, sms_notifications, kinship_honorifics, app_handle, external_share_name) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                        $ins->execute([$uid, substr($email, 0, 50), '', '', 'Public', 'on', 'on', 'off', 'on', 'on', null, 'first_initial']);
                    }
                };

                // 2. Preferences
                if ($action === 'updatePreferences') {
                    $uidStr = (string) $_POST['id'];
                    $ensureContactRow($uidStr);
                    $kinshipHonorifics = array_key_exists('kinship_honorifics', $_POST)
                        ? $normalizeSwitch($_POST['kinship_honorifics'])
                        : \App\services\KinshipHonorificService::getViewerPreference($uidStr);
                    $data = [
                        'id' => $uidStr,
                        'email_notifications' => $normalizeSwitch($_POST['email_notifications'] ?? 'off'),
                        'post_email_notifications' => $normalizeSwitch($_POST['post_email_notifications'] ?? 'off'),
                        'sms_notifications' => $normalizeSwitch($_POST['sms_notifications'] ?? 'off'),
                        'kinship_honorifics' => $kinshipHonorifics,
                    ];
                    UpdateFn::updateMultiple('contact', $data, 'id');
                    \App\services\KinshipHonorificService::clearPreferenceCache($uidStr);
                    msgSuccess(200, "Preferences successfully updated.");
                    return;
                }

                // 3. Privacy
                if ($action === 'updatePrivacy') {
                    $uidStr = (string) $_POST['id'];
                    $ensureContactRow($uidStr);
                    $allowedVisibilities = ['Private', 'Public', 'Family Only'];
                    $visibility = in_array($_POST['profile_visibility'] ?? '', $allowedVisibilities, true)
                        ? (string) $_POST['profile_visibility']
                        : 'Public';

                    $rawHandle = trim((string) ($_POST['app_handle'] ?? ''));
                    $appHandle = null;
                    if ($rawHandle !== '') {
                        if (!\App\services\UserHandleService::isValidHandleFormat($rawHandle)) {
                            msgException(400, "Handle can only contain letters, numbers, and underscores (2 to 30 characters).");
                            return;
                        }
                        $cleanHandle = \App\services\UserHandleService::normaliseHandle($rawHandle);
                        if (!\App\services\UserHandleService::isHandleAvailable(Db::connect2(), (string)$cleanHandle, $uidStr)) {
                            msgException(400, "The handle @{$cleanHandle} is already registered by another member.");
                            return;
                        }
                        $appHandle = $cleanHandle;
                    }
                    $extSharePref = \App\services\UserHandleService::normalisePreference((string) ($_POST['external_share_name'] ?? 'first_initial'));

                    $data = [
                        'id' => $uidStr,
                        'two_factor_auth' => $normalizeSwitch($_POST['two_factor_auth'] ?? 'off'),
                        'profile_visibility' => $visibility,
                        'show_my_profile' => $normalizeSwitch($_POST['show_my_profile'] ?? 'off'),
                        'show_birth_year' => $normalizeSwitch($_POST['show_birth_year'] ?? 'off'),
                        'app_handle' => $appHandle,
                        'external_share_name' => $extSharePref,
                    ];
                    try {
                        UpdateFn::updateMultiple('contact', $data, 'id');
                    } catch (\PDOException $pdoEx) {
                        if ($pdoEx->getCode() === '23000' && $appHandle !== null) {
                            msgException(400, "The handle @{$appHandle} is already registered by another member.");
                            return;
                        }
                        throw $pdoEx;
                    }
                    msgSuccess(200, "Privacy and external sharing settings successfully updated.", [
                        'app_handle' => $appHandle,
                        'external_share_name' => $extSharePref,
                    ]);
                    return;
                }

                // 4. Stay Solo / Generate New Family Code
                if ($action === 'staySoloCode') {
                    $userId = (string)$_POST['id'];
                    $memberData = parent::findMemberById($userId);
                    $surname = (string)($_POST['surname'] ?? ($memberData['lastName'] ?? ''));
                    if (empty($surname)) {
                        $surname = 'Family';
                    }

                    $approvalService = new \App\service\FamilyCodeApprovalService(\Src\Db::connect2());
                    $newCode = $approvalService->switchUserToSoloFamily($userId, $surname, $memberData);

                    // Update session and return new code
                    $_SESSION['famCode'] = $newCode;

                    msgSuccess(200, "Successfully branched out! Your new solo Family Code is {$newCode}.", [
                        'family_code' => $newCode
                    ]);
                    return;
                }

                // 5. Request to Join Another Family Network
                if ($action === 'requestJoinFamily') {
                    $userId = (string)($_POST['id'] ?? $_SESSION['id'] ?? '');
                    $targetCode = trim((string)($_POST['family_code'] ?? ''));
                    $inviterFirstName = trim((string)($_POST['inviter_first_name'] ?? ''));
                    $inviterLastName = trim((string)($_POST['inviter_last_name'] ?? ''));
                    $inviterContact = trim((string)($_POST['inviter_email_or_mobile'] ?? ''));

                    if ($userId === '') {
                        msgException(401, "Unauthorized: Please log in to request a family transfer.");
                        return;
                    }

                    if (empty($targetCode) || empty($inviterFirstName) || empty($inviterLastName) || empty($inviterContact)) {
                        msgException(400, "All fields are required to join another family network.");
                        return;
                    }

                    $cleanTargetCode = \App\services\FamilyCodeRenameService::resolveAlias(\Src\Db::connect2(), $targetCode);
                    $currentCode = strtoupper(trim(str_replace('#', '', (string)($_SESSION['famCode'] ?? ''))));

                    if ($cleanTargetCode === $currentCode) {
                        msgException(400, "You are already a member of family code {$cleanTargetCode}.");
                        return;
                    }

                    $pdo = \Src\Db::connect2();
                    $approvalService = new \App\service\FamilyCodeApprovalService($pdo);

                    if (!$approvalService->familyCodeExists($cleanTargetCode)) {
                        msgException(404, "Family code '{$targetCode}' was not found. Please verify the code with your family member.");
                        return;
                    }

                    // Check for existing pending request
                    $existingReq = $approvalService->getPendingRequestForUser($userId);
                    if ($existingReq) {
                        msgException(409, "You already have a pending transfer request for family code {$existingReq['family_code']}. Please cancel it before requesting a new one.");
                        return;
                    }

                    // Verify inviter exists in target family
                    $inviter = $approvalService->findMatchingInviter(
                        $cleanTargetCode,
                        $inviterFirstName,
                        $inviterLastName,
                        $inviterContact
                    );

                    if (!$inviter) {
                        // Fall back to family-wide migration request routed to existing approved family members
                        $migrationService = new \App\services\FamilyMigrationService($pdo);
                        $note = "Inviter specified: {$inviterFirstName} {$inviterLastName} ({$inviterContact})";
                        $migRes = $migrationService->createRequest($userId, $cleanTargetCode, null, $note);
                        if ($migRes['success']) {
                            msgSuccess(200, "Migration request submitted to family #{$cleanTargetCode}. Your request has been routed to existing family members to review and approve.", $migRes);
                            return;
                        }
                        msgException(422, "Could not find a matching family member in family {$cleanTargetCode} with the provided details. Please verify their name and contact information.");
                        return;
                    }

                    // Create approval request
                    $approvalData = $approvalService->createApprovalRequest(
                        $userId,
                        $cleanTargetCode,
                        $inviterFirstName,
                        $inviterLastName,
                        $inviterContact
                    );

                    // Persist approver_id immediately so the inviter can see and manage it on their profile page
                    $approvalService->setApproverId((int)$approvalData['request_id'], (string)$inviter['id']);

                    // Dispatch notification to inviter
                    $notificationService = new \App\service\NotificationService($pdo);
                    $newUserInfo = [
                        'id' => $userId,
                        'firstName' => $_SESSION['fName'] ?? '',
                        'lastName' => $_SESSION['lName'] ?? '',
                        'email' => $_SESSION['email'] ?? '',
                        'mobile' => ''
                    ];

                    $notificationService->sendFamilyApprovalNotification(
                        (string)$inviter['id'],
                        $newUserInfo,
                        (int)$approvalData['request_id'],
                        $cleanTargetCode,
                        (string)$approvalData['approval_token']
                    );

                    $safeInviterName = htmlspecialchars(trim(($inviter['firstName'] ?? '') . ' ' . ($inviter['lastName'] ?? '')), ENT_QUOTES, 'UTF-8');
                    // nosemgrep: php.lang.security.injection.tainted-sql-string.tainted-sql-string -- Human-readable API success message, not a SQL statement.
                    msgSuccess(200, "Transfer request submitted! An approval request has been sent to {$safeInviterName}. Your family code will refresh as soon as they approve.");
                    return;
                }

                // 5b. Direct Family Migration Request (when discovering family code without inviter details)
                if ($action === 'requestFamilyMigration') {
                    $userId = (string)($_POST['id'] ?? $_SESSION['id'] ?? '');
                    $targetCode = trim((string)($_POST['family_code'] ?? ''));
                    $note = trim((string)($_POST['note'] ?? ''));

                    if ($userId === '') {
                        msgException(401, "Unauthorized: Please log in to request a family migration.");
                        return;
                    }

                    if (empty($targetCode)) {
                        msgException(400, "Please enter the target family code.");
                        return;
                    }

                    $migrationService = new \App\services\FamilyMigrationService(\Src\Db::connect2());
                    $result = $migrationService->createRequest($userId, $targetCode, null, $note !== '' ? $note : null);

                    if (!$result['success']) {
                        msgException(422, $result['message']);
                        return;
                    }

                    msgSuccess(200, $result['message'], $result);
                    return;
                }

                // 6. Cancel pending family join/transfer request
                if ($action === 'cancelFamilyRequest') {
                    $userId = (string)($_POST['id'] ?? $_SESSION['id'] ?? '');
                    $approvalService = new \App\service\FamilyCodeApprovalService(\Src\Db::connect2());
                    $approvalService->cancelPendingRequest($userId);

                    msgSuccess(200, "Pending family transfer request has been cancelled.");
                    return;
                }

                // 6a. RFC-0005: the code creator opens a family poll to change the family code
                if ($action === 'proposeFamilyCodeRename') {
                    $userId = (string)($_SESSION['id'] ?? '');
                    \Src\Limiter::limit('code_rename_' . $userId);
                    try {
                        $proposal = (new \App\services\FamilyCodeRenameService(Db::connect2()))
                            ->propose($userId, (string)($_POST['new_code'] ?? ''));
                    } catch (\DomainException $de) {
                        msgException($de->getCode(), $de->getMessage());
                        return;
                    }

                    $msg = $proposal['status'] === 'applied'
                        ? "Your family code is now #{$proposal['new_code']}."
                        : "Vote opened. The family code changes to #{$proposal['new_code']} automatically if most of your family agrees.";
                    msgSuccess(200, $msg, $proposal);
                    return;
                }

                if ($action === 'cancelFamilyCodeRename') {
                    $userId = (string)($_SESSION['id'] ?? '');
                    try {
                        (new \App\services\FamilyCodeRenameService(Db::connect2()))->cancel($userId);
                    } catch (\DomainException $de) {
                        msgException($de->getCode(), $de->getMessage());
                        return;
                    }
                    msgSuccess(200, 'The family vote was cancelled.');
                    return;
                }

                // 6b. RFC-0004: create a brand-new birth / maiden family code from the maiden name
                if ($action === 'createBirthFamilyCode') {
                    $userId = (string)($_POST['id'] ?? $_SESSION['id'] ?? '');
                    \Src\Limiter::limit('birth_code_' . $userId);
                    $birthService = new \App\services\BirthFamilyCodeService(Db::connect2());
                    try {
                        $created = $birthService->create($userId, (string)($_POST['maiden_name'] ?? ''));
                    } catch (\DomainException $de) {
                        msgException($de->getCode(), $de->getMessage());
                        return;
                    }

                    msgSuccess(200, "Your birth family code is #{$created['code']}. Invite your parents and siblings with it from the Parents and Siblings tabs.", [
                        'otherFamCode' => $created['code'],
                        'origin' => $created['origin'],
                    ]);
                    return;
                }

                // 6c. RFC-0004: ask a verified member of an existing family to link this user as a birth-family member
                if ($action === 'requestBirthFamilyLink') {
                    $userId = (string)($_POST['id'] ?? $_SESSION['id'] ?? '');
                    \Src\Limiter::limit('birth_link_' . $userId);
                    $pdo = Db::connect2();
                    $birthService = new \App\services\BirthFamilyCodeService($pdo);
                    try {
                        $link = $birthService->requestLink(
                            $userId,
                            (string)($_POST['family_code'] ?? ''),
                            trim((string)($_POST['inviter_first_name'] ?? '')),
                            trim((string)($_POST['inviter_last_name'] ?? '')),
                            trim((string)($_POST['inviter_email_or_mobile'] ?? ''))
                        );
                    } catch (\DomainException $de) {
                        msgException($de->getCode(), $de->getMessage());
                        return;
                    }

                    try {
                        (new \App\service\NotificationService($pdo))->sendFamilyApprovalNotification(
                            (string)$link['inviter']['id'],
                            [
                                'id' => $userId,
                                'firstName' => $_SESSION['fName'] ?? '',
                                'lastName' => $_SESSION['lName'] ?? '',
                                'email' => $_SESSION['email'] ?? '',
                                'mobile' => ''
                            ],
                            (int)$link['request']['request_id'],
                            $link['code'],
                            (string)$link['request']['approval_token']
                        );
                    } catch (\Throwable $notifyEx) {
                        error_log('[SettingController] birth link notification failed: ' . $notifyEx->getMessage());
                    }

                    $safeInviter = htmlspecialchars(trim(($link['inviter']['firstName'] ?? '') . ' ' . ($link['inviter']['lastName'] ?? '')), ENT_QUOTES, 'UTF-8');
                    msgSuccess(200, "Request sent! {$safeInviter} has been asked to confirm you belong to #{$link['code']}.", ['family_code' => $link['code']]);
                    return;
                }

                // 7. Update Secondary / Maternal / Maiden Family Code (otherFamCode)
                if ($action === 'updateSecondaryFamilyCode') {
                    $userId = (string)($_POST['id'] ?? $_SESSION['id'] ?? '');
                    $rawCode = trim((string)($_POST['otherFamCode'] ?? ''));
                    $cleanCode = strtoupper(trim(str_replace('#', '', $rawCode)));

                    $currentPrimaryCode = strtoupper(trim((string)($_SESSION['famCode'] ?? '')));

                    if (!empty($cleanCode) && $cleanCode === $currentPrimaryCode) {
                        msgException(422, "Your secondary/maternal family code cannot be identical to your primary family code ({$currentPrimaryCode}). It is meant for your maternal kin or biological maiden family.");
                        return;
                    }

                    // RFC-0004: the code must be one this user verifiably holds; free text is no longer accepted.
                    $birthService = new \App\services\BirthFamilyCodeService(Db::connect2());
                    try {
                        if ($cleanCode === '') {
                            $birthService->clear($userId);
                        } else {
                            $cleanCode = $birthService->select($userId, $cleanCode);
                        }
                    } catch (\DomainException $de) {
                        msgException($de->getCode(), $de->getMessage());
                        return;
                    }

                    if (empty($cleanCode)) {
                        msgSuccess(200, "Secondary family code has been cleared.");
                    } else {
                        msgSuccess(200, "Secondary / maternal family code successfully updated to {$cleanCode}! The Kinship Engine will now discover maternal kin and in-laws for you.", [
                            'otherFamCode' => $cleanCode
                        ]);
                    }
                    return;
                }
            }

            // Handle Profile Image Upload
            if (isset($_FILES['img']) && $_FILES['img']['error'] === UPLOAD_ERR_OK) {
                // The filename will be checked and sanitized within FileUploadProcess::process
                $uploadResult = FileUploadProcess::process([], 'profile', 'img', 'resources/images/profile/', 'images');
                
                $fileName = checkInputImage($_FILES['img']['name']);
                $sanitizedFileName = $uploadResult['sanitisedData']['profile']['img'] ?? $fileName;

                UpdateFn::makeUpdateFn('profilePics',[
                    'img'=> $sanitizedFileName, 
                    'id'=> $_SESSION['id']], 
                    'id', 'AND'
                );
                
                // Keep session updated for immediate UI reflection if needed
                $_SESSION['profilePics'] = $sanitizedFileName;
            }

            // Original Profile Form Update logic
            $allowedContact = ['mobile', 'email', 'country'];
            $updatesContact = [];
            foreach ($allowedContact as $field) {
                if (isset($_POST[$field])) {
                    $val = trim((string) $_POST[$field]);
                    $updatesContact[$field] = $val;
                }
            }
            if (!empty($updatesContact)) {
                $updatesContact['id'] = $_POST['id'];
                $cleanContact = LoginUtility::getSanitisedInputData($updatesContact, null, ['mobile', 'email', 'country']);
                if (!empty($cleanContact['mobile'])) {
                    $cleanContact['mobile'] = \App\classes\PhoneUtility::toE164((string)$cleanContact['mobile'], (string)($cleanContact['country'] ?? ''));
                }
                UpdateFn::updateMultiple('contact', $cleanContact, 'id');
            }

            // Work Information Update logic
            $allowedWork = ['occupation', 'employmentStatus'];
            $updatesWork = [];
            foreach ($allowedWork as $field) {
                if (isset($_POST[$field])) {
                    $val = trim((string) $_POST[$field]);
                    $updatesWork[$field] = $val;
                }
            }
            if (!empty($updatesWork)) {
                $updatesWork['id'] = $_POST['id'];
                $cleanWork = LoginUtility::getSanitisedInputData($updatesWork, null, ['occupation', 'employmentStatus']);
                UpdateFn::updateMultiple('work', $cleanWork, 'id');
            }

            // Personal table updates (firstName, lastName, marital_status)
            $allowedPersonal = ['firstName', 'lastName', 'marital_status'];
            $updatesPersonal = [];
            foreach ($allowedPersonal as $field) {
                if (isset($_POST[$field])) {
                    $val = trim((string) $_POST[$field]);
                    $updatesPersonal[$field] = $val;
                }
            }
            if (!empty($updatesPersonal)) {
                $updatesPersonal['id'] = $_POST['id'];
                $cleanPersonal = LoginUtility::getSanitisedInputData($updatesPersonal, null, ['firstName', 'lastName', 'marital_status']);
                UpdateFn::updateMultiple('personal', $cleanPersonal, 'id');

                // Update session name if changed
                if (isset($cleanPersonal['firstName'])) $_SESSION['fName'] = $cleanPersonal['firstName'];
                if (isset($cleanPersonal['lastName'])) $_SESSION['lName'] = $cleanPersonal['lastName'];

                // Sync Name changes to the Graph (family_nodes)
                if (isset($cleanPersonal['firstName']) || isset($cleanPersonal['lastName'])) {
                    $db = Db::connect2();
                    $stmt = $db->prepare("UPDATE family_nodes SET first_name = COALESCE(?, first_name), last_name = COALESCE(?, last_name) WHERE user_id = ?");
                    $stmt->execute([
                        $cleanPersonal['firstName'] ?? null, 
                        $cleanPersonal['lastName'] ?? null, 
                        $_POST['id']
                    ]);
                }
            }

            // Sync wedding date if provided (e.g. from editProfileModal)
            if (!empty($_POST['wedding_date'])) {
                $db = Db::connect2();
                self::syncWeddingAnniversary($db, (string)$_POST['id'], (string)$_POST['wedding_date']);
            }

            // OtherFamily table updates (Father, Mother, Spouse, etc.)
            $fatherFirstName = trim((string)($_POST['father_first_name'] ?? ''));
            $fatherLastName  = trim((string)($_POST['father_last_name'] ?? ''));
            $fatherFullName  = trim("$fatherFirstName $fatherLastName");
            if (empty($fatherFullName) && isset($_POST['father_name'])) {
                $fatherFullName = trim((string)$_POST['father_name']);
            }

            $motherFirstName = trim((string)($_POST['mother_first_name'] ?? ''));
            $motherLastName  = trim((string)($_POST['mother_last_name'] ?? ''));
            $motherFullName  = trim("$motherFirstName $motherLastName");
            if (empty($motherFullName) && isset($_POST['mother_name'])) {
                $motherFullName = trim((string)$_POST['mother_name']);
            }

            $updatesOtherFamily = [];
            if (isset($_POST['father_first_name']) || isset($_POST['father_name'])) {
                $updatesOtherFamily['father_name'] = $fatherFullName;
            }
            if (isset($_POST['father_email'])) {
                $updatesOtherFamily['father_email'] = trim((string)$_POST['father_email']);
            }
            if (isset($_POST['father_mobile'])) {
                $updatesOtherFamily['father_mobile'] = trim((string)$_POST['father_mobile']);
            }
            if (isset($_POST['mother_first_name']) || isset($_POST['mother_name'])) {
                $updatesOtherFamily['mother_name'] = $motherFullName;
            }
            if (isset($_POST['mother_maiden']) || isset($_POST['maiden_name'])) {
                $updatesOtherFamily['maiden_name'] = trim((string)($_POST['mother_maiden'] ?? $_POST['maiden_name']));
            }
            if (isset($_POST['mother_email'])) {
                $updatesOtherFamily['mother_email'] = trim((string)$_POST['mother_email']);
            }
            if (isset($_POST['mother_mobile'])) {
                $updatesOtherFamily['mother_mobile'] = trim((string)$_POST['mother_mobile']);
            }
            if (isset($_POST['spouse_name'])) {
                $updatesOtherFamily['spouse_name'] = trim((string)$_POST['spouse_name']);
            }
            if (isset($_POST['spouse_email'])) {
                $updatesOtherFamily['spouse_email'] = trim((string)$_POST['spouse_email']);
            }
            if (isset($_POST['spouse_mobile'])) {
                $updatesOtherFamily['spouse_mobile'] = trim((string)$_POST['spouse_mobile']);
            }
            if (isset($_POST['otherFamCode'])) {
                $updatesOtherFamily['otherFamCode'] = strtoupper(trim(str_replace('#', '', (string)$_POST['otherFamCode'])));
            }

            if (!empty($updatesOtherFamily)) {
                $updatesOtherFamily['id'] = $_POST['id'];
                $cleanOtherFamily = LoginUtility::getSanitisedInputData($updatesOtherFamily, null, [
                    'otherFamCode',
                    'father_name', 'father_email', 'father_mobile',
                    'mother_name', 'maiden_name', 'mother_email', 'mother_mobile',
                    'spouse_name', 'spouse_email', 'spouse_mobile'
                ]);

                $db = Db::connect2();
                $chkOther = $db->prepare("SELECT id FROM otherFamily WHERE id = ?");
                $chkOther->execute([$_POST['id']]);
                if ($chkOther->fetch()) {
                    UpdateFn::updateMultiple('otherFamily', $cleanOtherFamily, 'id');
                } else {
                    // Column names are restricted to this fixed allowlist so the
                    // INSERT column list can never contain user-controlled text;
                    // every value is still bound through a "?" placeholder.
                    $allowedCols = [
                        'id', 'otherFamCode',
                        'father_name', 'father_email', 'father_mobile',
                        'mother_name', 'maiden_name', 'mother_email', 'mother_mobile',
                        'spouse_name', 'spouse_email', 'spouse_mobile',
                    ];
                    // array_intersect keeps only entries that appear in the
                    // hard-coded $allowedCols, so $cols is a subset of literal
                    // strings regardless of the request.
                    $cols = array_values(array_intersect($allowedCols, array_keys($cleanOtherFamily)));
                    $values = array_map(static fn(string $c): mixed => $cleanOtherFamily[$c], $cols);
                    $placeholders = array_fill(0, count($cols), '?');
                    $colStr = implode(', ', $cols);
                    $placeholderStr = implode(', ', $placeholders);
                    $insertTpl = 'INSERT INTO otherFamily (%s) VALUES (%s)';
                    $sql = sprintf($insertTpl, $colStr, $placeholderStr); // nosemgrep: php.lang.security.injection.tainted-sql-string.tainted-sql-string
                    $insStmt = $db->prepare($sql); // nosemgrep: php.lang.security.injection.tainted-callable.tainted-callable -- $sql built from allowlist, not request data
                    $insStmt->execute($values);
                }
            }

            // ---------------------------------------------------------
            // NEW GRAPH SYNCHRONIZATION FOR RELATIVES
            // Lineage routing: Parents & Siblings can belong to the user's
            // maiden / maternal family code (otherFamCode) rather than their
            // primary marital household code.  The front-end sends a hidden
            // field `lineage_scope` = 'maternal' to request this routing.
            // We validate the scope server-side before accepting it.
            // ---------------------------------------------------------
            $primaryFamCode  = (string)($_SESSION['famCode'] ?? '');
            $lineageScope    = (string)($_POST['lineage_scope'] ?? 'primary');
            $requestedMaternalCode = strtoupper(trim(str_replace('#', '', (string)($_POST['lineage_code'] ?? ''))));

            // Resolve which family code the graph nodes should land in.
            $familyCode = $primaryFamCode; // default: marital / primary tree

            if ($lineageScope === 'maternal' && $requestedMaternalCode !== '') {
                // Security: verify the submitted otherFamCode actually belongs to this user
                $userId = (string)($_POST['id'] ?? $_SESSION['id'] ?? '');
                $dbCheck = Db::connect2();
                $stmtOwn = $dbCheck->prepare('SELECT otherFamCode FROM otherFamily WHERE id = ? LIMIT 1');
                $stmtOwn->execute([$userId]);
                $ownRow = $stmtOwn->fetch(\PDO::FETCH_ASSOC);
                $verifiedMaternalCode = strtoupper(trim((string)($ownRow['otherFamCode'] ?? '')));

                // RFC-0004: the stored code must also be one the user verifiably holds (approved membership).
                if ($verifiedMaternalCode !== ''
                    && $verifiedMaternalCode === $requestedMaternalCode
                    && (new \App\services\BirthFamilyCodeService($dbCheck))->userHoldsCode($userId, $verifiedMaternalCode)
                ) {
                    $familyCode = $verifiedMaternalCode; // route to maiden/maternal tree
                } else {
                    // Silently fall back to primary — never write into an unowned family tree
                    error_log("[SettingController] Security: user {$userId} submitted unowned lineage_code '{$requestedMaternalCode}'. Falling back to primary '{$primaryFamCode}'.");
                    $familyCode = $primaryFamCode;
                }
            }

            // Keep backward-compat: if no scope given, use session primary code
            if (empty($familyCode)) {
                $familyCode = $primaryFamCode;
            }
            if (!empty($familyCode)) {
                $db = Db::connect2();
                $db->beginTransaction();

                try {
                    $relRequests = [];
                    $relRequesterId = (string)($_SESSION['id'] ?? $_POST['id'] ?? '');

                    // 1. Get Base Node (and auto-initialize if routing to a verified birth family tree for the first time)
                    $stmt = $db->prepare("SELECT id, generation_level, gender FROM family_nodes WHERE user_id = ? AND family_code = ?");
                    $stmt->execute([$_POST['id'], $familyCode]);
                    $baseNode = $stmt->fetch(\PDO::FETCH_ASSOC);

                    if (!$baseNode && !empty($_POST['id'])) {
                        $memberProfile = parent::findMemberById((string)$_POST['id']);
                        if (!empty($memberProfile)) {
                            \App\services\FamilyClaimService::claimOrInitializeNode($familyCode, (string)$_POST['id'], $memberProfile);
                            $stmt->execute([$_POST['id'], $familyCode]);
                            $baseNode = $stmt->fetch(\PDO::FETCH_ASSOC);
                        }
                    }

                    if ($baseNode) {
                        $baseNodeId = (int)$baseNode['id'];
                        $genLevel = (int)$baseNode['generation_level'];
                        $userGender = $baseNode['gender'] ?? 'Male';

                        // Confirmation requests collected here and sent AFTER commit
                        /** @var list<array{node_id:int, kind:string, requests:list<array{id:int, approver_id:string}>}> $relRequests */
                        $addRelRequest = static function (int $nodeId, string $kind, ?int $unionId, int $sharedParentId = 0) use ($db, $familyCode, $relRequesterId, &$relRequests): void {
                            $created = \App\services\FamilyRelationshipRequestService::createFor($db, $familyCode, $relRequesterId, $nodeId, $kind, $unionId, $sharedParentId);
                            if ($created) {
                                $relRequests[] = ['node_id' => $nodeId, 'kind' => $kind, 'requests' => $created];
                            }
                        };

                        // 2. Spouse / former partner (idempotent: re-saving never stacks duplicates)
                        $maritalPost = (string)($_POST['maritalStatus'] ?? '');
                        $spouseName = trim((string)($_POST['spouse_name'] ?? ''));
                        if ($spouseName !== '' && in_array($maritalPost, ['Yes - Add Husband', 'Yes - Add Wife', 'Divorced', 'Widowed'], true)) {
                            [$spFirst, $spLast] = \App\services\FamilyGraphService::splitName($spouseName);
                            $spGender = match ($maritalPost) {
                                'Yes - Add Husband' => 'Male',
                                'Yes - Add Wife' => 'Female',
                                default => (string)($_POST['spouse_gender'] ?? ''),
                            };
                            $partnerRes = \App\services\FamilyGraphService::upsertPartner($db, $familyCode, $baseNodeId, [
                                'first_name' => $spFirst,
                                'last_name' => $spLast,
                                'gender' => $spGender,
                                'email' => $_POST['spouse_email'] ?? '',
                                'mobile' => $_POST['spouse_mobile'] ?? '',
                                'maiden_name' => $maritalPost === 'Yes - Add Wife' ? ($_POST['maiden_name'] ?? '') : '',
                                'wedding_date' => $_POST['wedding_date'] ?? '',
                                'status' => match ($maritalPost) {
                                    'Divorced' => 'divorced',
                                    'Widowed' => 'widowed',
                                    default => 'married',
                                },
                            ]);
                            if (!empty($_POST['wedding_date'])) {
                                self::syncWeddingAnniversary($db, (string)$_POST['id'], (string)$_POST['wedding_date']);
                            }
                            if ($maritalPost === 'Divorced' && $partnerRes['partner_id'] > 0) {
                                $addRelRequest($partnerRes['partner_id'], \App\services\FamilyRelationshipRequestService::FORMER_PARTNER, $partnerRes['union_id']);
                            }
                        }

                        // 3. Parents Graph Node Sync (UPSERT)
                        if (!empty($fatherFullName) || !empty($motherFullName)) {
                            $checkParent = $db->prepare("SELECT union_id FROM family_node_children WHERE child_id = ?");
                            $checkParent->execute([$baseNodeId]);
                            $pUnionRow = $checkParent->fetch();

                            $fFirst = !empty($fatherFirstName) ? $fatherFirstName : (!empty($fatherFullName) ? $fatherFullName : 'Unknown Father');
                            $fLast  = !empty($fatherLastName) ? $fatherLastName : '';
                            $fEmail = trim((string)($_POST['father_email'] ?? ''));
                            $fMobile = trim((string)($_POST['father_mobile'] ?? ''));

                            $mFirst = !empty($motherFirstName) ? $motherFirstName : (!empty($motherFullName) ? $motherFullName : 'Unknown Mother');
                            $mLast  = !empty($motherLastName) ? $motherLastName : '';
                            $mEmail = trim((string)($_POST['mother_email'] ?? ''));
                            $mMobile = trim((string)($_POST['mother_mobile'] ?? ''));
                            $mMaiden = trim((string)($_POST['mother_maiden'] ?? ($_POST['maiden_name'] ?? '')));

                            if ($pUnionRow && !empty($pUnionRow['union_id'])) {
                                $existingUnionId = (int)$pUnionRow['union_id'];
                                $stmtUnion = $db->prepare("SELECT partner_1_id, partner_2_id FROM family_unions WHERE id = ?");
                                $stmtUnion->execute([$existingUnionId]);
                                $unionNodes = $stmtUnion->fetch();

                                if ($unionNodes) {
                                    $p1Id = (int)$unionNodes['partner_1_id'];
                                    $p2Id = (int)$unionNodes['partner_2_id'];

                                    if ($p1Id > 0 && !empty($fatherFullName)) {
                                        $updF = $db->prepare("UPDATE family_nodes SET is_placeholder = 0, first_name = ?, last_name = ?, email = COALESCE(NULLIF(?, ''), email), mobile = COALESCE(NULLIF(?, ''), mobile) WHERE id = ?");
                                        $updF->execute([$fFirst, $fLast, !empty($fEmail) ? $fEmail : null, !empty($fMobile) ? $fMobile : null, $p1Id]);
                                    }

                                    if ($p2Id > 0 && !empty($motherFullName)) {
                                        $updM = $db->prepare("UPDATE family_nodes SET is_placeholder = 0, first_name = ?, last_name = ?, maiden_name = COALESCE(NULLIF(?, ''), maiden_name), email = COALESCE(NULLIF(?, ''), email), mobile = COALESCE(NULLIF(?, ''), mobile) WHERE id = ?");
                                        $updM->execute([$mFirst, $mLast, !empty($mMaiden) ? $mMaiden : null, !empty($mEmail) ? $mEmail : null, !empty($mMobile) ? $mMobile : null, $p2Id]);
                                    }
                                }
                            } else {
                                $insF = $db->prepare("INSERT INTO family_nodes (family_code, first_name, last_name, gender, generation_level, avatar_url, bio, email, mobile, is_placeholder) VALUES (?, ?, ?, 'Male', ?, '/resources/images/profile/avatarM.png', 'Father', ?, ?, ?)");
                                $insF->execute([$familyCode, $fFirst, $fLast, $genLevel - 1, !empty($fEmail) ? $fEmail : null, !empty($fMobile) ? $fMobile : null, empty($fatherFullName) ? 1 : 0]);
                                $fId = (int)$db->lastInsertId();

                                $insM = $db->prepare("INSERT INTO family_nodes (family_code, first_name, last_name, maiden_name, gender, generation_level, avatar_url, bio, email, mobile, is_placeholder) VALUES (?, ?, ?, ?, 'Female', ?, '/resources/images/profile/avatarF.png', 'Mother', ?, ?, ?)");
                                $insM->execute([$familyCode, $mFirst, $mLast, !empty($mMaiden) ? $mMaiden : null, $genLevel - 1, !empty($mEmail) ? $mEmail : null, !empty($mMobile) ? $mMobile : null, empty($motherFullName) ? 1 : 0]);
                                $mId = (int)$db->lastInsertId();

                                $insU = $db->prepare("INSERT INTO family_unions (family_code, partner_1_id, partner_2_id, union_type, is_current) VALUES (?, ?, ?, 'married', 1)");
                                $insU->execute([$familyCode, $fId, $mId]);
                                $parentUnionId = (int)$db->lastInsertId();

                                $insLink = $db->prepare("INSERT INTO family_node_children (union_id, child_id, relationship_type) VALUES (?, ?, 'biological')");
                                $insLink->execute([$parentUnionId, $baseNodeId]);
                            }
                        }

                        // 3b. Parents' relationship status (together / divorced / separated / widowed)
                        $parentsStatus = trim((string)($_POST['parents_status'] ?? ''));
                        if ($parentsStatus !== '' && (!empty($fatherFullName) || !empty($motherFullName))) {
                            \App\services\FamilyGraphService::setParentsStatus($db, $familyCode, $baseNodeId, $parentsStatus);
                        }

                        // 4. Children (each routed to the right union: current spouse / former partner / other)
                        $kidsCount = (int)($_POST['children'] ?? 0);
                        for ($i = 1; $i <= $kidsCount; $i++) {
                            $cFirst = trim((string)($_POST["children_first_name$i"] ?? ''));
                            $cLast  = trim((string)($_POST["children_last_name$i"] ?? ''));
                            if ($cFirst === '' && isset($_POST["children_name$i"])) {
                                [$cFirst, $cLast] = \App\services\FamilyGraphService::splitName((string)$_POST["children_name$i"]);
                            }
                            if ($cFirst === '') continue;

                            $cOption = (string)($_POST["children_option$i"] ?? '');
                            $childCtx = null;
                            \App\services\FamilyGraphService::upsertChild($db, $familyCode, $baseNodeId, [
                                'first_name' => $cFirst,
                                'last_name' => $cLast,
                                'gender' => $_POST["children_gender$i"] ?? '',
                                'email' => $_POST["children_email$i"] ?? '',
                                'with' => match ($cOption) {
                                    'With Spouse' => 'spouse',
                                    'With Former Partner' => 'former',
                                    default => 'other',
                                },
                                'other_parent_name' => $_POST["children_other_parent$i"] ?? '',
                                'union_status' => $_POST["children_union_status$i"] ?? 'divorced',
                            ], $childCtx);
                            if (is_array($childCtx) && ($childCtx['with'] ?? '') === 'former' && (int)($childCtx['partner_id'] ?? 0) > 0
                                && ($_POST["children_union_status$i"] ?? 'divorced') !== 'widowed') {
                                $addRelRequest((int)$childCtx['partner_id'], \App\services\FamilyRelationshipRequestService::FORMER_PARTNER, (int)$childCtx['union_id']);
                            }
                        }

                        // 5. Siblings (full / same mother only / same father only / step / adopted)
                        $siblingsCount = (int)($_POST['sibling'] ?? 0);
                        for ($i = 1; $i <= $siblingsCount; $i++) {
                            $sFirst = trim((string)($_POST["sibling_first_name$i"] ?? ''));
                            $sLast  = trim((string)($_POST["sibling_last_name$i"] ?? ''));
                            if ($sFirst === '' && isset($_POST["sibling_name$i"])) {
                                [$sFirst, $sLast] = \App\services\FamilyGraphService::splitName((string)$_POST["sibling_name$i"]);
                            }
                            if ($sFirst === '') continue;

                            $sibCtx = null;
                            $sibNodeId = \App\services\FamilyGraphService::upsertSibling($db, $familyCode, $baseNodeId, [
                                'first_name' => $sFirst,
                                'last_name' => $sLast,
                                'gender' => $_POST["sibling_gender$i"] ?? '',
                                'email' => $_POST["sibling_email$i"] ?? '',
                                'parentage' => $_POST["sibling_option$i"] ?? '',
                                'other_parent_name' => $_POST["sibling_other_parent$i"] ?? '',
                            ], $sibCtx);
                            $sibKind = is_array($sibCtx) ? \App\services\FamilyRelationshipRequestService::kindForParentage((string)$sibCtx['parentage']) : null;
                            if ($sibNodeId > 0 && $sibKind !== null) {
                                $addRelRequest($sibNodeId, $sibKind, (int)$sibCtx['union_id'], (int)$sibCtx['shared_parent_id']);
                            }
                        }
                    }

                    $db->commit();

                    $requesterName = trim((string)($_SESSION['fName'] ?? '') . ' ' . (string)($_SESSION['lName'] ?? '')) ?: 'A family member';
                    foreach ($relRequests as $rr) {
                        \App\services\FamilyRelationshipRequestService::notify($db, $familyCode, $relRequesterId, $requesterName, $rr['node_id'], $rr['kind'], $rr['requests']);
                    }
                } catch (\Exception $e) {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                    throw $e;
                }
            }

            $action = $_POST['action'] ?? '';
            unsetPostData($_POST, [
                'email', 'mobile', 'country', 'occupation', 'employmentStatus',
                'father_first_name', 'father_last_name', 'father_name', 'father_email', 'father_mobile',
                'mother_first_name', 'mother_last_name', 'mother_name', 'mother_maiden', 'maiden_name', 'mother_email', 'mother_mobile',
                'spouse_name', 'spouse_email', 'spouse_mobile', 'spouse_gender', 'parents_status', 'children', 'sibling', 'maritalStatus', 'wedding_date', 'button', 'action'
            ]);

            $successMsg = match ($action) {
                'updateProfile' => 'Profile details successfully updated.',
                'updateParents' => 'Parents information successfully updated.',
                'updateChildren' => 'Children information successfully updated.',
                'updateSiblings' => 'Siblings information successfully updated.',
                'updateMarital' => 'Marital status and spouse details successfully updated.',
                default => 'Changes successfully saved.'
            };

            msgSuccess(200, $successMsg);
        } catch (\Throwable $th) {
            showError($th);
        }
    }

    /**
     * Dedicated AJAX endpoint to update wedding anniversary from profile smart prompt banner.
     */
    public function updateAnniversary(): void
    {
        parent::__construct();

        if (empty($_SESSION['id'])) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(401);
            echo json_encode(['status' => 401, 'message' => 'Authentication required.']);
            return;
        }

        $userId = cleanSession((string)$_SESSION['id']);

        // Parse JSON payload if request is JSON-encoded
        $contentType = (string)($_SERVER['HTTP_CONTENT_TYPE'] ?? ($_SERVER['CONTENT_TYPE'] ?? ''));
        if (str_contains($contentType, 'application/json')) {
            $raw = json_decode((string)file_get_contents('php://input'), true);
            if (is_array($raw)) {
                $_POST = array_merge($_POST, $raw);
            }
        }

        // CSRF verification
        $token = (string)($_POST['token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));

        if (!empty($_SESSION['token']) && !hash_equals((string)$_SESSION['token'], $token)) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(403);
            echo json_encode(['status' => 403, 'message' => 'Security token verification failed. Please refresh the page.']);
            return;
        }

        $weddingDate = trim((string)($_POST['wedding_date'] ?? ''));
        if (empty($weddingDate)) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(400);
            echo json_encode(['status' => 400, 'message' => 'Please provide a valid wedding date.']);
            return;
        }

        $db = Db::connect2();
        $synced = self::syncWeddingAnniversary($db, $userId, $weddingDate);

        header('Content-Type: application/json; charset=utf-8');
        if ($synced) {
            echo json_encode([
                'status' => 200,
                'message' => 'Wedding anniversary successfully saved! Your family network will now celebrate your special day every year.'
            ]);
        } else {
            http_response_code(400);
            echo json_encode([
                'status' => 400,
                'message' => 'Please enter a valid wedding date (e.g. DD/MM/YYYY, such as 14/06/2015, or select from the calendar).'
            ]);
        }
    }

    /**
     * Resilient date normalizer accepting ISO (YYYY-MM-DD), UK/European (DD/MM/YYYY, DD-MM-YYYY, DD.MM.YYYY),
     * US (MM/DD/YYYY), 2-digit years, and natural textual dates (e.g. 20 June 2015, 20th June 2015).
     * Strictly verifies calendar validity via checkdate() and returns clean YYYY-MM-DD or null.
     */
    public static function normalizeWeddingDate(string $raw): ?string
    {
        $clean = trim($raw);
        if ($clean === '') {
            return null;
        }

        // Remove ordinal suffixes (1st, 2nd, 3rd, 4th, 20th, etc.)
        $clean = (string)preg_replace('/(\b\d{1,2})(?:st|nd|rd|th)\b/i', '$1', $clean);
        // Normalize multiple spaces
        $clean = (string)preg_replace('/\s+/', ' ', $clean);

        $currentYear = (int)date('Y');
        $minYear = 1900;
        $maxYear = $currentYear + 1; // allow upcoming celebrations within next 12 months

        // 1. ISO format: YYYY-MM-DD or YYYY/MM/DD or YYYY.MM.DD with optional single-digit month/day
        if (preg_match('/^(\d{4})[-\/\.](\d{1,2})[-\/\.](\d{1,2})$/', $clean, $m)) {
            $y = (int)$m[1];
            $mon = (int)$m[2];
            $day = (int)$m[3];
            if ($y >= $minYear && $y <= $maxYear && checkdate($mon, $day, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $mon, $day);
            }
            return null;
        }

        // 2. UK / European format: DD/MM/YYYY or DD-MM-YYYY or DD.MM.YYYY with 4-digit year
        if (preg_match('/^(\d{1,2})[-\/\.](\d{1,2})[-\/\.](\d{4})$/', $clean, $m)) {
            $first = (int)$m[1];
            $second = (int)$m[2];
            $y = (int)$m[3];

            if ($y >= $minYear && $y <= $maxYear) {
                // Primary: assume DD/MM/YYYY (UK standard) if checkdate(month=$second, day=$first, year=$y) is valid
                if (checkdate($second, $first, $y)) {
                    return sprintf('%04d-%02d-%02d', $y, $second, $first);
                }
                // Fallback: MM/DD/YYYY (US standard) if first is valid month and second is valid day
                if (checkdate($first, $second, $y)) {
                    return sprintf('%04d-%02d-%02d', $y, $first, $second);
                }
            }
            return null;
        }

        // 3. 2-digit year format: DD/MM/YY or DD-MM-YY or DD.MM.YY (e.g. 20/06/15 -> 2015)
        if (preg_match('/^(\d{1,2})[-\/\.](\d{1,2})[-\/\.](\d{2})$/', $clean, $m)) {
            $first = (int)$m[1];
            $second = (int)$m[2];
            $twoDigitYear = (int)$m[3];
            $y = $twoDigitYear < 70 ? 2000 + $twoDigitYear : 1900 + $twoDigitYear;

            if ($y >= $minYear && $y <= $maxYear) {
                if (checkdate($second, $first, $y)) {
                    return sprintf('%04d-%02d-%02d', $y, $second, $first);
                }
                if (checkdate($first, $second, $y)) {
                    return sprintf('%04d-%02d-%02d', $y, $first, $second);
                }
            }
            return null;
        }

        // 4. Textual formats (e.g. '20 June 2015', 'June 20, 2015', '20 Jun 2015')
        $textualFormats = [
            'j F Y', 'd F Y', 'j M Y', 'd M Y',
            'F j, Y', 'F j Y', 'M j, Y', 'M j Y',
            'Y F j', 'Y M j'
        ];
        foreach ($textualFormats as $fmt) {
            $dt = \DateTimeImmutable::createFromFormat($fmt, $clean);
            if ($dt) {
                $errs = \DateTimeImmutable::getLastErrors();
                if (empty($errs['warning_count']) && empty($errs['error_count'])) {
                    $y = (int)$dt->format('Y');
                    $mon = (int)$dt->format('m');
                    $day = (int)$dt->format('d');
                    if ($y >= $minYear && $y <= $maxYear && checkdate($mon, $day, $y)) {
                        return $dt->format('Y-m-d');
                    }
                }
            }
        }

        // 5. Fallback: strtotime with strict calendar validation
        $ts = strtotime($clean);
        if ($ts !== false) {
            $y = (int)date('Y', $ts);
            $mon = (int)date('m', $ts);
            $day = (int)date('d', $ts);
            if ($y >= $minYear && $y <= $maxYear && checkdate($mon, $day, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $mon, $day);
            }
        }

        return null;
    }

    /**
     * Synchronise wedding anniversary into family_unions and events tables.
     */
    public static function syncWeddingAnniversary(\PDO $db, string $userId, string $weddingDate): bool
    {
        $normalizedDate = self::normalizeWeddingDate($weddingDate);
        if ($normalizedDate === null) {
            return false;
        }

        $weddingDate = $normalizedDate;
        $mYear = (int)substr($weddingDate, 0, 4);

        try {
            // Fetch user node details
            $nodeStmt = $db->prepare("SELECT id, family_code, first_name, last_name, gender, generation_level FROM family_nodes WHERE user_id = ? LIMIT 1");
            $nodeStmt->execute([$userId]);
            $node = $nodeStmt->fetch(\PDO::FETCH_ASSOC);

            $famCode = (string)($node['family_code'] ?? ($_SESSION['famCode'] ?? ''));

            if ($node) {
                $nodeId = (int)$node['id'];
                // Find current married union for this node
                $uStmt = $db->prepare("
                    SELECT id FROM family_unions 
                    WHERE (partner_1_id = ? OR partner_2_id = ?) AND union_type = 'married' AND is_current = 1
                    ORDER BY id DESC LIMIT 1
                ");
                $uStmt->execute([$nodeId, $nodeId]);
                $unionId = $uStmt->fetchColumn();

                if ($unionId) {
                    $updU = $db->prepare("UPDATE family_unions SET marriage_date = ?, marriage_year = ? WHERE id = ?");
                    $updU->execute([$weddingDate, $mYear, (int)$unionId]);
                } else {
                    // Create a placeholder spouse union so the date is safely anchored
                    $spouseGender = ($node['gender'] ?? 'Male') === 'Female' ? 'Male' : 'Female';
                    $spouseName = $spouseGender === 'Female' ? 'Wife' : 'Husband';
                    $genLevel = (int)($node['generation_level'] ?? 0);
                    $avatar = $spouseGender === 'Female' ? '/resources/images/profile/avatarF.png' : '/resources/images/profile/avatarM.png';

                    $insNode = $db->prepare("
                        INSERT INTO family_nodes (family_code, first_name, last_name, gender, generation_level, avatar_url, bio, is_placeholder)
                        VALUES (?, ?, '', ?, ?, ?, 'Spouse', 1)
                    ");
                    $insNode->execute([$famCode, $spouseName, $spouseGender, $genLevel, $avatar]);
                    $spouseNodeId = (int)$db->lastInsertId();

                    $insU = $db->prepare("
                        INSERT INTO family_unions (family_code, partner_1_id, partner_2_id, union_type, marriage_date, marriage_year, is_current)
                        VALUES (?, ?, ?, 'married', ?, ?, 1)
                    ");
                    $insU->execute([$famCode, $nodeId, $spouseNodeId, $weddingDate, $mYear]);
                }
            }

            // Upsert into `events` table (yearly anniversary recurring event)
            $chkEvt = $db->prepare("SELECT no FROM events WHERE id = ? AND eventType = 'Anniversary' LIMIT 1");
            $chkEvt->execute([$userId]);
            $existingNo = $chkEvt->fetchColumn();

            $userName = trim(($node['first_name'] ?? '') . ' ' . ($node['last_name'] ?? ''));
            if ($userName === '') {
                $userP = $db->prepare("SELECT firstName, lastName FROM personal WHERE id = ? LIMIT 1");
                $userP->execute([$userId]);
                $pRow = $userP->fetch(\PDO::FETCH_ASSOC);
                $userName = trim(($pRow['firstName'] ?? '') . ' ' . ($pRow['lastName'] ?? ''));
            }
            if ($userName === '') {
                $userName = 'Family Member';
            }

            $eventName = "{$userName}'s Wedding Anniversary";

            if ($existingNo) {
                $updEvt = $db->prepare("
                    UPDATE events 
                    SET eventName = ?, eventDate = ?, eventFrequency = 'Yearly', updated_at = NOW() 
                    WHERE no = ?
                ");
                $updEvt->execute([$eventName, $weddingDate, $existingNo]);
            } else {
                $insEvt = $db->prepare("
                    INSERT INTO events (id, eventName, eventDate, eventType, eventDescription, eventFrequency, eventCode, created_at, updated_at)
                    VALUES (?, ?, ?, 'Anniversary', 'Wedding Anniversary celebration and milestone blessings', 'Yearly', ?, NOW(), NOW())
                ");
                $insEvt->execute([$userId, $eventName, $weddingDate, $famCode]);
            }

            // Ensure personal marital_status is 'Married'
            $updPersonal = $db->prepare("
                UPDATE personal 
                SET marital_status = 'Married', updated_at = NOW() 
                WHERE id = ? AND (marital_status IS NULL OR marital_status = '' OR marital_status = 'Single')
            ");
            $updPersonal->execute([$userId]);

            return true;
        } catch (\Throwable $e) {
            error_log('[SettingController::syncWeddingAnniversary] Error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * POST /api/family-code/switch-active
     * Switches the active Bucket B family code in session after verifying membership.
     */
    public function switchActiveFamilyCode(): void
    {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        try {
            $userId = (string)($_SESSION['id'] ?? '');
            if ($userId === '') {
                http_response_code(401);
                echo json_encode(['status' => 'error', 'message' => 'Authentication required.']);
                return;
            }

            $raw = file_get_contents('php://input');
            $json = is_string($raw) && trim($raw) !== '' ? (json_decode($raw, true) ?: []) : [];
            $sessionToken = (string)($_SESSION['token'] ?? '');
            $headerToken = (string)($_SERVER['HTTP_X_XSRF_TOKEN'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
            $bodyToken = (string)($json['token'] ?? $_POST['token'] ?? '');
            $provided = $headerToken !== '' ? $headerToken : $bodyToken;

            if ($sessionToken === '' || $provided === '' || !hash_equals($sessionToken, $provided)) {
                http_response_code(403);
                echo json_encode(['status' => 'error', 'message' => 'Invalid CSRF token.']);
                return;
            }

            $requestedCode = (string)($json['family_code'] ?? $_POST['family_code'] ?? '');
            if (!BaseController::setActiveFamilyCode($requestedCode, $userId)) {
                http_response_code(403);
                echo json_encode(['status' => 'error', 'message' => 'You do not hold an approved membership for that family code.']);
                return;
            }

            $activeCode = BaseController::getActiveFamilyCode($userId);
            try {
                \Src\AuditLogger::log('family_code.switch_active', [
                    'user_id' => $userId,
                    'active_fam_code' => $activeCode,
                ]);
            } catch (\Throwable) {
                // Non-fatal audit logging
            }

            echo json_encode([
                'status' => 'success',
                'activeFamCode' => $activeCode,
            ]);
        } catch (\Throwable $e) {
            error_log('[SettingController::switchActiveFamilyCode] ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Unable to switch active family code.']);
        }
    }
}
