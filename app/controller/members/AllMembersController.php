<?php
declare(strict_types=1);

namespace App\controller\members;


use Src\{
    Select,
    Delete,
    CheckToken
};
use App\model\AllMembersData;
use App\controller\BaseController;
use Exception;
use Src\Exceptions\ForbiddenException;
use Src\functionality\SignIn;

final class AllMembersController extends AllMembersData
{
    public function index(): void
    {
        try {

            view('member/showMembers');
        } catch (\Throwable $th) {
            showError($th);
        }
    }

    public function processApiData(): void
    {
        try {
            $id = $_SESSION['id'] ?? null;
            if (!$id) {
                $tokenVerify = SignIn::verify();
                $id = $tokenVerify['id'];
            }

            $result = $this->getAllMembers($id);

            msgSuccess(200, $result);
        } catch (\Throwable $th) {
            showError($th);
        }
    }

    public function processApiData2(): void
    {
        try {
            $result = $this->getAllMembersNoPics();
            echo json_encode(['status' => 'success', 'message' => $result]);
        } catch (\Throwable $th) {
            showError($th);
        }
    }

    /**
     * GET /allMembers/allData
     * Returns directory members outside the caller's family,
     * respecting privacy opt-out preferences.
     */
    public function getAllUsersDataFn(): void
    {
        try {
            $sessId = (string) ($_SESSION['id'] ?? '');
            if ($sessId !== '') {
                $requesterId = $sessId;
            } else {
                $payload = SignIn::verify('users');
                $requesterId = (string) cleanSession((string)$payload['id']);
            }


            if ($requesterId === '') {
                msgException(401, 'Unauthorized');
                return;
            }

            $famCode = (string) ($_SESSION['famCode'] ?? '');
            if ($famCode === '') {
                try {
                    $stmtFam = self::connect2()->prepare('SELECT famCode FROM personal WHERE id = ?');
                    $stmtFam->execute([$requesterId]);
                    $famCode = (string) ($stmtFam->fetchColumn() ?: '');
                } catch (\Throwable) {
                    $famCode = '';
                }
            }

            $limit  = isset($_GET['limit']) ? max(1, min((int) $_GET['limit'], 200)) : 200;
            $offset = isset($_GET['offset']) ? max(0, (int) $_GET['offset']) : 0;

            $result = $this->getAllUsersData($requesterId, $famCode, $limit, $offset);
            msgSuccess(200, $result);
        } catch (\Throwable $th) {
            showError($th);
            msgException(500, 'Unable to load directory members');
        }
    }



    // /**
    //  * @return never
    //  */
    // public function setProfile($id)
    // {
    //     $id = checkInput($id);
    //     $_SESSION['id'] = $id;
    //     header("Location: /allMembers/getProfile");
    //     die();
    // }
    // /allMembers/setProfile?id
    public function getProfile(mixed $id = null): void
    {
        try {
            $sessId = $_SESSION['id'] ?? null;
            if (!$sessId) {
                SignIn::verify();
                $sessId = $_SESSION['id'] ?? null;
            }

            $id = checkInput($id);
            $id = is_string($id) && $id !== '' ? $id : (is_string($sessId) ? $sessId : '');
            $data = BaseController::findMemberById($id);

            // IDOR guard: only view a profile you'd see in the directory — a
            // shared family or an approved connection. Otherwise a logged-in
            // user could read any member's profile, relatives and DOB by id.
            if (!BaseController::sessionCanViewMember($id, (string) ($data['famCode'] ?? ''))) {
                http_response_code(403);
                echo json_encode(['error' => 'You can only view profiles within your family or approved connections.']);
                exit;
            }

            $viewerId = (string)$sessId;
            if ($viewerId !== (string)$id && !empty($data)) {
                $visiblePrimary = BaseController::viewerCanSeeFamilyCode((string)($data['primaryFamCode'] ?? ($data['famCode'] ?? '')), $viewerId);
                $visibleMaternal = BaseController::viewerCanSeeFamilyCode((string)($data['maternalFamCode'] ?? ($data['otherFamCode'] ?? '')), $viewerId);
                if (!$visiblePrimary && !$visibleMaternal) {
                    $data['famCode'] = '';
                    $data['primaryFamCode'] = '';
                    $data['maternalFamCode'] = '';
                    $data['otherFamCode'] = '';
                    $data['familyCode2'] = '';
                } else {
                    if (!$visiblePrimary) {
                        $data['primaryFamCode'] = '';
                        if (isset($data['famCode']) && !BaseController::viewerCanSeeFamilyCode((string)$data['famCode'], $viewerId)) {
                            $data['famCode'] = (string)($data['maternalFamCode'] ?? ($data['otherFamCode'] ?? ''));
                        }
                    }
                    if (!$visibleMaternal) {
                        $data['maternalFamCode'] = '';
                        $data['otherFamCode'] = '';
                        $data['familyCode2'] = '';
                    }
                }
            }

            $query = Select::formAndMatchQuery(selection: "SELECT_ONE", table: 'images', identifier1: "id");
            $pictures = Select::selectFn2(query: $query, bind: [$id]);

            // Fetch authoritative immediate family (Family Tree DAG + Reciprocal Bridge)
            $relativesWithImgs = (new \App\services\ImmediateFamilyService())->getImmediateFamily((string) $id);

            // Fetch total published posts count
            $db = \Src\Db::connect();
            $postCountStmt = $db->prepare("SELECT COUNT(*) FROM post WHERE id = ? AND post_status = 'published'");
            $postCountStmt->execute([$id]);
            $postCount = (int)$postCountStmt->fetchColumn();

            // Fetch public photos only
            $publicPhotos = \App\model\Post::getAllImagesByAuthor($id, true);

            // Fetch active cover photo and check edit permissions (member themselves or admin)
            $cover = (new \App\services\CoverPhotoService())->getCurrent((string) $id);
            $isAdmin = (!empty($_SESSION['auth']['type']) && in_array((string)($_SESSION['auth']['type'] ?? ''), ['admin', 'super_admin'], true))
                || in_array((string)($_SESSION['type'] ?? ''), ['admin', 'super_admin'], true);
            $isOwnProfile = ($viewerId !== '' && $viewerId === (string) $id);
            $canEditCover = ($sessId === $id || $isAdmin);

            $profileArcadeBadges = [];
            $viewerFam = (string)($_SESSION['famCode'] ?? '');
            if ($viewerFam !== '' && $id !== '') {
                try {
                    $badgeMap = \App\services\FamilyArcadeService::getFamilyBadgesForUsers(\Src\Db::connect2(), $viewerFam, [(string) $id]);
                    $profileArcadeBadges = $badgeMap[(string) $id] ?? [];
                } catch (\Throwable $e) {
                    $profileArcadeBadges = [];
                }
            }

            $timelinePosts = [];
            if ($viewerId !== '' && $id !== '') {
                try {
                    $viewerFam = (string)($_SESSION['famCode'] ?? '');
                    $viewerFamCodes = $_SESSION['famCodes'] ?? ($viewerFam !== '' ? [$viewerFam] : []);
                    $timelinePage = (new \App\repository\FeedRepository())->getFeedPostsPage(
                        $viewerId,
                        is_array($viewerFamCodes) ? $viewerFamCodes : [$viewerFamCodes],
                        10,
                        0,
                        '',
                        null,
                        (string) $id
                    );
                    $timelinePosts = $timelinePage['posts'];
                } catch (\Throwable $e) {
                    $timelinePosts = [];
                }
            }

            \App\controller\BaseController::viewWithCsp(
                'member/getProfile',
                compact('data', 'pictures', 'relativesWithImgs', 'postCount', 'publicPhotos', 'cover', 'canEditCover', 'isOwnProfile', 'profileArcadeBadges', 'timelinePosts')
                + ['viewedMemberId' => (string) $id]
            );
        } catch (Exception $e) {
            showError($e);
        }
    }

    // /allMembers/removeProfile?removeProfile
    public function removeProfile(mixed $apr = null, mixed $req = null): bool
    {
        try {
            // Defensively validate CSRF token (supports X-XSRF-TOKEN, X-CSRF-TOKEN, headers, cookie, POST/GET)
            $sessionToken = $_SESSION['token'] ?? '';
            $headerToken = $_SERVER['HTTP_X_XSRF_TOKEN'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_SERVER['HTTP_CSRF_TOKEN'] ?? '';
            if (empty($headerToken) && function_exists('getallheaders')) {
                $headers = getallheaders();
                $headerToken = $headers['X-XSRF-TOKEN'] ?? $headers['X-CSRF-TOKEN'] ?? $headers['X-XSRF-Token'] ?? $headers['X-CSRF-Token'] ?? $headers['x-xsrf-token'] ?? $headers['x-csrf-token'] ?? '';
            }

            $isTokenValid = false;
            if (!empty($sessionToken)) {
                if (!empty($headerToken) && hash_equals($sessionToken, $headerToken)) {
                    $isTokenValid = true;
                } elseif (!empty($_POST['token']) && hash_equals($sessionToken, (string)$_POST['token'])) {
                    $isTokenValid = true;
                } elseif (!empty($_GET['token']) && hash_equals($sessionToken, (string)$_GET['token'])) {
                    $isTokenValid = true;
                } elseif (!empty($_COOKIE['XSRF-TOKEN']) && hash_equals($sessionToken, (string)$_COOKIE['XSRF-TOKEN'])) {
                    $isTokenValid = true;
                }
            }

            if (!$isTokenValid) {
                CheckToken::tokenCheck();
            }

            $sessionId = (string) ($_SESSION['id'] ?? '');
            if ($sessionId === '') {
                $payload = SignIn::verify('users');
                $sessionId = (string) \cleanSession((string) $payload['id']);
            }

            // Sanitize inputs
            $aprClean = $apr !== null ? checkInput($apr) : '';
            $reqClean = $req !== null ? checkInput($req) : '';
            $apr = is_string($aprClean) ? $aprClean : '';
            $req = is_string($reqClean) ? $reqClean : '';

            // If only one ID is passed (the target member), pair it with current session ID
            if ($apr !== '' && ($req === '' || $req === 'null' || $req === 'undefined')) {
                if ($apr === $sessionId) {
                    msgException(400, 'Target member ID required.');
                    return false;
                }
                $req = $sessionId;
            } elseif ($req !== '' && ($apr === '' || $apr === 'null' || $apr === 'undefined')) {
                if ($req === $sessionId) {
                    msgException(400, 'Target member ID required.');
                    return false;
                }
                $apr = $sessionId;
            }

            if ($req === '' || $req === 'null' || $req === 'undefined') {
                $req = $sessionId;
            }
            if ($apr === '' || $apr === 'null' || $apr === 'undefined') {
                $apr = $sessionId;
            }

            // IDOR + authz guard: the caller must be one of the two parties to
            // the connection they're deleting. Without this any logged-in user
            // could wipe arbitrary approver/requester rows by guessing ids.
            if ($sessionId === '' || (!hash_equals($sessionId, $apr) && !hash_equals($sessionId, $req))) {
                http_response_code(403);
                echo json_encode(['error' => 'You can only remove your own connections.']);
                exit;
            }

            $targetId = hash_equals($sessionId, $apr) ? $req : $apr;
            $db = \Src\Db::connect2();

            $removed = false;

            // 1. Delete cross-family connection in requestMgt
            $stmtReq = $db->prepare(
                "DELETE FROM requestMgt WHERE (approver_id = ? AND requester_id = ?) OR (approver_id = ? AND requester_id = ?)"
            );
            $stmtReq->execute([$apr, $req, $req, $apr]);
            if ($stmtReq->rowCount() > 0) {
                $removed = true;
            }

            // 2. Check if caller and target share a family code or user_families association
            $caller = BaseController::findMemberById($sessionId);
            $target = BaseController::findMemberById($targetId);

            $callerFamCode = strtoupper(trim(str_replace('#', '', (string)($caller['famCode'] ?? ''))));
            $targetFamCode = strtoupper(trim(str_replace('#', '', (string)($target['famCode'] ?? ''))));

            // Also check user_families table for shared family codes
            $famStmt = $db->prepare("SELECT family_code FROM user_families WHERE user_id = ?");
            $famStmt->execute([$sessionId]);
            $callerFamCodes = array_map(fn($r) => strtoupper(trim(str_replace('#', '', (string)$r['family_code']))), $famStmt->fetchAll(\PDO::FETCH_ASSOC) ?: []);
            if ($callerFamCode !== '' && !in_array($callerFamCode, $callerFamCodes, true)) {
                $callerFamCodes[] = $callerFamCode;
            }

            // Check if target is in any of caller's family codes
            $isSameFamily = ($callerFamCode !== '' && $callerFamCode === $targetFamCode);
            if (!$isSameFamily && !empty($callerFamCodes)) {
                $placeholders = implode(',', array_fill(0, count($callerFamCodes), '?'));
                $sql = sprintf("SELECT COUNT(*) FROM user_families WHERE user_id = ? AND UPPER(TRIM(REPLACE(family_code, '#', ''))) IN (%s)", $placeholders);
                $targetFamCheck = $db->prepare($sql);
                $targetFamCheck->execute(array_merge([$targetId], $callerFamCodes));
                if (((int)$targetFamCheck->fetchColumn()) > 0) {
                    $isSameFamily = true;
                }
            }

            if ($isSameFamily) {
                // Delete user_families records linking target to any of caller's family codes
                if (!empty($callerFamCodes)) {
                    $placeholders = implode(',', array_fill(0, count($callerFamCodes), '?'));
                    $sql = sprintf("DELETE FROM user_families WHERE user_id = ? AND UPPER(TRIM(REPLACE(family_code, '#', ''))) IN (%s)", $placeholders);
                    $delFamStmt = $db->prepare($sql);
                    $delFamStmt->execute(array_merge([$targetId], $callerFamCodes));
                }

                // If target's primary personal.famCode matches caller's family code, isolate target to new solo family code
                if ($targetFamCode !== '' && in_array($targetFamCode, $callerFamCodes, true)) {
                    try {
                        $approvalService = new \App\service\FamilyCodeApprovalService($db);
                        $targetSurname = (string)($target['lastName'] ?? 'Member');
                        $approvalService->switchUserToSoloFamily($targetId, $targetSurname, $target);
                    } catch (\Throwable $switchEx) {
                        error_log('[removeProfile] Solo family switch warning: ' . $switchEx->getMessage());
                    }
                }

                // Clean up target from family_nodes and linked unions/children for caller's family codes
                if (!empty($callerFamCodes)) {
                    try {
                        $placeholders = implode(',', array_fill(0, count($callerFamCodes), '?'));
                        // Find node IDs for target in caller's family codes
                        $sql = sprintf("SELECT id FROM family_nodes WHERE user_id = ? AND UPPER(TRIM(REPLACE(family_code, '#', ''))) IN (%s)", $placeholders);
                        $nodeStmt = $db->prepare($sql);
                        $nodeStmt->execute(array_merge([$targetId], $callerFamCodes));
                        $targetNodeIds = array_column($nodeStmt->fetchAll(\PDO::FETCH_ASSOC) ?: [], 'id');

                        foreach ($targetNodeIds as $tNodeId) {
                            $tNodeIdInt = (int)$tNodeId;
                            // Remove from child links
                            $db->prepare("DELETE FROM family_node_children WHERE child_id = ?")->execute([$tNodeIdInt]);
                            // Remove from unions where partner
                            $uStmt = $db->prepare("SELECT id FROM family_unions WHERE partner_1_id = ? OR partner_2_id = ?");
                            $uStmt->execute([$tNodeIdInt, $tNodeIdInt]);
                            $uIds = array_column($uStmt->fetchAll(\PDO::FETCH_ASSOC) ?: [], 'id');
                            if (!empty($uIds)) {
                                $uPlaceholders = implode(',', array_fill(0, count($uIds), '?'));
                                $sqlChildren = sprintf("DELETE FROM family_node_children WHERE union_id IN (%s)", $uPlaceholders);
                                $db->prepare($sqlChildren)->execute($uIds);
                                $sqlUnions = sprintf("DELETE FROM family_unions WHERE id IN (%s)", $uPlaceholders);
                                $db->prepare($sqlUnions)->execute($uIds);
                            }
                            // Delete node
                            $db->prepare("DELETE FROM family_nodes WHERE id = ?")->execute([$tNodeIdInt]);
                        }
                    } catch (\Throwable $nodeEx) {
                        error_log('[removeProfile] family_nodes cleanup warning: ' . $nodeEx->getMessage());
                    }
                }

                // Clean up any pending approval requests
                try {
                    $delReq = $db->prepare("DELETE FROM family_approval_requests WHERE (id = ? AND approver_id = ?) OR (id = ? AND approver_id = ?)");
                    $delReq->execute([$targetId, $sessionId, $sessionId, $targetId]);
                } catch (\Throwable $reqEx) {
                    error_log('[removeProfile] Approval request cleanup warning: ' . $reqEx->getMessage());
                }

                $removed = true;
            }

            if ($removed) {
                msgSuccess(200, "success");
                return true;
            } else {
                msgException(404, "No active connection or family relationship found to remove");
                return false;
            }
        } catch (\Throwable $e) {
            showError($e);
            return false;
        }
    }

    /**
     * GET /allMembers/search?q=...&limit=30&offset=0
     * Server-side search across family + wider directory.
     */
    public function search(): void
    {
        try {
            $sessId = (string) ($_SESSION['id'] ?? '');
            if ($sessId !== '') {
                $requesterId = $sessId;
            } else {
                $payload = SignIn::verify('users');
                $requesterId = (string) cleanSession((string)$payload['id']);
            }

            // Resolve caller family code for relationship prioritization
            $famCode = (string) ($_SESSION['famCode'] ?? '');
            if ($famCode === '' && $requesterId !== '') {
                try {
                    $stmtFam = self::connect2()->prepare('SELECT famCode FROM personal WHERE id = ?');
                    $stmtFam->execute([$requesterId]);
                    $famCode = (string) ($stmtFam->fetchColumn() ?: '');
                } catch (\Throwable) {
                    $famCode = '';
                }
            }

            $term   = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
            $limit  = isset($_GET['limit']) ? max(1, min((int) $_GET['limit'], 100)) : 30;
            $offset = isset($_GET['offset']) ? max(0, (int) $_GET['offset']) : 0;

            $results = $this->searchMembers($requesterId, $famCode, $term, $limit, $offset);

            msgSuccess(200, $results);
        } catch (\Throwable $th) {
            showError($th);
            msgException(500, 'Unable to search members');
        }
    }
}

