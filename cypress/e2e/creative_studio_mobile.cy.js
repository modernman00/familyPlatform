import { loginFully } from '../support/login';

describe('Creative Studio & Sub-Studios Mobile CapCut Ergonomics', () => {
    Cypress.on('uncaught:exception', () => false);

    const viewports = [
        { name: 'mobile', width: 390, height: 844 },
        { name: 'ipad-portrait', width: 768, height: 1024 },
        { name: 'ipad-landscape', width: 1024, height: 768 },
        { name: 'desktop', width: 1440, height: 900 },
    ];

    const studioRoutes = [
        { path: '/creative-studio', name: 'Creative Studio Hub' },
        { path: '/familyStudio', name: 'Tree Studio' },
        { path: '/poster-studio', name: 'Flyers & Posters Studio' },
        { path: '/member/festive-cards', name: 'Festive Cards Studio' },
        { path: '/family-studio', name: 'Living Archives Studio' },
    ];

    let domAuditScript = '';

    before(() => {
        cy.readFile('scripts/dom_audit.js').then((content) => {
            domAuditScript = content;
        });
    });

    beforeEach(() => {
        loginFully();
    });

    it('renders engaging bespoke graphics for all 6 sub-containers on Creative Studio hub', () => {
        cy.viewport(390, 844);
        cy.visit('/creative-studio');

        cy.get('.cs-hero').should('be.visible');
        cy.get('.cs-card').should('have.length', 6);
        cy.get('.cs-stage--tree svg').should('be.visible');
        cy.get('.cs-stage--flyers svg').should('be.visible');
        cy.get('.cs-stage--cards svg').should('be.visible');
        cy.get('.cs-stage--archives svg').should('be.visible');
        cy.get('.cs-card[href="/arcade"]').should('be.visible');

        cy.get('.cs-card__cta').each(($cta) => {
            expect($cta[0].getBoundingClientRect().height).to.be.gte(44);
        });
    });

    it('enables creating and editing a birthday card seamlessly on mobile (390x844)', () => {
        cy.viewport(390, 844);
        // Deep-link directly into birthday occasion
        cy.visit('/member/festive-cards?occasion=birthday', {
            onBeforeLoad: (win) => {
                try {
                    win.localStorage.setItem('sovereign_studio_tour_seen_v1', '1');
                    win.sessionStorage.setItem('sovereign_studio_tour_seen_v1_session_closed', '1');
                } catch (e) {}
            }
        });

        // 1. Birthday tile should be active and visible on mobile
        cy.get('.fs-occ[data-occasion="birthday"]').should('exist');
        cy.get('.fs-occ[data-occasion="birthday"]').should('have.attr', 'aria-pressed', 'true');

        // 2. Mobile tab navigation should switch to "words" step seamlessly
        cy.get('.fs-capcut-tab[data-step="words"]').click();
        cy.get('#fsRecipient').should('be.visible').clear().type('Adewale');
        cy.get('#fsHeadline').should('be.visible').clear().type('Happy 40th Birthday!');

        // 3. Live preview should reflect typed text
        cy.get('.fc-headline').should('contain.text', 'Happy 40th Birthday!');
        cy.get('.fc-recipient').should('contain.text', 'Adewale');

        // 4. If an archive card exists, the Edit button re-hydrates the studio
        cy.get('body').then(($body) => {
            if ($body.find('.fs-icon-btn--edit').length > 0) {
                cy.get('.fs-icon-btn--edit').first().click();
                cy.get('#fsRecipient').should('be.visible');
            }
        });
    });

    studioRoutes.forEach((route) => {
        it(`${route.name} (${route.path}) has zero horizontal overflow & passes DOM audit across all 4 viewports`, () => {
            viewports.forEach((vp) => {
                cy.viewport(vp.width, vp.height);
                cy.visit(route.path, {
                    onBeforeLoad: (win) => {
                        try {
                            win.localStorage.setItem('sovereign_studio_tour_seen_v1', '1');
                            win.localStorage.setItem('sovereign_festive_cards_tour_seen_v1', '1');
                            win.localStorage.setItem('fp_tour_completed', 'true');
                            win.localStorage.setItem('organogram_tour_seen', 'true');
                            win.localStorage.setItem('app_tour_dismissed', 'true');
                            win.sessionStorage.setItem('sovereign_studio_tour_seen_v1_session_closed', '1');
                        } catch (e) {}
                    }
                });
                cy.wait(300); // Allow 200ms navbar/theme CSS transitions to settle

                cy.window().then((win) => {
                    win.document.querySelectorAll('.sspot-overlay').forEach(el => el.remove());
                    const docWidth = win.document.documentElement.scrollWidth;
                    const winWidth = win.innerWidth;
                    expect(docWidth, `${route.path} scrollWidth on ${vp.name}`).to.be.lte(winWidth + 2);

                    win.eval(domAuditScript);
                    const report = win.runSovereignDomAudit();
                    expect(
                        report.violations,
                        `${route.path} DOM audit violations on ${vp.name}: ${JSON.stringify(report.violations)}`
                    ).to.have.length(0);
                });
            });
        });
    });
});
