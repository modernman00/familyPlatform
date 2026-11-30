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
    'version_key' => '2026_11_w29',
    'badge' => 'What’s New',
    'title' => 'Our Family Week in Numbers Auto-Delivery, Then & Now Sharing & 11-Game Family Arcade Slider',
    'summary' => 'Every week, Our Family Week in Numbers automatically publishes a 60fps animated recap of your family’s top storytellers, golden hour, and most-loved moments directly to your feed, Reels tray, and Sunday Digest — or tap ✨ Fun Facts in the Reels tray anytime to refresh this week’s numbers.',
    'primary_cta' => [
        'label' => 'Watch Family Reels',
        'url' => '/reels',
        'icon' => 'bi-camera-reels-fill',
    ],
    'playbook_url' => '/playbook',
    'items' => [
        [
            'title' => 'Our Family Week in Numbers (Weekly Fun Facts)',
            'description' => 'Automatically curated every Sunday–Saturday week into your Family Feed, Reels tray, and Sunday Digest, with 1-tap instant refresh via the ✨ Fun Facts button in the Reels tray.',
            'icon' => 'bi-bar-chart-line-fill',
            'color' => '#0284c7',
        ],
        [
            'title' => 'Then & Now Share to WhatsApp, Feed & Time-Warp Reel',
            'description' => 'Tap WhatsApp, Repost to Feed, or Time-Warp Reel on any Then & Now comparison card or modal to share a rich preview card, repost the interactive comparison to the feed, or launch a 60fps Time-Warp Reel.',
            'icon' => 'bi-hourglass-split',
            'color' => '#a31621',
        ],
        [
            'title' => 'All 11 Games in Daily Family Arcade Slider',
            'description' => 'Slide horizontally through KinZip, KinGrid, KinWord, KinPulse, Wordie, Cheeseboard, Family Chess, Ayò Olópon, Minesweeper, KinMaths, and KinGeo right inside the Daily Family Arcade card.',
            'icon' => 'bi-trophy-fill',
            'color' => '#d97706',
        ],
        [
            'title' => 'Right-Column Pinned Gift Registry Slider',
            'description' => 'Active Pinned Family Gift Wishlists now live in the right column inside a compact horizontal sliding frame so you can swipe through wishlists and claim gifts anytime.',
            'icon' => 'bi-gift-fill',
            'color' => '#15803d',
        ],
    ],
];
