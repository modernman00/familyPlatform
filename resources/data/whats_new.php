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
    'version_key' => '2026_11_w26',
    'badge' => 'What’s New',
    'title' => 'Family Commitments Web Push & App Alerts, KinMaths & KinGeo Arcade Games',
    'summary' => 'Receive instant Web Push and in-app notifications for your Family Commitments, install FamilyPlatform in one tap, enjoy gentle "We Miss You" family check-ins, and challenge your wits in KinMaths & KinGeo.',
    'primary_cta' => [
        'label' => 'View Family Commitments',
        'url' => '/commitments',
        'icon' => 'bi-calendar2-heart-fill',
    ],
    'playbook_url' => '/playbook',
    'items' => [
        [
            'title' => 'Family Commitments Web Push & In-App Alerts',
            'description' => 'Family Commitments now send real-time Web Push and in-app bell notifications when commitments are due, shared with relatives, or checked in — plus a one-tap Notify button on every card.',
            'icon' => 'bi-bell-fill',
            'color' => '#a31621',
        ],
        [
            'title' => 'New Arcade Games: KinMaths & KinGeo',
            'description' => 'Challenge your family in fast-paced mental arithmetic (KinMaths) and geo-politics & world affairs (KinGeo), plus improved mobile long-press flagging in Minesweeper and clearer How-to-Play guides.',
            'icon' => 'bi-globe-europe-africa',
            'color' => '#d97706',
        ],
        [
            'title' => 'Birthday & Event Day Remotion + PartyPlatform Card',
            'description' => 'On the day of any birthday or milestone, FamilyPlatform automatically releases an animated Remotion celebratory card alongside the signed group card from PartyPlatform.',
            'icon' => 'bi-stars',
            'color' => '#15803d',
        ],
        [
            'title' => 'One-Tap App Install & "We Miss You" Check-Ins',
            'description' => 'If you have not yet installed the FamilyPlatform app, a streamlined prompt helps you add it to your Home Screen across all member pages — and lapsed members receive a friendly 1-click "We Miss You" catch-up email.',
            'icon' => 'bi-phone-fill',
            'color' => '#059669',
        ],
    ],
];
