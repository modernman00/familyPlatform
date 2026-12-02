import { loginFully } from '../support/login';

describe('Personal Profile Timeline — Rich Link Preview, Me-Sticker & 3D Emoji Feed Parity', () => {
    Cypress.on('uncaught:exception', () => false);

    beforeEach(() => {
        loginFully();
    });

    it('renders scraped OpenGraph cards, jumbo Me-stickers, and 3D scenic stages on seeProfile across Desktop (1440x900) and Mobile (390x844) with 0 DOM audit violations', () => {
        cy.viewport(1440, 900);

        // 1. Ensure procedural avatar exists so /api/emoji/avatar-sticker/{uid}/hello returns a valid SVG
        cy.visit('/member/emoji-studio');
        cy.get('body').then(($b) => {
            if ($b.find('.atg-look-btn[data-look="avatar"]').length) {
                cy.get('.atg-look-btn[data-look="avatar"]').click();
            }
        });
        cy.intercept('POST', '/api/emoji/save-avatar').as('saveAvatarReq');
        cy.get('#atgSaveAvatarBtn').click();
        cy.wait('@saveAvatarReq').its('response.statusCode').should('eq', 200);

        // 2. Read current user ID & CSRF token, then publish 3 canonical timeline posts
        cy.request('/api/emoji/me-stickers').then(({ body }) => {
            const userId = String(body.user_id);
            expect(userId).to.not.equal('');

            cy.visit('/profilePage');
            cy.document().then((doc) => {
                const csrf = doc.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

                const createTextPost = (msg) =>
                    cy.request({
                        method: 'POST',
                        url: '/member/profilePage/post',
                        form: true,
                        body: {
                            postMessage: msg,
                            token: csrf,
                        },
                    });

                createTextPost('https://decoded.com/courses/apprenticeships/ai-apprenticeships/gen-ai-champion-l3-apprenticeship/');
                createTextPost(`:me_hello@${userId}:`);
                createTextPost('Festive family magic :family_roots_3d: [style:starlight_bokeh]');
            });

            // 3. Visit /allMembers/seeProfile/{userId} on Desktop (1440x900)
            const consoleErrors = [];
            cy.visit(`/allMembers/seeProfile/${encodeURIComponent(userId)}#spSectionTimeline`, {
                onBeforeLoad(win) {
                    const origErr = win.console.error.bind(win.console);
                    win.console.error = (...args) => {
                        const joined = args.map((a) => String(a)).join(' ');
                        // Ignore benign third-party FontAwesome / Pusher dev network noise if offline
                        if (!/ka-f\.fontawesome\.com|pusher/i.test(joined)) {
                            consoleErrors.push(joined);
                        }
                        origErr(...args);
                    };
                },
            });

            cy.get('#spTimelinePostsCard', { timeout: 20000 }).scrollIntoView().should('be.visible');

            // Verify Decoded OpenGraph Link Preview Card
            cy.get('#spTimelinePostsCard .link-preview-card', { timeout: 20000 })
                .first()
                .should('be.visible')
                .within(() => {
                    cy.contains('Gen AI Champion L3 Apprenticeship | Decoded').should('be.visible');
                    cy.contains('Open Link →').should('be.visible');
                });

            // Verify redundant raw URL is stripped from plain timeline body
            cy.get('#spTimelinePostsCard').should(
                'not.contain.text',
                'https://decoded.com/courses/apprenticeships/ai-apprenticeships/gen-ai-champion-l3-apprenticeship/'
            );

            // Verify standalone :me_hello@<uid>: renders as jumbo 112x112 Me-sticker with naturalWidth > 0 and ZERO raw shortcode
            cy.get('#spTimelinePostsCard [data-testid="me-sticker"]', { timeout: 15000 })
                .first()
                .should('be.visible')
                .and('have.class', 'atg-me-sticker--jumbo')
                .find('img')
                .should(($img) => {
                    expect($img[0].complete, 'Me-sticker SVG complete').to.eq(true);
                    expect($img[0].naturalWidth, 'Me-sticker SVG naturalWidth').to.be.greaterThan(0);
                });
            cy.get('#spTimelinePostsCard').should('not.contain.text', `:me_hello@${userId}:`);

            // Verify Scenic 3D Stage + Living 3D Emoji without raw shortcode
            cy.get('#spTimelinePostsCard [data-testid="feed-text-stage-card"]')
                .first()
                .should('be.visible')
                .and('have.class', 'fp-text-stage--starlight_bokeh')
                .within(() => {
                    cy.get('img.atg-3d-emoji').should(($img) => {
                        expect($img[0].complete, '3D Living Emoji complete').to.eq(true);
                        expect($img[0].naturalWidth, '3D Living Emoji naturalWidth').to.be.greaterThan(0);
                    });
                });
            cy.get('#spTimelinePostsCard').should('not.contain.text', ':family_roots_3d:');

            // Run Sovereign DOM Audit on Desktop (1440x900)
            cy.readFile('scripts/dom_audit.js').then((auditSrc) => {
                cy.window().then((win) => {
                    if (typeof win.runSovereignDomAudit !== 'function') {
                        win.eval(auditSrc);
                    }
                    const desktopReport = win.runSovereignDomAudit();
                    cy.log('Desktop DOM Audit:', JSON.stringify(desktopReport));
                    expect(desktopReport.violations, `Desktop violations: ${JSON.stringify(desktopReport.violations)}`).to.have.length(0);
                    expect(desktopReport.passed).to.eq(true);
                });
            });

            cy.get('#spTimelinePostsCard').scrollIntoView();
            cy.screenshot('see-profile-timeline-desktop', { capture: 'viewport' });

            // 4. Resize to Mobile (390x844) and re-run Sovereign DOM Audit
            cy.viewport(390, 844);
            cy.wait(300);
            cy.get('#spTimelinePostsCard').scrollIntoView().should('be.visible');

            cy.window().then((win) => {
                const mobileReport = win.runSovereignDomAudit();
                cy.log('Mobile DOM Audit:', JSON.stringify(mobileReport));
                expect(mobileReport.violations, `Mobile violations: ${JSON.stringify(mobileReport.violations)}`).to.have.length(0);
                expect(mobileReport.passed).to.eq(true);
            });

            cy.screenshot('see-profile-timeline-mobile', { capture: 'viewport' });

            cy.then(() => {
                expect(consoleErrors, `Unexpected console errors: ${JSON.stringify(consoleErrors)}`).to.have.length(0);
            });

            // 5. Verify Living Guide (/playbook) Stage 4 parity
            cy.viewport(1440, 900);
            cy.visit('/playbook');
            cy.window().then((win) => {
                if (typeof win.selectStage === 'function') {
                    win.selectStage(4);
                }
            });
            cy.contains('Personal Profile timeline').should('be.visible');
        });
    });
});
