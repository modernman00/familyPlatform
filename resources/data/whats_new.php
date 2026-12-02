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
    'version_key' => '2026_12_w1',
    'badge' => 'What’s New',
    'title' => 'Personal Profile Timeline Rich Previews & Me-Stickers, Weekly Fun Facts & 11-Game Arcade Slider',
    'summary' => 'Personal Profile timelines now display rich 16:9 web link preview cards, animated Me-stickers, Living 3D Emojis, and Scenic Backdrops identically to the Family Home Feed — alongside automatic Our Family Week in Numbers reels and Then & Now sharing.',
    'primary_cta' => [
        'label' => 'Watch Family Reels',
        'url' => '/reels',
        'icon' => 'bi-camera-reels-fill',
    ],
    'playbook_url' => '/playbook',
    'items' => [
        [
            'title' => 'Rich Personal Profile Timeline Cards',
            'description' => 'Shared web links, animated Me-stickers, Living 3D Emojis, and Scenic Post Backdrops now render identically on Personal Profile timelines and the Family Home Feed.',
            'icon' => 'bi-person-vcard-fill',
            'color' => '#0284c7',
        ],
        [
            'title' => 'Our Family Week in Numbers (Weekly Fun Facts)',
            'description' => 'Automatically curated every Sunday–Saturday week into your Family Feed, Reels tray, and Sunday Digest, with 1-tap instant refresh via the ✨ Fun Facts button in the Reels tray.',
            'icon' => 'bi-bar-chart-line-fill',
            'color' => '#7c3aed',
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
    ],
];
