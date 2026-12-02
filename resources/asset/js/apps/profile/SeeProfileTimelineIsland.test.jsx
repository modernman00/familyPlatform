import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, waitFor } from '@testing-library/preact';
import { SeeProfileTimelineIsland } from './SeeProfileTimelineIsland';

const apiFetchMock = vi.fn();

vi.mock('../shared/apiClient', () => ({
    apiFetch: (...args) => apiFetchMock(...args),
}));

describe('SeeProfileTimelineIsland', () => {
    beforeEach(() => {
        apiFetchMock.mockReset();
        window.ATG_LIVING_EMOJIS = {
            catalog: [
                { id: 'family_roots_3d', title: 'Family Roots', meaning: 'Rooted together.' },
            ],
            toneable: [],
            tones: [],
        };
    });

    it('renders scraped OpenGraph link_preview cards and jumbo :me_hello@318422WALLY: stickers without raw shortcode text', () => {
        const bootstrap = {
            memberId: '318422WALLY',
            memberName: 'Wally Olaogun',
            memberAvatar: '/resources/images/profile/avatarM.png',
            userId: '318422WALLY',
            famCode: 'OLAOGUN',
            isOwnProfile: true,
            timelinePosts: [
                {
                    post_no: 44735,
                    id: '318422WALLY',
                    fullName: 'Wally Olaogun',
                    postMessage: 'https://decoded.com/courses/apprenticeships/ai-apprenticeships/gen-ai-champion-l3-apprenticeship/',
                    date_created: '2026-11-25 14:49:33',
                    link_preview: {
                        url: 'https://decoded.com/courses/apprenticeships/ai-apprenticeships/gen-ai-champion-l3-apprenticeship/',
                        original_url: 'https://decoded.com/courses/apprenticeships/ai-apprenticeships/gen-ai-champion-l3-apprenticeship/',
                        title: 'Gen AI Champion L3 Apprenticeship | Decoded',
                        description: 'Practical skills to integrate AI into everyday work.',
                        image: '/public/uploads/link_previews/decoded.jpg',
                        site_name: 'Decoded',
                        domain: 'decoded.com',
                        cta_label: 'Open Link →',
                    },
                },
                {
                    post_no: 44725,
                    id: '318422WALLY',
                    fullName: 'Wally Olaogun',
                    postMessage: ':me_hello@318422WALLY:',
                    date_created: '2026-11-25 14:12:36',
                },
                {
                    post_no: 45528,
                    id: '318422WALLY',
                    fullName: 'Wally Olaogun',
                    postMessage: 'Testing scenic stage :family_roots_3d: [style:starlight_bokeh]',
                    date_created: '2026-11-26 02:32:14',
                },
            ],
        };

        const { container } = render(<SeeProfileTimelineIsland bootstrap={bootstrap} />);

        // 1. Link preview card rendered & redundant raw URL stripped from caption
        const previewCard = container.querySelector('.link-preview-card');
        expect(previewCard).toBeTruthy();
        expect(previewCard.getAttribute('href')).toBe(
            'https://decoded.com/courses/apprenticeships/ai-apprenticeships/gen-ai-champion-l3-apprenticeship/'
        );
        expect(screen.getByText('Gen AI Champion L3 Apprenticeship | Decoded')).toBeTruthy();
        expect(screen.queryByText('https://decoded.com/courses/apprenticeships/ai-apprenticeships/gen-ai-champion-l3-apprenticeship/')).toBeNull();

        // 2. Me-sticker rendered in jumbo mode without literal :me_hello@318422WALLY: text
        const meSticker = screen.getByTestId('me-sticker');
        expect(meSticker.className).toContain('atg-me-sticker--jumbo');
        const stickerImg = meSticker.querySelector('img');
        expect(stickerImg.getAttribute('src')).toBe('/api/emoji/avatar-sticker/318422WALLY/hello?v=live2');
        expect(stickerImg.getAttribute('width')).toBe('112');
        expect(screen.queryByText(/:me_hello@318422WALLY:/)).toBeNull();

        // 3. Scenic 3D text stage + Living 3D Emoji rendered without literal shortcode
        const stageCard = screen.getByTestId('feed-text-stage-card');
        expect(stageCard.className).toContain('fp-text-stage--starlight_bokeh');
        expect(screen.queryByText(/:family_roots_3d:/)).toBeNull();
        expect(container.querySelector('img[alt="Family Roots"]')).toBeTruthy();
    });

    it('lazily unfurls uncached external links via /api/link-preview when link_preview is initially null', async () => {
        apiFetchMock.mockResolvedValueOnce({
            status: 'success',
            data: {
                url: 'https://decoded.com/courses/gen-ai/',
                original_url: 'https://decoded.com/courses/gen-ai/',
                title: 'Decoded AI Apprenticeship',
                description: 'Build practical AI fluency.',
                image: '/public/uploads/link_previews/ai.jpg',
                site_name: 'Decoded',
                domain: 'decoded.com',
                cta_label: 'Open Link →',
            },
        });

        const bootstrap = {
            memberId: '318422WALLY',
            memberName: 'Wally Olaogun',
            timelinePosts: [
                {
                    post_no: 50001,
                    id: '318422WALLY',
                    postMessage: 'https://decoded.com/courses/gen-ai/',
                    date_created: '2026-11-30 10:00:00',
                    link_preview: null,
                },
            ],
        };

        const { container } = render(<SeeProfileTimelineIsland bootstrap={bootstrap} />);

        await waitFor(() => {
            expect(apiFetchMock).toHaveBeenCalledWith(
                '/api/link-preview?url=https%3A%2F%2Fdecoded.com%2Fcourses%2Fgen-ai%2F',
                expect.objectContaining({ method: 'GET' }),
                bootstrap
            );
            expect(container.querySelector('.link-preview-card')).toBeTruthy();
            expect(screen.getByText('Decoded AI Apprenticeship')).toBeTruthy();
        });
    });
});
