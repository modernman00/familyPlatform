import axios from 'axios';
import Swal from 'sweetalert2';
import { id, showError, qSel, msgException, log } from '@shared';
import { deleteNotification, esc, getCsrfToken } from '../global.js';
import { addToNotificationTab, increaseNotificationCount } from '../navbar';
import { friendRequestCard } from '../profilePage/htmlFolder/friendRequestCard';

// Attach a click event listener to the document
/**
 * Attach a click event listener to the document. When a button with the id `addFamily<userId>` is clicked, send a family request to the user identified by the userId and update the button's HTML and disable it.
 it returns the notification details for the approvers tab
 * 
 * @param {MouseEvent} e - The event object.
 */
document.onclick = async (e) => {
  try {
    // Get the target element's ID (defensively checking closest button or element with ID)
    const btn = e.target.closest('button') || e.target.closest('[id]');
    const targetId = btn ? btn.id : (e.target.id || '');
    if (!targetId) return;

    // Check if the ID includes 'addFamily'
    if (targetId.includes('addFamily')) {
      const targetUserId = btn.getAttribute('data-target-id') || targetId.replace('addFamily', '');
      const targetName = btn.getAttribute('data-target-name') || 'this relative';
      const firstName = targetName.split(' ')[0] || targetName;

      // 3-Pillar Taxonomy Presets for Connected Kin (Artboards 18, 19, 20 — Line Icons, Zero Emoji)
      const kinshipPillars = {
        in_laws: {
          key: 'in_laws',
          icon: `<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="12" r="5"/><circle cx="15" cy="12" r="5"/></svg>`,
          title: 'In-laws',
          desc: 'Connected by marriage',
          roles: [
            'Brother-in-Law',
            'Sister-in-Law',
            'Parent-in-Law',
            'Son-in-Law / Daughter-in-Law',
            'Spouse’s Relative',
            'Other In-Law'
          ]
        },
        extended_lineage: {
          key: 'extended_lineage',
          icon: `<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="5" r="2.5"/><circle cx="6" cy="19" r="2.5"/><circle cx="18" cy="19" r="2.5"/><path d="M12 7.5V12m0 0H6v4.5m6-4.5h6v4.5"/></svg>`,
          title: 'Extended lineage',
          desc: 'Maternal or blood branch',
          roles: [
            'Maternal Cousin',
            'Paternal Cousin',
            'Aunt / Uncle',
            'Niece / Nephew',
            'Grandparent / Elder',
            'Other Blood Relative'
          ]
        },
        family_friend: {
          key: 'family_friend',
          icon: `<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/></svg>`,
          title: 'Family friend',
          desc: 'Godparent, close to family',
          roles: [
            'Lifelong Family Friend',
            'Godparent / Godchild',
            'Family Elder / Mentor',
            'Neighbour / Associate',
            'Other Family Friend'
          ]
        }
      };

      let selectedCategory = 'extended_lineage';
      let selectedRole = 'Maternal Cousin';
      let hasUserManuallyEditedNote = false;

      // Smart Contextual Draft Templates per Pillar & Role
      const getDraftTemplates = (catKey, role, name) => {
        const cleanName = name || 'there';
        if (catKey === 'in_laws') {
          if (role.includes('Parent')) {
            return [
              { label: 'Respectful', text: `Dear ${cleanName}, sending warm regards and respect. Delighted to connect with you here on FamilyPlatform.` },
              { label: 'Family Circle', text: `Hello ${cleanName}, wishing you good health and joy. Excited to connect our family circles and share updates.` },
              { label: 'Warm Hello', text: `Dear ${cleanName}, hope you are doing wonderfully. Looking forward to keeping in touch.` }
            ];
          }
          if (role.includes('Son-in-Law') || role.includes('Daughter-in-Law')) {
            return [
              { label: 'Warm Welcome', text: `Dear ${cleanName}, so wonderful to connect with you on FamilyPlatform! Sending warm family love.` },
              { label: 'Family Updates', text: `Hello ${cleanName}, excited to connect as family and share milestones and celebrations.` },
              { label: 'Warm Hello', text: `Hi ${cleanName}, hope all is well with you. Delighted to stay in touch on here.` }
            ];
          }
          return [
            { label: 'Warm Hello', text: `Hi ${cleanName}, hope you're doing well! Reaching out to connect our families on the platform and stay in touch.` },
            { label: 'Family News', text: `Hello ${cleanName}, wonderful to see you here! Let's connect as in-laws to share celebrations and family updates.` },
            { label: 'Household Regards', text: `Hi ${cleanName}, sending warmest greetings from our household! Looking forward to staying connected.` }
          ];
        }

        if (catKey === 'extended_lineage') {
          if (role.includes('Cousin')) {
            return [
              { label: 'Catching Up', text: `Hi ${cleanName}, great to find you here! Let's stay in touch and share updates across our family branches.` },
              { label: 'Family Branches', text: `Hello ${cleanName}! Reaching out from our branch of the family. Wonderful to connect with you here.` },
              { label: 'Milestones', text: `Hi ${cleanName}, hope all is well! Let's connect so we don't miss any family news and celebrations.` }
            ];
          }
          if (role.includes('Aunt') || role.includes('Uncle') || role.includes('Elder') || role.includes('Grandparent')) {
            return [
              { label: 'Warm Respect', text: `Dear ${cleanName}, sending you our deepest respect and warmest family love. Delighted to be connected.` },
              { label: 'Family Regards', text: `Hello ${cleanName}, so happy to see you on the platform! Sending much love from our branch of the family.` },
              { label: 'Staying in Touch', text: `Dear ${cleanName}, hope you are doing wonderfully. Looking forward to keeping in touch with you here.` }
            ];
          }
          return [
            { label: 'Reconnecting', text: `Hi ${cleanName}, so great to discover family here! Let's connect our branches and stay in touch.` },
            { label: 'Lineage Bridge', text: `Hello ${cleanName}, reaching out from our side of the family. Delighted to connect on FamilyPlatform!` },
            { label: 'Warm Wishes', text: `Hi ${cleanName}, sending warm wishes from our household. Excited to share family updates with you.` }
          ];
        }

        // family_friend
        if (role.includes('Godparent') || role.includes('Godchild')) {
          return [
            { label: 'Special Bond', text: `Dear ${cleanName}, so wonderful to connect with you here! Thank you for always being such a special part of our lives.` },
            { label: 'Warm Blessings', text: `Hello ${cleanName}, sending warmest family love and blessings. Great to have you in our connected circle!` },
            { label: 'Catch Up', text: `Dear ${cleanName}, hope you are keeping well. Looking forward to sharing our family updates with you.` }
          ];
        }
        return [
          { label: 'Warm Hello', text: `Hi ${cleanName}, so lovely to see you on FamilyPlatform! You've always been like family to our household.` },
          { label: 'Family Moments', text: `Hello ${cleanName}, hope you're doing great! Let's stay connected and share our family moments and news.` },
          { label: 'Household Regards', text: `Hi ${cleanName}, sending warmest greetings from all of us! Delighted to connect with you on here.` }
        ];
      };

      const renderPillarCards = () => {
        return Object.values(kinshipPillars).map(p => {
          const isActive = p.key === selectedCategory;
          return `
          <button type="button" class="kinship-pillar-card" data-pillar="${p.key}" aria-pressed="${isActive}">
            <span class="kinship-pillar-icon" aria-hidden="true">${p.icon}</span>
            <strong>${p.title}</strong>
            <span class="kinship-muted">${p.desc}</span>
          </button>
        `;
        }).join('');
      };

      const renderRoleChips = (categoryKey) => {
        const pillar = kinshipPillars[categoryKey] || kinshipPillars.extended_lineage;
        return pillar.roles.map((r) => {
          const isActive = r === selectedRole;
          return `
          <button type="button" class="kinship-role-chip" data-role="${r}" aria-pressed="${isActive}">${r}</button>
        `;
        }).join('');
      };

      const renderDraftPills = (categoryKey, roleName) => {
        const drafts = getDraftTemplates(categoryKey, roleName, firstName);
        return drafts.map((d, idx) => `
          <button type="button" class="kinship-draft-pill" aria-pressed="${idx === 0}">${d.label}</button>
        `).join('');
      };

      const initialDrafts = getDraftTemplates(selectedCategory, selectedRole, firstName);
      const initialDefaultNote = initialDrafts[0]?.text || '';
      const targetInitials = targetName.split(' ').filter(Boolean).slice(0, 2).map(part => part[0]?.toUpperCase() || '').join('') || 'FK';

      const modalHtml = `
        <style>
          .swal2-popup.swal2-modal.swal-kinship-modal {
            --kinship-surface: #ffffff;
            --kinship-panel: #f8fafc;
            --kinship-border: #cbd5e1;
            --kinship-ink: #0f172a;
            --kinship-muted: #475569;
            --kinship-accent: #a31621;
            --kinship-selected: #fdf2f2;
            display: flex !important;
            flex-direction: column;
            max-width: 100%;
            max-height: 92vh;
            max-height: 92dvh;
            overflow: hidden;
            padding: var(--space-6, 24px) !important;
            border: 1px solid var(--kinship-border) !important;
            background: var(--kinship-surface) !important;
          }
          :is(.dark, html.dark-mode, body.dark-mode, body.dark-theme, [data-bs-theme="dark"])
            .swal2-popup.swal2-modal.swal-kinship-modal {
            --kinship-surface: #1e293b;
            --kinship-panel: #111827;
            --kinship-border: #64748b;
            --kinship-ink: #f8fafc;
            --kinship-muted: #cbd5e1;
            --kinship-accent: #fda4af;
            --kinship-selected: #442633;
          }
          .swal2-popup.swal2-modal.swal-kinship-modal .swal2-title {
            display: none !important;
          }
          .swal-kinship-modal .swal2-html-container {
            overflow: auto;
            flex: 1 1 auto;
            min-height: 0;
            margin: 0;
            padding: var(--space-1, 4px);
            overscroll-behavior: contain;
            scrollbar-width: thin;
          }
          .kinship-content {
            color: var(--kinship-ink);
            font-size: var(--text-sm, .875rem);
            overflow-wrap: anywhere;
            text-align: left;
          }
          .kinship-heading {
            color: var(--kinship-ink);
            margin: 0;
            font-size: var(--text-lg, 1.25rem);
            font-weight: 700;
            line-height: 1.25;
          }
          .kinship-muted {
            color: var(--kinship-muted);
          }
          .kinship-header,
          .kinship-step-heading,
          .kinship-note-heading,
          .kinship-privacy {
            display: flex;
            align-items: center;
            gap: var(--space-2, 8px);
          }
          .kinship-header {
            gap: var(--space-3, 12px);
            margin-bottom: var(--space-4, 16px);
            padding-bottom: var(--space-4, 16px);
            border-bottom: 1px solid var(--kinship-border);
          }
          .kinship-note-heading {
            justify-content: space-between;
          }
          .kinship-section-gap {
            margin-bottom: var(--space-2, 8px);
          }
          .kinship-avatar,
          .kinship-step-badge {
            display: inline-grid;
            place-items: center;
            flex-shrink: 0;
            border-radius: 50%;
            background: var(--kinship-selected);
            color: var(--kinship-accent);
            font-weight: 700;
          }
          .kinship-avatar {
            width: var(--tap-min, 44px);
            height: var(--tap-min, 44px);
            font-size: var(--text-base, 1rem);
          }
          .kinship-step-badge {
            width: var(--space-6, 24px);
            height: var(--space-6, 24px);
            font-size: var(--text-xs, .75rem);
          }
          .swal-kinship-body-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.08fr) minmax(0, .92fr);
            gap: var(--space-6, 24px);
          }
          .kinship-pillar-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: var(--space-2, 8px);
            margin-bottom: var(--space-4, 16px);
          }
          .kinship-chip-list {
            display: flex;
            flex-wrap: wrap;
            gap: var(--space-2, 8px);
          }
          .kinship-content button {
            min-width: var(--tap-min, 44px);
            min-height: var(--tap-min, 44px);
            padding: var(--space-2, 8px);
            border: 1px solid var(--kinship-border);
            background: var(--kinship-panel);
            color: var(--kinship-ink);
            font-size: var(--text-sm, .875rem);
            line-height: 1.35;
          }
          .kinship-content button[aria-pressed="true"] {
            border-color: var(--kinship-accent);
            background: var(--kinship-selected);
            color: var(--kinship-accent);
          }
          .kinship-pillar-card {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: var(--space-1, 4px);
            border-radius: var(--radius-md, 12px);
            text-align: left;
          }
          .kinship-pillar-card .kinship-muted {
            font-size: var(--text-xs, .75rem);
          }
          .kinship-chip-list button {
            flex-shrink: 0;
            border-radius: 999px;
            padding-inline: var(--space-3, 12px);
            white-space: nowrap;
            font-weight: 600;
          }
          .kinship-content .kinship-clear {
            background: transparent;
            border-color: transparent;
            color: var(--kinship-accent);
            font-weight: 600;
          }
          @media (hover: hover) {
            .kinship-content button:hover {
              border-color: var(--kinship-accent);
            }
          }
          .swal-kinship-modal :is(button, input, textarea):focus-visible {
            outline: 2px solid var(--kinship-accent);
            outline-offset: 2px;
          }
          .swal-kinship-modal .kinship-field,
          .swal-kinship-modal .kinship-privacy {
            background: var(--kinship-panel) !important;
            border: 1px solid var(--kinship-border) !important;
            border-radius: var(--radius-md, 12px);
            color: var(--kinship-ink) !important;
            font-size: var(--text-sm, .875rem);
            padding: var(--space-3, 12px);
          }
          .swal-kinship-modal .kinship-field::placeholder {
            color: var(--kinship-muted);
            opacity: 1;
          }
          .kinship-custom-wrapper {
            margin-top: var(--space-2, 8px);
          }
          .kinship-custom-role {
            min-height: var(--tap-min, 44px);
          }
          .swal-kinship-modal .kinship-field {
            display: block;
            width: 100%;
            line-height: 1.5;
          }
          .kinship-note {
            resize: vertical;
          }
          .kinship-count {
            margin: var(--space-1, 4px) 0 var(--space-4, 16px);
            text-align: right;
          }
          .kinship-count,
          .swal-kinship-modal .kinship-privacy {
            font-size: var(--text-xs, .75rem);
          }
          .kinship-privacy {
            align-items: flex-start;
          }
          .kinship-privacy i {
            flex-shrink: 0;
            color: var(--kinship-accent);
          }
          .swal2-popup.swal-kinship-modal .swal2-actions {
            display: flex;
            flex: 0 0 auto;
            flex-wrap: wrap;
            justify-content: flex-end;
            gap: var(--space-2, 8px);
            width: 100%;
            margin: var(--space-2, 8px) 0 0;
            padding-top: var(--space-3, 12px);
            border-top: 1px solid var(--kinship-border);
          }
          .swal2-popup.swal-kinship-modal .swal2-actions button {
            width: auto !important;
            min-width: var(--tap-min, 44px);
            flex: 0 0 auto !important;
            margin: 0;
            padding-inline: var(--space-3, 12px) !important;
          }
          .swal2-popup.swal-kinship-modal .swal2-confirm {
            background: var(--cta-bg, #a31621) !important;
            color: #ffffff !important;
          }
          .swal2-popup.swal-kinship-modal .swal2-cancel {
            background: var(--kinship-panel) !important;
            color: var(--kinship-ink) !important;
            border: 1px solid var(--kinship-border);
          }
          @media (max-width: 859.98px) {
            .swal2-popup.swal-kinship-modal {
              width: 560px !important;
            }
            .swal-kinship-body-grid {
              grid-template-columns: minmax(0, 1fr);
              gap: var(--space-4, 16px);
            }
          }
          @media (max-width: 640px) {
            .kinship-chip-list .kinship-draft-pill {
              padding-inline: var(--space-2, 8px);
              font-size: var(--text-xs, .75rem);
            }
            .swal-kinship-modal .kinship-field {
              font-size: var(--text-base, 1rem);
            }
            .swal2-popup.swal2-modal.swal-kinship-modal {
              padding: var(--space-3, 12px) !important;
            }
            .swal2-popup.swal-kinship-modal .swal2-actions button {
              flex: 1 0 auto !important;
            }
          }
          @media (max-width: 340px) {
            .kinship-pillar-grid {
              grid-template-columns: minmax(0, 1fr);
            }
          }
        </style>

        <div class="kinship-content">
          <header class="kinship-header">
            <span class="kinship-avatar" aria-hidden="true">${esc(targetInitials)}</span>
            <div>
              <h2 id="kinshipDialogTitle" class="kinship-heading">Connect with ${esc(targetName)}</h2>
              <span class="kinship-muted">Extended family · Connect as kin</span>
            </div>
          </header>

          <div class="swal-kinship-body-grid">
            <div>
              <div class="kinship-step-heading kinship-section-gap">
                <span class="kinship-step-badge" aria-hidden="true">1</span>
                <strong id="kinshipCategoryLabel">How are you connected to ${esc(firstName)}?</strong>
              </div>
              <div id="kinshipPillarContainer" class="kinship-pillar-grid" role="group" aria-labelledby="kinshipCategoryLabel">
                ${renderPillarCards()}
              </div>

              <div class="kinship-step-heading kinship-section-gap">
                <span class="kinship-step-badge" aria-hidden="true">2</span>
                <strong id="kinshipRoleLabel">Who is ${esc(firstName)} to you?</strong>
              </div>
              <div id="kinshipRoleContainer" class="kinship-chip-list" role="group" aria-labelledby="kinshipRoleLabel">
                ${renderRoleChips(selectedCategory)}
              </div>

              <div class="kinship-custom-wrapper" id="customRoleWrapper" hidden>
                <input type="text" id="kinshipCustomRole" class="form-control kinship-field kinship-custom-role" aria-label="Specify relationship" placeholder="Specify relationship (e.g. second cousin)" maxlength="100">
              </div>
            </div>

            <div>
              <div>
                <div class="kinship-note-heading kinship-section-gap">
                  <div class="kinship-step-heading">
                    <span class="kinship-step-badge" aria-hidden="true">3</span>
                    <label for="kinshipNote"><strong>Add a note</strong> <span class="kinship-muted">(optional)</span></label>
                  </div>
                  <button type="button" id="kinshipClearNoteBtn" class="kinship-clear">Clear</button>
                </div>

                <div id="kinshipDraftPillsContainer" class="kinship-chip-list kinship-section-gap" role="group" aria-label="Suggested notes">
                  ${renderDraftPills(selectedCategory, selectedRole)}
                </div>

                <textarea id="kinshipNote" class="form-control kinship-field kinship-note" rows="3" maxlength="255" placeholder="Pick a draft above or write your own message...">${esc(initialDefaultNote)}</textarea>
                <p id="kinshipCharCount" class="kinship-count kinship-muted">${initialDefaultNote.length}/255</p>
              </div>

              <div class="kinship-privacy">
                <i class="bi bi-shield-check" aria-hidden="true"></i>
                <div>
                  <div><strong>You'll share:</strong> family feed, stories and tree.</div>
                  <div><strong>Stays private:</strong> phone, email, address and birth year. Change these anytime in Settings.</div>
                </div>
              </div>
            </div>
          </div>
        </div>
      `;

      const { isConfirmed, value } = await Swal.fire({
        html: modalHtml,
        showCancelButton: true,
        focusConfirm: false,
        confirmButtonText: 'Send connection request',
        cancelButtonText: 'Cancel',
        width: 780,
        customClass: {
          popup: 'swal-kinship-modal'
        },
        didOpen: () => {
          const popup = Swal.getPopup();
          popup.setAttribute('aria-labelledby', 'kinshipDialogTitle');
          const pillarCards = popup.querySelectorAll('.kinship-pillar-card');
          const roleContainer = popup.querySelector('#kinshipRoleContainer');
          const customWrapper = popup.querySelector('#customRoleWrapper');
          const customInput = popup.querySelector('#kinshipCustomRole');
          const draftPillsContainer = popup.querySelector('#kinshipDraftPillsContainer');
          const noteTextarea = popup.querySelector('#kinshipNote');
          const charCount = popup.querySelector('#kinshipCharCount');
          const clearNoteBtn = popup.querySelector('#kinshipClearNoteBtn');

          const updateCharCount = () => {
            if (charCount && noteTextarea) {
              charCount.textContent = `${noteTextarea.value.length}/255`;
            }
          };

          const highlightActivePill = (activeIdx) => {
            if (!draftPillsContainer) return;
            const pills = draftPillsContainer.querySelectorAll('.kinship-draft-pill');
            pills.forEach((pill, idx) => {
              pill.setAttribute('aria-pressed', String(idx === activeIdx));
            });
          };

          const updateDraftsUI = (preserveIfUserEdited = true) => {
            const drafts = getDraftTemplates(selectedCategory, selectedRole, firstName);
            if (draftPillsContainer) {
              draftPillsContainer.innerHTML = renderDraftPills(selectedCategory, selectedRole);
              const pills = draftPillsContainer.querySelectorAll('.kinship-draft-pill');
              pills.forEach((pill, idx) => {
                pill.onclick = (ev) => {
                  ev.preventDefault();
                  const targetDraft = drafts[idx];
                  if (targetDraft && noteTextarea) {
                    noteTextarea.value = targetDraft.text;
                    hasUserManuallyEditedNote = false;
                    updateCharCount();
                    highlightActivePill(idx);

                    // Tactile visual feedback on insertion
                    noteTextarea.style.transition = 'box-shadow 0.25s ease';
                    noteTextarea.style.boxShadow = '0 0 0 3px rgba(2, 132, 199, 0.25)';
                    setTimeout(() => { if (noteTextarea) noteTextarea.style.boxShadow = 'none'; }, 500);
                  }
                };
              });
            }

            // Auto-populate default draft if user hasn't typed their own custom note
            if (!preserveIfUserEdited || !hasUserManuallyEditedNote) {
              if (noteTextarea && drafts[0]) {
                noteTextarea.value = drafts[0].text;
                updateCharCount();
                highlightActivePill(0);
              }
            } else {
              highlightActivePill(-1);
            }
          };

          const updateRoleListeners = () => {
            const roleChips = roleContainer.querySelectorAll('.kinship-role-chip');
            roleChips.forEach(chip => {
              chip.onclick = () => {
                roleChips.forEach(roleChip => {
                  roleChip.setAttribute('aria-pressed', String(roleChip === chip));
                });
                selectedRole = chip.getAttribute('data-role') || '';

                customWrapper.hidden = !selectedRole.includes('Other');
                if (!customWrapper.hidden) customInput.focus();

                updateDraftsUI(true);
              };
            });
          };

          pillarCards.forEach(card => {
            card.onclick = () => {
              pillarCards.forEach(pillar => {
                pillar.setAttribute('aria-pressed', String(pillar === card));
              });
              selectedCategory = card.getAttribute('data-pillar') || 'extended_lineage';
              
              // Set default role for new category
              const defaultPillar = kinshipPillars[selectedCategory];
              selectedRole = defaultPillar?.roles[0] || 'Connected Kin';

              roleContainer.innerHTML = renderRoleChips(selectedCategory);
              customWrapper.hidden = true;
              updateRoleListeners();
              updateDraftsUI(true);
            };
          });

          if (noteTextarea) {
            noteTextarea.oninput = () => {
              hasUserManuallyEditedNote = true;
              updateCharCount();
              highlightActivePill(-1);
            };
          }

          if (clearNoteBtn) {
            clearNoteBtn.onclick = (ev) => {
              ev.preventDefault();
              if (noteTextarea) {
                noteTextarea.value = '';
                hasUserManuallyEditedNote = true;
                updateCharCount();
                highlightActivePill(-1);
                noteTextarea.focus();
              }
            };
          }

          updateRoleListeners();
          updateDraftsUI(false);
        },
        preConfirm: () => {
          const popup = Swal.getPopup();
          const customRoleEl = popup.querySelector('#kinshipCustomRole');
          const noteEl = popup.querySelector('#kinshipNote');

          let finalRole = selectedRole;
          if (selectedRole.includes('Other') && customRoleEl && customRoleEl.value.trim() !== '') {
            finalRole = customRoleEl.value.trim();
          }

          return {
            category: selectedCategory,
            role: finalRole,
            note: noteEl ? noteEl.value.trim() : ''
          };
        }
      });

      if (isConfirmed && value) {
        btn.disabled = true;
        const originalText = btn.innerHTML;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Sending...';

        try {
          // Fetch approver details for the user
          const approverDetails = await fetchApproverData(targetUserId);

          const familyRequestData = {
            approver: approverDetails,
            relationship_category: value.category,
            relationship_role: value.role,
            relationship_note: value.note,
            emailPath: 'msg/request_premium',
          };

          // Send the family request data to the server
          const result = await sendFamilyRequest(familyRequestData);

          if (result.data.status === 'success' && result.data.message === 'Request sent') {
            btn.innerHTML = '<i class="bi bi-check2-circle text-success me-1"></i> Request Sent';
            btn.classList.remove('btn-stitch-connect');
            btn.classList.add('btn-outline-success');
            btn.disabled = true;

            Swal.fire({
              icon: 'success',
              title: 'Request Sent!',
              html: `
                <p class="text-muted small mb-0">
                  Your connection request has been sent to <strong>${targetName}</strong> as <strong>${value.role}</strong>.
                  They will receive a notification capturing this relationship and your respective family trees will remain private.
                </p>
              `,
              confirmButtonColor: '#059669',
              confirmButtonText: 'Great!'
            });
          } else if (result.data.status === 'error' && result.data.message === 'Request already pending') {
            btn.innerHTML = 'Request Pending';
            btn.disabled = true;
            Swal.fire('Request Pending', 'You already have an active request pending with this member.', 'info');
          } else {
            btn.innerHTML = originalText;
            btn.disabled = false;
            Swal.fire('Error', result.data.message || 'Unable to send request. Please try again.', 'error');
          }
        } catch (requestErr) {
          btn.innerHTML = originalText;
          btn.disabled = false;
          showError(requestErr);
          const errText = requestErr.response?.data?.message || requestErr.message || 'Error sending connection request';
          Swal.fire('Error', errText, 'error');
        }
      }
    } else if (targetId.includes('removeProfile')) {
      // Extract the user ID from the target ID
      const userId = targetId.replace('removeProfile', '');
      const url = `/allMembers/removeProfile/${userId}`;

      // Confirm with SweetAlert warning modal
      const result = await Swal.fire({
        title: 'Are you sure?',
        text: 'You will no longer see this profile and associated posts. Are you sure you want to remove this connection?',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#a31621',
        confirmButtonText: 'Yes, remove connection!'
      });

      if (result.isConfirmed) {
        const memberCard = qSel(`.member_profile_${userId}`) || id(userId) || (btn ? btn.closest('.member-card') : null);

        try {
          const csrfToken = getCsrfToken();
          const response = await axios.delete(url, {
            headers: {
              'X-CSRF-TOKEN': csrfToken,
              'X-XSRF-TOKEN': csrfToken,
              'X-Requested-With': 'XMLHttpRequest'
            },
            params: {
              token: csrfToken
            },
            data: {
              token: csrfToken
            }
          });

          if (response.data && (response.data.status === 'success' || response.data.message === 'success')) {
            if (memberCard) {
              memberCard.remove();
            }

            // Update member count badge
            const container = id('allMembers');
            if (container) {
              const remaining = container.querySelectorAll('.member-card').length;
              const countStr = remaining.toLocaleString();
              const memberCountBadge = id('memberCount');
              const memberCountDisplay = id('memberCountDisplay');
              if (memberCountBadge) memberCountBadge.textContent = countStr;
              if (memberCountDisplay) memberCountDisplay.textContent = countStr;

              if (remaining === 0) {
                container.innerHTML = `
                  <div class="col-12 text-center py-5 bg-white rounded-4 border w-100" style="grid-column: 1 / -1; border-radius: var(--stitch-radius-lg);">
                      <div class="mx-auto mb-3 d-flex align-items-center justify-content-center" style="width: 64px; height: 64px; font-size: 1.8rem; background: var(--stitch-primary-container); color: var(--stitch-primary); border-radius: 50%;">
                          <i class="bi bi-people"></i>
                      </div>
                      <h5 class="fw-bold text-dark mb-1">No Members in View</h5>
                      <p class="text-muted small mb-3" style="max-width: 440px; margin: 0 auto;">
                          There are no matching relatives in this directory category yet. Invite or connect with your family members to build your network.
                      </p>
                      <a href="/familyStudio" class="btn btn-primary btn-sm fw-bold px-4 py-2" style="border-radius: var(--stitch-radius-pill);">
                          <i class="bi bi-plus-circle-fill me-1"></i> Open Family Studio
                      </a>
                  </div>
                `;
              }
            }

            Swal.fire({
              title: 'Removed!',
              text: 'Member connection has been removed successfully.',
              icon: 'success',
              timer: 2000,
              showConfirmButton: false
            });
          } else {
            const errText = response.data?.message || 'Error deleting profile';
            msgException(errText);
            Swal.fire('Error', errText, 'error');
          }
        } catch (err) {
          showError(err);
          const errText = err.response?.data?.message || err.message || 'Error deleting profile';
          Swal.fire('Error', errText, 'error');
        }
      }
    } else if (targetId.includes('seeProfile')) {

      // Extract the user ID from the target ID
      const userId = targetId.replace('seeProfile', '');

      // redirect to 'allMembers/setProfile/'+userId
      window.location.href = `/allMembers/seeProfile/${userId}`;

    } else if (targetId.includes('familyTree')) {

      // Extract the user ID from the target ID
      const userId = targetId.replace('familyTree', '');

      // redirect to 'allMembers/setProfile/'+userId
      window.location.href = `/organogram/${userId}`;
    } else if (targetId.includes('nudgeMigrate')) {
      const targetUserId = btn.getAttribute('data-target-id') || targetId.replace('nudgeMigrate', '');
      const targetName = btn.getAttribute('data-target-name') || 'this relative';
      const safeTargetName = esc(targetName);
      const userFamCodes = Array.isArray(window.__FP_USER_FAM_CODES__)
        ? window.__FP_USER_FAM_CODES__.filter((c) => typeof c === 'string' && c.trim() !== '')
        : [];
      const hasMultipleCodes = userFamCodes.length > 1;
      const famCodeSelectorHtml = hasMultipleCodes
        ? `
          <div class="form-group text-start mb-3">
            <label for="swal-nudge-famcode" class="form-label small fw-semibold text-secondary">Which family code should they join?</label>
            <select id="swal-nudge-famcode" class="form-select form-select-sm">
              ${userFamCodes.map((code) => `<option value="${esc(code)}">#${esc(code)}</option>`).join('')}
            </select>
          </div>
        `
        : '';

      const { value: formValues, isConfirmed } = await Swal.fire({
        title: `Nudge ${safeTargetName}?`,
        html: `
          <p class="text-muted small mb-3">
            Invite ${safeTargetName} to migrate to your family network so you can share your family tree, events, and memories.
          </p>
          ${famCodeSelectorHtml}
          <div class="form-group text-start">
            <label for="swal-nudge-note" class="form-label small fw-semibold text-secondary">Optional Note:</label>
            <textarea id="swal-nudge-note" class="form-control form-control-sm" rows="2" placeholder="e.g. Hi! I saw your profile in the directory. Let's unite our family trees!"></textarea>
          </div>
        `,
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#8a1019',
        cancelButtonColor: '#6b7280',
        confirmButtonText: '<i class="bi bi-send-check me-1"></i> Send Nudge',
        cancelButtonText: 'Cancel',
        preConfirm: () => {
          const noteEl = document.getElementById('swal-nudge-note');
          const codeEl = document.getElementById('swal-nudge-famcode');
          return {
            note: noteEl ? noteEl.value.trim() : '',
            familyCode: codeEl ? codeEl.value.trim() : (userFamCodes[0] || '')
          };
        }
      });

      if (isConfirmed) {
        const note = formValues?.note || '';
        const selectedFamilyCode = formValues?.familyCode || '';
        btn.disabled = true;
        const originalText = btn.innerHTML;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Sending...';

        try {
          const csrfToken = getCsrfToken();
          const response = await axios.post('/api/family-migration/nudge', {
            target_user_id: targetUserId,
            note: note || null,
            family_code: selectedFamilyCode || null
          }, {
            headers: {
              'X-CSRF-TOKEN': csrfToken,
              'X-XSRF-TOKEN': csrfToken,
              'Content-Type': 'application/json'
            }
          });

          if (response.data && response.data.success) {
            btn.innerHTML = '<i class="bi bi-check2-circle text-success me-1"></i> Nudge Sent';
            btn.classList.remove('btn-stitch-tonal');
            btn.classList.add('btn-outline-success');
            Swal.fire({
              icon: 'success',
              title: 'Nudge Sent!',
              text: response.data?.email_sent === false
                ? `${targetName} has been invited and will see it in the app, but the email could not be delivered.`
                : `We have sent a migration invitation to ${targetName}. They will receive a notification to review and accept.`,
              confirmButtonColor: '#10b981'
            });
          } else {
            btn.disabled = false;
            btn.innerHTML = originalText;
            Swal.fire({
              icon: 'warning',
              title: 'Notice',
              text: response.data?.message || response.data?.error || 'Unable to send nudge.',
              confirmButtonColor: '#f59e0b'
            });
          }
        } catch (err) {
          btn.disabled = false;
          btn.innerHTML = originalText;
          const errMsg = err.response?.data?.error || err.response?.data?.message || 'A network error occurred. Please try again.';
          Swal.fire({
            icon: 'error',
            title: 'Error',
            text: errMsg,
            confirmButtonColor: '#ef4444'
          });
        }
      }
    } else if (targetId.includes('requestMigrate')) {
      const targetUserId = btn.getAttribute('data-target-id') || targetId.replace('requestMigrate', '');
      const targetName = btn.getAttribute('data-target-name') || 'this family';
      const targetFirstName = btn.getAttribute('data-target-first-name') || targetName.split(' ')[0] || 'this';
      const safeTargetName = esc(targetName);
      const safeFirstName = esc(targetFirstName);

      const { value: note, isConfirmed } = await Swal.fire({
        title: `Join ${safeFirstName} famcode?`,
        html: `
          <p class="text-muted small mb-3">
            Request to migrate your account into <strong>${safeTargetName}</strong>'s family network.
            <br><br>
            <span class="badge bg-primary text-white px-2 py-1"><i class="bi bi-info-circle me-1"></i> Subject to Family Approval</span>
            <br>
            <small class="text-muted mt-2 d-block">Existing members of ${safeFirstName}'s family will be notified to approve your transfer.</small>
          </p>
          <div class="form-group text-start">
            <label for="swal-req-note" class="form-label small fw-semibold text-secondary">Optional Note / Kinship explanation:</label>
            <textarea id="swal-req-note" class="form-control form-control-sm" rows="2" placeholder="e.g. Hello, I am relative to ${safeTargetName}, registering to connect with our family!"></textarea>
          </div>
        `,
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#a31621',
        cancelButtonColor: '#6b7280',
        confirmButtonText: '<i class="bi bi-box-arrow-in-right me-1"></i> Submit Request',
        cancelButtonText: 'Cancel',
        preConfirm: () => {
          const noteEl = document.getElementById('swal-req-note');
          return noteEl ? noteEl.value.trim() : '';
        }
      });

      if (isConfirmed) {
        btn.disabled = true;
        const originalText = btn.innerHTML;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Submitting...';

        try {
          const csrfToken = getCsrfToken();
          const response = await axios.post('/api/family-migration/request', {
            target_user_id: targetUserId,
            note: note || null
          }, {
            headers: {
              'X-CSRF-TOKEN': csrfToken,
              'X-XSRF-TOKEN': csrfToken,
              'Content-Type': 'application/json'
            }
          });

          if (response.data && response.data.success) {
            btn.innerHTML = '<i class="bi bi-hourglass-split text-primary me-1"></i> Request Pending';
            btn.classList.remove('btn-stitch-tonal');
            btn.classList.add('btn-outline-primary');
            Swal.fire({
              icon: 'success',
              title: 'Request Submitted!',
              text: response.data?.email_sent === false
                ? `Your request to join ${targetFirstName}'s family was submitted and members will see it in the app, but the email could not be delivered.`
                : `Your migration request to join ${targetFirstName}'s family has been sent! You will be notified as soon as a family member approves.`,
              confirmButtonColor: '#a31621'
            });
          } else {
            btn.disabled = false;
            btn.innerHTML = originalText;
            Swal.fire({
              icon: 'warning',
              title: 'Notice',
              text: response.data?.message || response.data?.error || 'Unable to submit request.',
              confirmButtonColor: '#f59e0b'
            });
          }
        } catch (err) {
          btn.disabled = false;
          btn.innerHTML = originalText;
          const errMsg = err.response?.data?.error || err.response?.data?.message || 'A network error occurred. Please try again.';
          Swal.fire({
            icon: 'error',
            title: 'Error',
            text: errMsg,
            confirmButtonColor: '#ef4444'
          });
        }
      }
    }
    // else if (targetId.includes('deleteNotification')) {
    //   // Call the deleteNotification function to remove the notification
    //   deleteNotification(targetId);
    // }
    // Extract the user ID from the target ID
  } catch (error) {
    // Handle any errors that occur during execution
    showError(error);
  }
};

// Function to fetch approver data based on user ID
async function fetchApproverData(userId) {
  try {
    const result = await axios.get(
      `/members/familyRequestMgt/getApprover?id=${userId}`,
    );
    const approverDetails = {
      approverFirstName: result.data.message.firstName,
      approverLastName: result.data.message.lastName,
      approverEmail: result.data.message.email,
      approverId: result.data.message.id,
      approverCode: result.data.message.famCode,
    };
    return approverDetails;
  } catch (error) {
    console.error(error);
    throw error;
  }
}


// Function to send family request data to the server
function sendFamilyRequest(data) {
  try {
    const csrfToken = getCsrfToken();
    return axios.post('/members/familyRequestMgt', {
      ...data,
      token: csrfToken
    }, {
      headers: {
        'X-CSRF-TOKEN': csrfToken,
        'X-XSRF-TOKEN': csrfToken,
        'Content-Type': 'application/json'
      }
    });
  } catch (error) {
    showError(error);
  }
}

// Function to update the button's HTML and disable it
function updateButton(targetId, newHTML) {
  const theTargetId = id(targetId);
  theTargetId.innerHTML = newHTML;
  theTargetId.disabled = true;
}

// ADD THE NEW EVENT TO THE NOTIFICATION TAB
