import { describe, expect, it } from 'vitest';
import {
  ADDRESS_PRESETS,
  composeRespectfulName,
  extractAddressableName,
  getDraftTemplates
} from '../../components/allMembers/kinshipDrafts';

describe('kinshipDrafts cultural address & salutation', () => {
  it('uses casual first name for peer roles in auto mode', () => {
    const drafts = getDraftTemplates('extended_lineage', 'Maternal Cousin', 'Abby');
    expect(drafts[0].text).toMatch(/^Hi Abby,/);
  });

  it('automatically applies respectful elder titles in auto mode for Grandparent / Elder and Aunt / Uncle', () => {
    expect(composeRespectfulName('Grandparent / Elder', 'Abby')).toBe('Elder Abby');
    expect(composeRespectfulName('Grandparent / Elder', 'Abby', { gender: 'female' })).toBe('Grandma Abby');
    expect(composeRespectfulName('Grandparent / Elder', 'Abby', { gender: 'male' })).toBe('Grandpa Abby');

    expect(composeRespectfulName('Aunt / Uncle', 'Abby')).toBe('Uncle/Aunty Abby');
    expect(composeRespectfulName('Aunt / Uncle', 'Abby', { gender: 'female' })).toBe('Aunty Abby');
    expect(composeRespectfulName('Aunt / Uncle', 'Abby', { gender: 'male' })).toBe('Uncle Abby');

    const elderDrafts = getDraftTemplates('family_friend', 'Family Elder / Mentor', 'Abby');
    expect(elderDrafts[0].text).toMatch(/^Dear Elder Abby,/);
  });

  it('never double-prefixes names that already start with a cultural or formal honorific', () => {
    expect(composeRespectfulName('Grandparent / Elder', 'Mama Abby')).toBe('Mama Abby');
    expect(composeRespectfulName('Aunt / Uncle', 'Uncle Wale', { gender: 'male' })).toBe('Uncle Wale');
    expect(composeRespectfulName('Grandparent / Elder', 'Baba Tunde')).toBe('Baba Tunde');
    expect(composeRespectfulName('Grandparent / Elder', 'Grandma Abby', { addressMode: 'Grandma' })).toBe('Grandma Abby');
  });

  it('switches to formal Dear salutation when user selects an explicit preset like Baba or Aunty', () => {
    const drafts = getDraftTemplates('extended_lineage', 'Maternal Cousin', 'Abby', {
      addressMode: 'Baba'
    });
    expect(drafts[0].text).toMatch(/^Dear Baba Abby,/);
    expect(drafts[1].text).toMatch(/^Greetings Baba Abby,/);
  });

  it('supports custom cultural titles (e.g. Tío, Nana, Chief) and sanitises input', () => {
    const drafts = getDraftTemplates('extended_lineage', 'Other Blood Relative', 'Abby', {
      addressMode: 'custom',
      customTitle: '  Tío\n  '
    });
    expect(drafts[0].text).toMatch(/^Dear Tío Abby,/);
    expect(ADDRESS_PRESETS.some((p) => p.key === 'custom')).toBe(true);
  });

  it('preserves full titled names (Chief, Prof, Dr, Pst) and uses Dear salutation without double-prefixing', () => {
    const titledNames = [
      'Chief Oluyomi Olaogun',
      'Prof Oluyomi Olaogun',
      'Dr. Oluyomi Olaogun',
      'Pst Oluyomi Olaogun'
    ];
    for (const full of titledNames) {
      const addressable = extractAddressableName(full);
      expect(addressable).toBe(full);
      const drafts = getDraftTemplates('extended_lineage', 'Maternal Cousin', addressable);
      expect(drafts[0].text.startsWith(`Dear ${full},`)).toBe(true);
    }
  });
});
