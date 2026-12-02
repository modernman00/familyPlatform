<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\services\LinkPreviewService;
use App\services\ProfileTimelinePostPresenter;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class SeeProfileTimelineRichRenderTest extends TestCase
{
    public function testStandaloneMeStickerRendersJumboSvgImgWithoutRawToken(): void
    {
        $html = ProfileTimelinePostPresenter::renderRichPostHtml(':me_hello@318422WALLY:');

        self::assertStringContainsString('atg-me-sticker--jumbo', $html);
        self::assertStringContainsString('/api/emoji/avatar-sticker/318422WALLY/hello?v=live2', $html);
        self::assertStringContainsString('width="112"', $html);
        self::assertStringNotContainsString(':me_hello@318422WALLY:', $html);
    }

    public function testLiving3dEmojiAndXssPayloadAreSafelyEscaped(): void
    {
        $html = ProfileTimelinePostPresenter::renderRichPostHtml(
            '<script>alert("xss")</script> Sending love :family_roots_3d: :me_love@318422WALLY:'
        );

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', $html);
        self::assertStringContainsString('/public/img/emoji/family_roots_3d.svg?v=20261107a', $html);
        self::assertStringContainsString('/api/emoji/avatar-sticker/318422WALLY/love?v=live2', $html);
        self::assertStringContainsString('width="64"', $html);
        self::assertStringNotContainsString(':family_roots_3d:', $html);
        self::assertStringNotContainsString(':me_love@318422WALLY:', $html);
    }

    public function testLinkPreviewStripsRedundantRawUrlWhilePreservingCommentary(): void
    {
        $url = 'https://decoded.com/courses/apprenticeships/ai-apprenticeships/gen-ai-champion-l3-apprenticeship/';
        $postOnlyUrl = [
            'postMessage' => $url,
            'link_preview' => [
                'url' => $url,
                'original_url' => $url,
                'title' => 'Gen AI Champion L3 Apprenticeship | Decoded',
                'image' => '/public/uploads/link_previews/sample.jpg',
            ],
        ];

        self::assertTrue(ProfileTimelinePostPresenter::shouldRenderLinkPreview($postOnlyUrl));
        self::assertSame('', ProfileTimelinePostPresenter::getCleanCaption($postOnlyUrl, true));

        $postWithComment = $postOnlyUrl;
        $postWithComment['postMessage'] = "Worth checking out for the cousins!\n" . $url;
        self::assertSame(
            'Worth checking out for the cousins!',
            ProfileTimelinePostPresenter::getCleanCaption($postWithComment, true)
        );
    }

    public function testFacebookStoryLoginRedirectPreservesOriginalStoryUrl(): void
    {
        $method = new ReflectionMethod(LinkPreviewService::class, 'formatPreviewPayload');
        $storyUrl = 'https://www.facebook.com/stories/175032563983501/UzpfSVNDOjE4MjA3NjAwMDI1ODg4MTg=/?view_single=1';

        /** @var array<string, mixed> $formatted */
        $formatted = $method->invoke(null, [
            'url' => $storyUrl,
            'canonical_url' => 'https://en-gb.facebook.com/login.php',
            'title' => 'Log in to Facebook',
            'description' => 'Log in to Facebook to start sharing and connecting.',
            'domain' => 'facebook.com',
            'site_name' => 'Facebook',
            'frame_blocked' => true,
        ], $storyUrl);

        self::assertSame($storyUrl, $formatted['url']);
        self::assertSame($storyUrl, $formatted['original_url']);
        self::assertSame('Watch Story on Facebook →', $formatted['cta_label']);
    }

    public function testControllerAndProfileViewWireRichTimelineHydration(): void
    {
        $rootDir = dirname(__DIR__, 2);
        $controller = (string)file_get_contents($rootDir . '/app/controller/members/AllMembersController.php');
        $blade = (string)file_get_contents($rootDir . '/resources/views/member/getProfile.blade.php');

        self::assertStringContainsString('id="spTimelinePostsCard"', $blade);
        self::assertStringContainsString('id="sp-timeline-island-root"', $blade);
        self::assertStringContainsString('feed-cards.css', $blade);
        self::assertStringContainsString("'timelinePosts'", $blade);
        self::assertMatchesRegularExpression('/getFeedPostsPage\(\s*\$viewerId,[\s\S]*?true\s*\)/', $controller);
        self::assertFileExists($rootDir . '/public/css/feed-cards.css');
    }
}
