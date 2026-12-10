<?php
declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;

Dotenv::createImmutable(dirname(__DIR__))->safeLoad();

try {
    $dbHost = $_ENV['DB_HOST'] ?? 'localhost';
    $dbName = $_ENV['DB_NAME'] ?? 'family';
    $dbUser = $_ENV['DB_USERNAME'] ?? $_ENV['DB_USER'] ?? 'root';
    $dbPass = $_ENV['DB_PASSWORD'] ?? $_ENV['DB_PASS'] ?? '';

    $pdo = new PDO("mysql:host={$dbHost};dbname={$dbName};charset=utf8mb4", $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $count = (int)$pdo->query("SELECT COUNT(*) FROM blogs")->fetchColumn();
    if ($count > 0) {
        echo "Blogs table already has {$count} entries. Skipping seed.\n";
        exit(0);
    }

    // Find first valid author ID from personal table
    $stmtAuthor = $pdo->query("SELECT id FROM personal LIMIT 1");
    $authorId = $stmtAuthor->fetchColumn() ?: null;

    $posts = [
        [
            'title' => 'Why Digital Sovereignty Matters for Your Family Archive',
            'slug' => 'digital-sovereignty-for-family-archives',
            'summary' => 'Public social networks monetise your children’s photos and train external algorithms on your personal memories. Here is why private, encrypted family platforms are the future.',
            'content' => '<p>When you post a milestone photo on public platforms, you trade intimacy for convenience. Your family’s sacred milestones become data points in an external broker’s database.</p><h2>Absolute Privacy &amp; Sovereignty</h2><p>A true family archive must be walled from third-party scrapers and surveillance capitalism. Your family tree belongs solely to the loved ones you explicitly invite.</p>',
            'cover_image' => '/public/img/og-invite.jpg',
            'author_id' => $authorId,
            'status' => 'published',
            'created_at' => '2026-10-17 14:00:00',
        ],
        [
            'title' => 'How to Plan an Unforgettable Multi-Generational Family Reunion',
            'slug' => 'planning-unforgettable-family-reunion',
            'summary' => 'From coordinating dietary needs to organizing engaging heritage games that bridge the gap between toddlers and great-grandparents, here is your definitive reunion blueprint.',
            'content' => '<p>Gathering four generations under one roof is an extraordinary feat of love and logistics. A great family reunion balances structured storytelling with plenty of unhurried downtime.</p><h2>Choose an Accessible Sanctuary</h2><p>Look for spaces that offer step-free access for elders alongside open grounds where children can play safely without traffic concerns.</p><h2>Crowdsource the Family Recipe Book</h2><p>Create a shared album on FamilyPlatform where every branch uploads their signature dish recipe ahead of the celebration.</p>',
            'cover_image' => '/public/img/og-invite.jpg',
            'author_id' => $authorId,
            'status' => 'published',
            'created_at' => '2026-10-16 14:00:00',
        ],
        [
            'title' => '10 Heartwarming Ways to Chronicle Your Grandparents’ Stories',
            'slug' => '10-ways-to-chronicle-grandparents-stories',
            'summary' => 'Preserving oral histories before they fade into the past is one of the greatest gifts you can give future generations. Here are 10 practical ways to capture your grandparents’ stories.',
            'content' => '<p>Every grandparent carries a living library of wisdom, triumph, laughter, and resilience. Yet, all too often, their treasured memories remain unrecorded until it is too late. Here are ten practical ways to chronicle their stories for generations to come.</p>'
                . '<h2>1. Start with Sensory Memory Prompts</h2><p>Rather than asking broad questions like &ldquo;Tell me about your childhood,&rdquo; start with sensory triggers: the scent of their mother&rsquo;s kitchen, the songs on the radio during their first journey, or the sound of summer rain on the roof.</p>'
                . '<h2>2. Record Casual Audio Moments</h2><p>Formal video interviews can feel intimidating. Instead, record relaxed conversations over afternoon tea using FamilyPlatform&rsquo;s voice notes or private archive vault.</p>'
                . '<h2>3. Archive Keepsakes &amp; Handwritten Recipes Digitally</h2><p>Take clear, high-resolution photographs of handwritten recipe cards, vintage postcards, and family heirlooms, and attach them directly to your grandparent&rsquo;s node on your private Family Tree.</p>'
                . '<h2>4. Host a Multi-Generational Storytelling Session</h2><p>Pair grandchildren with grandparents for a 20-minute weekend chat. Children ask delightfully unexpected questions that unlock stories adults rarely think to ask.</p>'
                . '<h2>5. Walk Through Old Photo Albums Together</h2><p>Open a physical album or shared digital gallery and ask who is in each frame, where it was taken, and what happened right before the shutter clicked. Tag every face so future generations know who they are looking at.</p>'
                . '<blockquote>&ldquo;Family history isn&rsquo;t just names on a pedigree chart&mdash;it is the living tapestry of love, struggle, and laughter that shaped who we are today.&rdquo;</blockquote>'
                . '<h2>6. Map the Places They Lived and Worked</h2><p>Write down the street names, towns, schools, and workplaces that shaped their early adulthood. Knowing where they walked helps younger relatives picture their daily life.</p>'
                . '<h2>7. Capture Their Career, Craft &amp; Everyday Wisdom</h2><p>Ask what they were proudest of building or learning, what their first job paid, and what practical advice they wish they had known at age twenty.</p>'
                . '<h2>8. Document Family Traditions &amp; Celebrations</h2><p>Record how birthdays, weddings, and seasonal holidays were celebrated when they were young, including the songs, dishes, and prayers passed down through the family.</p>'
                . '<h2>9. Ask About Pivotal Turning Points</h2><p>Gently invite them to share the moments that changed their path&mdash;how they met their partner, a move to a new city or country, or a challenge they overcame.</p>'
                . '<h2>10. Seal Future Letters in a Family Time Capsule</h2><p>Help your grandparents record a short birthday or milestone message for grandchildren to unseal on their 18th or 21st birthday inside FamilyPlatform&rsquo;s Time Capsule vault.</p>'
                . '<p>Cherished memories grow when shared within a safe, private circle.</p>',
            'cover_image' => '/public/img/og-invite.jpg',
            'author_id' => $authorId,
            'status' => 'published',
            'created_at' => '2026-10-15 14:00:00',
        ]
    ];

    $insertStmt = $pdo->prepare("INSERT INTO blogs (title, slug, summary, content, cover_image, author_id, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");

    foreach ($posts as $post) {
        $insertStmt->execute([
            $post['title'],
            $post['slug'],
            $post['summary'],
            $post['content'],
            $post['cover_image'],
            $post['author_id'],
            $post['status'],
            $post['created_at']
        ]);
        echo "Seeded: {$post['title']}\n";
    }

    echo "Successfully seeded " . count($posts) . " blog articles.\n";
} catch (\Throwable $e) {
    echo "Seed Error: " . $e->getMessage() . "\n";
    exit(1);
}
