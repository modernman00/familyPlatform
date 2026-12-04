<?php
declare(strict_types=1);

use App\classes\PushNotificationClass;
use PHPUnit\Framework\TestCase;

final class PushNotificationDeduplicationTest extends TestCase
{
    public function testStripsActorNameRepeatedFromCommentPushTitle(): void
    {
        $result = PushNotificationClass::deduplicateTitlePrefix(
            '💬 Ajibike Olaogun',
            'Ajibike Olaogun posted a new comment'
        );

        $this->assertSame('Posted a new comment', $result);
    }

    public function testStripsActorNameRepeatedFromPostUpdatePushTitle(): void
    {
        $this->assertSame(
            'Posted a new update',
            PushNotificationClass::deduplicateTitlePrefix('✨ Ajibike Olaogun', 'Ajibike Olaogun posted a new update')
        );
        $this->assertSame(
            'Shared a video',
            PushNotificationClass::deduplicateTitlePrefix('✨ Ajibike Olaogun', 'Ajibike Olaogun shared a video')
        );
        $this->assertSame(
            'Posted a new poll',
            PushNotificationClass::deduplicateTitlePrefix('✨ Ajibike Olaogun', 'Ajibike Olaogun posted a new poll')
        );
    }

    public function testStripsActorNameFromReplyMentionAndShareNotifications(): void
    {
        $this->assertSame(
            'Replied to your comment',
            PushNotificationClass::deduplicateTitlePrefix('💬 Ajibike Olaogun', 'Ajibike Olaogun replied to your comment')
        );
        $this->assertSame(
            'Mentioned you in a comment',
            PushNotificationClass::deduplicateTitlePrefix('💬 Ajibike Olaogun', 'Ajibike Olaogun mentioned you in a comment')
        );
        $this->assertSame(
            'Shared your post via WhatsApp',
            PushNotificationClass::deduplicateTitlePrefix('🔗 Ajibike Olaogun', 'Ajibike Olaogun shared your post via WhatsApp')
        );
    }

    public function testStripsColonOrDashSeparatorAfterMatchingTitle(): void
    {
        $this->assertSame(
            'Hello everyone!',
            PushNotificationClass::deduplicateTitlePrefix('💬 Ajibike Olaogun', 'Ajibike Olaogun: Hello everyone!')
        );
    }

    public function testDoesNotStripPartialWordMatchOrUnrelatedTitle(): void
    {
        $this->assertSame(
            'Alice posted a new comment',
            PushNotificationClass::deduplicateTitlePrefix('💬 Ali', 'Alice posted a new comment')
        );
        $this->assertSame(
            'Ajibike Olaogun reacted to your post',
            PushNotificationClass::deduplicateTitlePrefix('❤️ Post Reaction', 'Ajibike Olaogun reacted to your post')
        );
    }

    public function testPreservesBodyIfStrippingWouldLeaveEmptyString(): void
    {
        $this->assertSame(
            'Ajibike Olaogun',
            PushNotificationClass::deduplicateTitlePrefix('💬 Ajibike Olaogun', 'Ajibike Olaogun')
        );
    }
}
