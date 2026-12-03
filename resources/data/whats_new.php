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
    'version_key' => '2026_12_w3',
    'badge' => 'What’s New',
    'title' => 'Living Family Tree: Living Portraits, Consent Controls & Before/After Studio',
    'summary' => 'Bring family photographs gently to life with consent-first Living Portraits — pairing eased calm-neutral and warm-smile expressions, lazy 478-point facial landmark calibration, and instant before-and-after comparison.',
    'primary_cta' => [
        'label' => 'Explore Family Tree',
        'url' => '/organogram',
        'icon' => 'bi-diagram-3-fill',
    ],
    'playbook_url' => '/playbook',
    'items' => [
        [
            'title' => 'Strict Consent & Non-Destructive Originals',
            'description' => 'Only you can enable or revoke Living Portraits on your own photograph (and only family owners or managers for deceased ancestors), keeping every original image untouched.',
            'icon' => 'bi-shield-lock-fill',
            'color' => '#10b981',
        ],
        [
            'title' => 'Calm Smile, Neutral Presets & Gentle Blinks',
            'description' => 'Authorised portraits subtly respond to hover, Apple Pencil hover, or tap with smooth 350–500ms expressions and a natural blink, automatically respecting reduced motion.',
            'icon' => 'bi-stars',
            'color' => '#d97706',
        ],
        [
            'title' => 'Studio Slider & 478-Point Landmarks',
            'description' => 'Tune the Neutral-to-Smile balance inside the Living Portrait Studio with lazy on-device facial landmark calibration cached cleanly for instant tree playback.',
            'icon' => 'bi-sliders',
            'color' => '#0284c7',
        ],
        [
            'title' => 'Side-by-Side Original Comparison',
            'description' => 'Look for the subtle Enhanced badge and compare your original archival photograph against the living preset anytime inside the comparison viewer.',
            'icon' => 'bi-layout-split',
            'color' => '#7c3aed',
        ],
    ],
];
