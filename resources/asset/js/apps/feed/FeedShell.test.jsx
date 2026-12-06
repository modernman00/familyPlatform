import { describe, expect, it, vi, afterEach, beforeEach } from 'vitest';
import { render, fireEvent, screen, waitFor } from '@testing-library/preact';

const mockChannelBindings = {};
const mockDisconnect = vi.fn();

vi.mock('../../components/profilePage/sovereignRealtimeBridge', () => ({
    createHybridRealtimeClient: vi.fn(() => ({
        subscribe: vi.fn(() => ({
            bind: vi.fn((event, cb) => {
                mockChannelBindings[event] = cb;
            }),
        })),
        disconnect: mockDisconnect,
    })),
}));

import { FeedShell } from './FeedShell';
import { PostComposer } from './PostComposer';
import { normalizePost } from './feedUtils';

describe('Profile Feed Preact Island (Phases 1–4)', () => {
    const baseBootstrap = {
        famCode: 'OLAO60446',
        userId: 'u_1',
        firstName: 'Tunde',
        lastName: 'Olaogun',
        avatar: '/resources/images/profile/tunde.jpg',
        csrfToken: 'tok_feed_csrf',
        familyRoster: [
            { id: 'u_2', firstName: 'Kemi', lastName: 'Olaogun' },
        ],
        postAudiences: [
            { scope: 'birth', label: 'Birth Family' },
        ],
    };

    // Real PHP PostMessage::index DTO shape
    const samplePost = {
        post_no: '101',
        id: 'u_1',
        fullName: 'Tunde Olaogun',
        img: '/bad-avatar.png',
        postMessage: 'Sunday jollof with the family #Heritage',
        postFamCode: 'OLAO60446',
        post_likes: 2,
        views_count: 14,
        user_reaction: null,
        images: ['/img/sample1.jpg', '/img/sample2.jpg'],
        videos: [{ originalUrl: '/resources/videos/sample.mp4', embedUrl: '/resources/videos/sample.mp4', isDirect: true }],
        comments: [
            {
                comment_no: '501',
                post_no: '101',
                id: 'u_2',
                fullName: 'Kemi Olaogun',
                comment: 'Looks delicious!',
                reactions: [],
                post_time: '2026-11-20 12:00:00',
            },
        ],
        poll: {
            question: 'Which weekend?',
            total_votes: 4,
            options: [
                { option_id: 'opt_1', option_text: 'Saturday Picnic', vote_count: 3, percentage: 75 },
                { option_id: 'opt_2', option_text: 'Sunday Dinner', vote_count: 1, percentage: 25 },
            ],
            user_voted_option_id: [],
        },
        post_time: '2026-11-20 10:00:00',
    };

    beforeEach(() => {
        Object.keys(mockChannelBindings).forEach((k) => delete mockChannelBindings[k]);
        window.location.hash = '';
    });

    afterEach(() => {
        vi.restoreAllMocks();
    });

    it('Phase 1: unwraps real nested PHP envelope, handles broken avatar fallback, pagination, empty and error/retry states', async () => {
        const longNamePost = {
            ...samplePost,
            post_no: '102',
            id: 'u_3',
            fullName: `Abi ${'X'.repeat(80)}`,
            img: '',
            images: [],
            videos: [],
            poll: null,
            comments: [],
            postMessage: 'Hi',
        };

        let feedAttempt = 0;
        globalThis.fetch = vi.fn((url) => {
            if (String(url).includes('/api/hashtags/trending')) {
                return Promise.resolve({
                    ok: true,
                    status: 200,
                    headers: new Headers({ 'content-type': 'application/json' }),
                    json: async () => ({ status: 'success', tags: [{ tag: 'Heritage', count: 3 }] }),
                });
            }
            if (String(url).includes('filter=tagged')) {
                return Promise.resolve({
                    ok: true,
                    status: 200,
                    headers: new Headers({ 'content-type': 'application/json' }),
                    json: async () => ({
                        status: 'success',
                        message: { message: [], pagination: { has_more: false } },
                    }),
                });
            }
            feedAttempt += 1;
            if (feedAttempt === 1) {
                return Promise.resolve({
                    ok: false,
                    status: 500,
                    headers: new Headers({ 'content-type': 'application/json' }),
                    json: async () => ({ message: 'Server busy' }),
                });
            }
            if (feedAttempt === 2) {
                // Exact nested PHP response from PostMessage::index
                return Promise.resolve({
                    ok: true,
                    status: 200,
                    headers: new Headers({ 'content-type': 'application/json' }),
                    json: async () => ({
                        status: 'success',
                        message: {
                            message: [samplePost],
                            pagination: { has_more: true },
                        },
                    }),
                });
            }
            return Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers({ 'content-type': 'application/json' }),
                json: async () => ({
                    status: 'success',
                    message: {
                        message: [longNamePost],
                        pagination: { has_more: false },
                    },
                }),
            });
        });

        render(<FeedShell bootstrap={baseBootstrap} />);

        await waitFor(() => {
            expect(screen.getByRole('alert')).toBeTruthy();
        });

        fireEvent.click(screen.getByRole('button', { name: 'Retry' }));

        await waitFor(() => {
            expect(screen.getByText(/Sunday jollof/i)).toBeTruthy();
            expect(screen.getByText('Which weekend?')).toBeTruthy();
            expect(screen.getByText(/14 views/i)).toBeTruthy();
        });

        // Broken avatar falls back to initials "TO"
        const avatars = screen.getAllByAltText('Tunde Olaogun');
        fireEvent.error(avatars[0]);
        await waitFor(() => {
            expect(screen.getByText('TO')).toBeTruthy();
        });

        // Pagination: Load More Memories
        fireEvent.click(screen.getByRole('button', { name: /Load More Memories/i }));
        await waitFor(() => {
            expect(screen.getByText('Hi')).toBeTruthy();
        });

        // Switch to Tagged With You -> Empty state
        fireEvent.click(screen.getByRole('tab', { name: /Tagged With You/i }));
        await waitFor(() => {
            expect(screen.getByText(/No tagged memories yet/i)).toBeTruthy();
        });
    });

    it('Phase 2: supports optimistic reactions with rollback, poll voting, optimistic comments, LightboxModal & VideoModal', async () => {
        globalThis.fetch = vi.fn((url) => {
            if (String(url).includes('/profileCard/postLikes')) {
                return Promise.resolve({
                    ok: false,
                    status: 500,
                    headers: new Headers({ 'content-type': 'application/json' }),
                    json: async () => ({ message: 'Reaction failed' }),
                });
            }
            if (String(url).includes('/api/poll/vote')) {
                return Promise.resolve({
                    ok: true,
                    status: 200,
                    headers: new Headers({ 'content-type': 'application/json' }),
                    json: async () => ({ status: 'success' }),
                });
            }
            if (String(url).includes('/postCommentProfile')) {
                return Promise.resolve({
                    ok: true,
                    status: 200,
                    headers: new Headers({ 'content-type': 'application/json' }),
                    json: async () => ({
                        status: 'success',
                        message: { comment_no: '999', comment: 'Welcome home!' },
                    }),
                });
            }
            return Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers({ 'content-type': 'application/json' }),
                json: async () => ({ status: 'success', tags: [] }),
            });
        });

        render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    initialPosts: [samplePost],
                    initialHasMore: false,
                }}
            />
        );

        // Reaction optimistic bump then rollback on 500
        fireEvent.click(screen.getByRole('button', { name: 'React to this post' }));
        fireEvent.click(screen.getByRole('button', { name: 'Love' }));
        await waitFor(() => {
            expect(screen.getByRole('button', { name: 'React to this post' })).toBeTruthy();
        });

        // Poll vote
        fireEvent.click(screen.getByRole('button', { name: /Saturday Picnic/i }));
        await waitFor(() => {
            expect(screen.getByText('80%')).toBeTruthy();
        });

        // Comment submission with CSRF
        fireEvent.click(screen.getByRole('button', { name: 'Comment on this post' }));
        const commentInput = screen.getByLabelText('Write a comment');
        fireEvent.input(commentInput, { target: { value: 'Welcome home!' } });
        fireEvent.click(screen.getByRole('button', { name: 'Send' }));

        await waitFor(() => {
            expect(screen.getByText('Welcome home!')).toBeTruthy();
        });

        // LightboxModal open, next, close
        fireEvent.click(screen.getByRole('button', { name: /View photo 1 of 2/i }));
        expect(screen.getByRole('dialog', { name: 'Photo lightbox' })).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Next' }));
        expect(screen.getByText('Photo 2 of 2')).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Close lightbox' }));
        expect(screen.queryByRole('dialog', { name: 'Photo lightbox' })).toBeNull();

        // VideoModal open & close
        fireEvent.click(screen.getByRole('button', { name: 'Play in full video mode' }));
        expect(screen.getByRole('dialog', { name: 'Video player' })).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Close video player' }));
        expect(screen.queryByRole('dialog', { name: 'Video player' })).toBeNull();
    });

    it('Phase 3: bridges post-created and post-updated events from #postModal and deletes with confirmation', async () => {
        globalThis.fetch = vi.fn(() =>
            Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers({ 'content-type': 'application/json' }),
                json: async () => ({ status: 'success', tags: [] }),
            })
        );

        render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    initialPosts: [],
                    initialHasMore: false,
                }}
            />
        );

        // Simulate classic #postModal (allEvents.js) dispatching post-created
        window.dispatchEvent(new CustomEvent('post-created', {
            detail: {
                post_no: '202',
                id: 'u_1',
                fullName: 'Tunde Olaogun',
                postMessage: 'Brand new memory!',
                post_likes: 0,
                comments: [],
                post_time: new Date().toISOString(),
            },
        }));

        await waitFor(() => {
            expect(screen.getByText('Brand new memory!')).toBeTruthy();
        });

        // Simulate post-updated event
        window.dispatchEvent(new CustomEvent('post-updated', {
            detail: {
                postNo: '202',
                postMessage: 'Updated via modal!',
                post_style: 'grand_announcement',
            },
        }));

        await waitFor(() => {
            expect(screen.getByText('Updated via modal!')).toBeTruthy();
        });

        // Inline edit fallback via kebab menu
        fireEvent.click(screen.getByRole('button', { name: 'Edit Post' }));
        const editBox = await waitFor(() => screen.getByLabelText('Edit post message'));
        fireEvent.input(editBox, { target: { value: 'Edited family memory!' } });
        fireEvent.click(screen.getByRole('button', { name: 'Save Changes' }));

        await waitFor(() => {
            expect(screen.getByText('Edited family memory!')).toBeTruthy();
        });

        // Delete with confirmation
        fireEvent.click(screen.getByRole('button', { name: 'Delete Post' }));
        expect(screen.getByText('Delete this post?')).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Confirm Delete' }));

        await waitFor(() => {
            expect(screen.queryByText('Edited family memory!')).toBeNull();
        });
    });

    it('Phase 4: handles realtime pending-live-posts banner and deep-link post fetch & highlight', async () => {
        window.location.hash = '#post-777';
        globalThis.fetch = vi.fn((url) => {
            if (String(url).includes('/api/hashtags/trending')) {
                return Promise.resolve({
                    ok: true,
                    status: 200,
                    headers: new Headers({ 'content-type': 'application/json' }),
                    json: async () => ({ status: 'success', tags: [] }),
                });
            }
            return Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers({ 'content-type': 'application/json' }),
                json: async () => ({
                    status: 'success',
                    message: {
                        post_no: '777',
                        id: 'u_2',
                        fullName: 'Kemi Olaogun',
                        postMessage: 'Deep-linked milestone',
                        post_likes: 0,
                        comments: [],
                    },
                }),
            });
        });

        render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    initialPosts: [samplePost],
                    initialHasMore: false,
                }}
            />
        );

        await waitFor(() => {
            expect(screen.getByText('Deep-linked milestone')).toBeTruthy();
        });

        // Trigger realtime new-post event
        expect(typeof mockChannelBindings['new-post']).toBe('function');
        mockChannelBindings['new-post']([{
            post_no: '888',
            id: 'u_2',
            fullName: 'Kemi Olaogun',
            postMessage: 'Live broadcast memory!',
            post_likes: 0,
            comments: [],
        }]);

        await waitFor(() => {
            expect(screen.getByText(/1 new family memory shared/i)).toBeTruthy();
        });

        fireEvent.click(screen.getByRole('button', { name: 'Show New Posts' }));
        await waitFor(() => {
            expect(screen.getByText('Live broadcast memory!')).toBeTruthy();
        });
    });

    it('Google Photos multi-video album uses signed /resources/videos/external-stream proxy, poster thumbnails, no-referrer, and horizontal carousel', async () => {
        const gpAlbumPost = {
            post_no: '901',
            id: 'u_1',
            fullName: 'Tunde Olaogun',
            postMessage: 'Family trip clips https://photos.app.goo.gl/NycbauJZiwj3JpSc6',
            post_likes: 0,
            comments: [],
            link_preview: {
                is_google_photo: true,
                is_photo_link: true,
                url: 'https://photos.app.goo.gl/NycbauJZiwj3JpSc6',
                album_videos: [
                    'https://lh3.googleusercontent.com/vid1=m18',
                    'https://lh3.googleusercontent.com/vid2=m18',
                    'https://lh3.googleusercontent.com/vid3=m18',
                    'https://lh3.googleusercontent.com/vid4=m18',
                ],
                proxied_album_videos: [
                    '/resources/videos/external-stream?url=vid1&sig=s1',
                    '/resources/videos/external-stream?url=vid2&sig=s2',
                    '/resources/videos/external-stream?url=vid3&sig=s3',
                    '/resources/videos/external-stream?url=vid4&sig=s4',
                ],
            },
        };

        globalThis.fetch = vi.fn(() =>
            Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers({ 'content-type': 'application/json' }),
                json: async () => ({ status: 'success', tags: [] }),
            })
        );

        const { container } = render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    initialPosts: [gpAlbumPost],
                    initialHasMore: false,
                }}
            />
        );

        // Horizontal carousel renders instead of vertical stacked "Expand Video" boxes
        const track = container.querySelector('.multi-video-scroll-track');
        expect(track).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Expand Video' })).toBeNull();

        const videoEls = Array.from(container.querySelectorAll('.multi-video-scroll-track video'));
        expect(videoEls).toHaveLength(4);
        videoEls.forEach((vEl, idx) => {
            expect(vEl.getAttribute('src')).toBe(`/resources/videos/external-stream?url=vid${idx + 1}&sig=s${idx + 1}`);
            expect(vEl.getAttribute('referrerpolicy') || vEl.referrerPolicy).toBe('no-referrer');
            expect(vEl.getAttribute('poster')).toBe(`https://lh3.googleusercontent.com/vid${idx + 1}=s1600-no`);
        });

        const posterImgs = Array.from(container.querySelectorAll('.multi-video-scroll-track img'));
        expect(posterImgs).toHaveLength(4);
        posterImgs.forEach((imgEl, idx) => {
            expect(imgEl.getAttribute('src')).toBe(`https://lh3.googleusercontent.com/vid${idx + 1}=s1600-no`);
            expect(imgEl.getAttribute('referrerpolicy') || imgEl.referrerPolicy).toBe('no-referrer');
        });

        // Clicking "Play in full video mode" opens VideoModal with signed proxy src
        const fullscreenBtns = screen.getAllByRole('button', { name: 'Play in full video mode' });
        expect(fullscreenBtns).toHaveLength(4);
        fireEvent.click(fullscreenBtns[0]);
        const modal = screen.getByRole('dialog', { name: 'Video player' });
        const modalVideo = modal.querySelector('video');
        expect(modalVideo.getAttribute('src')).toBe('/resources/videos/external-stream?url=vid1&sig=s1');
    });

    it('Suppresses "new family memory shared" banner for own or already-inserted new-post broadcasts', async () => {
        globalThis.fetch = vi.fn(() =>
            Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers({ 'content-type': 'application/json' }),
                json: async () => ({ status: 'success', tags: [] }),
            })
        );

        render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    initialPosts: [samplePost],
                    initialHasMore: false,
                }}
            />
        );

        await waitFor(() => {
            expect(typeof mockChannelBindings['new-post']).toBe('function');
        });

        // Broadcast for already-present post or own post should NOT trigger pending banner
        mockChannelBindings['new-post']([
            {
                post_no: '101',
                id: 'u_1',
                fullName: 'Tunde Olaogun',
                postMessage: 'Duplicate echo',
            },
            {
                post_no: '955',
                id: 'u_1',
                fullName: 'Tunde Olaogun',
                postMessage: 'Own broadcast post',
            },
        ]);

        await waitFor(() => {
            expect(screen.getByText('Own broadcast post')).toBeTruthy();
        });
        expect(screen.queryByText(/new family memory shared/i)).toBeNull();
    });

    it('renders Facebook Reel link preview with decoded CDN URL, play badge, no-referrer, and collapses media box cleanly on image error', async () => {
        const fbReelPost = {
            post_no: '988',
            id: 'u_1',
            fullName: 'Wally Olaogun',
            postMessage: 'https://www.facebook.com/share/v/1FRX2SDq6t/',
            post_likes: 0,
            comments: [],
            images: [],
            videos: [],
            link_preview: {
                url: 'https://www.facebook.com/reel/1659146825685560/',
                original_url: 'https://www.facebook.com/share/v/1FRX2SDq6t/',
                title: '325K views | Reel by AI Savvy',
                description: 'Watch this reel on Facebook',
                image: 'https://scontent-man2-1.xx.fbcdn.net/v/t15.5256-10/840698712.jpg?stp=cmp610&amp;_nc_cat=106&amp;oh=00_AQ&amp;oe=6B078276',
                site_name: 'Facebook',
                domain: 'facebook.com',
                is_social_video: true,
                cta_label: 'Watch on Facebook →',
            },
        };

        globalThis.fetch = vi.fn(() =>
            Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers({ 'content-type': 'application/json' }),
                json: async () => ({ status: 'success', tags: [] }),
            })
        );

        const { container } = render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    initialPosts: [fbReelPost],
                    initialHasMore: false,
                }}
            />
        );

        const previewImg = container.querySelector('.link-preview-card__media img');
        expect(previewImg).toBeTruthy();
        expect(previewImg.getAttribute('src')).toBe(
            'https://scontent-man2-1.xx.fbcdn.net/v/t15.5256-10/840698712.jpg?stp=cmp610&_nc_cat=106&oh=00_AQ&oe=6B078276'
        );
        expect(previewImg.getAttribute('referrerpolicy') || previewImg.referrerPolicy).toBe('no-referrer');
        expect(container.querySelector('.link-preview-card__play-badge')).toBeTruthy();
        expect(screen.getByText('Watch on Facebook →')).toBeTruthy();

        // Raw URLs must NOT be displayed in the post caption or card footer when Rich Link Preview is rendered
        expect(container.querySelector('.post-text-body')).toBeNull();
        expect(screen.queryByText('https://www.facebook.com/share/v/1FRX2SDq6t/')).toBeNull();
        expect(screen.queryByText('https://www.facebook.com/reel/1659146825685560/')).toBeNull();

        // If CDN image ever fails/expires, the entire 16:9 media container collapses and reveals the Facebook icon tile
        fireEvent.error(previewImg);
        await waitFor(() => {
            expect(container.querySelector('.link-preview-card__media')).toBeNull();
            expect(container.querySelector('.link-preview-card__icon-tile .bi-facebook')).toBeTruthy();
        });
    });

    it('promotes Instagram Reel link_preview to native portrait video player with source bar and falls back cleanly on stream error', async () => {
        const igReelPost = {
            post_no: '991',
            id: 'u_1',
            fullName: 'Wally Olaogun',
            postMessage: 'https://www.instagram.com/reel/DUNGKnBCSdC/',
            post_likes: 0,
            comments: [],
            images: [],
            videos: [],
            link_preview: {
                url: 'https://www.instagram.com/reel/DUNGKnBCSdC/',
                original_url: 'https://www.instagram.com/reel/DUNGKnBCSdC/',
                title: 'DJ Banks (@djbanks) on Instagram Reels',
                description: 'Afrobeats & Amapiano live set in Falmouth!',
                image: '/public/uploads/link_previews/ig_clean_poster.jpg',
                video_url: '/resources/videos/external-stream?ig=DUNGKnBCSdC&sig=test_sig',
                proxied_video_url: '/resources/videos/external-stream?ig=DUNGKnBCSdC&sig=test_sig',
                aspect_ratio: '9 / 16',
                site_name: 'Instagram',
                domain: 'instagram.com',
                is_video: true,
                is_social_video: true,
                is_instagram: true,
                ig_shortcode: 'DUNGKnBCSdC',
                cta_label: 'Watch on Instagram →',
            },
        };

        globalThis.fetch = vi.fn(() =>
            Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers({ 'content-type': 'application/json' }),
                json: async () => ({ status: 'success', tags: [] }),
            })
        );

        const { container } = render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    initialPosts: [igReelPost],
                    initialHasMore: false,
                }}
            />
        );

        const videoEl = container.querySelector('video');
        expect(videoEl).toBeTruthy();
        expect(videoEl.getAttribute('src')).toBe('/resources/videos/external-stream?ig=DUNGKnBCSdC&sig=test_sig');
        expect(videoEl.getAttribute('poster')).toBe('/public/uploads/link_previews/ig_clean_poster.jpg');
        expect(container.querySelector('[data-testid="instagram-native-source-bar"]')).toBeTruthy();
        expect(screen.getByText('Afrobeats & Amapiano live set in Falmouth!')).toBeTruthy();

        // Simulate stream error -> falls back cleanly to portrait Instagram card without double play badge
        fireEvent.error(videoEl);
        await waitFor(() => {
            const fallbackCard = container.querySelector('[data-testid="instagram-video-fallback-card"]');
            expect(fallbackCard).toBeTruthy();
            expect(fallbackCard.querySelector('.link-preview-card__media--portrait')).toBeTruthy();
            expect(fallbackCard.querySelector('.link-preview-card__play-badge')).toBeTruthy();
        });
    });

    it('promotes Facebook Reel link_preview to native portrait video player with source bar and falls back cleanly on stream error', async () => {
        const fbNativeReelPost = {
            post_no: '992',
            id: 'u_1',
            fullName: 'Wally Olaogun',
            postMessage: 'https://www.facebook.com/share/r/1AGvntUbdm/',
            post_likes: 0,
            comments: [],
            images: [],
            videos: [],
            link_preview: {
                url: 'https://www.facebook.com/reel/1176514021862056/',
                original_url: 'https://www.facebook.com/share/r/1AGvntUbdm/',
                title: '41K views · 32 reactions | OpenArt AI',
                description: 'Create Your Next Scene on OpenArt.',
                image: '/public/uploads/link_previews/fb_clean_poster.jpg',
                video_url: '/resources/videos/external-stream?fb=1176514021862056&sig=test_sig',
                proxied_video_url: '/resources/videos/external-stream?fb=1176514021862056&sig=test_sig',
                aspect_ratio: '9 / 16',
                site_name: 'Facebook',
                domain: 'facebook.com',
                is_video: true,
                is_social_video: true,
                is_facebook: true,
                fb_video_id: '1176514021862056',
                cta_label: 'Watch on Facebook →',
            },
        };

        globalThis.fetch = vi.fn(() =>
            Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers({ 'content-type': 'application/json' }),
                json: async () => ({ status: 'success', tags: [] }),
            })
        );

        const { container } = render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    initialPosts: [fbNativeReelPost],
                    initialHasMore: false,
                }}
            />
        );

        const videoEl = container.querySelector('video');
        expect(videoEl).toBeTruthy();
        expect(videoEl.getAttribute('src')).toBe('/resources/videos/external-stream?fb=1176514021862056&sig=test_sig');
        expect(videoEl.getAttribute('poster')).toBe('/public/uploads/link_previews/fb_clean_poster.jpg');
        expect(container.querySelector('[data-testid="facebook-native-source-bar"]')).toBeTruthy();
        expect(screen.getByText('Create Your Next Scene on OpenArt.')).toBeTruthy();

        fireEvent.error(videoEl);
        await waitFor(() => {
            const fallbackCard = container.querySelector('[data-testid="facebook-video-fallback-card"]');
            expect(fallbackCard).toBeTruthy();
            expect(fallbackCard.querySelector('.link-preview-card__media--portrait')).toBeTruthy();
            expect(fallbackCard.querySelector('.link-preview-card__play-badge')).toBeTruthy();
        });
    });

    it('renders Instagram fallback card in 4:5 portrait and suppresses duplicate play badge on cmp1 thumbnails', async () => {
        const igFallbackPost = {
            post_no: '992',
            id: 'u_1',
            fullName: 'Wally Olaogun',
            postMessage: 'https://www.instagram.com/reel/DUNGKnBCSdC/',
            post_likes: 0,
            comments: [],
            images: [],
            videos: [],
            link_preview: {
                url: 'https://www.instagram.com/reel/DUNGKnBCSdC/',
                original_url: 'https://www.instagram.com/reel/DUNGKnBCSdC/',
                title: 'DJ Banks on Instagram',
                description: 'Watch this reel on Instagram',
                image: 'https://scontent.cdninstagram.com/v/t51.71878-15/626369314_n.jpg?stp=cmp1_dst-jpg_e35_s640x640_tt6',
                site_name: 'Instagram',
                domain: 'instagram.com',
                is_video: false,
                is_social_video: true,
                is_instagram: true,
                cta_label: 'Watch on Instagram →',
            },
        };

        globalThis.fetch = vi.fn(() =>
            Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers({ 'content-type': 'application/json' }),
                json: async () => ({ status: 'success', tags: [] }),
            })
        );

        const { container } = render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    initialPosts: [igFallbackPost],
                    initialHasMore: false,
                }}
            />
        );

        expect(container.querySelector('.link-preview-card__media--portrait')).toBeTruthy();
        expect(container.querySelector('.link-preview-card__play-badge')).toBeNull();
    });

    it('hides redundant BBC raw URL from post caption and card footer when Rich Link Preview card is rendered', async () => {
        const bbcPost = {
            post_no: '989',
            id: 'u_1',
            fullName: 'Wally Olaogun',
            postMessage: 'https://www.bbc.co.uk/news/articles/c6jreyqgw4e9o',
            post_likes: 0,
            comments: [],
            images: [],
            videos: [],
            link_preview: {
                url: 'https://www.bbc.co.uk/news/articles/c6jreyqgw4e9o',
                original_url: 'https://www.bbc.co.uk/news/articles/c6jreyqgw4e9o',
                title: 'Andy Burnham: UK to explore even closer ties with EU after agreeing deal',
                description: 'The UK-EU deal agreed on Friday covers British food exports, emissions trading and a youth experience scheme.',
                image: 'https://ichef.bbci.co.uk/news/1024/branded_news/sample.jpg',
                site_name: 'BBC News',
                domain: 'bbc.co.uk',
                is_social_video: false,
                cta_label: 'Read Article →',
            },
        };

        globalThis.fetch = vi.fn(() =>
            Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers({ 'content-type': 'application/json' }),
                json: async () => ({ status: 'success', tags: [] }),
            })
        );

        const { container } = render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    initialPosts: [bbcPost],
                    initialHasMore: false,
                }}
            />
        );

        expect(
            screen.getByText('Andy Burnham: UK to explore even closer ties with EU after agreeing deal')
        ).toBeTruthy();
        expect(container.querySelector('.post-text-body')).toBeNull();
        expect(screen.queryByText('https://www.bbc.co.uk/news/articles/c6jreyqgw4e9o')).toBeNull();
    });

    it('renders single portrait/poster photo uncropped with contain and falls back cleanly on image error', async () => {
        const posterPost = {
            post_no: '990',
            id: 'u_1',
            fullName: 'Wally Olaogun',
            postMessage: '',
            post_likes: 0,
            comments: [],
            images: ['/resources/images/posts/idecide-poster.jpg'],
            videos: [],
        };

        globalThis.fetch = vi.fn(() =>
            Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers({ 'content-type': 'application/json' }),
                json: async () => ({ status: 'success', tags: [] }),
            })
        );

        const { container } = render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    initialPosts: [posterPost],
                    initialHasMore: false,
                }}
            />
        );

        const stage = container.querySelector('.post-media-stage');
        const img = container.querySelector('img.post-media-first-img');
        expect(stage).toBeTruthy();
        expect(stage.style.aspectRatio).toBe('auto');
        expect(stage.style.width).toBe('100%');
        expect(img).toBeTruthy();
        expect(img.style.width).toBe('100%');
        expect(img.style.height).toBe('auto');
        expect(img.style.objectFit).toBe('contain');
        expect(img.getAttribute('referrerpolicy') || img.referrerPolicy).toBe('no-referrer');

        const animateBtn = container.querySelector('button[title*="Animate this photo"]');
        expect(animateBtn).toBeTruthy();
        fireEvent.click(animateBtn);
        await waitFor(() => {
            expect(screen.getByText('View Original')).toBeTruthy();
            expect(screen.getByText('😂 Joyful Laugh')).toBeTruthy();
        });
        const closeLightboxBtn = screen.getByLabelText('Close lightbox');
        fireEvent.click(closeLightboxBtn);

        fireEvent.error(img);
        await waitFor(() => {
            expect(container.querySelector('.post-media-stage__fallback')).toBeTruthy();
            expect(screen.getByText('Photo unavailable')).toBeTruthy();
        });
    });

    it('excludes YouTube URLs, mobile YouTube/TikTok URLs, and Facebook share URLs stored in post_img0 from images', () => {
        const posts = [
            {
                post_no: '9901',
                id: 'u_1',
                fullName: 'Wally Olaogun',
                postMessage: '',
                post_img0: 'https://www.youtube.com/shorts/dQw4w9WgXcQ',
                post_likes: 0,
                comments: [],
            },
            {
                post_no: '9902',
                id: 'u_1',
                fullName: 'Wally Olaogun',
                postMessage: '',
                post_img0: 'https://m.youtube.com/watch?v=dQw4w9WgXcQ',
                post_likes: 0,
                comments: [],
            },
            {
                post_no: '9903',
                id: 'u_1',
                fullName: 'Wally Olaogun',
                postMessage: '',
                post_img0: 'https://www.facebook.com/share/r/1ABCdef234/',
                post_likes: 0,
                comments: [],
            },
        ];

        const { container } = render(
            <FeedShell
                bootstrap={{
                    currentUserId: 'u_1',
                    currentUserName: 'Wally Olaogun',
                    initialPosts: posts,
                    initialHasMore: false,
                }}
            />
        );

        expect(container.querySelector('img.post-media-first-img')).toBeNull();
        expect(screen.queryByText('Photo unavailable')).toBeNull();
        expect(container.querySelector('.post-media-stage__fallback')).toBeNull();
    });

    it('renders 3D Living Family Emojis (:id_3d: & ar_emoji) and Me-Stickers (:me_reaction@uid:) interactively without raw token text', async () => {
        const tapLive = vi.fn();
        const tapSticker = vi.fn();
        window.AtgEmojiEngine = { tapLive, tapSticker };
        window.ATG_LIVING_EMOJIS = {
            catalog: [{ id: 'family_roots_3d', title: 'Family Roots' }],
            toneable: [],
            tones: [],
        };

        const emojiPost = {
            post_no: '991',
            id: 'u_1',
            fullName: 'Wally Olaogun',
            postMessage: ':family_roots_3d: :me_love@u_1:',
            ar_emoji: 'family_roots_3d',
            post_likes: 0,
            comments: [
                {
                    comment_no: 'c_991',
                    post_no: '991',
                    id: 'u_2',
                    fullName: 'Bisi Olaogun',
                    comment: 'Sending love :family_roots_3d:',
                    reactions: [{ label: 'love', count: 2 }],
                    user_reaction: null,
                    date_created: '2026-11-22T12:00:00Z',
                },
            ],
            images: [],
            videos: [],
        };

        globalThis.fetch = vi.fn(() =>
            Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers({ 'content-type': 'application/json' }),
                json: async () => ({ status: 'success', tags: [] }),
            })
        );

        const { container } = render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    initialPosts: [emojiPost],
                    initialHasMore: false,
                }}
            />
        );

        const liveEmoji = container.querySelector('.atg-live-emoji--jumbo');
        const meSticker = container.querySelector('[data-testid="me-sticker"].atg-me-sticker--jumbo');
        expect(liveEmoji).toBeTruthy();
        expect(meSticker).toBeTruthy();
        expect(screen.queryByText(/:family_roots_3d:/)).toBeNull();

        fireEvent.click(liveEmoji);
        fireEvent.click(meSticker);
        expect(tapLive).toHaveBeenCalledWith(liveEmoji, 'family_roots_3d');
        expect(tapSticker).toHaveBeenCalledWith(meSticker, 'love');

        delete window.AtgEmojiEngine;
        delete window.ATG_LIVING_EMOJIS;
    });

    it('keeps PostCard reaction dock open across hover-gap grace window and renders 34px comment reactions + summary pill', async () => {
        const postWithComment = {
            post_no: '992',
            id: 'u_1',
            fullName: 'Wally Olaogun',
            postMessage: 'Sunday dinner',
            post_likes: 1,
            user_reaction: null,
            comments: [
                {
                    comment_no: 'c_992',
                    post_no: '992',
                    id: 'u_2',
                    fullName: 'Bisi Olaogun',
                    comment: 'Delicious!',
                    reactions: [{ label: 'love', count: 3 }],
                    user_reaction: null,
                    date_created: '2026-11-22T12:00:00Z',
                },
            ],
            images: [],
            videos: [],
        };

        globalThis.fetch = vi.fn(() =>
            Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers({ 'content-type': 'application/json' }),
                json: async () => ({ status: 'success', tags: [] }),
            })
        );

        const { container } = render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    initialPosts: [postWithComment],
                    initialHasMore: false,
                }}
            />
        );

        // Hover post reaction button, trigger mouseLeave (simulating 8px gap) and verify dock stays open during 180ms grace
        const reactTrigger = screen.getByRole('button', { name: 'React to this post' });
        fireEvent.mouseEnter(reactTrigger);
        fireEvent.mouseLeave(reactTrigger.parentElement);
        const lovePostBtn = screen.getByRole('button', { name: 'Love' });
        expect(lovePostBtn).toBeTruthy();
        fireEvent.click(lovePostBtn);
        expect(globalThis.fetch).toHaveBeenCalledWith(
            expect.stringContaining('/profileCard/postLikes?postNo=992&reaction=love'),
            expect.any(Object)
        );

        // Comment reaction summary pill shows 20px SVG + count 3
        const summaryPill = container.querySelector('[data-testid="comment-reaction-summary"]');
        expect(summaryPill).toBeTruthy();
        expect(summaryPill.textContent).toContain('3');

        // Open comment reaction dock -> verify 34px SVG + optimistic count bump to 4
        const commentReactBtn = screen.getByRole('button', { name: 'React' });
        fireEvent.click(commentReactBtn);
        const commentDock = container.querySelector('.comment-reaction-float-bar');
        expect(commentDock).toBeTruthy();
        const svg34 = commentDock.querySelector('svg[width="34"][height="34"]');
        expect(svg34).toBeTruthy();
        const commentLoveBtn = commentDock.querySelector('button[aria-label="Love"]');
        fireEvent.click(commentLoveBtn);

        await waitFor(() => {
            expect(container.querySelector('[data-testid="comment-reaction-summary"]').textContent).toContain('4');
        });
    });

    it('restores Family GIF picker and multi-tab Emoji picker in CommentThread and submits gif_url', async () => {
        const postForGif = {
            post_no: '993',
            id: 'u_1',
            fullName: 'Wally Olaogun',
            postMessage: 'Family reunion!',
            post_likes: 0,
            comments: [],
            images: [],
            videos: [],
        };

        globalThis.fetch = vi.fn((url) => {
            if (String(url).includes('/postCommentProfile')) {
                return Promise.resolve({
                    ok: true,
                    status: 200,
                    headers: new Headers({ 'content-type': 'application/json' }),
                    json: async () => ({
                        status: 'success',
                        message: {
                            comment_no: 'c_new_993',
                            post_no: '993',
                            comment: 'So excited!',
                            gif_url: '/images/brand/gifs/atg_heritage_tree_bloom.gif',
                        },
                    }),
                });
            }
            return Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers({ 'content-type': 'application/json' }),
                json: async () => ({ status: 'success', tags: [] }),
            });
        });

        render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    initialPosts: [postForGif],
                    initialHasMore: false,
                }}
            />
        );

        // Expand comments
        fireEvent.click(screen.getByRole('button', { name: 'Comment on this post' }));

        // Open GIF picker (lazy-loaded)
        const gifBtn = screen.getByTestId('comment-gif-btn');
        fireEvent.click(gifBtn);

        await waitFor(() => {
            expect(screen.getByTestId('emoji-gif-picker')).toBeTruthy();
            expect(screen.getByTestId('comment-gif-picker')).toBeTruthy();
        });

        // Verify Standard, Living, Me, and GIFs tabs exist
        expect(screen.getByTestId('comment-emoji-tab-standard')).toBeTruthy();
        expect(screen.getByTestId('comment-emoji-tab-living')).toBeTruthy();
        expect(screen.getByTestId('comment-emoji-tab-me')).toBeTruthy();
        expect(screen.getByTestId('comment-emoji-tab-gif')).toBeTruthy();

        // Regression test: clicking "🙋 Me" tab when AtgEmojiEngine.getMeStickers uses `this._meStickers`
        // must NOT crash IslandErrorBoundary or unmount the comment box
        window.AtgEmojiEngine = {
            _meStickers: null,
            getMeStickers: function () {
                if (!this._meStickers) {
                    this._meStickers = Promise.resolve({
                        available: true,
                        stickers: [
                            { reaction: 'hello', label: 'Wave Hello', url: '/api/emoji/avatar-sticker/u_1/hello', token: ':me_hello@u_1:' },
                        ],
                    });
                }
                return this._meStickers;
            },
        };
        fireEvent.click(screen.getByTestId('comment-emoji-tab-me'));
        await waitFor(() => {
            expect(screen.getByTestId('comment-me-grid')).toBeTruthy();
            expect(screen.getByRole('button', { name: /Add my avatar: Wave Hello/i })).toBeTruthy();
            expect(screen.getByLabelText('Write a comment')).toBeTruthy();
        });
        delete window.AtgEmojiEngine;

        // Switch back to GIFs tab and pick first Family GIF
        fireEvent.click(screen.getByTestId('comment-emoji-tab-gif'));
        const firstGifBtn = screen.getByRole('button', { name: /Select GIF: Heritage Tree/i });
        fireEvent.click(firstGifBtn);

        expect(screen.getByTestId('comment-gif-preview')).toBeTruthy();

        // Submit comment with GIF and visual Living 3D Emoji chip (no raw :family_hearth_3d: in input)
        const input = screen.getByLabelText('Write a comment');
        fireEvent.input(input, { target: { value: 'So excited! :family_hearth_3d:' } });
        expect(input.value).toBe('So excited! ');
        expect(screen.getByTestId('comment-living-emoji-preview')).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Send' }));

        await waitFor(() => {
            expect(globalThis.fetch).toHaveBeenCalledWith(
                '/postCommentProfile',
                expect.objectContaining({ method: 'POST' })
            );
            expect(screen.getByTestId('comment-gif')).toBeTruthy();
        });

        // Clicking Share on own post opens SharePortalModal with WhatsApp and Social Media channels
        fireEvent.click(screen.getByRole('button', { name: 'Share this memory' }));
        await waitFor(() => {
            expect(screen.getByTestId('share-portal-modal')).toBeTruthy();
        });
        const waCta = screen.getByTestId('share-portal-whatsapp-cta');
        expect(waCta.getAttribute('href')).toContain('https://api.whatsapp.com/send?text=');
        expect(decodeURIComponent(waCta.getAttribute('href'))).toContain('/post/993');
        expect(screen.getByTestId('share-channel-facebook').getAttribute('href')).toContain('facebook.com/sharer/sharer.php');
        expect(screen.getByTestId('share-channel-x').getAttribute('href')).toContain('twitter.com/intent/tweet');
        expect(screen.getByTestId('share-channel-linkedin').getAttribute('href')).toContain('linkedin.com/sharing/share-offsite');
        expect(screen.getByTestId('share-channel-telegram').getAttribute('href')).toContain('t.me/share/url');
        fireEvent.click(screen.getByTestId('close-share-portal'));
        expect(screen.queryByTestId('share-portal-modal')).toBeNull();
    });

    it('renders post and comment view counts and opens ViewersModal when author clicks views', async () => {
        const postWithViews = {
            post_no: '994',
            id: 'u_1',
            fullName: 'Wally Olaogun',
            postMessage: 'Family milestone!',
            post_likes: 0,
            views_count: 9,
            comments: [
                {
                    comment_no: 'c_994',
                    post_no: '994',
                    id: 'u_1',
                    fullName: 'Wally Olaogun',
                    comment: 'Thanks everyone!',
                    views_count: 7,
                    reactions: [],
                    date_created: '2026-11-22T12:00:00Z',
                },
            ],
            images: [],
            videos: [],
        };

        globalThis.fetch = vi.fn((url) => {
            if (String(url).includes('/api/posts/994/viewers')) {
                return Promise.resolve({
                    ok: true,
                    status: 200,
                    headers: new Headers({ 'content-type': 'application/json' }),
                    json: async () => ({
                        status: 'success',
                        views_count: 9,
                        viewers: [{ id: 'u_2', firstName: 'Bisi', lastName: 'Olaogun' }],
                    }),
                });
            }
            return Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers({ 'content-type': 'application/json' }),
                json: async () => ({ status: 'success', tags: [] }),
            });
        });

        const { container } = render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    initialPosts: [postWithViews],
                    initialHasMore: false,
                }}
            />
        );

        const postViewsBtn = container.querySelector('button.post-views-count');
        expect(postViewsBtn).toBeTruthy();
        expect(postViewsBtn.textContent).toContain('9 views');

        const commentViewsBtn = container.querySelector('button.comment-views-count');
        expect(commentViewsBtn).toBeTruthy();
        expect(commentViewsBtn.textContent).toContain('7 views');

        fireEvent.click(postViewsBtn);
        await waitFor(() => {
            expect(screen.getByTestId('viewers-modal')).toBeTruthy();
            expect(screen.getByText('Bisi Olaogun')).toBeTruthy();
        });
    });

    it('renders :family_crest_3d: as Generational Crest living emoji alongside Facebook link_preview without literal shortcode text', async () => {
        window.ATG_LIVING_EMOJIS = {
            catalog: [{ id: 'family_crest_3d', title: 'Generational Crest' }],
            toneable: [],
            tones: [],
        };

        const fbEmojiPost = {
            post_no: '995',
            id: 'u_1',
            fullName: 'Wally Olaogun',
            postFamCode: 'OLA001',
            target_scope: 'birth',
            postMessage: ':family_crest_3d:\nhttps://www.facebook.com/share/v/123456/',
            link_preview: {
                url: 'https://www.facebook.com/share/v/123456/',
                original_url: 'https://www.facebook.com/share/v/123456/',
                domain: 'facebook.com',
                site_name: 'Facebook',
                title: 'Damiloju Celebration',
                image: 'https://example.com/fb-thumb.jpg',
                is_social_video: true,
                frame_blocked: true,
            },
            post_likes: 0,
            comments: [],
            images: [],
            videos: [],
        };

        globalThis.fetch = vi.fn(() =>
            Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers({ 'content-type': 'application/json' }),
                json: async () => ({ status: 'success', tags: [] }),
            })
        );

        const { container } = render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    initialPosts: [fbEmojiPost],
                    initialHasMore: false,
                }}
            />
        );

        try {
            const img = container.querySelector('.atg-live-emoji--jumbo img.atg-3d-emoji');
            expect(img).toBeTruthy();
            expect(img.getAttribute('src')).toBe('/public/img/emoji/family_crest_3d.svg?v=20261107a');
            expect(img.getAttribute('alt')).toBe('Generational Crest');
            expect(screen.queryByText(/:family_crest_3d:/)).toBeNull();
            expect(container.querySelector('.link-preview-card')).toBeTruthy();
        } finally {
            delete window.ATG_LIVING_EMOJIS;
        }
    });

    it('renders attached ar_emoji on link-preview and photo posts even when caption text is empty', async () => {
        window.ATG_LIVING_EMOJIS = {
            catalog: [{ id: 'family_crest_3d', title: 'Generational Crest' }],
            toneable: [],
            tones: [],
        };

        const linkOnlyArPost = {
            post_no: '996',
            id: 'u_1',
            fullName: 'Wally Olaogun',
            postMessage: 'https://www.facebook.com/share/v/999/',
            ar_emoji: 'family_crest_3d',
            link_preview: {
                url: 'https://www.facebook.com/share/v/999/',
                domain: 'facebook.com',
                site_name: 'Facebook',
                title: 'Family Reunion Clip',
                image: 'https://example.com/fb-999.jpg',
                is_social_video: true,
            },
            post_likes: 0,
            comments: [],
            images: [],
            videos: [],
        };

        const photoOnlyArPost = {
            post_no: '997',
            id: 'u_1',
            fullName: 'Wally Olaogun',
            postMessage: '',
            ar_emoji: 'family_crest_3d',
            post_likes: 0,
            comments: [],
            images: ['/img/sample1.jpg'],
            videos: [],
        };

        globalThis.fetch = vi.fn(() =>
            Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers({ 'content-type': 'application/json' }),
                json: async () => ({ status: 'success', tags: [] }),
            })
        );

        const { container } = render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    initialPosts: [linkOnlyArPost, photoOnlyArPost],
                    initialHasMore: false,
                }}
            />
        );

        try {
            const imgs = container.querySelectorAll('.atg-live-emoji--jumbo img.atg-3d-emoji[alt="Generational Crest"]');
            expect(imgs.length).toBe(2);
            expect(screen.queryByText(/:family_crest_3d:/)).toBeNull();
        } finally {
            delete window.ATG_LIVING_EMOJIS;
        }
    });

    it('renders :family_crest_3d: as an image when window.ATG_LIVING_EMOJIS.catalog is empty', async () => {
        window.ATG_LIVING_EMOJIS = {
            catalog: [],
            toneable: [],
            tones: [],
        };

        const emptyCatalogPost = {
            post_no: '998',
            id: 'u_1',
            fullName: 'Wally Olaogun',
            postMessage: 'Heritage pride :family_crest_3d:',
            post_likes: 0,
            comments: [],
            images: [],
            videos: [],
        };

        globalThis.fetch = vi.fn(() =>
            Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers({ 'content-type': 'application/json' }),
                json: async () => ({ status: 'success', tags: [] }),
            })
        );

        const { container } = render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    initialPosts: [emptyCatalogPost],
                    initialHasMore: false,
                }}
            />
        );

        try {
            const img = container.querySelector('.atg-live-emoji img.atg-3d-emoji');
            expect(img).toBeTruthy();
            expect(img.getAttribute('src')).toBe('/public/img/emoji/family_crest_3d.svg?v=20261107a');
            expect(img.getAttribute('alt')).toBe('Family Crest');
            expect(screen.queryByText(/:family_crest_3d:/)).toBeNull();
        } finally {
            delete window.ATG_LIVING_EMOJIS;
        }
    });

    it('preserves visual 3D emoji spans in #postMessageEditor via syncTextareaToEditor when editing a post', async () => {
        const editableEmojiPost = {
            post_no: '999',
            id: 'u_1',
            fullName: 'Wally Olaogun',
            postMessage: 'Checking in :family_crest_3d:',
            post_likes: 0,
            comments: [],
            images: [],
            videos: [],
        };

        const editPostNo = document.createElement('input');
        editPostNo.id = 'editPostNo';
        const textarea = document.createElement('textarea');
        textarea.id = 'postMessage';
        const editor = document.createElement('div');
        editor.id = 'postMessageEditor';
        const modalEl = document.createElement('div');
        modalEl.id = 'postModal';
        const notice = document.createElement('div');
        notice.id = 'editPostNotice';
        notice.classList.add('d-none');
        document.body.append(editPostNo, textarea, editor, modalEl, notice);

        const showSpy = vi.fn();
        window.bootstrap = {
            Modal: {
                getOrCreateInstance: vi.fn(() => ({ show: showSpy })),
            },
        };
        window.syncTextareaToEditor = vi.fn(() => {
            editor.innerHTML = 'Checking in <span class="atg-emoji-container atg-live-emoji" data-emoji-id="family_crest_3d"><img src="/img/emoji/family_crest_3d.svg"></span>';
        });

        globalThis.fetch = vi.fn(() =>
            Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers({ 'content-type': 'application/json' }),
                json: async () => ({ status: 'success', tags: [] }),
            })
        );

        render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    initialPosts: [editableEmojiPost],
                    initialHasMore: false,
                }}
            />
        );

        try {
            fireEvent.click(screen.getByRole('button', { name: 'Post options' }));
            fireEvent.click(screen.getByRole('button', { name: 'Edit Post' }));

            expect(window.syncTextareaToEditor).toHaveBeenCalledWith(true);
            expect(textarea.value).toBe('Checking in :family_crest_3d:');
            expect(editor.querySelector('[data-emoji-id="family_crest_3d"]')).toBeTruthy();
            expect(editor.textContent).not.toContain(':family_crest_3d:');
            expect(showSpy).toHaveBeenCalled();
        } finally {
            editPostNo.remove();
            textarea.remove();
            editor.remove();
            modalEl.remove();
            notice.remove();
            delete window.bootstrap;
            delete window.syncTextareaToEditor;
        }
    });

    it('renders cohesive CommentThread composer tools, themeable comment bubbles, active send state, and file attachment chip', async () => {
        const postWithExistingComment = {
            post_no: '1000',
            id: 'u_1',
            fullName: 'Wally Olaogun',
            postMessage: 'Typical day creating value for the world',
            post_likes: 0,
            comments: [
                {
                    comment_no: 'c_1000',
                    post_no: '1000',
                    id: 'u_2',
                    firstName: 'Kemi',
                    lastName: 'Olaogun',
                    fullName: 'Kemi Olaogun',
                    comment: 'Love this!',
                    reactions: [],
                    date_created: '2026-11-22T12:00:00Z',
                },
            ],
            images: [],
            videos: [],
        };

        globalThis.fetch = vi.fn(() =>
            Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers({ 'content-type': 'application/json' }),
                json: async () => ({ status: 'success', tags: [] }),
            })
        );

        const { container } = render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    initialPosts: [postWithExistingComment],
                    initialHasMore: false,
                }}
            />
        );

        // Themeable comment bubble with no hardcoded inline light background
        const bubble = container.querySelector('.comment-bubble-box');
        expect(bubble).toBeTruthy();
        expect(bubble.style.backgroundColor).toBe('');
        const authorEl = bubble.querySelector('.comment-bubble-author');
        expect(authorEl).toBeTruthy();
        expect(authorEl.textContent).toBe('Kemi Olaogun');

        // Expand composer
        fireEvent.click(screen.getByRole('button', { name: 'Comment on this post' }));

        const toolsWrap = container.querySelector('.comment-composer__tools');
        expect(toolsWrap).toBeTruthy();
        const emojiBtn = toolsWrap.querySelector('button[aria-label="Add emoji"]');
        const gifBtn = toolsWrap.querySelector('[data-testid="comment-gif-btn"]');
        expect(emojiBtn).toBeTruthy();
        expect(gifBtn).toBeTruthy();
        expect(gifBtn.previousElementSibling).toBe(emojiBtn);

        const sendBtn = screen.getByRole('button', { name: 'Send' });
        expect(sendBtn.disabled).toBe(true);
        expect(sendBtn.classList.contains('is-active')).toBe(false);

        const input = screen.getByLabelText('Write a comment');
        fireEvent.input(input, { target: { value: 'So inspiring!' } });
        expect(sendBtn.disabled).toBe(false);
        expect(sendBtn.classList.contains('is-active')).toBe(true);

        // Attach a file inside .comment-composer__field and remove it cleanly
        fireEvent.input(input, { target: { value: '' } });
        expect(sendBtn.disabled).toBe(true);

        const fileInput = toolsWrap.querySelector('input[type="file"]');
        const mockFile = new File(['hello'], 'family-note.pdf', { type: 'application/pdf' });
        fireEvent.change(fileInput, { target: { files: [mockFile] } });

        const previewChip = container.querySelector('.comment-composer__field [data-testid="comment-file-preview"]');
        expect(previewChip).toBeTruthy();
        expect(previewChip.textContent).toContain('family-note.pdf');
        expect(sendBtn.disabled).toBe(false);
        expect(sendBtn.classList.contains('is-active')).toBe(true);

        fireEvent.click(screen.getByRole('button', { name: 'Remove attachment' }));
        expect(container.querySelector('[data-testid="comment-file-preview"]')).toBeNull();
        expect(sendBtn.disabled).toBe(true);
    });

    it('BRATS Regression Guard: supports _x_dataStack programmatic bridge, In-Feed 3D Stage Converter, bare image URL resolution, and 2-reply thread collapsing', async () => {
        globalThis.fetch = vi.fn(() =>
            Promise.resolve({
                ok: true,
                status: 200,
                headers: { get: () => 'application/json' },
                json: () => Promise.resolve({ status: 'success', message: { post_style: 'aurora_prism' } }),
            })
        );

        const initialPost = {
            post_no: '3001',
            id: 'u_owner',
            firstName: 'Wally',
            lastName: 'Olaogun',
            postMessage: 'Family heritage text post',
            images: [],
            videos: [],
            comments: [
                { comment_no: 'c1', post_no: '3001', id: 'u_2', firstName: 'Ayo', comment: 'Root comment', parent_comment_no: null },
                { comment_no: 'c2', post_no: '3001', id: 'u_3', firstName: 'Bisi', comment: 'Reply 1', parent_comment_no: 'c1' },
                { comment_no: 'c3', post_no: '3001', id: 'u_4', firstName: 'Tunde', comment: 'Reply 2', parent_comment_no: 'c1' },
                { comment_no: 'c4', post_no: '3001', id: 'u_5', firstName: 'Kemi', comment: 'Reply 3', parent_comment_no: 'c1' },
            ],
        };

        const { container } = render(
            <FeedShell
                bootstrap={{
                    userId: 'u_owner',
                    firstName: 'Wally',
                    lastName: 'Olaogun',
                    csrfToken: 'csrf_brats',
                    initialPosts: [initialPost],
                    initialHasMore: false,
                }}
            />
        );

        // 1. Own text post renders In-Feed 3D Stage Converter
        const stageConverter = container.querySelector('#post3001 [data-testid="infeed-stage-converter"]');
        expect(stageConverter).toBeTruthy();

        // 2. Thread with 3 replies collapses to 2 visible replies + "View 1 more reply" toggle, then expands and collapses
        expect(container.querySelectorAll('#post3001 [data-reply="true"]').length).toBe(2);
        const toggleBtn = container.querySelector('#post3001 [data-testid="thread-collapse-toggle"]');
        expect(toggleBtn).toBeTruthy();
        expect(toggleBtn.textContent).toMatch(/View 1 more reply/);
        fireEvent.click(toggleBtn);
        expect(container.querySelectorAll('#post3001 [data-reply="true"]').length).toBe(3);
        expect(toggleBtn.textContent).toBe('Collapse replies');

        // 3. Programmatic _x_dataStack bridge supports posts.unshift (link-only + bare image filename) & openLightbox
        const feedRootEl = container.querySelector('.feed-posts-container');
        expect(feedRootEl._x_dataStack).toBeTruthy();
        const bridge = feedRootEl._x_dataStack[0];

        bridge.posts.unshift({
            post_no: 9999992,
            id: 'u_owner',
            is_own_post: true,
            fullName: 'E2E Link Tester',
            postMessage: 'https://example.com/family-reunion',
            displayMessage: 'https://example.com/family-reunion',
            images: [],
            videos: [],
            link_preview: {
                url: 'https://example.com/family-reunion',
                original_url: 'https://example.com/family-reunion',
                domain: 'example.com',
                title: 'Annual Family Reunion 2026',
            },
        });

        await waitFor(() => {
            expect(container.querySelector('#post9999992 .link-preview-card')).toBeTruthy();
        });
        // Link-only post suppresses 3D stage converter
        expect(container.querySelector('#post9999992 [data-testid="infeed-stage-converter"]')).toBeNull();

        bridge.posts.unshift({
            post_no: 9999991,
            id: 'u_owner',
            fullName: 'E2E Image Tester',
            postMessage: 'Testing 404 image path',
            images: ['missing-e2e-404-test.jpg'],
            videos: [],
        });

        await waitFor(() => {
            const img = container.querySelector('#post9999991 img.post-media-first-img');
            expect(img).toBeTruthy();
            expect(img.getAttribute('src')).toContain('/resources/images/post/missing-e2e-404-test.jpg');
        });
    });

    it('renders Multi-Photo Posts in full-bleed Hero Carousel with 1 / N badge, next/prev chevrons, pagination dots, and quick-select filmstrip instead of tiny thumbnails', async () => {
        globalThis.fetch = vi.fn(() =>
            Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers({ 'content-type': 'application/json' }),
                json: async () => ({ status: 'success', tags: [] }),
            })
        );

        const threePhotoPost = {
            post_no: '4001',
            id: 'u_1',
            fullName: 'Ajibike Olaogun',
            postFamCode: 'OLA001',
            target_scope: 'married',
            postMessage: 'Birthday celebration with the family!',
            post_likes: 3,
            comments: [],
            images: ['/img/bday1.jpg', '/img/bday2.jpg', '/img/bday3.jpg'],
            videos: [],
        };

        const { container } = render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    initialPosts: [threePhotoPost],
                    initialHasMore: false,
                }}
            />
        );

        const carousel = container.querySelector('#post4001 [data-testid="feed-multi-photo-carousel"]');
        expect(carousel).toBeTruthy();

        const stage = carousel.querySelector('.post-media-stage');
        expect(stage).toBeTruthy();
        expect(stage.style.minHeight).toBe('340px');
        expect(stage.style.maxHeight).toBe('640px');

        const counter = carousel.querySelector('.carousel-counter-text');
        expect(counter).toBeTruthy();
        expect(counter.textContent).toBe('1 / 3');

        // Initially at slide 0 -> prev button hidden, next button visible
        expect(carousel.querySelector('.carousel-nav-prev')).toBeNull();
        const nextBtn = carousel.querySelector('.carousel-nav-next');
        expect(nextBtn).toBeTruthy();

        fireEvent.click(nextBtn);
        expect(counter.textContent).toBe('2 / 3');
        expect(carousel.querySelector('.carousel-nav-prev')).toBeTruthy();

        // Filmstrip thumbnails allow jumping directly to slide 3
        const filmstrip = carousel.querySelector('[data-testid="feed-multi-photo-filmstrip"]');
        expect(filmstrip).toBeTruthy();
        const thumb3 = screen.getByRole('button', { name: 'Select photo 3 of 3' });
        fireEvent.click(thumb3);
        expect(counter.textContent).toBe('3 / 3');
        expect(thumb3.getAttribute('aria-pressed')).toBe('true');

        // Pagination dot 1 jumps back to slide 1
        fireEvent.click(screen.getByRole('button', { name: 'Go to photo 1' }));
        expect(counter.textContent).toBe('1 / 3');
    });

    it('renders inline reply composer directly below the comment being replied to and submits parent_comment_no', async () => {
        globalThis.fetch = vi.fn((url) => {
            if (String(url).includes('/postCommentProfile')) {
                return Promise.resolve({
                    ok: true,
                    status: 200,
                    headers: new Headers({ 'content-type': 'application/json' }),
                    json: async () => ({
                        status: 'success',
                        message: { comment_no: '9002', comment: 'Inline reply worked!', parent_comment_no: '501' },
                    }),
                });
            }
            return Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers({ 'content-type': 'application/json' }),
                json: async () => ({ status: 'success', tags: [] }),
            });
        });

        const { container } = render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    initialPosts: [samplePost],
                    initialHasMore: false,
                }}
            />
        );

        const targetComment = container.querySelector('#comment501');
        expect(targetComment).toBeTruthy();

        fireEvent.click(screen.getByTestId('comment-reply-btn'));

        // Inline reply composer appears directly inside #comment501 (not at the top composer)
        const inlineReplyBox = targetComment.querySelector('[data-testid="inline-reply-composer"]');
        expect(inlineReplyBox).toBeTruthy();
        expect(inlineReplyBox.textContent).toContain('Replying to Kemi Olaogun');

        const replyInput = screen.getByLabelText('Write a reply');
        fireEvent.input(replyInput, { target: { value: 'Inline reply worked!' } });
        fireEvent.click(screen.getByLabelText('Send reply'));

        await waitFor(() => {
            expect(globalThis.fetch).toHaveBeenCalledWith(
                '/postCommentProfile',
                expect.objectContaining({ method: 'POST' })
            );
            expect(screen.getByText('Inline reply worked!')).toBeTruthy();
        });
        expect(targetComment.querySelector('[data-testid="inline-reply-composer"]')).toBeNull();
    });

    it('allows sharing Family Historian milestone posts via SharePortalModal', async () => {
        const historianPost = {
            post_no: '369',
            id: 'FAMILY_HISTORIAN',
            is_historian: true,
            fullName: 'Family Historian',
            postMessage: "🎂 Upcoming Birthday in 5 Days (Nov 28, 2026): Temitope Olaogun's Birthday!",
            post_img0: 'historian_milestone_spotlight_a819c1cdd768.jpg',
            post_likes: 0,
            views_count: 1,
            comments: [],
            date_created: '2026-11-23 15:00:43',
        };

        render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    initialPosts: [historianPost],
                    initialHasMore: false,
                }}
            />
        );

        const shareBtn = screen.getByRole('button', { name: 'Share this memory' });
        expect(shareBtn).toBeTruthy();
        fireEvent.click(shareBtn);

        await waitFor(() => {
            expect(screen.getByTestId('share-portal-modal')).toBeTruthy();
        });
        const waCta = screen.getByTestId('share-portal-whatsapp-cta');
        expect(decodeURIComponent(waCta.getAttribute('href'))).toContain('/post/369');
        fireEvent.click(screen.getByTestId('close-share-portal'));
        expect(screen.queryByTestId('share-portal-modal')).toBeNull();
    });

    it('hides Family Topics & Milestones tray by default and toggles it via the Topics button', async () => {
        globalThis.fetch = vi.fn((url) => {
            if (String(url).includes('/api/hashtags/trending')) {
                return Promise.resolve({
                    ok: true,
                    status: 200,
                    headers: new Headers({ 'content-type': 'application/json' }),
                    json: async () => ({
                        status: 'success',
                        tags: [
                            { tag: 'livingavatar', count: 3 },
                            { tag: 'throwback', count: 3 },
                        ],
                    }),
                });
            }
            return Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers({ 'content-type': 'application/json' }),
                json: async () => ({
                    status: 'success',
                    message: { message: [], pagination: { has_more: false } },
                }),
            });
        });

        render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    initialPosts: [],
                    initialHasMore: false,
                }}
            />
        );

        const topicsToggle = await screen.findByRole('button', { name: /Topics/i });
        expect(topicsToggle.getAttribute('aria-expanded')).toBe('false');
        expect(screen.queryByText('Family Topics & Milestones')).toBeNull();

        fireEvent.click(topicsToggle);
        expect(topicsToggle.getAttribute('aria-expanded')).toBe('true');
        expect(screen.getByText('Family Topics & Milestones')).toBeTruthy();
        expect(screen.getByText('#livingavatar')).toBeTruthy();

        fireEvent.click(screen.getByRole('button', { name: 'Hide Family Topics & Milestones' }));
        expect(screen.queryByText('Family Topics & Milestones')).toBeNull();
    });

    it('renders Family Arcade challenge posts as a branded challenge card without raw URL or 3D stage converter clutter', () => {
        const arcadePost = {
            post_no: '9912',
            id: '318422WALLY',
            firstName: 'Wally',
            lastName: 'Olaogun',
            fullName: '318422WALLY',
            postFamCode: 'OLA001',
            postMessage: '🏆 I just scored 1832 pts in KinPulse (52s)! Think you can beat my time? Accept my Family Arcade challenge: /arcade/share/ec221fd6818ac2d9888003687a9b0c57',
            post_time: String(Date.now()),
            images: [],
            videos: [],
            reactions: {},
            comments: [],
            total_comments: 0,
        };

        const { container } = render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    initialPosts: [arcadePost],
                    initialHasMore: false,
                }}
            />
        );

        const card = container.querySelector('[data-testid="feed-arcade-challenge-card"]');
        expect(card).toBeTruthy();
        expect(card.textContent).toContain('FAMILY ARCADE CHALLENGE');
        expect(card.textContent).toContain('KinPulse');
        expect(card.textContent).toContain('Memory Pattern');
        expect(card.textContent).toContain('1,832');
        expect(card.textContent).toContain('52s');

        const acceptBtn = container.querySelector('[data-testid="feed-arcade-accept-btn"]');
        expect(acceptBtn).toBeTruthy();
        expect(acceptBtn.getAttribute('href')).toBe('/arcade/share/ec221fd6818ac2d9888003687a9b0c57');
        expect(acceptBtn.textContent).toContain('Accept Challenge');

        // Must NOT expose raw /arcade/share/ path text or 3D stage converter pills or raw user ID as author name
        expect(container.textContent).not.toContain('/arcade/share/ec221fd6818ac2d9888003687a9b0c57');
        expect(container.textContent).not.toContain('318422WALLY');
        expect(container.textContent).toContain('Wally Olaogun');
        expect(container.querySelector('[data-testid="infeed-stage-converter"]')).toBeNull();
    });

    it('renders Preact WhatsNewBanner, toggles 4 update cards, and persists dismissal in localStorage', () => {
        window.localStorage.removeItem('fp_whats_new_2026_11_w4_dismissed');
        const whatsNew = {
            version_key: '2026_11_w4',
            badge: 'What’s New',
            title: 'Fresh updates for your family circle this week',
            summary: 'Challenge relatives in the expanded 7-game Family Arcade.',
            primary_cta: { label: 'Open Family Arcade', url: '/arcade', icon: 'bi-trophy-fill' },
            playbook_url: '/playbook',
            items: [
                { title: 'Family Arcade (7-Game Suite)', description: 'Play 7 daily family games.', icon: 'bi-trophy-fill', color: '#d97706' },
                { title: 'Super-HD Living Photo & PiP', description: 'Animate cherished family portraits.', icon: 'bi-person-bounding-box', color: '#a31621' },
                { title: 'Feed Media, Emojis & Link Previews', description: 'Smoother video playback.', icon: 'bi-play-circle-fill', color: '#2563eb' },
                { title: 'Creative Studio & White Theme Polish', description: 'Refreshed white theme.', icon: 'bi-stars', color: '#059669' },
            ],
        };

        const { container } = render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    initialPosts: [],
                    initialHasMore: false,
                    whatsNew,
                }}
            />
        );

        const banner = container.querySelector('[data-testid="whats-new-banner"]');
        expect(banner).toBeTruthy();
        expect(screen.getByText('Fresh updates for your family circle this week')).toBeTruthy();
        expect(screen.getByText('Open Family Arcade').closest('a').getAttribute('href')).toBe('/arcade');
        expect(screen.getByText('Playbook').closest('a').getAttribute('href')).toBe('/playbook');
        expect(screen.queryByText('Family Arcade (7-Game Suite)')).toBeNull();

        fireEvent.click(screen.getByText('See all 4 updates'));
        expect(screen.getByText('Hide details')).toBeTruthy();
        expect(screen.getByText('Family Arcade (7-Game Suite)')).toBeTruthy();
        expect(screen.getByText('Super-HD Living Photo & PiP')).toBeTruthy();
        expect(screen.getByText('Feed Media, Emojis & Link Previews')).toBeTruthy();
        expect(screen.getByText('Creative Studio & White Theme Polish')).toBeTruthy();

        fireEvent.click(screen.getByLabelText('Dismiss What’s New banner'));
        expect(container.querySelector('[data-testid="whats-new-banner"]')).toBeNull();
        expect(window.localStorage.getItem('fp_whats_new_2026_11_w4_dismissed')).toBe('true');
        window.localStorage.removeItem('fp_whats_new_2026_11_w4_dismissed');
    });

    it('renders Scenic Post Backdrops (starlight_bokeh & curated scenes) without noisy badge clutter, scales 3-tier typography, and rejects XSS style injection', () => {
        const posts = [
            {
                post_no: '9101',
                id: 'u_owner',
                firstName: 'Wally',
                lastName: 'Olaogun',
                postMessage: 'Stay silent even when triggered. You will win 99% of your battles through silence and observation. [style:starlight_bokeh]',
                images: [],
                videos: [],
                comments: [],
            },
            {
                post_no: '9102',
                id: 'u_owner',
                firstName: 'Wally',
                lastName: 'Olaogun',
                postMessage: `${'A'.repeat(285)} [style:golden_ember]`,
                images: [],
                videos: [],
                comments: [],
            },
            {
                post_no: '9103',
                id: 'u_owner',
                firstName: 'Wally',
                lastName: 'Olaogun',
                postMessage: 'Attempted injection [style:evil_xss_onclick]',
                post_style: 'evil_xss" onclick="alert(1)',
                images: [],
                videos: [],
                comments: [],
            },
        ];

        const { container } = render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    userId: 'u_owner',
                    initialPosts: posts,
                    initialHasMore: false,
                }}
            />
        );

        // 1. Starlight Bokeh renders tall scenic card with bokeh layer, hero typography, and NO header badge clutter
        const scenicCard = container.querySelector('#post9101 [data-testid="feed-text-stage-card"]');
        expect(scenicCard).toBeTruthy();
        expect(scenicCard.classList.contains('fp-text-stage--starlight_bokeh')).toBe(true);
        expect(scenicCard.classList.contains('fp-text-stage--scenic')).toBe(true);
        expect(scenicCard.querySelector('.fp-text-stage__bokeh')).toBeTruthy();
        expect(scenicCard.querySelector('.fp-stage-badge')).toBeNull();
        expect(scenicCard.querySelector('.fp-text-stage__body--hero')).toBeTruthy();
        expect(scenicCard.textContent).toContain('Stay silent even when triggered.');
        expect(scenicCard.textContent).not.toContain('[style:starlight_bokeh]');

        // 2. Long (>260 char) scenic post steps down to --extended typography without clipping
        const extendedCard = container.querySelector('#post9102 [data-testid="feed-text-stage-card"]');
        expect(extendedCard).toBeTruthy();
        expect(extendedCard.classList.contains('fp-text-stage--golden_ember')).toBe(true);
        expect(extendedCard.querySelector('.fp-text-stage__body--extended')).toBeTruthy();

        // 3. Adversarial style injection falls back safely to plain text card
        expect(container.querySelector('#post9103 [data-testid="feed-text-stage-card"]')).toBeNull();
    });

    it('renders festive Xmas backdrops (xmas_snowfall, xmas_hearth, xmas_lights, xmas_winter_gold) as scenic cards', () => {
        const xmasPosts = [
            {
                post_no: '9201',
                id: 'u_owner',
                firstName: 'Wally',
                lastName: 'Olaogun',
                postMessage: 'Are your Xmas lights out? [style:xmas_lights]',
                images: [],
                videos: [],
                comments: [],
            },
            {
                post_no: '9202',
                id: 'u_owner',
                firstName: 'Wally',
                lastName: 'Olaogun',
                postMessage: 'Cosy Christmas evening by the fire [style:xmas_hearth]',
                images: [],
                videos: [],
                comments: [],
            },
        ];

        const { container } = render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    userId: 'u_owner',
                    initialPosts: xmasPosts,
                    initialHasMore: false,
                }}
            />
        );

        const lightsCard = container.querySelector('#post9201 [data-testid="feed-text-stage-card"]');
        expect(lightsCard).toBeTruthy();
        expect(lightsCard.classList.contains('fp-text-stage--xmas_lights')).toBe(true);
        expect(lightsCard.classList.contains('fp-text-stage--scenic')).toBe(true);
        expect(lightsCard.querySelector('.fp-text-stage__bokeh')).toBeTruthy();
        expect(lightsCard.textContent).toContain('Are your Xmas lights out?');
        expect(lightsCard.textContent).not.toContain('[style:xmas_lights]');

        const hearthCard = container.querySelector('#post9202 [data-testid="feed-text-stage-card"]');
        expect(hearthCard).toBeTruthy();
        expect(hearthCard.classList.contains('fp-text-stage--xmas_hearth')).toBe(true);
        expect(hearthCard.classList.contains('fp-text-stage--scenic')).toBe(true);
    });

    it('renders Solar Galaxy backdrop with 3D cosmic orrery (sun, galaxies, and moving planet orbits)', () => {
        const { container } = render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    userId: 'u_owner',
                    initialPosts: [
                        {
                            post_no: '9301',
                            id: 'u_owner',
                            firstName: 'Wally',
                            lastName: 'Olaogun',
                            postMessage: 'Exploring the cosmos together [style:solar_galaxy]',
                            images: [],
                            videos: [],
                            comments: [],
                        },
                    ],
                    initialHasMore: false,
                }}
            />
        );

        const cosmosCard = container.querySelector('#post9301 [data-testid="feed-text-stage-card"]');
        expect(cosmosCard).toBeTruthy();
        expect(cosmosCard.classList.contains('fp-text-stage--solar_galaxy')).toBe(true);
        expect(cosmosCard.classList.contains('fp-text-stage--scenic')).toBe(true);
        expect(cosmosCard.querySelector('.fp-cosmos-orrery')).toBeTruthy();
        expect(cosmosCard.querySelector('.fp-cosmos-sun')).toBeTruthy();
        expect(cosmosCard.querySelectorAll('.fp-cosmos-orbit').length).toBe(6);
        expect(cosmosCard.querySelector('.fp-cosmos-planet--saturn .fp-cosmos-saturn-ring')).toBeTruthy();
    });

    it.each([
        'andromeda_nebula',
        'binary_eclipse',
        'supernova_crown',
        'cosmic_rings',
    ])('renders %s cosmic universe backdrop with orbital system and variant modifier', (slug) => {
        const { container } = render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    userId: 'u_owner',
                    initialPosts: [
                        {
                            post_no: '9302',
                            id: 'u_owner',
                            firstName: 'Wally',
                            lastName: 'Olaogun',
                            postMessage: `Stargazing under ${slug} [style:${slug}]`,
                            images: [],
                            videos: [],
                            comments: [],
                        },
                    ],
                    initialHasMore: false,
                }}
            />
        );

        const cosmosCard = container.querySelector('#post9302 [data-testid="feed-text-stage-card"]');
        expect(cosmosCard).toBeTruthy();
        expect(cosmosCard.classList.contains(`fp-text-stage--${slug}`)).toBe(true);
        expect(cosmosCard.classList.contains('fp-text-stage--scenic')).toBe(true);
        const orrery = cosmosCard.querySelector(`.fp-cosmos-orrery--${slug}`);
        expect(orrery).toBeTruthy();
        expect(orrery.querySelector('.fp-cosmos-sun')).toBeTruthy();
        expect(orrery.querySelectorAll('.fp-cosmos-orbit').length).toBe(6);
    });

    it.each([
        ['ocean_waves', '.fp-ocean-wave'],
        ['moving_sunset', '.fp-sunset-sun'],
        ['family_gathering', '.fp-family-silhouettes'],
    ])('renders %s living scenic backdrop with animated %s layer', (slug, expectedSelector) => {
        const { container } = render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    userId: 'u_owner',
                    initialPosts: [
                        {
                            post_no: '9303',
                            id: 'u_owner',
                            firstName: 'Wally',
                            lastName: 'Olaogun',
                            postMessage: `Sharing a warm moment [style:${slug}]`,
                            images: [],
                            videos: [],
                            comments: [],
                        },
                    ],
                    initialHasMore: false,
                }}
            />
        );

        const scenicCard = container.querySelector('#post9303 [data-testid="feed-text-stage-card"]');
        expect(scenicCard).toBeTruthy();
        expect(scenicCard.classList.contains(`fp-text-stage--${slug}`)).toBe(true);
        expect(scenicCard.classList.contains('fp-text-stage--scenic')).toBe(true);
        const layer = scenicCard.querySelector(`.fp-scenic-layer--${slug}`);
        expect(layer).toBeTruthy();
        expect(layer.querySelector(expectedSelector)).toBeTruthy();
    });

    it('suggests matching themes as users type for text-only posts, requires explicit approval, and hides when media is attached', async () => {
        const { container } = render(
            <PostComposer
                bootstrap={{
                    ...baseBootstrap,
                    userId: 'u_owner',
                }}
            />
        );

        const textarea = container.querySelector('textarea[aria-label="Share a family moment"]');
        expect(textarea).toBeTruthy();

        fireEvent.input(textarea, { target: { value: 'Getting ready for the birthday party tonight!' } });
        const suggestionBox = container.querySelector('[data-testid="composer-theme-suggestion"]');
        expect(suggestionBox).toBeTruthy();
        expect(suggestionBox.textContent).toContain('Prism');

        // Must NOT auto-apply before user approval
        expect(container.querySelector('.fp-text-stage--aurora_prism')).toBeFalsy();

        // Approve & Apply
        const approveBtn = container.querySelector('[data-testid="composer-theme-approve-btn"]');
        fireEvent.click(approveBtn);
        expect(container.querySelector('.fp-text-stage--aurora_prism')).toBeTruthy();
        expect(container.querySelector('[data-testid="composer-theme-suggestion"]')).toBeFalsy();

        // Reset to plain and verify Xmas suggestion + media suppression
        const plainBtn = Array.from(container.querySelectorAll('button')).find((b) => b.textContent.includes('Plain (Aa)'));
        if (plainBtn) fireEvent.click(plainBtn);

        fireEvent.input(textarea, { target: { value: 'Merry Xmas everyone!' } });
        expect(container.querySelector('[data-testid="composer-theme-suggestion"]').textContent).toContain('Cosy Hearth');

        // Attaching a file must suppress the suggestion (text-only only)
        const fileInput = container.querySelector('input[type="file"]');
        const file = new File(['abc'], 'photo.png', { type: 'image/png' });
        fireEvent.change(fileInput, { target: { files: [file] } });
        expect(container.querySelector('[data-testid="composer-theme-suggestion"]')).toBeFalsy();
    });

    it('supports inline categorisation of posts by person via the People tray and person_id query', async () => {
        const kemiPost = {
            ...samplePost,
            post_no: '202',
            id: 'u_2',
            fullName: 'Kemi Olaogun',
            postMessage: 'Gran’s recipe book from Lagos',
            comments: [],
            poll: null,
        };

        globalThis.fetch = vi.fn((url) => {
            const urlStr = String(url);
            if (urlStr.includes('/api/hashtags/trending')) {
                return Promise.resolve({
                    ok: true,
                    status: 200,
                    headers: new Headers({ 'content-type': 'application/json' }),
                    json: async () => ({ status: 'success', tags: [{ tag: 'Heritage', count: 2 }] }),
                });
            }
            if (urlStr.includes('person_id=u_2')) {
                return Promise.resolve({
                    ok: true,
                    status: 200,
                    headers: new Headers({ 'content-type': 'application/json' }),
                    json: async () => ({
                        status: 'success',
                        message: { message: [kemiPost], pagination: { has_more: false } },
                    }),
                });
            }
            return Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers({ 'content-type': 'application/json' }),
                json: async () => ({
                    status: 'success',
                    message: { message: [samplePost, kemiPost], pagination: { has_more: false } },
                }),
            });
        });

        render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    initialPosts: [samplePost, kemiPost],
                    initialHasMore: false,
                }}
            />
        );

        // Both posts visible initially
        expect(screen.getByText(/Sunday jollof/i)).toBeTruthy();
        expect(screen.getByText(/Gran’s recipe book/i)).toBeTruthy();

        // Open the inline People tray
        const peopleToggle = screen.getByRole('button', { name: /People/i });
        fireEvent.click(peopleToggle);
        expect(screen.getByText('Filter by Person')).toBeTruthy();

        // Select Kemi Olaogun from the People tray
        const kemiPill = screen.getByRole('button', { name: /Kemi Olaogun/i });
        fireEvent.click(kemiPill);

        await waitFor(() => {
            expect(globalThis.fetch).toHaveBeenCalledWith(
                expect.stringContaining('person_id=u_2'),
                expect.any(Object)
            );
            expect(screen.getByText(/Memories by or featuring Kemi Olaogun/i)).toBeTruthy();
        });

        // Clear back to all posts
        fireEvent.click(screen.getByRole('button', { name: /Show All Posts/i }));
        await waitFor(() => {
            expect(screen.getByText(/Sunday jollof/i)).toBeTruthy();
        });
    });

    it('renders explicit dark ink on pink scrapbook banner and falls back to initials when person avatar fails to load', async () => {
        const postWithRelativeAvatar = {
            ...samplePost,
            post_no: 801,
            id: 'u_99',
            firstName: 'Laf',
            lastName: 'Olaogun',
            fullName: 'Laf Olaogun',
            profilePics: 'laf-avatar.jpg',
        };

        globalThis.fetch = vi.fn().mockResolvedValue({
            ok: true,
            status: 200,
            headers: new Headers({ 'content-type': 'application/json' }),
            json: async () => ({
                status: 'success',
                message: { message: [postWithRelativeAvatar], pagination: { has_more: false } },
            }),
        });

        render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    initialPosts: [postWithRelativeAvatar],
                    initialHasMore: false,
                }}
            />
        );

        // Open People tray, verify relative avatar resolves to /resources/images/profile/ and falls back to initials on error
        fireEvent.click(screen.getByRole('button', { name: /People/i }));
        const lafPill = screen.getByRole('button', { name: /Laf Olaogun/i });
        const img = lafPill.querySelector('img');
        expect(img).toBeTruthy();
        expect(img.getAttribute('src')).toBe('/resources/images/profile/laf-avatar.jpg');

        fireEvent.error(img);
        await waitFor(() => {
            expect(lafPill.querySelector('img')).toBeNull();
            expect(lafPill.textContent).toContain('LO');
        });

        // Switch to Tagged With You banner and verify explicit dark ink (not .text-dark)
        fireEvent.click(screen.getByRole('tab', { name: /Tagged With You/i }));
        const bannerTitle = screen.getByText('Your Living Heritage Scrapbook');
        expect(bannerTitle.className).not.toContain('text-dark');
        expect(bannerTitle.style.color).toBe('rgb(15, 23, 42)');
    });

    it('lets any family member share a permitted post, hides share action when author locks sharing, and lets author toggle allow_sharing', async () => {
        const relativePostOpen = {
            ...samplePost,
            post_no: '9501',
            id: 'u_2',
            fullName: 'Kemi Olaogun',
            postMessage: 'Family recipe open for sharing!',
            allow_sharing: true,
        };
        const relativePostLocked = {
            ...samplePost,
            post_no: '9502',
            id: 'u_2',
            fullName: 'Kemi Olaogun',
            postMessage: 'Private note locked by author',
            allow_sharing: false,
        };
        const ownPostItem = {
            ...samplePost,
            post_no: '9503',
            id: 'u_1',
            fullName: 'Tunde Olaogun',
            postMessage: 'My own shareable update',
            allow_sharing: true,
        };

        globalThis.fetch = vi.fn().mockResolvedValue({
            ok: true,
            status: 200,
            headers: new Headers({ 'content-type': 'application/json' }),
            json: async () => ({ status: 'success', message: { allow_sharing: false } }),
        });

        const { container } = render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    userId: 'u_1',
                    initialPosts: [relativePostOpen, relativePostLocked, ownPostItem],
                    initialHasMore: false,
                }}
            />
        );

        // 1. Relative's open post has the share button visible for u_1
        const openCard = container.querySelector('#post9501');
        expect(openCard.querySelector('[data-testid="post-share-action-btn"]')).toBeTruthy();

        // 2. Relative's locked post hides the share button and shows 'Sharing off' badge
        const lockedCard = container.querySelector('#post9502');
        expect(lockedCard.querySelector('[data-testid="post-share-action-btn"]')).toBeNull();
        expect(lockedCard.querySelector('[data-testid="post-sharing-locked-badge"]')).toBeTruthy();

        // 3. Own post has 'Turn Off Sharing' in the options menu and sends PUT /post/9503 with allow_sharing: false
        const ownCard = container.querySelector('#post9503');
        const toggleBtn = ownCard.querySelector('[data-testid="toggle-post-share-pref-btn"]');
        expect(toggleBtn).toBeTruthy();
        expect(toggleBtn.textContent).toContain('Turn Off Sharing');
        fireEvent.click(toggleBtn);

        await waitFor(() => {
            expect(globalThis.fetch).toHaveBeenCalledWith(
                expect.stringContaining('/post/9503'),
                expect.objectContaining({
                    method: 'PUT',
                })
            );
            expect(ownCard.querySelector('[data-testid="post-sharing-locked-badge"]')).toBeTruthy();
        });
    });

    it('lets members animate a photo in LightboxModal and share the animated clip directly to the post feed', async () => {
        const singlePhotoPost = {
            ...samplePost,
            post_no: '9601',
            id: 'u_2',
            fullName: 'Taiwo Olaogun',
            postMessage: 'Birthday celebration card',
            images: ['historian_milestone_spotlight_8b918edb8994.jpg'],
            videos: [],
            video: null,
        };

        globalThis.fetch = vi.fn().mockImplementation(async (url) => {
            const urlStr = String(url);
            if (urlStr.includes('/api/heirloom/generate-video')) {
                return {
                    ok: true,
                    status: 200,
                    headers: new Headers({ 'content-type': 'application/json' }),
                    json: async () => ({
                        success: true,
                        job_id: 'lm_feed_test_01',
                        status: 'completed',
                        label: 'Warm Smile',
                        provider_label: 'ATG Neural Keyframes + Optical-Flow MP4',
                        video_url: '/public/uploads/heirloom-videos/lm_feed_test_01.mp4',
                        poster_url: '/public/uploads/heirloom-videos/lm_feed_test_01_f0.jpg',
                        audio_url: null,
                    }),
                };
            }
            if (urlStr.includes('/api/heirloom/publish-to-feed')) {
                return {
                    ok: true,
                    status: 200,
                    headers: new Headers({ 'content-type': 'application/json' }),
                    json: async () => ({
                        success: true,
                        post_no: 9602,
                        video_url: '/resources/videos/posts/heirloom_feed_test_01.mp4',
                        post: {
                            post_no: '9602',
                            id: 'u_1',
                            fullName: 'Tunde Olaogun',
                            postMessage: "🎬 Living Motion memory from Taiwo Olaogun's memory (Warm Smile) ✨\n\n/resources/videos/posts/heirloom_feed_test_01.mp4",
                            postFamCode: 'OLAO60446',
                            post_likes: 0,
                            comments: [],
                            videos: ['/resources/videos/posts/heirloom_feed_test_01.mp4'],
                            post_time: new Date().toISOString(),
                        },
                    }),
                };
            }
            return {
                ok: true,
                status: 200,
                headers: new Headers({ 'content-type': 'application/json' }),
                json: async () => ({ status: 'success', tags: [] }),
            };
        });

        const { container } = render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    userId: 'u_1',
                    initialPosts: [singlePhotoPost],
                    initialHasMore: false,
                }}
            />
        );

        const card = container.querySelector('#post9601');
        const animateBtn = Array.from(card.querySelectorAll('button')).find((b) => b.textContent.includes('Animate'));
        expect(animateBtn).toBeTruthy();
        fireEvent.click(animateBtn);

        const generateBtn = await screen.findByTestId('generate-living-video-btn');
        expect(generateBtn).toBeTruthy();

        const shareToFeedBtn = await screen.findByTestId('share-animation-to-feed-btn');
        fireEvent.click(shareToFeedBtn);

        await waitFor(() => {
            expect(globalThis.fetch).toHaveBeenCalledWith(
                expect.stringContaining('/api/heirloom/generate-video'),
                expect.objectContaining({ method: 'POST' })
            );
            expect(globalThis.fetch).toHaveBeenCalledWith(
                expect.stringContaining('/api/heirloom/publish-to-feed'),
                expect.objectContaining({ method: 'POST' })
            );
            expect(container.querySelector('#post9602')).toBeTruthy();
        });
    });

    it('renders Then & Now comparison action dock with WhatsApp, Repost to Feed, and Time-Warp Reel buttons and passes Sovereign DOM Audit', async () => {
        const fs = await import('fs');
        const path = await import('path');
        const domAuditSrc = fs.readFileSync(path.resolve(process.cwd(), 'scripts/dom_audit.js'), 'utf8');
        // eslint-disable-next-line no-eval
        window.eval(domAuditSrc);

        const waSpy = vi.fn();
        window.__shareThenNowToWhatsApp = waSpy;
        delete window.__repostThenNowToFeed;
        delete window.__postThenNowToReel;

        globalThis.fetch = vi.fn(async (url) => {
            const urlStr = String(url);
            if (urlStr.includes('/post/9701/repost')) {
                return {
                    ok: true,
                    status: 200,
                    headers: new Headers({ 'content-type': 'application/json' }),
                    json: async () => ({
                        status: 'success',
                        message: 'Then & Now comparison shared to family feed',
                        new_post_no: 9702,
                        author_notified: true,
                    }),
                };
            }
            if (urlStr.includes('/api/reels/then-now-time-warp')) {
                return {
                    ok: true,
                    status: 200,
                    headers: new Headers({ 'content-type': 'application/json' }),
                    json: async () => ({
                        status: 'success',
                        message: 'Then & Now Time-Warp published to Family Reels!',
                        reel_id: 501,
                        reel_url: '/reels?id=501',
                    }),
                };
            }
            return {
                ok: true,
                status: 200,
                headers: new Headers({ 'content-type': 'application/json' }),
                json: async () => ({ status: 'success', tags: [] }),
            };
        });

        const thenNowPost = {
            post_no: '9701',
            id: 'u_2',
            fullName: 'Adaeze Okafor',
            postFamCode: 'OLA001',
            postMessage: 'Recreating our 1998 Lagos family portrait!',
            post_likes: 5,
            allow_sharing: true,
            comments: [],
            images: ['vintage_1998.jpg', 'recreation_2026.jpg'],
            comparison: {
                before_img: 'vintage_1998.jpg',
                after_img: 'recreation_2026.jpg',
                before_label: '1998',
                after_label: '2026',
                delta_badge: '⏳ 28 Years Apart',
                comparison_mode: 'classic',
                years_delta: 28,
            },
        };

        const { container } = render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    userId: 'u_1',
                    initialPosts: [thenNowPost],
                    initialHasMore: false,
                }}
            />
        );

        const card = container.querySelector('#post9701');
        expect(card).toBeTruthy();

        const waBtn = card.querySelector('button[aria-label="Share Then and Now comparison to WhatsApp"]');
        const repostBtn = card.querySelector('button[aria-label="Repost Then and Now comparison to family feed"]');
        const reelBtn = card.querySelector('button[aria-label="Publish Then and Now comparison as a Time-Warp Reel"]');
        const warpBtn = card.querySelector('button[aria-label="Play Time-Warp morph animation"]');

        expect(waBtn).toBeTruthy();
        expect(repostBtn).toBeTruthy();
        expect(reelBtn).toBeTruthy();
        expect(warpBtn).toBeTruthy();
        expect(waBtn.style.minHeight).toBe('44px');
        expect(repostBtn.style.minHeight).toBe('44px');
        expect(reelBtn.style.minHeight).toBe('44px');

        // 1. Trigger WhatsApp Share
        fireEvent.click(waBtn);
        expect(waSpy).toHaveBeenCalledTimes(1);

        // 2. Trigger Repost to Feed
        fireEvent.click(repostBtn);
        await waitFor(() => {
            expect(globalThis.fetch).toHaveBeenCalledWith(
                expect.stringContaining('/post/9701/repost'),
                expect.objectContaining({ method: 'POST' })
            );
        });

        // 3. Trigger Publish to Time-Warp Reel
        fireEvent.click(reelBtn);
        await waitFor(() => {
            expect(globalThis.fetch).toHaveBeenCalledWith(
                expect.stringContaining('/api/reels/then-now-time-warp'),
                expect.objectContaining({ method: 'POST' })
            );
        });

        // 4. Execute Sovereign DOM Audit
        const auditReport = window.runSovereignDomAudit();
        expect(auditReport.passed).toBe(true);
        expect(auditReport.violations.length).toBe(0);

        delete window.__shareThenNowToWhatsApp;
    });

    it('deduplicates single-image posts across repeated normalizePost calls, SWR cache hydration, and post-updated edits while keeping distinct multi-image carousels', async () => {
        // 1. Re-normalising a single local image post (bare post_img1 + prefixed images[]) must stay 1 image
        const firstNorm = normalizePost({
            post_no: '9801',
            id: 'u_1',
            fullName: 'Wally Olaogun',
            postFamCode: 'OLA001',
            postMessage: '',
            post_img1: '6b01e74c7a695_family_photo.jpg',
            images: ['6b01e74c7a695_family_photo.jpg'],
            comments: [],
        });
        const secondNorm = normalizePost(firstNorm);
        expect(secondNorm.images).toEqual(['/resources/images/post/6b01e74c7a695_family_photo.jpg']);
        expect(secondNorm.normalized_media.filter((m) => m.renderMode === 'image')).toHaveLength(1);

        // 2. Re-normalising a Google Photos single-image post (=s3840 -> =w900) must stay 1 image
        const gPhotoFirst = normalizePost({
            post_no: '9802',
            id: 'u_1',
            fullName: 'Wally Olaogun',
            postFamCode: 'OLA001',
            postMessage: '',
            post_img0: 'https://lh3.googleusercontent.com/pw/AP1GczABC123=s3840',
            comments: [],
        });
        const gPhotoSecond = normalizePost(gPhotoFirst);
        expect(gPhotoSecond.images).toHaveLength(1);

        // 3. Hydrating FeedShell from SWR localStorage cache containing already-normalised posts renders single photo (no 1 / 2 carousel)
        localStorage.setItem(
            `fp_feed_swr_v1_${baseBootstrap.userId}_${baseBootstrap.famCode}`,
            JSON.stringify({
                ts: Date.now(),
                posts: [firstNorm],
                hasMore: false,
                nextCursor: null,
            })
        );

        globalThis.fetch = vi.fn(() =>
            Promise.resolve({
                ok: true,
                status: 200,
                headers: new Headers({ 'content-type': 'application/json' }),
                json: async () => ({
                    status: 'success',
                    message: { message: [firstNorm], pagination: { has_more: false } },
                }),
            })
        );

        const { container, unmount } = render(<FeedShell bootstrap={baseBootstrap} />);
        await waitFor(() => {
            expect(container.querySelector('#post9801')).toBeTruthy();
        });
        expect(container.querySelector('#post9801 [data-testid="feed-multi-photo-carousel"]')).toBeNull();
        expect(container.querySelector('#post9801 button[aria-label="View photo 1 of 1"]')).toBeTruthy();

        // 4. Editing via post-updated event keeps single photo (no 1 / 2 carousel)
        window.dispatchEvent(new CustomEvent('post-updated', {
            detail: { postNo: '9801', postMessage: 'Updated caption' },
        }));
        await waitFor(() => {
            expect(container.querySelector('#post9801').textContent).toContain('Updated caption');
        });
        expect(container.querySelector('#post9801 [data-testid="feed-multi-photo-carousel"]')).toBeNull();
        expect(container.querySelector('#post9801 button[aria-label="View photo 1 of 1"]')).toBeTruthy();

        unmount();
        localStorage.removeItem(`fp_feed_swr_v1_${baseBootstrap.userId}_${baseBootstrap.famCode}`);

        // 5. Genuine 2-image post with two distinct photos still renders the 1 / 2 carousel with 2 thumbnails
        const twoImagePost = {
            post_no: '9803',
            id: 'u_1',
            fullName: 'Wally Olaogun',
            postFamCode: 'OLA001',
            postMessage: 'Two distinct photos',
            post_img1: 'photo_one.jpg',
            post_img2: 'photo_two.jpg',
            comments: [],
        };
        const twoView = render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    initialPosts: [twoImagePost],
                    initialHasMore: false,
                }}
            />
        );
        const carousel = twoView.container.querySelector('#post9803 [data-testid="feed-multi-photo-carousel"]');
        expect(carousel).toBeTruthy();
        expect(carousel.textContent).toContain('1 / 2');
        const thumbs = twoView.container.querySelectorAll('#post9803 [data-testid="feed-multi-photo-filmstrip"] button');
        expect(thumbs).toHaveLength(2);
    });

    it('supports Group Photo animation mode and 9:16 WhatsApp Story export inside LightboxModal', async () => {
        const groupPost = {
            ...samplePost,
            post_no: '9901',
            id: 'u_2',
            fullName: 'Adaeze Olaogun',
            postMessage: 'Family reunion group portrait',
            images: ['reunion_group_2026.jpg'],
            videos: [],
            video: null,
        };

        let lastGenBody = null;
        globalThis.fetch = vi.fn().mockImplementation(async (url, opts) => {
            const urlStr = String(url);
            if (urlStr.includes('/api/heirloom/generate-video')) {
                lastGenBody = JSON.parse(opts.body);
                return {
                    ok: true,
                    status: 200,
                    headers: new Headers({ 'content-type': 'application/json' }),
                    json: async () => ({
                        success: true,
                        job_id: 'lm_story_group_01',
                        status: 'completed',
                        label: 'Group Photo Alive',
                        output_format: lastGenBody.output_format,
                        group_photo: lastGenBody.group_photo,
                        provider_label: 'ATG Sovereign GPU Sidecar',
                        video_url: '/public/uploads/heirloom-videos/lm_story_group_01.mp4',
                        poster_url: '/public/uploads/heirloom-videos/lm_story_group_01_f0.jpg',
                        audio_url: null,
                    }),
                };
            }
            if (urlStr.includes('/public/uploads/heirloom-videos/lm_story_group_01.mp4')) {
                return {
                    ok: true,
                    status: 200,
                    blob: async () => new Blob([new Uint8Array([0, 0, 0, 24, 102, 116, 121, 112])], { type: 'video/mp4' }),
                };
            }
            return {
                ok: true,
                status: 200,
                headers: new Headers({ 'content-type': 'application/json' }),
                json: async () => ({ status: 'success', tags: [] }),
            };
        });

        const { container } = render(
            <FeedShell
                bootstrap={{
                    ...baseBootstrap,
                    userId: 'u_1',
                    initialPosts: [groupPost],
                    initialHasMore: false,
                }}
            />
        );

        const card = container.querySelector('#post9901');
        const animateBtn = Array.from(card.querySelectorAll('button')).find((b) => b.textContent.includes('Animate'));
        expect(animateBtn).toBeTruthy();
        fireEvent.click(animateBtn);

        const groupPresetBtn = await screen.findByRole('button', { name: /Group Photo/i });
        fireEvent.click(groupPresetBtn);

        const groupToggle = screen.getByTestId('living-group-photo-toggle');
        expect(groupToggle.checked).toBe(true);

        const waStoryBtn = screen.getByTestId('whatsapp-story-export-btn');
        fireEvent.click(waStoryBtn);

        await waitFor(() => {
            expect(lastGenBody).toBeTruthy();
            expect(lastGenBody.motion_preset).toBe('group_celebration');
            expect(lastGenBody.group_photo).toBe(true);
            expect(lastGenBody.output_format).toBe('story_9_16');
            expect(waStoryBtn.disabled).toBe(false);
        });

        // Unchecking Group Photo switches out of group_celebration and regenerating Story must not reuse stale clip
        fireEvent.click(groupToggle);
        expect(groupToggle.checked).toBe(false);
        const wavePresetBtn = screen.getByRole('button', { name: /Wave & Gesture/i });
        fireEvent.click(wavePresetBtn);
        fireEvent.click(waStoryBtn);

        await waitFor(() => {
            expect(lastGenBody.motion_preset).toBe('wave_gesture');
            expect(lastGenBody.group_photo).toBe(false);
            expect(lastGenBody.output_format).toBe('story_9_16');
            expect(waStoryBtn.disabled).toBe(false);
        });
    });
});
