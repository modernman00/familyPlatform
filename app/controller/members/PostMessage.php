<?php
declare(strict_types=1);

namespace App\controller\members;

use App\classes\{PushNotificationClass, Pusher, VideoParser};

use App\model\{
    Post,
    AllMembersData,
    PollData,
};

use Src\functionality\SendEmailFunctionality as SendMail;
use Src\{CheckToken, Update};
use Src\Exceptions\ForbiddenException;
use Src\Exceptions\ValidationException;
use Src\Utility;
use Src\functionality\SignIn;

final class PostMessage
{
    /**
     * Narrows a checkInput()-style result (which may come back as array|string|null)
     * down to the int|string identifier the model layer requires.
     */
    private static function asIdentifier(mixed $value): int|string
    {
        if (is_int($value) || is_string($value)) {
            return $value;
        }

        throw new ValidationException('Invalid identifier supplied.');
    }

    /**
     * Index
     *
     * Gets all the post on the profile page
     *
     * Sets the count of all the posts in the session variable
     *
     * @return void
     */
    public static function index()
    {
        try {
            $id = !empty($_SESSION['id']) ? (string) $_SESSION['id'] : (string) \cleanSession((string) SignIn::verify('users')['id']);
            if ($id === '') {
                throw new ForbiddenException('Unable to verify user identity.');
            }
            $id = (string) $id;
            $famCodes = $_SESSION['famCodes'] ?? [\cleanSession((string)($_SESSION['famCode'] ?? ''))];

            // Read-only from here on: drop the session lock so this (comment- and
            // reaction-heavy) query does not block the profile page's other
            // concurrent AJAX calls queued behind the same session file lock.
            \releaseSessionLock();

            // Get pagination & filter parameters
            $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
            $page = max(1, $page);
            // Cap page size so one request can never pull the whole feed; keeps legacy default of 50.
            $limit = isset($_GET['limit']) ? max(1, min(50, (int) $_GET['limit'])) : 50;
            $filter = isset($_GET['filter']) ? trim((string)$_GET['filter']) : '';
            $personId = isset($_GET['person_id']) ? trim((string)$_GET['person_id']) : '';
            $cursor = isset($_GET['cursor']) ? trim((string)$_GET['cursor']) : '';
            // Optional explicit offset lets legacy callers paginate when cursor is omitted.
            $offset = ($cursor !== '') ? 0 : (isset($_GET['offset']) ? max(0, (int) $_GET['offset']) : ($page - 1) * $limit);

            // 1. Get visible posts with cursor/limit+1 pagination across multiple families via unified FeedRepository
            $feedRepo = new \App\repository\FeedRepository();
            $pageData = $feedRepo->getFeedPostsPage(
                $id,
                $famCodes,
                $limit,
                $offset,
                $filter,
                $cursor !== '' ? $cursor : null,
                $personId !== '' ? $personId : null
            );
            $posts = $pageData['posts'];
            $hasMore = $pageData['has_more'];
            $nextCursor = $pageData['next_cursor'];

            if (!$posts) {
                msgSuccess(
                    code: 200,
                    msg: [
                        'message' => [],
                        'pagination' => [
                            'per_page' => $limit,
                            'current_page' => $page,
                            'has_more' => false,
                            'next_cursor' => null
                        ]
                    ]
                );
                return;
            }

            $posts = self::hydrateCommentsOnPosts($posts, $id, $famCodes);

            msgSuccess(
                code: 200,
                msg: [
                    'message' => $posts,
                    'pagination' => [
                        'per_page' => $limit,
                        'current_page' => $page,
                        'has_more' => $hasMore,
                        'next_cursor' => $nextCursor
                    ]
                ]
            );
        } catch (\Throwable $th) {
            \showError($th);
        }
    }

    /**
     * Batch-hydrate comments, comment reaction counts/actors, and viewer reaction state
     * onto an array of post arrays in 3 read-only queries total.
     *
     * @param array<int, array<string, mixed>> $posts
     * @param string $viewerId
     * @param array<int, string>|null $viewerFamCodes
     * @return array<int, array<string, mixed>>
     */
    public static function hydrateCommentsOnPosts(array $posts, string $viewerId, ?array $viewerFamCodes = null): array
    {
        if ($posts === []) {
            return $posts;
        }

        $commentsByPost = AllMembersData::commentProfilePicByPostNos(array_column($posts, 'post_no'), $viewerId);

        // Global PLATFORM broadcasts are visible across families, so scope their
        // comment stream to comments authored by the viewer, official accounts,
        // or verified members of the viewer's own family code(s).
        $platformPostNos = [];
        $platformCommenterIds = [];
        foreach ($posts as $postRow) {
            $pNo = (string) ($postRow['post_no'] ?? '');
            if ($pNo === '' || empty($commentsByPost[$pNo])) {
                continue;
            }
            $isPlatformPost = strtoupper(trim((string) ($postRow['postFamCode'] ?? ''))) === 'PLATFORM'
                || in_array((string) ($postRow['id'] ?? ''), ['FAMILY_PLATFORM_OFFICIAL', 'FAM_PLATFORM_OFFICIAL'], true);
            if (!$isPlatformPost) {
                continue;
            }
            $platformPostNos[$pNo] = true;
            foreach ($commentsByPost[$pNo] as $cRow) {
                $cid = trim((string) ($cRow['id'] ?? ''));
                if ($cid !== '') {
                    $platformCommenterIds[$cid] = true;
                }
            }
        }

        if ($platformPostNos !== []) {
            $sessionCodes = is_array($_SESSION['famCodes'] ?? null)
                ? $_SESSION['famCodes']
                : [(string) ($_SESSION['famCode'] ?? '')];
            $rawCodes = $viewerFamCodes ?? $sessionCodes;
            $allowedFamCodes = [];
            foreach ($rawCodes as $code) {
                $norm = strtoupper(ltrim(trim((string) $code), '#'));
                if ($norm !== '' && $norm !== 'PLATFORM') {
                    $allowedFamCodes[$norm] = true;
                }
            }
            $allowedFamList = array_keys($allowedFamCodes);

            $allowedAuthorIds = [
                'FAMILY_PLATFORM_OFFICIAL' => true,
                'FAM_PLATFORM_OFFICIAL'    => true,
            ];
            if ($viewerId !== '') {
                $allowedAuthorIds[$viewerId] = true;
            }

            $candidateIds = array_values(array_diff(array_keys($platformCommenterIds), array_keys($allowedAuthorIds)));
            if ($allowedFamList !== [] && $candidateIds !== []) {
                $idPlaceholders = implode(',', array_fill(0, count($candidateIds), '?'));
                $famPlaceholders = implode(',', array_fill(0, count($allowedFamList), '?'));
                $authSql = sprintf(
                    "SELECT DISTINCT id FROM personal
                     WHERE id IN (%s)
                       AND UPPER(TRIM(REPLACE(famCode, '#', ''))) IN (%s)
                     UNION
                     SELECT DISTINCT user_id AS id FROM user_families
                     WHERE user_id IN (%s)
                       AND status = 'approved'
                       AND UPPER(TRIM(REPLACE(family_code, '#', ''))) IN (%s)",
                    $idPlaceholders,
                    $famPlaceholders,
                    $idPlaceholders,
                    $famPlaceholders
                );
                $authStmt = \Src\Db::connect2()->prepare($authSql);
                $authStmt->execute([...$candidateIds, ...$allowedFamList, ...$candidateIds, ...$allowedFamList]);
                foreach ($authStmt->fetchAll(\PDO::FETCH_COLUMN) as $matchedId) {
                    $allowedAuthorIds[(string) $matchedId] = true;
                }
            }

            foreach (array_keys($platformPostNos) as $pNo) {
                $commentsByPost[$pNo] = array_values(array_filter(
                    $commentsByPost[$pNo],
                    static fn (array $c): bool => isset($allowedAuthorIds[trim((string) ($c['id'] ?? ''))])
                ));
            }
        }

        $allCommentNos = [];
        foreach ($commentsByPost as $postComments) {
            foreach ($postComments as $c) {
                if (!empty($c['comment_no'])) {
                    $allCommentNos[] = (int)$c['comment_no'];
                }
            }
        }

        $reactionsByComment = [];
        $userCommentReactions = [];
        if ($allCommentNos !== []) {
            $reactionsByComment = CommentReactionController::fetchReactionsBatch($allCommentNos);

            $cPlaceholders = implode(',', array_fill(0, count($allCommentNos), '?'));
            $cQuery = sprintf(
                'SELECT comment_no, label, reaction FROM comment_reactions WHERE id = ? AND comment_no IN (%s)',
                $cPlaceholders
            );
            $reactStmt = \Src\Db::connect2()->prepare($cQuery);
            $reactStmt->execute([$viewerId, ...$allCommentNos]);
            while ($reactRow = $reactStmt->fetch(\PDO::FETCH_ASSOC)) {
                $userCommentReactions[(string)$reactRow['comment_no']] = (string)($reactRow['label'] ?: $reactRow['reaction']);
            }
        }

        foreach ($posts as &$post) {
            $pNo = (string) ($post['post_no'] ?? '');
            $comments = $commentsByPost[$pNo] ?? [];
            if (isset($platformPostNos[$pNo])) {
                $post['comments'] = $comments;
                if (array_key_exists('comments_count', $post)) {
                    $post['comments_count'] = count($comments);
                }
            }
            if (!$comments) {
                continue;
            }

            foreach ($comments as &$comment) {
                $cKey = (string)($comment['comment_no'] ?? '');
                $comment['reactions'] = $reactionsByComment[$cKey] ?? [];
                $comment['user_reaction'] = $userCommentReactions[$cKey] ?? null;
            }
            unset($comment);

            $post['comments'] = $comments;
        }
        unset($post);

        return $posts;
    }

    // update post and comment as published 
    public static function updatePostAsPublished($postNo): void
    {
        try {
            Post::updatePostByStatusAsPublished($postNo);
            msgSuccess(200, "post updated successfully");
        } catch (\Throwable $th) {
            \showError($th);
        }
    }

    public static function updateCommentAsPublished($commentNo): void
    {
        try {
            Post::updateCommentByStatusAsPublished($commentNo);

            msgSuccess(200, "comment updated successfully");
        } catch (\Throwable $th) {
            \showError($th);
        }
    }


    // build for Pusher library
    /**
     * @return array|null
     *
     * @psalm-return list{0?: mixed,...}|null
     */
    private static function fetchNewMsg(callable $fetchFunction, ?array $params = null)
    {
        try {
            $items = (isset($params)) ? $fetchFunction(...$params) : $fetchFunction();
            $response = [];
            if ($items) {
                foreach ($items as $item) {
                    $item['origin'] = getenv("APP_URL2");
                    $response[] = $item;
                }
                return $response;
            }
        } catch (\Throwable $th) {
            showError($th);
        }
    }

    /**
     * Fetches unpublished posts for the current user's family code and broadcasts them via Pusher.
     * 
     * This function retrieves new posts that have not yet been published, based on the user's 
     * family code and member ID. The posts are then broadcasted to the 'posts-channel' with 
     * the event name 'new-post' using the Pusher library.
     * 
     * @return void
     */

    public static function getNewPostPusher(int|string|null $postNoOverride = null)
    {
        $id = \cleanSession((string)($_SESSION['id'] ?? ''));
        $famCode = checkInput($_SESSION['famCode'] ?? '');

        if ($postNoOverride !== null) {
            $post = Post::postByNo($postNoOverride);
            if (!empty($post)) {
                try {
                    $post['comparison'] = \App\model\PostComparison::getForPosts([(int)$postNoOverride])[(int)$postNoOverride] ?? null;
                } catch (\Throwable $cmpEx) {
                    error_log('[PostMessage::getNewPostPusher comparison] ' . $cmpEx->getMessage());
                }
                $audienceSvc = new \App\services\FamilyPostAudienceService();
                $targetFamCodes = $audienceSvc->getPostTargetCodes((int)$postNoOverride);
                if (empty($targetFamCodes)) {
                    $rawCode = !empty($post['postFamCode']) ? (string)$post['postFamCode'] : (is_string($famCode) ? $famCode : '');
                    $targetFamCodes = array_filter(array_map('trim', explode(',', $rawCode)));
                }
                $postAuthorId = (string)($post['id'] ?? $id);
                $postTargetScope = (string)($post['target_scope'] ?? 'all');
                foreach ($targetFamCodes as $targetFamCode) {
                    if ($targetFamCode === '') continue;
                    self::broadcastScopedPusherEvent($targetFamCode, $postAuthorId, 'new-post', [$post], 'posts', $postTargetScope);
                }
                if ($postTargetScope === 'all' && $postAuthorId !== '') {
                    try {
                        $connectedKin = AllMembersData::ConnectedKinEmailByUserId($postAuthorId, 'posts');
                        foreach ($connectedKin as $kinRow) {
                            $kinUserId = (string)($kinRow['id'] ?? '');
                            $kinSlug = Pusher::slug($kinUserId);
                            if ($kinSlug === '') {
                                continue;
                            }
                            $kinPost = self::maskPostFamilyCodeForRecipient($post, $kinUserId);
                            Pusher::trigger(["private-user-{$kinSlug}"], 'new-post', ['posts' => [$kinPost]]);
                        }
                    } catch (\Throwable $kinEx) {
                        error_log('[PostMessage::getNewPostPusher connectedKin] ' . $kinEx->getMessage());
                    }
                }
                return;
            }
        }

        $newPost = self::fetchNewMsg(
            fetchFunction: [AllMembersData::class, 'getUnpublishedPostByFamCode'],
            params: [$famCode, $id]
        );

        if (!empty($newPost)) {
            foreach ($newPost as $post) {
                Post::updatePostByStatusAsPublished($post['post_no']);
                self::broadcastScopedPusherEvent(
                    is_string($famCode) ? $famCode : '',
                    (string)($post['id'] ?? $id),
                    'new-post',
                    [$post],
                    'posts',
                    (string)($post['target_scope'] ?? 'all')
                );
            }
        }
    }

    /**
     * Broadcasts a post or comment payload over Pusher. When the author has no active
     * member restrictions for the scope, broadcasts cleanly on private-family-*.
     * When restrictions exist, suppresses the shared family broadcast and delivers only
     * to allowed members' private-user-* channels (never leaking to restricted viewers).
     *
     * @param array<int, array<string, mixed>> $payload
     */
    private static function broadcastScopedPusherEvent(
        string $familyCode,
        string $authorId,
        string $eventName,
        array $payload,
        string $scope = 'posts',
        ?string $targetScope = 'all'
    ): void {
        if ($familyCode === '' || empty($payload)) {
            return;
        }

        try {
            $pdo = \Src\Db::connect2();
            if ($authorId === '' || !\App\services\MemberRestrictionService::authorHasAnyRestriction($pdo, $authorId, $scope)) {
                Pusher::broadcastToFamily($familyCode, $eventName, $payload);
                return;
            }

            $pusher = Pusher::pusher();
            if ($pusher === null) {
                return;
            }

            $members = AllMembersData::AllMembersEmailByFamCode($familyCode);
            $allowedRecipients = \App\services\MemberRestrictionService::filterRecipientRows($pdo, $authorId, $members, $scope);
            $recipientIds = [];
            foreach ($allowedRecipients as $m) {
                $uid = trim((string)($m['id'] ?? ''));
                if ($uid !== '') {
                    $recipientIds[$uid] = true;
                }
            }
            $recipientIds[$authorId] = true;

            if ($scope === 'posts' && ($targetScope ?? 'all') === 'all') {
                $rmStmt = $pdo->prepare(
                    "SELECT CASE WHEN requester_id = ? THEN approver_id ELSE requester_id END AS peer_id
                     FROM requestMgt
                     WHERE (requester_id = ? OR approver_id = ?)
                       AND LOWER(status) IN ('approved', 'accepted')"
                );
                $rmStmt->execute([$authorId, $authorId, $authorId]);
                foreach ($rmStmt->fetchAll(\PDO::FETCH_COLUMN) as $peerId) {
                    $pStr = trim((string)$peerId);
                    if ($pStr !== '' && !\App\services\MemberRestrictionService::isRestricted($pdo, $authorId, $pStr, 'posts')) {
                        if (!isset($recipientIds[$pStr])) {
                            $recipientIds[$pStr] = false;
                        }
                    }
                }
            }

            foreach ($recipientIds as $uid => $isSameFamily) {
                $slug = Pusher::slug((string)$uid);
                if ($slug === '') {
                    continue;
                }
                $outboundPayload = $isSameFamily
                    ? $payload
                    : array_map(static fn(array $item): array => self::maskPostFamilyCodeForRecipient($item, (string)$uid), $payload);
                $pusher->trigger("private-user-{$slug}", $eventName, $outboundPayload);
            }
        } catch (\Throwable $th) {
            error_log("Scoped Pusher {$eventName} broadcast failed for family {$familyCode}: " . $th->getMessage());
        }
    }

    /**
     * Strip private family codes from a Pusher post payload when the recipient
     * is an external Connected Kin who does not belong to that family code.
     *
     * @param array<string, mixed> $post
     * @return array<string, mixed>
     */
    private static function maskPostFamilyCodeForRecipient(array $post, string $recipientId): array
    {
        $postCode = (string)($post['postFamCode'] ?? ($post['famCode'] ?? ''));
        if ($postCode !== '' && $recipientId !== '' && \App\controller\BaseController::viewerCanSeeFamilyCode($postCode, $recipientId)) {
            return $post;
        }
        $post['postFamCode'] = '';
        if (array_key_exists('famCode', $post)) {
            $post['famCode'] = '';
        }
        return $post;
    }

    /**
     * Fetches unpublished comments and broadcasts them via Pusher.
     * 
     * This function retrieves new comments that have not yet been published
     * and broadcasts them to the 'comments-channel' with the event name 
     * 'new-comment' using the Pusher library. Additionally, it sends a push notification
     * to all members with the same family code as the comment author.
     * 
     * @return void
     */
    public static function getNewCommentPusher()
    {
        $newComment = self::fetchNewMsg(fetchFunction: [Post::class, 'getUnpublishedComment']);

        if (!empty($newComment)) {
            foreach ($newComment as $comment) {
                Post::updateCommentByStatusAsPublished($comment['comment_no']);
            }

            // Red Team SEC-CVE-2026-CROSS-TENANT-COMMENT-LEAK Mitigation:
            // Partition comments strictly by their verified post family code.
            // Banish cross-comment fallback bleeding; drop orphan comments or posts lacking an authoritative family code.
            $commentsByFamily = [];
            foreach ($newComment as $comment) {
                $commentPostNo = (int)($comment['post_no'] ?? 0);
                if ($commentPostNo <= 0) {
                    continue;
                }
                $postData = Post::postByNo($commentPostNo);
                if (empty($postData)) {
                    continue; // Skip orphan comments attached to non-existent posts
                }
                $rawFamCode = checkInput($postData['postFamCode'] ?? '');
                $postFamCode = is_string($rawFamCode) ? trim($rawFamCode) : '';
                if ($postFamCode === '') {
                    continue; // Skip posts lacking a valid family partition
                }

                $commentsByFamily[$postFamCode][] = [
                    'comment'  => $comment,
                    'postData' => $postData,
                ];
            }

            foreach ($commentsByFamily as $familyCode => $familyItems) {
                foreach ($familyItems as $item) {
                    $comment = $item['comment'];
                    $rawCommentAuthorId = \checkInput($comment['id'] ?? ($_SESSION['id'] ?? ''));
                    $commentAuthorId = is_string($rawCommentAuthorId) ? $rawCommentAuthorId : '';
                    $commentPostNo = (int)($comment['post_no'] ?? 0);

                    self::broadcastScopedPusherEvent(
                        (string)$familyCode,
                        $commentAuthorId,
                        'new-comment',
                        [$comment],
                        'comments'
                    );

                    $results = AllMembersData::AllMembersEmailByFamCode(
                        $familyCode,
                        $commentAuthorId !== '' ? $commentAuthorId : null,
                        'comments'
                    );
                    $postAuthorId = (string)($item['postData']['id'] ?? '');
                    if ($postAuthorId !== '') {
                        $results = \App\services\MemberRestrictionService::filterRecipientRows(
                            \Src\Db::connect2(),
                            $postAuthorId,
                            $results,
                            'posts'
                        );
                    }
                    $url = self::buildCommentUrl($commentPostNo, $comment['comment_no'] ?? null);
                    $authorName = (string)($comment['fullName'] ?? 'A member');

                    self::notifyMembersByPushNotification(
                        results: $results,
                        postId: $commentAuthorId !== '' ? $commentAuthorId : (string)($comment['id'] ?? ''),
                        postOriginName: $authorName,
                        url: $url,
                        notificationMsg: "{$authorName} posted a new comment",
                        notificationType: 'Comment',
                        pushTitle: "💬 {$authorName}",
                        // Same tag per post so rapid comments collapse on the lock screen.
                        pushTag: 'comment-post-' . $commentPostNo,
                        inAppTitle: 'New comment'
                    );
                }
            }
        }
    }


    // delete comment
    public static function deleteComment(int|string $commentNo): void
    {
        try {
            \App\controller\BaseController::validateCsrf();

            $userId = (string)($_SESSION['id'] ?? '');
            $commentNo = self::asIdentifier(Utility::checkInput((string)$commentNo));

            // select the id of the comment author
            $comment = Post::commentByNo($commentNo);
            if (empty($comment)) {
                throw new NotFoundException('Comment not found.');
            }
            $commentAuthorId = (string)($comment['id'] ?? '');
            $commentPostNo = self::asIdentifier((string)($comment['post_no'] ?? ''));

            // select the post (author + family scope for the Pusher channel)
            $post = Post::postByNo($commentPostNo);
            $postAuthorId = (string)($post['id'] ?? '');

            $isParentOfCommenter = false;
            if ($commentAuthorId !== '' && $userId !== $commentAuthorId && $userId !== $postAuthorId) {
                try {
                    \App\services\ChildAccountService::assertParentSupervisionAllowed($userId, $commentAuthorId);
                    $isParentOfCommenter = true;
                } catch (\Throwable) {
                    $isParentOfCommenter = false;
                }
            }

            // delete if the author of the comment or the account holder / author of the post or verified parent of minor commenter
            if ($userId === $commentAuthorId || $userId === $postAuthorId || $isParentOfCommenter) {

                (new Update('comment'))->updateTable(
                    column: 'date_deleted',
                    columnAnswer: date('Y-m-d H:i:s'),
                    identifier: 'comment_no',
                    identifierAnswer: $commentNo
                );

                // Also cascade soft-delete any replies hanging under this parent comment
                try {
                    $updReplies = \Src\Db::connect2()->prepare(
                        "UPDATE comment SET date_deleted = NOW() WHERE parent_comment_no = ? AND date_deleted IS NULL"
                    );
                    $updReplies->execute([$commentNo]);
                } catch (\Throwable $e) {
                    error_log('[PostMessage::deleteComment replies] ' . $e->getMessage());
                }

                // trigger pusher to update all the UI elements for the deleted comment across all targeted family channels
                self::broadcastToPostFamilies($commentPostNo, (string) ($post['postFamCode'] ?? ''), 'delete-comment', [
                    'commentNo' => $commentNo,
                    'postNo' => $commentPostNo,
                ]);

                msgSuccess(200, "comment deleted successfully");
            } else {
                throw new ForbiddenException('You can only delete your own comments or comments on your posts.');
            }
        } catch (\Throwable $th) {
            \showError($th);
        }
    }

    /**
     * Edits the text of a comment. Same ownership rule as deleteComment:
     * the comment's author, or the author of the post it's on.
     */
    public static function updateComment(int|string $commentNo): void
    {
        try {
            $rawInput = file_get_contents('php://input');
            $input = json_decode($rawInput !== false ? $rawInput : '', true);
            $input = is_array($input) ? $input : [];
            \App\controller\BaseController::validateCsrf($input);

            $userId = (string)($_SESSION['id'] ?? '');
            $commentNo = self::asIdentifier(Utility::checkInput((string)$commentNo));

            $comment = Post::commentByNo($commentNo);
            if (empty($comment)) {
                throw new NotFoundException('Comment not found.');
            }
            $commentAuthorId = (string)($comment['id'] ?? '');
            $commentPostNo = self::asIdentifier((string)($comment['post_no'] ?? ''));
            $post = Post::postByNo($commentPostNo);
            $postAuthorId = (string)($post['id'] ?? '');

            if ($userId !== $commentAuthorId && $userId !== $postAuthorId) {
                throw new ForbiddenException('You can only edit your own comments.');
            }

            $cleanComment = \App\services\LinkPreviewService::sanitizePostMessage((string)($input['comment'] ?? ''));

            // Sovereign Content Safety & Abuse Guardrail Gate (ATG Pod 1 & Marcus SecOps)
            \App\services\ContentSafetyService::assertClean($cleanComment, 'comment', 'feed_comment_edit');

            (new Update('comment'))->updateTable(
                column: 'comment',
                columnAnswer: $cleanComment,
                identifier: 'comment_no',
                identifierAnswer: $commentNo
            );

            Pusher::broadcastToFamily((string) ($post['postFamCode'] ?? ''), 'update-comment', [
                'commentNo' => $commentNo,
                'postNo' => $commentPostNo,
                'comment' => $cleanComment,
            ]);

            msgSuccess(200, "comment updated successfully");
        } catch (\Throwable $th) {
            \showError($th);
        }
    }

    /**
     * Soft-deletes a post. Author-only.
     */
    public static function deletePost(int|string $postNo): void
    {
        try {
            \App\controller\BaseController::validateCsrf();

            $userId = (string)($_SESSION['id'] ?? '');
            $postNo = self::asIdentifier(Utility::checkInput((string)$postNo));
            $post = Post::postByNo($postNo);
            if (empty($post)) {
                throw new NotFoundException('Post not found.');
            }
            $postAuthorId = (string)($post['id'] ?? '');

            if ($userId !== $postAuthorId) {
                $isParentOfAuthor = false;
                if ($postAuthorId !== '') {
                    try {
                        \App\services\ChildAccountService::assertParentSupervisionAllowed($userId, $postAuthorId);
                        $isParentOfAuthor = true;
                    } catch (\Throwable) {
                        $isParentOfAuthor = false;
                    }
                }
                if (!$isParentOfAuthor) {
                    throw new ForbiddenException('You can only delete your own posts or moderate your minor children\'s posts.');
                }
            }

            (new Update('post'))->updateTable(
                column: 'date_deleted',
                columnAnswer: date('Y-m-d H:i:s'),
                identifier: 'post_no',
                identifierAnswer: $postNo
            );

            // Cascade soft-delete comments for this post
            try {
                $delComments = \Src\Db::connect2()->prepare(
                    "UPDATE comment SET date_deleted = NOW() WHERE post_no = ? AND date_deleted IS NULL"
                );
                $delComments->execute([$postNo]);
            } catch (\Throwable $e) {
                error_log('[PostMessage::deletePost comments] ' . $e->getMessage());
            }

            // Clean up family hashtag links for deleted post
            try {
                \App\services\HashtagService::deleteLinksForTarget('post', (string)$postNo);
            } catch (\Throwable $th) {
                error_log('[PostMessage::deletePost hashtags] ' . $th->getMessage());
            }

            self::broadcastToPostFamilies($postNo, (string) ($post['postFamCode'] ?? ''), 'delete-post', ['postNo' => $postNo]);

            msgSuccess(200, "post deleted successfully");
        } catch (\Throwable $th) {
            \showError($th);
        }
    }

    /**
     * Broadcasts a post/comment Pusher event to the post's primary family code
     * and any additional family codes in `post_family_targets`.
     *
     * @param array<string, mixed> $payload
     */
    private static function broadcastToPostFamilies(string|int $postNo, string $primaryFamCode, string $event, array $payload): void
    {
        $codes = [];
        $cleanPrimary = strtoupper(trim(ltrim($primaryFamCode, '#')));
        if ($cleanPrimary !== '') {
            $codes[$cleanPrimary] = true;
        }
        try {
            $stmt = \Src\Db::connect2()->prepare('SELECT family_code FROM post_family_targets WHERE post_no = ?');
            $stmt->execute([(string) $postNo]);
            while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                $c = strtoupper(trim(ltrim((string) ($row['family_code'] ?? ''), '#')));
                if ($c !== '') {
                    $codes[$c] = true;
                }
            }
        } catch (\Throwable $e) {
            error_log('[PostMessage::broadcastToPostFamilies] ' . $e->getMessage());
        }

        foreach (array_keys($codes) as $famCode) {
            Pusher::broadcastToFamily($famCode, $event, $payload);
        }
    }

    /**
     * Checks whether a raw post database row permits sharing by non-authors.
     * Defaults to true unless the author explicitly disabled sharing in media_meta.
     *
     * @param array<string, mixed> $postRow
     */
    public static function isPostShareable(array $postRow): bool
    {
        if (array_key_exists('allow_sharing', $postRow)) {
            $val = $postRow['allow_sharing'];
            return !($val === false || $val === 0 || $val === '0' || $val === 'false' || $val === 'off');
        }
        $meta = \App\classes\VideoParser::normaliseMediaMeta($postRow['media_meta'] ?? null);
        if (is_array($meta) && array_key_exists('allow_sharing', $meta)) {
            return (bool)$meta['allow_sharing'];
        }
        return true;
    }

    /**
     * Resolves a user's full display name for notifications.
     */
    public static function resolveUserDisplayName(\PDO $db, string $userId): string
    {
        $sessName = trim(($_SESSION['fName'] ?? '') . ' ' . ($_SESSION['lName'] ?? ''));
        if ($sessName !== '' && (string)($_SESSION['id'] ?? '') === $userId) {
            return $sessName;
        }
        try {
            $stmt = $db->prepare("SELECT CONCAT(TRIM(COALESCE(firstName, '')), ' ', TRIM(COALESCE(lastName, ''))) FROM personal WHERE id = ? LIMIT 1");
            $stmt->execute([$userId]);
            $name = trim((string)$stmt->fetchColumn());
            if ($name !== '') {
                return $name;
            }
        } catch (\Throwable) {
            // Fallback below
        }
        return 'A family member';
    }

    /**
     * Sends an in-app notification, realtime Pusher toast, and Web Push notification
     * to the original post author when another family member shares or reposts their post.
     * Deduplicated over a 60-second window per (sharer, post) to prevent rapid click spam.
     */
    public static function notifyAuthorOfPostShare(
        \PDO $db,
        int $postNo,
        string $authorId,
        string $sharerId,
        string $sharerName,
        string $channel = 'link'
    ): bool {
        $authorId = trim($authorId);
        $sharerId = trim($sharerId);
        if (
            $postNo <= 0
            || $authorId === ''
            || $sharerId === ''
            || $authorId === $sharerId
            || in_array($authorId, ['FAMILY_PLATFORM_OFFICIAL', 'FAM_PLATFORM_OFFICIAL', 'FAMILY_HISTORIAN'], true)
        ) {
            return false;
        }

        $actionUrl = self::buildPostUrl($postNo);
        $channelLabel = match (strtolower(trim($channel))) {
            'repost', 'feed' => 'reposted your post to the family feed',
            'whatsapp' => 'shared your post on WhatsApp',
            'facebook' => 'shared your post on Facebook',
            'x', 'twitter' => 'shared your post on X',
            'telegram' => 'shared your post on Telegram',
            'linkedin' => 'shared your post on LinkedIn',
            'sms', 'messages' => 'shared your post via Messages',
            'email' => 'shared your post via Email',
            'copy' => 'copied a share link to your post',
            default => 'shared your post',
        };
        $notificationMsg = "{$sharerName} {$channelLabel}";
        $inAppTitle = "Your post was shared";
        $pushTitle = "🔗 {$sharerName}";
        $pushTag = "post-share-{$postNo}-{$sharerId}";

        try {
            $dupeStmt = $db->prepare(
                "SELECT 1 FROM notification
                 WHERE sender_id = ?
                   AND receiver_id = ?
                   AND notification_type = 'PostShare'
                   AND action_url = ?
                   AND notification_date > (NOW() - INTERVAL 60 SECOND)
                 LIMIT 1"
            );
            $dupeStmt->execute([$sharerId, $authorId, $actionUrl]);
            if ($dupeStmt->fetchColumn()) {
                return false;
            }

            $insStmt = $db->prepare(
                "INSERT INTO notification
                 (sender_id, receiver_id, sender_name, notification_name, notification_type, notification_content, action_url, notification_status, notification_date)
                 VALUES (?, ?, ?, ?, 'PostShare', ?, ?, 'new', NOW())"
            );
            $insStmt->execute([
                $sharerId,
                $authorId,
                $sharerName,
                $inAppTitle,
                $notificationMsg,
                $actionUrl ?: '/profilePage',
            ]);
        } catch (\Throwable $e) {
            error_log('[PostMessage::notifyAuthorOfPostShare] DB write failed: ' . $e->getMessage());
        }

        try {
            $pusher = Pusher::pusher();
            if ($pusher !== null) {
                $cleanTargetUid = preg_replace('/[^A-Za-z0-9_-]/', '', $authorId);
                if ($cleanTargetUid !== '') {
                    $pusher->trigger("private-user-{$cleanTargetUid}", 'new-notification', [
                        'title' => $pushTitle,
                        'body' => PushNotificationClass::deduplicateTitlePrefix($pushTitle, $notificationMsg),
                        'action_url' => $actionUrl ?: '/profilePage',
                        'type' => 'PostShare',
                        'sender_name' => $sharerName,
                    ]);
                }
            }
        } catch (\Throwable $e) {
            error_log('[PostMessage::notifyAuthorOfPostShare] Pusher failed: ' . $e->getMessage());
        }

        try {
            PushNotificationClass::sendPushNotification(
                userId: [$authorId],
                message: $notificationMsg,
                url: $actionUrl,
                title: $pushTitle,
                tag: $pushTag
            );
        } catch (\Throwable $e) {
            error_log('[PostMessage::notifyAuthorOfPostShare] WebPush failed: ' . $e->getMessage());
        }

        return true;
    }

    /**
     * Edits a post's text, 3D stage style, or author sharing permission.
     * Author-only.
     */
    public static function updatePost(int|string $postNo): void
    {
        try {
            // PHP only populates $_POST for the literal POST verb — PUT bodies
            // have to be read manually, so the frontend sends JSON for edits.
            $rawInput = file_get_contents('php://input');
            $input = json_decode($rawInput !== false ? $rawInput : '', true);
            $input = is_array($input) ? $input : [];
            \App\controller\BaseController::validateCsrf($input);

            $userId = (string)($_SESSION['id'] ?? '');
            $postNo = self::asIdentifier(Utility::checkInput($postNo));
            $post = Post::postByNo($postNo);
            $postAuthorId = (string)($post['id'] ?? '');

            if ($userId === '' || $userId !== $postAuthorId) {
                throw new ForbiddenException('You can only edit your own posts.');
            }

            $existingMeta = \App\classes\VideoParser::normaliseMediaMeta($post['media_meta'] ?? null) ?? [];
            $allowSharing = array_key_exists('allow_sharing', $existingMeta) ? (bool)$existingMeta['allow_sharing'] : true;
            if (array_key_exists('allow_sharing', $input)) {
                $rawAllow = $input['allow_sharing'];
                $allowSharing = !($rawAllow === false || $rawAllow === 0 || $rawAllow === '0' || $rawAllow === 'false' || $rawAllow === 'off');
                $existingMeta['allow_sharing'] = $allowSharing;
                $metaJson = json_encode($existingMeta, JSON_UNESCAPED_SLASHES) ?: null;
                $mStmt = \Src\Db::connect2()->prepare('UPDATE post SET media_meta = ? WHERE post_no = ?');
                $mStmt->execute([$metaJson, (int)$postNo]);
            }

            $existingRawMessage = (string)($post['postMessage'] ?? '');
            $preservedLocalVideos = preg_match_all('~/resources/videos/posts/[^\s"\'<>]+~i', $existingRawMessage, $existingVideoMatches) > 0
                ? array_values(array_unique($existingVideoMatches[0]))
                : [];

            $incomingMessage = array_key_exists('postMessage', $input)
                ? (string)$input['postMessage']
                : \App\dto\PostDto::stripStyleToken($existingRawMessage);
            $cleanMessageStr = \App\services\LinkPreviewService::sanitizePostMessage($incomingMessage);

            // Sovereign Content Safety & Abuse Guardrail Gate (ATG Pod 1 & Marcus SecOps)
            \App\services\ContentSafetyService::assertClean($cleanMessageStr, 'post', 'feed_post_edit');

            // Preserve or update 3D Futuristic Text Stage style slug (RFC-0014)
            $resolvedStyle = array_key_exists('post_style', $input)
                ? \App\dto\PostDto::cleanPostStyle($input['post_style'])
                : (\App\dto\PostDto::extractStyleFromMessage($cleanMessageStr) ?? \App\dto\PostDto::extractStyleFromMessage($existingRawMessage));

            $cleanMessageStr = \App\dto\PostDto::stripStyleToken($cleanMessageStr);
            foreach ($preservedLocalVideos as $localVidUrl) {
                if (!str_contains($cleanMessageStr, $localVidUrl)) {
                    $cleanMessageStr = $cleanMessageStr !== ''
                        ? ($cleanMessageStr . "\n\n" . $localVidUrl)
                        : $localVidUrl;
                }
            }
            if ($resolvedStyle !== null) {
                $cleanMessageStr = \App\dto\PostDto::embedStyleToken($cleanMessageStr, $resolvedStyle);
            }

            $cleanDisplayText = \App\model\Post::cleanDisplayCaption($cleanMessageStr);

            if (array_key_exists('postMessage', $input) || array_key_exists('post_style', $input)) {
                (new Update('post'))->updateTable(
                    column: 'postMessage',
                    columnAnswer: $cleanMessageStr,
                    identifier: 'post_no',
                    identifierAnswer: $postNo
                );

                // Re-synchronise family hashtags
                try {
                    $famCode = (string)($post['postFamCode'] ?? ($_SESSION['famCode'] ?? ''));
                    \App\services\HashtagService::syncHashtags(
                        $famCode,
                        'post',
                        (string)$postNo,
                        (string)$userId,
                        $cleanDisplayText
                    );
                } catch (\Throwable $th) {
                    error_log('[PostMessage::updatePost hashtags] ' . $th->getMessage());
                }
            }

            // Warm up and resolve link preview
            $linkPreview = \App\services\LinkPreviewService::getPreviewForPostText($cleanDisplayText);

            Pusher::broadcastToFamily((string) ($post['postFamCode'] ?? ''), 'update-post', [
                'postNo' => $postNo,
                'postMessage' => $cleanMessageStr,
                'displayMessage' => $cleanDisplayText,
                'post_style' => $resolvedStyle,
                'link_preview' => $linkPreview,
                'allow_sharing' => $allowSharing,
            ]);

            msgSuccess(200, [
                'status' => 'post updated successfully',
                'post_no' => $postNo,
                'postMessage' => $cleanMessageStr,
                'displayMessage' => $cleanDisplayText,
                'post_style' => $resolvedStyle,
                'allow_sharing' => $allowSharing,
            ]);
        } catch (\Throwable $th) {
            \showError($th);
        }
    }

    /**
     * Reposts a post to the live family feed.
     * Permitted for the author OR any authorised family viewer when the author allows sharing.
     * Sends a Web Push + in-app notification to the original author when shared by a relative.
     */
    public static function repostPost(int|string $postNo): void
    {
        try {
            \App\controller\BaseController::validateCsrf();

            $userId = (string)($_SESSION['id'] ?? '');
            if ($userId === '') {
                throw new ForbiddenException('Please sign in to share or repost.');
            }

            $postNo = (int)$postNo;
            $db = \Src\Db::connect2();

            $stmt = $db->prepare(
                "SELECT * FROM post WHERE post_no = ? AND date_deleted IS NULL AND post_status = 'published' LIMIT 1"
            );
            $stmt->execute([$postNo]);
            $orig = $stmt->fetch(\PDO::FETCH_ASSOC);

            if (!$orig) {
                throw new ValidationException('That post could not be found.');
            }

            $origAuthorId = (string)($orig['id'] ?? '');
            $isAuthor = ($origAuthorId === $userId);

            if (!$isAuthor) {
                $audienceSvc = new \App\services\FamilyPostAudienceService($db);
                if (!$audienceSvc->canUserAccessPost($postNo, $userId)) {
                    throw new ForbiddenException('You do not have permission to access or share this post.');
                }
                if (!self::isPostShareable($orig)) {
                    throw new ForbiddenException('The author has turned off sharing for this post.');
                }
            }

            // Always point at the root post so chains of reposts do not nest.
            $rootNo = !empty($orig['repost_of_post_no']) ? (int)$orig['repost_of_post_no'] : $postNo;

            $dupe = $db->prepare(
                "SELECT 1 FROM post WHERE id = ? AND repost_of_post_no = ? AND date_created > (NOW() - INTERVAL 60 SECOND) LIMIT 1"
            );
            $dupe->execute([$userId, $rootNo]);
            if ($dupe->fetchColumn()) {
                throw new ValidationException('You have just shared this post to the feed. Please wait a minute before reposting again.');
            }

            $input = $_POST;
            if (empty($input)) {
                $decoded = json_decode((string)file_get_contents('php://input'), true);
                $input = is_array($decoded) ? $decoded : [];
            }
            $reflection = \App\services\LinkPreviewService::sanitizePostMessage((string)($input['reflection_message'] ?? ''));

            $sharerName = self::resolveUserDisplayName($db, $userId);
            $sharerAvatar = Post::getProfilePicsById($userId) ?: ($orig['profileImg'] ?? 'avatarM.png');
            $famCode = (string)($orig['postFamCode'] ?? ($_SESSION['famCode'] ?? ''));
            $origMessage = (string)($orig['postMessage'] ?? '');
            $origAuthorName = trim((string)($orig['fullName'] ?? 'Family Member'));

            if ($isAuthor) {
                $message = $reflection !== '' ? $reflection : $origMessage;
            } else {
                $cleanOrig = \App\dto\PostDto::stripStyleToken($origMessage);
                $prefix = $reflection !== ''
                    ? "{$reflection}\n\n🔄 Shared from {$origAuthorName}:"
                    : "🔄 Shared from {$origAuthorName}:";
                $message = $cleanOrig !== '' ? "{$prefix}\n{$cleanOrig}" : $prefix;
            }

            $ins = $db->prepare(
                "INSERT INTO post (id, fullName, postMessage, postFamCode, profileImg,
                    post_img0, post_img1, post_img2, post_img3, post_img4, post_img5,
                    post_time, post_status, repost_of_post_no, date_created)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'published', ?, CURRENT_TIMESTAMP)"
            );
            $ins->execute([
                $userId,
                $isAuthor ? $origAuthorName : $sharerName,
                $message,
                $famCode,
                $isAuthor ? ($orig['profileImg'] ?? null) : $sharerAvatar,
                $orig['post_img0'] ?? null,
                $orig['post_img1'] ?? null,
                $orig['post_img2'] ?? null,
                $orig['post_img3'] ?? null,
                $orig['post_img4'] ?? null,
                $orig['post_img5'] ?? null,
                date('g:i a'),
                $rootNo,
            ]);
            $newPostNo = (int)$db->lastInsertId();

            // If the original (or root) post is a Then & Now comparison, clone its post_comparisons row
            // so the reposted card in the feed remains a full interactive Then & Now slider & Time-Warp card.
            $clonedComparison = null;
            try {
                \App\model\PostComparison::ensureColumns();
                $cmpStmt = $db->prepare(
                    'SELECT before_img, after_img, before_label, after_label, parent_post_no, comparison_mode, mystery_year
                       FROM post_comparisons
                      WHERE post_no IN (?, ?)
                      ORDER BY (post_no = ?) DESC
                      LIMIT 1'
                );
                $cmpStmt->execute([$postNo, $rootNo, $postNo]);
                $origCmp = $cmpStmt->fetch(\PDO::FETCH_ASSOC);
                if (is_array($origCmp) && !empty($origCmp['before_img']) && !empty($origCmp['after_img'])) {
                    $parentCmpNo = !empty($origCmp['parent_post_no']) ? (int)$origCmp['parent_post_no'] : $rootNo;
                    $insCmp = $db->prepare(
                        'INSERT INTO post_comparisons (post_no, before_img, after_img, before_label, after_label, parent_post_no, comparison_mode, mystery_year)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $insCmp->execute([
                        $newPostNo,
                        (string)$origCmp['before_img'],
                        (string)$origCmp['after_img'],
                        $origCmp['before_label'] !== null ? (string)$origCmp['before_label'] : null,
                        $origCmp['after_label'] !== null ? (string)$origCmp['after_label'] : null,
                        $parentCmpNo,
                        \App\model\PostComparison::cleanMode($origCmp['comparison_mode'] ?? 'classic'),
                        !empty($origCmp['mystery_year']) ? 1 : 0,
                    ]);
                    $hydratedMap = \App\model\PostComparison::getForPosts([$newPostNo]);
                    $clonedComparison = $hydratedMap[$newPostNo] ?? null;
                }
            } catch (\Throwable $cmpErr) {
                error_log('[PostMessage::repostPost comparison clone] ' . $cmpErr->getMessage());
            }

            $notifiedAuthor = false;
            if (!$isAuthor && $origAuthorId !== '') {
                $notifiedAuthor = self::notifyAuthorOfPostShare(
                    $db,
                    $rootNo,
                    $origAuthorId,
                    $userId,
                    $sharerName,
                    'repost'
                );
            }

            try {
                Pusher::broadcastToFamily($famCode, 'new-post', [[
                    'post_no' => $newPostNo,
                    'id' => $userId,
                    'fullName' => $isAuthor ? $origAuthorName : $sharerName,
                    'postMessage' => $message,
                    'postFamCode' => $famCode,
                    'post_img0' => $orig['post_img0'] ?? null,
                    'post_img1' => $orig['post_img1'] ?? null,
                    'comparison' => $clonedComparison,
                    'repost_of_post_no' => $rootNo,
                    'allow_sharing' => true,
                    'date_created' => date('Y-m-d H:i:s'),
                ]]);
            } catch (\Throwable $th) {
                error_log('[PostMessage::repostPost pusher] ' . $th->getMessage());
            }

            header('Content-Type: application/json');
            echo json_encode([
                'status' => 'success',
                'message' => $clonedComparison !== null ? 'Then & Now comparison shared to family feed' : 'Post shared to family feed',
                'new_post_no' => $newPostNo,
                'comparison' => $clonedComparison,
                'author_notified' => $notifiedAuthor,
            ]);
        } catch (\Throwable $th) {
            \showError($th);
        }
    }

    /**
     * Updates a comment's status as published.
     * 
     * @param int $commentNo The comment number of the comment to update.
     * 
     * @return mixed The result of the database query.
     * 
     * @throws \Throwable If an error occurs during the database query.
     */
    public static function updateCommentByStatusAsPublished($commentNo)
    {
        $commentNo = cleanSession((string)$commentNo);

        return Post::updateCommentByStatusAsPublished($commentNo);
    }

    /**
     * Sends an email to all members with the same family code as the post.
     * The email is a notification that a new post has been published.
     * 
     * @param string|int|null $postNoOverride The post number (optional, for backend calls)
     * @return void
     * @throws \Throwable
     */
    public static function getNewPostAndEmail($postNoOverride = null)
    {
        try {

            $rawPostNo = $postNoOverride ?? $_GET['newPostNo'] ?? $_GET['newCommentNo'] ?? '';
            $postNo = cleanSession((string) $rawPostNo);
            
            if (empty($postNo)) {
                if ($postNoOverride === null) {
                    msgSuccess(200, "Skipped");
                }
                return;
            }

            $data = Post::postByNo($postNo);
            
            if ($data) {
                $postOriginName = is_string($data['fullName'] ?? null) ? $data['fullName'] : '';
                $rawId = checkInput($data['id']);
                $id = is_string($rawId) ? $rawId : '';
                $rawFamCode = checkInput($data['postFamCode']);
                $famCode = is_string($rawFamCode) ? $rawFamCode : '';

                $audienceSvc = new \App\services\FamilyPostAudienceService();
                $targetFamCodes = $audienceSvc->getPostTargetCodes((int)$postNo);
                if (empty($targetFamCodes) && $famCode !== '') {
                    $targetFamCodes = array_filter(array_map('trim', explode(',', $famCode)));
                }
                if (empty($targetFamCodes) && $famCode !== '') {
                    $targetFamCodes = [$famCode];
                }

                $allResults = [];
                $seenEmails = [];
                foreach ($targetFamCodes as $tFamCode) {
                    if ($tFamCode === '') continue;
                    $famMembers = AllMembersData::AllMembersEmailByFamCode($tFamCode, $id, 'posts');
                    foreach ($famMembers as $m) {
                        $eKey = strtolower(trim((string)($m['email'] ?? '')));
                        if ($eKey !== '' && !isset($seenEmails[$eKey])) {
                            $seenEmails[$eKey] = true;
                            $allResults[] = $m;
                        }
                    }
                }
                if ((string)($data['target_scope'] ?? 'all') === 'all' && $id !== '') {
                    $connectedKinRows = AllMembersData::ConnectedKinEmailByUserId($id, 'posts');
                    foreach ($connectedKinRows as $m) {
                        $eKey = strtolower(trim((string)($m['email'] ?? '')));
                        if ($eKey !== '' && !isset($seenEmails[$eKey])) {
                            $seenEmails[$eKey] = true;
                            $allResults[] = $m;
                        }
                    }
                }
                $results = $allResults;
                $url = self::buildPostUrl($postNo);
                $rawPostMessage = is_string($data['postMessage'] ?? null) ? (string) $data['postMessage'] : '';

                // Extract video details (thumbnail, type, videoId) if present
                $videoData = VideoParser::extractVideoFromText($rawPostMessage);
                $cleanPostContent = VideoParser::cleanPostMessage($rawPostMessage, $videoData);

                // Extract post image attachment if present
                $postImage = null;
                if (!empty($data['post_img']) && is_string($data['post_img'])) {
                    $appUrl = rtrim((string) (getenv('APP_URL') ?: (getenv('MIX_APP_URL') ?: '')), '/');
                    $postImage = $appUrl . '/resources/images/post/' . ltrim($data['post_img'], '/');
                }

                // Instant per-post emails are intentionally disabled to avoid bombarding members;
                // feed highlights are delivered via the weekly curation/digest instead.

                // Human-readable push-notification text built from the post
                // author's own display name. Not SQL - it only flows into
                // PushNotificationClass::sendPushNotification (a WebPush JSON
                // payload). Semgrep's tainted-sql-string rule mis-attributes it.
                $pollItems = PollData::getPollsForPosts([(int)$postNo], '');
                $isPoll = !empty($pollItems[(int)$postNo]);
                if ($isPoll) {
                    $pushVerb = 'posted a new poll';
                } elseif (!empty($videoData)) {
                    $pushVerb = 'shared a video';
                } else {
                    $pushVerb = 'posted a new update';
                }
                $pushMsg = $postOriginName . ' ' . $pushVerb; // nosemgrep: php.lang.security.injection.tainted-sql-string.tainted-sql-string

                self::notifyMembersByPushNotification(
                    results: $results,
                    postId: $id,
                    postOriginName: $postOriginName,
                    url: $url,
                    notificationMsg: $pushMsg
                );
            }
            if ($postNoOverride === null) {
                msgSuccess(200, "Success");
            }
        } catch (\Throwable $th) {
            // When called as a background step from ProfilePage->post() (i.e. with
            // $postNoOverride set), the post itself already saved successfully — a
            // notification failure here (e.g. email/SMTP) must never turn that into
            // a failed response for the user, so just log it instead of calling
            // showError(), which would emit its own HTTP status/body.
            if ($postNoOverride === null) {
                showError($th);
            } else {
                error_log((string) $th);
            }
        }
    }

    /**
     * Strip raw external URLs from a post body before rendering it as an email excerpt
     * so tracking links (e.g. Facebook/Instagram share URLs) are never quoted verbatim.
     */
    public static function formatEmailPostExcerpt(string $text): string
    {
        $stripped = preg_replace('/(?:https?:\/\/|www\.)[^\s<>"\']+/i', '', $text);
        $normalised = preg_replace('/\s+/', ' ', trim((string)$stripped));
        $cleaned = trim((string)$normalised);
        if ($cleaned === '') {
            return '';
        }
        return rtrim($cleaned, " \t\n\r\0\x0B:-–—");
    }

    // Helper function to construct post URL
    private static function buildPostUrl(int|string $postNo): string
    {
        $cleanNo = (int) $postNo;
        $appUrl = rtrim((string) (getenv('APP_URL') ?: (getenv('MIX_APP_URL') ?: '')), '/');
        $path = $appUrl !== '' ? $appUrl : '';
        return "{$path}/profilePage?post_no={$cleanNo}#post{$cleanNo}";
    }

    // Helper function to construct comment URL
    private static function buildCommentUrl(int|string $postNo, int|string|null $commentNo = null): string
    {
        $cleanPostNo = (int) $postNo;
        $appUrl = rtrim((string) (getenv('APP_URL') ?: (getenv('MIX_APP_URL') ?: '')), '/');
        $path = $appUrl !== '' ? $appUrl : '';
        if ($commentNo) {
            $cleanCommentNo = (int) $commentNo;
            return "{$path}/profilePage?post_no={$cleanPostNo}&comment_no={$cleanCommentNo}#comment{$cleanCommentNo}";
        }
        return "{$path}/profilePage?post_no={$cleanPostNo}#post{$cleanPostNo}";
    }

    /**
     * Filter post email recipients to only members who explicitly opted in
     * (contact.post_email_notifications = 'on'), have email_notifications != 'off',
     * and have not globally unsubscribed.
     *
     * @param array<int, array<string, mixed>> $results
     * @param \PDO|null $db
     * @return array<int, array<string, mixed>>
     */
    public static function filterOptedInPostEmailRecipients(array $results, ?\PDO $db = null): array
    {
        if (empty($results)) {
            return [];
        }

        $userIds = [];
        foreach ($results as $row) {
            $uid = trim((string)($row['id'] ?? ''));
            if ($uid !== '') {
                $userIds[$uid] = $uid;
            }
        }
        if (empty($userIds)) {
            return [];
        }

        try {
            $conn = $db ?? \Src\Db::connect2();
            $idList = array_values($userIds);
            $placeholders = implode(', ', array_fill(0, count($idList), '?'));
            $sql = sprintf(
                "SELECT a.id,
                        COALESCE(c.email_notifications, 'on') AS email_notifications,
                        COALESCE(c.post_email_notifications, 'off') AS post_email_notifications,
                        COALESCE(a.email_unsubscribed, 0) AS email_unsubscribed
                 FROM account a
                 LEFT JOIN contact c ON a.id = c.id
                 WHERE a.id IN (%s)",
                $placeholders
            );
            $stmt = $conn->prepare($sql);
            $stmt->execute($idList);
            $prefsById = [];
            while ($pref = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                $prefsById[(string)$pref['id']] = $pref;
            }

            $filtered = [];
            foreach ($results as $row) {
                $uid = trim((string)($row['id'] ?? ''));
                if ($uid === '' || !isset($prefsById[$uid])) {
                    continue;
                }
                $pref = $prefsById[$uid];
                $globalEmail = strtolower(trim((string)($pref['email_notifications'] ?? 'on')));
                $postEmail = strtolower(trim((string)($pref['post_email_notifications'] ?? 'off')));
                $unsubscribed = (int)($pref['email_unsubscribed'] ?? 0);

                if ($postEmail === 'on' && $globalEmail !== 'off' && $unsubscribed === 0) {
                    $filtered[] = $row;
                }
            }
            return $filtered;
        } catch (\Throwable $e) {
            error_log('[PostMessage::filterOptedInPostEmailRecipients] ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Send push notifications to all members with the same family code as the post author.
     * 
     * @param array $results The array of member data from the database query.
     * @param string $postId The post ID.
     * @param string $postOriginName The name of the post author.
     * @param string $url The URL of the post.
     * 
     * @return void
     */
    private static function notifyMembersByPushNotification(
        array $results,
        string $postId,
        string $postOriginName,
        string $url,
        string $notificationMsg,
        string $notificationType = 'Post',
        ?string $pushTitle = null,
        ?string $pushTag = null,
        ?string $inAppTitle = null
    ): void {
        $restrictionScope = strtolower($notificationType) === 'comment' ? 'comments' : 'posts';
        $results = \App\services\MemberRestrictionService::filterRecipientRows(\Src\Db::connect2(), $postId, $results, $restrictionScope);
        $pushTitle = $pushTitle ?? ('✨ ' . ($postOriginName !== '' ? $postOriginName : 'New Update'));
        $pushTag = $pushTag ?? ('post-' . $postId);
        $inAppTitle = $inAppTitle ?? "New update from {$postOriginName}";
        $getPostProfilePics = self::getProfilePicsForPostAndComment($postId);
        $pushTargetUserIds = [];

        foreach ($results as $memberData) {
            $targetUserId = (string)($memberData['id'] ?? '');
            if ($targetUserId === '' || $targetUserId === $postId) {
                continue;
            }
            $pushTargetUserIds[] = $targetUserId;
            $memberData['postOriginName'] = $postOriginName;
            $memberData['url'] = $url;
            $memberData['img'] = $getPostProfilePics;

            // 1. Insert into in-app notification table so navbar bell & dropdown reflect the new post
            try {
                $db = \Src\Db::connect2();
                $stmt = $db->prepare("
                    INSERT INTO notification 
                    (sender_id, receiver_id, sender_name, notification_name, notification_type, notification_content, action_url, notification_status, notification_date)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'new', NOW())
                ");
                $stmt->execute([
                    $postId,
                    $targetUserId,
                    $postOriginName,
                    $inAppTitle,
                    $notificationType,
                    $notificationMsg,
                    $url ?: '/profilePage'
                ]);
            } catch (\Throwable $e) {
                error_log('[PostMessage] In-app notification write failed: ' . $e->getMessage());
            }

            // 2. Broadcast real-time Pusher event to private-user channel
            try {
                $pusher = \App\classes\Pusher::pusher();
                if ($pusher !== null) {
                    $cleanTargetUid = preg_replace('/[^A-Za-z0-9_-]/', '', $targetUserId);
                    $pusher->trigger("private-user-{$cleanTargetUid}", 'new-notification', [
                        'title' => $pushTitle,
                        'body' => PushNotificationClass::deduplicateTitlePrefix($pushTitle, $notificationMsg),
                        'action_url' => $url ?: '/profilePage',
                        'type' => $notificationType,
                        'sender_name' => $postOriginName,
                    ]);
                }
            } catch (\Throwable $e) {
                error_log('[PostMessage] Pusher notification failed: ' . $e->getMessage());
            }
        }

        // 3. Send batched WebPush notification across all family members in a single flush
        if (!empty($pushTargetUserIds)) {
            PushNotificationClass::sendPushNotification(
                userId: $pushTargetUserIds,
                message: $notificationMsg,
                url: $url,
                title: $pushTitle,
                tag: $pushTag
            );
        }
    }

    // HELPER FUNCTION TO GET THE PROFILE PICS FOR COMMENTS AND POST 
    private static function getProfilePicsForPostAndComment(string $postId): string|null
    {
        $result = Post::getProfilePics($postId);
        return isset($result[0]['img']) && is_string($result[0]['img']) ? $result[0]['img'] : null;
    }

    /**
     * API: Record Post View (increments views_count).
     */
    public static function recordView(): void
    {
        if (empty($_SESSION['id'])) {
            try {
                SignIn::verify('users');
            } catch (\Throwable $e) {
                http_response_code(401);
                header('Content-Type: application/json');
                echo json_encode(['status' => 'error', 'message' => 'Unauthorised']);
                return;
            }
        }
        header('Content-Type: application/json');

        try {
            $userId = (string)($_SESSION['id'] ?? '');
            $raw = file_get_contents('php://input') ?: '';
            $payload = json_decode($raw, true) ?? $_POST;
            $postNo = (int)($payload['post_no'] ?? 0);

            if ($postNo <= 0 || empty($userId)) {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Invalid post number or user session']);
                return;
            }

            Post::incrementViews($postNo, $userId);
            $viewsCount = Post::getViewsCount($postNo);

            // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
            echo json_encode([
                'status' => 'success',
                'post_no' => (int)$postNo,
                'views_count' => (int)$viewsCount,
            ]);
        } catch (\Throwable $e) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * API: Get Post Viewers (Author Only).
     *
     * @param int|string|null $postNo
     */
    public static function getPostViewers(int|string|null $postNo = null): void
    {
        if (empty($_SESSION['id'])) {
            try {
                SignIn::verify('users');
            } catch (\Throwable $e) {
                http_response_code(401);
                header('Content-Type: application/json');
                echo json_encode(['status' => 'error', 'message' => 'Unauthorised']);
                return;
            }
        }
        header('Content-Type: application/json');

        try {
            $userId = (string)($_SESSION['id'] ?? '');
            $postNo = (int)($postNo ?: ($_GET['post_no'] ?? 0));

            if ($postNo <= 0 || empty($userId)) {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Invalid post number']);
                return;
            }

            $isAdmin = (!empty($_SESSION['auth']['type']) && in_array((string)$_SESSION['auth']['type'], ['admin', 'super_admin'], true))
                || (($_SESSION['type'] ?? '') === 'admin');

            if (!Post::isPostAuthor($postNo, $userId) && !$isAdmin) {
                http_response_code(403);
                echo json_encode(['status' => 'error', 'message' => 'Only the author can view who viewed this post.']);
                return;
            }

            $viewers = Post::getPostViewers($postNo);
            $viewsCount = Post::getViewsCount($postNo);

            // nosemgrep: php.lang.security.injection.echoed-request.echoed-request -- JSON API response (Content-Type: application/json); json_encode escapes the payload.
            echo json_encode([
                'status' => 'success',
                'post_no' => $postNo,
                'views_count' => $viewsCount,
                'viewers' => $viewers,
            ]);
        } catch (\Throwable $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * API: Record Comment View (increments views_count and logs audit viewer).
     */
    public static function recordCommentView(): void
    {
        if (empty($_SESSION['id'])) {
            try {
                SignIn::verify('users');
            } catch (\Throwable $e) {
                http_response_code(401);
                header('Content-Type: application/json');
                echo json_encode(['status' => 'error', 'message' => 'Unauthorised']);
                return;
            }
        }
        header('Content-Type: application/json');

        try {
            $userId = (string)($_SESSION['id'] ?? '');
            $raw = file_get_contents('php://input') ?: '';
            $payload = json_decode($raw, true) ?? $_POST;
            $commentNo = (int)($payload['comment_no'] ?? 0);

            if ($commentNo <= 0 || empty($userId)) {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Invalid comment number or user session']);
                return;
            }

            Post::incrementCommentViews($commentNo, $userId);
            $viewsCount = Post::getCommentViewsCount($commentNo);

            // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
            echo json_encode([
                'status' => 'success',
                'comment_no' => (int)$commentNo,
                'views_count' => (int)$viewsCount,
            ]);
        } catch (\Throwable $e) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * API: Get Comment Viewers (Author Only).
     *
     * @param int|string|null $commentNo
     */
    public static function getCommentViewers(int|string|null $commentNo = null): void
    {
        if (empty($_SESSION['id'])) {
            try {
                SignIn::verify('users');
            } catch (\Throwable $e) {
                http_response_code(401);
                header('Content-Type: application/json');
                echo json_encode(['status' => 'error', 'message' => 'Unauthorised']);
                return;
            }
        }
        header('Content-Type: application/json');

        try {
            $userId = (string)($_SESSION['id'] ?? '');
            $commentNo = (int)($commentNo ?: ($_GET['comment_no'] ?? 0));

            if ($commentNo <= 0 || empty($userId)) {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Invalid comment number']);
                return;
            }

            $isAdmin = (!empty($_SESSION['auth']['type']) && in_array((string)$_SESSION['auth']['type'], ['admin', 'super_admin'], true))
                || (($_SESSION['type'] ?? '') === 'admin');

            if (!Post::isCommentAuthor($commentNo, $userId) && !$isAdmin) {
                http_response_code(403);
                echo json_encode(['status' => 'error', 'message' => 'Only the author can view who viewed this comment.']);
                return;
            }

            $viewers = Post::getCommentViewers($commentNo);
            $viewsCount = Post::getCommentViewsCount($commentNo);

            // nosemgrep: php.lang.security.injection.echoed-request.echoed-request -- JSON API response (Content-Type: application/json); json_encode escapes the payload.
            echo json_encode([
                'status' => 'success',
                'comment_no' => $commentNo,
                'views_count' => $viewsCount,
                'viewers' => $viewers,
            ]);
        } catch (\Throwable $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * API: Get Single Post JSON by post_no (for direct notification deep-linking and dynamic hydration).
     *
     * @param int|string|null $postNo
     */
    public static function getSinglePost(int|string|null $postNo = null): void
    {
        if (empty($_SESSION['id'])) {
            try {
                SignIn::verify('users');
            } catch (\Throwable $e) {
                http_response_code(401);
                header('Content-Type: application/json');
                echo json_encode(['status' => 'error', 'message' => 'Unauthorised']);
                return;
            }
        }
        header('Content-Type: application/json');

        try {
            $userId = (string)($_SESSION['id'] ?? '');
            $postNo = (int)($postNo ?: ($_GET['post_no'] ?? 0));

            if ($postNo <= 0 || empty($userId)) {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Invalid post number']);
                return;
            }

            $repo = new \App\repository\FeedRepository();
            $postDto = $repo->getPostByNo($postNo, $userId);

            if (!$postDto) {
                // SecOps Gating (Marcus Red Team): Check if post actually exists to distinguish 403 vs 404
                $existsStmt = \Src\Db::connect2()->prepare('SELECT 1 FROM post WHERE post_no = ? AND date_deleted IS NULL LIMIT 1');
                $existsStmt->execute([$postNo]);
                if ($existsStmt->fetchColumn() !== false) {
                    http_response_code(403);
                    echo json_encode(['status' => 'error', 'message' => 'You do not have permission to view this post.']);
                    return;
                }

                http_response_code(404);
                echo json_encode(['status' => 'error', 'message' => 'Post not found or has been removed']);
                return;
            }

            $postArray = $postDto->toArray();
            $postArray['comparison'] = \App\model\PostComparison::getForPosts([$postNo])[$postNo] ?? null;
            $postArray['post_tags'] = \App\controller\members\TagController::getPostTags($postNo);

            echo json_encode([
                'status' => 'success',
                'data' => $postArray,
            ]);
        } catch (\Throwable $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }
}
