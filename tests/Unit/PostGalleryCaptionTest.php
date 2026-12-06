<?php

declare(strict_types=1);

use App\dto\PostDto;
use App\model\Post;
use App\services\ProfileTimelinePostPresenter;
use PHPUnit\Framework\TestCase;

final class PostGalleryCaptionTest extends TestCase
{
    public function testRawVideoPathOnlyReturnsEmptyString(): void
    {
        $raw = '/resources/videos/posts/post_vid_318422WALLY_1793978946_291712bf2452.mp4#t=0,9.2';
        $this->assertSame('', Post::cleanDisplayCaption($raw));
        $this->assertSame('', Post::cleanGalleryCaption($raw));
    }

    public function testHumanCaptionWithAppendedVideoPathPreservesOnlyCaption(): void
    {
        $raw = "Uncle Taofeek at the family celebration\n\n/resources/videos/posts/post_vid_318422WALLY_1793978946_291712bf2452.mp4#t=0,9.2";
        $this->assertSame('Uncle Taofeek at the family celebration', Post::cleanDisplayCaption($raw));
        $this->assertSame('Uncle Taofeek at the family celebration', Post::cleanGalleryCaption($raw));
    }

    public function testCaptionWithStyleTokenAndExternalVideoUrlStripsBoth(): void
    {
        $raw = "[style:gold_heritage] Sunday dinner memories https://www.youtube.com/watch?v=dQw4w9WgXcQ";
        $this->assertSame('Sunday dinner memories', Post::cleanDisplayCaption($raw));
    }

    public function testNormalCaptionWithEmojisIsPreserved(): void
    {
        $raw = '🎥 Our Family Fun Facts: 23 Nov – 30 Nov — Our Family Week in Numbers';
        $this->assertSame($raw, Post::cleanDisplayCaption($raw));
    }

    public function testMultipleStackedVideoPathsReturnEmptyString(): void
    {
        $raw = "/resources/videos/posts/post_vid_937619LAFANE_1794321691_8c820fb6262d.mp4#t=0.1\n"
            . "/resources/videos/posts/post_vid_937619LAFANE_1794321695_af2ea61556e5.mp4#t=0.1";
        $this->assertSame('', Post::cleanDisplayCaption($raw));
    }

    public function testProfileTimelinePresenterStripsLocalVideoPath(): void
    {
        $clean = ProfileTimelinePostPresenter::getCleanCaption([
            'postMessage' => "Family reunion clip\n\n/resources/videos/posts/post_vid_318422WALLY_1793978946_291712bf2452.mp4#t=0,9.2 [style:starlight_bokeh]",
        ], false);
        $this->assertSame('Family reunion clip', $clean);

        $emptyClean = ProfileTimelinePostPresenter::getCleanCaption([
            'postMessage' => '/resources/videos/posts/post_vid_318422WALLY_1793978946_291712bf2452.mp4#t=0,9.2',
        ], false);
        $this->assertSame('', $emptyClean);
    }

    public function testPostDtoPopulatesCleanDisplayMessageForLocalVideoPost(): void
    {
        $dto = PostDto::fromDatabaseRow([
            'post_no' => 999,
            'id' => '318422WALLY',
            'fullName' => 'Wally Olaogun',
            'postMessage' => '/resources/videos/posts/post_vid_318422WALLY_1793978946_291712bf2452.mp4#t=0,9.2',
            'postFamCode' => 'OLAOGUN',
            'post_likes' => 0,
            'date_created' => '2026-11-06 12:00:00',
            'post_time' => '1793978946',
            'post_status' => 'published',
        ]);

        $arr = $dto->toArray();
        $this->assertNotEmpty($arr['videos']);
        $this->assertSame('', $arr['displayMessage'] ?? null);
    }
}
