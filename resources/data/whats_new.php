<?php

/**
 * Structured "What's New" Member Feed Banner Data.
 *
 * GOVERNANCE INVARIANT:
 * Whenever an important new user-facing feature or major update is shipped
 * (Tier 2 or Tier 3), update this file in this exact 4-item format and bump
 * `version_key` (e.g. '2026_11_w4' -> '2026_12_w1') so members who dismissed
 * the previous week's banner see the new updates on their feed.
 *
 * Copy must strictly follow British English (en-GB).
 *
 * @return array{
 *     version_key: string,
 *     badge: string,
 *     title: string,
 *     summary: string,
 *     primary_cta: array{label: string, url: string, icon: string},
 *     playbook_url: string,
 *     items: list<array{title: string, description: string, icon: string, color: string}>
 * }
 */
return [
    'version_key' => '2026_12_w5',
    'badge' => 'What’s New',
    'title' => 'Meet KinVault Royale: 2× Power Shots, Diamond Words & Physics Vault Drop',
    'summary' => 'Our brand-new Family Arcade flagship blends tactical coordinate radar picks, 2× Power Shots, Crown Collection Columns, a glowing 7×7 Diamond Word Vault, and a 60fps physics orb-drop bonus for big Family Cup hauls.',
    'primary_cta' => [
        'label' => 'Play KinVault Royale',
        'url' => '/arcade?game=kinvault',
        'icon' => 'bi-gem',
    ],
    'playbook_url' => '/playbook',
    'items' => [
        [
            'title' => '2× Power Shots & Radar Picks',
            'description' => 'Read the Row & Column radar clues on the 6×6 Vault Grid or tap LAUNCH SHOT, and arm 2× Power Shots to double tokens, Keys, Stars, and splash-reveal adjacent tiles.',
            'icon' => 'bi-lightning-charge-fill',
            'color' => '#d97706',
        ],
        [
            'title' => '7×7 Diamond Word Vault & Mega Lock',
            'description' => 'Every revealed coordinate stamps its Golden Letter onto intersecting British heritage words to climb the multiplier ladder, while 3 Golden Keys unlatch the Mega Lock Vault.',
            'icon' => 'bi-gem',
            'color' => '#059669',
        ],
        [
            'title' => '5 Crown Columns & Row Chains',
            'description' => 'Fill vertical heritage columns and horizontal rows simultaneously to trigger automatic +180 pt Row Bonuses and +1 Extra Shot cascades.',
            'icon' => 'bi-bar-chart-steps',
            'color' => '#2563eb',
        ],
        [
            'title' => '60fps Physics Vault Drop Bonus',
            'description' => 'Collect 4 Star Emblems to unlock the interactive pegboard bonus round — drop 3 golden orbs into multiplier buckets for up to +4,200 extra Family Cup points.',
            'icon' => 'bi-stars',
            'color' => '#db2777',
        ],
    ],
];
