<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\controller\members\CommentReactionController;
use App\dto\PostDto;
use App\repository\FeedRepository;
use App\services\PostCreationService;
use PDO;
use PHPUnit\Framework\TestCase;

final class WorldClassFeedPipelineTest extends TestCase
{
    public function testCursorEncodeAndDecodeRoundTrip(): void
    {
        $cursor = FeedRepository::encodeCursor('2026-11-25 01:23:45', 98765);
        $this->assertNotSame('', $cursor);

        $decoded = FeedRepository::decodeCursor($cursor);
        $this->assertSame([
            'date_created' => '2026-11-25 01:23:45',
            'post_no' => 98765,
        ], $decoded);
    }

    public function testInvalidCursorsFailClosedToNull(): void
    {
        $this->assertNull(FeedRepository::decodeCursor(null));
        $this->assertNull(FeedRepository::decodeCursor(''));
        $this->assertNull(FeedRepository::decodeCursor('not-valid-base64!!!'));
        $this->assertNull(FeedRepository::decodeCursor(base64_encode('{"d":"2026-11-25","p":0}')));
        $this->assertNull(FeedRepository::decodeCursor(base64_encode('{"p":10}')));
    }

    public function testFetchReactionsBatchIsReadOnlyAndAggregatesCounts(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $pdo->exec('CREATE TABLE personal (id TEXT PRIMARY KEY, firstName TEXT, lastName TEXT)');
        $pdo->exec('CREATE TABLE comment_reactions (comment_no INTEGER, id TEXT, reaction TEXT, label TEXT)');

        $pdo->exec("INSERT INTO personal (id, firstName, lastName) VALUES ('u1', 'Ada', 'Okafor'), ('u2', 'Tunde', 'Bello')");
        $pdo->exec("INSERT INTO comment_reactions (comment_no, id, reaction, label) VALUES
            (101, 'u1', 'like', 'likes'),
            (101, 'u2', 'love', 'love'),
            (102, 'u1', 'celebrate', 'celebrate')
        ");

        $batch = CommentReactionController::fetchReactionsBatch([101, 102, 999], $pdo);

        $this->assertArrayHasKey('101', $batch);
        $this->assertSame(1, $batch['101']['counts']['likes']);
        $this->assertSame(1, $batch['101']['counts']['love']);
        $this->assertSame(2, $batch['101']['counts']['totalReactions']);
        $this->assertCount(2, $batch['101']['who']);

        $this->assertSame(1, $batch['102']['counts']['celebrate']);
        $this->assertSame(1, $batch['102']['counts']['totalReactions']);

        $this->assertSame(0, $batch['999']['counts']['totalReactions']);
        $this->assertSame([], $batch['999']['who']);
    }

    public function testDeduplicateUploadedFilesCollapsesIdenticalTempFilesAndKeepsDistinctAndErrorSlots(): void
    {
        $tmpA1 = tempnam(sys_get_temp_dir(), 'fp_dup_a1_');
        $tmpA2 = tempnam(sys_get_temp_dir(), 'fp_dup_a2_');
        $tmpB = tempnam(sys_get_temp_dir(), 'fp_uniq_b_');
        $this->assertIsString($tmpA1);
        $this->assertIsString($tmpA2);
        $this->assertIsString($tmpB);

        try {
            file_put_contents($tmpA1, 'identical-image-bytes-payload');
            file_put_contents($tmpA2, 'identical-image-bytes-payload');
            file_put_contents($tmpB, 'distinct-second-image-bytes');

            $files = [
                'name' => ['photo.png', 'pasted_photo.jpg', 'second.jpg', 'failed.jpg'],
                'type' => ['image/png', 'image/jpeg', 'image/jpeg', 'image/jpeg'],
                'tmp_name' => [$tmpA1, $tmpA2, $tmpB, ''],
                'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_OK, UPLOAD_ERR_OK, UPLOAD_ERR_INI_SIZE],
                'size' => [29, 29, 27, 0],
            ];

            $deduped = PostCreationService::deduplicateUploadedFiles($files);

            $this->assertSame(['photo.png', 'second.jpg', 'failed.jpg'], $deduped['name']);
            $this->assertSame([$tmpA1, $tmpB, ''], $deduped['tmp_name']);
            $this->assertSame([UPLOAD_ERR_OK, UPLOAD_ERR_OK, UPLOAD_ERR_INI_SIZE], $deduped['error']);
        } finally {
            @unlink($tmpA1);
            @unlink($tmpA2);
            @unlink($tmpB);
        }
    }

    public function testPostDtoDeduplicatesIdenticalImagesAcrossSlotsAndPathsWhileKeepingDistinctImages(): void
    {
        $dtoSame = PostDto::fromDatabaseRow([
            'post_no' => 1234,
            'id' => 'u1',
            'fullName' => 'Wally Olaogun',
            'postMessage' => '',
            'postFamCode' => 'OLA001',
            'post_img0' => 'sample_photo.jpg',
            'post_img1' => '/resources/images/post/sample_photo.jpg',
        ]);
        $arrSame = $dtoSame->toArray();
        $this->assertCount(1, $arrSame['images']);
        $this->assertCount(1, $arrSame['normalized_media']);

        $dtoDistinct = PostDto::fromDatabaseRow([
            'post_no' => 1235,
            'id' => 'u1',
            'fullName' => 'Wally Olaogun',
            'postMessage' => '',
            'postFamCode' => 'OLA001',
            'post_img0' => 'photo_one.jpg',
            'post_img1' => 'photo_two.jpg',
        ]);
        $arrDistinct = $dtoDistinct->toArray();
        $this->assertSame(['photo_one.jpg', 'photo_two.jpg'], $arrDistinct['images']);
        $this->assertCount(2, $arrDistinct['normalized_media']);
    }
}
