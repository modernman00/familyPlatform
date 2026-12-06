<?php
declare(strict_types=1);

namespace App\model;

use Src\Select;
use Src\SelectFn;
use Src\Update;

final class BlogData extends Select
{
    /**
     * Curated blog hero covers mapped by basename.
     *
     * @var array<string, string>
     */
    private const CURATED_COVERS = [
        'family_history.jpg'      => '/public/images/blog/family_history.jpg',
        'family_reunion.jpg'      => '/public/images/blog/family_reunion.jpg',
        'time_capsule.jpg'        => '/public/images/blog/time_capsule.jpg',
        'grandparents_trivia.jpg' => '/public/images/blog/grandparents_trivia.jpg',
        'family_recipes.jpg'      => '/public/images/blog/family_recipes.jpg',
        'family_roundtable.jpg'   => '/public/images/blog/family_roundtable.jpg',
    ];

    /**
     * Resolve a valid, distinct cover image URL for a blog post.
     *
     * Handles legacy bare filenames (e.g. "family_history.jpg"), root-relative
     * paths, external HTTPS URLs, category/title matches, and deterministic
     * distinct fallbacks so articles never collapse onto a single placeholder.
     *
     * @param array<string, mixed> $blog
     */
    public static function resolveCoverImageUrl(array $blog, string $appBase): string
    {
        $base = rtrim($appBase, '/');
        $rootDir = dirname(__DIR__, 2);
        $raw = trim((string)($blog['cover_image'] ?? ''));

        if ($raw !== '' && !in_array(strtolower(basename($raw)), ['og-invite.jpg', 'og-invite-rich.jpg', 'og-invite-legacy.jpg', 'og-invite-backup.jpg'], true)) {
            if (str_starts_with($raw, 'http://') || str_starts_with($raw, 'https://')) {
                return $raw;
            }

            $baseName = basename($raw);
            if (isset(self::CURATED_COVERS[$baseName])) {
                $mapped = self::CURATED_COVERS[$baseName];
                if (is_file($rootDir . $mapped)) {
                    return $base . $mapped;
                }
            }

            $rel = '/' . ltrim($raw, '/');
            if (is_file($rootDir . $rel)) {
                return $base . $rel;
            }
        }

        $haystack = strtolower(trim((string)($blog['category'] ?? '') . ' ' . (string)($blog['title'] ?? '')));
        $categoryKeywords = [
            'family_reunion.jpg'      => ['reunion', 'gathering', 'choreography'],
            'grandparents_trivia.jpg' => ['grandparent', 'elder', 'trivia', 'storytelling'],
            'time_capsule.jpg'        => ['capsule', 'keepsake', 'parent', 'birthday'],
            'family_recipes.jpg'      => ['recipe', 'cookbook', 'tradition', 'kitchen'],
            'family_roundtable.jpg'   => ['council', 'governance', 'roundtable'],
            'family_history.jpg'      => ['history', 'heritage', 'lineage', 'kinship', 'oral', 'archive'],
        ];
        foreach ($categoryKeywords as $file => $keywords) {
            foreach ($keywords as $kw) {
                if ($haystack !== '' && str_contains($haystack, $kw)) {
                    $mapped = self::CURATED_COVERS[$file];
                    if (is_file($rootDir . $mapped)) {
                        return $base . $mapped;
                    }
                }
            }
        }

        $available = [];
        foreach (self::CURATED_COVERS as $path) {
            if (is_file($rootDir . $path)) {
                $available[] = $path;
            }
        }
        if ($available !== []) {
            $seed = (string)($blog['slug'] ?? $blog['id'] ?? $blog['title'] ?? '0');
            $idx = abs(crc32($seed)) % count($available);
            return $base . $available[$idx];
        }

        return $base . '/public/img/og-invite.jpg';
    }
    /**
     * Retrieve all published blogs
     *
     * @return array<int, mixed>
     */
    public static function getAllPublishedBlogs(): array
    {
        $query = "SELECT blogs.*, personal.firstName, personal.lastName 
                  FROM blogs 
                  LEFT JOIN personal ON blogs.author_id = personal.id 
                  WHERE blogs.status = 'published' 
                  ORDER BY blogs.created_at DESC";
        return parent::selectFn2(query: $query, bind: []);
    }

    /**
     * Retrieve a specific published blog by its slug
     *
     * @return array<string, mixed>
     */
    public static function getPublishedBlogBySlug(string $slug): array
    {
        $query = "SELECT blogs.*, personal.firstName, personal.lastName 
                  FROM blogs 
                  LEFT JOIN personal ON blogs.author_id = personal.id 
                  WHERE blogs.status = 'published' AND blogs.slug = ? 
                  LIMIT 1";
        $result = parent::selectFn2(query: $query, bind: [$slug]);
        return $result[0] ?? [];
    }

    /**
     * Retrieve recent published blogs excluding the current one
     *
     * @param string $excludeSlug
     * @return array<int, mixed>
     */
    public static function getRecentPublishedBlogs(string $excludeSlug): array
    {
        $query = "SELECT blogs.*, personal.firstName, personal.lastName 
                  FROM blogs 
                  LEFT JOIN personal ON blogs.author_id = personal.id 
                  WHERE blogs.status = 'published' AND blogs.slug != ? 
                  ORDER BY blogs.created_at DESC 
                  LIMIT 3";
        return parent::selectFn2(query: $query, bind: [$excludeSlug]);
    }

    /**
     * Retrieve the latest published blogs for the public landing page
     *
     * @param int $limit
     * @return array<int, mixed>
     */
    public static function getLatestPublishedBlogs(int $limit = 3): array
    {
        $limitInt = max(1, min(10, $limit));
        $query = "SELECT blogs.*, personal.firstName, personal.lastName 
                  FROM blogs 
                  LEFT JOIN personal ON blogs.author_id = personal.id 
                  WHERE blogs.status = 'published' 
                  ORDER BY blogs.created_at DESC 
                  LIMIT 3";
        return parent::selectFn2(query: $query, bind: []);
    }

    /**
     * Retrieve a specific blog by its ID (for admin editing)
     *
     * @return array<string, mixed>
     */
    public static function getBlogById(int|string $id): array
    {
        return SelectFn::selectOneRow('blogs', 'id', (string)$id) ?? [];
    }

    /**
     * Increment view count atomically with session debouncing
     *
     * @param int $blogId
     */
    public static function incrementViews(int $blogId): void
    {
        if ($blogId <= 0) {
            return;
        }
        try {
            $pdo = \Src\Db::connect2();
            $stmt = $pdo->prepare("UPDATE blogs SET views = views + 1 WHERE id = ?");
            $stmt->execute([$blogId]);
        } catch (\Throwable $e) {
            error_log('Failed to increment FamilyPlatform blog view: ' . $e->getMessage());
        }
    }

    /**
     * Retrieve all blogs (drafts and published) for the admin panel
     *
     * @return array<int, mixed>
     */
    public static function getAllBlogsForAdmin(): array
    {
        $query = "SELECT blogs.*, personal.firstName, personal.lastName 
                  FROM blogs 
                  LEFT JOIN personal ON blogs.author_id = personal.id 
                  ORDER BY blogs.created_at DESC";
        return parent::selectFn2(query: $query, bind: []);
    }
}
