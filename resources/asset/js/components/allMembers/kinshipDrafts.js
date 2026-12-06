export const HONORIFIC_PREFIX_RE = /^(grandpa|grandad|granddad|grandfather|grandma|gran|nanny|nan|grandmother|grandparent|mama|baba|nana|papa|mummy|daddy|uncle|aunt|aunty|auntie|elder|chief|oba|eze|obi|emir|alhaji|alhaja|pst|pastor|rev|reverend|bishop|deacon|deaconess|imam|sheikh|dr|prof|engr|arch|barr|hon|sen|justice|capt|col|gen|mr|mrs|ms|mx|sir|ma|lady|lord)\.?\b/i;

export const ADDRESS_PRESETS = [
  { key: 'auto', label: 'Auto' },
  { key: 'Uncle', label: 'Uncle' },
  { key: 'Aunty', label: 'Aunty' },
  { key: 'Grandpa', label: 'Grandpa' },
  { key: 'Grandma', label: 'Grandma' },
  { key: 'Elder', label: 'Elder' },
  { key: 'Chief', label: 'Chief' },
  { key: 'Prof', label: 'Prof' },
  { key: 'Dr', label: 'Dr' },
  { key: 'Pst', label: 'Pst' },
  { key: 'Mama', label: 'Mama' },
  { key: 'Baba', label: 'Baba' },
  { key: 'custom', label: 'Custom…' }
];

/**
 * Extracts the addressable name from a full name.
 * Preserves the full titled name when the person already has a title
 * (e.g. "Chief Oluyomi Olaogun", "Dr. Oluyomi Olaogun", "Pst Oluyomi Olaogun")
 * instead of truncating to just the title word.
 */
export function extractAddressableName(fullName) {
  const cleanFull = String(fullName || '').replace(/\s+/g, ' ').trim();
  if (!cleanFull) return 'there';
  if (HONORIFIC_PREFIX_RE.test(cleanFull)) {
    return cleanFull;
  }
  return cleanFull.split(' ')[0] || cleanFull;
}

export function sanitiseAddressTitle(val) {
  return String(val ?? '')
    .replace(/[\x00-\x1F\x7F]/g, '')
    .replace(/\s+/g, ' ')
    .trim()
    .slice(0, 40);
}

/**
 * Resolves how the recipient should be addressed in connection-request drafts.
 * Supports explicit user-selected titles (preset or custom), gender-aware defaults,
 * and automatic deduplication when the name already starts with an honorific.
 */
export function composeRespectfulName(role, name, options = {}) {
  const {
    addressMode = 'auto',
    customTitle = '',
    gender = ''
  } = options;

  const cleanName = String(name || '').replace(/\s+/g, ' ').trim();
  if (!cleanName) return 'there';

  const cleanGender = String(gender || '').trim().toLowerCase();
  const cleanCustom = sanitiseAddressTitle(customTitle);

  let activeTitle = '';
  if (addressMode === 'custom') {
    activeTitle = cleanCustom;
  } else if (addressMode && addressMode !== 'auto') {
    activeTitle = sanitiseAddressTitle(addressMode);
  } else {
    if (HONORIFIC_PREFIX_RE.test(cleanName)) {
      return cleanName;
    }
    if (role.includes('Grandparent')) {
      if (cleanGender === 'male') activeTitle = 'Grandpa';
      else if (cleanGender === 'female') activeTitle = 'Grandma';
      else activeTitle = 'Elder';
    } else if (role.includes('Aunt') || role.includes('Uncle')) {
      if (cleanGender === 'male') activeTitle = 'Uncle';
      else if (cleanGender === 'female') activeTitle = 'Aunty';
      else activeTitle = 'Uncle/Aunty';
    } else if (role.includes('Elder')) {
      activeTitle = 'Elder';
    }
  }

  if (!activeTitle) {
    return cleanName;
  }

  const lowerName = cleanName.toLowerCase();
  const lowerTitle = activeTitle.toLowerCase();
  if (lowerName === lowerTitle || lowerName.startsWith(`${lowerTitle} `)) {
    return cleanName;
  }

  return `${activeTitle} ${cleanName}`;
}

export function getDraftTemplates(catKey, role, name, options = {}) {
  const cleanName = composeRespectfulName(role, name, options);
  const { addressMode = 'auto', customTitle = '' } = options;
  const hasExplicitHonorific =
    (addressMode === 'custom' && sanitiseAddressTitle(customTitle) !== '') ||
    (addressMode && addressMode !== 'auto' && addressMode !== 'custom') ||
    HONORIFIC_PREFIX_RE.test(String(name || '').trim());

  if (catKey === 'in_laws') {
    if (role.includes('Parent') || hasExplicitHonorific) {
      return [
        { label: 'Respectful', text: `Dear ${cleanName}, sending warm regards and respect. Delighted to connect with you here on FamilyPlatform.` },
        { label: 'Family Circle', text: `Greetings ${cleanName}, wishing you good health and joy. Excited to connect our family circles and share updates.` },
        { label: 'Warm Regards', text: `Dear ${cleanName}, hope you are doing wonderfully. Looking forward to keeping in touch.` }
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
    if (role.includes('Aunt') || role.includes('Uncle') || role.includes('Elder') || role.includes('Grandparent') || hasExplicitHonorific) {
      return [
        { label: 'Warm Respect', text: `Dear ${cleanName}, sending you our deepest respect and warmest family love. Delighted to be connected.` },
        { label: 'Family Regards', text: `Greetings ${cleanName}, so happy to see you on the platform! Sending much love from our branch of the family.` },
        { label: 'Staying in Touch', text: `Dear ${cleanName}, hope you are doing wonderfully. Looking forward to keeping in touch with you here.` }
      ];
    }
    if (role.includes('Cousin')) {
      return [
        { label: 'Catching Up', text: `Hi ${cleanName}, great to find you here! Let's stay in touch and share updates across our family branches.` },
        { label: 'Family Branches', text: `Hello ${cleanName}! Reaching out from our branch of the family. Wonderful to connect with you here.` },
        { label: 'Milestones', text: `Hi ${cleanName}, hope all is well! Let's connect so we don't miss any family news and celebrations.` }
      ];
    }
    return [
      { label: 'Reconnecting', text: `Hi ${cleanName}, so great to discover family here! Let's connect our branches and stay in touch.` },
      { label: 'Lineage Bridge', text: `Hello ${cleanName}, reaching out from our side of the family. Delighted to connect on FamilyPlatform!` },
      { label: 'Warm Wishes', text: `Hi ${cleanName}, sending warm wishes from our household. Excited to share family updates with you.` }
    ];
  }

  // family_friend
  if (role.includes('Elder') || hasExplicitHonorific) {
    return [
      { label: 'Warm Respect', text: `Dear ${cleanName}, sending you our deepest respect and warmest greetings. Delighted to connect with you here.` },
      { label: 'Family Circle', text: `Greetings ${cleanName}, so lovely to see you on FamilyPlatform! Thank you for being a treasured elder to our family.` },
      { label: 'Staying in Touch', text: `Dear ${cleanName}, hope you are keeping well. Looking forward to staying in touch with you here.` }
    ];
  }
  if (role.includes('Godparent') || role.includes('Godchild')) {
    return [
      { label: 'Special Bond', text: `Dear ${cleanName}, so wonderful to connect with you here! Thank you for always being such a special part of our lives.` },
      { label: 'Warm Blessings', text: `Greetings ${cleanName}, sending warmest family love and blessings. Great to have you in our connected circle!` },
      { label: 'Catch Up', text: `Dear ${cleanName}, hope you are keeping well. Looking forward to sharing our family updates with you.` }
    ];
  }
  return [
    { label: 'Warm Hello', text: `Hi ${cleanName}, so lovely to see you on FamilyPlatform! You've always been like family to our household.` },
    { label: 'Family Moments', text: `Hello ${cleanName}, hope you're doing great! Let's stay connected and share our family moments and news.` },
    { label: 'Household Regards', text: `Hi ${cleanName}, sending warmest greetings from all of us! Delighted to connect with you on here.` }
  ];
}
