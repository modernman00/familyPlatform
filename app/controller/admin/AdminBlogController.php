<?php
declare(strict_types=1);

namespace App\controller\admin;

use App\classes\Insert;
use App\controller\BaseController;
use Src\CheckToken;
use Src\Utility;
use Src\FileUploader;
use Src\Exceptions\ValidationException;

final class AdminBlogController extends BaseController
{
    public function __construct()
    {
        parent::__construct();
        \App\middleware\SuperAdminGuard::assertSuperAdmin();
    }

    public function create(): void
    {
        try {
            parent::viewWithCsp('admin/blog/create');
        } catch (\Throwable $th) {
            Utility::showError($th);
        }
    }

    public function store(): void
    {
        try {
            // CSRF check
            CheckToken::tokenCheck();

            $title = filter_input(INPUT_POST, 'title', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
            $summary = filter_input(INPUT_POST, 'summary', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
            $content = $_POST['content'] ?? ''; // rich text, we rely on Quill.js + strict frontend/backend config.
            $status = filter_input(INPUT_POST, 'status', FILTER_SANITIZE_FULL_SPECIAL_CHARS) ?? 'draft';
            
            if (empty($title) || empty($content)) {
                throw new ValidationException("Title and content are required.");
            }

            // Slug generation
            $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $title), '-'));
            $slug .= '-' . substr(uniqid(), -4); // Ensure uniqueness

            $coverImage = null;
            if (!empty($_FILES['cover_image']) && $_FILES['cover_image']['error'] !== UPLOAD_ERR_NO_FILE) {
                // Fixed, application-relative upload directory - no request data
                // is involved in this path.
                $docRoot = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 3);
                $targetDir = rtrim($docRoot, '/') . '/public/images/blogs/';
                if (!is_dir($targetDir)) {
                    mkdir($targetDir, 0755, true);
                }
                
                $uploadResult = FileUploader::fileUploadSingle($targetDir, 'cover_image');
                $coverImage = '/public/images/blogs/' . $uploadResult['fileName'];
            }

            $insertData = [
                'title' => $title,
                'slug' => $slug,
                'summary' => $summary,
                'content' => $content,
                'author_id' => $_SESSION['id'],
                'cover_image' => $coverImage,
                'status' => $status
            ];

            $result = Insert::submitFormDynamic('blogs', $insertData);

            if ($result) {
                // Check if we need to queue for social media
                if ($status === 'published') {
                    $platforms = [];
                    if (filter_input(INPUT_POST, 'post_facebook', FILTER_VALIDATE_BOOLEAN)) $platforms[] = 'facebook';
                    if (filter_input(INPUT_POST, 'post_instagram', FILTER_VALIDATE_BOOLEAN)) $platforms[] = 'instagram';
                    if (filter_input(INPUT_POST, 'post_linkedin', FILTER_VALIDATE_BOOLEAN)) $platforms[] = 'linkedin';

                    if (!empty($platforms)) {
                        $appUrl = getenv('APP_URL') ?: 'https://familyplatform.test';
                        $blogUrl = rtrim($appUrl, '/') . '/blog/' . $slug;
                        
                        // Calculate allowed words for the summary to keep the total message <= 90 words
                        $titleWords = count(preg_split('/\s+/', $title) ?: []);
                        $footerWords = count(preg_split('/\s+/', "\n\nRead more here: " . $blogUrl) ?: []);
                        
                        $allowedSummaryWords = 90 - $titleWords - $footerWords;
                        if ($allowedSummaryWords < 10) {
                            $allowedSummaryWords = 10; // Fallback just in case title is ridiculously long
                        }
                        
                        $summaryWords = preg_split('/\s+/', trim((string) $summary)) ?: [];
                        if (count($summaryWords) > $allowedSummaryWords) {
                            $summary = implode(' ', array_slice($summaryWords, 0, $allowedSummaryWords)) . '...';
                        }

                        // Construct the message
                        $message = $title . "\n\n" . $summary . "\n\nRead more here: " . $blogUrl;
                        $fullImageUrl = $coverImage ? rtrim($appUrl, '/') . $coverImage : null;
                        
                        $queueFile = BASE_PATH . '/storage/social_queue.json';
                        if (!is_dir(dirname($queueFile))) {
                            mkdir(dirname($queueFile), 0755, true);
                        }

                        $lockPath = sys_get_temp_dir() . '/familyplatform-social-cron.lock';
                        $lockHandle = fopen($lockPath, 'c');
                        if ($lockHandle !== false && flock($lockHandle, LOCK_EX)) {
                            try {
                                $queueData = [];
                                if (file_exists($queueFile)) {
                                    $queueData = json_decode(file_get_contents($queueFile) ?: '[]', true) ?? [];
                                    if (!is_array($queueData)) {
                                        $queueData = [];
                                    }
                                }

                                $queueData[] = [
                                    'message' => $message,
                                    'image_url' => $fullImageUrl,
                                    'platforms' => $platforms,
                                    'queued_at' => time()
                                ];

                                file_put_contents($queueFile, json_encode($queueData));
                            } finally {
                                flock($lockHandle, LOCK_UN);
                                fclose($lockHandle);
                            }
                        } else {
                            if (is_resource($lockHandle)) {
                                fclose($lockHandle);
                            }
                            throw new \RuntimeException('Could not acquire social queue lock.');
                        }
                    }
                }

                // Send JSON response for JS handler
                Utility::msgSuccess(200, "Blog published successfully!", ["slug" => $slug]);
            } else {
                throw new \Exception("Failed to save blog to database.");
            }
        } catch (\Throwable $th) {
            Utility::msgException(400, $th->getMessage());
        }
    }

    public function generateAi(): void
    {
        try {
            CheckToken::tokenCheck();
            $topic = trim((string) ($_POST['topic'] ?? ''));
            $tone = trim((string) ($_POST['tone'] ?? 'warm, inspiring, and family-focused'));

            if ($topic === '') {
                throw new ValidationException("Please provide a topic or idea for the story.");
            }

            $draft = \App\services\AIService::generateBlogDraft($topic, $tone);

            Utility::msgSuccess(200, "Draft generated successfully", $draft);
        } catch (\Throwable $th) {
            Utility::msgException(400, $th->getMessage());
        }
    }

    public function summarizeAi(): void
    {
        try {
            CheckToken::tokenCheck();
            $content = (string) ($_POST['content'] ?? '');

            if (trim($content) === '') {
                throw new ValidationException("Content cannot be empty to summarize.");
            }

            $summary = \App\services\AIService::summarizeBlog($content);

            Utility::msgSuccess(200, "Summary generated successfully", ['summary' => $summary]);
        } catch (\Throwable $th) {
            Utility::msgException(400, $th->getMessage());
        }
    }
}
