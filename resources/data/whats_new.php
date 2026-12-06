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
    'version_key' => '2026_12_w6',
    'badge' => 'What’s New',
    'title' => '9:16 WhatsApp Stories, Group-Photo Animation & Sovereign GPU Sidecar',
    'summary' => 'Export any Living Motion memory in iOS/Android-ready 9:16 WhatsApp Story format, bring full wide family group photos to life with subtle micro-expressions and slow push-in, or accelerate renders with a self-hosted GPU sidecar.',
    'primary_cta' => [
        'label' => 'Try 9:16 Story & Group Motion',
        'url' => '/family/living-heirloom',
        'icon' => 'bi-film',
    ],
    'playbook_url' => '/playbook',
    'items' => [
        [
            'title' => 'One-tap 9:16 WhatsApp Story export',
            'description' => 'Compile vertical 9:16 MP4s with blurred ambient framing, bottom-safe captions and universal H.264 Main L3.1 encoding for iOS and Android WhatsApp Status.',
            'icon' => 'bi-phone',
            'color' => '#15803d',
        ],
        [
            'title' => 'Group-photo animation without cropping',
            'description' => 'Keep everyone in wide family reunion shots with subtle micro-expressions, gentle eye crinkles and slow cinematic push-in that never warps background faces.',
            'icon' => 'bi-people-fill',
            'color' => '#d97706',
        ],
        [
            'title' => 'Instant keyframe reuse across formats',
            'description' => 'Switch from Feed portrait to 9:16 WhatsApp Story, tweak music or re-record your voice in ~2 seconds with zero extra AI frame calls.',
            'icon' => 'bi-lightning-charge',
            'color' => '#db2777',
        ],
        [
            'title' => 'Self-hosted GPU sidecar support',
            'description' => 'Connect your own GPU worker via ATG_VIDEO_SIDECAR_URL with Bearer/HMAC security, async job polling and automatic Tier 2 fallback.',
            'icon' => 'bi-cpu',
            'color' => '#7c3aed',
        ],
    ],
];
