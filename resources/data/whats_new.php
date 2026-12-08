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
    'version_key' => '2026_12_w7',
    'badge' => 'What’s New',
    'title' => 'Multi-Photo Memory Reels, New Living Presets & Studio Audio',
    'summary' => 'Stitch 2 to 5 family gallery photos into a single Memory Reel with smooth fade transitions, try three new expressive Living Motion presets, and polish your tribute with preset Music Moods and studio-normalised voiceovers.',
    'primary_cta' => [
        'label' => 'Try Memory Reels & New Presets',
        'url' => '/family/living-heirloom',
        'icon' => 'bi-film',
    ],
    'playbook_url' => '/playbook',
    'items' => [
        [
            'title' => 'Multi-Photo Memory Reels (2–5 Photos)',
            'description' => 'Select 2 to 5 gallery photos, reorder your sequence, add an optional tribute or music bed, and compile a cohesive 12–20s MP4 reel asynchronously.',
            'icon' => 'bi-collection-play',
            'color' => '#15803d',
        ],
        [
            'title' => 'Warm Lean-In, Loving Gaze & Vintage Portrait',
            'description' => 'Three new single-photo presets with anchored subject positioning to prevent ghosting, plus smoother fade transitions for couples and group shots.',
            'icon' => 'bi-people-fill',
            'color' => '#d97706',
        ],
        [
            'title' => 'Preset Music Moods & Studio Voice Mastering',
            'description' => 'Choose Warm Piano, Joyful Celebration, or Nostalgic Acoustic (even without a voiceover), while recorded or uploaded voices are automatically normalised.',
            'icon' => 'bi-music-note-beamed',
            'color' => '#db2777',
        ],
        [
            'title' => 'Live Step-by-Step Progress & Clean Watermark',
            'description' => 'Follow real-time progress milestones as your reel renders in the background, finished with a clean myfamilyplatform.com studio badge.',
            'icon' => 'bi-sparkles',
            'color' => '#7c3aed',
        ],
    ],
];
