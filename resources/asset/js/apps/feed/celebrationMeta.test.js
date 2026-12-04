import { describe, expect, it } from 'vitest';
import { getCelebration, isExternalHttpsUrl, isSafeCelebrationUrl, stripCelebrationLinks } from './celebrationMeta';

describe('celebrationMeta', () => {
    it('allows relative paths, same-origin HTTPS, and trusted PartyPlatform origins while blocking unsafe URLs', () => {
        expect(isSafeCelebrationUrl('/member/milestones/celebration-card?type=birthday')).toBe(true);
        expect(isSafeCelebrationUrl('https://mypartyplatform.com/card/abc123')).toBe(true);
        expect(isSafeCelebrationUrl('https://partyplatform.test/goodwill/cinema?event_id=E1')).toBe(true);
        expect(isSafeCelebrationUrl('//evil.example/card/abc')).toBe(false);
        expect(isSafeCelebrationUrl('javascript:alert(1)')).toBe(false);
        expect(isSafeCelebrationUrl('http://mypartyplatform.com/card/abc123')).toBe(false);
        expect(isSafeCelebrationUrl('https://untrusted.example/card/abc123')).toBe(false);
        expect(isExternalHttpsUrl('https://mypartyplatform.com/card/abc123')).toBe(true);
        expect(isExternalHttpsUrl('/member/milestones/celebration-card')).toBe(false);
    });

    it('parses separate group_card and goodwill_video reveal posts cleanly', () => {
        const cardPost = getCelebration({
            postMessage: 'Surprise! Your family has been signing a card.',
            media_meta: JSON.stringify({
                celebratory_remotion: {
                    kind: 'group_card',
                    type: 'birthday',
                    card_view_url: 'https://mypartyplatform.com/card/hash123',
                    card_sign_url: 'https://mypartyplatform.com/card/hash123/sign?invite=INV1',
                    signature_count: 6,
                },
            }),
        });
        expect(cardPost).toMatchObject({
            kind: 'group_card',
            type: 'birthday',
            cardViewUrl: 'https://mypartyplatform.com/card/hash123',
            cardSignUrl: 'https://mypartyplatform.com/card/hash123/sign?invite=INV1',
            signatureCount: 6,
        });

        const videoPost = getCelebration({
            postMessage: 'Lights, camera, birthday love!',
            media_meta: {
                celebratory_remotion: {
                    kind: 'goodwill_video',
                    type: 'birthday',
                    video_cinema_url: 'https://partyplatform.test/goodwill/cinema?event_id=EVT1&token=T1',
                    video_record_url: 'https://partyplatform.test/goodwill/video?event_id=EVT1&token=T1',
                    video_count: 4,
                },
            },
        });
        expect(videoPost).toMatchObject({
            kind: 'goodwill_video',
            type: 'birthday',
            videoCinemaUrl: 'https://partyplatform.test/goodwill/cinema?event_id=EVT1&token=T1',
            videoRecordUrl: 'https://partyplatform.test/goodwill/video?event_id=EVT1&token=T1',
            videoCount: 4,
        });
    });

    it('recovers and strips legacy caption links and resolves relative PartyPlatform paths to PartyPlatform origin', () => {
        const raw = "🎂 Happy Birthday!\n\n🎬 Watch the Remotion Celebratory Card: /member/milestones/celebration-card?type=birthday\n💌 View the Signed PartyPlatform Card: /card/oldhash/sign?invite=OLD";
        const parsed = getCelebration({
            postMessage: raw,
            media_meta: {
                celebratory_remotion: {
                    goodwill_video_url: '/goodwill/cinema?event_id=EVT9&token=TOK9',
                },
            },
        });
        expect(parsed?.partyCardUrl).toBe('/member/milestones/celebration-card?type=birthday');
        expect(parsed?.signedCardUrl).toMatch(/^https:\/\/(mypartyplatform\.com|partyplatform\.test)\/card\/oldhash\/sign\?invite=OLD$/);
        expect(parsed?.goodwillVideoUrl).toMatch(/^https:\/\/(mypartyplatform\.com|partyplatform\.test)\/goodwill\/cinema\?event_id=EVT9&token=TOK9$/);
        expect(stripCelebrationLinks(raw)).toBe('🎂 Happy Birthday!');
    });
});
