import { format } from "timeago.js"
import { id, showError } from "@shared"
import { esc } from "../global"
import { isDefaultAvatarSrc, getCachedPortraitData, computeObjectPosition } from "../portraitFraming"

const toSentenceCase = (str) => {
  if (!str || typeof str !== 'string') return '';
  return str
    .toLowerCase()
    .split(' ')
    .map(word => word.charAt(0).toUpperCase() + word.slice(1))
    .join(' ');
};

export const renderHtml = (el) => {
  try {
    if (!el) {
      throw new Error('there is no data');
    }

    const theImg = el.img ? `/resources/images/profile/${el.img}` : '/resources/images/profile/avatarM.png';
    const status = el.status?.toLowerCase() || null;
    let statusButtonHTML = 'Connect';
    let tooltip = (status === 'rejected') ? 'You can send another request' : 'Send connection request';

    if (status === 'request sent') {
      statusButtonHTML = 'Request Sent';
    }
    const disableButton = (status === 'request sent') ? 'disabled' : '';

    // Determine Relation Category & Human-Friendly Status Chip
    const relType = el.relationType || 'other';
    let roleChipHtml = '';
    let categoryKey = 'explore';

    if (relType === 'family') {
      categoryKey = 'family';
      roleChipHtml = `<span class="role-chip role-chip-family"><i class="bi bi-house-heart-fill"></i> Same Family</span>`;
    } else if (relType === 'approved_you' || relType === 'you_approved') {
      categoryKey = 'connected';
      const roleDetail = el.relationship_role ? ` (${esc(el.relationship_role)})` : '';
      roleChipHtml = `<span class="role-chip role-chip-connected"><i class="bi bi-check2-circle"></i> Connected Kin${roleDetail}</span>`;
    } else {
      categoryKey = 'explore';
      roleChipHtml = `<span class="role-chip role-chip-directory"><i class="bi bi-globe2"></i> Directory</span>`;
    }

    // el.* fields are user-authored — escape every one before it hits innerHTML (SEC-2).
    const idSafe = esc(el.id);
    const firstName = toSentenceCase(el.firstName || '');
    const lastName = toSentenceCase(el.lastName || '');
    const fullNameRaw = `${firstName} ${lastName}`.trim();
    const fullName = esc(fullNameRaw);
    const firstNameSafe = esc(firstName || fullNameRaw || 'Relative');
    const location = esc(el.country ? toSentenceCase(el.country) : 'Location not set');
    const showFamCode = relType === 'family' && Boolean(el.famCode);
    const famCode = showFamCode ? esc(String(el.famCode).trim().toUpperCase()) : '';
    const emailSafe = esc(el.email || 'Email not provided');
    const imgSafe = esc(theImg);
    const isDefaultAvatar = isDefaultAvatarSrc(theImg);
    let imgPortraitAttrs = '';
    if (isDefaultAvatar) {
      imgPortraitAttrs = 'class="is-default-avatar"';
    } else {
      imgPortraitAttrs = 'data-smart-portrait="1"';
      const cached = getCachedPortraitData(theImg);
      if (cached) {
        const target = cached.box || cached.focal;
        const estW = 300;
        const estH = 260;
        // For cached box/focal before image natural dimensions are read, use center-estimate or exact 9:16 portrait estimate if focal
        const cachedPos = cached.box
          ? `${Math.round((cached.box.x + cached.box.w * 0.5) * 1000) / 10}% ${Math.round(Math.min(100, Math.max(0, (cached.box.y + cached.box.h * 0.45) * 1000)) / 10)}%`
          : computeObjectPosition(target, 900, 1200, estW, estH);
        imgPortraitAttrs += ` style="object-position: ${esc(cachedPos)};"`;
      }
    }

    const migrationButtonsHtml = `
                <button class="btn-stitch-tonal btn-nudge-family w-100 mt-2" 
                        id="nudgeMigrate${idSafe}" 
                        data-target-id="${idSafe}" 
                        data-target-name="${fullName}" 
                        data-target-first-name="${firstNameSafe}" 
                        style="white-space: nowrap; flex-shrink: 0;"
                        title="Invite relative to migrate to your family network">
                    <i class="bi bi-send-check text-primary me-1" style="pointer-events: none;"></i> Nudge to Join Your Family Code
                </button>
                <button class="btn-stitch-tonal btn-request-migration w-100 mt-1" 
                        id="requestMigrate${idSafe}" 
                        data-target-id="${idSafe}" 
                        data-target-name="${fullName}" 
                        data-target-first-name="${firstNameSafe}" 
                        style="font-size: 0.82rem; opacity: 0.85; white-space: nowrap; flex-shrink: 0;"
                        title="Request to join ${firstNameSafe}'s family network">
                    <i class="bi bi-box-arrow-in-right me-1" style="pointer-events: none;"></i> Join ${firstNameSafe} famcode
                </button>
    `;

    const html = `
    <div class="member-card member_profile_${idSafe}" id="${idSafe}" data-category="${categoryKey}" data-search="${esc(fullNameRaw.toLowerCase() + ' ' + (el.email || ''))}">
        <div class="card-cover"></div>

        <div class="avatar-wrapper">
             <img src="${imgSafe}" alt="${fullName}" loading="lazy" ${imgPortraitAttrs}>
             <span class="avatar-online-dot"></span>
        </div>

        <div class="member-card-body">
            ${roleChipHtml}
            <h4 class="member-name text-truncate" title="${fullName}">${fullName}</h4>

            <span class="member-location-chip">
                <i class="bi bi-geo-alt-fill text-danger"></i> ${location}
            </span>

            <div class="member-details">
                ${showFamCode ? `
                <div class="member-detail">
                    <i class="bi bi-hash"></i>
                    <span class="fw-bold">${famCode}</span>
                </div>
                ` : ''}
                <div class="member-detail">
                    <i class="bi bi-envelope"></i>
                    <span class="text-truncate">${emailSafe}</span>
                </div>
                ${relType !== 'other' ? `
                <div class="member-detail">
                    <i class="bi bi-calendar-check"></i> 
                    <span>Connected ${format(el.created_at)}</span>
                </div>
                ` : ''}
            </div>

            <div class="member-interests">
                ${relType === 'family' ? `
                <button class="btn-stitch-primary" id="seeProfile${idSafe}">
                    <i class="bi bi-person-badge-fill" style="pointer-events: none;"></i> View Profile
                </button>
                <div class="d-flex gap-2">
                    <button class="btn-stitch-tonal flex-grow-1" id="familyTree${idSafe}" title="View in Family Tree">
                        <i class="bi bi-diagram-3-fill" style="pointer-events: none;"></i> Tree
                    </button>
                    <button class="btn-stitch-danger flex-grow-1" id="removeProfile${idSafe}" title="Remove from Family">
                        <i class="bi bi-person-dash-fill" style="pointer-events: none;"></i> Remove
                    </button>
                </div>
                ` : (relType === 'approved_you' || relType === 'you_approved') ? `
                <button class="btn-stitch-primary" id="seeProfile${idSafe}">
                    <i class="bi bi-person-badge-fill" style="pointer-events: none;"></i> View Profile
                </button>
                <button class="btn-stitch-danger w-100" id="removeProfile${idSafe}" title="Remove Connection" style="white-space: nowrap; flex-shrink: 0;">
                    <i class="bi bi-person-dash-fill" style="pointer-events: none;"></i> Remove
                </button>
                ${migrationButtonsHtml}
                ` : `
                <button class="btn-stitch-connect w-100" 
                        data-user-id="addFamily${idSafe}" 
                        id="addFamily${idSafe}"
                        data-target-id="${idSafe}"
                        data-target-name="${fullName}"
                        data-target-gender="${esc(el.gender || '')}"
                        data-target-img="${imgSafe}"
                        ${disableButton}>
                    <i class="bi bi-person-plus-fill" style="pointer-events: none;"></i> ${statusButtonHTML}
                </button>
                ${migrationButtonsHtml}
                <small class="text-muted text-center mt-1 d-block" style="font-size: 0.72rem; font-weight: 500;">${tooltip}</small>
                `}
            </div>
        </div>
    </div>
    `;

    const container = id('allMembers');
    if (container) {
      container.insertAdjacentHTML('beforeend', html);
    }
  } catch (error) {
    showError(error);
  }
};
