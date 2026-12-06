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
    'version_key' => '2026_12_heirloom',
    'badge' => 'What’s New',
    'title' => 'Make it yours with eight new Heirloom cards',
    'summary' => 'Choose from satin birthday ribbons, gilded lanterns, engraved florals and more, all ready for your own message, colours and family photo.',
    'primary_cta' => [
        'label' => 'Browse Heirloom cards',
        'url' => '/member/festive-cards?step=style',
        'icon' => 'bi-envelope-paper-heart',
    ],
    'playbook_url' => '/playbook',
    'items' => [
        [
            'title' => 'Eight Heirloom designs',
            'description' => 'Browse new cards for birthdays, weddings, Eid, Diwali, Christmas, new babies, family milestones and remembrance.',
            'icon' => 'bi-collection',
            'color' => '#7c3aed',
        ],
        [
            'title' => 'Your own centrepiece',
            'description' => 'Choose the occasion artwork, add a family photo or use a monogram made from the sender’s name.',
            'icon' => 'bi-image',
            'color' => '#059669',
        ],
        [
            'title' => 'Personalise and share',
            'description' => 'Change the colours and wording, seal your card in a living envelope or save it as a keepsake.',
            'icon' => 'bi-envelope-paper-heart',
            'color' => '#db2777',
        ],
        [
            'title' => 'KinVault Royale in Family Arcade',
            'description' => 'Read the radar clues, unlock the Diamond Word Vault and try the pegboard bonus round.',
            'icon' => 'bi-gem',
            'color' => '#d97706',
        ],
    ],
];
