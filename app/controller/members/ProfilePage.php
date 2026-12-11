<?php
declare(strict_types=1);

namespace App\controller\members;
use Src\functionality\middleware\FileUploadProcess;
use Src\FileUploader;

use App\model\{
    SingleCustomerData,
    Post
};


use Src\Exceptions\NotFoundException;

use Src\functionality\{
    SignIn,
    SubmitPostData
};

use App\services\ProfilepageService;

use App\classes\ProcessImg;


use Exception;

final class ProfilePage extends ProcessImg
{
    /**
     * @var mixed
     */
    private $id;

    private const REDIRECT = "Location: /member/ProfilePage";

    private ProfilepageService $profileService;

    public function __construct()
    {
        $this->id = $this->authenticate();
        $this->profileService = new ProfilepageService();
    }

    private function authenticate(): mixed
    {
        if (!empty($_SESSION['id'])) {
            return $_SESSION['id'];
        }

        $verifyJWT = SignIn::verify();

        if (!\is_array($verifyJWT) || empty($verifyJWT['id'])) {
            throw new NotFoundException('Invalid session');
        }

        $id = checkInput($verifyJWT['id']);

        // centralise session handling
        $_SESSION['id'] = $id;

        return $id;
    }
    public function index(): void
    {
        try {
            $tStartNs = hrtime(true);

            // The profile view renders its feed client-side via the feed API, so skip the
            // legacy server-side posts/comments/pics payload (unused by the template).
            $tProfileStartNs = hrtime(true);
            $data = $this->profileService->getProfileData($this->id, false);
            $livingAvatarMap = \App\services\LivingMotionVideoService::getLivingAvatarsForUsers(\Src\Db::connect2(), [(string)$this->id]);
            if (isset($livingAvatarMap[(string)$this->id]['video_url'])) {
                $data['memberData']['living_avatar_url'] = $livingAvatarMap[(string)$this->id]['video_url'];
            }
            $tProfileMs = (hrtime(true) - $tProfileStartNs) / 1e6;

            // clean session assignment
            $_SESSION['fName'] = $data['memberData']['firstName'];
            $_SESSION['lName'] = $data['memberData']['lastName'];
            $_SESSION['famCode'] = $data['famCode'];
            $_SESSION['currentTime'] = time();

            // Release the file-backed PHP session lock immediately after all session writes
            // so concurrent AJAX/API requests are not serialised behind feed/widget queries.
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }

            // Curated Video, Family Historian, and Weekly Activity Reels are handled by
            // scheduled cron workers (cron/curated_video_cron.php, scripts/run_family_historian.php,
            // cron/weekly_activity_curation_cron.php) so they never block web TTFB or PHP-FPM workers.

            $tWidgetsStartNs = hrtime(true);

            $recentReels = \App\model\Reel::getReelsFeed($this->id, (string)($data['famCode'] ?? ''), 30, 0);
            $groupedReels = \App\model\Reel::groupReelsByCreator($recentReels);
            $suggestedKin = \App\services\ProfileMicroCache::remember(
                'kinship_sugg_' . (string)$this->id,
                120,
                fn (): array => \App\services\KinshipEngineService::getSuggestedKin($this->id, 5)
            );
            $radarSettings = \App\services\KinshipEngineService::getRadarSettings($this->id);

            // Check and process 18th birthday graduation milestone
            $adulthoodGraduation = \App\services\AdulthoodTransitionService::checkAndProcessUserGraduation($this->id);

            // Weekly Fun Facts now auto-publish directly to the feed without a manual approval gate
            $pendingWeeklyReel = null;

            // Dual-Lineage post audiences (all, birth, married codes)
            $postAudiences = (new \App\services\FamilyPostAudienceService())->resolveUserAudiences((string)$this->id);

            $profileTourDismissed = false;
            $guidedFirstRunDismissed = false;
            try {
                $tourService = new \App\services\ProfileTourService();
                $profileTourDismissed = $tourService->isDismissed((string)$this->id);
                $guidedFirstRunDismissed = $tourService->isDismissed(
                    (string)$this->id,
                    \App\services\ProfileTourService::GUIDED_FIRST_RUN_KEY
                );
            } catch (\Throwable $e) {
                $profileTourDismissed = false;
                $guidedFirstRunDismissed = false;
            }

            $unplacedRelativesCount = 0;
            $firstRunFamCode = (string)($data['famCode'] ?? '');
            if (empty($data['isPendingApproval']) && !$guidedFirstRunDismissed && $firstRunFamCode !== '') {
                try {
                    $unplacedRelativesCount = (int)\App\services\ProfileMicroCache::remember(
                        'unplaced_cnt_' . md5((string)$this->id . '_' . $firstRunFamCode),
                        120,
                        function () use ($firstRunFamCode): int {
                            $graph = \App\services\CollateralKinshipService::buildCollateralGraph($firstRunFamCode, (string)$this->id);
                            return is_array($graph['unplaced_members'] ?? null) ? count($graph['unplaced_members']) : 0;
                        }
                    );
                } catch (\Throwable $e) {
                    $unplacedRelativesCount = 0;
                }
            }

            $pinnedWishlists = [];
            try {
                $famCodesForWishlists = array_values(array_unique(array_filter([
                    (string) ($data['famCode'] ?? ''),
                    (string) ($data['primaryFamCode'] ?? ''),
                    (string) ($data['maternalFamCode'] ?? ''),
                ], static fn (string $c): bool => $c !== '')));
                if ($famCodesForWishlists !== []) {
                    $wishlistCacheKey = 'wishlists_' . md5(implode(',', $famCodesForWishlists));
                    $allWishlists = \App\services\ProfileMicroCache::remember(
                        $wishlistCacheKey,
                        60,
                        static fn (): array => (new \App\services\GiftWishlistService())->listWishlistsForFamilyCodes($famCodesForWishlists)
                    );
                    $pinnedWishlists = array_values(array_filter(
                        $allWishlists,
                        static fn (array $w): bool => !empty($w['is_pinned'])
                    ));
                }
            } catch (\Throwable $e) {
                $pinnedWishlists = [];
            }

            $whatsNewPath = dirname(__DIR__, 3) . '/resources/data/whats_new.php';
            $whatsNewData = is_file($whatsNewPath) ? require $whatsNewPath : null;
            $cover = (new \App\services\CoverPhotoService())->getCurrent((string) $this->id);

            $arcadeChampionsMap = [];
            $arcadeFamCode = (string)($data['famCode'] ?? '');
            if ($arcadeFamCode !== '') {
                try {
                    $arcadeChamps = \App\services\ProfileMicroCache::remember(
                        'arcade_champs_' . md5($arcadeFamCode),
                        120,
                        static fn (): array => \App\services\FamilyArcadeService::getFamilyChampions(\Src\Db::connect2(), $arcadeFamCode)
                    );
                    foreach ($arcadeChamps as $champ) {
                        $uid = (string)($champ['userId'] ?? '');
                        if ($uid !== '') {
                            $arcadeChampionsMap[$uid][] = $champ['badgeTitle'];
                        }
                    }
                } catch (\Throwable $e) {
                    $arcadeChampionsMap = [];
                }
            }

            $tWidgetsMs = (hrtime(true) - $tWidgetsStartNs) / 1e6;

            $tFeedStartNs = hrtime(true);
            $initialPosts = null;
            $initialHasMore = false;
            $initialNextCursor = null;
            if (empty($data['isPendingApproval'])) {
                try {
                    $bootstrapFamCodes = $_SESSION['famCodes'] ?? [(string)($data['famCode'] ?? '')];
                    $initialFeedPage = (new \App\repository\FeedRepository())->getFeedPostsPage(
                        (string)$this->id,
                        is_array($bootstrapFamCodes) ? $bootstrapFamCodes : [(string)$bootstrapFamCodes],
                        15,
                        0
                    );
                    $initialPosts = \App\controller\members\PostMessage::hydrateCommentsOnPosts(
                        $initialFeedPage['posts'],
                        (string)$this->id
                    );
                    $initialHasMore = $initialFeedPage['has_more'];
                    $initialNextCursor = $initialFeedPage['next_cursor'];
                } catch (\Throwable $e) {
                    error_log('[ProfilePage::index] initialPosts hydration skipped: ' . $e->getMessage());
                    $initialPosts = null;
                }
            }

            $kinshipHonorificsPref = \App\services\KinshipHonorificService::getViewerPreference((string)$this->id);
            $rosterWithSelf = is_array($data['familyRoster'] ?? null) ? $data['familyRoster'] : [];
            $selfFullParts = \App\services\NameFormatterService::formatFirstAndLast(
                (string)($data['memberData']['firstName'] ?? ''),
                (string)($data['memberData']['lastName'] ?? '')
            );
            $rosterWithSelf[] = [
                'id' => (string)$this->id,
                'firstName' => (string)($data['memberData']['firstName'] ?? ''),
                'lastName' => (string)($data['memberData']['lastName'] ?? ''),
                'fullName' => $selfFullParts['full_name'],
                'kinship' => 'You',
                'honorific' => null,
                'displayFullName' => $selfFullParts['full_name'],
            ];
            $mentionDirectory = \App\services\KinshipHonorificService::indexEnrichedRosterByName($rosterWithSelf);

            $feedBootstrapJson = json_encode([
                'famCode' => (string)($data['famCode'] ?? ''),
                'userId' => (string)$this->id,
                'firstName' => (string)($data['memberData']['firstName'] ?? ''),
                'lastName' => (string)($data['memberData']['lastName'] ?? ''),
                'avatar' => (string)($data['memberData']['img'] ?? $data['memberData']['profilePics'] ?? ''),
                'livingAvatarUrl' => (string)($data['memberData']['living_avatar_url'] ?? ''),
                'csrfToken' => (string)($_SESSION['token'] ?? ''),
                'kinshipHonorifics' => $kinshipHonorificsPref,
                'totalFamilyMembers' => (int)($data['totalFamilyMembers'] ?? 0),
                'sameFamilyMemberCount' => (int)($data['sameFamilyMemberCount'] ?? 0),
                'connectedKinCount' => (int)($data['connectedKinCount'] ?? 0),
                'familyRoster' => $data['familyRoster'] ?? [],
                'mentionDirectory' => $mentionDirectory,
                'postAudiences' => $postAudiences,
                'pusherKey' => (string)($_ENV['MIX_PUSHER_APP_KEY'] ?? getenv('MIX_PUSHER_APP_KEY') ?: ''),
                'pusherCluster' => (string)($_ENV['MIX_PUSHER_APP_CLUSTER'] ?? getenv('MIX_PUSHER_APP_CLUSTER') ?: 'eu'),
                'whatsNew' => is_array($whatsNewData) ? $whatsNewData : null,
                'initialPosts' => $initialPosts,
                'initialHasMore' => $initialHasMore,
                'initialNextCursor' => $initialNextCursor,
            ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?: '{}';
            $tFeedMs = (hrtime(true) - $tFeedStartNs) / 1e6;

            $tPreViewMs = (hrtime(true) - $tStartNs) / 1e6;
            if (!headers_sent()) {
                header(sprintf(
                    'Server-Timing: profile_svc;dur=%.1f, widgets;dur=%.1f, feed_hydrate;dur=%.1f, total_pre_view;dur=%.1f',
                    $tProfileMs,
                    $tWidgetsMs,
                    $tFeedMs,
                    $tPreViewMs
                ));
            }

            view('member/profilePage', [
                'data' => $data['memberData'],
                'feedBootstrapJson' => $feedBootstrapJson,
                'primaryFamCode' => $data['primaryFamCode'] ?? ($data['famCode'] ?? ''),
                'maternalFamCode' => $data['maternalFamCode'] ?? '',
                'hasMaternalCode' => $data['hasMaternalCode'] ?? false,
                'maritalSurname' => $data['maritalSurname'] ?? ($data['memberData']['lastName'] ?? ''),
                'maidenSurname' => $data['maidenSurname'] ?? ($data['memberData']['maiden_name'] ?? ''),
                'birthFamily' => $data['birthFamily'] ?? ['state' => 'none', 'code' => '', 'origin' => null, 'pending' => null],
                'postAudiences' => $postAudiences,
                'allData' => $data['posts'],
                'comment' => $data['comments'],
                'post2Id' => $data['post2Id'],
                'pics2Id' => $data['pics'],
                'eventData' => $data['events'],
                'requestData' => $data['friendRequests'],
                'totalFamilyMembers' => (int)($data['totalFamilyMembers'] ?? 0),
                'sameFamilyMemberCount' => (int)($data['sameFamilyMemberCount'] ?? 0),
                'connectedKinCount' => (int)($data['connectedKinCount'] ?? 0),
                'familyRoster' => $data['familyRoster'] ?? [],
                'unclaimedMatch' => $data['unclaimedMatch'] ?? null,
                'pendingFamilyRequests' => $data['pendingFamilyRequests'] ?? [],
                'pendingMigrations' => $data['pendingMigrations'] ?? [],
                'recentReels' => $recentReels,
                'groupedReels' => $groupedReels,
                'suggestedKin' => $suggestedKin,
                'radarSettings' => $radarSettings,
                'adulthoodGraduation' => $adulthoodGraduation,
                'pendingWeeklyReel' => $pendingWeeklyReel,
                'cover' => $cover,
                'isPendingApproval' => $data['isPendingApproval'] ?? false,
                'pendingApprovalData' => $data['pendingApprovalData'] ?? null,
                'profileTourDismissed' => $profileTourDismissed,
                'guidedFirstRun' => [
                    'active' => empty($data['isPendingApproval']) && !$guidedFirstRunDismissed,
                    'unplacedCount' => $unplacedRelativesCount,
                    'hasOwnPosts' => !empty($data['posts']) || (is_array($initialPosts) && count(array_filter($initialPosts, fn ($p) => (string)($p['customer_id'] ?? $p['user_id'] ?? '') === (string)$this->id)) > 0),
                    'treeUrl' => '/organogram/' . rawurlencode((string)$this->id) . '?mode=canvas',
                    'famCode' => $firstRunFamCode,
                    'userId' => (string)$this->id,
                ],
                'pinnedWishlists' => $pinnedWishlists,
                'arcadeChampionsMap' => $arcadeChampionsMap
            ]);

        } catch (\Throwable $th) {
            showError($th);
        }
    }

    /**
     * processPostData
     * 
     * @return array
     * 
     * Process post data
     * 
     * This function takes in post data, sanitise it, and 
     * checks if there are images in the post
     * 
     * If there are images, it uploads them to the public/img/post/ folder
     * and creates a file path name for the database
     * 
     * It also creates the post array for the post image
     * 
     * It then gets the other post variables id, fullname, time of post
     * and returns the sanitised post data
     */
    // private function processPostData(): array
    // {
    //     if (!$_POST) {
    //         throw new Exception("There was no post data", 1);
    //     }
    //     // SANITISE THE POST 
    //     unset($_POST['post_img']);
    //     $sanitise = new Sanitise(formData: $_POST);
    //     $getSanitisePost = $sanitise->getCleanData();

    //     // check if there are images in the post
    //     if ($_FILES) {

    //         if ($_FILES['post_img']['error'][0] !== 4 || $_FILES['post_img']['size'][0] !== 0) {

    //             fileUploadMultiple(fileLocation: "public/img/post/", formInputName: 'post_img');

    //             // create a file path name for the database
    //             $image = $_FILES['post_img']['name'];
    //             // create the post array for the post image
    //             for ($i = 0; $i < count($image); $i++) {
    //                 $name = str_replace(' ', '', $image[$i]);
    //                 $getSanitisePost["post_img$i"] = $name;
    //             }
    //         }
    //     }

    //     // get the other post variables id, fullname, time of post
    //     $getSanitisePost['id'] = checkInput(data: $_SESSION['id']);
    //     $getSanitisePost['fullName'] = $_SESSION['fName'] . " " . $_SESSION['lName'];
    //     $getSanitisePost['post_time'] = milliSeconds();
    //     return $getSanitisePost;
    // }


    /**
     * Handles the post submission
     * 
     * It sets the content type to text/event-stream and cache control to no-cache
     * and then processes the post data using the processPostData method
     * 
     * It then sends the post data to the database using the Insert::submitFormDynamic method
     * and sends the last post id to the JS frontend
     * 
     * If there is an exception, it calls the showError function
     * 
     * @return void
     */
    public function post(): void
    {
        (new \App\services\PostCreationService())->handlePostRequest();
    }

    // MESSAGE IS SENT THROUGH THE SUBMIT FOR DYNAMIC
    public function postComment(): void
    {
        try {
            $idClean = checkInput(data: $_SESSION['id'] ?? '');
            $id = is_string($idClean) ? $idClean : '';
            if ($id === '') {
                msgException(401, 'Unauthorized');
                return;
            }

            // SEC-5 — cap comment spam per user (30 / 5 min via the shared limiter's
            // 'post' profile).
            \Src\Limiter::limit($id . ':comment', 'post');

            // Handle uploaded sticker or GIF (e.g. pasted directly from mobile keyboard)
            $uploadedMediaUrl = null;
            if (isset($_FILES['comment_media']) && is_array($_FILES['comment_media']) && !empty($_FILES['comment_media']['tmp_name'])) {
                $uploadedMediaUrl = self::processUploadedCommentMedia('comment_media', $_FILES['comment_media']);
            } elseif (isset($_FILES['comment_img']) && is_array($_FILES['comment_img']) && !empty($_FILES['comment_img']['tmp_name'])) {
                $uploadedMediaUrl = self::processUploadedCommentMedia('comment_img', $_FILES['comment_img']);
            }

            // Optional curated GIF or external/internal media URL.
            $gifUrl = $uploadedMediaUrl ?? self::sanitizeCommentGifUrl($_POST['gif_url'] ?? null);
            unset($_POST['gif_url']);

            $rawComment = (string) ($_POST['comment'] ?? '');
            $cleanComment = \App\services\LinkPreviewService::sanitizePostMessage($rawComment);

            // SecOps Target Audience Gate (Marcus Red Team): verify commenter has access to this post
            $targetPostNo = (int) ($_POST['post_no'] ?? 0);
            if ($targetPostNo > 0) {
                $audienceService = new \App\services\FamilyPostAudienceService();
                if (!$audienceService->canUserAccessPost($targetPostNo, (string)$id)) {
                    msgException(403, 'You do not have permission to comment on this post.');
                    return;
                }
            }

            if ($gifUrl === null && $cleanComment === '') {
                throw new \Src\Exceptions\ValidationException('Write a comment or pick a GIF/sticker.');
            }

            // Sovereign Content Safety & Abuse Guardrail Gate (ATG Pod 1 & Marcus SecOps)
            if ($cleanComment !== '') {
                \App\services\ContentSafetyService::assertClean($cleanComment, 'comment', 'feed_comment');
            }

            // Optional reply target. Validated against the post BEFORE the insert so a bad
            // parent never leaves an orphan comment, then stripped from $_POST for the same
            // reason as gif_url: the generic insert must not see client-supplied columns.
            $replyToNo = (int) ($_POST['parent_comment_no'] ?? 0);
            unset($_POST['parent_comment_no']);
            $thread = null;
            if ($replyToNo > 0) {
                $thread = \App\services\CommentThreadService::resolveParent(
                    \Src\Db::connect2(),
                    $replyToNo,
                    (string) ($_POST['post_no'] ?? '')
                );
            }

            $resolvedCommenterName = trim(($_SESSION['fName'] ?? '') . ' ' . ($_SESSION['lName'] ?? ''));
            if ($resolvedCommenterName === '') {
                $pStmt = \Src\Db::connect2()->prepare("SELECT CONCAT(TRIM(COALESCE(firstName, '')), ' ', TRIM(COALESCE(lastName, ''))) as name FROM personal WHERE id = ? LIMIT 1");
                $pStmt->execute([$id]);
                $dbName = trim((string)$pStmt->fetchColumn());
                if ($dbName !== '') {
                    $resolvedCommenterName = $dbName;
                    $parts = explode(' ', $dbName, 2);
                    $_SESSION['fName'] = $parts[0] ?? '';
                    $_SESSION['lName'] = $parts[1] ?? '';
                }
            }

            $newInput = [
                'id' => $id,
                'fullName' => $resolvedCommenterName !== '' ? $resolvedCommenterName : 'Family Member',
                'profileImg' => Post::getProfilePicsById($id) ?: 'avatarM.png',
                'post_time' => milliSeconds()
            ];
            $result = SubmitPostData::submitToOneTablenImage(
                table: 'comment',
                removeKeys: [
                    'submit', 'button', 'token', '_token', 'csrf_token',
                    'g-recaptcha-response', 'grecaptcharesponse', 'siteKey', 'action',
                    'website_hp', 'hp_username', 'hp_email', 'fax_number', 'phone_number_hp', 'company_website_trap'
                ],
                newInput: $newInput,
                isCaptcha: false,
                optionalFields: array_merge(
                    ['token', '_token', 'csrf_token'],
                    $gifUrl !== null ? ['comment'] : []
                )
            );
            if ($result) {
                $_SESSION["LAST_INSERT_ID_COMMENT"] = $result;

                // Update comment column to preserve full 4-byte Unicode (compound emojis, skin tones, ZWJ, variation selectors)
                if ($cleanComment !== '') {
                    (new \Src\Update('comment'))->updateTable(
                        column: 'comment',
                        columnAnswer: $cleanComment,
                        identifier: 'comment_no',
                        identifierAnswer: $result
                    );
                }

                // Must land before getNewCommentPusher() reads the row for the realtime broadcast.
                if ($gifUrl !== null) {
                    (new \Src\Update('comment'))->updateTable(
                        column: 'gif_url',
                        columnAnswer: $gifUrl,
                        identifier: 'comment_no',
                        identifierAnswer: $result
                    );
                }

                if ($thread !== null) {
                    (new \Src\Update('comment'))->updateTable(
                        column: 'parent_comment_no',
                        columnAnswer: $thread['root'],
                        identifier: 'comment_no',
                        identifierAnswer: $result
                    );
                }

                $commentData = [
                    'comment_no' => (int) $result,
                    'post_no' => (string) ($_POST['post_no'] ?? ''),
                    'parent_comment_no' => $thread['root'] ?? null,
                    'id' => $id,
                    'fullName' => (string) $newInput['fullName'],
                    'profileImg' => (string) $newInput['profileImg'],
                    'comment' => $cleanComment,
                    'gif_url' => $gifUrl,
                    'post_time' => (string) $newInput['post_time'],
                    'comment_time' => (string) $newInput['post_time'],
                    'date_created' => date('Y-m-d H:i:s'),
                ];

                $flushedEarly = false;
                if (!isTestEnv() && php_sapi_name() !== 'cli') {
                    $jsonPayload = json_encode([
                        'message' => $commentData,
                        'token'   => null,
                        'status'  => 'success',
                    ], JSON_UNESCAPED_SLASHES);
                    if (function_exists('apache_setenv')) {
                        @apache_setenv('no-gzip', '1');
                    }
                    @ini_set('zlib.output_compression', 'Off');
                    if (!headers_sent()) {
                        header('Content-Type: application/json');
                        header('Content-Encoding: none');
                        header('Connection: close');
                        if ($jsonPayload !== false) {
                            header('Content-Length: ' . strlen($jsonPayload));
                        }
                    }
                    http_response_code(200);
                    echo $jsonPayload;
                    if (session_status() === PHP_SESSION_ACTIVE) {
                        session_write_close();
                    }
                    while (ob_get_level() > 0) {
                        ob_end_flush();
                    }
                    flush();
                    if (function_exists('fastcgi_finish_request')) {
                        fastcgi_finish_request();
                    }
                    ignore_user_abort(true);
                    $flushedEarly = true;
                }

                // Trigger background notifications server-side (decoupled after HTTP response flush)
                try {
                    \App\controller\members\PostMessage::getNewCommentPusher();
                } catch (\Throwable $pusherErr) {
                    error_log('[ProfilePage::postComment pusher] ' . $pusherErr->getMessage());
                }

                $this->notifyReplyAndMentions(
                    authorId: $id,
                    authorName: (string) $newInput['fullName'],
                    postNo: (string) ($_POST['post_no'] ?? ''),
                    text: $cleanComment,
                    parentAuthorId: $thread['parentAuthorId'] ?? null,
                    commentNo: (int) $result
                );

                if (!$flushedEarly) {
                    msgSuccess(200, $commentData);
                }
            }
        } catch (\Throwable $th) {
  
            showError($th);
        }
    }

    /**
     * Tell the replied-to author and any "@First Last" mentions. Best effort: a notification
     * failure must never fail the comment that was already saved.
     */
    private function notifyReplyAndMentions(
        string $authorId,
        string $authorName,
        string $postNo,
        string $text,
        ?string $parentAuthorId,
        ?int $commentNo = null
    ): void {
        try {
            $famCode = (string) (Post::postByNo($postNo)['postFamCode'] ?? '');
            $members = $famCode !== '' ? \App\model\AllMembersData::AllMembersEmailByFamCode($famCode, $authorId) : [];
            $mentioned = \App\services\CommentThreadService::extractMentionedIds($text, $members, $authorId);
            \App\services\CommentThreadService::notify(
                \Src\Db::connect2(),
                $authorId,
                $authorName,
                $postNo,
                $mentioned,
                $parentAuthorId,
                $commentNo
            );
        } catch (\Throwable $e) {
            error_log('[ProfilePage] reply/mention notify failed: ' . $e->getMessage());
        }
    }

    /**
     * Process an uploaded sticker or GIF file attached to a comment.
     * Validates MIME type via finfo, caps size to 10MB, and writes with a cryptographically
     * random filename into resources/images/post/.
     */
    /**
     * Store an uploaded sticker or GIF comment attachment via shared-lib FileUploader.
     * Validates MIME type, enforces size limits, downscales oversized images,
     * strips metadata/EXIF, and writes with a safe filename into resources/images/post/.
     *
     * @param string $formKey The form key in $_FILES
     * @param array<string, mixed> $file The $_FILES entry
     */
    private static function processUploadedCommentMedia(string $formKey, array $file): ?string
    {
        if (empty($file['tmp_name'])) {
            return null;
        }

        if ((int) ($file['size'] ?? 0) > 25 * 1024 * 1024) {
            throw new \Src\Exceptions\ValidationException('Attached media exceeds the 25MB limit.');
        }

        // Sovereign Media Safety Gate (Option A: Perceptual Hashing & Adult Media Screening)
        \App\services\MediaSafetyInspectionService::assertSafeUpload($file, 'comment_media');

        $tmpPath = is_string($file['tmp_name']) ? $file['tmp_name'] : '';
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $tmpPath !== '' && is_file($tmpPath) ? (string)$finfo->file($tmpPath) : '';
        $allowedVideoMimes = [
            'video/mp4' => 'mp4',
            'video/webm' => 'webm',
            'video/quicktime' => 'mov',
        ];
        if (isset($allowedVideoMimes[$detectedMime])) {
            $ext = $allowedVideoMimes[$detectedMime];
            $videoDir = 'resources/videos/posts/';
            if (!is_dir($videoDir)) {
                @mkdir($videoDir, 0755, true);
            }
            $safeVideoName = 'comment_video_' . time() . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
            $destVideoPath = $videoDir . $safeVideoName;
            if (@move_uploaded_file($tmpPath, $destVideoPath) || @copy($tmpPath, $destVideoPath)) {
                \App\services\VideoAutoTrimService::enhanceVideoStorageNeutral($destVideoPath, $ext);
                \App\services\VideoAutoTrimService::optimiseMp4FastStart($destVideoPath);
                return '/resources/videos/posts/' . $safeVideoName;
            }
            throw new \Src\Exceptions\ValidationException('Could not save attached comment video.');
        }

        $targetDir = 'resources/images/post/';
        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0755, true);
        }

        $uploadResult = FileUploader::fileUploadSingle($targetDir, $formKey);
        return '/resources/images/post/' . $uploadResult['fileName'];
    }

    /**
     * Comment GIFs and stickers come from the curated picker, internal uploads,
     * or keyboard paste (Giphy, Tenor, or validated image links).
     * Hardened against SSRF (no localhost, loopback, private ranges, or userinfo).
     */
    private static function sanitizeCommentGifUrl(mixed $raw): ?string
    {
        if (!is_string($raw)) {
            return null;
        }
        $url = trim($raw);
        if ($url === '' || strlen($url) > 2048) {
            return null;
        }

        if (str_contains($url, '..')) {
            return null;
        }

        // Allow internal uploaded comment media (images and videos)
        if (str_starts_with($url, '/resources/images/post/comment_')) {
            $basename = basename($url);
            if ($url === '/resources/images/post/' . $basename && preg_match('/^comment_(?:media_)?[0-9]+_[a-f0-9]+\.(gif|png|jpe?g|webp)$/i', $basename)) {
                return '/resources/images/post/' . $basename;
            }
            return null;
        }
        if (str_starts_with($url, '/resources/videos/posts/comment_video_')) {
            $basename = basename($url);
            if ($url === '/resources/videos/posts/' . $basename && preg_match('/^comment_video_[0-9]+_[a-f0-9]+\.(mp4|webm|mov)$/i', $basename)) {
                return '/resources/videos/posts/' . $basename;
            }
            return null;
        }

        // Allow internal sovereign ATG brand GIFs and dynasty GIFs
        if (str_starts_with($url, '/images/brand/gifs/')) {
            $basename = basename($url);
            if (preg_match('/^[a-z0-9_]+\.gif$/i', $basename)) {
                return '/images/brand/gifs/' . $basename;
            }
            return null;
        }
        if (str_starts_with($url, '/api/atg/gif/')) {
            $path = parse_url($url, PHP_URL_PATH);
            if (is_string($path) && preg_match('#^/api/atg/gif/(view/[a-z0-9_]+|custom)#i', $path)) {
                return $url;
            }
            return null;
        }

        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ($scheme !== 'https') {
            return null;
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        if (empty($host)
            || in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true)
            || str_starts_with($host, '169.254.')
            || str_starts_with($host, '10.')
            || str_starts_with($host, '192.168.')
            || preg_match('/^172\.(1[6-9]|2[0-9]|3[0-1])\./', $host)
        ) {
            return null;
        }

        // Allow approved CDN domains (Giphy, Tenor) - protects against tracking pixels
        $isGiphy = (bool) preg_match('/(^|\.)giphy\.com$/i', $host);
        $isTenor = (bool) preg_match('/(^|\.)tenor\.com$/i', $host);

        if ($isGiphy || $isTenor) {
            return $url;
        }

        return null;
    }

    /**
     * Process profile image; the function was imported
     */
    function profileImage(): void
    {
        try {
            // process the image 
            $this->processProfileImage();



        } catch (\Throwable $th) {
            showError($th);
        }
    }

    /**
     * Upload a new cover photo for the profile header (POST, multipart: coverImageFile).
     * Responds JSON { message: { coverUrl } }.
     */
    public function coverImage(): void
    {
        try {
            \App\controller\BaseController::validateCsrf();
            $targetId = (string) $this->id;
            $requestedTarget = $_POST['memberId'] ?? null;
            if (!empty($requestedTarget) && is_string($requestedTarget) && $requestedTarget !== $targetId) {
                $isAdmin = (!empty($_SESSION['auth']['type']) && in_array((string)($_SESSION['auth']['type'] ?? ''), ['admin', 'super_admin'], true))
                    || in_array((string)($_SESSION['type'] ?? ''), ['admin', 'super_admin'], true);
                if (!$isAdmin) {
                    throw new \Src\Exceptions\ForbiddenException('You can only upload for your own cover photo.');
                }
                $targetId = $requestedTarget;
            }
            $coverUrl = (new \App\services\CoverPhotoService())->upload($targetId);
            msgSuccess(200, ['coverUrl' => $coverUrl]);
        } catch (\Throwable $th) {
            showError($th);
        }
    }

    /**
     * Save the cover photo focal point (POST JSON or form: x, y as 0-100 percentages).
     */
    public function coverImagePosition(): void
    {
        try {
            $input = json_decode((string) file_get_contents('php://input'), true);
            $input = is_array($input) ? $input : $_POST;
            \App\controller\BaseController::validateCsrf($input);
            $targetId = (string) $this->id;
            $requestedTarget = $input['memberId'] ?? null;
            if (!empty($requestedTarget) && is_string($requestedTarget) && $requestedTarget !== $targetId) {
                $isAdmin = (!empty($_SESSION['auth']['type']) && in_array((string)($_SESSION['auth']['type'] ?? ''), ['admin', 'super_admin'], true))
                    || in_array((string)($_SESSION['type'] ?? ''), ['admin', 'super_admin'], true);
                if (!$isAdmin) {
                    throw new \Src\Exceptions\ForbiddenException('You can only adjust your own cover photo.');
                }
                $targetId = $requestedTarget;
            }
            (new \App\services\CoverPhotoService())->setPosition($targetId, $input['x'] ?? null, $input['y'] ?? null);
            msgSuccess(200, ['saved' => true]);
        } catch (\Throwable $th) {
            showError($th);
        }
    }

    /**
     * Remove the cover photo and fall back to the brand gradient (POST).
     */
    public function removeCoverImage(): void
    {
        try {
            $input = json_decode((string) file_get_contents('php://input'), true);
            $input = is_array($input) ? $input : $_POST;
            \App\controller\BaseController::validateCsrf($input);
            $targetId = (string) $this->id;
            $requestedTarget = $input['memberId'] ?? null;
            if (!empty($requestedTarget) && is_string($requestedTarget) && $requestedTarget !== $targetId) {
                $isAdmin = (!empty($_SESSION['auth']['type']) && in_array((string)($_SESSION['auth']['type'] ?? ''), ['admin', 'super_admin'], true))
                    || in_array((string)($_SESSION['type'] ?? ''), ['admin', 'super_admin'], true);
                if (!$isAdmin) {
                    throw new \Src\Exceptions\ForbiddenException('You can only remove your own cover photo.');
                }
                $targetId = $requestedTarget;
            }
            (new \App\services\CoverPhotoService())->remove($targetId);
            msgSuccess(200, ['coverUrl' => null]);
        } catch (\Throwable $th) {
            showError($th);
        }
    }

    /**
     * post pictures on the profile page
     */
    public function postPics(): void
    {
        // if ($_FILES) {
        //     if ($_FILES['photo']['error'][0] !== 4 || $_FILES['post_img']['size'][0] !== 0) {
        //         fileUploadMultiple("public/img/photos/", 'photo');

        //         // create a file path name for the database
        //         $image = $_FILES['photo']['name'];
        //         // create the post array for the post image
        //         for ($i = 0; $i < count($image); $i++) {

        //             $arrData = [
        //                 'img' => $image[$i],
        //                 'id' => checkInput($_SESSION['id']),
        //                 'where_from' => 'profile_upload_img'
        //             ];
        //             $insertFile = new Insert();
        //             $insertFile->submitForm(table: 'images', field: $arrData);
        //         }
        //     }

        //     header(self::REDIRECT);
        // }


        FileUploadProcess::process([], 'profile_upload_img', 'photo', 'resources/images/post/', 'images');
        redirect(self::REDIRECT);
    }


    /**
     * show post pics when they are clicked on
     */
    public function showPics(): void
    {
        try {
            $path = isset($_GET['path']) ? checkInput(data: $_GET['path']) : 'photos';
            $path = is_string($path) ? $path : 'photos';
            $dir = isset($_GET['dir']) ? checkInput(data: $_GET['dir']) : 'public/img';
            $dir = is_string($dir) ? $dir : 'public/img';
            $imgName = $_GET['pics'] ?? '';
            $postId = isset($_GET['pID']) ? checkInput(data: $_GET['pID']) : '';

            $imagePath = "/$dir/$path/$imgName";
            $comment2Img = !empty($postId) ? Post::commentLink2Img(imgPath: $postId) : [];

            view('showImage', [
                'imagePath' => $imagePath,
                'comment' => $comment2Img
            ]);
        } catch (\Throwable $th) {
            showError($th);
        }
    }

    /**
     * Photo Gallery of images posted by the member / author.
     */
    public function gallery(): void
    {
        try {
            $id = !empty($_SESSION['id']) ? (string) $_SESSION['id'] : (string) cleanSession((string) SignIn::verify('users')['id']);

            // Allow viewing a specific member's gallery if ?id=... is provided, default to current user
            $targetId = isset($_GET['id']) ? (string)cleanSession((string)$_GET['id']) : $id;

            // Get pagination params
            $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
            $limit = isset($_GET['limit']) ? max(1, min(100, (int)$_GET['limit'])) : 24;
            $offset = ($page - 1) * $limit;

            // Fetch all images posted by the author from post table and images table
            $allImages = Post::getAllImagesByAuthor($targetId);
            $total = count($allImages);
            $totalPages = max(1, (int)ceil($total / $limit));
            $paginatedImages = array_slice($allImages, $offset, $limit);

            $singleCust = new SingleCustomerData();
            $memberInfo = $singleCust->getCustomerData($targetId, ['personal', 'profilePics']);

            $isPendingApproval = false;
            try {
                $approvalSvc = new \App\service\FamilyCodeApprovalService(\Src\Db::connect2());
                $isPendingApproval = ($approvalSvc->getUserPendingRequest($id) !== null);
            } catch (\Throwable $_) {
                $isPendingApproval = false;
            }

            \App\controller\BaseController::viewWithCsp('member/images', [
                'data' => $paginatedImages,
                'total' => $total,
                'page' => $page,
                'totalPages' => $totalPages,
                'member' => $memberInfo,
                'isOwner' => ($targetId === $id),
                'isPendingApproval' => $isPendingApproval,
            ]);
        } catch (\Throwable $th) {
            showError($th);
        }
    }

    /**
     * Update member profile picture from an existing gallery image.
     */
    public function setProfilePicFromImage(): void
    {
        try {
            $id = !empty($_SESSION['id']) ? (string) $_SESSION['id'] : (string) cleanSession((string) SignIn::verify('users')['id']);

            $rawInput = (string)file_get_contents('php://input');
            $input = json_decode($rawInput, true);

            if (empty($input['imageName'])) {
                throw new Exception("Image name not provided");
            }

            // Sanitise and strip any directory traversal attempts
            $rawName = basename((string)$input['imageName']);
            $imageName = checkInput($rawName);
            $imageName = is_string($imageName) ? $imageName : '';

            if (empty($imageName)) {
                throw new Exception("Invalid image name provided");
            }

            // Identify source file location from post gallery storage
            $postDir = 'resources/images/post/';
            $fallbackPostDir = 'public/img/post/';
            $sourcePath = file_exists($postDir . $imageName) 
                ? $postDir . $imageName 
                : (file_exists($fallbackPostDir . $imageName) ? $fallbackPostDir . $imageName : null);

            $profileDir = 'resources/images/profile/';
            $publicProfileDir = 'public/img/profile/';

            // Ensure destination profile directories exist
            if (!is_dir($profileDir)) {
                @mkdir($profileDir, 0755, true);
            }
            if (is_dir('public/img') && !is_dir($publicProfileDir)) {
                @mkdir($publicProfileDir, 0755, true);
            }

            // If image is found in post directory, copy it over to profile storage
            if ($sourcePath && file_exists($sourcePath)) {
                @copy($sourcePath, $profileDir . $imageName);
                if (is_dir($publicProfileDir)) {
                    @copy($sourcePath, $publicProfileDir . $imageName);
                }
            } elseif (!file_exists($profileDir . $imageName)) {
                throw new Exception("Selected image file could not be found on the server");
            }

            $updateProfilePic = new \Src\Update('profilePics');
            $result = $updateProfilePic->updateTable(
                column: 'img',
                columnAnswer: $imageName,
                identifier: 'id',
                identifierAnswer: $id
            );

            if ($result) {
                $_SESSION['img'] = $imageName;
                $_SESSION['profilePics'] = $imageName;
                msgSuccess(200, "Profile picture updated successfully");
            } else {
                throw new Exception("Failed to update profile picture in database");
            }
        } catch (\Throwable $th) {
            showError($th);
        }
    }

    /**
     * Toggle public/private visibility of a gallery image.
     */
    public function toggleImageVisibility(): void
    {
        try {
            $id = !empty($_SESSION['id']) ? (string) $_SESSION['id'] : (string) cleanSession((string) SignIn::verify('users')['id']);

            $rawInput = (string)file_get_contents('php://input');
            $input = json_decode($rawInput, true);

            if (empty($input['imageName'])) {
                throw new \Exception("Image name not provided");
            }

            $imageName = checkInput((string)$input['imageName']);
            $imageName = is_string($imageName) ? $imageName : '';
            $isPublic = !empty($input['is_public']) ? 1 : 0;

            $success = Post::setImageVisibility($id, $imageName, $isPublic);

            if ($success) {
                http_response_code(200);
                echo json_encode([
                    'status' => 200,
                    'success' => true,
                    'message' => $isPublic ? 'Photo is now visible on your public profile' : 'Photo is now private',
                    'is_public' => $isPublic
                ]);
            } else {
                throw new \Exception("Failed to update photo visibility");
            }
        } catch (\Throwable $th) {
            http_response_code(400);
            echo json_encode([
                'status' => 400,
                'success' => false,
                'error' => $th->getMessage()
            ]);
        }
    }

    /**
     * Delete one or multiple images owned by the member from their photo gallery.
     */
    public function deleteImage(): void
    {
        try {
            $id = !empty($_SESSION['id']) ? (string) $_SESSION['id'] : (string) cleanSession((string) SignIn::verify('users')['id']);

            $rawInput = (string)file_get_contents('php://input');
            $input = json_decode($rawInput, true);
            $input = is_array($input) ? $input : [];

            // Check CSRF token if present
            $clientToken = (string)($input['csrf_token'] ?? $input['token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_SERVER['HTTP_X_XSRF_TOKEN'] ?? $_POST['token'] ?? '');
            $sessionToken = (string)($_SESSION['token'] ?? '');
            if (!empty($sessionToken) && !empty($clientToken) && !hash_equals($sessionToken, $clientToken)) {
                http_response_code(403);
                echo json_encode([
                    'status' => 403,
                    'success' => false,
                    'error' => 'Invalid security token. Please refresh the page and try again.'
                ]);
                return;
            }

            // Support batch deletion when imageNames array is provided
            $rawBatch = $input['imageNames'] ?? ($_POST['imageNames'] ?? null);
            if (is_array($rawBatch)) {
                if (empty($rawBatch)) {
                    throw new \InvalidArgumentException("No pictures selected for deletion");
                }
                $result = Post::deleteMultipleGalleryImages($id, $rawBatch);
                http_response_code($result['status']);
                echo json_encode($result); // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
                return;
            }

            $rawName = !empty($input['imageName']) ? (string)$input['imageName'] : (!empty($_POST['imageName']) ? (string)$_POST['imageName'] : '');
            if (empty($rawName)) {
                throw new \InvalidArgumentException("Picture name not provided");
            }

            // Sanitise and strip any directory traversal attempts
            $cleanName = basename($rawName);
            $cleanName = preg_replace('/[^a-zA-Z0-9_\.-]/', '', $cleanName) ?? '';

            if (empty($cleanName)) {
                throw new \InvalidArgumentException("Invalid picture name provided");
            }

            $result = Post::deleteGalleryImage($id, $cleanName);

            http_response_code($result['status']);
            echo json_encode($result); // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
        } catch (\InvalidArgumentException $e) {
            http_response_code(400);
            echo json_encode([
                'status' => 400,
                'success' => false,
                'error' => $e->getMessage()
            ]);
        } catch (\Throwable $th) {
            http_response_code(500);
            echo json_encode([
                'status' => 500,
                'success' => false,
                'error' => $th->getMessage()
            ]);
        }
    }

    /**
     * Sets an HTTP cookie for JWT token.
     * 
     * Retrieves the token from the GET request and sets a secure, HTTP-only cookie with a one-hour expiry.
     * Responds with a success message upon completion.
     * 
     * @return void
     */
    /**
     * Resolve the PHP CLI executable reliably across php-fpm, mod_php, lsphp, and CLI SAPIs
     * so detached background workers never attempt to invoke php-fpm or httpd daemons.
     */
    public static function resolvePhpCliBinary(): string
    {
        if (PHP_SAPI === 'cli' && is_executable(PHP_BINARY)) {
            return PHP_BINARY;
        }
        $candidates = [];
        if (defined('PHP_BINDIR')) {
            $candidates[] = rtrim((string) PHP_BINDIR, '/\\') . DIRECTORY_SEPARATOR . 'php';
        }
        if (!preg_match('/(fpm|httpd|apache|cgi)/i', PHP_BINARY)) {
            $candidates[] = PHP_BINARY;
        }
        $candidates[] = '/opt/homebrew/bin/php';
        $candidates[] = '/usr/local/bin/php';
        $candidates[] = '/usr/bin/php';

        foreach ($candidates as $bin) {
            if (@is_file($bin) && @is_executable($bin)) {
                return $bin;
            }
        }
        return 'php';
    }

    public function setHeader(): void
    {
        $token = checkInput($_GET['token']);
        $token = is_string($token) ? $token : '';
        setCookie(name: 'tokenJWT', value: $token, expires_or_options: time() + 3600, path: "/", domain: '', secure: true, httponly: true);
        msgSuccess(200, "message set");
    }
}
