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
    'version_key' => '2026_12_w8',
    'badge' => 'What’s New',
    'title' => 'Restore Old Photos, Colourise & Upgraded Group Photo Motion',
    'summary' => 'Rescue treasured vintage prints with automated border framing, scratch & stain removal, and natural colourisation, compare Before & After side-by-side, and animate every person cleanly in group photos or multi-photo Memory Reels.',
    'primary_cta' => [
        'label' => 'Try Photo Restore & Living Motion',
        'url' => '/family/living-heirloom?mode=restore',
        'icon' => 'bi-stars',
    ],
    'playbook_url' => '/playbook',
    'items' => [
        [
            'title' => 'Restore Old Photo, De-Glare & Colourise',
            'description' => 'Automatically trim snapshot borders, remove scratches, creases and stains, toggle Natural Colour or Classic B&W, and inspect via an interactive Before/After slider.',
            'icon' => 'bi-bandaid',
            'color' => '#d97706',
        ],
        [
            'title' => 'Now Make It Move in One Tap',
            'description' => 'Save your restored heirloom portrait to the family gallery or send it directly into Living Motion with zero re-uploading.',
            'icon' => 'bi-film',
            'color' => '#15803d',
        ],
        [
            'title' => 'Upgraded Multi-Face Group Photo Motion',
            'description' => 'Every person in a group or couple photo now receives dedicated facial expression animation with feathered masking and zero double-head ghosting.',
            'icon' => 'bi-people-fill',
            'color' => '#db2777',
        ],
        [
            'title' => 'Memory Reels (2–5 Photos) & Music Moods',
            'description' => 'Stitch 2 to 5 family gallery photos asynchronously with Warm Piano, Joyful Celebration, or Nostalgic Acoustic underscores and normalised own-voice audio.',
            'icon' => 'bi-collection-play',
            'color' => '#7c3aed',
        ],
    ],
];
