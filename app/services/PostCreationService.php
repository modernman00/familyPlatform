<?php

declare(strict_types=1);

namespace App\services;

use App\model\Post;
use Exception;
use Src\FileUploader;
use Src\functionality\SubmitPostData;
use Src\functionality\middleware\FileUploadProcess;

/**
 * PostCreationService
 *
 * Extracted from ProfilePage::post() to keep ProfilePage controller focused and testable.
 */
final class PostCreationService
{
    /**
     * Deduplicate byte-identical uploaded files inside a multi-file $_FILES['post_img'] payload.
     *
     * @param array<string, mixed> $files
     * @return array<string, mixed>
     */
    public static function deduplicateUploadedFiles(array $files): array
    {
        if (!isset($files['name']) || !is_array($files['name'])) {
            return $files;
        }

        $count = count($files['name']);
        $seenHashes = [];
        $keptIndices = [];

        for ($i = 0; $i < $count; $i++) {
            $err = $files['error'][$i] ?? UPLOAD_ERR_NO_FILE;
            $tmp = $files['tmp_name'][$i] ?? '';
            if ($err === UPLOAD_ERR_OK && is_string($tmp) && $tmp !== '' && is_file($tmp)) {
                $hash = hash_file('sha256', $tmp);
                if ($hash !== false) {
                    if (isset($seenHashes[$hash])) {
                        continue;
                    }
                    $seenHashes[$hash] = true;
                }
            }
            $keptIndices[] = $i;
        }

        if (count($keptIndices) === $count) {
            return $files;
        }

        $deduped = [];
        foreach ($files as $key => $values) {
            if (!is_array($values)) {
                $deduped[$key] = $values;
                continue;
            }
            $filtered = [];
            foreach ($keptIndices as $idx) {
                if (array_key_exists($idx, $values)) {
                    $filtered[] = $values[$idx];
                }
            }
            $deduped[$key] = $filtered;
        }

        return $deduped;
    }

    /**
     * Validate an external media URL against SSRF (scheme, host, and private/reserved IP ranges).
     */
    private static function isValidExternalMediaUrl(string $url): bool
    {
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }
        $parsed = parse_url($url);
        $scheme = strtolower($parsed['scheme'] ?? '');
        $host = strtolower(trim($parsed['host'] ?? '', '[]'));
        if (!in_array($scheme, ['https', 'http'], true) || $host === '') {
            return false;
        }
        if (in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true)) {
            return false;
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }
        $resolvedIp = gethostbyname($host);
        if ($resolvedIp !== $host && filter_var($resolvedIp, FILTER_VALIDATE_IP) !== false) {
            return filter_var($resolvedIp, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }
        return true;
    }

    public function handlePostRequest(): void
    {
        $tRequestStart = microtime(true);
        try {
            // // header('Content-Type: text/event-stream');
            // // header('Cache-Control: no-cache');
            // $getPost = $this->processPostData();
            // $getPost['profileImg'] = Post::getProfilePicsById($getPost['id']);
            // Insert::submitFormDynamic(table: 'post', field: $getPost); // this send the last post id to the JS frontend

            $rawPostMessage = trim((string)($_POST['postMessage'] ?? ''));
            $cleanMultiLineMessage = \App\services\LinkPreviewService::sanitizePostMessage($rawPostMessage);
            $hasDirectImage = isset($_FILES['post_img']['name'][0]) && !empty($_FILES['post_img']['name'][0]);
            
            // Collect and validate any staged media from PWA Web Share Target
            $sharedTempImages = [];
            if (!empty($_POST['shared_temp_images']) && is_array($_POST['shared_temp_images'])) {
                foreach ($_POST['shared_temp_images'] as $tempName) {
                    $cleanName = basename((string)$tempName);
                    if (preg_match('/^[a-zA-Z0-9_\-\.]+$/', $cleanName)) {
                        $sharedTempImages[] = $cleanName;
                    }
                }
            }
            // Attached family GIF support & SSRF hardening (Dr. Viktor Kovács & Marcus)
            $attachedGif = !empty($_POST['attached_gif_url']) ? trim((string)$_POST['attached_gif_url']) : null;
            if ($attachedGif && strlen($attachedGif) <= 2048) {
                // Allow sovereign ATG brand GIFs or synthesized dynasty GIFs
                if (str_starts_with($attachedGif, '/images/brand/gifs/') || str_starts_with($attachedGif, '/api/atg/gif/')) {
                    $hasGif = true;
                } elseif (self::isValidExternalMediaUrl($attachedGif)) {
                    $hasGif = true;
                } else {
                    $hasGif = false;
                    $attachedGif = null;
                }
            } else {
                $hasGif = false;
                $attachedGif = null;
            }

            // Attached video support & SSRF hardening (Dr. Viktor Kovács & Marcus) - up to max 3 videos
            $rawVideoUrls = [];
            if (!empty($_POST['attached_video_urls'])) {
                if (is_array($_POST['attached_video_urls'])) {
                    $rawVideoUrls = $_POST['attached_video_urls'];
                } elseif (is_string($_POST['attached_video_urls'])) {
                    $decoded = json_decode($_POST['attached_video_urls'], true);
                    if (is_array($decoded)) {
                        $rawVideoUrls = $decoded;
                    } else {
                        $rawVideoUrls = [$_POST['attached_video_urls']];
                    }
                }
            }
            if (!empty($_POST['attached_video_url'])) {
                $rawVideoUrls[] = $_POST['attached_video_url'];
            }

            $validVideos = [];
            $hasVideo = false;
            foreach ($rawVideoUrls as $vidUrl) {
                if (count($validVideos) >= 3) {
                    break;
                }
                if (!is_string($vidUrl)) {
                    continue;
                }
                $trimmedVid = trim($vidUrl);
                if ($trimmedVid === '' || strlen($trimmedVid) > 2048 || in_array($trimmedVid, $validVideos, true)) {
                    continue;
                }

                $isLocalVideo = str_starts_with($trimmedVid, '/resources/videos/posts/') && preg_match('#^/resources/videos/posts/[a-zA-Z0-9_\-\.]+(?:\#t=[0-9.,]+)?$#', $trimmedVid);
                if ($isLocalVideo) {
                    $validVideos[] = $trimmedVid;
                    continue;
                }

                $callerFamCode = trim((string)($_SESSION['famCode'] ?? ($_POST['postFamCode'] ?? '')));
                $ownedHeirloomVideo = self::resolveOwnedHeirloomPostVideo($trimmedVid, $callerFamCode);
                if ($ownedHeirloomVideo !== null) {
                    $validVideos[] = $ownedHeirloomVideo;
                    continue;
                }

                if (self::isValidExternalMediaUrl($trimmedVid)) {
                    $validVideos[] = $trimmedVid;
                }
            }

            if (!empty($validVideos)) {
                $hasVideo = true;
                foreach ($validVideos as $vUrl) {
                    if (!str_contains($cleanMultiLineMessage, $vUrl)) {
                        $cleanMultiLineMessage = !empty($cleanMultiLineMessage)
                            ? $cleanMultiLineMessage . "\n\n" . $vUrl
                            : $vUrl;
                    }
                }
            }

            // "Then & Now" (RFC-0002): exactly two uploaded photos, nothing else attached.
            $isThenNow = ($_POST['then_now'] ?? '') === '1';
            if ($isThenNow) {
                $uploaded = array_filter((array)($_FILES['post_img']['name'] ?? []), fn($n) => (string)$n !== '');
                if (count($uploaded) !== 2) {
                    throw new \Src\Exceptions\ValidationException("Then & Now needs exactly two photos: one Then and one Now.");
                }
                $sharedTempImages = [];
                $attachedGif = null;
                $hasGif = false;
            }

            $hasImage = $hasDirectImage || !empty($sharedTempImages) || $hasGif;
            $hasPoll = !empty($_POST['poll_question']);

            if (empty($cleanMultiLineMessage) && !$hasImage && !$hasPoll && !$hasVideo) {
                throw new \Src\Exceptions\ValidationException("Please add some text, an image, a video, or a poll to your post.");
            }

            // Sovereign Content Safety & Abuse Guardrail Gate (ATG Pod 1 & Marcus SecOps)
            \App\services\ContentSafetyService::assertCleanPayload([
                'post' => $cleanMultiLineMessage,
                'poll question' => isset($_POST['poll_question']) && is_scalar($_POST['poll_question']) ? (string)$_POST['poll_question'] : '',
                'poll option' => isset($_POST['poll_options']) && is_array($_POST['poll_options']) ? $_POST['poll_options'] : [],
                'photo caption' => [
                    isset($_POST['then_label']) && is_scalar($_POST['then_label']) ? (string)$_POST['then_label'] : '',
                    isset($_POST['now_label']) && is_scalar($_POST['now_label']) ? (string)$_POST['now_label'] : '',
                ],
            ], 'feed_post');

            $id = checkInput(data: $_SESSION['id']);
            $userFamCode = (string)($_SESSION['famCode'] ?? '');
            if (empty($userFamCode) && !empty($_POST['postFamCode'])) {
                $userFamCode = trim((string)$_POST['postFamCode']);
            }

            $resolvedFullName = trim(($_SESSION['fName'] ?? '') . ' ' . ($_SESSION['lName'] ?? ''));
            if ($resolvedFullName === '') {
                $pStmt = \Src\Db::connect2()->prepare("SELECT CONCAT(TRIM(COALESCE(firstName, '')), ' ', TRIM(COALESCE(lastName, ''))) as name FROM personal WHERE id = ? LIMIT 1");
                $pStmt->execute([$id]);
                $dbName = trim((string)$pStmt->fetchColumn());
                if ($dbName !== '') {
                    $resolvedFullName = $dbName;
                    $parts = explode(' ', $dbName, 2);
                    $_SESSION['fName'] = $parts[0];
                    $_SESSION['lName'] = $parts[1] ?? '';
                }
            }

            $authorIdStr = is_string($id) ? $id : '';

            // Fast-Response Session Unlock: Release PHP session file lock before media inspection,
            // image optimisation, and DB transactions so concurrent AJAX/video requests never queue.
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }

            // Deduplicate byte-identical uploaded files (skip for Then & Now's explicit 2-slot contract)
            if (!$isThenNow && !empty($_FILES['post_img']) && is_array($_FILES['post_img'])) {
                $_FILES['post_img'] = self::deduplicateUploadedFiles($_FILES['post_img']);
            }

            // Sovereign Media Safety Gate (Option A: Perceptual Hashing & Adult Media Screening)
            if (!empty($_FILES['post_img'])) {
                \App\services\MediaSafetyInspectionService::assertSafeUploads($_FILES['post_img'], 'feed_post');
            }

            // Dual-Lineage Post Audience Scope (All vs. Birth vs. Married vs. Paternal vs. Maternal vs. Household)
            $audienceService = new \App\services\FamilyPostAudienceService();
            $userAudiences = $audienceService->resolveUserAudiences($authorIdStr);
            $rawScope = trim((string)($_POST['target_scope'] ?? ''));
            if (!in_array($rawScope, ['all', 'birth', 'married', 'paternal', 'maternal', 'household', 'maiden'], true)) {
                $rawScope = $userAudiences['default_scope'];
            }
            $explicitCode = ($rawScope !== 'all' && !empty($_POST['target_fam_code']))
                ? trim((string)$_POST['target_fam_code'])
                : null;
            unset(
                $_POST['target_scope'], $_POST['target_fam_code'],
                $_POST['audience_choice'], $_POST['audience_choice_radio'],
                $_REQUEST['target_scope'], $_REQUEST['target_fam_code'],
                $_REQUEST['audience_choice'], $_REQUEST['audience_choice_radio']
            );

            // Read attached 3D Augmented Reality (AR) Emoji upfront for single atomic insert
            $arEmoji = !empty($_POST['ar_emoji']) ? trim((string)$_POST['ar_emoji']) : (!empty($_POST['attached_ar_emoji']) ? trim((string)$_POST['attached_ar_emoji']) : null);
            if ($arEmoji === null && preg_match('/:([a-z0-9_]+_3d):/i', $cleanMultiLineMessage, $m)) {
                $arEmoji = $m[1];
            }
            if ($arEmoji !== null && !preg_match('/^[a-z0-9_]+$/i', $arEmoji)) {
                $arEmoji = null;
            }

            // Read 3D Futuristic Text Stage style slug (RFC-0014)
            $postStyle = \App\dto\PostDto::cleanPostStyle($_POST['post_style'] ?? null)
                ?? \App\dto\PostDto::extractStyleFromMessage($cleanMultiLineMessage);
            unset($_POST['post_style'], $_REQUEST['post_style']);
            if ($postStyle !== null) {
                $cleanMultiLineMessage = \App\dto\PostDto::embedStyleToken($cleanMultiLineMessage, $postStyle);
            } else {
                $cleanMultiLineMessage = \App\dto\PostDto::stripStyleToken($cleanMultiLineMessage);
            }

            $newInput = [
                'id' => $id,
                'fullName' => $resolvedFullName !== '' ? $resolvedFullName : 'Family Member',
                'profileImg' => Post::getProfilePicsById($id) ?: 'avatarM.png',
                'post_time' => milliSeconds(),
                'postFamCode' => $userFamCode,
            ];
            if ($arEmoji !== null) {
                $newInput['ar_emoji'] = $arEmoji;
            }

            $removeKeys = [
                'poll_question', 'poll_options', 'token', '_token', 'csrf_token', 'post_no',
                'attached_gif_url', 'attached_video_url', 'attached_video_urls', 'tagged_user_ids', 'shared_temp_images',
                'then_now', 'then_label', 'now_label', 'reply_to_post',
                'comparison_mode', 'mystery_year', 'then_now_voice_base64',
                'attached_ar_emoji', 'target_scope', 'target_fam_code', 'post_style',
                'audience_choice', 'audience_choice_radio', 'media_meta', 'allow_sharing',
                'submit', 'button',
                'g-recaptcha-response', 'grecaptcharesponse', 'siteKey', 'action',
                'website_hp', 'hp_username', 'hp_email', 'fax_number', 'phone_number_hp', 'company_website_trap'
            ];
            if ($arEmoji === null) {
                $removeKeys[] = 'ar_emoji';
            }

            $pollQuestion = isset($_POST['poll_question']) && is_string($_POST['poll_question'])
                ? htmlspecialchars(trim($_POST['poll_question']), ENT_QUOTES, 'UTF-8')
                : null;
            $pollOptionsRaw = is_array($_POST['poll_options'] ?? null) ? $_POST['poll_options'] : [];
            $rawTaggedInput = $_POST['tagged_user_ids'] ?? [];
            $mediaMeta = \App\classes\VideoParser::normaliseMediaMeta($_POST['media_meta'] ?? null);
            $allowSharing = true;
            if (array_key_exists('allow_sharing', $_POST)) {
                $rawAllow = $_POST['allow_sharing'];
                $allowSharing = !($rawAllow === false || $rawAllow === 0 || $rawAllow === '0' || $rawAllow === 'false' || $rawAllow === 'off');
            }
            if (!$allowSharing) {
                $mediaMeta = is_array($mediaMeta) ? $mediaMeta : [];
                $mediaMeta['allow_sharing'] = false;
            }
            unset(
                $_POST['poll_question'], $_POST['poll_options'], $_POST['tagged_user_ids'],
                $_POST['shared_temp_images'], $_POST['attached_video_urls'], $_POST['media_meta'], $_POST['allow_sharing'],
                $_REQUEST['poll_question'], $_REQUEST['poll_options'], $_REQUEST['tagged_user_ids'],
                $_REQUEST['shared_temp_images'], $_REQUEST['attached_video_urls'], $_REQUEST['media_meta'], $_REQUEST['allow_sharing']
            );

           $result =  SubmitPostData::submitToOneTablenImage(
                table: 'post',
                fileName: 'post_img',
                imgPath: "resources/images/post/",
                sourceFileTable: 'post',
                newInput: $newInput,
                isCaptcha: false,
                removeKeys: $removeKeys,
                optionalFields: [
                    'poll_question', 'poll_options', 'postMessage', 'post_no',
                    'token', '_token', 'csrf_token',
                    'attached_gif_url', 'attached_video_url', 'attached_video_urls', 'tagged_user_ids', 'shared_temp_images',
                    'postFamCode', 'profileImg',
                    'then_now', 'then_label', 'now_label', 'reply_to_post',
                    'comparison_mode', 'mystery_year', 'then_now_voice_base64',
                    'ar_emoji', 'attached_ar_emoji', 'post_style', 'media_meta', 'allow_sharing',
                    'target_scope', 'target_fam_code', 'audience_choice', 'audience_choice_radio'
                ]
            );

    
            if ($result) {
                $_SESSION["LAST_INSERT_ID_POST"] = $result;
                /** @var array<string, mixed> $postUpdates */
                $postUpdates = [];

                // Dual-Lineage Post Audience Assignment (All vs. Birth vs. Married)
                try {
                    $audienceService->assignPostTargets((int)$result, $authorIdStr, $rawScope, $explicitCode);
                } catch (\Throwable $audEx) {
                    error_log('[ProfilePage::post assignPostTargets] ' . $audEx->getMessage());
                }

                $needsExistingPostRow = ($attachedGif && ($hasDirectImage || !empty($sharedTempImages)))
                    || (str_contains($cleanMultiLineMessage, 'http://') || str_contains($cleanMultiLineMessage, 'https://'));
                $existingPostRow = $needsExistingPostRow ? (Post::postByNo($result) ?: []) : [];

                // Promote attached GIF to primary post image if no local image uploaded,
                // or into the next available image slot if local images were uploaded.
                if ($attachedGif) {
                    $targetColumn = null;
                    if (!$hasDirectImage && empty($sharedTempImages)) {
                        $targetColumn = 'post_img0';
                    } else {
                        for ($i = 0; $i < 6; $i++) {
                            if (empty($existingPostRow['post_img' . $i]) && empty($postUpdates['post_img' . $i])) {
                                $targetColumn = 'post_img' . $i;
                                break;
                            }
                        }
                    }
                    if ($targetColumn !== null) {
                        $postUpdates[$targetColumn] = $attachedGif;
                    }
                }

                // Promote linked Google Photos or direct photo/video URLs to native post media (Multi-Media Zero-Storage pipeline)
                // Works both for link-only posts and posts combining uploaded images/GIFs with media links
                if (str_contains($cleanMultiLineMessage, 'http://') || str_contains($cleanMultiLineMessage, 'https://')) {
                    $availableSlots = [];
                    for ($slotIdx = 0; $slotIdx < 6; $slotIdx++) {
                        $col = 'post_img' . $slotIdx;
                        if (empty($existingPostRow[$col]) && empty($postUpdates[$col])) {
                            $availableSlots[] = $col;
                        }
                    }

                    if (!empty($availableSlots)) {
                        $extractedMedia = \App\services\LinkPreviewService::extractPhotoAssetsFromText($cleanMultiLineMessage, count($availableSlots));
                        $mediaSlots = [];
                        foreach ($extractedMedia['images'] as $imgAsset) {
                            if (count($mediaSlots) < count($availableSlots)) {
                                $mediaSlots[] = (string)$imgAsset;
                            }
                        }
                        foreach ($extractedMedia['videos'] as $vidAsset) {
                            if (count($mediaSlots) < count($availableSlots)) {
                                $mediaSlots[] = (string)$vidAsset;
                            }
                        }

                        if (!empty($mediaSlots)) {
                            foreach ($mediaSlots as $idx => $mediaAsset) {
                                $targetCol = $availableSlots[$idx] ?? null;
                                if ($targetCol !== null) {
                                    $postUpdates[$targetCol] = $mediaAsset;
                                }
                            }
                            $cleanMultiLineMessage = $extractedMedia['cleaned_message'];
                        }
                    }
                }

                // Preserve multi-line captions with photo/video links stripped (even if empty, ensure raw media link is not retained)
                if ($postStyle !== null) {
                    $cleanMultiLineMessage = \App\dto\PostDto::embedStyleToken($cleanMultiLineMessage, $postStyle);
                }
                $postUpdates['postMessage'] = $cleanMultiLineMessage;

                // Promote staged media from PWA Web Share Target into persistent storage
                if (!empty($sharedTempImages)) {
                    $tempBaseDir = realpath(__DIR__ . '/../../../resources/images/post') . '/temp';
                    $postBaseDir = realpath(__DIR__ . '/../../../resources/images/post');
                    $videoBaseDir = __DIR__ . '/../../../resources/videos/posts';
                    if (!is_dir($videoBaseDir)) {
                        @mkdir($videoBaseDir, 0755, true);
                    }
                    $videoBaseReal = realpath($videoBaseDir) ?: $videoBaseDir;

                    $imgIndex = 0;
                    $promotedVideoUrls = [];
                    foreach ($sharedTempImages as $tempFile) {
                        $srcPath = rtrim($tempBaseDir, '/') . '/' . $tempFile;
                        if (!file_exists($srcPath)) {
                            continue;
                        }
                        $tempExt = strtolower(pathinfo($tempFile, PATHINFO_EXTENSION));
                        if (in_array($tempExt, ['mp4', 'webm', 'mov', 'ogg'], true)) {
                            $videoDest = rtrim($videoBaseReal, '/') . '/' . $tempFile;
                            if (@rename($srcPath, $videoDest) || @copy($srcPath, $videoDest)) {
                                @unlink($srcPath); // nosemgrep: php.lang.security.unlink-use.unlink-use
                                $promotedVideoUrls[] = '/resources/videos/posts/' . $tempFile;
                            }
                            continue;
                        }

                        if ($imgIndex >= 6 || !is_string($postBaseDir)) {
                            continue;
                        }
                        $destPath = rtrim($postBaseDir, '/') . '/' . $tempFile;
                        if (rename($srcPath, $destPath) || copy($srcPath, $destPath)) {
                            @unlink($srcPath); // nosemgrep: php.lang.security.unlink-use.unlink-use
                            if (in_array($tempExt, ['jpg', 'jpeg', 'png', 'webp', 'heic', 'heif'], true)) {
                                try {
                                    $finalDest = FileUploader::finaliseImage($destPath, $tempExt);
                                    $tempFile = basename($finalDest);
                                } catch (\Throwable $finalEx) {
                                    error_log('[ProfilePage PWA share] FileUploader finaliseImage fallback: ' . $finalEx->getMessage());
                                }
                            }
                            $postUpdates['post_img' . $imgIndex] = $tempFile;
                            $imgIndex++;
                        }
                    }

                    if (!empty($promotedVideoUrls)) {
                        $currentMsg = trim((string)($postUpdates['postMessage']));
                        foreach ($promotedVideoUrls as $vUrl) {
                            if (!str_contains($currentMsg, $vUrl)) {
                                $currentMsg = $currentMsg !== '' ? ($currentMsg . "\n\n" . $vUrl) : $vUrl;
                            }
                        }
                        $postUpdates['postMessage'] = $currentMsg;
                    }
                    unset($_SESSION['pwa_shared_target']);
                }

                if ($isThenNow) {
                    try {
                        $replyTo = (int)($_POST['reply_to_post'] ?? 0);
                        $compMode = \App\model\PostComparison::cleanMode($_POST['comparison_mode'] ?? 'classic');
                        $rawMystery = $_POST['mystery_year'] ?? '';
                        $mysteryYear = !empty($rawMystery);
                        $linked = \App\model\PostComparison::createForPost(
                            (int)$result,
                            \App\model\PostComparison::cleanLabel($_POST['then_label'] ?? ''),
                            \App\model\PostComparison::cleanLabel($_POST['now_label'] ?? ''),
                            $replyTo > 0 ? $replyTo : null,
                            $compMode,
                            $mysteryYear,
                            deferVse: true
                        );

                        // Optional 15-second Then & Now Voice Reflection keepsake
                        $rawVoiceBase64 = isset($_POST['then_now_voice_base64']) ? trim((string)$_POST['then_now_voice_base64']) : '';
                        if ($rawVoiceBase64 !== '') {
                            $dataPart = str_contains($rawVoiceBase64, ',') ? explode(',', $rawVoiceBase64, 2)[1] : $rawVoiceBase64;
                            $audioBytes = base64_decode($dataPart, true);
                            if (is_string($audioBytes) && strlen($audioBytes) > 0 && strlen($audioBytes) <= 5 * 1024 * 1024) {
                                $allowedVoiceMimes = [
                                    'audio/mpeg' => 'mp3',
                                    'audio/mp3' => 'mp3',
                                    'audio/ogg' => 'ogg',
                                    'application/ogg' => 'ogg',
                                    'audio/wav' => 'wav',
                                    'audio/x-wav' => 'wav',
                                    'audio/mp4' => 'm4a',
                                    'video/mp4' => 'm4a',
                                    'audio/x-m4a' => 'm4a',
                                    'audio/webm' => 'webm',
                                    'video/webm' => 'webm',
                                ];
                                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                                $detectedMime = $finfo !== false ? finfo_buffer($finfo, $audioBytes) : false;
                                $ext = null;
                                if (is_string($detectedMime) && isset($allowedVoiceMimes[$detectedMime])) {
                                    $ext = $allowedVoiceMimes[$detectedMime];
                                } elseif (
                                    str_starts_with($audioBytes, 'RIFF') ||
                                    str_starts_with($audioBytes, 'ID3') ||
                                    str_starts_with($audioBytes, 'OggS') ||
                                    str_starts_with($audioBytes, "\x1A\x45\xDF\xA3")
                                ) {
                                    $ext = 'webm';
                                }
                                if ($ext !== null) {
                                    $voiceDir = dirname(__DIR__, 3) . '/public/resources/audio/voice_capsules';
                                    if (!is_dir($voiceDir)) {
                                        mkdir($voiceDir, 0755, true);
                                    }
                                    $voiceFilename = 'tn_vc_' . (int)$result . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
                                    $voicePath = $voiceDir . '/' . basename($voiceFilename);
                                    // nosemgrep: php.lang.security.injection.tainted-filename.tainted-filename
                                    if (file_put_contents($voicePath, $audioBytes) !== false) {
                                        $postUpdates['voice_capsule_url'] = '/resources/audio/voice_capsules/' . $voiceFilename;
                                    }
                                }
                            }
                        }

                        error_log((string)json_encode(['event' => 'then_now.created', 'post_no' => (int)$result, 'user_id' => is_string($id) ? $id : '', 'linked' => $linked, 'is_reply' => $replyTo > 0, 'mode' => $compMode, 'mystery_year' => $mysteryYear]));
                    } catch (\Throwable $th) {
                        error_log('[ProfilePage::post then_now] ' . $th->getMessage());
                    }
                }

                // Handle Poll Data (captured before SubmitPostData sanitisation)
                $pollOptions = [];
                foreach ($pollOptionsRaw as $opt) {
                    if (!is_string($opt) && !is_numeric($opt)) {
                        continue;
                    }
                    $cleanOpt = htmlspecialchars(trim((string)$opt), ENT_QUOTES, 'UTF-8');
                    if (!empty($cleanOpt)) {
                        $pollOptions[] = $cleanOpt;
                    }
                }
                
                if (!empty($pollQuestion) && count($pollOptions) >= 2) {
                    \App\model\PollData::createPoll((int)$result, $pollQuestion, $pollOptions);
                }

                if (empty($mediaMeta['aspect_ratio'])) {
                    try {
                        $fbCandidates = is_array($mediaSlots ?? null) ? $mediaSlots : [];
                        if ($cleanMultiLineMessage !== '') {
                            foreach (\App\classes\VideoParser::extractAllVideosFromText($cleanMultiLineMessage, 3) as $parsedVid) {
                                if (!empty($parsedVid['originalUrl'])) {
                                    $fbCandidates[] = (string)$parsedVid['originalUrl'];
                                }
                            }
                        }
                        foreach ($fbCandidates as $candUrl) {
                            $parsedCand = \App\classes\VideoParser::parseVideoUrl((string)$candUrl);
                            if ($parsedCand && $parsedCand['type'] === 'facebook' && !isset($parsedCand['aspect_ratio'])) {
                                $resolvedRatio = \App\services\LinkPreviewService::resolveFacebookVideoAspectRatio((string)$candUrl);
                                if ($resolvedRatio !== null) {
                                    $mediaMeta = is_array($mediaMeta) ? $mediaMeta : [];
                                    $mediaMeta['aspect_ratio'] = $resolvedRatio;
                                    break;
                                }
                            } elseif ($parsedCand && $parsedCand['type'] === 'youtube') {
                                $resolvedRatio = $parsedCand['aspect_ratio'] ?? \App\services\LinkPreviewService::resolveYoutubeVideoAspectRatio((string)$candUrl);
                                if ($resolvedRatio !== null) {
                                    $mediaMeta = is_array($mediaMeta) ? $mediaMeta : [];
                                    $mediaMeta['aspect_ratio'] = $resolvedRatio;
                                    break;
                                }
                            }
                        }
                    } catch (\Throwable $fbRatioErr) {
                        error_log('[ProfilePage::post fb_aspect_ratio] ' . $fbRatioErr->getMessage());
                    }
                }

                if ($mediaMeta !== null) {
                    $encodedMeta = json_encode($mediaMeta, JSON_UNESCAPED_SLASHES);
                    if (is_string($encodedMeta)) {
                        $postUpdates['media_meta'] = $encodedMeta;
                    }
                }

                // Batch all accumulated post column updates + published status in a single SQL round-trip
                $postUpdates['post_status'] = 'published';
                $setClauses = [];
                $setValues = [];
                foreach ($postUpdates as $col => $val) {
                    \Src\Update::assertValidIdentifier($col, 'post column');
                    $setClauses[] = "{$col} = ?";
                    $setValues[] = $val;
                }
                $setValues[] = (int)$result;
                $batchSql = sprintf('UPDATE post SET %s WHERE post_no = ?', implode(', ', $setClauses));
                \Src\Db::connect2()->prepare($batchSql)->execute($setValues);

                // Strip EXIF / GPS metadata from images if authored by a child account
                $isChildAccount = !empty($_SESSION['is_child_account']) || 
                    (!empty($_SESSION['adulthood_status']) && in_array($_SESSION['adulthood_status'], ['minor_supervised', 'minor_teen'], true));
                if ($isChildAccount) {
                    $postBaseDir = realpath(__DIR__ . '/../../../resources/images/post');
                    if ($postBaseDir) {
                        $postRow = Post::postByNo($result);
                        for ($k = 0; $k < 6; $k++) {
                            $colName = 'post_img' . $k;
                            if (!empty($postRow[$colName])) {
                                $filePath = $postBaseDir . '/' . basename((string)$postRow[$colName]);
                                if (file_exists($filePath)) {
                                    \App\services\ChildAccountService::stripExifMetadata($filePath);
                                }
                            }
                        }
                    }
                }

                // Synchronise family hashtags & memory pills
                try {
                    $famCode = (string)($_SESSION['famCode'] ?? '');
                    $authorIdStr = is_string($id) ? $id : (string)($_SESSION['id'] ?? '');
                    \App\services\HashtagService::syncHashtags(
                        $famCode,
                        'post',
                        (string)$result,
                        $authorIdStr,
                        (string)$cleanMultiLineMessage
                    );
                } catch (\Throwable $th) {
                    error_log('[ProfilePage::post hashtags] ' . $th->getMessage());
                }

                // Synchronise tagged family members
                $postTags = [];
                try {
                    $famCode = (string)($_SESSION['famCode'] ?? '');
                    $authorIdStr = is_string($id) ? $id : (string)($_SESSION['id'] ?? '');
                    $rawTagged = $rawTaggedInput;
                    if (is_string($rawTagged)) {
                        $rawTagged = json_decode($rawTagged, true) ?: [$rawTagged];
                    }
                    if (!is_array($rawTagged)) {
                        $rawTagged = [];
                    }

                    // Autonomous @Mention Auto-Detection (ATG & Silas Contrarian Gate)
                    // If author typed "@First Last" in the post body, resolve and merge tagged user IDs
                    if ($famCode !== '' && !empty($cleanMultiLineMessage) && str_contains($cleanMultiLineMessage, '@')) {
                        $members = \App\model\AllMembersData::AllMembersEmailByFamCode($famCode, $authorIdStr);
                        if (!empty($members)) {
                            $extractedIds = \App\services\CommentThreadService::extractMentionedIds($cleanMultiLineMessage, $members, $authorIdStr);
                            if (!empty($extractedIds)) {
                                $rawTagged = array_merge($rawTagged, $extractedIds);
                            }
                        }
                    }

                    if (!empty($rawTagged)) {
                        $cleanTaggedIds = array_values(array_unique(array_filter(array_map('strval', $rawTagged))));
                        if (!empty($cleanTaggedIds)) {
                            $postTags = \App\controller\members\TagController::syncPostTags(
                                (int)$result,
                                $authorIdStr,
                                $cleanTaggedIds,
                                $famCode
                            );
                        }
                    }
                } catch (\Throwable $tagEx) {
                    error_log('[ProfilePage::post tags] ' . $tagEx->getMessage());
                }

                // Return the fully hydrated post DTO (not just the raw row) so the composer
                // unshifts the complete post with native video players, high-res photos, and proxied streams.
                $repo = new \App\repository\FeedRepository();
                $authorUserId = is_string($id) ? $id : (string)($_SESSION['id'] ?? '');
                $postDto = $repo->getPostByNo((int)$result, $authorUserId);
                $newPost = $postDto ? $postDto->toArray() : Post::postByNo($result);

                // Filter out internal database timestamps to prevent data leakage
                $newPost = array_diff_key($newPost, array_flip([
                    'likes_updated_at',
                    'date_updated',
                    'date_deleted'
                ]));
                $newPost['ar_emoji'] = $arEmoji ?: ($newPost['ar_emoji'] ?? null);
                $newPost['post_style'] = $postStyle ?: ($newPost['post_style'] ?? null);
                $newPost['allow_sharing'] = $allowSharing;
                if (empty($newPost['link_preview'])) {
                    if (
                        !empty($extractedMedia['preview'])
                        && empty($newPost['images'])
                        && empty($newPost['videos'])
                        && empty($newPost['video'])
                        && empty($extractedMedia['preview']['is_google_photo'])
                        && empty($extractedMedia['preview']['is_photo_link'])
                    ) {
                        $newPost['link_preview'] = $extractedMedia['preview'];
                    } elseif (
                        empty($newPost['images'])
                        && empty($newPost['videos'])
                        && empty($newPost['video'])
                        && (str_contains($cleanMultiLineMessage, 'http://') || str_contains($cleanMultiLineMessage, 'https://'))
                    ) {
                        $newPost['link_preview'] = \App\services\LinkPreviewService::getPreviewForPostText($cleanMultiLineMessage);
                    }
                }
                $newPost['comparison'] = \App\model\PostComparison::getForPosts([(int)$result])[(int)$result] ?? null;
                $newPost['post_tags'] = !empty($postTags) ? $postTags : \App\controller\members\TagController::getPostTags((int)$result);

                $prepDuration = round((microtime(true) - $tRequestStart) * 1000, 2);
                if (!headers_sent()) {
                    header("Server-Timing: prep;dur={$prepDuration};desc=\"Post Insertion & Staging\"");
                }

                $jsonPayload = json_encode([
                    'message' => $newPost,
                    'token'   => null,
                    'status'  => 'success',
                ], JSON_UNESCAPED_SLASHES);

                if (isTestEnv()) {
                    $GLOBALS['__testResponse'] = [
                        'code' => 200,
                        'message' => $newPost,
                        'token' => null,
                        'status' => 'success',
                    ];
                }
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

                // Fast-Response Decoupling: Release PHP session lock immediately so concurrent
                // requests/navigation unblock without waiting for background tasks.
                if (session_status() === PHP_SESSION_ACTIVE) {
                    session_write_close();
                }

                if (php_sapi_name() !== 'cli') {
                    while (ob_get_level() > 0) {
                        ob_end_flush();
                    }
                    flush();

                    if (function_exists('fastcgi_finish_request')) {
                        fastcgi_finish_request();
                    }
                }
                ignore_user_abort(true);

                // ── BACKGROUND POST-RESPONSE PIPELINE (Track 1 Decoupled Execution) ──
                // Under Apache mpm_prefork (mod_php), fastcgi_finish_request() is unavailable and
                // inline post-response execution holds the HTTP connection open for 15-24s (SMTP + video cache).
                // Spawning a detached CLI worker guarantees ~150ms HTTP completion.
                $workerScript = realpath(__DIR__ . '/../../../scripts/post_background_worker.php');
                if (!isTestEnv() && $workerScript && is_file($workerScript) && function_exists('exec')) {
                    $phpCli = self::resolvePhpCliBinary();
                    $cmd = sprintf(
                        '%s %s %d > /dev/null 2>&1 &',
                        escapeshellarg($phpCli),
                        escapeshellarg($workerScript),
                        (int)$result
                    );
                    @exec($cmd);
                    error_log(sprintf(
                        '[ProfilePage::post] Post #%d saved in %0.1fms (Detached background worker spawned).',
                        (int)$result,
                        $prepDuration
                    ));
                    return;
                }

                // Fallback inline pipeline (used in test suites or environments where exec is disabled)
                // Step 1: Pusher real-time broadcast to active family members (~150ms)
                $tPusherStart = microtime(true);
                try {
                    \App\controller\members\PostMessage::getNewPostPusher($result);
                } catch (\Throwable $th) {
                    error_log('[PostMessage::getNewPostPusher background] ' . $th->getMessage());
                }
                $pusherDuration = round((microtime(true) - $tPusherStart) * 1000, 2);

                // Step 2: Visual Supremacy Engine & External Video SSD Cache
                $tVseStart = microtime(true);
                try {
                    $postBaseDir = realpath(__DIR__ . '/../../../resources/images/post');
                    $postRecord = Post::postByNo($result);
                    for ($i = 0; $i < 6; $i++) {
                        $imgCol = 'post_img' . $i;
                        $imgVal = trim((string)($postRecord[$imgCol] ?? ''));
                        if ($imgVal === '') {
                            continue;
                        }
                        if (!str_starts_with($imgVal, 'http://') && !str_starts_with($imgVal, 'https://')) {
                            if ($postBaseDir && is_dir($postBaseDir) && !str_starts_with($imgVal, '/resources/videos/')) {
                                $localImagePath = rtrim($postBaseDir, '/\\') . DIRECTORY_SEPARATOR . basename($imgVal);
                                if (file_exists($localImagePath) && is_file($localImagePath)) {
                                    \App\services\VisualSupremacyService::processInPlace($localImagePath);
                                }
                            }
                        } elseif (str_contains($imgVal, 'googleusercontent.com') && preg_match('/=(?:m18|m22|m37|dv)/i', $imgVal)) {
                            \App\services\LinkPreviewService::cacheExternalVideoLocally($imgVal);
                        }
                    }
                    $rawPostMsg = (string)($postRecord['postMessage'] ?? '');
                    if ($rawPostMsg !== '' && (str_contains($rawPostMsg, 'http://') || str_contains($rawPostMsg, 'https://'))) {
                        $bgAssets = \App\services\LinkPreviewService::extractPhotoAssetsFromText($rawPostMsg, 6);
                        foreach ($bgAssets['videos'] as $extVidUrl) {
                            \App\services\LinkPreviewService::cacheExternalVideoLocally((string)$extVidUrl);
                        }
                    }
                } catch (\Throwable $e) {
                    error_log('[VisualSupremacyService::post background] ' . $e->getMessage());
                }
                $vseDuration = round((microtime(true) - $tVseStart) * 1000, 2);

                // Step 3: Outbound Email Fan-out (SMTP loop to all family members)
                $tEmailStart = microtime(true);
                try {
                    \App\controller\members\PostMessage::getNewPostAndEmail($result);
                } catch (\Throwable $th) {
                    error_log('[PostMessage::getNewPostAndEmail background] ' . $th->getMessage());
                }
                $emailDuration = round((microtime(true) - $tEmailStart) * 1000, 2);

                $totalBgDuration = round((microtime(true) - $tRequestStart) * 1000, 2);
                error_log(sprintf(
                    '[ProfilePage::post] Post #%d saved in %0.1fms. Background: Pusher %0.1fms, VSE %0.1fms, Email %0.1fms (Total: %0.1fms)',
                    (int)$result,
                    $prepDuration,
                    $pusherDuration,
                    $vseDuration,
                    $emailDuration,
                    $totalBgDuration
                ));
            }

        } catch (\Throwable $th) {
            showError($th);
        }
    }

    /**
     * Validate a Living Motion video URL against the caller's family and promote it into permanent post video storage.
     */
    public static function resolveOwnedHeirloomPostVideo(string $trimmedVid, string $famCode, ?\PDO $pdo = null, ?string $rootDir = null): ?string
    {
        if (preg_match('#^/public/uploads/heirloom-videos/(lm_[a-f0-9]{12,64})(?:_story)?\.(mp4|webm)$#i', $trimmedVid, $m) !== 1) {
            return null;
        }
        $cleanFam = trim($famCode);
        if ($cleanFam === '') {
            return null;
        }

        $jobId = strtolower($m[1]);
        $ext = strtolower($m[2]) === 'webm' ? 'webm' : 'mp4';

        try {
            $db = $pdo ?? \Src\Db::connect2();
            $stmt = $db->prepare(
                'SELECT 1 FROM family_living_motion_jobs WHERE fam_code = ? AND (video_url = ? OR job_id = ?) LIMIT 1'
            );
            $stmt->execute([$cleanFam, $trimmedVid, $jobId]);
            if ($stmt->fetchColumn() === false) {
                return null;
            }
        } catch (\Throwable) {
            return null;
        }

        $baseRoot = $rootDir !== null ? rtrim($rootDir, '/\\') : dirname(__DIR__, 2);
        $expectedDir = realpath($baseRoot . '/public/uploads/heirloom-videos');
        $srcFile = realpath($baseRoot . $trimmedVid);
        if ($expectedDir === false || $srcFile === false || !str_starts_with($srcFile, $expectedDir . DIRECTORY_SEPARATOR) || !is_file($srcFile)) {
            return null;
        }

        $videoPostsDir = $baseRoot . '/resources/videos/posts';
        if (!is_dir($videoPostsDir) && !@mkdir($videoPostsDir, 0755, true) && !is_dir($videoPostsDir)) {
            return null;
        }
        $destName = 'heirloom_' . bin2hex(random_bytes(10)) . '.' . $ext;
        if (!@copy($srcFile, $videoPostsDir . '/' . $destName)) {
            return null;
        }

        return '/resources/videos/posts/' . $destName;
    }

    private static function resolvePhpCliBinary(): string
    {
        if (defined('PHP_BINARY') && !str_contains(PHP_BINARY, 'fpm')) {
            return PHP_BINARY;
        }
        $candidates = ['/opt/homebrew/bin/php', '/usr/local/bin/php', '/usr/bin/php'];
        foreach ($candidates as $bin) {
            if (is_executable($bin)) {
                return $bin;
            }
        }
        return 'php';
    }
}
