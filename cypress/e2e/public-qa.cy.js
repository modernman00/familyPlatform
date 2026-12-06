describe('Signed-out public pages', () => {
  it('renders the Help Centre link on home, authentication and tool surfaces', () => {
    for (const path of ['/', '/login', '/register', '/kinship-calculator', '/memory-prompts', '/prompts']) {
      cy.request(path).then(({ status, body }) => {
        expect(status, path).to.equal(200);
        const page = new DOMParser().parseFromString(body, 'text/html');
        expect(page.querySelector('footer a[href="/help"]')?.textContent.trim(), path).to.equal('Help Centre');
      });
    }
  });

  it('opens the Help Centre from the home footer', () => {
    cy.visit('/');
    cy.contains('footer a', 'Help Centre').should('have.attr', 'href', '/help').click();
    cy.location('pathname').should('eq', '/how-to-use');
    cy.contains('h1', 'Help Centre').should('be.visible');
  });

  it('lists archive guides separately from the studio and canonicalises the studio alias', () => {
    cy.visit('/prompts');
    cy.contains('h1', 'Family Archive Guides').should('be.visible');
    for (const slug of ['family-recipes-preservation-guide', 'military-service-family-history-questions', 'immigrant-family-origin-story-guide']) {
      cy.get(`main a[href="/prompts/${slug}"]`).should('be.visible');
      cy.request(`/prompts/${slug}`).its('status').should('eq', 200);
    }
    cy.visit('/tools/family-memory-prompts?theme=food');
    cy.contains('h1', 'Oral History Prompt Studio').should('be.visible');
    cy.get('link[rel="canonical"]').should('have.attr', 'href').and('match', /\/memory-prompts$/);
  });

  it('keeps ancestry, relationship, degrees and shared links in sync', () => {
    cy.visit('/kinship-calculator');
    cy.get('#ancestorSelect').select('parent');
    cy.get('#relationshipTitle').should('contain.text', 'Siblings');
    cy.get('#canonDegree').should('have.text', '1st Degree');
    cy.get('#civilDegree').should('have.text', '2nd Degree');

    cy.get('#ancestorSelect').select('grandparent');
    cy.get('#relationshipTitle').should('have.text', 'First Cousins');
    cy.get('#person2Gen').select('3');
    cy.get('#canonDegree').should('have.text', '3rd Degree');
    cy.get('#person1Gen').select('3');
    cy.get('#relationshipTitle').should('have.text', 'Second Cousins');
    cy.get('#dnaShare').should('have.text', '~3.125%');

    for (const [firstDistance, secondDistance] of [['3', '4'], ['4', '3']]) {
      cy.visit(`/kinship-calculator?ancestor=parent&p1=${firstDistance}&p2=${secondDistance}`);
      cy.get('#ancestorSelect').should('have.value', 'great_grandparent');
      cy.get('#relationshipTitle').should('have.text', 'Second Cousin Once Removed');
      cy.get('#dnaShare').should('have.text', '~1.5625%');
      cy.reload();
      cy.get('#person1Gen').should('have.value', firstDistance);
      cy.get('#person2Gen').should('have.value', secondDistance);
      cy.get('#relationshipTitle').should('have.text', 'Second Cousin Once Removed');
    }

    cy.get('#ancestorSelect').select('3rd_great_grandparent');
    cy.get('#relationshipTitle').should('have.text', 'Fourth Cousins');
    cy.get('#ancestorSelect').select('4th_great_grandparent');
    cy.get('#person1Gen').should('have.value', '6');
    cy.get('#person2Gen').should('have.value', '6');
    cy.get('#relationshipTitle').should('have.text', 'Fifth Cousins');
  });

  it('contains no leaked personal names on /register or /why-familyplatform', () => {
    const forbidden = /\b(Wale|Olaogun|Bimbo|Abigail|Toyin)\b/;
    for (const path of ['/register?src=qa', '/why-familyplatform']) {
      cy.request(path).then(({ status, body }) => {
        expect(status, path).to.equal(200);
        expect(body, path).to.not.match(forbidden);
      });
    }
  });

  it('suppresses seasonal ambient snowfall canvas on interactive tool routes', () => {
    for (const path of ['/prompts', '/memory-prompts']) {
      cy.visit(path);
      cy.get('body').then(($body) => {
        const canvas = $body.find('#seasonalAmbientCanvas');
        if (canvas.length > 0) {
          cy.wrap(canvas).should('not.be.visible');
        }
      });
    }
  });

  it('renders distinct loaded hero images on /blogs when articles exist', () => {
    cy.visit('/blogs');
    cy.get('body').then(($body) => {
      const imgs = $body.find('.blog-img-wrap img');
      if (imgs.length > 1) {
        const srcs = new Set();
        cy.wrap(imgs).each(($img) => {
          cy.wrap($img)
            .scrollIntoView()
            .should(($el) => {
              expect($el[0].complete && $el[0].naturalWidth > 0, `loaded ${$el.attr('src')}`).to.be.true;
            });
          srcs.add($img.attr('src'));
        }).then(() => {
          expect(srcs.size, 'distinct blog cover URLs').to.equal(imgs.length);
        });
      }
    });
  });
});
