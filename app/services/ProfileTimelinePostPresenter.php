<?php

declare(strict_types=1);

namespace App\services;

use App\dto\PostDto;

/**
 * ProfileTimelinePostPresenter
 *
 * Server-side rich formatter for Member Profile Timeline posts (/allMembers/seeProfile/{id}),
 * guaranteeing zero-FOUC 1:1 visual parity with FeedShell / PostCard / RichTextTokens before
 * Preact island hydration:
 *  - Renders Me-stickers (:me_<reaction>@<uid>:) as animated avatar sticker SVGs (jumbo when standalone)
 *  - Renders 3D Living Family Emojis (:<id>_3d: & ar_emoji) validated against AtgEmojiService
 *  - Hydrates clickable URLs, #hashtags, and @mentions with strict HTML escaping
 *  - Strips redundant raw URLs when a rich Open Graph .link-preview-card is rendered
 *  - Resolves scenic / ceremonial 3D Text Stage metadata ([style:<slug>] / post_style)
 */
final class ProfileTimelinePostPresenter
{
    /** @var array<string, string>|null */
    private static ?array $knownLivingEmojis = null;

    private const SCENIC_STYLES = [
        'starlight_bokeh',
        'golden_ember',
        'sunset_horizon',
        'emerald_canopy',
        'ocean_biolum',
        'rose_stardust',
        'northern_sky',
        'royal_parchment',
        'xmas_snowfall',
        'xmas_hearth',
        'xmas_lights',
        'xmas_winter_gold',
        'solar_galaxy',
        'andromeda_nebula',
        'binary_eclipse',
        'supernova_crown',
        'cosmic_rings',
        'ocean_waves',
        'moving_sunset',
        'family_gathering',
    ];

    private const STAGE_BADGES = [
        'grand_announcement' => '📣 FAMILY ANNOUNCEMENT',
        'aurora_prism'       => '✨ MILESTONE MOMENT',
        'heirloom_velvet'    => '📜 HERITAGE CHRONICLE',
        'dynasty_holo'       => '🏰 OFFICIAL SANCTUARY',
        'cyber_glass'        => '💬 FAMILY ROUNDTABLE',
        'alert_pulse'        => '🗳️ FAMILY GOVERNANCE',
    ];

    /**
     * Build map of allowed 3D Living Emoji IDs => human-readable title (including skin-tone variants).
     *
     * @return array<string, string>
     */
    public static function getKnownLivingEmojiMap(): array
    {
        if (self::$knownLivingEmojis !== null) {
            return self::$knownLivingEmojis;
        }

        $map = [];
        $toneable = array_flip(AtgEmojiService::TONEABLE_EMOJIS);
        $tones = array_keys(AtgEmojiService::EMOJI_TONES);

        foreach (AtgEmojiService::EMOJI_CATALOG as $entry) {
            $id = (string)$entry['id'];
            $title = (string)$entry['title'];
            $map[$id] = $title;
            if (isset($toneable[$id])) {
                foreach ($tones as $tone) {
                    $variantId = (string)preg_replace('/_3d$/', '_' . $tone . '_3d', $id);
                    $map[$variantId] = $title;
                }
            }
        }

        self::$knownLivingEmojis = $map;
        return $map;
    }

    /**
     * Compute cleaned caption text matching feedUtils.js getMediaCaption(post).
     *
     * @param array<string, mixed> $post
     */
    public static function getCleanCaption(array $post, bool $willRenderLinkPreview): string
    {
        $raw = isset($post['displayMessage']) && is_string($post['displayMessage'])
            ? $post['displayMessage']
            : (string)($post['postMessage'] ?? '');

        $text = PostDto::stripStyleToken($raw);
        if (trim($text) === '') {
            return '';
        }

        foreach (\App\classes\VideoParser::extractAllVideosFromText($text, 10) as $vid) {
            $text = \App\classes\VideoParser::cleanPostMessage($text, $vid);
        }
        $text = (string)preg_replace('~(?:/resources/(?:videos|images|audio|profile)|/public/uploads)/[^\s"\'<>]+~i', '', $text);
        $text = (string)preg_replace('~\bpost_vid_[^\s"\'<>]+~i', '', $text);

        $text = (string)preg_replace('/👉\s*Read the full story:\s*(?:https?:\/\/[^\s<>"\']+)?\/familyJournal\/\d+/iu', '', $text);
        $text = (string)preg_replace('/https?:\/\/(?:photos\.app\.goo\.gl|photos\.google\.com)\/[^\s<>"\']+/iu', '', $text);
        $text = (string)preg_replace('/https?:\/\/(?:www\.)?(?:icloud\.com\/photos|i\.imgur\.com|imgur\.com|ibb\.co|postimg\.cc)\/[^\s<>"\']+/iu', '', $text);
        $text = (string)preg_replace('/https?:\/\/[^\s<>"\']+\.(?:jpe?g|png|webp|avif|gif)(?:\?[^\s<>"\']*)?/iu', '', $text);

        if ($willRenderLinkPreview && isset($post['link_preview']) && is_array($post['link_preview'])) {
            $lp = $post['link_preview'];
            foreach (['original_url', 'url'] as $key) {
                $u = isset($lp[$key]) && is_string($lp[$key]) ? trim($lp[$key]) : '';
                if ($u === '') {
                    continue;
                }
                $text = str_replace($u, '', $text);
                $trimmed = rtrim($u, '/');
                if ($trimmed !== '' && $trimmed !== $u) {
                    $text = str_replace($trimmed, '', $text);
                }
                $withSlash = ($trimmed !== '' ? $trimmed : $u) . '/';
                if ($withSlash !== $u) {
                    $text = str_replace($withSlash, '', $text);
                }
            }
        }

        return trim($text);
    }

    /**
     * Determine whether a post should render an Open Graph .link-preview-card.
     *
     * @param array<string, mixed> $post
     */
    public static function shouldRenderLinkPreview(array $post): bool
    {
        if (empty($post['link_preview']) || !is_array($post['link_preview'])) {
            return false;
        }
        $lp = $post['link_preview'];
        $hasData = !empty($lp['image']) || !empty($lp['title']) || !empty($lp['url']);
        if (!$hasData) {
            return false;
        }
        if (!empty($lp['is_photo_link']) || !empty($lp['is_google_photo'])) {
            return false;
        }
        $images = is_array($post['images'] ?? null) ? $post['images'] : [];
        $videos = is_array($post['videos'] ?? null) ? $post['videos'] : [];
        if ($images !== [] || $videos !== [] || !empty($post['comparison']) || !empty($post['weekly_reel'])) {
            return false;
        }
        if (self::resolveStageMeta($post) !== null) {
            return false;
        }
        return true;
    }

    /**
     * Resolve 3D Scenic / Ceremonial Text Stage metadata matching feedUtils.js getPostStageMeta(post).
     *
     * @param array<string, mixed> $post
     * @return array{slug: string, category: string, badge: string|null}|null
     */
    public static function resolveStageMeta(array $post): ?array
    {
        $rawMsg = (string)($post['postMessage'] ?? '');
        $explicit = isset($post['post_style']) && is_string($post['post_style']) ? $post['post_style'] : null;
        $slug = PostDto::cleanPostStyle($explicit) ?? PostDto::extractStyleFromMessage($rawMsg);

        if ($slug === null && $rawMsg !== '') {
            $lower = strtolower($rawMsg);
            if (str_contains($lower, 'joined our family circle') || str_contains($lower, 'warm welcome to the family')) {
                $slug = 'grand_announcement';
            } elseif (str_contains($lower, 'officially turned 18') || str_contains($lower, 'happy 18th birthday') || str_contains($lower, 'milestone celebration:')) {
                $slug = 'aurora_prism';
            } elseif (str_contains($lower, 'family chronicle') || str_contains($lower, '/familyjournal/') || str_contains($lower, '[memory flashback') || str_contains($lower, 'on this day flashback')) {
                $slug = 'heirloom_velvet';
            } elseif (str_contains($lower, 'vote to change our family code') || str_contains($lower, 'wants to change our family code')) {
                $slug = 'alert_pulse';
            } elseif (str_contains($lower, 'welcome to your page') || !empty($post['is_official']) || ($post['id'] ?? '') === 'FAMILY_PLATFORM_OFFICIAL') {
                $slug = 'dynasty_holo';
            } elseif (str_contains($lower, 'family roundtable') || str_contains($lower, 'roundtable accord')) {
                $slug = 'cyber_glass';
            }
        }

        if ($slug === null) {
            return null;
        }

        $isScenic = in_array($slug, self::SCENIC_STYLES, true);
        $badge = self::STAGE_BADGES[$slug] ?? null;

        $lower = strtolower($rawMsg);
        if (str_contains($lower, 'joined our family circle') || str_contains($lower, 'warm welcome to the family')) {
            $badge = '🎉 FAMILY WELCOME MILESTONE';
        } elseif (str_contains($lower, 'officially turned 18') || str_contains($lower, 'happy 18th birthday')) {
            $badge = '🎂 18TH BIRTHDAY GRADUATION';
        } elseif (str_contains($lower, 'family chronicle') || str_contains($lower, '/familyjournal/')) {
            $badge = '📖 FAMILY CHRONICLE DECREE';
        } elseif (str_contains($lower, '[memory flashback')) {
            $badge = '⏳ ON THIS DAY FLASHBACK';
        } elseif (str_contains($lower, 'change our family code')) {
            $badge = '🗳️ FAMILY CODE GOVERNANCE';
        } elseif (str_contains($lower, 'welcome to your page')) {
            $badge = '🏡 SANCTUARY WELCOME';
        } elseif (!empty($post['is_official']) || ($post['id'] ?? '') === 'FAMILY_PLATFORM_OFFICIAL') {
            $badge = '✨ OFFICIAL PLATFORM BROADCAST';
        }

        return [
            'slug' => $slug,
            'category' => $isScenic ? 'scenic' : 'stage',
            'badge' => $badge,
        ];
    }

    /**
     * Check whether text consists exclusively of Me-stickers and/or 3D Living Emojis (for jumbo sizing).
     */
    public static function isEmojiOnlyMessage(string $text, ?string $arEmoji = null): bool
    {
        $msg = PostDto::stripStyleToken($text);
        if ($arEmoji !== null && preg_match('/^[a-z0-9_]+_3d$/i', $arEmoji) && !str_contains($msg, ':' . $arEmoji . ':')) {
            $msg = ($msg !== '' ? $msg . ' ' : '') . ':' . $arEmoji . ':';
        }
        $msg = trim($msg);
        if ($msg === '') {
            return false;
        }
        $stickerRe = '/:(?:[a-z0-9_]+_3d|me_(?:hello|laugh|wow|love|nod|dance|point|clap)@[A-Za-z0-9_-]{1,64}):/i';
        if (!preg_match($stickerRe, $msg)) {
            return false;
        }
        $remainder = trim((string)preg_replace($stickerRe, '', $msg));
        return $remainder === '';
    }

    /**
     * Render rich post text into XSS-safe HTML matching RichTextTokens.jsx 1:1.
     */
    public static function renderRichPostHtml(string $text, ?string $arEmoji = null, bool $isStage = false): string
    {
        $clean = PostDto::stripStyleToken($text);
        if ($arEmoji !== null && preg_match('/^[a-z0-9_]+_3d$/i', $arEmoji) && !str_contains($clean, ':' . $arEmoji . ':')) {
            $clean = ($clean !== '' ? $clean . ' ' : '') . ':' . $arEmoji . ':';
        }
        if (trim($clean) === '') {
            return '';
        }

        $emojiOnly = self::isEmojiOnlyMessage($clean, null);
        $knownLiving = self::getKnownLivingEmojiMap();

        $pattern = '/('
            . ':me_(?:hello|laugh|wow|love|nod|dance|point|clap)@[A-Za-z0-9_-]{1,64}:'
            . '|:[a-z0-9_]+_3d:'
            . '|\[[^\]\n]+\]\((?:https?:\/\/|\/)[^\s)]+\)'
            . '|https?:\/\/[^\s<>"\']+'
            . '|(?<![@\/\w.-])www\.[a-z0-9-]+(?:\.[a-z0-9-]+)+(?:\/[^\s<>"\'`]*)?'
            . '|(?<![@\/\w.-])[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9-]{1,63})*\.(?:com|org|net|io|app|dev|co\.uk|org\.uk|uk|edu|gov|ai|me|info|biz|tv|co)(?:\/[^\s<>"\'`]*)?(?![a-z0-9@._-])'
            . '|#[A-Za-z0-9_]+'
            . '|@[A-Za-z\x{00C0}-\x{024F}0-9_.\'-]+(?:[ \t]+[A-Za-z\x{00C0}-\x{024F}0-9_.\'-]+)?'
            . ')/iu';

        $parts = preg_split($pattern, $clean, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        if (!is_array($parts)) {
            return self::esc($clean);
        }

        $out = '';
        foreach ($parts as $token) {
            if (preg_match('/^:me_(hello|laugh|wow|love|nod|dance|point|clap)@([A-Za-z0-9_-]{1,64}):$/i', $token, $m)) {
                $reaction = strtolower($m[1]);
                $uid = $m[2];
                $cls = $emojiOnly ? 'atg-me-sticker atg-me-sticker--jumbo' : 'atg-me-sticker';
                $dim = $emojiOnly ? 112 : 64;
                $src = '/api/emoji/avatar-sticker/' . rawurlencode($uid) . '/' . rawurlencode($reaction) . '?v=live2';
                $out .= '<span class="' . $cls . '" role="button" tabindex="0" data-testid="me-sticker" title="Tap to replay">'
                    . '<img src="' . self::esc($src) . '" loading="lazy" width="' . $dim . '" height="' . $dim . '" alt="' . self::esc('Avatar sticker: ' . $reaction) . '">'
                    . '</span>';
                continue;
            }

            if (preg_match('/^:([a-z0-9_]+_3d):$/i', $token, $m)) {
                $emojiId = strtolower($m[1]);
                if (!isset($knownLiving[$emojiId])) {
                    $out .= self::esc($token);
                    continue;
                }
                $cls = $emojiOnly ? 'atg-emoji-container atg-live-emoji atg-live-emoji--jumbo' : 'atg-emoji-container atg-live-emoji';
                $dim = $emojiOnly ? 68 : 26;
                $src = '/public/img/emoji/' . rawurlencode($emojiId) . '.svg?v=20261107a';
                $title = $knownLiving[$emojiId];
                $out .= '<span class="' . $cls . '" role="button" tabindex="0" data-emoji-id="' . self::esc($emojiId) . '" title="Tap to play · tap again for 3D / AR">'
                    . '<img src="' . self::esc($src) . '" class="atg-3d-emoji" decoding="async" width="' . $dim . '" height="' . $dim . '" alt="' . self::esc($title) . '">'
                    . '</span>';
                continue;
            }

            if (str_starts_with($token, '[') && preg_match('/^\[([^\]\n]+)\]\(((?:https?:\/\/|\/)[^\s)]+)\)$/', $token, $m)) {
                $label = $m[1];
                $href = $m[2];
                $isExt = str_starts_with($href, 'http://') || str_starts_with($href, 'https://');
                $linkCls = $isStage ? 'sp-timeline-inline-link sp-timeline-inline-link--stage' : 'sp-timeline-inline-link';
                $attrs = $isExt ? ' target="_blank" rel="noopener noreferrer"' : '';
                $out .= '<a href="' . self::esc($href) . '"' . $attrs . ' class="' . $linkCls . '">' . self::esc($label) . '</a>';
                continue;
            }

            if (str_starts_with($token, 'http://') || str_starts_with($token, 'https://')) {
                $trimmedHref = rtrim($token, '.,;:!?)]}');
                $trailing = substr($token, strlen($trimmedHref));
                $linkCls = $isStage ? 'sp-timeline-inline-link sp-timeline-inline-link--stage' : 'sp-timeline-inline-link';
                $out .= '<a href="' . self::esc($trimmedHref) . '" target="_blank" rel="noopener noreferrer" class="' . $linkCls . '">' . self::esc($trimmedHref) . '</a>';
                if ($trailing !== '') {
                    $out .= self::esc($trailing);
                }
                continue;
            }

            if (preg_match('/^(?:www\.[a-z0-9-]+(?:\.[a-z0-9-]+)+|[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9-]{1,63})*\.(?:com|org|net|io|app|dev|co\.uk|org\.uk|uk|edu|gov|ai|me|info|biz|tv|co))(?:\/[^\s<>"\'`]*)?$/iu', $token)) {
                $trimmedBare = rtrim($token, '.,;:!?)]}');
                $trailing = substr($token, strlen($trimmedBare));
                $href = 'https://' . $trimmedBare;
                $linkCls = $isStage ? 'sp-timeline-inline-link sp-timeline-inline-link--stage' : 'sp-timeline-inline-link';
                $out .= '<a href="' . self::esc($href) . '" target="_blank" rel="noopener noreferrer" class="' . $linkCls . '">' . self::esc($trimmedBare) . '</a>';
                if ($trailing !== '') {
                    $out .= self::esc($trailing);
                }
                continue;
            }

            if (str_starts_with($token, '#') && strlen($token) > 1) {
                $tag = substr($token, 1);
                $href = '/profilePage?hashtag=' . rawurlencode($tag);
                $linkCls = $isStage ? 'sp-timeline-inline-link sp-timeline-inline-link--stage' : 'sp-timeline-inline-link';
                $out .= '<a href="' . self::esc($href) . '" class="' . $linkCls . '">' . self::esc($token) . '</a>';
                continue;
            }

            if (str_starts_with($token, '@') && strlen($token) > 1) {
                $chipCls = $isStage ? 'mention-chip mention-chip--stage' : 'mention-chip';
                $out .= '<span class="' . $chipCls . '" title="' . self::esc('Mentioned: ' . $token) . '">' . self::esc($token) . '</span>';
                continue;
            }

            $out .= self::esc($token);
        }

        return $out;
    }

    /**
     * Resolve Bootstrap icon class for domain-branded fallback tile inside .link-preview-card.
     *
     * @param array<string, mixed> $lp
     */
    public static function resolvePlatformIconClass(array $lp): string
    {
        $domainLower = strtolower((string)($lp['domain'] ?? ($lp['url'] ?? '')));
        if (str_contains($domainLower, 'facebook.com') || str_contains($domainLower, 'fb.watch') || str_contains($domainLower, 'fb.com')) {
            return 'bi-facebook text-primary';
        }
        if (str_contains($domainLower, 'youtube.com') || str_contains($domainLower, 'youtu.be')) {
            return 'bi-youtube text-danger';
        }
        if (str_contains($domainLower, 'instagram.com') || str_contains($domainLower, 'instagr.am')) {
            return 'bi-instagram text-danger';
        }
        if (str_contains($domainLower, 'tiktok.com')) {
            return 'bi-tiktok';
        }
        if (str_contains($domainLower, 'twitter.com') || str_contains($domainLower, 'x.com')) {
            return 'bi-twitter-x';
        }
        if (str_contains($domainLower, 'linkedin.com') || str_contains($domainLower, 'lnkd.in')) {
            return 'bi-linkedin text-primary';
        }
        if (!empty($lp['is_party_event'])) {
            return 'bi-balloon-fill text-warning';
        }
        return 'bi-globe2';
    }

    private static function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
